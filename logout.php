<?php
require_once dirname(__FILE__) . '/includes/account_helpers.php';

if (!account_start_session()) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('The session could not be started.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('HTTP/1.1 405 Method Not Allowed');
    header('Allow: POST');
    exit('Sign out requires a POST request.');
}
if (!account_csrf_valid(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
    header('HTTP/1.1 403 Forbidden');
    exit('Your form expired. Please try again.');
}
if (!account_sign_out()) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('The session could not be ended.');
}
header('Location: login.php');
exit;
