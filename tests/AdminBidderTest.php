<?php
require_once dirname(__FILE__) . '/../includes/account_helpers.php';
require_once dirname(__FILE__) . '/../models/AdminBidder.php';
require_once dirname(__FILE__) . '/../controllers/AdminBidderController.php';
require_once dirname(__FILE__) . '/../models/AdminProvisioner.php';

class AdminBidderTestModel
{
    var $bidder = true;
    var $duplicate = false;
    var $saved = false;
    var $status = false;
    function find($id) { return $this->bidder ? array('id' => $id) : false; }
    function emailInUse($email, $id) { return $this->duplicate; }
    function update($id, $data) { $this->saved = array($id, $data); }
    function setBlocked($id, $blocked) { $this->status = array($id, $blocked); }
    function findById($id) {
        return array('id' => $id, 'role' => 'bidder',
            'is_blocked' => $this->status === false ? 0 : $this->status[1]);
    }
}

class AdminBidderTestStatement
{
    var $db;
    var $sql;
    function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    function execute($values) { $this->db->calls[] = array($this->sql, $values); return true; }
    function fetch($mode) { return $this->db->row; }
    function fetchAll($mode) { return array(); }
    function fetchColumn() { return strpos($this->sql, 'DATABASE()') !== false ? 'test' : 1; }
}

class AdminBidderTestDatabase
{
    var $calls = array();
    var $row = false;
    var $began = false;
    var $committed = false;
    var $rolledBack = false;
    function prepare($sql) { return new AdminBidderTestStatement($this, $sql); }
    function beginTransaction() { $this->began = true; return true; }
    function commit() { $this->committed = true; return true; }
    function rollBack() { $this->rolledBack = true; return true; }
}

class AdminBidderTest extends PHPUnit_Framework_TestCase
{
    function input()
    {
        return array('csrf' => 'token', 'first_name' => ' Alice ', 'last_name' => 'Bidder',
            'email' => 'a@example.com', 'company' => 'Company', 'phone' => '555',
            'address_line1' => 'Main', 'address_line2' => '', 'city' => 'City',
            'region' => '', 'postal_code' => '', 'country' => 'Country');
    }

    function testSaveRequiresPostCsrfAndBidderAndRejectsDuplicateEmail()
    {
        $_SESSION = array('account_csrf' => 'token');
        $model = new AdminBidderTestModel();
        $controller = new AdminBidderController($model);
        $input = $this->input();
        $data = array();
        $this->assertTrue(count($controller->save('GET', $input, '1', $data)) > 0);
        $input['csrf'] = array('token');
        $this->assertTrue(count($controller->save('POST', $input, '1', $data)) > 0);
        $input['csrf'] = 'token';
        $model->bidder = false;
        $this->assertTrue(count($controller->save('POST', $input, '1', $data)) > 0);
        $model->bidder = true;
        $model->duplicate = true;
        $this->assertTrue(count($controller->save('POST', $input, '1', $data)) > 0);
        $this->assertFalse($model->saved);
        $model->duplicate = false;
        $this->assertEquals(array(), $controller->save('POST', $input, '1', $data));
        $this->assertEquals('Alice', $model->saved[1]['first_name']);
    }

    function testValidationLimitsRequiredFieldsAndTypes()
    {
        $controller = new AdminBidderController(new AdminBidderTestModel());
        $limits = array('first_name' => 100, 'last_name' => 100, 'company' => 190,
            'phone' => 50, 'address_line1' => 190, 'address_line2' => 190,
            'city' => 100, 'region' => 100, 'postal_code' => 30, 'country' => 100);
        $data = array();
        foreach ($limits as $field => $limit) {
            $input = $this->input();
            $input[$field] = str_repeat('x', $limit);
            $this->assertEquals(array(), $controller->validate($input, $data));
            $input[$field] .= 'x';
            $this->assertTrue(count($controller->validate($input, $data)) > 0);
        }
        $input = $this->input();
        $input['email'] = 'a@' . str_repeat('a', 63) . '.' . str_repeat('b', 63) . '.' . str_repeat('c', 56) . '.com';
        $this->assertEquals(array(), $controller->validate($input, $data));
        $input['email'] = 'a@' . str_repeat('a', 63) . '.' . str_repeat('b', 63) . '.' . str_repeat('c', 57) . '.com';
        $this->assertTrue(count($controller->validate($input, $data)) > 0);
        $input = $this->input();
        $input['email'] = 'bad'; $input['city'] = ''; $input['company'] = array('bad');
        $this->assertTrue(count($controller->validate($input, $data)) >= 3);
    }

