<?php

class Database
{
    private static $connection = null;

    public static function getConnection()
    {
        if (self::$connection === null) {
            $config = bidz_database_config();
            $dsn = 'mysql:host=' . $config['host'] .
                ';port=' . (int)$config['port'] .
                ';dbname=' . $config['database'];
            $connection = new PDO($dsn, $config['username'], $config['password']);
            $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $connection->exec('SET NAMES utf8');
            self::$connection = $connection;
        }
        return self::$connection;
    }
}
