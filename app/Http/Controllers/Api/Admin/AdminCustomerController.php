<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SetAdminCustomerTempPasswordRequest;
use App\Http\Requests\Admin\UpdateAdminCustomerRequest;
use App\Http\Requests\ListAdminCustomersRequest;
use App\Http\Resources\AdminCustomerResource;
use App\Http\Resources\OrderResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminCustomerController extends Controller
{
    /**
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\User>
     */
    private function filteredQuery(ListAdminCustomersRequest $request)
    {
        $q = trim((string) $request->input('q', ''));
        $tag = trim((string) $request->input('tag', ''));
        $segment = trim((string) $request->input('segment', ''));

        return User::query()
            ->storefrontCustomers()
            ->withCount('orders')
            ->withMax('orders as last_order_at', 'created_at')
            ->withSum(
                ['orders as orders_lifetime_total' => fn ($rel) => $rel->whereNotIn('status', ['cancelled', 'payment_failed', 'payment_expired'])],
                'grand_total'
            )
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function ($sub) use ($like): void {
                    $sub->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($segment !== '', function ($query) use ($segment): void {
                $query->where('customer_segment', $segment);
            })
            ->when($tag !== '', function ($query) use ($tag): void {
                $query->whereJsonContains('customer_tags', $tag);
            })
            ->when($request->input('suspended') === 'active', function ($query): void {
                $query->whereNull('suspended_at');
            })
            ->when($request->input('suspended') === 'suspended', function ($query): void {
                $query->whereNotNull('suspended_at');
            })
            ->when($request->input('has_orders') === 'yes', function ($query): void {
                $query->has('orders');
            })
            ->when($request->input('has_orders') === 'no', function ($query): void {
                $query->doesntHave('orders');
            })
            ->when($request->filled('last_order_from'), function ($query) use ($request): void {
                $d = $request->date('last_order_from')->format('Y-m-d').' 00:00:00';
                $query->whereRaw('(select max(created_at) from orders where orders.user_id = users.id) >= ?', [$d]);
            })
            ->when($request->filled('last_order_to'), function ($query) use ($request): void {
                $d = $request->date('last_order_to')->format('Y-m-d').' 23:59:59';
                $query->whereRaw('(select max(created_at) from orders where orders.user_id = users.id) <= ?', [$d]);
            });
    }

    /**
     * @return list<string>|null
     */
    private function normalizeTags(?array $tags): ?array
    {
        if ($tags === null) {
            return null;
        }
        $out = [];
        foreach ($tags as $t) {
            $s = strtolower(trim((string) $t));
            if ($s !== '' && strlen($s) <= 40) {
                $out[$s] = $s;
            }
        }

        return array_values($out);
    }

    /**
     * @return list<array{product_name: string, variant_label: string, total_qty: int, total_spent: string}>
     */
    private function purchaseSummaryForUser(int $userId): array
    {
        $excluded = ['cancelled', 'payment_failed', 'payment_expired'];

        return DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.user_id', $userId)
            ->whereNotIn('orders.status', $excluded)
            ->groupBy('order_items.product_name', 'order_items.variant_label')
            ->orderByDesc(DB::raw('SUM(order_items.quantity)'))
            ->selectRaw('order_items.product_name, order_items.variant_label, SUM(order_items.quantity) as total_qty, SUM(order_items.line_total) as total_spent')
            ->limit(100)
            ->get()
            ->map(static function ($r): array {
                return [
                    'product_name' => (string) $r->product_name,
                    'variant_label' => (string) $r->variant_label,
                    'total_qty' => (int) $r->total_qty,
                    'total_spent' => number_format((float) $r->total_spent, 2, '.', ''),
                ];
            })
            ->all();
    }

    public function index(ListAdminCustomersRequest $request): AnonymousResourceCollection
    {
        $perPage = min(50, max(1, (int) $request->integer('per_page', 20)));

        $rows = $this->filteredQuery($request)
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();

        return AdminCustomerResource::collection($rows);
    }

    public function exportCsv(ListAdminCustomersRequest $request, AuditLogger $audit): StreamedResponse
    {
        $rows = $this->filteredQuery($request)
            ->orderByDesc('created_at')
            ->limit(5000)
            ->get();

        $audit->log(
            action: 'admin.customers.export_csv',
            targetType: 'customer_export',
            targetId: null,
            meta: ['row_count' => $rows->count()],
            request: $request,
        );

        $filename = 'customers-export-'.now()->format('Ymd-His').'.csv';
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
                'ID',
                'Name',
                'Email',
                'Phone',
                'Suspended',
                'Segment',
                'Tags',
                'Verified',
                'Orders',
                'Lifetime total (ex cancelled/failed)',
                'Last order at',
                'Created at',
            ]);
            foreach ($rows as $u) {
                /** @var User $u */
                $tags = is_array($u->customer_tags) ? implode('|', $u->customer_tags) : '';
                fputcsv($out, [
                    (string) $u->id,
                    (string) $u->name,
                    (string) $u->email,
                    (string) ($u->phone ?? ''),
                    $u->suspended_at ? 'yes' : 'no',
                    (string) ($u->customer_segment ?? ''),
                    $tags,
                    $u->email_verified_at ? 'yes' : 'no',
                    (string) ($u->orders_count ?? 0),
                    (string) ($u->orders_lifetime_total ?? '0'),
                    $u->last_order_at ?? '',
                    $u->created_at?->toIso8601String() ?? '',
                ]);
            }
            fclose($out);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    public function show(User $user): JsonResponse
    {
        if (! User::query()->storefrontCustomers()->whereKey($user->id)->exists()) {
            abort(404);
        }

        $perPage = min(50, max(1, (int) request()->integer('per_page', 15)));

        $user->loadCount('orders');
        $user->loadSum(
            ['orders as orders_lifetime_total' => fn ($rel) => $rel->whereNotIn('status', ['cancelled', 'payment_failed', 'payment_expired'])],
            'grand_total'
        );
        $user->loadMax('orders as last_order_at', 'created_at');

        $orders = $user->orders()
            ->with('items')
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();

        $request = request();
        $orderRows = collect($orders->items())
            ->map(static fn (\App\Models\Order $order) => (new OrderResource($order))->toArray($request))
            ->values()
            ->all();

        $summary = $this->purchaseSummaryForUser($user->id);

        return response()->json([
            'customer' => (new AdminCustomerResource($user))->toArray($request),
            'purchase_summary' => $summary,
            'orders' => $orderRows,
            'orders_meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function update(UpdateAdminCustomerRequest $request, User $user, AuditLogger $audit): JsonResponse
    {
        if (! User::query()->storefrontCustomers()->whereKey($user->id)->exists()) {
            abort(404);
        }

        $data = $request->validated();
        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'suspended_at' => $user->suspended_at?->toIso8601String(),
            'email_verified' => $user->hasVerifiedEmail(),
        ];

        if (array_key_exists('name', $data)) {
            $user->name = $data['name'];
        }
        if (array_key_exists('email', $data)) {
            $user->email = strtolower(trim($data['email']));
        }
        if (array_key_exists('phone', $data)) {
            $user->phone = $data['phone'] !== null ? trim((string) $data['phone']) : null;
        }
        if (array_key_exists('admin_customer_note', $data)) {
            $user->admin_customer_note = $data['admin_customer_note'];
        }
        if (array_key_exists('customer_tags', $data)) {
            $user->customer_tags = $this->normalizeTags($data['customer_tags']);
        }
        if (array_key_exists('customer_segment', $data)) {
            $seg = $data['customer_segment'];
            $user->customer_segment = $seg !== null && trim((string) $seg) !== '' ? trim((string) $seg) : null;
        }
        if (array_key_exists('email_verified', $data)) {
            if ($data['email_verified']) {
                if ($user->email_verified_at === null) {
                    $user->email_verified_at = now();
                }
            } else {
                $user->email_verified_at = null;
            }
        }
        if (array_key_exists('suspended', $data)) {
            if ($data['suspended']) {
                $user->suspended_at = now();
                $user->tokens()->delete();
            } else {
                $user->suspended_at = null;
            }
        }

        $user->save();
        $user->refresh();

        $audit->log(
            action: 'admin.customer.updated',
            targetType: 'user',
            targetId: $user->id,
            meta: [
                'before' => $before,
                'fields' => array_keys($data),
            ],
            request: $request,
        );

        $user->loadCount('orders');
        $user->loadSum(
            ['orders as orders_lifetime_total' => fn ($rel) => $rel->whereNotIn('status', ['cancelled', 'payment_failed', 'payment_expired'])],
            'grand_total'
        );
        $user->loadMax('orders as last_order_at', 'created_at');

        return response()->json([
            'customer' => (new AdminCustomerResource($user))->toArray($request),
        ]);
    }

    public function sendPasswordReset(User $user, AuditLogger $audit): JsonResponse
    {
        if (! User::query()->storefrontCustomers()->whereKey($user->id)->exists()) {
            abort(404);
        }

        if ($user->signed_up_with_google) {
            return response()->json([
                'message' => 'This customer uses Google sign-in. Temp password is not applicable; they must use Google.',
            ], 422);
        }

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return response()->json(['message' => 'Could not send reset link.'], 500);
        }

        $audit->log(
            action: 'admin.customer.password_reset_sent',
            targetType: 'user',
            targetId: $user->id,
            meta: [],
            request: request(),
        );

        return response()->json(['message' => 'Password reset email sent.']);
    }

    public function setTempPassword(SetAdminCustomerTempPasswordRequest $request, User $user, AuditLogger $audit): JsonResponse
    {
        if (! User::query()->storefrontCustomers()->whereKey($user->id)->exists()) {
            abort(404);
        }

        if ($user->signed_up_with_google) {
            return response()->json([
                'message' => 'This customer uses Google sign-in. Disable Google-only sign-in before setting a password.',
            ], 422);
        }

        /** @var array{password: string} $data */
        $data = $request->validated();

        $user->forceFill([
            'password' => $data['password'],
            'signed_up_with_google' => false,
        ])->save();

        $user->tokens()->delete();

        $audit->log(
            action: 'admin.customer.temp_password_set',
            targetType: 'user',
            targetId: $user->id,
            meta: [],
            request: $request,
        );

        return response()->json(['message' => 'Temporary password set. Customer must sign in again on all devices.']);
    }
}
