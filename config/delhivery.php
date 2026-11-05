<?php

/*
|--------------------------------------------------------------------------
| Delhivery Configuration
|--------------------------------------------------------------------------
|
| Toggle environment with DELHIVERY_ENV=staging or live in .env
| Every value here can be overridden via .env without touching code.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Environment: staging | live
    |--------------------------------------------------------------------------
    */

    'env' => env('DELHIVERY_ENV', 'staging'),

    /*
    |--------------------------------------------------------------------------
    | Base URLs
    |--------------------------------------------------------------------------
    */

    'urls' => [
        'staging' => 'https://staging-express.delhivery.com',
        'live'    => 'https://track.delhivery.com',
    ],

    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    */

    'api_key'       => env('DELHIVERY_API_KEY'),
    'client_name'   => env('DELHIVERY_CLIENT_NAME', 'SKYKNOT VENTURES OPC B2C'),
    'pickup_name'   => env('DELHIVERY_PICKUP_NAME', 'SKYKNOT VENTURES OPC B2C'),

    /*
    |--------------------------------------------------------------------------
    | Pickup / Origin address (used for TAT + shipment manifest)
    |--------------------------------------------------------------------------
    */

    'pickup' => [
        'name'    => env('DELHIVERY_PICKUP_NAME', 'SKYKNOT VENTURES OPC B2C'),
        'address' => env('DELHIVERY_PICKUP_ADDRESS', 'Laxmi Industrial Estate BLDG No 9, Laxmi Plaza UNIT NO. 316, Mumbai Andheri West New Link Road'),
        'city'    => env('DELHIVERY_PICKUP_CITY', 'Mumbai'),
        'state'   => env('DELHIVERY_PICKUP_STATE', 'Maharashtra'),
        'pin'     => env('DELHIVERY_PICKUP_PIN', '400053'),
        'phone'   => env('DELHIVERY_PICKUP_PHONE', '7067471363'),
        'country' => 'India',
    ],

    /*
    |--------------------------------------------------------------------------
    | Return address (usually same as pickup)
    |--------------------------------------------------------------------------
    */

    'return' => [
        'name'  => env('DELHIVERY_RETURN_NAME', 'Evah Fragrance'),
        'phone' => env('DELHIVERY_RETURN_PHONE', '7067471363'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Product defaults (overridable per-product in DB via weight_grams / hsn_code)
    |--------------------------------------------------------------------------
    */

    'default_weight_grams' => (int) env('DELHIVERY_DEFAULT_WEIGHT', 500),

    'default_dimensions' => [
        'length' => (int) env('DELHIVERY_DEFAULT_L', 10),
        'width'  => (int) env('DELHIVERY_DEFAULT_W', 10),
        'height' => (int) env('DELHIVERY_DEFAULT_H', 15),
    ],

    'default_hsn'      => env('DELHIVERY_HSN', '33030010'),
    'default_tax_rate' => 18.0,  // GST %

    /*
    |--------------------------------------------------------------------------
    | Size → weight map (grams). Matched against variant name (case-insensitive).
    | Falls back to default_weight_grams if no match.
    |--------------------------------------------------------------------------
    */

    'size_weight_map' => [
        '10ml'  => 80,
        '10 ml' => 80,
        '50ml'  => 210,
        '50 ml' => 210,
        '100ml' => 360,
        '100 ml' => 360,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tax / HSN
    |--------------------------------------------------------------------------
    */

    'hsn_code'    => env('DELHIVERY_HSN', '33030010'),
    'gst_percent' => 18.0,

    /*
    |--------------------------------------------------------------------------
    | Behaviour flags
    |--------------------------------------------------------------------------
    */

    // Live mode requires an explicit env flip. Prevents accidents.
    'allow_live' => env('DELHIVERY_ALLOW_LIVE', false),

    // Timeout for API calls (seconds)
    'timeout' => 30,

    // Log every request/response to delhivery_logs table
    'log_requests' => true,

    /*
    |--------------------------------------------------------------------------
    | Shipment defaults
    |--------------------------------------------------------------------------
    */

    'shipment' => [
        'payment_mode'  => 'Prepaid',   // No COD — always prepaid
        'product_type'  => 'B2C',
        'shipping_mode' => 'Surface',   // S = Surface, E = Express
    ],
];