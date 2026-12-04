<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
if (!is_file(ROOT.'/vendor/autoload.php')) { http_response_code(500); exit('Uruchom: composer install'); }
require ROOT.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(ROOT)->safeLoad();
$prod = (env('APP_ENV', 'production') === 'production');
ini_set('display_errors', $prod ? '0' : '1');
ini_set('log_errors', '1');
ini_set('error_log', ROOT.'/storage/logs/php.log');
error_reporting(E_ALL);
set_exception_handler(function (Throwable $e) {
    error_log((string)$e);
    http_response_code(500);
    if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Błąd serwera. Spróbuj ponownie.']);
    } else {
        echo 'Wystąpił błąd. Spróbuj ponownie później.';
    }
});
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if ($https) header('Strict-Transport-Security: max-age=31536000');
ini_set('session.use_strict_mode', '1');
session_name('aurahost');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
