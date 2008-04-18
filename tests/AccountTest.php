<?php
require_once dirname(__FILE__) . '/../includes/account_helpers.php';
require_once dirname(__FILE__) . '/../includes/auction_init.php';
require_once dirname(__FILE__) . '/../models/Account.php';
require_once dirname(__FILE__) . '/../controllers/AccountController.php';

class AccountTestModel
{
    var $user = false;
    var $created = false;
    var $fail = false;

    function findByEmail($email)
    {
        if ($this->fail) {
            throw new Exception('database failure');
        }
        return $this->user;
    }

    function findById($id)
    {
        if ($this->fail) {
            throw new Exception('database failure');
        }
        return $this->user;
    }

    function createBidder($data, $hash, $version)
    {
        if ($this->fail) {
            throw new Exception('database failure');
        }
        $this->created = array($data, $hash, $version);
    }
}

class AccountTestStatement
{
    var $parameters;
    var $success = true;
    var $row = false;

    function execute($parameters)
    {
        $this->parameters = $parameters;
        return $this->success;
    }

    function fetch($mode)
    {
        return $this->row;
    }
}

class AccountTestDatabase
{
    var $statement;
    var $sql;

    function __construct()
    {
        $this->statement = new AccountTestStatement();
    }

    function prepare($sql)
    {
        $this->sql = $sql;
        return $this->statement;
    }
}

class AccountTest extends PHPUnit_Framework_TestCase
{
    function registrationInput()
    {
        return array('first_name' => 'A', 'last_name' => 'Bidder',
            'email' => 'bidder@example.com', 'company' => 'Example Ltd',
            'address_line1' => '1 Main St', 'address_line2' => 'Unit 2',
            'city' => 'Town', 'region' => 'Region', 'postal_code' => '12345',
            'country' => 'Country', 'phone' => '+1 555 0100',
            'password' => 'correct horse', 'password_confirm' => 'correct horse',
            'terms' => '1', 'terms_version' => ACCOUNT_TERMS_VERSION);
    }

    function testRegistrationRecordsVersionAndHashedPassword()
    {
        $model = new AccountTestModel();
        $controller = new AccountController($model);
        $data = array();
        $errors = $controller->register($this->registrationInput(), $data);
        $this->assertEquals(array(), $errors);
        $this->assertEquals(ACCOUNT_TERMS_VERSION, $model->created[2]);
        $this->assertEquals('A', $model->created[0]['first_name']);
        $this->assertEquals('Bidder', $model->created[0]['last_name']);
        $this->assertTrue(account_password_verify('correct horse', $model->created[1]));
        $this->assertFalse(account_password_verify('wrong password', $model->created[1]));
        $this->assertFalse(account_password_verify('correct horse', 'not-a-bcrypt-hash'));
    }

    function testRegistrationRejectsMissingFieldsAndStaleOrUnacceptedTerms()
    {
        $model = new AccountTestModel();
        $controller = new AccountController($model);
        $input = $this->registrationInput();
        $input['first_name'] = ' ';
        $input['email'] = 'not-an-email';
        $input['address_line1'] = '';
        $input['phone'] = array('bad');
        $input['password_confirm'] = 'other';
        unset($input['terms']);
        $data = array();
        $this->assertTrue(count($controller->register($input, $data)) >= 6);
        $this->assertFalse($model->created);
        $input = $this->registrationInput();
        $input['terms_version'] = 'old';
        $this->assertTrue(count($controller->register($input, $data)) > 0);
        $this->assertFalse($model->created);
    }

    function testRegistrationReportsDatabaseFailureAndDuplicate()
    {
        $model = new AccountTestModel();
        $controller = new AccountController($model);
        $data = array();
        $model->fail = true;
        $errors = $controller->register($this->registrationInput(), $data);
        $this->assertContains('database error', $errors[0]);
        $model->fail = false;
        $model->user = array('id' => 1);
        $errors = $controller->register($this->registrationInput(), $data);
        $this->assertContains('already uses', $errors[0]);
        $this->assertFalse($model->created);
    }

    function testAddressRequiresCityAndCountryButAllowsOptionalFields()
    {
        $controller = new AccountController(new AccountTestModel());
        $input = $this->registrationInput();
        unset($input['company'], $input['address_line2'], $input['region'], $input['postal_code']);
        $data = array();
        $this->assertEquals(array(), $controller->validateRegistration($input, $data));
        $input['city'] = '';
        $input['country'] = '';
        $this->assertEquals(2, count($controller->validateRegistration($input, $data)));
    }

