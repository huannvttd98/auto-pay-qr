<?php

return [

    'transfer_content' => [
        'prefix' => env('AUTOPAY_TRANSFER_PREFIX', 'APY'),
        'random_length' => 4,
        'max_length' => 25,
    ],

    'order' => [
        'expires_default' => (int) env('AUTOPAY_ORDER_EXPIRES_DEFAULT', 900),
        'id_prefix' => 'apo_',
    ],

    'callback' => [
        'timeout' => (int) env('AUTOPAY_CALLBACK_TIMEOUT', 10),
        'retry_delays' => [60, 300, 900, 3600, 21600],
        'max_attempts' => 5,
    ],

    'sepay' => [
        'webhook_api_key' => env('SEPAY_WEBHOOK_API_KEY'),
        'ip_allowlist' => array_filter(explode(',', (string) env('SEPAY_WEBHOOK_IP_ALLOWLIST'))),
    ],

    'rate_limits' => [
        'orders_create' => '60,1',
        'orders_read' => '300,1',
    ],

];
