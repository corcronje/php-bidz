<?php if (isset($errors) && count($errors) > 0) { ?>
    <div class="error">
        <p>Please correct the following:</p>
        <ul>
        <?php foreach ($errors as $error) { ?>
            <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li>
        <?php } ?>
        </ul>
    </div>
<?php } ?>

<?php if (isset($notice) && $notice != '') { ?>
    <div class="message">
        <p><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
    </div>
<?php } ?>
