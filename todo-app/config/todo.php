<?php

// Read env() only inside config files: after `php artisan config:cache`
// (done by the container entrypoint) env() returns null everywhere else.
return [
    'version' => env('APP_VERSION', 'dev'),
];
