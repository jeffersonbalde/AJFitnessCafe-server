<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'user_id' => null,
            'order_number' => 'AJ-'.strtoupper(Str::random(8)),
            'customer_name' => fake()->name(),
            'customer_phone' => '09'.fake()->numerify('#########'),
            'customer_email' => fake()->optional()->safeEmail(),
            'fulfillment_type' => 'pickup',
            'delivery_address' => null,
            'notes' => null,
            'subtotal' => 50,
            'delivery_fee' => 0,
            'grand_total' => 50,
            'status' => 'pending',
            'payment_method' => null,
            'maya_checkout_id' => null,
            'maya_payment_id' => null,
            'maya_payment_status' => null,
            'admin_note' => null,
        ];
    }
}
