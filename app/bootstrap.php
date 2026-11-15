<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
if (file_exists($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

date_default_timezone_set('UTC');

define('ROOT_PATH', $root);
define('APP_NAME', $_ENV['APP_NAME'] ?? 'NSG IT Asset Management');
define('APP_URL', rtrim($_ENV['APP_URL'] ?? '', '/'));
define('APP_KEY', $_ENV['APP_KEY'] ?? 'change-this-secret');

require_once ROOT_PATH . '/app/Database.php';
require_once ROOT_PATH . '/app/helpers.php';
require_once ROOT_PATH . '/app/Database.php';
require_once ROOT_PATH . '/app/helpers.php';
date_default_timezone_set(app_timezone());
require_once ROOT_PATH . '/app/Auth.php';
require_once ROOT_PATH . '/app/Services/UploadService.php';
require_once ROOT_PATH . '/app/Services/ImportService.php';
require_once ROOT_PATH . '/app/Services/NotificationService.php';
require_once ROOT_PATH . '/app/Services/DepreciationService.php';
require_once ROOT_PATH . '/app/Services/BarcodeService.php';
require_once ROOT_PATH . '/app/Services/AssetService.php';
require_once ROOT_PATH . '/app/Router.php';
