<?php

class AdminBidderController
{
    var $model;

    function AdminBidderController($model) { $this->model = $model; }
    function __construct($model) { $this->AdminBidderController($model); }

    static function searchTerm($input)
    {
        if (!array_key_exists('search', $input)) {
            return '';
        }
        if (!is_string($input['search'])) {
            throw new InvalidArgumentException('Invalid bidder search.');
        }
        return trim($input['search']);
    }

    static function statusFilter($input)
    {
        if (!array_key_exists('blocked', $input)) {
            return '';
        }
        if (!is_string($input['blocked']) ||
            !in_array($input['blocked'], array('', '0', '1'), true)) {
            throw new InvalidArgumentException('Invalid bidder status filter.');
        }
        return $input['blocked'];
    }

    function validId($id)
    {
        return is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/D', $id);
    }

    function validPost($method, $input)
    {
        return $method === 'POST' && Csrf::validate(isset($input['csrf']) ? $input['csrf'] : null);
    }

    function validate($input, &$data)
    {
        $limits = array('first_name' => 100, 'last_name' => 100, 'email' => 190,
            'company' => 190, 'phone' => 50, 'address_line1' => 190,
            'address_line2' => 190, 'city' => 100, 'region' => 100,
            'postal_code' => 30, 'country' => 100);
        $required = array('first_name', 'last_name', 'email', 'phone', 'address_line1', 'city', 'country');
        $data = array();
        $errors = array();
        foreach ($limits as $field => $limit) {
            $invalidType = isset($input[$field]) && !is_string($input[$field]);
            $data[$field] = !$invalidType && isset($input[$field]) ? trim($input[$field]) : '';
            if ($invalidType || ($data[$field] === '' && in_array($field, $required)) ||
                strlen($data[$field]) > $limit || preg_match('/[\x00-\x1F\x7F]/', $data[$field])) {
                $errors[] = 'Please provide a valid ' . str_replace('_', ' ', $field) . ' (maximum ' . $limit . ' bytes; no control characters).';
            }
        }
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please provide a valid email address.';
        }
        return $errors;
    }

    function save($method, $input, $id, &$data)
    {
        if (!$this->validPost($method, $input)) {
            return array('Invalid request or expired form.');
        }
        if (!$this->validId($id) || !$this->model->find($id)) {
            return array('Bidder not found.');
        }
        $errors = $this->validate($input, $data);
        if (count($errors)) { return $errors; }
        if ($this->model->emailInUse($data['email'], $id)) {
            return array('An account already uses this email address.');
        }
        $this->model->update($id, $data);
        return array();
    }

    function changeStatus($method, $input, $id)
    {
        if (!$this->validPost($method, $input)) { return 'Invalid request or expired form.'; }
        if (!$this->validId($id) || !$this->model->find($id)) { return 'Bidder not found.'; }
        if (!isset($input['blocked']) || !is_string($input['blocked']) ||
            ($input['blocked'] !== '0' && $input['blocked'] !== '1')) {
            return 'Invalid status.';
        }
        $this->model->setBlocked($id, (int) $input['blocked']);
        return '';
    }
}
