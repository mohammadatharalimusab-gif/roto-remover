<?php
// Router for PHP built-in server (used by start.sh instead of artisan serve,
// so -d upload limits actually reach the serving process).
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if ($uri !== '/' && file_exists(__DIR__.'/public'.$uri)) {
    return false;
}
require_once __DIR__.'/public/index.php';
