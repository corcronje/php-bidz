<?php
require_once dirname(__FILE__) . '/../../classes/Bidding.php';

class BiddingTestStatement
{
    var $db;
    var $sql;
    function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    function execute($values)
    {
        $this->db->calls[] = array($this->sql, $values);
        if ($this->db->failQueue && strpos($this->sql, 'INSERT INTO mail_queue') === 0) {
            throw new PDOException('Queue failure');
        }
    }
    function fetch($mode)
    {
        if (strpos($this->sql, 'SELECT auction_id FROM auction_items') === 0) { return array('auction_id' => '1'); }
        if (strpos($this->sql, 'SELECT id, status, starts_at') === 0) { return $this->db->auction; }
        if (strpos($this->sql, 'SELECT * FROM auction_items') === 0) { return $this->db->item; }
        if (strpos($this->sql, 'SELECT id, role, is_blocked') === 0) { return $this->db->user; }
        if (strpos($this->sql, 'SELECT id, bidder_id, amount_cents') === 0) { return $this->db->highest; }
        if (strpos($this->sql, 'SELECT email FROM users') === 0) { return array('email' => 'bidder@example.com'); }
        return false;
    }
}

class BiddingTestDatabase
{
    var $calls = array();
    var $transaction = '';
    var $failQueue = false;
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