    function testStatusRequiresValidPostAndAcceptsOnlyBlockOrReinstate()
    {
        $_SESSION = array('account_csrf' => 'token');
        $model = new AdminBidderTestModel();
        $controller = new AdminBidderController($model);
        $input = array('csrf' => 'token', 'blocked' => '1');
        $this->assertNotEquals('', $controller->changeStatus('GET', $input, '1'));
        $input['csrf'] = 'wrong';
        $this->assertNotEquals('', $controller->changeStatus('POST', $input, '1'));
        $input['csrf'] = 'token'; $input['blocked'] = '2';
        $this->assertNotEquals('', $controller->changeStatus('POST', $input, '1'));
        $input['blocked'] = '1'; $model->bidder = false;
        $this->assertNotEquals('', $controller->changeStatus('POST', $input, '1'));
        $this->assertFalse($model->status);
        $model->bidder = true;
        $this->assertEquals('', $controller->changeStatus('POST', $input, '1'));
        $this->assertEquals(array('1', 1), $model->status);
        $input['blocked'] = '0';
        $this->assertEquals('', $controller->changeStatus('POST', $input, '1'));
        $this->assertEquals(array('1', 0), $model->status);
    }

    function testQueriesTargetBiddersAndNeverModifyRole()
    {
        $db = new AdminBidderTestDatabase();
        $model = new AdminBidder($db);
        $model->all(); $model->find('5');
        $data = $this->input();
        $model->update('5', $data); $model->setBlocked('5', 1);
        foreach ($db->calls as $call) {
            $this->assertContains('role = ?', $call[0]);
            $this->assertEquals('bidder', $call[1][count($call[1]) - 1]);
        }
        $this->assertNotContains('SET role', $db->calls[2][0]);
        $this->assertNotContains('SET role', $db->calls[3][0]);
    }

