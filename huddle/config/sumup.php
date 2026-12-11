<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SumUp Hosted Checkout
    |--------------------------------------------------------------------------
    |
    | Payments stay disabled until an API key and merchant code are set and
    | SUMUP_ENABLED is true. Card details are never stored by this application.
    |
    */

    'enabled' => (bool) env('SUMUP_ENABLED', false),

    'api_key' => env('SUMUP_API_KEY'),

    'merchant_code' => env('SUMUP_MERCHANT_CODE'),

    'api_base' => rtrim((string) env('SUMUP_API_BASE', 'https://api.sumup.com'), '/'),

    'reconcile_after_minutes' => (int) env('SUMUP_RECONCILE_AFTER_MINUTES', 5),

];
