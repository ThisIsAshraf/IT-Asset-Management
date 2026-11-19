<?php

declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Api\ApiRouter;
use App\Auth;
use App\Router;

if (ApiRouter::isApiRequest()) {
    ApiRouter::dispatch();
}

Auth::start();
Router::dispatch();
