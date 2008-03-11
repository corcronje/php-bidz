<?php
require_once dirname(__FILE__) . '/../../classes/Money.php';
require_once dirname(__FILE__) . '/../../classes/AuctionWorkflow.php';
require_once dirname(__FILE__) . '/../../classes/Bidding.php';
require_once dirname(__FILE__) . '/../../includes/auction_init.php';

class AuctionWorkflowTest extends PHPUnit_Framework_TestCase
{
    public function testAvailabilityUsesStartAndClosedStatus()
    {
        $now = '2026-01-01 10:00:00';
        $this->assertEquals('upcoming', AuctionWorkflow::availability('active', '2026-01-01 10:00:01', $now));
        $this->assertEquals('active', AuctionWorkflow::availability('scheduled', $now, $now));
        $this->assertEquals('closed', AuctionWorkflow::availability('closed', '2026-01-02 10:00:00', $now));
    }

    public function testLocalStartIsConvertedToUtc()
    {
        $this->assertEquals('2026-01-01 08:00:00', AuctionWorkflow::localToUtc('2026-01-01 10:00', 'Africa/Johannesburg'));
        $this->assertEquals('2026-01-01 10:00:15', AuctionWorkflow::utcToLocal('2026-01-01 08:00:15', 'Africa/Johannesburg'));
        $this->assertEquals('2026-01-01 08:00:15', AuctionWorkflow::localToUtc('2026-01-01 10:00:15', 'Africa/Johannesburg'));
    }

    public function testRejectsNonexistentLocalTime()
    {
        try {
            AuctionWorkflow::localToUtc('2026-03-08 02:30', 'America/New_York');
            $this->fail('A daylight-saving gap must be rejected.');
        } catch (InvalidArgumentException $exception) { $this->assertTrue(true); }
    }

    public function testRandInputsAreStoredAsSeparateCentAmounts()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->attachItem('1', '2', '3', '1250.75', '100.50', '2.25');
        $this->assertEquals(array('1', '2', '3', '125075', '10050', '225', 'active'), $db->parameters);
        $workflow->attachItem('1', '2', '3', '', '0', '1');
        $this->assertEquals(array('1', '2', '3', null, '0', '100', 'active'), $db->parameters);
        $this->assertEquals('18446744073709551615', AuctionWorkflow::zarToCents('184467440737095516.15', false));
        try {
            $workflow->attachItem('1', '2', '3', '10.001', '1', '1');
            $this->fail('Fractions of a cent must be rejected.');
        } catch (InvalidArgumentException $exception) { $this->assertTrue(true); }
        try {
            AuctionWorkflow::zarToCents('184467440737095516.16', true);
            $this->fail('Out-of-range cents must be rejected.');
        } catch (InvalidArgumentException $exception) { $this->assertTrue(true); }
        try {
            $workflow->attachItem('1', '2', '3', '', '', '1');
            $this->fail('The minimum opening amount is required.');
        } catch (InvalidArgumentException $exception) { $this->assertTrue(true); }
        foreach (array('', '0') as $increment) {
            try {
                $workflow->attachItem('1', '2', '3', '', '1', $increment);
                $this->fail('A positive explicit increment is required.');
            } catch (InvalidArgumentException $exception) { $this->assertTrue(true); }
        }
    }

    public function testSearchUsesPreparedLiteralPatterns()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->auctions('a%_=' );
        $this->assertEquals(array('%a=%=_==%', '%a=%=_==%'), $db->parameters);
        $this->assertTrue(strpos($db->sql, 'a%_=') === false);
    }

    public function testInterestRequiresFutureNonClosedAuctionAndCanUpdatePreference()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $this->assertFalse($workflow->registerInterest('7', '8', true));
        $this->assertEquals('rollback', $db->transaction);
        $this->assertTrue(strpos($db->sql, "starts_at > UTC_TIMESTAMP()") !== false);
        $this->assertTrue(strpos($db->sql, "status <> 'closed'") !== false);
        $db->row = array('id' => 7);
        $this->assertTrue($workflow->registerInterest('7', '8', false));
        $this->assertEquals('commit', $db->transaction);
        $this->assertEquals(array('7', '8', 0), $db->parameters);
        $this->assertTrue(strpos($db->sql, 'ON DUPLICATE KEY UPDATE') !== false);
    }

    public function testPublicLotQueriesDoNotSelectReservesOrStoragePaths()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->lots('7');
        foreach ($db->queries as $sql) {
            $this->assertTrue(strpos($sql, 'reserve_cents') === false);
            $this->assertTrue(strpos($sql, 'storage_path') === false);
        }
    }

    public function testPublicItemDataDoesNotContainSerialNumber()
    {
        $db = new AuctionPublicItemTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $lots = $workflow->lots('7');
        $this->assertEquals('Excavator', $lots[0]['items'][0]['title']);
        $this->assertFalse(array_key_exists('serial_number', $lots[0]['items'][0]));
    }

    public function testPublicDetailShowsEquipmentFieldsWithoutPrivateData()
    {
        $db = new AuctionPublicItemTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $lots = $workflow->lots('7');
        $item = $lots[0]['items'][0];
        $this->assertEquals('Maker & Co', $item['manufacturer']);
        $this->assertEquals('Model <One>', $item['model']);
        $this->assertEquals('2007', $item['manufacture_year']);
        $this->assertFalse(array_key_exists('serial_number', $item));
        $this->assertFalse(array_key_exists('reserve_cents', $item));

        $auction = array('id' => '7', 'title' => 'Sale', 'description' => '', 'starts_at' => '2008-03-11 10:00:00');
        $availability = 'closed';
        $bidder = false;
        $user = false;
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_workflow/detail.php';
        $html = ob_get_clean();
        $this->assertTrue(strpos($html, 'Manufacturer: Maker &amp; Co; Model: Model &lt;One&gt;; Year: 2007') !== false);
        $this->assertTrue(strpos($html, 'private-serial') === false);
        $this->assertTrue(strpos($html, '987654321') === false);
    }
}

