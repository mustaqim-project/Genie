<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('APP_URL', 'http://127.0.0.1:8000')))
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'Origin',
        'X-Requested-With',
        'X-CSRF-TOKEN',
        'X-MCP-Token',
        'Mcp-Session-Id',
        'MCP-Protocol-Version',
        'X-Mobile-Token',
        'X-CEISA-Api-Key',
        'X-Correlation-ID',
    ],

    'exposed_headers' => ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-Correlation-ID', 'Mcp-Session-Id', 'MCP-Protocol-Version'],

    'max_age' => 3600,

    'supports_credentials' => false,
];
