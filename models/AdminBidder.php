<?php

class AdminBidder
{
    var $db;

    function AdminBidder($db) { $this->db = $db; }
    function __construct($db) { $this->AdminBidder($db); }

    function query($sql, $parameters)
    {
        $statement = $this->db->prepare($sql);
        if (!$statement || !$statement->execute($parameters)) {
            throw new Exception('Bidder database operation failed.');
        }
        return $statement;
    }

    function all()
    {
        $statement = $this->query("SELECT id, first_name, last_name, email, company, phone, address_line1, address_line2, city, region, postal_code, country, is_blocked FROM users WHERE role = ? ORDER BY last_name, first_name, id", array('bidder'));
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    function find($id)
    {
        $statement = $this->query("SELECT id, first_name, last_name, email, company, phone, address_line1, address_line2, city, region, postal_code, country, is_blocked FROM users WHERE id = ? AND role = ?", array($id, 'bidder'));
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    function emailInUse($email, $id)
    {
        $statement = $this->query('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1', array($email, $id));
        return (bool) $statement->fetch(PDO::FETCH_ASSOC);
    }

    function update($id, $data)
    {
        $this->query('UPDATE users SET first_name = ?, last_name = ?, email = ?, company = ?, phone = ?, address_line1 = ?, address_line2 = ?, city = ?, region = ?, postal_code = ?, country = ?, updated_at = ? WHERE id = ? AND role = ?', array(
            $data['first_name'], $data['last_name'], $data['email'], $data['company'],
            $data['phone'], $data['address_line1'], $data['address_line2'], $data['city'],
            $data['region'], $data['postal_code'], $data['country'], gmdate('Y-m-d H:i:s'), $id, 'bidder'));
    }

    function setBlocked($id, $blocked)
    {
        $this->query('UPDATE users SET is_blocked = ?, updated_at = ? WHERE id = ? AND role = ?', array($blocked, gmdate('Y-m-d H:i:s'), $id, 'bidder'));
    }
}
