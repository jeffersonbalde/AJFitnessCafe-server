<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'order_number',
        'channel',
        'pos_terminal_label',
        'customer_name',
        'customer_phone',
        'customer_email',
        'fulfillment_type',
        'delivery_address',
        'notes',
        'admin_note',
        'dispatch_assignee',
        'dispatch_eta_minutes',
        'kitchen_started_at',
        'ready_at',
        'out_for_delivery_at',
        'completed_at',
        'subtotal',
        'delivery_fee',
        'grand_total',
        'refunded_amount',
        'status',
        'payment_method',
        'payment_reference',
        'paid_at',
        'maya_checkout_id',
        'maya_payment_id',
        'maya_payment_status',
        'refund_status',
        'refund_note',
        'receipt_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'receipt_sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'kitchen_started_at' => 'datetime',
            'ready_at' => 'datetime',
            'out_for_delivery_at' => 'datetime',
            'completed_at' => 'datetime',
            'notified_ready_at' => 'datetime',
            'notified_out_for_delivery_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paymentEvents(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->orderByDesc('id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class);
    }
}
