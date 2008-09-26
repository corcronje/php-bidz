<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/includes/auction_init.php';
try {
Auth::requireAdmin();
$workflow = new AuctionWorkflow(Database::getConnection());
$errors = array();
if (array_key_exists('search', $_GET) && !is_string($_GET['search'])) {
    header('HTTP/1.1 400 Bad Request');
    $errorMessage = 'Invalid auction search.';
    require dirname(__FILE__) . '/views/layout/error.php';
    exit;
}
$searchText = auction_input($_GET, 'search');
try {
    $statusFilter = auction_status_filter($_GET);
    $equipmentSearch = auction_equipment_search_filter($_GET);
} catch (InvalidArgumentException $exception) {
    header('HTTP/1.1 400 Bad Request');
    $errorMessage = $exception->getMessage();
    require dirname(__FILE__) . '/views/layout/error.php';
    exit;
}
$id = auction_input($_SERVER['REQUEST_METHOD'] == 'POST' ? $_POST : $_GET, 'id');
$auction = AuctionWorkflow::positiveId($id) ? $workflow->auction($id) : false;
if ($id !== '' && !$auction) {
    header('HTTP/1.1 404 Not Found');
    $errorMessage = 'Auction not found.';
    require dirname(__FILE__) . '/views/layout/error.php';
    exit;
}
$values = array('title' => '', 'description' => '', 'status' => 'scheduled', 'starts_at' => '');
if ($auction) {
    $values = $auction;
    $values['starts_at'] = AuctionWorkflow::utcToLocal($auction['starts_at'], auction_timezone());
}
$filterQuery = http_build_query(array('search' => $searchText, 'status' => $statusFilter, 'equipment_search' => $equipmentSearch));
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = auction_input($_POST, 'action');
    try {
        if (!Csrf::validate(auction_input($_POST, 'csrf_token'))) {
            throw new InvalidArgumentException('Invalid security token.');
        }
        if ($action == 'save') {
            $values = array('title' => auction_input($_POST, 'title'), 'description' => auction_input($_POST, 'description'), 'status' => auction_input($_POST, 'status'), 'starts_at' => auction_input($_POST, 'starts_at'));
            if ($auction && $values['starts_at'] === AuctionWorkflow::utcToLocal($auction['starts_at'], auction_timezone())) {
                $start = $auction['starts_at'];
            } else {
                $start = AuctionWorkflow::localToUtc($values['starts_at'], auction_timezone());
            }
            $savedId = $workflow->saveAuction($auction ? $id : null, $values['title'], $values['description'], $values['status'], $start);
        } elseif ($action == 'lot' && $auction) {
            $workflow->createLot($id, auction_input($_POST, 'lot_number'), auction_input($_POST, 'lot_title'), auction_input($_POST, 'lot_description'));
            $savedId = $id;
        } elseif ($action == 'attach' && $auction) {
            $lotId = auction_input($_POST, 'lot_id');
            $equipmentId = auction_input($_POST, 'equipment_id');
            if (!AuctionWorkflow::positiveId($lotId) || !AuctionWorkflow::positiveId($equipmentId)) {
                throw new InvalidArgumentException('Select a lot and an equipment item.');
            }
            $workflow->attachItem($id, $lotId, $equipmentId, auction_input($_POST, 'reserve_zar'), auction_input($_POST, 'minimum_opening_zar'), auction_input($_POST, 'increment_zar'));
            $savedId = $id;
        } else {
            throw new InvalidArgumentException('Invalid action.');
        }
        header('Location: admin_auctions.php?id=' . rawurlencode($savedId) . '&' . $filterQuery);
        exit;
    } catch (PDOException $exception) {
        if (AuctionWorkflow::isDuplicate($exception)) {
            $errors[] = $action == 'lot' ? 'That lot number already exists in this auction.' : 'That equipment item is already attached to this auction.';
        } elseif (isset($exception->errorInfo[1]) && (int)$exception->errorInfo[1] == 1452) {
            $errors[] = 'The selected auction, lot or equipment item no longer exists or does not belong to this auction.';
        } else {
            throw $exception;
        }
    } catch (InvalidArgumentException $exception) {
        $errors[] = $exception->getMessage();
    }
}
$lots = $auction ? $workflow->lots($id, true) : array();
$equipment = $auction ? $workflow->equipment($equipmentSearch) : array();
$auctions = $workflow->auctions($searchText, true, $statusFilter, true);
$csrfToken = Csrf::getToken();
} catch (PDOException $exception) {
    account_log_exception('auction management', $exception);
    header('HTTP/1.1 500 Internal Server Error');
    $errorMessage = 'The auction management service is unavailable due to a database error.';
    require dirname(__FILE__) . '/views/layout/error.php';
    exit;
}
$pageTitle = 'Manage auctions';
require dirname(__FILE__) . '/views/layout/header.php';
require dirname(__FILE__) . '/views/layout/messages.php';
require dirname(__FILE__) . '/views/auction_workflow/admin.php';
require dirname(__FILE__) . '/views/layout/footer.php';
