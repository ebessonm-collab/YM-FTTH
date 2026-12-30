<?php

return [
    'api_version' => 'v1',
    'app_version' => env('APP_VERSION', '0.5.0'),
    'measurement_base_url' => env('MEASUREMENT_BASE_URL', 'http://127.0.0.1:8085'),
    'measurement_public_base_url' => env('MEASUREMENT_PUBLIC_BASE_URL', env('MEASUREMENT_BASE_URL', 'http://127.0.0.1:8085')),
    'measurement_token_secret' => env('MEASUREMENT_TOKEN_SECRET', ''),
    'measurement_token_ttl_minutes' => (int) env('MEASUREMENT_TOKEN_TTL_MINUTES', 15),
    'measurement_download_max_bytes' => (int) env('MEASUREMENT_DOWNLOAD_MAX_BYTES', 26214400),
    'measurement_upload_max_bytes' => (int) env('MEASUREMENT_UPLOAD_MAX_BYTES', 10485760),
    'measurement_transfer_max_seconds' => (int) env('MEASUREMENT_TRANSFER_MAX_SECONDS', 20),
    'measurement_session_rate_limit_per_minute' => (int) env('MEASUREMENT_SESSION_RATE_LIMIT_PER_MINUTE', 6),
    'demo_mode' => (bool) env('DEMO_MODE', true),
    'health_rate_limit_per_minute' => (int) env('HEALTH_RATE_LIMIT_PER_MINUTE', 30),
    'auth_login_rate_limit_per_minute' => (int) env('AUTH_LOGIN_RATE_LIMIT_PER_MINUTE', 5),
    'auth_register_rate_limit_per_minute' => (int) env('AUTH_REGISTER_RATE_LIMIT_PER_MINUTE', 5),
    'auth_password_rate_limit_per_minute' => (int) env('AUTH_PASSWORD_RATE_LIMIT_PER_MINUTE', 3),
    'reports_create_rate_limit_per_hour' => (int) env('REPORTS_CREATE_RATE_LIMIT_PER_HOUR', 5),
    'reports_comment_rate_limit_per_hour' => (int) env('REPORTS_COMMENT_RATE_LIMIT_PER_HOUR', 20),
    'cors_allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://127.0.0.1:5173,http://localhost:5173'))
    ))),
];
