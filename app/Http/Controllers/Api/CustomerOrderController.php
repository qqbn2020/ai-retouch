<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Image;
use App\Models\Order;
use App\Models\Review;
use App\Models\Revision;
use App\Services\Compliance\ContentModerationService;
use App\Services\NoGenerator;
use Illuminate\Support\Facades\Storage;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOrderController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly ContentModerationService $moderation,
    ) {}

    /** 下单：按张数计费，价格由后台套餐配置或 .env 默认值决定 */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:1|max:1000',
            'type' => 'sometimes|in:package,recharge,per_use',
            'remark' => 'sometimes|string|nullable',
            'service' => 'sometimes|string|max:100|nullable',
            'capabilities' => 'sometimes|array|max:20',
            'capabilities.*' => 'string|max:50',
            'images' => 'sometimes|array|max:100',
            'images.*' => 'string|max:500',
            'plan_id' => 'sometimes|integer|nullable',
            'service_package_id' => 'sometimes|integer|nullable',
        ]);

        /** @var Customer $customer */
        $customer = $request->user();

        // 指定套餐时按套餐定价，付款成功回调会自动激活订阅并发放额度
        $plan = null;
        if (! empty($data['plan_id'])) {
            $plan = \App\Models\BillingPlan::visibleTo($customer->tenant_id)->find($data['plan_id']);
            if (! $plan) {
                return response()->json(['message' => '套餐不存在或不可购买'], 422);
            }
        }

        // 指定服务组合时，把能力组合与场景写入订单快照，供批次创建时展开
        $package = null;
        if (! empty($data['service_package_id'])) {
            $package = \App\Models\ServicePackage::visibleTo($customer->tenant_id)->find($data['service_package_id']);
            if (! $package) {
                return response()->json(['message' => '服务组合不存在或不可购买'], 422);
            }
        }

        $unitPrice = $plan
            ? (float) $plan->price
            : ($package && $package->price > 0 ? (float) $package->price : (float) config('payment.unit_price', 5.00));
        $amount = round($unitPrice * $data['quantity'], 2);

        $order = Order::create([
            'order_no' => NoGenerator::orderNo(),
            'tenant_id' => $customer->tenant_id,
            'store_id' => 0,
            'customer_id' => $customer->id,
            'type' => $data['type'] ?? 'per_use',
            'quantity' => $data['quantity'],
            'amount' => $amount,
            'status' => 'pending',
            'snapshot' => [
                'unit_price' => $unitPrice,
                'plan_id' => $plan?->id,
                'plan_code' => $plan?->code,
                'plan_quota' => $plan?->quota,
                'service_package_id' => $package?->id,
                'service_package_code' => $package?->code,
                'scene' => $package?->scene,
                'quantity' => $data['quantity'],
                'service' => $data['service'] ?? null,
                'capabilities' => $data['capabilities'] ?? $package?->capabilities ?? [],
                'images' => $data['images'] ?? [],
            ],
            'remark' => $data['remark'] ?? null,
        ]);

        return response()->json($order, 201);
    }

    /** 我的订单 */
    public function index(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();

        return response()->json(
            Order::where('customer_id', $customer->id)
                ->where('tenant_id', $customer->tenant_id)
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 20))
        );
    }

    /** 订单详情（含支付与批次） */
    public function show(Request $request, Order $order): JsonResponse
    {
        $this->authorizeCustomer($order, $request);

        return response()->json($order->load(['payments', 'batches']));
    }

    /** 发起支付 */
    public function pay(Request $request, Order $order): JsonResponse
    {
        $this->authorizeCustomer($order, $request);
        $data = $request->validate(['channel' => 'required|in:wechat,alipay,sandbox']);

        try {
            $result = $this->payments->pay($order, $data['channel'], $request->only(['openid']));
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** 确认收图：把批次标记为已交付 */
    public function confirm(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeBatch($batch, $request);

        if ($batch->status !== 'completed') {
            return response()->json(['message' => '批次尚未完成，暂不能确认收图'], 422);
        }

        $batch->update(['review_status' => 'approved', 'delivered_at' => now()]);

        return response()->json(['message' => '已确认收图', 'delivered_at' => $batch->delivered_at]);
    }

    /** 申请返修 */
    public function revision(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeBatch($batch, $request);
        $data = $request->validate([
            'reason' => 'required|string|max:1000',
            'image_ids' => 'sometimes|array',
            'image_ids.*' => 'integer',
        ]);

        /** @var Customer $customer */
        $customer = $request->user();
        $revision = Revision::create([
            'tenant_id' => $batch->tenant_id,
            'batch_id' => $batch->id,
            'customer_id' => $customer->id,
            'revision_no' => NoGenerator::revisionNo(),
            'reason' => $data['reason'],
            'image_ids' => $data['image_ids'] ?? null,
            'status' => 'pending',
        ]);

        $batch->update(['review_status' => 'rejected']);

        return response()->json($revision, 201);
    }

    /** 评价 */
    public function review(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeBatch($batch, $request);
        $data = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'sometimes|string|max:100|nullable',
            'content' => 'sometimes|string|nullable',
            'images' => 'sometimes|array',
        ]);

        /** @var Customer $customer */
        $customer = $request->user();
        $review = Review::updateOrCreate(
            ['batch_id' => $batch->id, 'customer_id' => $customer->id],
            [
                'tenant_id' => $batch->tenant_id,
                'order_id' => $batch->order_id,
                'rating' => $data['rating'],
                'title' => $data['title'] ?? null,
                'content' => $data['content'] ?? null,
                'images' => $data['images'] ?? null,
            ],
        );

        return response()->json($review, 201);
    }

    /** 我的通知 */
    public function notifications(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();

        return response()->json(
            Notification::where('customer_id', $customer->id)
                ->where('tenant_id', $customer->tenant_id)
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 20))
        );
    }

    /** 客户上传原图，返回存储路径供下单绑定 */
    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => 'required|file|max:51200',
        ]);
        /** @var Customer $customer */
        $customer = $request->user();
        $file = $data['file'];
        $hash = hash_file('sha256', $file->getRealPath());
        $dir = 'customer-uploads/'.$customer->tenant_id.'/'.$customer->id;
        $path = $file->storeAs($dir, $hash.'.'.$file->getClientOriginalExtension());

        // 内容审核前置：命中拦截规则时删除文件并拒绝入库
        $decision = $this->moderation->check($path, [
            'tenant_id' => $customer->tenant_id,
            'customer_id' => $customer->id,
            'source' => 'customer_upload',
            'note' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType() ?: $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
        ]);

        if ($decision['decision'] === 'reject') {
            Storage::delete($path);

            return response()->json([
                'message' => '图片未通过内容审核，已拦截',
                'labels' => $decision['labels'],
                'audit_id' => $decision['audit_id'],
            ], 422);
        }

        return response()->json([
            'path' => $path,
            'url' => Storage::url($path),
            'moderation' => $decision['decision'],
        ], 201);
    }

    /** 获取带有效期的成品下载链接 */
    public function downloads(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeBatch($batch, $request);
        $ttl = (int) config('services.wechat_mini.delivery_link_ttl_minutes', 1440);
        $expires = now()->addMinutes($ttl)->getTimestamp();

        $items = $batch->images()->where('status', 'succeeded')
            ->whereNotNull('result_path')->orderBy('sort_order')->get()
            ->map(fn (Image $image) => [
                'id' => $image->id,
                'name' => $image->original_name,
                'download_url' => url('/api/v1/customer/deliveries/'.$image->id.'/download')
                    .'?expires='.$expires.'&signature='.$this->downloadSignature($image->id, $expires),
            ])->all();

        return response()->json([
            'expires_at' => now()->addMinutes($ttl)->toISOString(),
            'items' => $items,
        ]);
    }

    /** 校验签名与有效期后交付成品图 */
    public function signedDownload(Request $request, Image $image)
    {
        $expires = (int) $request->integer('expires');
        $signature = (string) $request->string('signature');

        if ($expires < now()->getTimestamp() || ! hash_equals($this->downloadSignature($image->id, $expires), $signature)) {
            abort(403, '下载链接无效或已过期');
        }
        if ($image->status !== 'succeeded' || empty($image->result_path)) {
            abort(404, '成品图不存在');
        }

        $path = $image->result_path;
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return redirect()->away($path);
        }

        return Storage::download($path, $image->original_name ?: ('image-'.$image->id.'.png'));
    }

    private function downloadSignature(int $imageId, int $expires): string
    {
        return hash_hmac('sha256', "{$imageId}:{$expires}", (string) config('app.key'));
    }

    private function authorizeCustomer(Order $order, Request $request): void
    {
        /** @var Customer $customer */
        $customer = $request->user();
        abort_if(
            (int) $order->customer_id !== $customer->id || (int) $order->tenant_id !== $customer->tenant_id,
            404,
        );
    }

    private function authorizeBatch(Batch $batch, Request $request): void
    {
        /** @var Customer $customer */
        $customer = $request->user();
        $order = $batch->order_id ? Order::find($batch->order_id) : null;
        abort_if(
            ! $order || (int) $order->customer_id !== $customer->id || (int) $batch->tenant_id !== $customer->tenant_id,
            404,
        );
    }
}
