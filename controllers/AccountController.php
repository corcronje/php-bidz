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

    /**
     * Verify the current password before replacing the account's stored hash.
     */
    function changePassword($method, $input)
    {
        if ($method !== 'POST') {
            return array('Password changes require POST.');
        }
        if (!Csrf::validate(isset($input['csrf']) ? $input['csrf'] : null)) {
            return array('Your form expired. Please try again.');
        }
        $current = isset($input['current_password']) && is_string($input['current_password']) ? $input['current_password'] : '';
        $password = isset($input['new_password']) && is_string($input['new_password']) ? $input['new_password'] : '';
        $confirmation = isset($input['password_confirm']) && is_string($input['password_confirm']) ? $input['password_confirm'] : '';
        $errors = array();
        if ($current === '' || strlen($current) > 72 || strpos($current, "\0") !== false) {
            $errors[] = 'Please provide a valid current password.';
        }
        if (strlen($password) < 8 || strlen($password) > 72 || strpos($password, "\0") !== false) {
            $errors[] = 'New password must be 8 to 72 bytes and contain no NUL characters.';
        }
        if ($password !== $confirmation) {
            $errors[] = 'New passwords do not match.';
        }
        if (count($errors)) {
            return $errors;
        }
        try {
            $user = account_current_user($this->model);
            if (!$user) {
                return array('Please sign in again before changing your password.');
            }
            $credentials = $this->model->findPasswordById($user['id']);
            if (!$credentials || !account_password_verify($current, $credentials['password_hash'])) {
                return array('Current password is incorrect.');
            }
            $hash = account_password_hash($password);
            if (!$this->model->changePassword($user['id'], $credentials['password_hash'], $hash)) {
                return array('Password was not changed. Please sign in again and retry.');
            }
        } catch (Exception $e) {
            // Database diagnostics can contain bound password hashes; do not log them.
            return array('Password could not be changed due to a system or database error. Please try again.');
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
