<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignGuestOrderCustomerRequest;
use App\Http\Requests\ListAdminOrdersRequest;
use App\Http\Requests\UpdateAdminOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\InventoryReservationService;
use App\Services\MayaCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminOrderController extends Controller
{
    /**
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\Order>
     */
    private function applyOrderFilters(ListAdminOrdersRequest $request)
    {
        $q = trim((string) $request->input('q', ''));

        return Order::query()
            ->with('items')
            ->when($request->filled('status'), function ($query) use ($request): void {
                $query->where('status', (string) $request->input('status'));
            })
            ->when($request->filled('payment_method'), function ($query) use ($request): void {
                $query->where('payment_method', (string) $request->input('payment_method'));
            })
            ->when($request->filled('maya_payment_status'), function ($query) use ($request): void {
                $query->where('maya_payment_status', (string) $request->input('maya_payment_status'));
            })
            ->when($request->filled('fulfillment_type'), function ($query) use ($request): void {
                $query->where('fulfillment_type', (string) $request->input('fulfillment_type'));
            })
            ->when($request->filled('user_id'), function ($query) use ($request): void {
                $query->where('user_id', (int) $request->input('user_id'));
            })
            ->when($request->filled('date_from'), function ($query) use ($request): void {
                $query->whereDate('created_at', '>=', $request->date('date_from')->format('Y-m-d'));
            })
            ->when($request->filled('date_to'), function ($query) use ($request): void {
                $query->whereDate('created_at', '<=', $request->date('date_to')->format('Y-m-d'));
            })
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function ($sub) use ($like): void {
                    $sub->where('order_number', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhere('customer_phone', 'like', $like)
                        ->orWhere('customer_email', 'like', $like);
                });
            });
    }

    public function index(ListAdminOrdersRequest $request): AnonymousResourceCollection
    {
        $perPage = min(50, max(1, (int) $request->integer('per_page', 20)));

        $orders = $this->applyOrderFilters($request)
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    public function exportCsv(ListAdminOrdersRequest $request): StreamedResponse
    {
        $rows = $this->applyOrderFilters($request)
            ->orderByDesc('created_at')
            ->limit(5000)
            ->get();

        $filename = 'orders-export-'.now()->format('Ymd-His').'.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, [
                'Order #',
                'Created At',
                'Customer Name',
                'Phone',
                'Email',
                'Fulfillment',
                'Status',
                'Payment Method',
                'Maya Status',
                'Subtotal',
                'Delivery Fee',
                'Grand Total',
            ]);
            foreach ($rows as $order) {
                fputcsv($out, [
                    $order->order_number,
                    $order->created_at?->toIso8601String(),
                    $order->customer_name,
                    $order->customer_phone,
                    $order->customer_email,
                    $order->fulfillment_type,
                    $order->status,
                    $order->payment_method,
                    $order->maya_payment_status,
                    (string) $order->subtotal,
                    (string) $order->delivery_fee,
                    (string) $order->grand_total,
                ]);
            }
            fclose($out);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    public function show(Order $order): OrderResource
    {
        $order->load(['items', 'paymentEvents']);

        return new OrderResource($order);
    }

    public function assignCustomer(AssignGuestOrderCustomerRequest $request, Order $order, AuditLogger $audit): OrderResource|JsonResponse
    {
        if ($order->user_id !== null) {
            return response()->json(['message' => 'Order is already linked to a customer account.'], 422);
        }

        /** @var array{user_id: int} $data */
        $data = $request->validated();
        $user = User::query()->findOrFail((int) $data['user_id']);

        if (! User::query()->storefrontCustomers()->whereKey($user->id)->exists()) {
            return response()->json(['message' => 'Select a valid storefront customer account.'], 422);
        }

        $orderEmail = $order->customer_email !== null && trim((string) $order->customer_email) !== ''
            ? strtolower(trim((string) $order->customer_email))
            : null;
        $userEmail = strtolower(trim((string) $user->email));

        if ($orderEmail !== null && $orderEmail !== $userEmail && ! $request->boolean('confirm_email_mismatch')) {
            return response()->json([
                'message' => 'Order email does not match the selected customer account. Confirm to link anyway.',
                'email_mismatch' => true,
            ], 422);
        }

        $order->user_id = $user->id;
        $order->save();

        $audit->log(
            action: 'admin.order.customer_assigned',
            targetType: 'order',
            targetId: $order->id,
            meta: ['user_id' => $user->id],
            request: $request,
        );

        $order->load(['items', 'paymentEvents']);

        return new OrderResource($order);
    }

    public function update(
        UpdateAdminOrderRequest $request,
        Order $order,
        AuditLogger $audit,
        InventoryReservationService $reservations,
    ): OrderResource
    {
        $data = $request->validated();
        $beforeStatus = $order->status;

        if (array_key_exists('status', $data)) {
            $order->status = $data['status'];
        }

        if (array_key_exists('admin_note', $data)) {
            $order->admin_note = $data['admin_note'];
        }

        if ($beforeStatus !== $order->status) {
            $now = now();
            if ($order->status === 'preparing' && $order->kitchen_started_at === null) {
                $order->kitchen_started_at = $now;
            } elseif ($order->status === 'ready' && $order->ready_at === null) {
                $order->ready_at = $now;
            } elseif ($order->status === 'out_for_delivery' && $order->out_for_delivery_at === null) {
                $order->out_for_delivery_at = $now;
            } elseif ($order->status === 'completed' && $order->completed_at === null) {
                $order->completed_at = $now;
            }

            if (in_array($order->status, ['cancelled', 'payment_failed', 'payment_expired'], true)) {
                $reservations->releaseForOrder($order, 'reservation_released');
            } elseif ($order->status === 'paid') {
                $reservations->convertForOrder($order);
            }
        }

        $order->save();
        $audit->log(
            action: 'admin.order.updated',
            targetType: 'order',
            targetId: $order->id,
            meta: [
                'before_status' => $beforeStatus,
                'after_status' => $order->status,
                'updated_fields' => array_keys($data),
            ],
            request: $request,
        );
        $order->load(['items', 'paymentEvents']);

        return new OrderResource($order);
    }

    public function reconcilePayment(Order $order, MayaCheckoutService $maya, AuditLogger $audit): OrderResource
    {
        $maya->reconcilePendingOrder($order);
        $order->refresh()->load(['items', 'paymentEvents']);

        $audit->log(
            action: 'admin.order.payment_reconciled',
            targetType: 'order',
            targetId: $order->id,
            meta: [
                'status' => $order->status,
                'maya_payment_status' => $order->maya_payment_status,
            ],
            request: request(),
        );

        return new OrderResource($order);
    }
}
