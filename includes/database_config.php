<?php

function bidz_database_config()
{
    $defaults = array(
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'bidz',
        'username' => 'bidz',
        'password' => ''
    );
    $environment = array(
        'host' => 'BIDZ_DB_HOST',
        'port' => 'BIDZ_DB_PORT',
        'database' => 'BIDZ_DB_NAME',
        'username' => 'BIDZ_DB_USER',
        'password' => 'BIDZ_DB_PASSWORD'
    );
    foreach ($environment as $key => $name) {
        $value = getenv($name);
        if ($value !== false) {
            $defaults[$key] = $value;
        }
    }

    $file = dirname(dirname(__FILE__)) . '/config/database.php';
    if (file_exists($file)) {
        $local = require $file;
        if (!is_array($local)) {
            throw new Exception('Database config must return an array.');
        }
        $defaults = array_merge($defaults, $local);
    }

    foreach (array('host', 'database', 'username') as $key) {
        if (!is_string($defaults[$key]) || $defaults[$key] === '') {
            throw new Exception('Invalid database config: ' . $key);
        }
    }
    if (strpos($defaults['host'], ';') !== false ||
        strpos($defaults['database'], ';') !== false ||
        !is_string($defaults['password']) ||
        !is_numeric($defaults['port']) ||
        (string)(int)$defaults['port'] !== (string)$defaults['port'] ||
        (int)$defaults['port'] < 1 || (int)$defaults['port'] > 65535) {
        throw new Exception('Invalid database connection settings.');
    }
    return $defaults;
}
