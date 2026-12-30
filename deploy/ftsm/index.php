<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Env;

define('LARAVEL_START', microtime(true));

// Kod aplikasi berada dalam folder ikom_app/, yang disekat daripada pelayar oleh .htaccess
if (file_exists($maintenance = __DIR__.'/ikom_app/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/ikom_app/vendor/autoload.php';

// Apache di Windows berkongsi pemboleh ubah persekitaran antara permintaan (dan antara aplikasi lain
// pada pelayan yang sama). Tanpa baris ini, .env kadang-kadang gagal dibaca atau bercampur.
Env::disablePutenv();

/** @var Application $app */
$app = require_once __DIR__.'/ikom_app/bootstrap/app.php';

// Folder ini ialah folder awam (css, js, pic)
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
