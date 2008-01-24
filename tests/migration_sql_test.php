<?php

require_once dirname(__FILE__) . '/../includes/migration_sql.php';

function bidz_migration_test_equal($expected, $actual, $message)
{
    if ($expected !== $actual) {
        throw new Exception($message);
    }
}

function bidz_migration_test_rejects($sql)
{
    try {
        bidz_sql_statements($sql);
    } catch (Exception $exception) {
        return;
    }
    throw new Exception('Expected migration SQL to be rejected.');
}

bidz_migration_test_equal(
    array("INSERT INTO names VALUES ('a;b')", 'SELECT `value` FROM sample'),
    bidz_sql_statements("INSERT INTO names VALUES ('a;b'); -- note\nSELECT `value` FROM sample;"),
    'Quoted semicolons or line comments were split incorrectly.'
);
bidz_migration_test_equal(
    array("SELECT 'it''s'"),
    bidz_sql_statements("SELECT 'it''s';"),
    'Doubled quote escaping was not preserved.'
);
bidz_migration_test_rejects('SELECT 1');
bidz_migration_test_rejects("SELECT 'unterminated;");
bidz_migration_test_rejects('/*!40101 SET NAMES utf8 */;');
