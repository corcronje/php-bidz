<?php

class AdminProvisioner
{
    var $db;

    function AdminProvisioner($db) { $this->db = $db; }
    function __construct($db) { $this->AdminProvisioner($db); }

    function query($sql, $parameters)
    {
        $statement = $this->db->prepare($sql);
        if (!$statement || !$statement->execute($parameters)) {
            throw new Exception('Administrator provisioning database operation failed.');
        }
        return $statement;
    }

    function validateIdentity($firstName, $lastName, $email)
    {
        foreach (array($firstName, $lastName, $email) as $value) {
            if (!is_string($value) || $value === '' || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                return false;
            }
        }
        return strlen($firstName) <= 100 && strlen($lastName) <= 100 &&
            strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    function createFirst($firstName, $lastName, $email)
    {
        if (!$this->validateIdentity($firstName, $lastName, $email)) {
            throw new Exception('Invalid administrator identity.');
        }
        $database = $this->query('SELECT DATABASE()', array())->fetchColumn();
        if (!is_string($database) || $database === '') {
            throw new Exception('No database selected.');
        }
        $lockName = 'bidz_admin_' . sha1($database);
        $locked = $this->query('SELECT GET_LOCK(?, 10)', array($lockName))->fetchColumn();
        if ((string) $locked !== '1') {
            throw new Exception('Unable to acquire administrator provisioning lock.');
        }
        $inTransaction = false;
        try {
            $this->query('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE', array());
            if (!$this->db->beginTransaction()) { throw new Exception('Could not start transaction.'); }
            $inTransaction = true;
            $existing = $this->query('SELECT id FROM users WHERE role = ? LIMIT 1 FOR UPDATE', array('admin'))->fetch(PDO::FETCH_ASSOC);
            if ($existing) { throw new Exception('An administrator already exists.'); }
            $password = base64_encode(account_random_bytes(24));
            $hash = account_password_hash($password);
            $now = gmdate('Y-m-d H:i:s');
            $this->query('INSERT INTO users (role, is_blocked, email, password_hash, first_name, last_name, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                array('admin', 0, $email, $hash, $firstName, $lastName, $now, $now));
            if (!$this->db->commit()) { throw new Exception('Could not commit administrator.'); }
            $inTransaction = false;
        } catch (Exception $e) {
            if ($inTransaction) { $this->db->rollBack(); }
            try { $this->query('SELECT RELEASE_LOCK(?)', array($lockName)); } catch (Exception $ignored) { }
            throw $e;
        }
        try { $this->query('SELECT RELEASE_LOCK(?)', array($lockName)); } catch (Exception $ignored) { }
        return $password;
    }
}