    function testBlockedUserCannotSignInAndExistingSessionIsRevoked()
    {
        $hash = account_password_hash('correct horse');
        $model = new AccountTestModel();
        $model->user = array('id' => 1, 'password_hash' => $hash,
            'is_blocked' => '1', 'role' => 'bidder');
        $controller = new AccountController($model);
        $_SESSION = array();
        $this->assertNotEquals('', $controller->login(array('email' => 'x@example.com', 'password' => 'correct horse')));
        $this->assertFalse(isset($_SESSION['account_user_id']));
        $_SESSION['account_user_id'] = 1;
        $this->assertFalse(account_current_user($model));
        $this->assertFalse(isset($_SESSION['account_user_id']));
        $this->assertTrue(account_is_active(array('is_blocked' => 0)));
        $this->assertFalse(account_is_active(array('is_blocked' => null)));
        $model->user['is_blocked'] = '0';
        $model->user['role'] = 'admin';
        $_SESSION['account_user_id'] = 1;
        $user = account_current_user($model);
        $this->assertEquals('admin', $user['role']);
        $GLOBALS['accountModel'] = $model;
        $user = Auth::requireLogin();
        $this->assertEquals('admin', $user['role']);
        $user = Auth::requireAdmin();
        $this->assertEquals('admin', $user['role']);
        unset($GLOBALS['accountModel']);
    }

    function testCsrfAndOutputEscaping()
    {
        $_SESSION = array();
        $token = Csrf::getToken();
        $this->assertTrue(Csrf::validate($token));
        $this->assertFalse(Csrf::validate($token . 'x'));
        $this->assertFalse(Csrf::validate(array($token)));
        $this->assertEquals('&lt;script&gt;&quot;&#039;', account_escape('<script>"\''));
    }

    function renderAccount($user, $auctions, $nowUtc, $searchText = '', $bidHistory = array())
    {
        $csrf = 'token';
        ob_start();
        require dirname(__FILE__) . '/../views/account.php';
        return ob_get_clean();
    }

    function testBidderAccountListsAvailabilityAndEscapesAuctionTitles()
    {
        $timezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        $user = array('first_name' => 'A', 'last_name' => 'Bidder', 'role' => 'bidder');
        $auctions = array(
            array('id' => '7', 'title' => '<Live>', 'status' => 'scheduled', 'starts_at' => '2026-01-01 10:00:00', 'interest_auction_id' => '7', 'reminder_requested' => '1', 'email' => 'private@example.com'),
            array('id' => '8', 'title' => 'Future', 'status' => 'active', 'starts_at' => '2026-01-01 10:00:01', 'interest_auction_id' => null, 'reminder_requested' => null),
            array('id' => '9', 'title' => 'Tracked future', 'status' => 'scheduled', 'starts_at' => '2026-01-01 10:00:02', 'interest_auction_id' => '9', 'reminder_requested' => '0')
        );
        $html = $this->renderAccount($user, $auctions, '2026-01-01 10:00:00');
        date_default_timezone_set($timezone);
        $this->assertContains('auction_detail.php?id=7', $html);
        $this->assertContains('auction_detail.php?id=8', $html);
        $this->assertContains('&lt;Live&gt;', $html);
        $this->assertNotContains('<Live>', $html);
        $this->assertContains('2026-01-01 10:00:00 UTC', $html);
        $this->assertContains('>Active</td>', $html);
        $this->assertContains('Upcoming - bidding not yet available', $html);
        $this->assertContains('Register interest or request a reminder', $html);
        $this->assertContains('Interest registered; reminder requested', $html);
        $this->assertContains('Interest registered; reminder not requested', $html);
        $this->assertContains('Update preferences', $html);
        $this->assertContains('Not registered', $html);
        $this->assertNotContains('private@example.com', $html);
        $this->assertNotContains('Manage bidders', $html);
    }

    function testBidderSearchFormEscapesSearchAndOffersRecoveryForNoResults()
    {
        $user = array('first_name' => 'A', 'last_name' => 'Bidder', 'role' => 'bidder');
        $search = '<script>"\'&';
        $html = $this->renderAccount($user, array(), '2026-01-01 10:00:00', $search);
        $this->assertContains('<form action="account.php" method="get">', $html);
        $this->assertContains('name="search" id="search" value="&lt;script&gt;&quot;&#039;&amp;"', $html);
        $this->assertContains('No active or upcoming auctions match &quot;&lt;script&gt;&quot;&#039;&amp;&quot;.', $html);
        $this->assertContains('Try another search', $html);
        $this->assertContains('<a href="account.php">Clear search</a>', $html);
        $this->assertNotContains($search, $html);
    }

