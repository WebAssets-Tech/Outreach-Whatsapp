<?php

return [
    'server_url'     => rtrim(env('WA_WEB_SERVER_URL', 'http://127.0.0.1:3010'), '/'),
    'api_key'        => env('WA_WEB_API_KEY', ''),
    'webhook_secret' => env('WA_WEB_WEBHOOK_SECRET', ''),
    'timeout'        => 30,
];
