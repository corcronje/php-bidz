<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/models/AdminBidder.php';
require_once dirname(__FILE__) . '/controllers/AdminBidderController.php';

try {
    $user = Auth::requireAdmin();
    header('Cache-Control: no-store, private');
    $model = new AdminBidder(Database::getConnection());
    $controller = new AdminBidderController($model);
    $id = isset($_GET['id']) ? $_GET['id'] : null;
    if (!$controller->validId($id) || !($data = $model->find($id))) {
        header('HTTP/1.1 404 Not Found');
        exit('Bidder not found.');
    }
    $errors = array();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $errors = $controller->save($_SERVER['REQUEST_METHOD'], $_POST, $id, $data);
        if (!count($errors)) {
            header('Location: admin_bidders.php');
            exit;
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET, POST');
        header('HTTP/1.1 405 Method Not Allowed');
        exit('Method not allowed.');
    }
    $csrf = Csrf::getToken();
} catch (Exception $e) {
    account_log_exception('admin bidder edit', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The bidder service is unavailable.');
}
$pageTitle = 'Edit bidder';
require dirname(__FILE__) . '/views/layout/header.php';
require dirname(__FILE__) . '/views/admin_bidder_edit.php';
require dirname(__FILE__) . '/views/layout/footer.php';
