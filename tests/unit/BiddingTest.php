<?php
require_once dirname(__FILE__) . '/../../classes/Bidding.php';
require_once dirname(__FILE__) . '/../../includes/auction_init.php';
require_once dirname(__FILE__) . '/../../controllers/AdminBiddingController.php';

class BiddingTestStatement
{
    var $db;
    var $sql;
    var $values;
    function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    function execute($values)
    {
        $this->values = $values;
        $this->db->calls[] = array($this->sql, $values);
        $this->db->queryTransactions[] = $this->db->transaction;
        if ($this->db->failUnsold && strpos($this->sql, "UPDATE auction_items SET status = 'unsold'") === 0) {
            throw new PDOException('Item update failure');
        }
        if (strpos($this->sql, "UPDATE auction_items SET status = 'withdrawn'") === 0) {
            if ($this->db->failWithdraw) { throw new PDOException('Item update failure'); }
            $this->db->item['status'] = 'withdrawn';
        }
        if ($this->db->failQueue && strpos($this->sql, 'INSERT INTO mail_queue') === 0) {
            throw new PDOException('Queue failure');
        }
    }
    function fetch($mode)
    {
        if ($this->sql === 'SELECT id FROM auctions WHERE id = ?') {
            return $this->values === array('2') ? array('id' => '2') : false;
        }
        if (strpos($this->sql, 'SELECT auction_id FROM auction_items') === 0) { return array('auction_id' => '1'); }
        if (strpos($this->sql, 'SELECT id, status, starts_at') === 0) { return $this->db->auction; }
        if (strpos($this->sql, 'SELECT * FROM auction_items') === 0) { return $this->db->item; }
        if (strpos($this->sql, 'SELECT id, role, is_blocked') === 0) { return $this->db->user; }
        if (strpos($this->sql, 'SELECT id, bidder_id, amount_cents') === 0) { return $this->db->highest; }
        if (strpos($this->sql, 'SELECT email FROM users') === 0) { return array('email' => 'bidder@example.com'); }
        return false;
    }
    function fetchAll($mode)
    {
        $this->db->fetchAllMode = $mode;
        return $this->db->items;
    }
}

class BiddingTestDatabase
{
    var $calls = array();
    var $queryTransactions = array();
    var $transaction = '';
    var $failUnsold = false;
    var $failWithdraw = false;
    var $failQueue = false;
    var $fetchAllMode = null;
    var $items = array();
    var $auction = array('id' => '1', 'status' => 'active', 'starts_at' => '2008-01-01 00:00:00', 'now_utc' => '2008-01-02 00:00:00');
    var $item = array('status' => 'active', 'minimum_opening_cents' => '100', 'minimum_increment_cents' => '25', 'reserve_cents' => '200');
    var $user = array('id' => '3', 'role' => 'bidder', 'is_blocked' => '0', 'email' => 'bidder@example.com');
    var $highest = false;
    function prepare($sql) { return new BiddingTestStatement($this, $sql); }
    function beginTransaction() { $this->transaction = 'begin'; }
    function commit() { $this->transaction = 'commit'; }
    function rollBack() { $this->transaction = 'rollback'; }
}

