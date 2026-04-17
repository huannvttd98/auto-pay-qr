<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateOrderRequest;
use App\Http\Resources\PaymentOrderResource;
use App\Models\Merchant;
use App\Models\PaymentOrder;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private OrderService $orderService)
    {
    }

    public function store(CreateOrderRequest $request): JsonResponse
    {
        /** @var Merchant $merchant */
        $merchant = $request->attributes->get('merchant');

        $existing = PaymentOrder::where('merchant_id', $merchant->id)
            ->where('order_code', $request->input('order_code'))
            ->first();

        if ($existing) {
            return (new PaymentOrderResource($existing->load('bankAccount')))
                ->response()
                ->setStatusCode(200);
        }

        $order = $this->orderService->create($merchant, $request->validated());

        return (new PaymentOrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        /** @var Merchant $merchant */
        $merchant = $request->attributes->get('merchant');

        $order = PaymentOrder::where('merchant_id', $merchant->id)
            ->where('id', $id)
            ->with('bankAccount')
            ->firstOrFail();

        return (new PaymentOrderResource($order))->response();
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        /** @var Merchant $merchant */
        $merchant = $request->attributes->get('merchant');

        $order = PaymentOrder::where('merchant_id', $merchant->id)
            ->where('id', $id)
            ->with('bankAccount')
            ->firstOrFail();

        $order = $this->orderService->cancel($order);

        return (new PaymentOrderResource($order->refresh()->load('bankAccount')))->response();
    }
}
