<h2><?php echo htmlspecialchars($auction['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
<p><?php echo nl2br(htmlspecialchars($auction['description'], ENT_QUOTES, 'UTF-8')); ?></p>
<p>This auction is scheduled to begin on
    <?php echo htmlspecialchars($auction['starts_at'], ENT_QUOTES, 'UTF-8'); ?>.
    Bidding is not yet available.</p>

<?php if ($signedIn) { ?>
    <form action="interest.php" method="post">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />
        <input type="hidden" name="auction_id" value="<?php echo (int) $auction['id']; ?>" />
        <p><input type="checkbox" name="request_reminder" id="request-reminder" value="1" />
            <label for="request-reminder">Email me a reminder before the auction</label></p>
        <input type="submit" value="Register interest" />
    </form>
<?php } else { ?>
    <p><a href="login.php">Sign in</a> to register interest in this auction.</p>
<?php } ?>
