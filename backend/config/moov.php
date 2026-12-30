<?php

return [
    'api_version' => 'v1',
    'app_version' => env('APP_VERSION', '0.2.0'),
    'demo_mode' => (bool) env('DEMO_MODE', true),
    'health_rate_limit_per_minute' => (int) env('HEALTH_RATE_LIMIT_PER_MINUTE', 30),
    'auth_login_rate_limit_per_minute' => (int) env('AUTH_LOGIN_RATE_LIMIT_PER_MINUTE', 5),
    'auth_register_rate_limit_per_minute' => (int) env('AUTH_REGISTER_RATE_LIMIT_PER_MINUTE', 5),
    'auth_password_rate_limit_per_minute' => (int) env('AUTH_PASSWORD_RATE_LIMIT_PER_MINUTE', 3),
    'cors_allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://127.0.0.1:5173,http://localhost:5173'))
    ))),
];
