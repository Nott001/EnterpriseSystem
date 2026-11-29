<?php

declare(strict_types=1);

/*
| The SPA and the API share one origin (02 §1), so no path answers cross-origin requests: no CORS headers.
*/
return [
    'paths' => [],
    'allowed_methods' => [],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => [],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
