<?php

define('ACCOUNT_TERMS_VERSION', '1');
if (!defined('ACCOUNT_LOGIN_URL')) {
    define('ACCOUNT_LOGIN_URL', 'login.php');
}

function account_escape($value)
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function account_log_exception($context, $exception)
{
    $message = preg_replace('/[\x00-\x1F\x7F]/', ' ', $exception->getMessage());
    error_log('Account ' . $context . ': ' . get_class($exception) . ' (' .
        $exception->getCode() . '): ' . $message);
}

function account_random_bytes($length)
{
    $stream = @fopen('/dev/urandom', 'rb');
    if (!$stream) {
        throw new Exception('Secure random data is unavailable.');
    }
    $bytes = '';
    while (strlen($bytes) < $length && !feof($stream)) {
        $chunk = fread($stream, $length - strlen($bytes));
        if ($chunk === false || $chunk === '') {
            break;
        }
        $bytes .= $chunk;
    }
    fclose($stream);
    if (strlen($bytes) !== $length) {
        throw new Exception('Secure random data is unavailable.');
    }
    return $bytes;
}

function account_constant_time_equals($expected, $actual)
{
    if (!is_string($expected) || !is_string($actual) || strlen($expected) !== strlen($actual)) {
        return false;
    }
    $difference = 0;
    for ($i = 0; $i < strlen($expected); $i++) {
        $difference |= ord($expected[$i]) ^ ord($actual[$i]);
    }
    return $difference === 0;
}

function account_start_session()
{
    $secure = isset($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off'
        && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== '0';
    if (session_id() === '') {
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_set_cookie_params(0, '/', '', $secure, true);
        session_cache_limiter('nocache');
    }
    $params = session_get_cookie_params();
    if (!ini_get('session.use_only_cookies') || ini_get('session.use_trans_sid') ||
        empty($params['httponly']) || ($secure && empty($params['secure']))) {
        return false;
    }
    if (session_id() !== '') {
        return true;
    }
    return session_start();
}

function account_csrf_token()
{
    if (!isset($_SESSION['account_csrf'])) {
        $_SESSION['account_csrf'] = bin2hex(account_random_bytes(32));
    }
    return $_SESSION['account_csrf'];
}

function account_csrf_valid($token)
{
    return isset($_SESSION['account_csrf']) &&
        account_constant_time_equals($_SESSION['account_csrf'], $token);
}

function account_password_hash($password)
{
    if (!defined('CRYPT_BLOWFISH') || !CRYPT_BLOWFISH) {
        throw new Exception('Password hashing is unavailable.');
    }
    $encoded = strtr(base64_encode(account_random_bytes(16)),
        'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/',
        './ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789');
    $salt = '$2a$12$' . substr($encoded, 0, 22);
    $hash = crypt($password, $salt);
    if (strlen($hash) !== 60 || substr($hash, 0, 29) !== $salt) {
        throw new Exception('Password hashing is unavailable.');
    }
    return $hash;
}

function account_password_verify($password, $hash)
{
    if (!is_string($password) || strlen($password) > 72 ||
        strpos($password, "\0") !== false || !is_string($hash) ||
        !preg_match('/^\$2a\$12\$[.\/A-Za-z0-9]{53}$/D', $hash)) {
        return false;
    }
    return account_constant_time_equals($hash, crypt($password, $hash));
}

function account_sign_in($user)
{
    if (!session_regenerate_id(true)) {
        throw new Exception('Could not secure the session.');
    }
    $_SESSION = array();
    $_SESSION['account_user_id'] = $user['id'];
}

function account_sign_out()
{
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'],
            $params['domain'], $params['secure'], $params['httponly']);
    }
    return session_destroy();
}

function account_is_active($user)
{
    return is_array($user) && isset($user['is_blocked']) &&
        (string) $user['is_blocked'] === '0';
}

/* Protected pages must call this on every request to recheck status and role. */
function account_current_user($model)
{
    if (!isset($_SESSION['account_user_id'])) {
        return false;
    }
    $user = $model->findById($_SESSION['account_user_id']);
    if (!account_is_active($user)) {
        unset($_SESSION['account_user_id']);
        return false;
    }
    return $user;
}

function account_require_login($model)
{
    $user = account_current_user($model);
    if (!$user) {
        header('Location: ' . ACCOUNT_LOGIN_URL);
        exit;
    }
    return $user;
}

function account_require_role($model, $role)
{
    $user = account_require_login($model);
    if ($user['role'] !== $role) {
        header('HTTP/1.1 403 Forbidden');
        exit('Access denied.');
    }
    return $user;
}

class Auth
{
    static function requireLogin()
    {
        if (!isset($GLOBALS['accountModel']) || !is_object($GLOBALS['accountModel'])) {
            throw new Exception('Account service is not initialized.');
        }
        return account_require_login($GLOBALS['accountModel']);
    }

    static function requireAdmin()
    {
        if (!isset($GLOBALS['accountModel']) || !is_object($GLOBALS['accountModel'])) {
            throw new Exception('Account service is not initialized.');
        }
        return account_require_role($GLOBALS['accountModel'], 'admin');
    }
}

class Csrf
{
    static function getToken()
    {
        return account_csrf_token();
    }

    static function validate($token)
    {
        return account_csrf_valid($token);
    }
}
