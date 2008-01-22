<?php

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.\n");
}

require_once dirname(dirname(__FILE__)) . '/includes/bootstrap.php';

/*
 * Split ordinary SQL statements while preserving quoted strings and identifiers.
 * Stored routines and client-side DELIMITER commands are not supported.
 */
function bidz_sql_statements($sql)
{
    $statements = array();
    $statement = '';
    $state = 'normal';
    $length = strlen($sql);
    for ($i = 0; $i < $length; $i++) {
        $c = $sql[$i];
        $next = $i + 1 < $length ? $sql[$i + 1] : '';
        if ($state === 'line') {
            if ($c === "\n" || $c === "\r") {
                $state = 'normal';
                $statement .= ' ';
            }
        } elseif ($state === 'block') {
            if ($c === '*' && $next === '/') {
                $state = 'normal';
                $statement .= ' ';
                $i++;
            }
        } elseif ($state !== 'normal') {
            $statement .= $c;
            if ($c === '\\') {
                throw new Exception('Backslashes in quoted migration SQL are not supported.');
            } elseif ($c === $state) {
                if ($next === $state) {
                    $statement .= $next;
                    $i++;
                } else {
                    $state = 'normal';
                }
            }
        } elseif ($c === "'" || $c === '"' || $c === '`') {
            $state = $c;
            $statement .= $c;
        } elseif ($c === '#' || ($c === '-' && $next === '-' &&
            ($i + 2 >= $length || ord($sql[$i + 2]) <= 32))) {
            $state = 'line';
            if ($c === '-') {
                $i++;
            }
        } elseif ($c === '/' && $next === '*') {
            if ($i + 2 < $length && $sql[$i + 2] === '!') {
                throw new Exception('MySQL executable comments are not supported.');
            }
            $state = 'block';
            $i++;
        } elseif ($c === ';') {
            if (trim($statement) !== '') {
                $statements[] = trim($statement);
            }
            $statement = '';
        } else {
            $statement .= $c;
        }
    }
    if ($state !== 'normal' && $state !== 'line') {
        throw new Exception('Unterminated quote or comment in migration.');
    }
    if (trim($statement) !== '') {
        throw new Exception('Every migration statement must end with a semicolon.');
    }
    return $statements;
}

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
