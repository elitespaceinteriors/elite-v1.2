<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../bootstrap/prepare-installer-environment.php';

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Apply release migrations and clear stale Laravel caches once per installed
// release. This lets shared-hosting deployments finish their upgrade on the
// first web request without shell or scheduler access.
if ((require __DIR__.'/../bootstrap/prepare-release-upgrade.php') !== true) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Retry-After: 60');
    echo 'The application update could not be completed. Please retry shortly.';
    exit;
}

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
