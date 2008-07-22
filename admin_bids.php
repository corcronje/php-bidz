<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/includes/auction_init.php';
require_once dirname(__FILE__) . '/classes/Bidding.php';
require_once dirname(__FILE__) . '/controllers/AdminBiddingController.php';
try {
    $admin = Auth::requireAdmin();
    $bidding = new Bidding(Database::getConnection());
    $selectedAuction = array_key_exists('auction_id', $_GET) ? $_GET['auction_id'] : null;
    try {
        $selectedStatus = array_key_exists('status', $_GET) ? $_GET['status'] : '';
        if (!Bidding::validItemStatus($selectedStatus)) {
            throw new InvalidArgumentException('Invalid item status selection.');
        }
        $historySearch = array_key_exists('history_search', $_GET) ? $_GET['history_search'] : '';
        if (!is_string($historySearch)) {
            throw new InvalidArgumentException('Invalid bid history search.');
        }
        $historySearch = trim($historySearch);
        $bidding->selectAuction($selectedAuction);
    } catch (InvalidArgumentException $exception) {
        header('HTTP/1.1 400 Bad Request');
        $errorMessage = $exception->getMessage();
        require dirname(__FILE__) . '/views/layout/error.php';
        exit;
    }
    $auctions = $bidding->auctions();
    $errors = array();
    $confirmation = false;
    $message = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (!Csrf::validate(auction_input($_POST, 'csrf_token'))) {
                throw new InvalidArgumentException('Invalid security token.');
            }
            $itemId = auction_input($_POST, 'item_id');
            $action = auction_input($_POST, 'action');
            if (!AuctionWorkflow::positiveId($itemId)) {
                throw new InvalidArgumentException('Invalid item.');
            }
            if ($action === 'open') {
                $bidding->openPending($itemId, $admin['id']);
                $message = 'Item opened.';
            } elseif ($action === 'withdraw') {
                $controller = new AdminBiddingController($bidding);
                $controller->withdraw($_SERVER['REQUEST_METHOD'], $_POST, $admin['id']);
                $message = 'Item withdrawn. Bid history retained.';
            } elseif ($action === 'mark_unsold') {
                $controller = new AdminBiddingController($bidding);
                $controller->markUnsold($_SERVER['REQUEST_METHOD'], $_POST, $admin['id']);
                $message = 'Item marked unsold. Bid history retained.';
            } elseif ($action === 'accept' || $action === 'confirm_waiver') {
                $bidId = auction_input($_POST, 'bid_id');
                if (!preg_match('/^[1-9][0-9]{0,19}$/D', $bidId) ||
                    (strlen($bidId) === 20 && strcmp($bidId, '18446744073709551615') > 0)) {
                    throw new InvalidArgumentException('Invalid bid.');
                }
                $confirmedReserve = null;
                if ($action === 'accept') {
                    unset($_SESSION['bid_waiver']);
                }
                if ($action === 'confirm_waiver') {
                    if (auction_input($_POST, 'waiver') !== 'yes' || !isset($_SESSION['bid_waiver']) ||
                        $_SESSION['bid_waiver']['item_id'] !== $itemId || $_SESSION['bid_waiver']['bid_id'] !== $bidId) {
                        throw new InvalidArgumentException('Review the bid and explicitly confirm the reserve waiver.');
                    }
                    $confirmedReserve = $_SESSION['bid_waiver']['reserve'];
                    unset($_SESSION['bid_waiver']);
                }
                if ($bidding->accept($itemId, $bidId, $admin['id'], $action === 'confirm_waiver', $confirmedReserve)) {
                    $message = 'Sale accepted and winner notification queued.';
                } else {
                    $confirmation = array('item_id' => $itemId, 'bid_id' => $bidId);
                }
            } else {
                throw new InvalidArgumentException('Invalid action.');
            }
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
    $items = $bidding->items($selectedStatus);
    $confirmationItems = $items;
    if ($confirmation) {
        if (($selectedAuction !== null && $selectedAuction !== '') || $selectedStatus !== '') {
            // Waiver confirmation must still find its item outside the current list filter.
            $bidding->selectAuction(null);
            $confirmationItems = $bidding->items();
        }
        unset($_SESSION['bid_waiver']);
        foreach ($confirmationItems as $entry) {
            if ((string)$entry['id'] === $confirmation['item_id'] && (string)$entry['bid_id'] === $confirmation['bid_id'] &&
                $entry['reserve_cents'] !== null && Bidding::belowReserve($entry['reserve_cents'], $entry['amount_cents'])) {
                $_SESSION['bid_waiver'] = array('item_id' => $confirmation['item_id'], 'bid_id' => $confirmation['bid_id'], 'reserve' => $entry['reserve_cents']);
                break;
            }
        }
    }
    $historyId = auction_input($_GET, 'history');
    $history = AuctionWorkflow::positiveId($historyId) ? $bidding->history($historyId, $historySearch) : array();
    $csrfToken = Csrf::getToken();
} catch (PDOException $exception) {
    auction_database_error('bid administration', $exception);
}
$pageTitle = 'Bids and sales';
require dirname(__FILE__) . '/views/layout/header.php';
require dirname(__FILE__) . '/views/layout/messages.php';
require dirname(__FILE__) . '/views/bidding/admin.php';
require dirname(__FILE__) . '/views/layout/footer.php';
