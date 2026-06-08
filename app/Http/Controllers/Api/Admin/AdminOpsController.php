<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOpsController extends Controller
{
    public function board(Request $request): JsonResponse
    {
        $tab = (string) $request->input('tab', 'kitchen');
        $rows = Order::query()
            ->when($tab === 'dispatch', function ($q): void {
                $q->whereIn('status', ['ready', 'out_for_delivery']);
            }, function ($q): void {
                $q->whereIn('status', ['paid', 'preparing', 'ready']);
            })
            ->orderBy('created_at')
            ->limit(200)
            ->get()
            ->map(function (Order $o) {
                $elapsed = (int) round(now()->diffInMinutes($o->created_at));
                $slaLimit = match ((string) $o->status) {
                    'paid', 'preparing' => 25,
                    'ready' => 45,
                    'out_for_delivery' => 60,
                    default => 30,
                };

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'status' => $o->status,
                    'customer_name' => $o->customer_name,
                    'fulfillment_type' => $o->fulfillment_type,
                    'dispatch_assignee' => $o->dispatch_assignee,
                    'dispatch_eta_minutes' => $o->dispatch_eta_minutes,
                    'elapsed_minutes' => $elapsed,
                    'sla_minutes' => $slaLimit,
                    'sla_breached' => $elapsed > $slaLimit,
                    'created_at' => $o->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function assignDispatch(Request $request, Order $order, AuditLogger $audit): OrderResource
    {
        $data = $request->validate([
            'dispatch_assignee' => ['required', 'string', 'max:120'],
            'dispatch_eta_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
        ]);

        $order->dispatch_assignee = trim((string) $data['dispatch_assignee']);
        $order->dispatch_eta_minutes = $data['dispatch_eta_minutes'] ?? null;
        $order->save();

        $audit->log(
            action: 'admin.ops.dispatch_assigned',
            targetType: 'order',
            targetId: $order->id,
            meta: [
                'dispatch_assignee' => $order->dispatch_assignee,
                'dispatch_eta_minutes' => $order->dispatch_eta_minutes,
            ],
            request: $request,
        );

        $order->load(['items', 'paymentEvents']);
        return new OrderResource($order);
    }
}

