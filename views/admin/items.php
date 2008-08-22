<?php require dirname(__FILE__) . '/header.php'; ?>
<p><a href="item-create.php">Create item</a></p>
<form action="items.php" method="get">
<label for="search">Search title, description, manufacturer, model, serial number or manufacture year</label>
<input type="text" id="search" name="search" value="<?php echo itemEscape($search); ?>" />
<p>Serial numbers are searchable by administrators only and are not shown in this list or public auctions.</p>
<button type="submit">Search</button>
<?php if ($search !== '') { ?><a href="items.php">Clear search</a><?php } ?>
</form>
<?php if (!$items) { ?><p><?php echo $search !== '' ? 'No items match your search.' : 'No items found.'; ?></p><?php } else { ?>
<table summary="Equipment items"><thead><tr><th>ID</th><th>Title</th><th>Description</th><th>Manufacturer</th><th>Model</th><th>Manufacture year</th><th>Images</th><th>Action</th></tr></thead><tbody>
<?php foreach ($items as $item) { ?>
<tr><td><?php echo itemEscape($item['id']); ?></td><td><?php echo itemEscape($item['title']); ?></td><td><?php echo nl2br(itemEscape($item['description'])); ?></td><td><?php echo itemEscape($item['manufacturer']); ?></td><td><?php echo itemEscape($item['model']); ?></td><td><?php echo itemEscape($item['manufacture_year']); ?></td><td><?php echo (int) $item['image_count']; ?> / 5</td><td><a href="item-edit.php?id=<?php echo (int) $item['id']; ?>">Edit</a></td></tr>
<?php } ?></tbody></table><?php } ?>
<?php require dirname(__FILE__) . '/footer.php'; ?>
