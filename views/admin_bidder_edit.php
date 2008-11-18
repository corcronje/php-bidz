<h2>Edit bidder</h2>
<?php if (count($errors)) { ?>
<div class="error">
<ul><?php foreach ($errors as $error) { ?><li><?php echo account_escape($error); ?></li><?php } ?></ul>
</div>
<?php } ?>
<form action="admin_bidder_edit.php?id=<?php echo account_escape($id); ?>" method="post">
<div><input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>" /></div>
<?php
$fields = array('first_name' => 'First name', 'last_name' => 'Last name',
    'email' => 'Email', 'company' => 'Company (optional)', 'phone' => 'Contact phone',
    'address_line1' => 'Physical address line 1', 'address_line2' => 'Address line 2 (optional)',
    'city' => 'City', 'region' => 'Region (optional)', 'postal_code' => 'Postal code (optional)',
    'country' => 'Country');
foreach ($fields as $field => $label) { ?>
<p><label for="<?php echo account_escape($field); ?>"><?php echo account_escape($label); ?></label>
<input type="text" id="<?php echo account_escape($field); ?>" name="<?php echo account_escape($field); ?>" value="<?php echo account_escape(isset($data[$field]) ? (string) $data[$field] : ''); ?>" /></p>
<?php } ?>
<p><button type="submit">Save</button></p>
</form>
<p><a href="admin_bidders.php">Back to bidders</a></p>
