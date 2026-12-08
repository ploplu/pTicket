<?php

/*
| Cross-origin requests are only relevant for the REST API. Browsers on other
| origins are refused unless they are listed in TICKET_CORS_ORIGINS
| (comma-separated, e.g. "https://intranet.example.com"). The web UI never
| needs CORS because it is served from the same origin.
*/

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('TICKET_CORS_ORIGINS', ''))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Accept', 'X-Api-Key', 'X-Requested-With'],

    'exposed_headers' => [],

    'max_age' => 3600,

    // API keys travel in a header, never in cookies.
    'supports_credentials' => false,

];