    function testBidHistoryEscapesPublicLabelsAndDisplaysOwnAmountAndUtcTime()
    {
        $user = array('first_name' => 'A', 'last_name' => 'Bidder', 'role' => 'bidder');
        $history = array(array('auction_id' => '7', 'auction_title' => '<Closed auction>',
            'lot_number' => '<1>', 'lot_title' => 'Lot & title', 'item_title' => '<Excavator>',
            'amount_cents' => '18446744073709551615', 'placed_at' => '2026-01-01 09:30:15',
            'email' => 'other@example.com', 'phone' => 'private-phone', 'reserve_cents' => '87654321'));
        $html = $this->renderAccount($user, array(), '2026-01-01 10:00:00', 'unrelated search', $history);
        $this->assertContains('Your bid history', $html);
        $this->assertContains('auction_detail.php?id=7', $html);
        $this->assertContains('&lt;Closed auction&gt;', $html);
        $this->assertContains('&lt;1&gt; - Lot &amp; title', $html);
        $this->assertContains('&lt;Excavator&gt;', $html);
        $this->assertContains('Your bid (ZAR)', $html);
        $this->assertContains('R 184,467,440,737,095,516.15', $html);
        $this->assertContains('2026-01-01 09:30:15 UTC', $html);
        $this->assertNotContains('<Closed auction>', $html);
        $this->assertNotContains('<Excavator>', $html);
        $this->assertNotContains('other@example.com', $html);
        $this->assertNotContains('private-phone', $html);
        $this->assertNotContains('87654321', $html);
        $this->assertNotContains('bid.php', $html);
    }

    function testAccountEmptyStateAndAdministratorLinks()
    {
        $user = array('first_name' => 'A', 'last_name' => 'User', 'role' => 'bidder');
        $html = $this->renderAccount($user, array(), '2026-01-01 10:00:00');
        $this->assertContains('No active or upcoming auctions.', $html);
        $this->assertContains('You have not placed any bids yet.', $html);
        $user['role'] = 'admin';
        $html = $this->renderAccount($user, array(), '2026-01-01 10:00:00');
        $this->assertContains('admin_bidders.php', $html);
        $this->assertContains('admin/items.php', $html);
        $this->assertContains('admin_auctions.php', $html);
        $this->assertContains('admin_bids.php', $html);
        $this->assertContains('admin_auction_report.php', $html);
        $this->assertContains('logout.php', $html);
        $this->assertNotContains('Active and upcoming auctions', $html);
        $this->assertNotContains('No active or upcoming auctions.', $html);
        $this->assertNotContains('Your bid history', $html);
        $this->assertNotContains('You have not placed any bids yet.', $html);
    }

    function testInsertUsesBidderStatusAndAcceptanceTimestamp()
    {
        $db = new AccountTestDatabase();
        $model = new Account($db);
        $input = $this->registrationInput();
        $before = gmdate('Y-m-d H:i:s');
        $model->createBidder($input, 'hash', ACCOUNT_TERMS_VERSION);
        $after = gmdate('Y-m-d H:i:s');
        $values = $db->statement->parameters;
        $this->assertEquals('A', $values[2]);
        $this->assertEquals('Bidder', $values[3]);
        $this->assertEquals('1 Main St', $values[6]);
        $this->assertEquals('Town', $values[8]);
        $this->assertEquals('bidder', $values[12]);
        $this->assertEquals(0, $values[13]);
        $this->assertEquals(ACCOUNT_TERMS_VERSION, $values[14]);
        $this->assertTrue($values[15] >= $before && $values[15] <= $after);
        $this->assertEquals($values[15], $values[16]);
        $this->assertEquals($values[15], $values[17]);
    }

    function testInsertFailureIsNotReportedAsSuccess()
    {
        $db = new AccountTestDatabase();
        $db->statement->success = false;
        $model = new Account($db);
        try {
            $model->createBidder($this->registrationInput(), 'hash', ACCOUNT_TERMS_VERSION);
            $this->fail('Expected database failure');
        } catch (Exception $e) {
            $this->assertEquals('Account creation failed.', $e->getMessage());
        }
    }

    function testLookupUsesCurrentSchemaAndOmitsContactDetailsFromSessionUser()
    {
        $db = new AccountTestDatabase();
        $model = new Account($db);
        $db->statement->row = array('id' => 4, 'role' => 'bidder', 'is_blocked' => '0');
        $user = $model->findByEmail('bidder@example.com');
        $this->assertEquals(4, $user['id']);
        $this->assertContains('password_hash', $db->sql);
        $this->assertContains('is_blocked', $db->sql);
        $this->assertNotContains('password_salt', $db->sql);
        $model->findById(4);
        $this->assertContains('first_name', $db->sql);
        $this->assertContains('last_name', $db->sql);
        $this->assertNotContains('phone', $db->sql);
        $this->assertNotContains('address', $db->sql);
    }
}
