<?php
/**
 * Database helper using MySQLi
 */

class Database {
    private static ?mysqli $connection = null;

    public static function getConnection(): mysqli {
        if (self::$connection === null) {
            $config = require __DIR__ . '/../config.php';
            $dbConf = $config['database'];

            // Enable mysqli exceptions
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

            try {
                self::$connection = new mysqli(
                    $dbConf['host'],
                    $dbConf['user'],
                    $dbConf['password'],
                    $dbConf['dbname'],
                    $dbConf['port']
                );
                self::$connection->set_charset($dbConf['charset']);
            } catch (mysqli_sql_exception $e) {
                // If in web context and DB not yet reachable, handle gracefully
                error_log("FOSSCOMM Database Connection Error: " . $e->getMessage());
                throw $e;
            }
        }
        return self::$connection;
    }
}
