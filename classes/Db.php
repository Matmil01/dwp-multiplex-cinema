<?php
// The one place that opens the connection to the database.

class Db
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        // Only the very first call enters this block; afterwards kept in $connection.
        if (self::$connection === null) {
            $db = (require __DIR__ . '/../config/config.php')['db'];
            $dsn = "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4";

            self::$connection = new PDO($dsn, $db['user'], $db['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Make MySQL’s idea of “now” line up with the website’s local time.
        // Uses PHP's clock, so MySQL doesn't need extra time-zone data installed.
                Pdo\Mysql::ATTR_INIT_COMMAND => "SET time_zone = '" . date('P') . "'",
            ]);
        }

        return self::$connection;
    }
}
