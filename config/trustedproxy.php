<?php

return [
    // Explicit proxy addresses only; an empty list trusts no forwarded headers.
    'proxies' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES', ''))))),
];
