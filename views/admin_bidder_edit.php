<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Edit bidder</title></head>
<body>
<h1>Edit bidder</h1>
<?php if (count($errors)) { ?><ul><?php foreach ($errors as $error) { ?><li><?php echo account_escape($error); ?></li><?php } ?></ul><?php } ?>
<form action="admin_bidder_edit.php?id=<?php echo account_escape($id); ?>" method="post">
<input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>">
<?php
$fields = array('first_name' => 'First name', 'last_name' => 'Last name',
    'email' => 'Email', 'company' => 'Company (optional)', 'phone' => 'Contact phone',
    'address_line1' => 'Physical address line 1', 'address_line2' => 'Address line 2 (optional)',
    'city' => 'City', 'region' => 'Region (optional)', 'postal_code' => 'Postal code (optional)',
    'country' => 'Country');
foreach ($fields as $field => $label) { ?>
<p><label><?php echo account_escape($label); ?> <input type="text" name="<?php echo account_escape($field); ?>" value="<?php echo account_escape(isset($data[$field]) ? (string) $data[$field] : ''); ?>"></label></p>
<?php } ?>
<p><button type="submit">Save</button></p>
</form>
<p><a href="admin_bidders.php">Back to bidders</a></p>
</body>
</html>
