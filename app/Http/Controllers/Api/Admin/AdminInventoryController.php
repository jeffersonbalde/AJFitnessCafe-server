<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Services\AuditLogger;
use App\Services\InventoryReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminInventoryController extends Controller
{
    public function variants(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));

        $rows = ProductVariant::query()
            ->with('product')
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function ($sub) use ($like): void {
                    $sub->where('label', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhereHas('product', function ($p) use ($like): void {
                            $p->where('name', 'like', $like);
                        });
                });
            })
            ->orderByDesc('track_stock')
            ->orderBy('label')
            ->limit(200)
            ->get()
            ->map(function (ProductVariant $v) {
                return [
                    'id' => $v->id,
                    'product_id' => $v->product_id,
                    'product_name' => $v->product?->name,
                    'variant_label' => $v->label,
                    'sku' => $v->sku,
                    'track_stock' => (bool) $v->track_stock,
                    'stock_on_hand' => (int) $v->stock_on_hand,
                    'low_stock_threshold' => (int) $v->low_stock_threshold,
                    'is_low_stock' => $v->track_stock && $v->stock_on_hand <= $v->low_stock_threshold,
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function adjust(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'delta' => ['required', 'integer', 'not_in:0', 'min:-99999', 'max:99999'],
            'reason' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        [$variant, $before, $after] = DB::transaction(function () use ($data, $request) {
            /** @var ProductVariant $variant */
            $variant = ProductVariant::query()->with('product')->lockForUpdate()->findOrFail($data['variant_id']);
            $before = (int) $variant->stock_on_hand;
            $after = $before + (int) $data['delta'];
            if ($after < 0) {
                abort(422, 'Stock cannot go below zero.');
            }

            $variant->stock_on_hand = $after;
            if (! $variant->track_stock) {
                $variant->track_stock = true;
            }
            $variant->save();

            InventoryMovement::query()->create([
                'product_variant_id' => $variant->id,
                'order_id' => null,
                'user_id' => $request->user()?->id,
                'delta' => (int) $data['delta'],
                'reason' => (string) $data['reason'],
                'note' => $data['note'] ?? null,
                'stock_before' => $before,
                'stock_after' => $after,
            ]);

            return [$variant, $before, $after];
        });

        $audit->log(
            action: 'admin.inventory.adjusted',
            targetType: 'product_variant',
            targetId: $variant->id,
            meta: [
                'delta' => (int) $data['delta'],
                'reason' => (string) $data['reason'],
                'before' => $before,
                'after' => $after,
            ],
            request: $request,
        );

        return response()->json([
            'data' => [
                'variant_id' => $variant->id,
                'product_name' => $variant->product?->name,
                'variant_label' => $variant->label,
                'stock_on_hand' => $after,
                'track_stock' => (bool) $variant->track_stock,
            ],
        ]);
    }

    public function stocktake(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'counted' => ['required', 'integer', 'min:0', 'max:999999'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        [$variant, $before, $after] = DB::transaction(function () use ($data, $request) {
            /** @var ProductVariant $variant */
            $variant = ProductVariant::query()->with('product')->lockForUpdate()->findOrFail($data['variant_id']);
            $before = (int) $variant->stock_on_hand;
            $after = (int) $data['counted'];
            if ($after < 0) {
                abort(422, 'Stock cannot go below zero.');
            }
            $delta = $after - $before;
            if ($delta === 0) {
                return [$variant, $before, $after];
            }

            $variant->stock_on_hand = $after;
            if (! $variant->track_stock) {
                $variant->track_stock = true;
            }
            $variant->save();

            InventoryMovement::query()->create([
                'product_variant_id' => $variant->id,
                'order_id' => null,
                'user_id' => $request->user()?->id,
                'delta' => $delta,
                'reason' => 'stocktake_adjustment',
                'note' => $data['note'] ?? null,
                'stock_before' => $before,
                'stock_after' => $after,
            ]);

            return [$variant, $before, $after];
        });

        $audit->log(
            action: 'admin.inventory.stocktake',
            targetType: 'product_variant',
            targetId: $variant->id,
            meta: [
                'counted' => (int) $data['counted'],
                'before' => $before,
                'after' => $after,
            ],
            request: $request,
        );

        return response()->json([
            'data' => [
                'variant_id' => $variant->id,
                'product_name' => $variant->product?->name,
                'variant_label' => $variant->label,
                'stock_on_hand' => $after,
                'track_stock' => (bool) $variant->track_stock,
            ],
        ]);
    }

    public function receive(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999999'],
            'supplier_name' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        [$variant, $before, $after] = DB::transaction(function () use ($data, $request) {
            /** @var ProductVariant $variant */
            $variant = ProductVariant::query()->with('product')->lockForUpdate()->findOrFail($data['variant_id']);
            $before = (int) $variant->stock_on_hand;
            $after = $before + (int) $data['quantity'];

            $variant->stock_on_hand = $after;
            if (! $variant->track_stock) {
                $variant->track_stock = true;
            }
            $variant->save();

            $noteParts = [];
            $noteParts[] = 'Supplier: '.$data['supplier_name'];
            if (! empty($data['reference'])) {
                $noteParts[] = 'Ref: '.$data['reference'];
            }
            if (! empty($data['note'])) {
                $noteParts[] = (string) $data['note'];
            }

            InventoryMovement::query()->create([
                'product_variant_id' => $variant->id,
                'order_id' => null,
                'user_id' => $request->user()?->id,
                'delta' => (int) $data['quantity'],
                'reason' => 'supplier_receipt',
                'note' => implode(' | ', $noteParts),
                'stock_before' => $before,
                'stock_after' => $after,
            ]);

            return [$variant, $before, $after];
        });

        $audit->log(
            action: 'admin.inventory.received',
            targetType: 'product_variant',
            targetId: $variant->id,
            meta: [
                'quantity' => (int) $data['quantity'],
                'supplier_name' => (string) $data['supplier_name'],
                'reference' => $data['reference'] ?? null,
                'before' => $before,
                'after' => $after,
            ],
            request: $request,
        );

        return response()->json([
            'data' => [
                'variant_id' => $variant->id,
                'product_name' => $variant->product?->name,
                'variant_label' => $variant->label,
                'stock_on_hand' => $after,
                'track_stock' => (bool) $variant->track_stock,
            ],
        ]);
    }

    public function alerts(): JsonResponse
    {
        $rows = ProductVariant::query()
            ->with('product')
            ->where('track_stock', true)
            ->whereColumn('stock_on_hand', '<=', 'low_stock_threshold')
            ->orderBy('stock_on_hand')
            ->limit(200)
            ->get()
            ->map(fn (ProductVariant $v) => [
                'variant_id' => $v->id,
                'product_name' => $v->product?->name,
                'variant_label' => $v->label,
                'sku' => $v->sku,
                'stock_on_hand' => (int) $v->stock_on_hand,
                'low_stock_threshold' => (int) $v->low_stock_threshold,
            ])
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function expireReservations(InventoryReservationService $reservations): JsonResponse
    {
        $count = $reservations->expireOverdueReservations();
        return response()->json(['message' => 'Processed expired reservations.', 'expired_orders' => $count]);
    }
}