class AuctionPublicItemTestDatabase
{
    public $sql;
    public function prepare($sql) { $this->sql = $sql; return $this; }
    public function execute($parameters) {}
    public function fetchAll($mode)
    {
        if (strpos($this->sql, 'FROM lots ') !== false) {
            return array(array('id' => '3', 'lot_number' => '1', 'title' => 'Lot', 'description' => ''));
        }
        if (strpos($this->sql, 'FROM auction_items ai JOIN equipment_items') !== false) {
            $item = array('id' => '4', 'lot_id' => '3', 'equipment_id' => '5', 'title' => 'Excavator',
                'description' => '', 'status' => 'active', 'minimum_opening_cents' => '100',
                'minimum_increment_cents' => '25', 'highest_cents' => null);
            foreach (array('manufacturer' => 'Maker & Co', 'model' => 'Model <One>', 'manufacture_year' => '2007') as $field => $value) {
                if (strpos($this->sql, 'e.' . $field) !== false) {
                    $item[$field] = $value;
                }
            }
            if (strpos($this->sql, 'serial_number') !== false) {
                $item['serial_number'] = 'private-serial';
            }
            if (strpos($this->sql, 'reserve_cents') !== false) {
                $item['reserve_cents'] = '987654321';
            }
            return array($item);
        }
        return array();
    }
}

class AuctionTestDatabase
{
    public $sql;
    public $parameters;
    public $queries = array();
    public $row = false;
    public $transaction;
    public function prepare($sql) { $this->sql = $sql; $this->queries[] = $sql; return $this; }
    public function execute($parameters) { $this->parameters = $parameters; }
    public function fetchAll($mode) { return array(); }
    public function fetch($mode) { return $this->row; }
    public function beginTransaction() { $this->transaction = 'begin'; }
    public function rollBack() { $this->transaction = 'rollback'; }
    public function commit() { $this->transaction = 'commit'; }
}
