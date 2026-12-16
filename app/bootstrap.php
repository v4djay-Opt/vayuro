<?php
declare(strict_types=1);

spl_autoload_register(function (string $class): void {
    foreach ([__DIR__ . '/' . $class . '.php', __DIR__ . '/Services/' . $class . '.php', __DIR__ . '/Controllers/' . $class . '.php'] as $file) {
        if (is_file($file)) require_once $file;
    }
});

foreach ([dirname(__DIR__) . '/.env', __DIR__ . '/env.production'] as $envFile) {
    if (!is_file($envFile)) continue;
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $kk=trim($k); $gv=getenv($kk); if (!isset($_ENV[$kk]) && ($gv===false || $gv==='')) $_ENV[$kk] = trim($v);
    }
}
function env(string $key, mixed $default = null): mixed { return $_ENV[$key] ?? getenv($key) ?: $default; }
date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Kolkata'));
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/views.php';

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>env('SESSION_SECURE','false')==='true','path'=>'/']);
    session_start();
}
