<?php require dirname(__FILE__) . '/header.php'; ?>
<p><a href="item-create.php">Create item</a></p>
<?php if (!$items) { ?><p>No items found.</p><?php } else { ?>
<table summary="Equipment items"><thead><tr><th>Title</th><th>Description</th><th>Action</th></tr></thead><tbody>
<?php foreach ($items as $item) { ?>
<tr><td><?php echo itemEscape($item['title']); ?></td><td><?php echo nl2br(itemEscape($item['description'])); ?></td><td><a href="item-edit.php?id=<?php echo (int) $item['id']; ?>">Edit</a></td></tr>
<?php } ?></tbody></table><?php } ?>
<?php require dirname(__FILE__) . '/footer.php'; ?>
