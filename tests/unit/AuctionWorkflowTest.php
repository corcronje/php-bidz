<?php
require_once dirname(__FILE__) . '/../../classes/Money.php';
require_once dirname(__FILE__) . '/../../classes/AuctionWorkflow.php';
require_once dirname(__FILE__) . '/../../classes/Bidding.php';
require_once dirname(__FILE__) . '/../../includes/auction_init.php';

class AuctionWorkflowTest extends PHPUnit_Framework_TestCase
{
    public function testAdminListShowsSavedStatusAndLocalStartAlongsideLinkedTitles()
    {
        $auction = false;
        $searchText = '<Plant>';
        $statusFilter = '';
        $equipmentSearch = '';
        $filterQuery = http_build_query(array('search' => $searchText, 'status' => $statusFilter));
        $csrfToken = 'token';
        $values = array('title' => '', 'description' => '', 'status' => 'scheduled', 'starts_at' => '');
        $auctions = array(
            array('id' => '7', 'title' => '<Plant>', 'status' => 'scheduled', 'starts_at' => '2000-01-01 23:30:15', 'interest_count' => '2', 'reminder_count' => '1', 'email' => 'private@example.com'),
            array('id' => '8', 'title' => 'Future plant', 'status' => 'active', 'starts_at' => '2099-01-01 08:00:00', 'interest_count' => '0', 'reminder_count' => '0')
        );
        $timezone = date_default_timezone_get();
        date_default_timezone_set('Africa/Johannesburg');
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_workflow/admin.php';
        $html = ob_get_clean();
        date_default_timezone_set($timezone);

        $this->assertContains('<a href="admin_auctions.php?id=7&amp;search=%3CPlant%3E&amp;status=">&lt;Plant&gt;</a> - Saved status: scheduled; Start: 2000-01-02 01:30:15 Africa/Johannesburg; Registered interests: 2; Reminder requests: 1', $html);
        $this->assertContains('<a href="admin_auctions.php?id=8&amp;search=%3CPlant%3E&amp;status=">Future plant</a> - Saved status: active; Start: 2099-01-01 10:00:00 Africa/Johannesburg; Registered interests: 0; Reminder requests: 0', $html);
        $this->assertContains('<form action="admin_auctions.php" method="get">', $html);
        $this->assertContains('name="search" id="search" value="&lt;Plant&gt;"', $html);
        $this->assertNotContains('<Plant>', $html);
        $this->assertNotContains('private@example.com', $html);
    }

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
        $this->assertTrue(strpos($db->sql, "status <> 'closed'") === false);
    }

    public function testBidderAuctionQueryExcludesClosedAcrossBothSearchFields()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->auctions('a%_', false);
        $this->assertEquals(array('%a=%=_%', '%a=%=_%'), $db->parameters);
        $this->assertContains("(title LIKE ? ESCAPE '=' OR description LIKE ? ESCAPE '=') AND status <> 'closed'", $db->sql);
        $this->assertContains('SELECT id, title, description, status, starts_at FROM auctions', $db->sql);
    }

    public function testAdminAuctionQueryFiltersSavedStatusAndLiteralSearch()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->auctions("plant%_'", true, 'closed');
        $this->assertEquals(array("%plant=%=_'%", "%plant=%=_'%", 'closed'), $db->parameters);
        $this->assertContains("(title LIKE ? ESCAPE '=' OR description LIKE ? ESCAPE '=') AND status = ? ORDER BY starts_at DESC, id DESC", $db->sql);
        $this->assertNotContains("plant%_'", $db->sql);
    }

    public function testInterestCountsComposeWithSearchAndStatusFilters()
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers())) {
            $this->markTestSkipped('PDO SQLite is required for this auction list test.');
        }
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE auctions (id INTEGER, title TEXT, description TEXT, status TEXT, starts_at TEXT)');
        $db->exec('CREATE TABLE auction_interests (auction_id INTEGER, bidder_id INTEGER, reminder_requested INTEGER, reminder_sent_at TEXT)');
        $db->exec("INSERT INTO auctions VALUES (1, 'Plant %_', '', 'scheduled', '2008-10-01 10:00:00')");
        $db->exec("INSERT INTO auctions VALUES (2, 'No interests', 'Plant %_', 'scheduled', '2008-10-02 10:00:00')");
        $db->exec("INSERT INTO auctions VALUES (3, 'Plant %_', '', 'closed', '2008-10-03 10:00:00')");
        $db->exec("INSERT INTO auctions VALUES (4, 'Plant extra', '', 'scheduled', '2008-10-04 10:00:00')");
        $db->exec("INSERT INTO auction_interests VALUES (1, 10, 1, '2008-09-01 10:00:00')");
        $db->exec('INSERT INTO auction_interests VALUES (1, 11, 0, NULL)');
        $db->exec('INSERT INTO auction_interests VALUES (3, 10, 1, NULL)');
        $workflow = new AuctionWorkflow($db);

        $rows = $workflow->auctions('Plant %_', true, 'scheduled', true);
        $this->assertEquals(2, count($rows));
        $this->assertEquals(2, $rows[0]['id']);
        $this->assertEquals(0, $rows[0]['interest_count']);
        $this->assertEquals(0, $rows[0]['reminder_count']);
        $this->assertEquals(1, $rows[1]['id']);
        $this->assertEquals(2, $rows[1]['interest_count']);
        $this->assertEquals(1, $rows[1]['reminder_count']);

        $closed = $workflow->auctions('Plant %_', true, 'closed', true);
        $this->assertEquals(1, count($closed));
        $this->assertEquals(3, $closed[0]['id']);
        $this->assertEquals(1, $closed[0]['interest_count']);
        $this->assertEquals(1, $closed[0]['reminder_count']);
        $this->assertEquals(array(), $workflow->auctions('Plant %_', false, 'closed', true));

        $db->exec('UPDATE auction_interests SET reminder_requested = 0 WHERE auction_id = 1 AND bidder_id = 10');
        $rows = $workflow->auctions('Plant %_', true, 'scheduled', true);
        $this->assertEquals(2, $rows[1]['interest_count']);
        $this->assertEquals(0, $rows[1]['reminder_count']);

        $public = $workflow->auctions('Plant %_');
        $this->assertEquals(3, count($public));
        $this->assertFalse(array_key_exists('interest_count', $public[0]));
        $this->assertFalse(array_key_exists('reminder_count', $public[0]));
        $bidder = $workflow->bidderAuctions(10);
        $this->assertFalse(array_key_exists('interest_count', $bidder[0]));
        $this->assertFalse(array_key_exists('reminder_count', $bidder[0]));
    }

    public function testInterestCountsRequireExplicitAdminSelection()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->auctions("plant%_'", false, 'active', true);
        $this->assertEquals(array("%plant=%=_'%", "%plant=%=_'%", 'active'), $db->parameters);
        $this->assertContains('(SELECT COUNT(*) FROM auction_interests i WHERE i.auction_id = auctions.id) AS interest_count', $db->sql);
        $this->assertContains('(SELECT COUNT(*) FROM auction_interests i WHERE i.auction_id = auctions.id AND i.reminder_requested = 1) AS reminder_count', $db->sql);
        $this->assertContains("AND status <> 'closed' AND status = ? ORDER BY starts_at DESC, id DESC", $db->sql);
        foreach (array(false, 1, 'true', null) as $flag) {
            $workflow->auctions('', true, '', $flag);
            $this->assertNotContains('auction_interests', $db->sql);
        }
    }

    public function testPublicListDoesNotRenderInterestCounts()
    {
        $searchText = '';
        $nowUtc = '2008-09-01 10:00:00';
        $auctions = array(array('id' => '7', 'title' => 'Plant', 'description' => '', 'status' => 'scheduled',
            'starts_at' => '2008-10-01 10:00:00', 'interest_count' => '4321', 'reminder_count' => '1234'));
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_workflow/list.php';
        $html = ob_get_clean();
        $this->assertContains('>Plant</a>', $html);
        $this->assertNotContains('4321', $html);
        $this->assertNotContains('1234', $html);
        $this->assertNotContains('Reminder requests', $html);
        $this->assertNotContains('Registered interests', $html);
    }

    public function testEquipmentQueryIncludesOptionalIdentificationDetails()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->equipment();
        $this->assertEquals(array(), $db->parameters);
        $this->assertContains('SELECT id, title, manufacturer, model, manufacture_year FROM equipment_items ORDER BY title, id', $db->sql);
        $this->assertNotContains('serial_number', $db->sql);
    }

    public function testEquipmentSearchUsesPreparedPatternsForIdentificationFields()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->equipment('loader');
        $this->assertEquals(array('%loader%', '%loader%', '%loader%', '%loader%'), $db->parameters);
        $this->assertContains("WHERE (title LIKE ? ESCAPE '=' OR manufacturer LIKE ? ESCAPE '=' OR model LIKE ? ESCAPE '=' OR manufacture_year LIKE ? ESCAPE '=') ORDER BY title, id", $db->sql);
        $this->assertNotContains('serial_number', $db->sql);
    }

    public function testEquipmentSearchMatchesLiteralTextInEachIdentificationField()
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers())) {
            $this->markTestSkipped('PDO SQLite is required for this equipment search test.');
        }
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE equipment_items (id INTEGER, title TEXT, manufacturer TEXT, model TEXT, manufacture_year INTEGER, serial_number TEXT)');
        $db->exec("INSERT INTO equipment_items VALUES (1, 'Loader %_=', NULL, NULL, NULL, 'private')");
        $db->exec("INSERT INTO equipment_items VALUES (2, 'Crane', 'Maker %_=', NULL, 2007, 'private')");
        $db->exec("INSERT INTO equipment_items VALUES (3, 'Digger', NULL, 'Model %_=', 2008, 'private')");
        $db->exec("INSERT INTO equipment_items VALUES (4, 'Truck', 'Maker XYZ', 'Model XYZ', 2009, '%_=')");
        $workflow = new AuctionWorkflow($db);
        $rows = $workflow->equipment('%_=');
        $this->assertEquals(3, count($rows));
        $this->assertEquals(array(2, 3, 1), array($rows[0]['id'], $rows[1]['id'], $rows[2]['id']));
        $this->assertFalse(array_key_exists('serial_number', $rows[0]));
        $rows = $workflow->equipment('2008');
        $this->assertEquals(1, count($rows));
        $this->assertEquals(3, $rows[0]['id']);
        $this->assertEquals(4, count($workflow->equipment()));

        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->equipment("a%_='\\");
        $this->assertEquals(array("%a=%=_=='\\%", "%a=%=_=='\\%", "%a=%=_=='\\%", "%a=%=_=='\\%"), $db->parameters);
        $this->assertNotContains("a%_='\\", $db->sql);
    }

    public function testEquipmentSearchFilterRejectsMalformedInput()
    {
        $this->assertSame('', auction_equipment_search_filter(array()));
        $this->assertSame('Loader', auction_equipment_search_filter(array('equipment_search' => ' Loader ')));
        foreach (array(array('Loader'), array(), null, 1) as $invalid) {
            try {
                auction_equipment_search_filter(array('equipment_search' => $invalid));
                $this->fail('Invalid equipment search must be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('Invalid equipment search.', $exception->getMessage());
            }
        }
    }

    public function testAdminEquipmentFilterRetainsStateAcrossFormsAndLinks()
    {
        $auction = array('id' => '7');
        $id = '7';
        $searchText = 'Plant & parts';
        $statusFilter = 'active';
        $equipmentSearch = 'Model <&';
        $filterQuery = http_build_query(array('search' => $searchText, 'status' => $statusFilter, 'equipment_search' => $equipmentSearch));
        $csrfToken = 'token<&';
        $values = array('title' => '', 'description' => '', 'status' => 'scheduled', 'starts_at' => '');
        $auctions = array(array('id' => '7', 'title' => 'Plant', 'status' => 'active', 'starts_at' => '2008-06-11 08:00:00', 'interest_count' => '0', 'reminder_count' => '0'));
        $lots = array(array('id' => '3', 'lot_number' => '1', 'title' => 'Lot', 'items' => array()));
        $equipment = array(array('id' => '8', 'title' => 'Loader', 'serial_number' => 'private-serial'));
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_workflow/admin.php';
        $html = ob_get_clean();

        $query = 'search=Plant+%26+parts&amp;status=active&amp;equipment_search=Model+%3C%26';
        $this->assertContains('<input type="hidden" name="id" value="7" />', $html);
        $this->assertContains('name="search" id="search" value="Plant &amp; parts"', $html);
        $this->assertContains('<option value="active" selected="selected">Active</option>', $html);
        $this->assertContains('name="equipment_search" id="equipment_search" value="Model &lt;&amp;"', $html);
        $this->assertContains('<a href="admin_auctions.php?id=7">Clear filters</a>', $html);
        $this->assertContains('admin_auctions.php?id=7&amp;' . $query, $html);
        $this->assertContains('admin_auctions.php?' . $query, $html);
        $this->assertEquals(3, substr_count($html, '<form action="admin_auctions.php?' . $query . '" method="post">'));
        $this->assertEquals(3, substr_count($html, 'name="csrf_token" value="token&lt;&amp;"'));
        $this->assertNotContains('private-serial', $html);

        $equipment = array();
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_workflow/admin.php';
        $html = ob_get_clean();
        $this->assertContains('No equipment matches your search.', $html);
        $this->assertNotContains('name="equipment_id"', $html);
        $this->assertContains('name="equipment_search" id="equipment_search" value="Model &lt;&amp;"', $html);
    }

    public function testAdminStatusFilterRejectsInvalidAndMalformedInput()
    {
        $this->assertSame('', auction_status_filter(array()));
        foreach (array('', 'scheduled', 'active', 'closed') as $status) {
            $this->assertSame($status, auction_status_filter(array('status' => $status)));
        }
        foreach (array('Active', ' active', 'open', "closed' OR 1=1", array('active'), null, 0) as $status) {
            try {
                auction_status_filter(array('status' => $status));
                $this->fail('Invalid status must be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('Invalid auction status filter.', $exception->getMessage());
            }
        }
    }

    public function testAdminListPreservesSearchAndStatusAcrossActions()
    {
        $auction = false;
        $searchText = 'Plant & parts';
        $statusFilter = 'active';
        $equipmentSearch = 'Loader';
        $filterQuery = http_build_query(array('search' => $searchText, 'status' => $statusFilter, 'equipment_search' => $equipmentSearch));
        $csrfToken = 'token';
        $values = array('title' => '', 'description' => '', 'status' => 'scheduled', 'starts_at' => '');
        $auctions = array(array('id' => '7', 'title' => 'Plant', 'status' => 'active', 'starts_at' => '2008-06-11 08:00:00', 'interest_count' => '0', 'reminder_count' => '0'));
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_workflow/admin.php';
        $html = ob_get_clean();

        $this->assertContains('name="search" id="search" value="Plant &amp; parts"', $html);
        $this->assertContains('<option value="active" selected="selected">Active</option>', $html);
        $this->assertContains('name="equipment_search" id="equipment_search" value="Loader"', $html);
        $this->assertContains('<a href="admin_auctions.php">Clear filters</a>', $html);
        $this->assertContains('admin_auctions.php?id=7&amp;search=Plant+%26+parts&amp;status=active&amp;equipment_search=Loader', $html);
        $this->assertContains('<form action="admin_auctions.php?search=Plant+%26+parts&amp;status=active&amp;equipment_search=Loader" method="post">', $html);
    }

    public function testEquipmentOptionsEscapeDetailsAndAllowMissingOptionalFields()
    {
        $auction = true;
        $id = '7';
        $searchText = '';
        $statusFilter = '';
        $equipmentSearch = '';
        $filterQuery = '';
        $csrfToken = 'token';
        $values = array('title' => '', 'description' => '', 'status' => 'scheduled', 'starts_at' => '');
        $auctions = array();
        $lots = array(array('id' => '3', 'lot_number' => '1', 'title' => 'Lot', 'items' => array()));
        $equipment = array(
            array('id' => '8', 'title' => 'Loader <&', 'manufacturer' => 'Maker & <Co>',
                'model' => 'Model "X"', 'manufacture_year' => '2007'),
            array('id' => '9', 'title' => 'Spare part')
        );
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_workflow/admin.php';
        $html = ob_get_clean();

        $this->assertContains('<option value="8">Loader &lt;&amp; (#8); Manufacturer: Maker &amp; &lt;Co&gt;; Model: Model &quot;X&quot;; Year: 2007</option>', $html);
        $this->assertContains('<option value="9">Spare part (#9)</option>', $html);
        $this->assertNotContains('Maker & <Co>', $html);
        $this->assertNotContains('Model "X"', $html);
    }

    public function testBidderAuctionsOnlyLoadCurrentBiddersInterest()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->bidderAuctions('17');
        $this->assertEquals(array('17'), $db->parameters);
        $this->assertContains('LEFT JOIN auction_interests i ON i.auction_id = a.id AND i.bidder_id = ?', $db->sql);
        $this->assertContains("WHERE a.status <> 'closed'", $db->sql);
        $this->assertContains('i.reminder_requested', $db->sql);
    }

    public function testBidderDashboardSearchKeepsInterestAndUsesLiteralPreparedPatterns()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $search = auction_account_search_filter(array('search' => " a%_=' "));
        $workflow->bidderAuctions('17', $search);
        $this->assertEquals(array('17', "%a=%=_=='%", "%a=%=_=='%"), $db->parameters);
        $this->assertNotContains("a%_='", $db->sql);
        $this->assertContains("WHERE a.status <> 'closed' AND (a.title LIKE ? ESCAPE '=' OR a.description LIKE ? ESCAPE '=')", $db->sql);
        $this->assertContains('LEFT JOIN auction_interests i ON i.auction_id = a.id AND i.bidder_id = ?', $db->sql);
        $this->assertContains('i.auction_id AS interest_auction_id, i.reminder_requested', $db->sql);
        $this->assertContains('ORDER BY a.starts_at DESC, a.id DESC', $db->sql);
    }

    public function testAccountSearchFilterAcceptsTrimmedTextAndRejectsNonStrings()
    {
        $this->assertSame('', auction_account_search_filter(array()));
        foreach (array('' => '', ' ' => '', ' Loader ' => 'Loader', ' 0 ' => '0') as $input => $expected) {
            $this->assertSame($expected, auction_account_search_filter(array('search' => $input)));
        }
        foreach (array(array(), array('Loader'), array('nested' => array('Loader')), null, 0, 1.5, false, true, new stdClass()) as $invalid) {
            try {
                auction_account_search_filter(array('search' => $invalid));
                $this->fail('Non-string account search must be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('Invalid auction search.', $exception->getMessage());
            }
        }
    }

    public function testAccountSearchFilterLimitsRawInputTo190Bytes()
    {
        $maximum = str_repeat('a', 187) . '%_=';
        $multibyte = str_repeat("\xc3\xa9", 95);
        foreach (array(substr($maximum, 1), $maximum, $multibyte) as $valid) {
            $this->assertSame($valid, auction_account_search_filter(array('search' => $valid)));
        }
        $this->assertSame(str_repeat('a', 188), auction_account_search_filter(array('search' => ' ' . str_repeat('a', 188) . ' ')));
        $this->assertSame('', auction_account_search_filter(array('search' => str_repeat(' ', 190))));
        foreach (array($maximum . 'a', ' ' . $maximum, $maximum . ' ', $multibyte . 'a', str_repeat("\xc3\xa9", 96), str_repeat(' ', 191)) as $invalid) {
            try {
                auction_account_search_filter(array('search' => $invalid));
                $this->fail('An account search over 190 raw bytes must be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('Invalid auction search.', $exception->getMessage());
            }
        }
    }

    public function testBidHistoryIsPreparedAndLimitedToTheRequestedBidder()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $this->assertEquals(array(), $workflow->bidderBidHistory('17'));
        $this->assertEquals(array('17'), $db->parameters);
        $this->assertContains('WHERE b.bidder_id = ? ORDER BY b.placed_at DESC, b.id DESC', $db->sql);
        $this->assertContains('JOIN auction_items ai ON ai.id = b.auction_item_id', $db->sql);
        $this->assertContains('JOIN auctions a ON a.id = ai.auction_id', $db->sql);
        $this->assertContains('JOIN lots l ON l.id = ai.lot_id', $db->sql);
        $this->assertContains('JOIN equipment_items e ON e.id = ai.equipment_item_id', $db->sql);
        $this->assertContains('SELECT a.id AS auction_id, a.title AS auction_title, l.lot_number, l.title AS lot_title, e.title AS item_title, b.amount_cents, b.placed_at FROM bids b', $db->sql);
        $this->assertNotContains('reserve', $db->sql);
        $this->assertNotContains('users', $db->sql);
        $this->assertNotContains('status', $db->sql);
        $workflow->bidderBidHistory("17 OR 1=1");
        $this->assertEquals(array("17 OR 1=1"), $db->parameters);
        $this->assertNotContains('17 OR 1=1', $db->sql);
    }

    public function testBidHistorySearchUsesLiteralPreparedPatternsWithinBidderScope()
    {
        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->bidderBidHistory('17', "a%_='");
        $this->assertEquals(array('17', "%a=%=_=='%", "%a=%=_=='%", "%a=%=_=='%", "%a=%=_=='%"), $db->parameters);
        $this->assertContains('WHERE b.bidder_id = ? AND (a.title LIKE ? ESCAPE \'=\' OR l.lot_number LIKE ? ESCAPE \'=\' OR l.title LIKE ? ESCAPE \'=\' OR e.title LIKE ? ESCAPE \'=\')', $db->sql);
        $this->assertContains('ORDER BY b.placed_at DESC, b.id DESC', $db->sql);
        $this->assertNotContains("a%_='", $db->sql);
    }

    public function testBidHistorySearchFilterAcceptsTextAndRejectsMalformedInput()
    {
        $this->assertSame('', auction_bid_history_search_filter(array()));
        $this->assertSame('Loader', auction_bid_history_search_filter(array('bid_history_search' => ' Loader ')));
        foreach (array(array(), array('Loader'), null, 1, true, new stdClass()) as $invalid) {
            try {
                auction_bid_history_search_filter(array('bid_history_search' => $invalid));
                $this->fail('Invalid bid-history search must be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('Invalid bid history search.', $exception->getMessage());
            }
        }
    }

    public function testBidHistorySearchFilterLimitsRawInputTo190Bytes()
    {
        $maximum = str_repeat('a', 187) . '%_=';
        $this->assertSame($maximum, auction_bid_history_search_filter(array('bid_history_search' => $maximum)));
        $multibyte = str_repeat("\xc3\xa9", 95);
        $this->assertSame($multibyte, auction_bid_history_search_filter(array('bid_history_search' => $multibyte)));
        foreach (array($maximum . 'a', ' ' . $maximum, $multibyte . 'a') as $invalid) {
            try {
                auction_bid_history_search_filter(array('bid_history_search' => $invalid));
                $this->fail('An overlong bid-history search must be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('Invalid bid history search.', $exception->getMessage());
            }
        }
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
        $this->assertTrue(strpos($db->queries[1], 'FOR UPDATE') !== false);
        $this->assertTrue(strpos($db->queries[2], 'ON DUPLICATE KEY UPDATE') !== false);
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

    public function testAdminLotQuerySelectsReserveWithoutStoragePaths()
    {
        $db = new AuctionPublicItemTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $lots = $workflow->lots('7', true);
        $this->assertSame('987654321', $lots[0]['items'][0]['reserve_cents']);

        $db = new AuctionTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $workflow->lots('7', true);
        $this->assertContains('ai.minimum_increment_cents, ai.reserve_cents,', $db->queries[1]);
        foreach ($db->queries as $sql) {
            $this->assertNotContains('storage_path', $sql);
        }
        $this->assertEquals(array('7'), $db->parameters);
    }

    public function testReserveSelectionRequiresExplicitTrue()
    {
        foreach (array(false, 1, 'true', null) as $flag) {
            $db = new AuctionPublicItemTestDatabase();
            $workflow = new AuctionWorkflow($db);
            $lots = $workflow->lots('7', $flag);
            $this->assertFalse(array_key_exists('reserve_cents', $lots[0]['items'][0]));
        }
    }

    public function testAdminCurrentLotsFormatPricesAndDistinguishNullFromZeroReserve()
    {
        $auction = array('id' => '7');
        $id = '7';
        $searchText = '';
        $statusFilter = '';
        $equipmentSearch = '';
        $filterQuery = '';
        $csrfToken = 'token';
        $values = array('title' => '', 'description' => '', 'status' => 'scheduled', 'starts_at' => '');
        $auctions = array();
        $equipment = array();
        $lots = array(array('id' => '3', 'lot_number' => '1', 'title' => 'Lot', 'items' => array(
            array('title' => 'Loader <A>', 'status' => 'active', 'minimum_opening_cents' => '123456',
                'minimum_increment_cents' => '25', 'reserve_cents' => '987654321'),
            array('title' => 'No reserve', 'status' => 'active', 'minimum_opening_cents' => '0',
                'minimum_increment_cents' => '100', 'reserve_cents' => null),
            array('title' => 'Zero reserve', 'status' => 'sold', 'minimum_opening_cents' => '1',
                'minimum_increment_cents' => '5', 'reserve_cents' => '0')
        )));
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_workflow/admin.php';
        $html = ob_get_clean();

        $this->assertContains('Loader &lt;A&gt; (active) - Opening amount: R 1,234.56; Increment: R 0.25; Reserve: R 9,876,543.21', $html);
        $this->assertContains('No reserve (active) - Opening amount: R 0.00; Increment: R 1.00; Reserve: None', $html);
        $this->assertContains('Zero reserve (sold) - Opening amount: R 0.01; Increment: R 0.05; Reserve: R 0.00', $html);
    }

    public function testPublicItemDataDoesNotContainSerialNumber()
    {
        $db = new AuctionPublicItemTestDatabase();
        $workflow = new AuctionWorkflow($db);
        $lots = $workflow->lots('7');
        $this->assertEquals('Excavator', $lots[0]['items'][0]['title']);
        $this->assertFalse(array_key_exists('serial_number', $lots[0]['items'][0]));
        $this->assertFalse(strpos($db->sql, 'serial_number') !== false);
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

        // Even if private data is supplied accidentally, the public view must not render it.
        $lots[0]['items'][0]['reserve_cents'] = '987654321';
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
        $this->assertNotContains('9,876,543.21', $html);
        $this->assertNotContains('Reserve:', $html);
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
