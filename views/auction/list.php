<h2><?php echo htmlspecialchars($pageHeading, ENT_QUOTES, 'UTF-8'); ?></h2>
<form action="index.php" method="get">
    <label for="search">Search auction titles and descriptions</label>
    <input type="text" name="search" id="search" value="<?php echo htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8'); ?>" />
    <input type="submit" value="Search" />
</form>

<?php if (count($auctions) == 0) { ?>
    <p>No auctions are available at this time.</p>
<?php } else { ?>
    <table summary="Auctions and their scheduled start times">
        <thead>
            <tr>
                <th scope="col">Auction</th>
                <th scope="col">Description</th>
                <th scope="col">Start time</th>
                <th scope="col">Availability</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($auctions as $auction) { ?>
            <tr>
                <td><?php echo htmlspecialchars($auction['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo nl2br(htmlspecialchars($auction['description'], ENT_QUOTES, 'UTF-8')); ?></td>
                <td><?php echo htmlspecialchars($auction['starts_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td>
                    <?php if ($auction['status'] == 'active') { ?>
                        <a href="auction.php?id=<?php echo (int) $auction['id']; ?>">View auction</a>
                    <?php } elseif ($auction['status'] == 'upcoming') { ?>
                        <a href="auction.php?id=<?php echo (int) $auction['id']; ?>">View details</a>
                        <br />Bidding opens at the scheduled start time.
                    <?php } else { ?>
                        Auction closed.
                    <?php } ?>
                </td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
<?php } ?>
