<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAnalyticsController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $fromDate = $request->date('date_from')?->startOfDay() ?? now()->subDays(29)->startOfDay();
        $toDate = $request->date('date_to')?->endOfDay() ?? now()->endOfDay();

        if ($toDate->lt($fromDate)) {
            return response()->json([
                'message' => 'The end date must be on or after the start date.',
            ], 422);
        }

        $ordersQuery = Order::query()
            ->whereBetween('created_at', [$fromDate, $toDate]);

        $orderCount = (clone $ordersQuery)->count();
        $grossSales = (float) ((clone $ordersQuery)->sum('grand_total') ?? 0);
        $paidOrders = (clone $ordersQuery)->whereIn('status', ['paid', 'preparing', 'ready', 'out_for_delivery', 'completed'])->count();
        $pendingPaymentOrders = (clone $ordersQuery)->where('status', 'pending_payment')->count();
        $completedOrders = (clone $ordersQuery)->where('status', 'completed')->count();
        $aov = $orderCount > 0 ? round($grossSales / $orderCount, 2) : 0.0;

        $statusBreakdown = (clone $ordersQuery)
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($r) => [
                'status' => (string) $r->status,
                'count' => (int) $r->count,
            ])
            ->values();

        $topProducts = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.created_at', [$fromDate, $toDate])
            ->select(
                'order_items.product_name',
                DB::raw('SUM(order_items.quantity) as quantity'),
                DB::raw('SUM(order_items.line_total) as revenue'),
            )
            ->groupBy('order_items.product_name')
            ->orderByDesc('quantity')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'product_name' => (string) $row->product_name,
                'quantity' => (int) $row->quantity,
                'revenue' => (string) round((float) $row->revenue, 2),
            ])
            ->values();

        return response()->json([
            'data' => [
                'range' => [
                    'date_from' => $fromDate->format('Y-m-d'),
                    'date_to' => $toDate->format('Y-m-d'),
                ],
                'kpis' => [
                    'order_count' => $orderCount,
                    'gross_sales' => round($grossSales, 2),
                    'paid_orders' => $paidOrders,
                    'pending_payment_orders' => $pendingPaymentOrders,
                    'completed_orders' => $completedOrders,
                    'average_order_value' => $aov,
                ],
                'status_breakdown' => $statusBreakdown,
                'top_products' => $topProducts,
            ],
        ]);
    }
}

