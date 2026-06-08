<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\MayaCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MeOrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        if (! $user->is_admin && $user->isStorefrontSuspended()) {
            abort(403, 'Your account has been suspended.');
        }
        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->with('items')
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    public function show(Request $request, string $orderNumber): OrderResource|JsonResponse
    {
        $user = $request->user();
        if (! $user->is_admin && $user->isStorefrontSuspended()) {
            abort(403, 'Your account has been suspended.');
        }

        $order = Order::query()
            ->with('items')
            ->where('order_number', $orderNumber)
            ->where('user_id', $user->id)
            ->first();

        if ($order === null) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        app(MayaCheckoutService::class)->reconcilePendingOrder($order);
        $order->refresh();

        return new OrderResource($order);
    }
}
