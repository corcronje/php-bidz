<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/models/AdminBidder.php';
require_once dirname(__FILE__) . '/controllers/AdminBidderController.php';

try {
    Auth::requireAdmin();
    header('Cache-Control: no-store, private');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        header('HTTP/1.1 405 Method Not Allowed');
        exit('Method not allowed.');
    }
    $model = new AdminBidder(Database::getConnection());
    $controller = new AdminBidderController($model);
    $id = isset($_POST['id']) ? $_POST['id'] : null;
    $error = $controller->changeStatus($_SERVER['REQUEST_METHOD'], $_POST, $id);
    if ($error === '') {
        header('Location: admin_bidders.php');
        exit;
    }
    header('HTTP/1.1 400 Bad Request');
} catch (Exception $e) {
    account_log_exception('admin bidder status', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The bidder service is unavailable.');
}
require dirname(__FILE__) . '/views/admin_bidder_status.php';
