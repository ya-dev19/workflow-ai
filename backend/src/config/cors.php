<?php

// 本番は同一オリジンを基本とし、必要な場合だけ明示的な許可先を使用する。
$production = env('APP_ENV', 'production') === 'production';
$origins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', $production ? '' : '*')),
), fn (string $origin): bool => $origin !== '' && (! $production || $origin !== '*')));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => $origins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
