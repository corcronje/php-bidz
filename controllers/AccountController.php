<?php

class AccountController
{
    var $model;
    var $termsVersion;

    function AccountController($model)
    {
        $this->model = $model;
        $this->termsVersion = ACCOUNT_TERMS_VERSION;
    }

    function __construct($model)
    {
        $this->AccountController($model);
    }

    function validateRegistration($input, &$data)
    {
        $data = array();
        $errors = array();
        $limits = array('first_name' => 100, 'last_name' => 100, 'email' => 190,
            'company' => 190, 'phone' => 50, 'address_line1' => 190,
            'address_line2' => 190, 'city' => 100, 'region' => 100,
            'postal_code' => 30, 'country' => 100);
        $required = array('first_name', 'last_name', 'email', 'phone', 'address_line1', 'city', 'country');
        foreach ($limits as $field => $limit) {
            $data[$field] = isset($input[$field]) && is_string($input[$field]) ? trim($input[$field]) : '';
            if (($data[$field] === '' && in_array($field, $required)) || strlen($data[$field]) > $limit) {
                $errors[] = 'Please provide a valid ' . str_replace('_', ' ', $field) . ' (maximum ' . $limit . ' bytes).';
            }
            if (preg_match('/[\x00-\x1F\x7F]/', $data[$field])) {
                $errors[] = 'Please remove control characters from ' . str_replace('_', ' ', $field) . '.';
            }
        }
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please provide a valid email address.';
        }
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
        $confirmation = isset($input['password_confirm']) && is_string($input['password_confirm']) ? $input['password_confirm'] : '';
        if (strlen($password) < 8 || strlen($password) > 72 || strpos($password, "\0") !== false) {
            $errors[] = 'Password must be 8 to 72 bytes and contain no NUL characters.';
        }
        if ($password !== $confirmation) {
            $errors[] = 'Passwords do not match.';
        }
        if (!isset($input['terms']) || $input['terms'] !== '1' ||
            !isset($input['terms_version']) || $input['terms_version'] !== $this->termsVersion) {
            $errors[] = 'Please accept the current terms.';
        }
        return $errors;
    }

    function register($input, &$data)
    {
        $errors = $this->validateRegistration($input, $data);
        if (count($errors)) {
            return $errors;
        }
        try {
            if ($this->model->findByEmail($data['email'])) {
                return array('An account already uses this email address.');
            }
            $hash = account_password_hash($input['password']);
            $this->model->createBidder($data, $hash, $this->termsVersion);
        } catch (Exception $e) {
            account_log_exception('registration', $e);
            return array('Account could not be saved due to a system or database error. Please try again.');
        }
        return array();
    }

    function login($input)
    {
        $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
        if ($email === '' || strlen($email) > 190 || strlen($password) > 72 || strpos($password, "\0") !== false) {
            return 'Invalid email or password, or account is blocked.';
        }
        try {
            $user = $this->model->findByEmail($email);
            if (!$user || !account_password_verify($password, $user['password_hash']) ||
                !account_is_active($user)) {
                return 'Invalid email or password, or account is blocked.';
            }
            account_sign_in($user);
        } catch (Exception $e) {
            account_log_exception('sign in', $e);
            return 'Sign in failed due to a system or database error. Please try again.';
        }
        return '';
    }
}
