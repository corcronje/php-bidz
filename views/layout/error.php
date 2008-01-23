<?php
$pageTitle = 'Unable to complete your request';
require dirname(__FILE__) . '/header.php';
?>
<h2>Unable to complete your request</h2>
<div class="error">
    <p><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></p>
</div>
<p><a href="index.php">Return to the auction list</a></p>
<?php require dirname(__FILE__) . '/footer.php'; ?>
