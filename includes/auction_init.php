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

function auction_timezone()
{
    return date_default_timezone_get();
}

function auction_display_start($utc)
{
    return AuctionWorkflow::utcToLocal($utc, auction_timezone()) . ' ' . auction_timezone();
}
