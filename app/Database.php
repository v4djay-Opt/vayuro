<?php
declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;
    public static function pdo(): PDO
    {
        if (!self::$pdo) {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', env('DB_HOST','127.0.0.1'), env('DB_PORT','3306'), env('DB_DATABASE','vayuro'));
            self::$pdo = new PDO($dsn, env('DB_USERNAME','root'), env('DB_PASSWORD',''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$pdo->exec("SET time_zone = '+00:00'");
        }
        return self::$pdo;
    }
}
function db(): PDO { return Database::pdo(); }
