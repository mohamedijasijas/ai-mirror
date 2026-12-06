<?php
return [
    // No provider is enabled until real garment validation passes.
    'provider' => env('TRYON_PROVIDER', 'disabled'),
    'result_ttl_hours' => (int) env('TRYON_RESULT_TTL_HOURS', 24),
    'languages' => ['en', 'ta', 'si'],
];
