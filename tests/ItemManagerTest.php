<?php
require_once dirname(__FILE__) . '/../includes/ItemManager.php';
if (!function_exists('itemEscape')) {
    function itemEscape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}
class ItemManagerConflictStatement
{
    var $parameters;
    function execute($parameters) { $this->parameters = $parameters; }
    function fetch($mode) { return array('id' => 1); }
}
class ItemManagerConflictDatabase
{
    var $query;
    var $statement;
    var $rolledBack = false;
    function beginTransaction() {}
    function prepare($sql) { $this->query = $sql; $this->statement = new ItemManagerConflictStatement(); return $this->statement; }
    function rollBack() { $this->rolledBack = true; }
}
class ItemManagerConflictFixture extends ItemManager
{
    function item($id, $lock) { return array('id' => $id); }
}
class ItemManagerPublicImageStatement
{
    var $parameters;
    function execute($parameters) { $this->parameters = $parameters; }
    function fetch($mode) { return false; }
}
class ItemManagerPublicImageDatabase
{
    var $query;
    var $statement;
    function prepare($sql) { $this->query = $sql; $this->statement = new ItemManagerPublicImageStatement(); return $this->statement; }
}
class ItemManagerListStatement
{
    var $parameters;
    function execute($parameters) { $this->parameters = $parameters; }
    function fetchAll($mode) { return array(array('id' => 3, 'title' => 'Loader', 'description' => 'Equipment', 'manufacturer' => 'Maker', 'model' => 'M1', 'manufacture_year' => '2007', 'image_count' => 0)); }
}
class ItemManagerListDatabase
{
    var $query;
    var $statement;
    function prepare($sql) { $this->query = $sql; $this->statement = new ItemManagerListStatement(); return $this->statement; }
}
class ItemManagerTest extends PHPUnit_Framework_TestCase
{
    function testValidPublicImageIds()
    {
        foreach (array('1', '123456789', '4294967294', '4294967295') as $id) {
            $this->assertTrue(ItemManager::validImageId($id));
        }
    }
    function testInvalidPublicImageIds()
    {
        $ids = array('', '0', '01', '-1', '+1', ' 1', "1\n", '1.0', '1e2',
            '4294967296', '9999999999', '10000000000', array('1'), null, 1, true);
        foreach ($ids as $id) {
            $this->assertFalse(ItemManager::validImageId($id));
        }
    }
    function validFields()
    {
        return array('title' => ' Loader ', 'description' => 'Description', 'manufacturer' => 'Maker', 'model' => 'M1', 'serial_number' => '123', 'manufacture_year' => '2007');
    }
    function testFieldsRejectMissingTitleAndInvalidYear()
    {
        $input = $this->validFields(); $input['title'] = ' '; $input['manufacture_year'] = 'abc'; $errors = array();
        ItemManager::validateFields($input, $errors);
        $this->assertEquals(2, count($errors));
    }
    function testFieldsTrimAndAcceptOptionalYear()
    {
        $input = $this->validFields(); $input['manufacture_year'] = ''; $errors = array();
        $fields = ItemManager::validateFields($input, $errors);
        $this->assertEquals(array(), $errors); $this->assertEquals('Loader', $fields['title']);
    }
    function testFieldLimitsAcceptBoundariesAndRejectOverflow()
    {
        $input = $this->validFields();
        $input['title'] = str_repeat("\xc3\xa9", 190);
        $input['manufacturer'] = $input['model'] = $input['serial_number'] = str_repeat('a', 100);
        $input['description'] = str_repeat('x', 65535);
        $errors = array(); ItemManager::validateFields($input, $errors);
        $this->assertEquals(array(), $errors);
        $input['title'] .= 'a';
        $input['manufacturer'] .= 'a'; $input['model'] .= 'a'; $input['serial_number'] .= 'a';
        $input['description'] .= 'x';
        $errors = array(); ItemManager::validateFields($input, $errors);
        $this->assertEquals(5, count($errors));
    }
    function testInvalidUtf8IsRejected()
    {
        $input = $this->validFields(); $input['title'] = "\xff"; $errors = array();
        ItemManager::validateFields($input, $errors);
        $this->assertNotEquals(array(), $errors);
    }
    function testPostSizeUnitsAndUnlimited()
    {
        $this->assertFalse(ItemManager::postTooLarge('10485760', '10M'));
        $this->assertTrue(ItemManager::postTooLarge('10485761', '10M'));
        $this->assertFalse(ItemManager::postTooLarge('999999999', '0'));
    }
    function testUploadLimitAndOtherErrorsAreRejected()
    {
        $errors = array();
        $this->assertFalse(ItemManager::validateUpload(array('error' => UPLOAD_ERR_INI_SIZE), $errors));
        $this->assertFalse(ItemManager::validateUpload(array('error' => UPLOAD_ERR_PARTIAL), $errors));
        $this->assertEquals(2, count($errors));
    }
    function testJpegRequiresDetectedTypeAndMime()
    {
        $info = array(2 => IMAGETYPE_JPEG, 'mime' => 'image/jpeg');
        $this->assertTrue(ItemManager::isJpegImageInfo($info));
        $info['mime'] = 'image/png';
        $this->assertFalse(ItemManager::isJpegImageInfo($info));
        unset($info['mime']);
        $this->assertFalse(ItemManager::isJpegImageInfo($info));
        $info['mime'] = 'image/jpeg'; $info[2] = IMAGETYPE_PNG;
        $this->assertFalse(ItemManager::isJpegImageInfo($info));
        $this->assertFalse(ItemManager::isJpegImageInfo(false));
    }
    function testMissingImageAllowedOnlyForCleanup()
    {
        $dir = realpath(dirname(__FILE__));
        $name = sha1(uniqid('', true)) . '.jpg';
        $this->assertNull(ItemManager::resolveImagePath($dir, $name, true));
        try {
            ItemManager::resolveImagePath($dir, $name, false);
            $this->fail('A missing image must not be streamed.');
        } catch (ItemException $e) {}
    }
    function testStorageRejectsWebRootSymlinkAndAcceptsPrivatePaths()
    {
        $base = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'storage-' . sha1(uniqid('', true));
        mkdir($base);
        mkdir($base . '/web');
        mkdir($base . '/private');
        $link = $base . '/web/images';
        if (!@symlink($base . '/private', $link)) {
            rmdir($base . '/private'); rmdir($base . '/web'); rmdir($base);
            $this->markTestSkipped('Symlinks unavailable.');
            return;
        }
        $root = $base . '/web';
        $expected = realpath($base . '/private');
        $absolute = ItemManager::resolveStorageDir($base . '/private', $root);
        $cwd = getcwd();
        chdir($base);
        $relative = ItemManager::resolveStorageDir('private', 'web');
        chdir($cwd);
        $rejected = false;
        try { ItemManager::resolveStorageDir($link, $root); }
        catch (ItemException $e) { $rejected = true; }
        unlink($link);
        rmdir($base . '/private'); rmdir($root); rmdir($base);
        $this->assertEquals($expected, $absolute);
        $this->assertEquals($expected, $relative);
        $this->assertTrue($rejected);
    }
    function testStorageRejectsNestedSymlinkAncestor()
    {
        $base = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'storage-' . sha1(uniqid('', true));
        mkdir($base);
        mkdir($base . '/web');
        mkdir($base . '/web/nested');
        mkdir($base . '/private');
        mkdir($base . '/private/images');
        $link = $base . '/web/nested/alias';
        $privateLink = $base . '/private-alias';
        if (!@symlink($base . '/private', $link)) {
            rmdir($base . '/private/images'); rmdir($base . '/private');
            rmdir($base . '/web/nested'); rmdir($base . '/web'); rmdir($base);
            $this->markTestSkipped('Symlinks unavailable.');
            return;
        }
        if (!@symlink($base . '/private', $privateLink)) {
            unlink($link);
            rmdir($base . '/private/images'); rmdir($base . '/private');
            rmdir($base . '/web/nested'); rmdir($base . '/web'); rmdir($base);
            $this->markTestSkipped('Symlinks unavailable.');
            return;
        }
        $root = $base . '/web';
        $expected = realpath($base . '/private/images');
        $accepted = ItemManager::resolveStorageDir($privateLink . '/images', $root);
        $absoluteRejected = false;
        try { ItemManager::resolveStorageDir($link . '/images', $root); }
        catch (ItemException $e) { $absoluteRejected = true; }
        $cwd = getcwd();
        chdir($base);
        $relativeRejected = false;
        try { ItemManager::resolveStorageDir('web/nested/alias/./images', 'web'); }
        catch (ItemException $e) { $relativeRejected = true; }
        chdir($cwd);
        unlink($privateLink); unlink($link);
        rmdir($base . '/private/images'); rmdir($base . '/private');
        rmdir($base . '/web/nested'); rmdir($root); rmdir($base);
        $this->assertEquals($expected, $accepted);
        $this->assertTrue($absoluteRejected);
        $this->assertTrue($relativeRejected);
    }
    function testCleanupRejectsInvalidNamesAndSymlinks()
    {
        $dir = realpath(dirname(__FILE__));
        try {
            ItemManager::resolveImagePath($dir, '../outside.jpg', true);
            $this->fail('Path traversal must be rejected.');
        } catch (ItemException $e) {}
        $path = $dir . DIRECTORY_SEPARATOR . sha1(uniqid('', true)) . '.jpg';
        if (!@symlink($dir . DIRECTORY_SEPARATOR . 'nonexistent-target', $path)) $this->markTestSkipped('Symlinks unavailable.');
        $rejected = false;
        try { ItemManager::resolveImagePath($dir, basename($path), true); }
        catch (ItemException $e) { $rejected = true; }
        unlink($path);
        $this->assertTrue($rejected);
        if (!@symlink(dirname($dir) . DIRECTORY_SEPARATOR . 'README.TXT', $path)) $this->markTestSkipped('Symlinks unavailable.');
        $rejected = false;
        try { ItemManager::resolveImagePath($dir, basename($path), true); }
        catch (ItemException $e) { $rejected = true; }
        unlink($path);
        $this->assertTrue($rejected);
    }
    function testLinkedItemDeletionReportsConflictAndRollsBack()
    {
        $db = new ItemManagerConflictDatabase();
        $manager = new ItemManagerConflictFixture($db);
        $conflict = false;
        try { $manager->deleteItem(42); }
        catch (ItemConflictException $e) { $conflict = true; }
        $this->assertTrue($conflict);
        $this->assertTrue($db->rolledBack);
        $this->assertEquals(array(42), $db->statement->parameters);
        $this->assertTrue(strpos($db->query, 'auction_items') !== false);
    }
    function testPublicImageQueryRequiresAnOpenAuctionAssociation()
    {
        $db = new ItemManagerPublicImageDatabase();
        $manager = new ItemManager($db);
        $this->assertFalse($manager->publicImage('17'));
        $this->assertEquals(array('17'), $db->statement->parameters);
        $this->assertTrue(strpos($db->query, "a.status <> 'closed'") !== false);
        $this->assertTrue(strpos($db->query, 'JOIN auctions') !== false);
    }
    function testEmptySearchListsAllItemsInExistingOrder()
    {
        $db = new ItemManagerListDatabase();
        $manager = new ItemManager($db);
        $this->assertEquals(array(array('id' => 3, 'title' => 'Loader', 'description' => 'Equipment', 'manufacturer' => 'Maker', 'model' => 'M1', 'manufacture_year' => '2007', 'image_count' => 0)), $manager->all());
        $this->assertEquals('SELECT id, title, description, manufacturer, model, manufacture_year, (SELECT COUNT(*) FROM equipment_images im WHERE im.equipment_item_id = e.id) AS image_count FROM equipment_items e ORDER BY id DESC', $db->query);
        $this->assertEquals(array(), $db->statement->parameters);
        $manager->all('');
        $this->assertEquals('SELECT id, title, description, manufacturer, model, manufacture_year, (SELECT COUNT(*) FROM equipment_images im WHERE im.equipment_item_id = e.id) AS image_count FROM equipment_items e ORDER BY id DESC', $db->query);
        $this->assertEquals(array(), $db->statement->parameters);
    }
    function testWithoutImagesFilterAcceptsAbsentAndExactValues()
    {
        $this->assertFalse(ItemManager::withoutImagesFilter(array()));
        foreach (array('', '0') as $value) {
            $this->assertFalse(ItemManager::withoutImagesFilter(array('without_images' => $value)));
        }
        $this->assertTrue(ItemManager::withoutImagesFilter(array('without_images' => '1')));
    }
    function testWithoutImagesUsesCorrelatedNotExists()
    {
        $db = new ItemManagerListDatabase();
        $manager = new ItemManager($db);
        $manager->all('', true);
        $this->assertEquals('SELECT id, title, description, manufacturer, model, manufacture_year, (SELECT COUNT(*) FROM equipment_images im WHERE im.equipment_item_id = e.id) AS image_count FROM equipment_items e WHERE NOT EXISTS (SELECT 1 FROM equipment_images im WHERE im.equipment_item_id = e.id) ORDER BY id DESC', $db->query);
        $this->assertEquals(array(), $db->statement->parameters);
    }
    function testWithoutImagesRejectsMalformedAndNonStringInput()
    {
        $values = array(array(), array('1'), new stdClass(), null, true, false,
            0, 1, 1.0, 'true', 'on', '2', '01', '-1', ' 1', '1 ', "1\n",
            '1 OR 1=1');
        foreach ($values as $value) {
            try {
                ItemManager::withoutImagesFilter(array('without_images' => $value));
                $this->fail('Invalid image filters must be rejected.');
            } catch (InvalidArgumentException $e) {
                $this->assertEquals('Invalid image filter.', $e->getMessage());
            }
        }
    }
    function testCombinedFiltersKeepLiteralSearchParameters()
    {
        $db = new ItemManagerListDatabase();
        $manager = new ItemManager($db);
        $search = "O'Reilly=%_";
        $manager->all($search);
        $searchQuery = $db->query;
        $parameters = $db->statement->parameters;
        $manager->all($search, true);
        $this->assertEquals(str_replace(' ORDER BY id DESC',
            ' AND NOT EXISTS (SELECT 1 FROM equipment_images im WHERE im.equipment_item_id = e.id) ORDER BY id DESC',
            $searchQuery), $db->query);
        $this->assertEquals($parameters, $db->statement->parameters);
        $this->assertTrue(strpos($db->query, $search) === false);
        $manager->all($search, false);
        $this->assertEquals($searchQuery, $db->query);
        $this->assertEquals($parameters, $db->statement->parameters);
    }
    function testCombinedFiltersReturnOnlyMatchingItemsWithZeroImages()
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers())) {
            $this->markTestSkipped('PDO SQLite is unavailable.');
            return;
        }
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE equipment_items (id INTEGER, title TEXT, description TEXT, manufacturer TEXT, model TEXT, serial_number TEXT, manufacture_year TEXT)');
        $db->exec('CREATE TABLE equipment_images (equipment_item_id INTEGER, storage_path TEXT)');
        $db->exec("INSERT INTO equipment_items VALUES (1, 'Loader', '', '', '', '', '')");
        $db->exec("INSERT INTO equipment_items VALUES (2, 'Loader', '', '', '', '', '')");
        $db->exec("INSERT INTO equipment_items VALUES (3, 'Loader', '', '', '', '', '')");
        $db->exec("INSERT INTO equipment_items VALUES (4, 'Crane', '', '', '', '', '')");
        $db->exec("INSERT INTO equipment_items VALUES (5, 'Tractor', '', '', '', 'Loader', '')");
        $db->exec("INSERT INTO equipment_images VALUES (2, 'private-one.jpg')");
        for ($i = 0; $i < 5; $i++) {
            $db->exec("INSERT INTO equipment_images VALUES (3, 'private-full.jpg')");
        }
        $manager = new ItemManager($db);
        $items = $manager->all('', true);
        $this->assertEquals(3, count($items));
        $this->assertEquals(5, $items[0]['id']);
        $this->assertEquals(4, $items[1]['id']);
        $this->assertEquals(1, $items[2]['id']);
        $items = $manager->all('Loader', true);
        $this->assertEquals(2, count($items));
        $this->assertEquals(5, $items[0]['id']);
        $this->assertEquals(1, $items[1]['id']);
        foreach ($items as $item) {
            $this->assertEquals(0, $item['image_count']);
            $this->assertFalse(isset($item['storage_path']));
            $this->assertFalse(isset($item['serial_number']));
        }
        $this->assertEquals(array(), $manager->all('Unknown', true));
        $this->assertEquals(4, count($manager->all('Loader')));
        $this->assertEquals(5, count($manager->all()));
    }
    function testSearchUsesPreparedLiteralPatternsForEquipmentFields()
    {
        $db = new ItemManagerListDatabase();
        $manager = new ItemManager($db);
        $manager->all("O'Reilly=%_");
        $this->assertEquals("SELECT id, title, description, manufacturer, model, manufacture_year, (SELECT COUNT(*) FROM equipment_images im WHERE im.equipment_item_id = e.id) AS image_count FROM equipment_items e WHERE (title LIKE ? ESCAPE '=' OR description LIKE ? ESCAPE '=' OR manufacturer LIKE ? ESCAPE '=' OR model LIKE ? ESCAPE '=' OR serial_number LIKE ? ESCAPE '=' OR manufacture_year LIKE ? ESCAPE '=') ORDER BY id DESC", $db->query);
        $this->assertEquals(array("%O'Reilly===%=_%", "%O'Reilly===%=_%", "%O'Reilly===%=_%", "%O'Reilly===%=_%", "%O'Reilly===%=_%", "%O'Reilly===%=_%"), $db->statement->parameters);
        $manager->all('0');
        $this->assertEquals(array('%0%', '%0%', '%0%', '%0%', '%0%', '%0%'), $db->statement->parameters);
        $manager->all('2007');
        $this->assertEquals(array('%2007%', '%2007%', '%2007%', '%2007%', '%2007%', '%2007%'), $db->statement->parameters);
    }
    function testListCountsImagesPerItemWithAndWithoutSearch()
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers())) {
            $this->markTestSkipped('PDO SQLite is unavailable.');
            return;
        }
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE equipment_items (id INTEGER, title TEXT, description TEXT, manufacturer TEXT, model TEXT, serial_number TEXT, manufacture_year TEXT)');
        $db->exec('CREATE TABLE equipment_images (equipment_item_id INTEGER, storage_path TEXT)');
        $db->exec("INSERT INTO equipment_items VALUES (1, 'Empty', '', '', '', 'private-one', '')");
        $db->exec("INSERT INTO equipment_items VALUES (2, 'Full', '', '', '', 'private-two', '')");
        for ($i = 0; $i < 5; $i++) {
            $db->exec("INSERT INTO equipment_images VALUES (2, 'private-image.jpg')");
        }
        $manager = new ItemManager($db);
        $items = $manager->all();
        $this->assertEquals(2, count($items));
        $this->assertEquals(2, $items[0]['id']);
        $this->assertEquals(5, $items[0]['image_count']);
        $this->assertEquals(1, $items[1]['id']);
        $this->assertEquals(0, $items[1]['image_count']);
        $this->assertFalse(isset($items[0]['storage_path']));
        $this->assertFalse(isset($items[0]['serial_number']));
        $items = $manager->all('Empty');
        $this->assertEquals(1, count($items));
        $this->assertEquals(0, $items[0]['image_count']);
        $items = $manager->all('Full');
        $this->assertEquals(1, count($items));
        $this->assertEquals(5, $items[0]['image_count']);
    }
    function renderImageOrderForm($images)
    {
        $pageTitle = 'Edit equipment item';
        $id = 7;
        $csrfToken = 'token&"';
        $errors = array();
        $fields = $this->validFields();
        ob_start();
        require dirname(__FILE__) . '/../views/admin/item-form.php';
        return ob_get_clean();
    }
    function testImageMoveFormsUsePostAndCsrfAndHideImpossibleDirections()
    {
        $images = array(
            array('id' => 11, 'storage_path' => 'private-a.jpg'),
            array('id' => 12, 'storage_path' => 'private-b.jpg'),
            array('id' => 13, 'storage_path' => 'private-c.jpg')
        );
        $html = $this->renderImageOrderForm($images);
        preg_match_all('/<form action="item-image-move.php" method="post">(.*?)<\/form>/s', $html, $matches);
        $this->assertEquals(3, count($matches[1]));
        foreach ($matches[1] as $index => $form) {
            $this->assertContains('name="csrf_token" value="token&amp;&quot;"', $form);
            $this->assertContains('name="item_id" value="7"', $form);
            $this->assertContains('name="image_id" value="' . (11 + $index) . '"', $form);
            $this->assertEquals($index > 0, strpos($form, 'value="up"') !== false);
            $this->assertEquals($index < 2, strpos($form, 'value="down"') !== false);
            $this->assertFalse(strpos($html, $images[$index]['storage_path']) !== false);
        }
        $this->assertEquals(3, substr_count($html, 'action="item-image-replace.php"'));
        $this->assertEquals(3, substr_count($html, 'action="item-image-delete.php"'));
        $this->assertContains('Image moves are saved immediately.', $html);
    }
    function testEmptyAndSingleImageFormsHaveNoMoveAction()
    {
        foreach (array(array(), array(array('id' => 11))) as $images) {
            $html = $this->renderImageOrderForm($images);
            $this->assertFalse(strpos($html, 'action="item-image-move.php"') !== false);
        }
    }
    function testAdminEquipmentListDoesNotRenderSerialNumber()
    {
        $pageTitle = 'Equipment items';
        $search = '';
        $withoutImages = false;
        $items = array(array('id' => '3', 'title' => 'Loader', 'description' => 'Equipment',
            'manufacturer' => 'Maker', 'model' => 'M1', 'manufacture_year' => '2007',
            'serial_number' => 'private-admin-serial', 'image_count' => 0));
        ob_start();
        require dirname(__FILE__) . '/../views/admin/items.php';
        $html = ob_get_clean();
        $this->assertTrue(strpos($html, 'private-admin-serial') === false);
    }
    function testAdminEquipmentListShowsImageCountsWithoutImageDetails()
    {
        $pageTitle = 'Equipment items';
        $search = 'Loader';
        $withoutImages = false;
        $items = array(
            array('id' => 2, 'title' => 'Full loader', 'description' => 'Full',
                'manufacturer' => 'Maker', 'model' => 'M1', 'manufacture_year' => '2007',
                'image_count' => '5', 'storage_path' => 'private-image.jpg', 'image_url' => 'private-image-url'),
            array('id' => 1, 'title' => 'Empty loader', 'description' => 'Empty',
                'manufacturer' => 'Maker', 'model' => 'M2', 'manufacture_year' => '',
                'image_count' => '0')
        );
        ob_start();
        require dirname(__FILE__) . '/../views/admin/items.php';
        $html = ob_get_clean();
        $this->assertContains('<th>Images</th>', $html);
        $this->assertContains('<td>2007</td><td>5 / 5</td><td><a href="item-edit.php?id=2">Edit</a></td>', $html);
        $this->assertContains('<td></td><td>0 / 5</td><td><a href="item-edit.php?id=1">Edit</a></td>', $html);
        $this->assertTrue(strpos($html, 'private-image.jpg') === false);
        $this->assertTrue(strpos($html, 'private-image-url') === false);
        $this->assertTrue(strpos($html, 'image.php') === false);
        $this->assertTrue(strpos($html, '<img') === false);
    }
    function testAdminSearchViewExplainsSerialNumberSearch()
    {
        $pageTitle = 'Equipment items';
        $search = 'serial';
        $withoutImages = false;
        $items = array();
        ob_start();
        require dirname(__FILE__) . '/../views/admin/items.php';
        $html = ob_get_clean();
        $this->assertContains('Search title, description, manufacturer, model, serial number or manufacture year', $html);
        $this->assertContains('Serial numbers are searchable by administrators only and are not shown in this list or public auctions.', $html);
    }
    function testAdminImageFilterPreservesSearchAndCheckedState()
    {
        $pageTitle = 'Equipment items';
        $search = 'Loader & "spares"';
        $items = array();
        foreach (array(false, true) as $withoutImages) {
            ob_start();
            require dirname(__FILE__) . '/../views/admin/items.php';
            $html = ob_get_clean();
            $this->assertContains('<form action="items.php" method="get">', $html);
            $this->assertContains('name="search" value="Loader &amp; &quot;spares&quot;"', $html);
            $checkbox = 'id="without_images" name="without_images" value="1"';
            $this->assertContains($checkbox . ($withoutImages ? ' checked="checked"' : '') . ' />', $html);
            $this->assertContains('<a href="items.php' . ($withoutImages ? '?without_images=1' : '') . '">Clear search</a>', $html);
            $this->assertContains($withoutImages ? 'No items match your filters.' : 'No items match your search.', $html);
        }
    }
}
