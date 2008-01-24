<?php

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
