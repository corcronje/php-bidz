<?php
require_once dirname(__FILE__) . '/bootstrap.php';
require_once dirname(__FILE__) . '/account_helpers.php';
require_once dirname(dirname(__FILE__)) . '/classes/AuctionWorkflow.php';

function auction_database_error($context, $exception)
{
    account_log_exception($context, $exception);
    header('HTTP/1.1 500 Internal Server Error');
    $errorMessage = 'The auction service is temporarily unavailable.';
    require dirname(dirname(__FILE__)) . '/views/layout/error.php';
    exit;
}

function auction_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function auction_input($source, $name)
{
    return isset($source[$name]) && is_string($source[$name]) ? trim($source[$name]) : '';
}

function auction_status_filter($source)
{
    if (!array_key_exists('status', $source)) {
        return '';
    }
    if (!is_string($source['status']) || !in_array($source['status'], array('', 'scheduled', 'active', 'closed'), true)) {
        throw new InvalidArgumentException('Invalid auction status filter.');
    }
    return $source['status'];
}

function auction_equipment_search_filter($source)
{
    if (array_key_exists('equipment_search', $source) && !is_string($source['equipment_search'])) {
        throw new InvalidArgumentException('Invalid equipment search.');
    }
    return auction_input($source, 'equipment_search');
}

function auction_account_search_filter($source)
{
    if (array_key_exists('search', $source) &&
        (!is_string($source['search']) || strlen($source['search']) > 190)) {
        throw new InvalidArgumentException('Invalid auction search.');
    }
    return auction_input($source, 'search');
}

function auction_bid_history_search_filter($source)
{
    if (array_key_exists('bid_history_search', $source) &&
        (!is_string($source['bid_history_search']) || strlen($source['bid_history_search']) > 190)) {
        throw new InvalidArgumentException('Invalid bid history search.');
    }
    return auction_input($source, 'bid_history_search');
}

function auction_timezone()
{
    return date_default_timezone_get();
}

function auction_display_start($utc)
{
    return AuctionWorkflow::utcToLocal($utc, auction_timezone()) . ' ' . auction_timezone();
}
