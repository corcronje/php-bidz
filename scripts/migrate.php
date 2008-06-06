<?php

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.\n");
}

require_once dirname(dirname(__FILE__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__FILE__)) . '/includes/migration_sql.php';

try {
    $directory = dirname(dirname(__FILE__)) . '/migrations';
    $handle = opendir($directory);
    if ($handle === false) {
        throw new Exception('Cannot open migrations directory.');
    }
    $files = array();
    while (($file = readdir($handle)) !== false) {
        if (substr($file, -4) === '.sql') {
            if (strlen($file) > 190 || !preg_match('/^[0-9]{3}_[a-z0-9_]+\.sql$/', $file)) {
                throw new Exception('Invalid migration filename: ' . $file);
            }
            $files[] = $file;
        }
    }
    closedir($handle);
    sort($files, SORT_STRING);
    $contents = array();
    $statements = array();
    foreach ($files as $file) {
        $contents[$file] = file_get_contents($directory . '/' . $file);
        if ($contents[$file] === false) {
            throw new Exception('Cannot read migration: ' . $file);
        }
        $statements[$file] = bidz_sql_statements($contents[$file]);
        if (count($statements[$file]) === 0) {
            throw new Exception('Empty migration: ' . $file);
        }
    }

    $db = Database::getConnection();
    $result = $db->query('SELECT DATABASE()');
    $databaseName = $result->fetchColumn();
    $lockName = 'bidz_migrate_' . sha1($databaseName);
    $lock = $db->query('SELECT GET_LOCK(' . $db->quote($lockName) . ', 0)');
    if ((int)$lock->fetchColumn() !== 1) {
        throw new Exception('Could not acquire the migration lock.');
    }
    $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (' .
        'filename VARCHAR(190) NOT NULL PRIMARY KEY, ' .
        'checksum CHAR(40) NOT NULL, applied_at DATETIME NOT NULL' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8');
    $result = $db->query('SELECT filename, checksum FROM schema_migrations ORDER BY filename');
    $rows = $result->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $index => $row) {
        if (!isset($files[$index]) || $files[$index] !== $row['filename'] ||
            sha1($contents[$files[$index]]) !== $row['checksum']) {
            throw new Exception('Migration history differs from the files; stop and investigate.');
        }
    }
    $insert = $db->prepare('INSERT INTO schema_migrations (filename, checksum, applied_at) VALUES (?, ?, ?)');
    for ($i = count($rows); $i < count($files); $i++) {
        $file = $files[$i];
        echo 'Applying ' . $file . "\n";
        foreach ($statements[$file] as $statement) {
            $db->exec($statement);
        }
        $insert->execute(array($file, sha1($contents[$file]), gmdate('Y-m-d H:i:s')));
        echo 'Applied ' . $file . "\n";
    }
    $db->query('SELECT RELEASE_LOCK(' . $db->quote($lockName) . ')');
    echo "Migrations complete.\n";
} catch (Exception $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
