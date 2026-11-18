<?php

return [
    'proxies' => env('APP_ENV') === 'local' && env('DEV_TUNNEL', false)
        ? ['127.0.0.1', '::1']
        : null,
];
