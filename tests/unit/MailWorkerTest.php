<?php
require_once dirname(__FILE__) . '/../../classes/MailWorker.php';
require_once dirname(__FILE__) . '/../../classes/MailQueue.php';

class MailWorkerTest extends PHPUnit_Framework_TestCase
{
    public function testStableQueueKeyAndReservedNamespace()
    {
        $db = new MailTestDatabase();
        $queue = new MailQueue($db);
        $queue->enqueue('winner:15', 'bidder@example.invalid', 'Won', 'Body', '2026-01-01 10:00:00');
        $this->assertEquals('winner:15', $db->queries[0][1][0]);
        $this->assertTrue(strpos($db->queries[0][0], 'ON DUPLICATE KEY UPDATE') !== false);
        try {
            $queue->enqueue('auction-live:1', 'bidder@example.invalid', 'x', 'x', '2026-01-01 10:00:00');
            $this->fail('The interest namespace must be reserved.');
        } catch (InvalidArgumentException $exception) { $this->assertTrue(true); }
    }

    public function testReminderSuccessMarksInterestOnlyAfterSend()
    {
        $db = new MailTestDatabase();
        $db->queueRow = $this->queueRow('auction-reminder:9');
        $db->interest = $this->interest('2026-01-02 10:00:00', '2026-01-01 10:00:00');
        $sender = new MailTestSender(true);
        $worker = new MailWorker($db, $sender, '24');
        $worker->acquire();
        $this->assertEquals(0, $worker->deliver(1));
        $this->assertEquals(1, $sender->calls);
        $this->assertTrue($db->hasQuery('UPDATE auction_interests SET reminder_sent_at'));
        $this->assertTrue($db->hasQuery("status = 'sent'"));
    }

    public function testFailedReminderDoesNotMarkInterest()
    {
        $db = new MailTestDatabase();
        $db->queueRow = $this->queueRow('auction-reminder:9');
        $db->interest = $this->interest('2026-01-02 10:00:00', '2026-01-01 10:00:00');
        $sender = new MailTestSender(false);
        $worker = new MailWorker($db, $sender, '24');
        $worker->acquire();
        $this->assertEquals(1, $worker->deliver(1));
        $this->assertFalse($db->hasQuery('UPDATE auction_interests SET reminder_sent_at'));
        $this->assertTrue($db->hasQuery('Mail transport rejected the message', true));
    }

    public function testClosedAndRescheduledAuctionsAreNotSent()
    {
        $db = new MailTestDatabase();
        $db->queueRow = $this->queueRow('auction-live:9');
        $db->interest = $this->interest('2026-01-01 10:00:00', '2025-12-31 10:00:00');
        $db->interest['status'] = 'closed';
        $sender = new MailTestSender(true);
        $worker = new MailWorker($db, $sender, '24');
        $worker->acquire();
        $worker->deliver(1);
        $this->assertEquals(0, $sender->calls);
        $this->assertTrue($db->hasQuery('DELETE FROM mail_queue WHERE id'));

        $db = new MailTestDatabase();
        $db->queueRow = $this->queueRow('auction-live:9');
        $db->interest = $this->interest('2026-01-03 10:00:00', '2026-01-02 10:00:00');
        $worker = new MailWorker($db, $sender, '24');
        $worker->acquire();
        $worker->deliver(1);
        $this->assertEquals(0, $sender->calls);
        $this->assertTrue($db->hasQuery("status = 'pending', attempts = attempts - 1"));
    }

    public function testRetryRejectsInvalidAndNonFailedIds()
    {
        $db = new MailTestDatabase();
        $worker = new MailWorker($db, new MailTestSender(true), '24');
        $worker->acquire();
        try { $worker->retry('0'); $this->fail('Invalid ID accepted.'); }
        catch (InvalidArgumentException $exception) { $this->assertTrue(true); }
        $db->affected = 0;
        $rejected = false;
        try { $worker->retry('1'); }
        catch (Exception $exception) { $rejected = true; }
        $this->assertTrue($rejected);
    }

    public function testSchedulingReconcilesPendingAndPreservesSent()
    {
        $db = new MailTestDatabase();
        $db->interests = array($this->interest('2026-01-03 10:00:00', '2026-01-02 10:00:00'));
        $worker = new MailWorker($db, new MailTestSender(true), '24');
        $worker->acquire();
        $worker->schedule();
        $this->assertTrue($db->hasQuery('2026-01-03 10:00:00', true));
        $this->assertTrue($db->hasQuery('2026-01-02 10:00:00', true));
        $this->assertTrue($db->hasQuery("IF(status IN ('pending','failed')"));
        $this->assertTrue($db->hasQuery('GREATEST(VALUES(available_at), DATE_ADD(last_attempt_at'));
        $this->assertFalse($db->hasQuery('UPDATE auction_interests SET reminder_sent_at'));
    }

    public function testFifthFailureIsMarkedFailedAndRecoveryIsBounded()
    {
        $db = new MailTestDatabase();
        $db->queueRow = $this->queueRow('winner:15');
        $db->queueRow['attempts'] = 4;
        $worker = new MailWorker($db, new MailTestSender(false), '24');
        $worker->acquire();
        $worker->recover();
        $this->assertTrue($db->hasQuery('INTERVAL 1 HOUR'));
        $this->assertEquals(1, $worker->deliver(1));
        $this->assertTrue($db->hasQuery('failed', true));
    }

    private function queueRow($key)
    {
        return array('id' => '1', 'dedupe_key' => $key, 'recipient' => 'bidder@example.invalid', 'subject' => 'Old', 'body' => 'Old', 'attempts' => 0);
    }

    private function interest($start, $remind)
    {
        return array('id' => '9', 'reminder_requested' => '1', 'reminder_sent_at' => null, 'title' => 'Auction', 'status' => 'scheduled', 'starts_at' => $start, 'remind_at' => $remind, 'now_utc' => '2026-01-01 10:00:00', 'email' => 'bidder@example.invalid', 'role' => 'bidder', 'is_blocked' => '0');
    }
}

class MailTestSender
{
    public $calls = 0;
    private $result;
    public function __construct($result) { $this->result = $result; }
    public function send($recipient, $subject, $body) { $this->calls++; return $this->result; }
}

class MailTestDatabase
{
    public $queries = array();
    public $queueRow = false;
    public $interest = false;
    public $interests = array();
    public $affected = 1;
    public function prepare($sql) { return new MailTestStatement($this, $sql); }
    public function beginTransaction() {}
    public function commit() {}
    public function rollBack() {}
    public function hasQuery($needle, $parameters = false)
    {
        foreach ($this->queries as $query) {
            if ($parameters && in_array($needle, $query[1], true)) { return true; }
            if (!$parameters && strpos($query[0], $needle) !== false) { return true; }
        }
        return false;
    }
}

class MailTestStatement
{
    private $db;
    private $sql;
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function execute($parameters) { $this->db->queries[] = array($this->sql, $parameters); }
    public function fetchColumn() { return strpos($this->sql, 'SELECT DATABASE()') !== false ? 'test' : 1; }
    public function rowCount() { return $this->db->affected; }
    public function fetchAll($mode) { return $this->db->interests; }
    public function fetch($mode)
    {
        return strpos($this->sql, 'FROM auction_interests i JOIN') !== false ? $this->db->interest : $this->db->queueRow;
    }
}
