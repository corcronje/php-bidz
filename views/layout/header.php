<?php
if (!isset($pageTitle)) {
    $pageTitle = 'Bidz';
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="en" xml:lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?> - Bidz</title>
    <link rel="stylesheet" type="text/css" href="assets/css/site.css" />
    <script type="text/javascript" src="assets/js/jquery-1.2.1.js"></script>
    <script type="text/javascript" src="assets/js/site.js"></script>
</head>
<body>
<div id="page">
    <a class="skip-link" href="#content">Skip to content</a>
    <div id="masthead">
        <h1><a href="index.php">Bidz</a></h1>
        <p>Equipment auctions for earthmoving, agriculture and mining</p>
    </div>
    <div id="navigation">
        <a href="index.php">Auctions</a>
        <?php if (isset($user) && is_array($user)) { ?>
        <a href="account.php">Account</a>
        <?php } else { ?>
        <a href="login.php">Sign in</a>
        <a href="register.php">Register</a>
        <?php } ?>
    </div>
    <div id="content" tabindex="-1">
