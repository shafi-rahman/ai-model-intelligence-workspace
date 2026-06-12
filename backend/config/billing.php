<?php

return [

    // Stripe credentials (set in .env). When secret is empty, billing is treated
    // as "not configured" and checkout/portal return a 503 instead of erroring.
    'key' => env('STRIPE_KEY'),
    'secret' => env('STRIPE_SECRET'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),

    // Map each paid plan to its Stripe recurring Price ID.
    'prices' => [
        'pro' => env('STRIPE_PRICE_PRO'),
        'team' => env('STRIPE_PRICE_TEAM'),
        'enterprise' => env('STRIPE_PRICE_ENTERPRISE'),
    ],

];