class BiddingTest extends PHPUnit_Framework_TestCase
{
    function testWithdrawActionRequiresPostCsrfValidItemAndExplicitAction()
    {
        $_SESSION = array('account_csrf' => 'token');
        $valid = array('csrf_token' => 'token', 'item_id' => '2', 'action' => 'withdraw');
        $cases = array(array('GET', $valid), array('HEAD', $valid));
        foreach (array('csrf_token' => array(null, '', 'wrong', array('token')),
            'item_id' => array(null, '', '0', '01', '4294967296', array('2'), '2 OR 1=1'),
            'action' => array(null, '', 'mark_unsold', array('withdraw'))) as $field => $values) {
            foreach ($values as $value) {
                $input = $valid;
                if ($value === null) { unset($input[$field]); }
                else { $input[$field] = $value; }
                $cases[] = array('POST', $input);
            }
        }
        foreach ($cases as $case) {
            $db = new BiddingTestDatabase();
            $controller = new AdminBiddingController(new Bidding($db));
            try {
                $controller->withdraw($case[0], $case[1], '3');
                $this->fail('Invalid withdrawal request accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals(array(), $db->calls);
                $this->assertEquals('', $db->transaction);
            }
        }
    }

    function testWithdrawActionRetainsFiltersAndWaiverAndUsesAuthenticatedAdministrator()
    {
        $waiver = array('item_id' => '8', 'bid_id' => '9', 'reserve' => '200');
        $_SESSION = array('account_csrf' => 'token', 'bid_waiver' => $waiver);
        $selection = array('auction_id' => '2', 'status' => 'active', 'history' => '8', 'history_search' => 'Smith');
        $previousGet = $_GET;
        $_GET = $selection;
        $db = new BiddingTestDatabase();
        $db->user['role'] = 'admin';
        $controller = new AdminBiddingController(new Bidding($db));
        $controller->withdraw('POST', array('csrf_token' => 'token', 'item_id' => '2',
            'action' => 'withdraw', 'admin_id' => '99'), '3');
        $this->assertEquals('commit', $db->transaction);
        $this->assertEquals(array('3'), $db->calls[3][1]);
        $this->assertEquals($waiver, $_SESSION['bid_waiver']);
        $this->assertEquals($selection, $_GET);
        $_GET = $previousGet;
    }

    function testWithdrawActionRejectsClosedAuctionsAndIneligibleItems()
    {
        $_SESSION = array('account_csrf' => 'token');
        foreach (array('scheduled', 'active', 'closed') as $auctionStatus) {
            foreach (Bidding::itemStatuses() as $status) {
                if ($auctionStatus !== 'closed' && ($status === 'pending' || $status === 'active')) { continue; }
                $db = new BiddingTestDatabase();
                $db->auction['status'] = $auctionStatus;
                $db->item['status'] = $status;
                $db->user['role'] = 'admin';
                $controller = new AdminBiddingController(new Bidding($db));
                try {
                    $controller->withdraw('POST', array('csrf_token' => 'token', 'item_id' => '2', 'action' => 'withdraw'), '3');
                    $this->fail('Ineligible item withdrawn.');
                } catch (InvalidArgumentException $exception) {
                    $this->assertEquals('rollback', $db->transaction);
                    $this->assertEquals(4, count($db->calls));
                    if ($auctionStatus === 'closed') {
                        $this->assertContains('Mark unsold', $exception->getMessage());
                    }
                }
            }
        }
    }

    function testWithdrawActionRejectsUnauthorizedAdministrators()
    {
        $_SESSION = array('account_csrf' => 'token');
        foreach (array('bidder', 'blocked') as $case) {
            $db = new BiddingTestDatabase();
            $db->user['role'] = $case === 'bidder' ? 'bidder' : 'admin';
            $db->user['is_blocked'] = $case === 'blocked' ? '1' : '0';
            $controller = new AdminBiddingController(new Bidding($db));
            try {
                $controller->withdraw('POST', array('csrf_token' => 'token', 'item_id' => '2', 'action' => 'withdraw'), '3');
                $this->fail('Unauthorized withdrawal accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('rollback', $db->transaction);
                foreach ($db->calls as $call) {
                    $this->assertNotContains('UPDATE ', $call[0]);
                }
            }
        }
    }

    function testWithdrawLocksAuctionBeforeItemAndRetainsBidHistory()
    {
        foreach (array('scheduled', 'active') as $auctionStatus) {
            foreach (array('pending', 'active') as $status) {
                foreach (array(false, array('id' => '7', 'bidder_id' => '4', 'amount_cents' => '150')) as $highest) {
                    $db = new BiddingTestDatabase();
                    $db->auction['status'] = $auctionStatus;
                    $db->item['status'] = $status;
                    $db->user['role'] = 'admin';
                    $db->highest = $highest;
                    $db->items = $highest ? array($highest) : array();
                    $bidding = new Bidding($db);
                    $bidding->withdraw('2', '3');
                    $this->assertEquals('commit', $db->transaction);
                    $this->assertEquals(array('begin', 'begin', 'begin', 'begin', 'begin'), $db->queryTransactions);
                    $this->assertEquals(array(
                        array('SELECT auction_id FROM auction_items WHERE id = ?', array('2')),
                        array('SELECT id, status, starts_at, UTC_TIMESTAMP() AS now_utc FROM auctions WHERE id = ? FOR UPDATE', array('1')),
                        array('SELECT * FROM auction_items WHERE id = ? AND auction_id = ? FOR UPDATE', array('2', '1')),
                        array('SELECT id, role, is_blocked, email FROM users WHERE id = ? FOR UPDATE', array('3')),
                        array("UPDATE auction_items SET status = 'withdrawn' WHERE id = ?", array('2'))
                    ), $db->calls);
                    $this->assertEquals($db->items, $bidding->history('2'));
                }
            }
        }
    }

    function testWithdrawRechecksItemAuctionAndAdministratorUnderLock()
    {
        foreach (array('item', 'auction', 'missing_admin', 'bidder', 'blocked') as $case) {
            $db = new BiddingTestDatabase();
            $db->user['role'] = 'admin';
            if ($case === 'item') { $db->item = false; }
            if ($case === 'auction') { $db->auction = false; }
            if ($case === 'missing_admin') { $db->user = false; }
            if ($case === 'bidder') { $db->user['role'] = 'bidder'; }
            if ($case === 'blocked') { $db->user['is_blocked'] = '1'; }
            $bidding = new Bidding($db);
            try {
                $bidding->withdraw('2', '3');
                $this->fail('Missing record or unauthorized administrator accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('rollback', $db->transaction);
                foreach ($db->calls as $call) {
                    $this->assertNotContains('UPDATE ', $call[0]);
                }
            }
        }
    }

    function testWithdrawRollsBackFailedUpdate()
    {
        $db = new BiddingTestDatabase();
        $db->user['role'] = 'admin';
        $db->failWithdraw = true;
        $bidding = new Bidding($db);
        try {
            $bidding->withdraw('2', '3');
            $this->fail('Failed withdrawal committed.');
        } catch (PDOException $exception) {
            $this->assertEquals('rollback', $db->transaction);
            $this->assertEquals('active', $db->item['status']);
        }
    }

    function testWithdrawnItemRejectsFurtherBidsAndSales()
    {
        $db = new BiddingTestDatabase();
        $db->user['role'] = 'admin';
        $bidding = new Bidding($db);
        $bidding->withdraw('2', '3');
        $db->calls = array();
        $db->user['role'] = 'bidder';
        try {
            $bidding->place('2', '3', '2.00');
            $this->fail('Withdrawn item accepted a bid.');
        } catch (InvalidArgumentException $exception) {
            $this->assertEquals('rollback', $db->transaction);
        }
        $db->user['role'] = 'admin';
        try {
            $bidding->accept('2', '7', '3', false, null);
            $this->fail('Withdrawn item accepted for sale.');
        } catch (InvalidArgumentException $exception) {
            $this->assertEquals('rollback', $db->transaction);
        }
        foreach ($db->calls as $call) {
            $this->assertNotContains('INSERT ', $call[0]);
            $this->assertNotContains('UPDATE ', $call[0]);
        }
    }

    function testUnsoldActionRequiresPostCsrfValidItemAndExplicitAction()
    {
        $_SESSION = array('account_csrf' => 'token');
        $valid = array('csrf_token' => 'token', 'item_id' => '2', 'action' => 'mark_unsold');
        $cases = array(array('GET', $valid), array('HEAD', $valid));
        foreach (array('csrf_token' => array(null, '', 'wrong', array('token')),
            'item_id' => array(null, '', '0', '01', '4294967296', array('2'), '2 OR 1=1'),
            'action' => array(null, '', 'accept', array('mark_unsold'))) as $field => $values) {
            foreach ($values as $value) {
                $input = $valid;
                if ($value === null) { unset($input[$field]); }
                else { $input[$field] = $value; }
                $cases[] = array('POST', $input);
            }
        }
        foreach ($cases as $case) {
            $db = new BiddingTestDatabase();
            $controller = new AdminBiddingController(new Bidding($db));
            try {
                $controller->markUnsold($case[0], $case[1], '3');
                $this->fail('Invalid unsold request accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals(array(), $db->calls);
                $this->assertEquals('', $db->transaction);
            }
        }
    }

    function testUnsoldActionRetainsQueryAndWaiverStateAndUsesAdministratorId()
    {
        $waiver = array('item_id' => '8', 'bid_id' => '9', 'reserve' => '200');
        $_SESSION = array('account_csrf' => 'token', 'bid_waiver' => $waiver);
        $selection = array('auction_id' => '2', 'status' => 'active', 'history' => '8', 'history_search' => 'Smith');
        $previousGet = $_GET;
        $_GET = $selection;
        $db = new BiddingTestDatabase();
        $db->auction['status'] = 'closed';
        $db->user['role'] = 'admin';
        $controller = new AdminBiddingController(new Bidding($db));
        $controller->markUnsold('POST', array('csrf_token' => 'token', 'item_id' => '2',
            'action' => 'mark_unsold', 'admin_id' => '99'), '3');
        $this->assertEquals('commit', $db->transaction);
        $this->assertEquals(array('3'), $db->calls[3][1]);
        $this->assertEquals($waiver, $_SESSION['bid_waiver']);
        $this->assertEquals($selection, $_GET);
        $_GET = $previousGet;
    }

    function testUnsoldActionRejectsOpenAuctionSoldWithdrawnAndNonAdministrator()
    {
        $_SESSION = array('account_csrf' => 'token');
        foreach (array('open', 'sold', 'withdrawn', 'bidder') as $case) {
            $db = new BiddingTestDatabase();
            $db->auction['status'] = $case === 'open' ? 'active' : 'closed';
            $db->item['status'] = ($case === 'sold' || $case === 'withdrawn') ? $case : 'active';
            $db->user['role'] = $case === 'bidder' ? 'bidder' : 'admin';
            $controller = new AdminBiddingController(new Bidding($db));
            try {
                $controller->markUnsold('POST', array('csrf_token' => 'token', 'item_id' => '2', 'action' => 'mark_unsold'), '3');
                $this->fail('Ineligible unsold request accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('rollback', $db->transaction);
                foreach ($db->calls as $call) {
                    $this->assertNotContains('UPDATE ', $call[0]);
                }
            }
        }
    }

    function testMarkUnsoldLocksAndRechecksClosedAuctionBeforeItemAndRetainsBids()
    {
        foreach (array('pending', 'active') as $status) {
            $db = new BiddingTestDatabase();
            $db->auction['status'] = 'closed';
            $db->item['status'] = $status;
            $db->user['role'] = 'admin';
            $db->highest = array('id' => '7', 'bidder_id' => '4', 'amount_cents' => '150');
            $db->items = array($db->highest);
            $bidding = new Bidding($db);
            $bidding->markUnsold('2', '3');
            $this->assertEquals('commit', $db->transaction);
            $this->assertEquals(array('begin', 'begin', 'begin', 'begin', 'begin'), $db->queryTransactions);
            $this->assertEquals(array(
                array('SELECT auction_id FROM auction_items WHERE id = ?', array('2')),
                array('SELECT id, status, starts_at, UTC_TIMESTAMP() AS now_utc FROM auctions WHERE id = ? FOR UPDATE', array('1')),
                array('SELECT * FROM auction_items WHERE id = ? AND auction_id = ? FOR UPDATE', array('2', '1')),
                array('SELECT id, role, is_blocked, email FROM users WHERE id = ? FOR UPDATE', array('3')),
                array("UPDATE auction_items SET status = 'unsold' WHERE id = ?", array('2'))
            ), $db->calls);
            $this->assertEquals(array($db->highest), $bidding->history('2'));
        }
        $db = new BiddingTestDatabase();
        $db->auction['status'] = 'closed';
        $db->user['role'] = 'admin';
        $bidding = new Bidding($db);
        $bidding->markUnsold('2', '3');
        $this->assertEquals('commit', $db->transaction);
    }

    function testMarkUnsoldRejectsAuctionsNotSavedAsClosedAndIneligibleItems()
    {
        $cases = array(
            array('active', 'active'), array('scheduled', 'pending'),
            array('closed', 'sold'), array('closed', 'withdrawn'), array('closed', 'unsold')
        );
        foreach ($cases as $case) {
            $db = new BiddingTestDatabase();
            $db->auction['status'] = $case[0];
            $db->item['status'] = $case[1];
            $db->user['role'] = 'admin';
            $bidding = new Bidding($db);
            try {
                $bidding->markUnsold('2', '3');
                $this->fail('Ineligible item marked unsold.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('rollback', $db->transaction);
                $this->assertEquals(4, count($db->calls));
            }
        }
    }

    function testMarkUnsoldRechecksItemAndAdministratorUnderLock()
    {
        foreach (array('missing', 'bidder', 'blocked') as $case) {
            $db = new BiddingTestDatabase();
            $db->auction['status'] = 'closed';
            $db->user['role'] = 'admin';
            if ($case === 'missing') { $db->item = false; }
            if ($case === 'bidder') { $db->user['role'] = 'bidder'; }
            if ($case === 'blocked') { $db->user['is_blocked'] = '1'; }
            $bidding = new Bidding($db);
            try {
                $bidding->markUnsold('2', '3');
                $this->fail('Missing item or unauthorized administrator accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('rollback', $db->transaction);
                foreach ($db->calls as $call) {
                    $this->assertNotContains('UPDATE ', $call[0]);
                }
            }
        }
    }

    function testMarkUnsoldRollsBackFailedUpdate()
    {
        $db = new BiddingTestDatabase();
        $db->auction['status'] = 'closed';
        $db->user['role'] = 'admin';
        $db->failUnsold = true;
        $bidding = new Bidding($db);
        try {
            $bidding->markUnsold('2', '3');
            $this->fail('Failed unsold update committed.');
        } catch (PDOException $exception) {
            $this->assertEquals('rollback', $db->transaction);
        }
    }

    function testItemsSelectsHighestBidderNamesWithoutContactDetails()
    {
        $db = new BiddingTestDatabase();
        $bidding = new Bidding($db);
        $bidding->items();
        $sql = $db->calls[0][0];
        $this->assertContains('b.bidder_id, u.first_name, u.last_name FROM', $sql);
        $this->assertContains('LEFT JOIN users u ON u.id = b.bidder_id', $sql);
        $this->assertNotContains('u.email', $sql);
    }

    function testItemStatusFilterComposesWithAuctionWithoutChangingHistory()
    {
        $db = new BiddingTestDatabase();
        $bidding = new Bidding($db);
        foreach (array('pending', 'active', 'sold', 'unsold', 'withdrawn') as $status) {
            $bidding->items($status);
            $call = $db->calls[count($db->calls) - 1];
            $this->assertContains('WHERE ai.status = ? ORDER BY a.starts_at DESC, ai.id', $call[0]);
            $this->assertContains('LEFT JOIN bids b', $call[0]);
            $this->assertContains('ORDER BY b2.amount_cents DESC, b2.id ASC LIMIT 1', $call[0]);
            $this->assertEquals(array($status), $call[1]);
        }
        $bidding->selectAuction('2');
        $bidding->items('sold');
        $call = $db->calls[count($db->calls) - 1];
        $this->assertContains('WHERE ai.auction_id = ? AND ai.status = ? ORDER BY', $call[0]);
        $this->assertEquals(array('2', 'sold'), $call[1]);
        $bidding->history('17', 'Smith');
        $call = $db->calls[count($db->calls) - 1];
        $this->assertNotContains('ai.status', $call[0]);
        $this->assertEquals(array('17', '%Smith%', '%Smith%', '%Smith%'), $call[1]);
        $bidding->items('');
        $call = $db->calls[count($db->calls) - 1];
        $this->assertContains('WHERE ai.auction_id = ? ORDER BY', $call[0]);
        $this->assertEquals(array('2'), $call[1]);
        foreach (array(array('sold'), null, 'SOLD', 'sold OR 1=1') as $invalid) {
            $rejected = false;
            try { $bidding->items($invalid); }
            catch (InvalidArgumentException $exception) { $rejected = true; }
            $this->assertTrue($rejected);
        }
    }

    function testHistorySearchBindsLiteralPatternsWithinOneItem()
    {
        $db = new BiddingTestDatabase();
        $db->items = array(array('id' => '9'));
        $bidding = new Bidding($db);
        $search = "O'Reilly=50%_\\";
        $this->assertEquals($db->items, $bidding->history('17', $search));
        $pattern = "%O'Reilly==50=%=_\\%";
        $this->assertEquals(array('17', $pattern, $pattern, $pattern), $db->calls[0][1]);
        $this->assertContains("WHERE b.auction_item_id = ? AND (u.first_name LIKE ? ESCAPE '=' OR u.last_name LIKE ? ESCAPE '=' OR u.email LIKE ? ESCAPE '=') ORDER BY b.amount_cents DESC, b.id ASC", $db->calls[0][0]);
        $this->assertNotContains($search, $db->calls[0][0]);
        $this->assertEquals(PDO::FETCH_ASSOC, $db->fetchAllMode);
    }

    function testHistoryEmptySearchKeepsAllBidsAndZeroIsSearchable()
    {
        $db = new BiddingTestDatabase();
        $bidding = new Bidding($db);
        $bidding->history('17', '');
        $this->assertEquals(array('17'), $db->calls[0][1]);
        $this->assertNotContains('LIKE', $db->calls[0][0]);
        $bidding->history('17', '0');
        $this->assertEquals(array('17', '%0%', '%0%', '%0%'), $db->calls[1][1]);
    }

    function testAuctionFilterScopesItemsAndCanBeResetWithoutChangingHistory()
    {
        $db = new BiddingTestDatabase();
        $bidding = new Bidding($db);
        $bidding->items();
        $this->assertNotContains('WHERE ai.auction_id = ?', $db->calls[0][0]);
        $this->assertEquals(array(), $db->calls[0][1]);
        $bidding->selectAuction('2');
        $bidding->items();
        $this->assertContains('WHERE ai.auction_id = ? ORDER BY', $db->calls[2][0]);
        $this->assertContains('LEFT JOIN bids b', $db->calls[2][0]);
        $this->assertContains('ORDER BY b2.amount_cents DESC, b2.id ASC LIMIT 1', $db->calls[2][0]);
        $this->assertEquals(array('2'), $db->calls[2][1]);
        $bidding->history('17');
        $this->assertContains('WHERE b.auction_item_id = ?', $db->calls[3][0]);
        $this->assertEquals(array('17'), $db->calls[3][1]);
        $bidding->selectAuction('');
        $bidding->items();
        $this->assertNotContains('WHERE ai.auction_id = ?', $db->calls[4][0]);
        $this->assertEquals(array(), $db->calls[4][1]);
    }

    function testInvalidAndUnknownAuctionFiltersAreRejected()
    {
        $db = new BiddingTestDatabase();
        $bidding = new Bidding($db);
        foreach (array(array('2'), '0', '01', '-1', '2 OR 1=1', '4294967296', '3') as $id) {
            $rejected = false;
            try { $bidding->selectAuction($id); }
            catch (InvalidArgumentException $exception) { $rejected = true; }
            $this->assertTrue($rejected);
        }
    }

    function testFilterIsPreservedInHistoryAndAllActionForms()
    {
        $selectedAuction = '2';
        $selectedStatus = '';
        $auctions = array(array('id' => '2', 'title' => '<Selected>'));
        $message = '';
        $csrfToken = 'token';
        $confirmation = array('item_id' => '4', 'bid_id' => '9');
        $entry = array('id' => '4', 'equipment_item_id' => '10', 'status' => 'active', 'auction_status' => 'active', 'auction_title' => 'Auction', 'lot_number' => '1', 'item_title' => 'Item', 'bid_id' => '9', 'amount_cents' => '100', 'bidder_id' => '3', 'first_name' => 'A', 'last_name' => 'B', 'reserve_cents' => '200');
        $pending = $entry;
        $pending['id'] = '5';
        $pending['status'] = 'pending';
        $pending['bid_id'] = null;
        $items = array($entry, $pending);
        $confirmationItems = array($entry);
        $historyId = '4';
        $historySearch = '';
        $history = array(array('id' => '9', 'first_name' => 'A', 'last_name' => 'B', 'bidder_id' => '3', 'email' => 'a@example.com', 'amount_cents' => '100', 'placed_at' => '2008-01-01 00:00:00'));
        ob_start();
        require dirname(__FILE__) . '/../../views/bidding/admin.php';
        $html = ob_get_clean();
        $this->assertContains('<option value="">All auctions</option>', $html);
        $this->assertContains('<option value="2" selected="selected">&lt;Selected&gt; (#2)</option>', $html);
        $this->assertContains('admin_bids.php?history=4&amp;auction_id=2', $html);
        $this->assertEquals(5, substr_count($html, 'action="admin_bids.php?auction_id=2&amp;history=4" method="post"'));
        $this->assertContains('name="action" value="open"', $html);
        $this->assertContains('name="action" value="accept"', $html);
        $this->assertContains('name="action" value="confirm_waiver"', $html);
        $this->assertContains('a@example.com', $html);
    }

    function testHighestBidderNameIsEscapedAndBidlessItemHasNoBidder()
    {
        $selectedAuction = null;
        $selectedStatus = '';
        $auctions = array();
        $message = '';
        $csrfToken = 'token';
        $confirmation = false;
        $entry = array('id' => '4', 'equipment_item_id' => '10', 'status' => 'active',
            'auction_status' => 'active', 'auction_title' => 'Auction', 'lot_number' => '1',
            'item_title' => 'Item', 'bid_id' => '9', 'amount_cents' => '100',
            'bidder_id' => '3', 'first_name' => '<Alice &', 'last_name' => 'O"Brien>',
            'email' => 'bidder@example.com', 'reserve_cents' => null);
        $bidless = $entry;
        $bidless['id'] = '5';
        $bidless['bid_id'] = null;
        $bidless['amount_cents'] = null;
        $bidless['bidder_id'] = null;
        $bidless['first_name'] = null;
        $bidless['last_name'] = null;
        $items = array($entry, $bidless);
        $historyId = '4';
        $historySearch = '';
        $history = array(array('id' => '9', 'first_name' => '<Alice &', 'last_name' => 'O"Brien>',
            'bidder_id' => '3', 'email' => 'bidder@example.com', 'amount_cents' => '100',
            'placed_at' => '2008-07-28 10:00:00'));
        ob_start();
        require dirname(__FILE__) . '/../../views/bidding/admin.php';
        $html = ob_get_clean();
        $sections = explode('<h3>Bid history for item', $html);
        $this->assertEquals(2, count($sections));
        $this->assertContains('R 1.00 (bidder #3: &lt;Alice &amp; O&quot;Brien&gt;)', $sections[0]);
        $this->assertContains('No bids <a href="admin_bids.php?history=5">History</a>', $sections[0]);
        $this->assertEquals(1, substr_count($sections[0], '(bidder #'));
        $this->assertNotContains('<Alice', $html);
        $this->assertNotContains('bidder@example.com', $sections[0]);
        $this->assertContains('bidder@example.com', $sections[1]);
    }

    function testDefaultViewKeepsUnfilteredActionAndHistoryLinks()
    {
        $selectedAuction = null;
        $selectedStatus = '';
        $auctions = array();
        $message = '';
        $csrfToken = 'token';
        $confirmation = false;
        $items = array(array('id' => '5', 'equipment_item_id' => '10', 'status' => 'pending', 'auction_status' => 'active', 'auction_title' => 'Auction', 'lot_number' => '1', 'item_title' => 'Item', 'bid_id' => null, 'reserve_cents' => null));
        $historyId = '';
        $historySearch = '';
        $history = array();
        ob_start();
        require dirname(__FILE__) . '/../../views/bidding/admin.php';
        $html = ob_get_clean();
        $this->assertContains('action="admin_bids.php" method="post"', $html);
        $this->assertContains('name="action" value="withdraw"', $html);
        $this->assertContains('admin_bids.php?history=5"', $html);
        $this->assertNotContains('auction_id=2', $html);
        $this->assertNotContains('Search history', $html);
    }

    function testHistorySearchEscapesInputAndPreservesItemAndAuction()
    {
        $selectedAuction = '2';
        $selectedStatus = '';
        $auctions = array();
        $message = '';
        $csrfToken = 'token';
        $confirmation = false;
        $items = array(array('id' => '5', 'equipment_item_id' => '10', 'status' => 'pending', 'auction_status' => 'active', 'auction_title' => 'Auction', 'lot_number' => '1', 'item_title' => 'Item', 'bid_id' => null, 'reserve_cents' => null));
        $historyId = '17';
        $historySearch = 'A"<&%_=';
        $history = array();
        ob_start();
        require dirname(__FILE__) . '/../../views/bidding/admin.php';
        $html = ob_get_clean();
        $this->assertEquals(2, substr_count($html, '<form action="admin_bids.php" method="get">'));
        $this->assertEquals(2, substr_count($html, 'name="history" value="17"'));
        $this->assertContains('name="auction_id" value="2"', $html);
        $this->assertEquals(2, substr_count($html, 'value="A&quot;&lt;&amp;%_="'));
        $this->assertContains('admin_bids.php?history=5&amp;auction_id=2&amp;history_search=A%22%3C%26%25_%3D', $html);
        $this->assertContains('admin_bids.php?history=17&amp;auction_id=2">Clear search</a>', $html);
        $this->assertContains('Bid history for item #17', $html);
        $this->assertContains('No bids found.', $html);

        $selectedAuction = null;
        $historySearch = '';
        ob_start();
        require dirname(__FILE__) . '/../../views/bidding/admin.php';
        $html = ob_get_clean();
        $this->assertContains('admin_bids.php?history=17">Clear search</a>', $html);
        $this->assertNotContains('name="auction_id" value=', $html);
    }

    function testStatusSelectionPreservesAuctionHistorySearchAndActionForms()
    {
        $selectedAuction = '2';
        $selectedStatus = 'active';
        $auctions = array(array('id' => '2', 'title' => 'Auction'));
        $message = '';
        $csrfToken = 'token';
        $confirmation = array('item_id' => '4', 'bid_id' => '9');
        $entry = array('id' => '4', 'equipment_item_id' => '10', 'status' => 'active', 'auction_status' => 'active', 'auction_title' => 'Auction', 'lot_number' => '1', 'item_title' => 'Item', 'bid_id' => '9', 'amount_cents' => '100', 'bidder_id' => '3', 'first_name' => 'A', 'last_name' => 'B', 'reserve_cents' => '200');
        $pending = $entry;
        $pending['id'] = '5';
        $pending['status'] = 'pending';
        $pending['bid_id'] = null;
        $items = array($entry, $pending);
        $confirmationItems = array($entry);
        $historyId = '17';
        $historySearch = 'A"<&%_=';
        $history = array();
        ob_start();
        require dirname(__FILE__) . '/../../views/bidding/admin.php';
        $html = ob_get_clean();
        $this->assertContains('<option value="">All statuses</option>', $html);
        foreach (array('pending', 'active', 'sold', 'unsold', 'withdrawn') as $status) {
            $selected = $status === 'active' ? ' selected="selected"' : '';
            $this->assertContains('<option value="' . $status . '"' . $selected . '>' . ucfirst($status) . '</option>', $html);
        }
        $this->assertContains('name="history" value="17"', $html);
        $this->assertContains('name="history_search" value="A&quot;&lt;&amp;%_="', $html);
        $this->assertContains('name="status" value="active"', $html);
        $this->assertContains('admin_bids.php?history=4&amp;auction_id=2&amp;status=active&amp;history_search=A%22%3C%26%25_%3D', $html);
        $this->assertContains('admin_bids.php?history=17&amp;auction_id=2&amp;status=active">Clear search</a>', $html);
        $this->assertEquals(5, substr_count($html, 'action="admin_bids.php?auction_id=2&amp;status=active&amp;history=17&amp;history_search=A%22%3C%26%25_%3D" method="post"'));

        $selectedAuction = null;
        $items = array();
        $confirmation = false;
        ob_start();
        require dirname(__FILE__) . '/../../views/bidding/admin.php';
        $html = ob_get_clean();
        $this->assertContains('No items match the selected filters.', $html);
        $this->assertContains('admin_bids.php?history=17&amp;status=active">Clear search</a>', $html);
        $this->assertNotContains('name="auction_id" value=', $html);
    }

    function testWithdrawFormOnlyAppearsForNonClosedAuctionPendingOrActiveItems()
    {
        $selectedAuction = '2';
        $selectedStatus = 'active';
        $auctions = array();
        $message = '';
        $csrfToken = 'token"<&';
        $confirmation = false;
        $historyId = '17';
        $historySearch = 'A"<&%_=';
        $history = array();
        foreach (array('scheduled', 'active', 'closed') as $auctionStatus) {
            foreach (Bidding::itemStatuses() as $status) {
                foreach (array(null, '9') as $bidId) {
                    $items = array(array('id' => '5', 'equipment_item_id' => '10',
                        'status' => $status, 'auction_status' => $auctionStatus,
                        'auction_title' => 'Auction', 'lot_number' => '1', 'item_title' => 'Item',
                        'bid_id' => $bidId, 'amount_cents' => '100', 'bidder_id' => '3', 'first_name' => 'A', 'last_name' => 'B',
                        'reserve_cents' => null, 'accepted_at' => '2008-07-23 10:00:00', 'reserve_waived' => '0'));
                    ob_start();
                    require dirname(__FILE__) . '/../../views/bidding/admin.php';
                    $html = ob_get_clean();
                    $matches = array();
                    preg_match_all('/<form[^>]*>.*?<\\/form>/s', $html, $matches);
                    $withdrawForms = array();
                    foreach ($matches[0] as $form) {
                        if (strpos($form, 'name="action" value="withdraw"') !== false) { $withdrawForms[] = $form; }
                    }
                    $eligible = $auctionStatus !== 'closed' && ($status === 'pending' || $status === 'active');
                    $this->assertEquals($eligible ? 1 : 0, count($withdrawForms));
                    if ($eligible) {
                        $form = $withdrawForms[0];
                        $this->assertContains('action="admin_bids.php?auction_id=2&amp;status=active&amp;history=17&amp;history_search=A%22%3C%26%25_%3D" method="post"', $form);
                        $this->assertContains('name="csrf_token" value="token&quot;&lt;&amp;"', $form);
                        $this->assertContains('name="item_id" value="5"', $form);
                        $this->assertContains('value="Withdraw item"', $form);
                        $this->assertNotContains('name="action" value="mark_unsold"', $html);
                    }
                    $this->assertContains('admin_bids.php?history=5&amp;auction_id=2&amp;status=active&amp;history_search=A%22%3C%26%25_%3D', $html);
                }
            }
        }
    }

    function testUnsoldFormOnlyAppearsForClosedAuctionPendingOrActiveItems()
    {
        $selectedAuction = '2';
        $selectedStatus = 'active';
        $auctions = array();
        $message = '';
        $csrfToken = 'token"<&';
        $confirmation = false;
        $historyId = '17';
        $historySearch = 'A"<&%_=';
        $history = array();
        foreach (array('scheduled', 'active', 'closed') as $auctionStatus) {
            foreach (Bidding::itemStatuses() as $status) {
                foreach (array(null, '9') as $bidId) {
                    $items = array(array('id' => '5', 'equipment_item_id' => '10',
                        'status' => $status, 'auction_status' => $auctionStatus,
                        'auction_title' => 'Auction', 'lot_number' => '1', 'item_title' => 'Item',
                        'bid_id' => $bidId, 'amount_cents' => '100', 'bidder_id' => '3', 'first_name' => 'A', 'last_name' => 'B',
                        'reserve_cents' => null, 'accepted_at' => '2008-07-14 10:00:00', 'reserve_waived' => '0'));
                    ob_start();
                    require dirname(__FILE__) . '/../../views/bidding/admin.php';
                    $html = ob_get_clean();
                    $matches = array();
                    preg_match_all('/<form[^>]*>.*?<\\/form>/s', $html, $matches);
                    $unsoldForms = array();
                    foreach ($matches[0] as $form) {
                        if (strpos($form, 'name="action" value="mark_unsold"') !== false) { $unsoldForms[] = $form; }
                    }
                    $eligible = $auctionStatus === 'closed' && ($status === 'pending' || $status === 'active');
                    $this->assertEquals($eligible ? 1 : 0, count($unsoldForms));
                    if ($eligible) {
                        $form = $unsoldForms[0];
                        $this->assertContains('action="admin_bids.php?auction_id=2&amp;status=active&amp;history=17&amp;history_search=A%22%3C%26%25_%3D" method="post"', $form);
                        $this->assertContains('name="csrf_token" value="token&quot;&lt;&amp;"', $form);
                        $this->assertContains('name="item_id" value="5"', $form);
                        $this->assertContains('value="Mark unsold"', $form);
                    }
                    $this->assertContains('admin_bids.php?history=5&amp;auction_id=2&amp;status=active&amp;history_search=A%22%3C%26%25_%3D', $html);
                }
            }
        }
    }

    function testItemsSelectsEquipmentIdForInspection()
    {
        $db = new BiddingTestDatabase();
        $db->items = array(array('id' => '2', 'equipment_item_id' => '17'));
        $bidding = new Bidding($db);
        $items = $bidding->items();
        $this->assertEquals($db->items, $items);
        $this->assertEquals(PDO::FETCH_ASSOC, $db->fetchAllMode);
        $this->assertContains('SELECT ai.id, ai.equipment_item_id,', $db->calls[0][0]);
        $this->assertContains('a.status AS auction_status', $db->calls[0][0]);
        $this->assertContains('JOIN equipment_items e ON e.id = ai.equipment_item_id', $db->calls[0][0]);
        $this->assertEquals(array(), $db->calls[0][1]);
    }

    function testNextMinimumUsesExactIntegerStringsAndDetectsOverflow()
    {
        $this->assertEquals('100', Bidding::nextMinimum('100', '25', null));
        $this->assertEquals('1', Bidding::nextMinimum('0', '25', null));
        $this->assertEquals('1', Bidding::nextMinimum(0, '25', null));
        $this->assertEquals('18446744073709551615', Bidding::nextMinimum('100', '5', '18446744073709551610'));
        $this->assertNull(Bidding::nextMinimum('100', '6', '18446744073709551610'));
        $this->assertTrue(Bidding::belowReserve('18446744073709551615', '18446744073709551614'));
        $this->assertFalse(Bidding::belowReserve(null, '0'));
    }

    function testBidLocksAuctionBeforeItemWithForUpdate()
    {
        $db = new BiddingTestDatabase();
        $bidding = new Bidding($db);
        $bidding->place('2', '3', '1.00');

        $auctionIndex = false;
        $itemIndex = false;
        foreach ($db->calls as $index => $call) {
            if (strpos($call[0], 'SELECT id, status, starts_at') === 0) {
                $auctionIndex = $index;
                $this->assertTrue(strpos($call[0], 'FOR UPDATE') !== false);
            }
            if (strpos($call[0], 'SELECT * FROM auction_items') === 0) {
                $itemIndex = $index;
                $this->assertTrue(strpos($call[0], 'FOR UPDATE') !== false);
            }
        }

        $this->assertTrue($auctionIndex !== false);
        $this->assertTrue($itemIndex !== false);
        $this->assertTrue($auctionIndex < $itemIndex);
    }

    function testBidRechecksStatusMinimumAndBlockedBidderUnderTransaction()
    {
        $db = new BiddingTestDatabase();
        $bidding = new Bidding($db);
        $db->highest = array('id' => '7', 'bidder_id' => '3', 'amount_cents' => '100');
        try { $bidding->place('2', '3', '1.24'); $this->fail('Low bid accepted.'); }
        catch (InvalidArgumentException $exception) { $this->assertEquals('rollback', $db->transaction); }
        $db->user['is_blocked'] = '1';
        try { $bidding->place('2', '3', '1.25'); $this->fail('Blocked bidder accepted.'); }
        catch (InvalidArgumentException $exception) { $this->assertEquals('rollback', $db->transaction); }
        $db->user['is_blocked'] = '0';
        $db->auction['starts_at'] = '2008-01-03 00:00:00';
        try { $bidding->place('2', '3', '1.25'); $this->fail('Early bid accepted.'); }
        catch (InvalidArgumentException $exception) { $this->assertEquals('rollback', $db->transaction); }
        $db->auction['starts_at'] = '2008-01-01 00:00:00';
        $db->auction['status'] = 'closed';
        try { $bidding->place('2', '3', '1.25'); $this->fail('Closed auction accepted a bid.'); }
        catch (InvalidArgumentException $exception) { $this->assertEquals('rollback', $db->transaction); }
        $db->auction['status'] = 'active';
        $db->item['status'] = 'sold';
        try { $bidding->place('2', '3', '1.25'); $this->fail('Sold item accepted a bid.'); }
        catch (InvalidArgumentException $exception) { $this->assertEquals('rollback', $db->transaction); }
        $db->item['status'] = 'active';
        $bidding->place('2', '3', '1.25');
        $this->assertEquals('commit', $db->transaction);
        $last = $db->calls[count($db->calls) - 1];
        $this->assertEquals(array('2', '3', '125'), $last[1]);
        $this->assertContains('UTC_TIMESTAMP()', $last[0]);
    }

    function testZeroBidIsRejectedEvenWhenOpeningAmountIsZero()
    {
        $db = new BiddingTestDatabase();
        $db->item['minimum_opening_cents'] = '0';
        $bidding = new Bidding($db);
        try {
            $bidding->place('2', '3', '0.00');
            $this->fail('A zero-value bid must not be accepted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertEquals('', $db->transaction);
            $this->assertEquals(array(), $db->calls);
        }
    }

    function testAcceptanceRejectsSoldItemAndRollsBack()
    {
        $db = new BiddingTestDatabase();
        $db->user['role'] = 'admin';
        $db->item['status'] = 'sold';
        $db->highest = array('id' => '7', 'bidder_id' => '4', 'amount_cents' => '200');
        $bidding = new Bidding($db);

        try {
            $bidding->accept('2', '7', '3', false, null);
            $this->fail('An already-sold item was accepted again.');
        } catch (InvalidArgumentException $exception) {
            $this->assertEquals('rollback', $db->transaction);
        }
    }

    function testAcceptanceRechecksHighestAndWaiverAndRollsBackQueueFailure()
    {
        $db = new BiddingTestDatabase();
        $db->user['role'] = 'admin';
        $db->highest = array('id' => '7', 'bidder_id' => '4', 'amount_cents' => '150');
        $bidding = new Bidding($db);
        try { $bidding->accept('2', '6', '3', false, null); $this->fail('Stale bid accepted.'); }
        catch (InvalidArgumentException $exception) { $this->assertEquals('rollback', $db->transaction); }
        $this->assertFalse($bidding->accept('2', '7', '3', false, null));
        $this->assertEquals('rollback', $db->transaction);
        try { $bidding->accept('2', '7', '3', true, '201'); $this->fail('Changed reserve accepted.'); }
        catch (InvalidArgumentException $exception) { $this->assertEquals('rollback', $db->transaction); }
        $db->failQueue = true;
        try { $bidding->accept('2', '7', '3', true, '200'); $this->fail('Queue failure accepted.'); }
        catch (PDOException $exception) { $this->assertEquals('rollback', $db->transaction); }
        $db->failQueue = false;
        $this->assertTrue($bidding->accept('2', '7', '3', true, '200'));
        $this->assertEquals('commit', $db->transaction);
        $last = $db->calls[count($db->calls) - 1];
        $this->assertEquals('sale-item-2', $last[1][0]);
        $sale = $db->calls[count($db->calls) - 2];
        $this->assertEquals(array('7', '3', 1, '2'), $sale[1]);
        $db->item['reserve_cents'] = null;
        $this->assertTrue($bidding->accept('2', '7', '3', false, null));
        $sale = $db->calls[count($db->calls) - 2];
        $this->assertEquals(array('7', '3', 0, '2'), $sale[1]);
    }
}
