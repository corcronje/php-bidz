<?php require dirname(__FILE__) . '/header.php'; ?>
<?php if ($errors) { ?><div class="error"><p>Please correct the following:</p><ul><?php foreach ($errors as $error) { ?><li><?php echo itemEscape($error); ?></li><?php } ?></ul></div><?php } ?>
<form action="<?php echo $id ? 'item-edit.php?id=' . (int) $id : 'item-create.php'; ?>" method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?php echo itemEscape($csrfToken); ?>" />
<p><label for="title">Title (required)</label><br /><input type="text" id="title" name="title" maxlength="190" value="<?php echo itemEscape($fields['title']); ?>" /></p>
<p><label for="description">Description</label><br /><textarea id="description" name="description" rows="6" cols="60"><?php echo itemEscape($fields['description']); ?></textarea></p>
<p><label for="manufacturer">Manufacturer</label><br /><input type="text" id="manufacturer" name="manufacturer" maxlength="100" value="<?php echo itemEscape($fields['manufacturer']); ?>" /></p>
<p><label for="model">Model</label><br /><input type="text" id="model" name="model" maxlength="100" value="<?php echo itemEscape($fields['model']); ?>" /></p>
<p><label for="serial_number">Serial number</label><br /><input type="text" id="serial_number" name="serial_number" maxlength="100" value="<?php echo itemEscape($fields['serial_number']); ?>" /></p>
<p><label for="manufacture_year">Manufacture year</label><br /><input type="text" id="manufacture_year" name="manufacture_year" maxlength="4" value="<?php echo itemEscape($fields['manufacture_year']); ?>" /></p>
<fieldset><legend>Add JPEG images</legend><p>Up to five images per item; maximum 10 MB each. Server upload and request limits also apply; add more images in a later save if necessary.</p>
<?php
$slots = 5 - count($images);
$serverSlots = (int) ini_get('max_file_uploads');
if ($serverSlots > 0) $slots = min($slots, $serverSlots);
for ($i = 1; $i <= $slots; $i++) { ?><p><label for="image_<?php echo $i; ?>">Image <?php echo $i; ?></label> <input type="file" id="image_<?php echo $i; ?>" name="image_<?php echo $i; ?>" /></p><?php } ?>
</fieldset><p><input type="submit" value="Save item" /></p></form>
<?php if ($id) { ?>
<h2>Existing images</h2>
<p>Images are shown in auction display order. Move a photo up to make it appear earlier; the first photo is shown first in auctions. Image moves are saved immediately.</p>
<?php if (!$images) { ?><p>No images.</p><?php } ?>
<?php foreach ($images as $imageIndex => $image) { ?>
<div><p><img src="item-image.php?id=<?php echo (int) $image['id']; ?>" alt="<?php echo itemEscape($fields['title']); ?>" width="120" /></p>
<?php if (count($images) > 1) { ?>
<form action="item-image-move.php" method="post">
<input type="hidden" name="csrf_token" value="<?php echo itemEscape($csrfToken); ?>" /><input type="hidden" name="item_id" value="<?php echo (int) $id; ?>" /><input type="hidden" name="image_id" value="<?php echo (int) $image['id']; ?>" />
<p><?php if ($imageIndex > 0) { ?><button type="submit" name="direction" value="up">Move up</button><?php } ?>
<?php if ($imageIndex < count($images) - 1) { ?><button type="submit" name="direction" value="down">Move down</button><?php } ?></p></form>
<?php } ?>
<form action="item-image-replace.php" method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?php echo itemEscape($csrfToken); ?>" /><input type="hidden" name="item_id" value="<?php echo (int) $id; ?>" /><input type="hidden" name="image_id" value="<?php echo (int) $image['id']; ?>" />
<p><label for="replace_<?php echo (int) $image['id']; ?>">Replacement JPEG</label> <input type="file" name="image" id="replace_<?php echo (int) $image['id']; ?>" /> <input type="submit" value="Replace image" /></p></form>
<form action="item-image-delete.php" method="post" class="confirm-delete"><input type="hidden" name="csrf_token" value="<?php echo itemEscape($csrfToken); ?>" /><input type="hidden" name="item_id" value="<?php echo (int) $id; ?>" /><input type="hidden" name="image_id" value="<?php echo (int) $image['id']; ?>" /><p><input type="submit" value="Delete image" /></p></form></div>
<?php } ?>
<h2>Delete item</h2><p>This deletes the item and its images.</p>
<form action="item-delete.php" method="post" class="confirm-delete"><input type="hidden" name="csrf_token" value="<?php echo itemEscape($csrfToken); ?>" /><input type="hidden" name="item_id" value="<?php echo (int) $id; ?>" /><p><input type="submit" value="Delete item" /></p></form>
<?php } ?>
<?php require dirname(__FILE__) . '/footer.php'; ?>