    function testSearchNormalizesOnlyStringInput()
    {
        $this->assertEquals('', AdminBidderController::searchTerm(array()));
        try {
            AdminBidderController::searchTerm(array('search' => array('Alice')));
            $this->fail('Array searches must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertEquals('Invalid bidder search.', $exception->getMessage());
        }
        $this->assertEquals('', AdminBidderController::searchTerm(array('search' => '   ')));
        $this->assertEquals('0', AdminBidderController::searchTerm(array('search' => ' 0 ')));
        $this->assertEquals('Alice', AdminBidderController::searchTerm(array('search' => ' Alice ')));
    }

    function testStatusFilterAcceptsOnlyExactScalarStrings()
    {
        $this->assertSame('', AdminBidderController::statusFilter(array()));
        foreach (array('', '0', '1') as $value) {
            $this->assertSame($value, AdminBidderController::statusFilter(array('blocked' => $value)));
        }
        foreach (array(array('1'), 0, 1, true, null, ' 1', '0 ', '2', '01') as $value) {
            try {
                AdminBidderController::statusFilter(array('blocked' => $value));
                $this->fail('Invalid status filters must be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertEquals('Invalid bidder status filter.', $exception->getMessage());
            }
        }
    }

    function testSearchUsesLiteralPreparedPatternsAndScopesAllFieldsToBidders()
    {
        $db = new AdminBidderTestDatabase();
        $model = new AdminBidder($db);
        $model->all();
        $model->all("O'Reilly=%_");
        $model->all('0');
        $this->assertEquals(array('bidder'), $db->calls[0][1]);
        $this->assertNotContains(' LIKE ', $db->calls[0][0]);
        $this->assertContains("WHERE role = ? AND (first_name LIKE ? ESCAPE '=' OR last_name LIKE ? ESCAPE '=' OR email LIKE ? ESCAPE '=' OR company LIKE ? ESCAPE '=' OR phone LIKE ? ESCAPE '=') ORDER BY last_name, first_name, id", $db->calls[1][0]);
        $this->assertNotContains("O'Reilly", $db->calls[1][0]);
        $pattern = "%O'Reilly===%=_%";
        $this->assertEquals(array('bidder', $pattern, $pattern, $pattern, $pattern, $pattern), $db->calls[1][1]);
        $this->assertEquals(array('bidder', '%0%', '%0%', '%0%', '%0%', '%0%'), $db->calls[2][1]);
    }

    function testStatusFilterUsesPreparedParameterAlongsideSearch()
    {
        $db = new AdminBidderTestDatabase();
        $model = new AdminBidder($db);
        $model->all('', '');
        $model->all('', '0');
        $model->all("O'Reilly=%_", '1');
        $model->all('', '2');
        $this->assertNotContains('is_blocked = ?', $db->calls[0][0]);
        $this->assertEquals(array('bidder'), $db->calls[0][1]);
        $this->assertContains('WHERE role = ? AND is_blocked = ? ORDER BY', $db->calls[1][0]);
        $this->assertEquals(array('bidder', '0'), $db->calls[1][1]);
        $this->assertContains("phone LIKE ? ESCAPE '=') AND is_blocked = ? ORDER BY", $db->calls[2][0]);
        $pattern = "%O'Reilly===%=_%";
        $this->assertEquals(array('bidder', $pattern, $pattern, $pattern, $pattern, $pattern, '1'), $db->calls[2][1]);
        $this->assertNotContains('is_blocked = ?', $db->calls[3][0]);
        $this->assertEquals(array('bidder'), $db->calls[3][1]);
    }

    function testBlockingRevokesAnExistingSessionOnNextLookup()
    {
        $_SESSION = array('account_csrf' => 'token', 'account_user_id' => 1);
        $model = new AdminBidderTestModel();
        $controller = new AdminBidderController($model);
        $this->assertTrue(is_array(account_current_user($model)));
        $this->assertEquals('', $controller->changeStatus('POST',
            array('csrf' => 'token', 'blocked' => '1'), '1'));
        $this->assertFalse(account_current_user($model));
        $this->assertFalse(isset($_SESSION['account_user_id']));
    }

    function testListEscapesContactDetails()
    {
        $bidder = $this->input();
        $bidder['id'] = '1';
        $bidder['first_name'] = '<script>alert(1)</script>';
        $bidder['email'] = '" onmouseover="bad';
        $bidder['is_blocked'] = '0';
        $bidders = array($bidder);
        $csrf = 'token';
        $search = '';
        $blocked = '';
        ob_start();
        require dirname(__FILE__) . '/../views/admin_bidders.php';
        $html = ob_get_clean();
        $this->assertNotContains('<script>', $html);
        $this->assertContains('&lt;script&gt;', $html);
        $this->assertContains('&quot; onmouseover=&quot;bad', $html);
    }

    function testSearchViewEscapesQueryAndPreservesActions()
    {
        $bidder = $this->input();
        $bidder['id'] = '1';
        $bidder['is_blocked'] = '0';
        $blocked = $bidder;
        $blocked['id'] = '2';
        $blocked['is_blocked'] = '1';
        $bidders = array($bidder, $blocked);
        $csrf = 'token';
        $search = '"><script>alert(1)</script>';
        $blocked = '';
        ob_start();
        require dirname(__FILE__) . '/../views/admin_bidders.php';
        $html = ob_get_clean();
        $this->assertContains('method="get"', $html);
        $this->assertContains('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html);
        $this->assertNotContains('<script>', $html);
        $this->assertContains('href="admin_bidders.php">Clear search</a>', $html);
        $this->assertContains('admin_bidder_edit.php?id=1', $html);
        $this->assertContains('admin_bidder_edit.php?id=2', $html);
        $this->assertContains('action="admin_bidder_status.php" method="post"', $html);
        $this->assertContains('name="csrf" value="token" />', $html);
        $this->assertContains('name="blocked" value="1" />', $html);
        $this->assertContains('name="blocked" value="0" />', $html);
        $this->assertContains('type="submit" value="Block" />', $html);
        $this->assertContains('type="submit" value="Reinstate" />', $html);
    }

    function testListUsesSharedLayoutAndSignedInAdminNavigation()
    {
        $user = array('id' => 7, 'role' => 'admin');
        $pageTitle = 'Manage bidders';
        $bidder = $this->input();
        $bidder['id'] = '1';
        $bidder['first_name'] = 'Alice';
        $bidder['is_blocked'] = '0';
        $bidders = array($bidder);
        $csrf = 'token';
        $search = '';
        $blocked = '';
        ob_start();
        require dirname(__FILE__) . '/../views/layout/header.php';
        require dirname(__FILE__) . '/../views/admin_bidders.php';
        require dirname(__FILE__) . '/../views/layout/footer.php';
        $html = ob_get_clean();

        $this->assertContains('XHTML 1.0 Strict', $html);
        $this->assertContains('href="assets/css/site.css"', $html);
        $this->assertContains('<a href="account.php">Account</a>', $html);
        $this->assertNotContains('href="login.php">Sign in</a>', $html);
        $this->assertNotContains('href="register.php">Register</a>', $html);
        $this->assertContains('<h2>Manage bidders</h2>', $html);
        $this->assertContains('<h3>Alice Bidder</h3>', $html);
    }

    function testEditUsesSharedLayoutAndSignedInAdminNavigation()
    {
        $user = array('id' => 7, 'role' => 'admin');
        $pageTitle = 'Edit bidder';
        $id = '1';
        $data = $this->input();
        $errors = array();
        $csrf = 'token';
        ob_start();
        require dirname(__FILE__) . '/../views/layout/header.php';
        require dirname(__FILE__) . '/../views/admin_bidder_edit.php';
        require dirname(__FILE__) . '/../views/layout/footer.php';
        $html = ob_get_clean();

        $this->assertContains('XHTML 1.0 Strict', $html);
        $this->assertContains('<title>Edit bidder - Bidz</title>', $html);
        $this->assertContains('href="assets/css/site.css"', $html);
        $this->assertContains('<a href="account.php">Account</a>', $html);
        $this->assertNotContains('href="login.php">Sign in</a>', $html);
        $this->assertNotContains('href="register.php">Register</a>', $html);
        $this->assertContains('<h2>Edit bidder</h2>', $html);
        $this->assertContains('<div id="footer">', $html);
        $this->assertEquals(1, substr_count($html, '<!DOCTYPE'));
        $this->assertNotContains('class="error"', $html);

        $entry = file_get_contents(dirname(__FILE__) . '/../admin_bidder_edit.php');
        $this->assertContains('$user = Auth::requireAdmin();', $entry);
        $this->assertContains("'/views/layout/header.php'", $entry);
        $this->assertContains("'/views/admin_bidder_edit.php'", $entry);
        $this->assertContains("'/views/layout/footer.php'", $entry);
    }

    function testEditEscapesErrorsAndBidderData()
    {
        $id = '1';
        $data = $this->input();
        $data['first_name'] = '"><script>alert(1)</script>';
        $data['company'] = "O'Reilly & Sons";
        $data['region'] = null;
        unset($data['postal_code']);
        $errors = array('<b>Invalid</b> & "unsafe"', "Can't save");
        $csrf = 'token';
        ob_start();
        require dirname(__FILE__) . '/../views/admin_bidder_edit.php';
        $html = ob_get_clean();

        $this->assertContains('<div class="error">', $html);
        $this->assertContains('<li>&lt;b&gt;Invalid&lt;/b&gt; &amp; &quot;unsafe&quot;</li>', $html);
        $this->assertContains('<li>Can&#039;t save</li>', $html);
        $this->assertContains('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html);
        $this->assertContains('value="O&#039;Reilly &amp; Sons"', $html);
        $this->assertContains('name="region" value=""', $html);
        $this->assertContains('name="postal_code" value=""', $html);
        $this->assertNotContains('<script>', $html);
        $this->assertNotContains('<b>Invalid</b>', $html);
    }

    function testEditFormPostsEscapedTokenAndAction()
    {
        $id = '1"&';
        $data = $this->input();
        $errors = array();
        $csrf = 'token"&';
        ob_start();
        require dirname(__FILE__) . '/../views/admin_bidder_edit.php';
        $html = ob_get_clean();

        $this->assertContains('action="admin_bidder_edit.php?id=1&quot;&amp;" method="post"', $html);
        $this->assertContains('type="hidden" name="csrf" value="token&quot;&amp;" />', $html);
        $this->assertContains('<button type="submit">Save</button>', $html);
        $this->assertContains('<a href="admin_bidders.php">Back to bidders</a>', $html);
    }

    function testPublicAuctionTemplatesDoNotReadBidderContactFields()
    {
        $publicTemplates = array_merge(
            glob(dirname(__FILE__) . '/../views/auction/*.php'),
            array(
                dirname(__FILE__) . '/../views/auction_workflow/list.php',
                dirname(__FILE__) . '/../views/auction_workflow/detail.php'
            )
        );
        $contactFields = array('email', 'company', 'phone', 'address_line1',
            'address_line2', 'city', 'region', 'postal_code', 'country');
        foreach ($publicTemplates as $templatePath) {
            $template = file_get_contents($templatePath);
            foreach ($contactFields as $field) {
                $this->assertNotContains("['" . $field . "']", $template);
                $this->assertNotContains('["' . $field . '"]', $template);
            }
        }
    }

    function testSearchAndEmptyListHaveUsefulEmptyStates()
    {
        $bidders = array();
        $csrf = 'token';
        $search = 'missing';
        $blocked = '';
        ob_start();
        require dirname(__FILE__) . '/../views/admin_bidders.php';
        $html = ob_get_clean();
        $this->assertContains('No bidders match your search.', $html);
        $this->assertContains('href="admin_bidders.php">Clear search</a>', $html);
        $search = '';
        ob_start();
        require dirname(__FILE__) . '/../views/admin_bidders.php';
        $html = ob_get_clean();
        $this->assertContains('No bidders found.', $html);
        $this->assertNotContains('Clear search</a>', $html);
    }

    function testStatusSelectionPreservesSearchAndClearSearchPreservesStatus()
    {
        $bidders = array();
        $csrf = 'token';
        $search = 'Alice & Bob';
        foreach (array('' => 'All bidders', '0' => 'Active', '1' => 'Blocked') as $value => $label) {
            $blocked = (string) $value;
            ob_start();
            require dirname(__FILE__) . '/../views/admin_bidders.php';
            $html = ob_get_clean();
            $this->assertContains('<select id="blocked" name="blocked">', $html);
            $this->assertContains('<option value="' . $blocked . '" selected="selected">' . $label . '</option>', $html);
            $this->assertContains('name="search" value="Alice &amp; Bob"', $html);
            if ($blocked !== '') {
                $this->assertContains('href="admin_bidders.php?blocked=' . $blocked . '">Clear search</a>', $html);
                $this->assertContains('No bidders match your search and status filter.', $html);
            }
        }
        $search = '';
        ob_start();
        require dirname(__FILE__) . '/../views/admin_bidders.php';
        $html = ob_get_clean();
        $this->assertContains('No bidders match your status filter.', $html);
    }

    function testProvisioningCommitsHashAndRefusesExistingAdmin()
    {
        $db = new AdminBidderTestDatabase();
        $provisioner = new AdminProvisioner($db);
        $password = $provisioner->createFirst('First', 'Last', 'admin@example.com');
        $this->assertTrue($db->began);
        $this->assertTrue($db->committed);
        $insert = $db->calls[4];
        $this->assertEquals('admin', $insert[1][0]);
        $this->assertTrue(account_password_verify($password, $insert[1][3]));
        $this->assertNotEquals($password, $insert[1][3]);
        $db = new AdminBidderTestDatabase();
        $db->row = array('id' => 1);
        $provisioner = new AdminProvisioner($db);
        try {
            $provisioner->createFirst('First', 'Last', 'admin@example.com');
            $this->fail('Existing admin must be refused');
        } catch (Exception $e) {
            $this->assertEquals('An administrator already exists.', $e->getMessage());
            $this->assertTrue($db->rolledBack);
            $this->assertFalse($db->committed);
        }
    }
}
