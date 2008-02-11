<?php
if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit('Command line only.');
}
if ($argc !== 1) {
    fwrite(STDERR, "Do not pass arguments; enter administrator identity on standard input.\n");
    exit(1);
}
require_once dirname(dirname(__FILE__)) . '/includes/account_helpers.php';
require_once dirname(dirname(__FILE__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__FILE__)) . '/models/AdminProvisioner.php';

function admin_read_identity($label)
{
    fwrite(STDERR, $label . ': ');
    $value = fgets(STDIN, 4096);
    if ($value === false || (substr($value, -1) !== "\n" && !feof(STDIN))) {
        throw new Exception('Invalid identity input.');
    }
    return trim($value);
}

try {
    $firstName = admin_read_identity('First name');
    $lastName = admin_read_identity('Last name');
    $email = admin_read_identity('Email');
    $provisioner = new AdminProvisioner(Database::getConnection());
    $password = $provisioner->createFirst($firstName, $lastName, $email);
    echo "Administrator created. One-time password: " . $password . "\n";
} catch (Exception $e) {
    account_log_exception('administrator provisioning', $e);
    fwrite(STDERR, "Administrator provisioning failed. Check identity, existing administrators and server logs.\n");
    exit(1);
}
