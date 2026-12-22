<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentCallbackController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /** 微信支付 V3 回调 */
    public function wechat(Request $request): JsonResponse
    {
        $payload = $request->json()->all();
        $payload['_raw_body'] = $request->getContent();

        try {
            $this->payments->handleCallback('wechat', $payload, $request->headers->all());
            return response()->json(['code' => 'SUCCESS', 'message' => '成功']);
        } catch (\Throwable $e) {
            Log::warning('微信支付回调处理失败：'.$e->getMessage());
            return response()->json(['code' => 'FAIL', 'message' => $e->getMessage()], 400);
        }
    }

    /** 支付宝回调 */
    public function alipay(Request $request): JsonResponse
    {
        try {
            $this->payments->handleCallback('alipay', $request->all(), $request->headers->all());
            return response('success');
        } catch (\Throwable $e) {
            Log::warning('支付宝回调处理失败：'.$e->getMessage());
            return response('failure');
        }
    }

    /** 沙箱回调：用于本地/联调模拟支付成功 */
    public function sandbox(Request $request): JsonResponse
    {
        $data = $request->validate([
            'payment_no' => 'required|string',
            'trade_no' => 'sometimes|string',
            'amount' => 'required|numeric',
            'success' => 'sometimes|boolean',
        ]);

        try {
            $payment = $this->payments->handleCallback('sandbox', array_merge($data, ['sandbox' => true]));
            return response()->json([
                'message' => '回调处理成功',
                'status' => $payment->status,
                'order_no' => $payment->order->order_no,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
}
