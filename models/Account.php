<?php

class Account
{
    var $db;

    function Account($db)
    {
        $this->db = $db;
    }

    function __construct($db)
    {
        $this->Account($db);
    }

    function findByEmail($email)
    {
        $statement = $this->db->prepare('SELECT id, email, password_hash, first_name, last_name, role, is_blocked FROM users WHERE email = ? LIMIT 1');
        if (!$statement || !$statement->execute(array($email))) {
            throw new Exception('Account lookup failed.');
        }
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    function findById($id)
    {
        $statement = $this->db->prepare('SELECT id, first_name, last_name, role, is_blocked FROM users WHERE id = ? LIMIT 1');
        if (!$statement || !$statement->execute(array($id))) {
            throw new Exception('Account lookup failed.');
        }
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    function createBidder($data, $hash, $termsVersion)
    {
        $statement = $this->db->prepare('INSERT INTO users (email, password_hash, first_name, last_name, company, phone, address_line1, address_line2, city, region, postal_code, country, role, is_blocked, terms_version, terms_accepted_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $now = gmdate('Y-m-d H:i:s');
        if (!$statement || !$statement->execute(array(
            $data['email'], $hash, $data['first_name'], $data['last_name'],
            $data['company'], $data['phone'], $data['address_line1'],
            $data['address_line2'], $data['city'], $data['region'],
            $data['postal_code'], $data['country'], 'bidder', 0,
            $termsVersion, $now, $now, $now
        ))) {
            throw new Exception('Account creation failed.');
        }
    }

    function findPasswordById($id)
    {
        $statement = $this->db->prepare('SELECT password_hash FROM users WHERE id = ? AND is_blocked = 0 LIMIT 1');
        if (!$statement || !$statement->execute(array($id))) {
            throw new Exception('Password lookup failed.');
        }
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    function changePassword($id, $oldHash, $newHash)
    {
        // Match the verified hash so a concurrent password change is not overwritten.
        $statement = $this->db->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ? AND password_hash = ? AND is_blocked = 0');
        if (!$statement || !$statement->execute(array($newHash, gmdate('Y-m-d H:i:s'), $id, $oldHash))) {
            throw new Exception('Password update failed.');
        }
        return $statement->rowCount() === 1;
    }
}
