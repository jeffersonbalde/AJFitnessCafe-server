<?php

return [

    /*
    | Flat delivery fee (PHP) when fulfillment is delivery. Pickup has no fee.
    */
    'delivery_fee_flat' => (float) env('STOREFRONT_DELIVERY_FEE', 50),

    /*
    | Optional BCC for paid-order receipt emails (comma-separated).
    */
    'mail_receipt_bcc' => env('MAIL_RECEIPT_BCC'),

];
