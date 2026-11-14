<?php

namespace App;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo) {
            return self::$pdo;
        }

        $dsn = 'mysql:host=' . ($_ENV['DB_HOST'] ?? '127.0.0.1')
            . ';port=' . ($_ENV['DB_PORT'] ?? '3306')
            . ';dbname=' . ($_ENV['DB_DATABASE'] ?? 'nsg_asset_management')
            . ';charset=utf8mb4';

        self::$pdo = new PDO($dsn, $_ENV['DB_USERNAME'] ?? 'root', $_ENV['DB_PASSWORD'] ?? '', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Keep DB session anchored to UTC so NOW() timestamps are uniform across servers
        self::$pdo->exec("SET time_zone = '+00:00'");

        return self::$pdo;
    }
}
