<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Bidder registration</title></head>
<body>
<h1>Bidder registration</h1>
<?php if (count($errors)) { ?>
<ul><?php foreach ($errors as $error) { ?><li><?php echo account_escape($error); ?></li><?php } ?></ul>
<?php } ?>
<form action="register.php" method="post">
<input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>">
<input type="hidden" name="terms_version" value="<?php echo account_escape($accountController->termsVersion); ?>">
<p><label>First name <input type="text" name="first_name" value="<?php echo account_escape($data['first_name']); ?>"></label></p>
<p><label>Last name <input type="text" name="last_name" value="<?php echo account_escape($data['last_name']); ?>"></label></p>
<p><label>Email <input type="text" name="email" value="<?php echo account_escape($data['email']); ?>"></label></p>
<p><label>Company (optional) <input type="text" name="company" value="<?php echo account_escape($data['company']); ?>"></label></p>
<p><label>Physical address line 1 <input type="text" name="address_line1" value="<?php echo account_escape($data['address_line1']); ?>"></label></p>
<p><label>Address line 2 (optional) <input type="text" name="address_line2" value="<?php echo account_escape($data['address_line2']); ?>"></label></p>
<p><label>City <input type="text" name="city" value="<?php echo account_escape($data['city']); ?>"></label></p>
<p><label>Region (optional) <input type="text" name="region" value="<?php echo account_escape($data['region']); ?>"></label></p>
<p><label>Postal code (optional) <input type="text" name="postal_code" value="<?php echo account_escape($data['postal_code']); ?>"></label></p>
<p><label>Country <input type="text" name="country" value="<?php echo account_escape($data['country']); ?>"></label></p>
<p><label>Contact phone <input type="text" name="phone" value="<?php echo account_escape($data['phone']); ?>"></label></p>
<p><label>Password <input type="password" name="password"></label> (8 to 72 bytes)</p>
<p><label>Confirm password <input type="password" name="password_confirm"></label></p>
<h2>Terms (version <?php echo account_escape($accountController->termsVersion); ?>)</h2>
<?php require dirname(__FILE__) . '/terms.php'; ?>
<p><label><input type="checkbox" name="terms" value="1"> I accept these terms.</label></p>
<p><button type="submit">Register</button></p>
</form>
<p><a href="login.php">Sign in</a></p>
</body>
</html>
