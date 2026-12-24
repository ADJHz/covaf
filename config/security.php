<?php

$parseList = static fn (?string $value): array => array_values(array_filter(
    array_map(
        static fn (string $item): string => trim($item),
        explode(',', (string) $value),
    ),
    static fn (string $item): bool => $item !== '',
));

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Nginx proxy addresses
    |--------------------------------------------------------------------------
    |
    | Keep this limited to the private Nginx proxy that fronts Laravel.
    | Comma-separated values may be IP addresses or CIDR ranges.
    |
    */
    'trusted_proxies' => $parseList(env('TRUSTED_PROXIES', '127.0.0.1,::1')),

    'rate_limit_per_minute' => (int) env('SECURITY_RATE_LIMIT_PER_MINUTE', 60),
    'hsts_max_age' => (int) env('HSTS_MAX_AGE', 31536000),
];
