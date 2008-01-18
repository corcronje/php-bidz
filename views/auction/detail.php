<h2><?php echo htmlspecialchars($auction['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
<p><?php echo nl2br(htmlspecialchars($auction['description'], ENT_QUOTES, 'UTF-8')); ?></p>
<p>Scheduled start: <?php echo htmlspecialchars($auction['starts_at'], ENT_QUOTES, 'UTF-8'); ?></p>

<?php if ($auction['status'] != 'active') { ?>
    <p class="message">Bidding is not open for this auction.</p>
<?php } ?>

<table summary="Equipment items, lot numbers and current bid information">
    <thead>
        <tr>
            <th scope="col">Lot</th>
            <th scope="col">Equipment</th>
            <th scope="col">Current bid</th>
            <th scope="col">Bid</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $item) { ?>
        <tr>
            <td><?php echo (int) $item['lot_number']; ?></td>
            <td>
                <strong><?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
                <p><?php echo nl2br(htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8')); ?></p>
                <?php foreach ($item['images'] as $image) { ?>
                    <img src="image.php?id=<?php echo (int) $image['id']; ?>"
                         alt="<?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>"
                         width="120" />
                <?php } ?>
            </td>
            <td>
                <?php if ($item['current_bid_cents'] === null) { ?>
                    No bids
                <?php } else { ?>
                    R <?php
                    $currentCents = (string) ((int) $item['current_bid_cents']);
                    $currentCents = str_pad($currentCents, 3, '0', STR_PAD_LEFT);
                    echo htmlspecialchars(substr($currentCents, 0, -2) . '.' . substr($currentCents, -2), ENT_QUOTES, 'UTF-8');
                    ?>
                <?php } ?>
            </td>
            <td>
                <?php if ($auction['status'] == 'active' && $item['status'] == 'open' && $canBid) { ?>
                    <form action="bid.php" method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>" />
                        <input type="hidden" name="item_id" value="<?php echo (int) $item['id']; ?>" />
                        <label for="bid-<?php echo (int) $item['id']; ?>">Your bid in rand (for example 1250.00)</label>
                        <input type="text" name="amount" id="bid-<?php echo (int) $item['id']; ?>" />
                        <input type="submit" value="Place bid" />
                    </form>
                <?php } elseif ($item['status'] != 'open') { ?>
                    This item is closed.
                <?php } elseif ($auction['status'] == 'active') { ?>
                    Sign in to bid.
                <?php } else { ?>
                    Not available for bidding.
                <?php } ?>
            </td>
        </tr>
    <?php } ?>
    </tbody>
</table>
