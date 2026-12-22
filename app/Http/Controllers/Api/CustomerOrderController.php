<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Review;
use App\Models\Revision;
use App\Services\NoGenerator;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOrderController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /** 下单：按张数计费，价格由后台套餐配置或 .env 默认值决定 */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:1|max:1000',
            'type' => 'sometimes|in:package,recharge,per_use',
            'remark' => 'sometimes|string|nullable',
        ]);

        /** @var Customer $customer */
        $customer = $request->user();
        $unitPrice = (float) config('payment.unit_price', 5.00);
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
            'snapshot' => ['unit_price' => $unitPrice, 'quantity' => $data['quantity']],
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
