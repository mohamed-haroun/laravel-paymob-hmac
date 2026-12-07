<?php

return [
    /*
     * Dashboard > Settings > API Keys > HMAC Secret. Paymob signs every callback
     * with it, and the package refuses any callback whose signature does not match.
     */
    'secret' => env('PAYMOB_HMAC_SECRET', ''),

    /* Status returned when a signature is missing or does not match. */
    'failure_status' => 401,

    /* Name of the signature parameter. Paymob sends `hmac`. */
    'signature_parameter' => 'hmac',

    /*
     * Accept API credentials, used by the saved-card and subscription helpers.
     * None of these are needed if you only verify callbacks.
     */
    'api' => [
        'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
        'api_key' => env('PAYMOB_API_KEY', ''),
        'secret_key' => env('PAYMOB_SECRET_KEY', ''),
        'public_key' => env('PAYMOB_PUBLIC_KEY', ''),
        'integration_id' => env('PAYMOB_INTEGRATION_ID'),
        'moto_integration_id' => env('PAYMOB_MOTO_INTEGRATION_ID'),
        'timeout' => (int) env('PAYMOB_TIMEOUT', 15),
    ],
];
