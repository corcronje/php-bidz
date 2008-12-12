<?php
require_once dirname(__FILE__) . '/../includes/ItemManager.php';

class ItemImageOrderStatement
{
    var $db;
    var $sql;
    var $parameters;
    function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    function execute($parameters)
    {
        $this->parameters = $parameters;
        $this->db->calls[] = array($this->sql, $parameters);
        if (strpos($this->sql, 'UPDATE equipment_images') === 0) {
            $this->db->updates++;
            if ($this->db->updates == $this->db->failUpdate) throw new Exception('Write failed.');
            foreach ($this->db->rows as $index => $row) {
                if ($row['id'] == $parameters[1] && $row['equipment_item_id'] == $parameters[2]) {
                    $this->db->rows[$index]['display_order'] = $parameters[0];
                }
            }
        }
        return true;
    }
    function fetch($mode) { return $this->db->itemExists ? array('id' => $this->parameters[0]) : false; }
    function fetchAll($mode)
    {
        $rows = array();
        foreach ($this->db->rows as $row) {
            if ($row['equipment_item_id'] == $this->parameters[0]) $rows[] = $row;
        }
        usort($rows, array('ItemImageOrderDatabase', 'compare'));
        return $rows;
    }
}
class ItemImageOrderDatabase
{
    var $rows;
    var $snapshot;
    var $calls = array();
    var $itemExists = true;
    var $began = false;
    var $committed = false;
    var $rolledBack = false;
    var $updates = 0;
    var $failUpdate = 0;
    function __construct()
    {
        $this->rows = array(
            array('id' => 11, 'equipment_item_id' => 7, 'display_order' => 2, 'storage_path' => 'private-a.jpg', 'original_filename' => 'a.jpg', 'mime_type' => 'image/jpeg', 'byte_size' => 100, 'width' => 10, 'height' => 10, 'created_at' => '2008-01-01 00:00:00'),
            array('id' => 12, 'equipment_item_id' => 7, 'display_order' => 2, 'storage_path' => 'private-b.jpg'),
            array('id' => 13, 'equipment_item_id' => 7, 'display_order' => 8, 'storage_path' => 'private-c.jpg'),
            array('id' => 14, 'equipment_item_id' => 9, 'display_order' => 1, 'storage_path' => 'other-item.jpg')
        );
    }
    static function compare($a, $b)
    {
        if ($a['display_order'] == $b['display_order']) return $a['id'] - $b['id'];
        return $a['display_order'] - $b['display_order'];
    }
    function prepare($sql) { return new ItemImageOrderStatement($this, $sql); }
    function beginTransaction() { $this->snapshot = $this->rows; $this->began = true; return true; }
    function commit() { $this->committed = true; return true; }
    function rollBack() { $this->rows = $this->snapshot; $this->rolledBack = true; return true; }
}
class ItemImageOrderTest extends PHPUnit_Framework_TestCase
{
    function testMovesOnePlaceWithTiesAndGapsWithoutChangingOtherMetadata()
    {
        $db = new ItemImageOrderDatabase();
        $expected = $db->rows;
        $expected[0]['display_order'] = 2;
        $expected[1]['display_order'] = 1;
        $expected[2]['display_order'] = 3;
        $manager = new ItemManager($db);
        $manager->moveImage(7, 12, 'up');
        $this->assertEquals($expected, $db->rows);
        $this->assertTrue($db->began);
        $this->assertTrue($db->committed);
        $this->assertFalse($db->rolledBack);
        $this->assertContains('FROM equipment_items WHERE id = ? FOR UPDATE', $db->calls[0][0]);
        $this->assertContains('WHERE equipment_item_id = ? ORDER BY display_order, id FOR UPDATE', $db->calls[1][0]);
        $this->assertEquals(array(7), $db->calls[1][1]);
        $manager->moveImage(7, 12, 'down');
        $this->assertEquals(array(1, 2, 3, 1), $this->positions($db));
    }
    function positions($db)
    {
        $positions = array();
        foreach ($db->rows as $row) $positions[] = $row['display_order'];
        return $positions;
    }
    function testEdgesAndSingleImageAreNoOps()
    {
        foreach (array(array(7, 11, 'up'), array(7, 13, 'down'), array(9, 14, 'up'), array(9, 14, 'down')) as $move) {
            $db = new ItemImageOrderDatabase();
            $before = $db->rows;
            $manager = new ItemManager($db);
            $manager->moveImage($move[0], $move[1], $move[2]);
            $this->assertEquals($before, $db->rows);
            $this->assertEquals(0, $db->updates);
            $this->assertTrue($db->committed);
        }
    }
    function testMissingItemMissingImageAndWrongItemCannotChangeOrder()
    {
        foreach (array(array(false, 11), array(true, 99), array(true, 14)) as $case) {
            $db = new ItemImageOrderDatabase();
            $db->itemExists = $case[0];
            $before = $db->rows;
            $manager = new ItemManager($db);
            try {
                $manager->moveImage(7, $case[1], 'up');
                $this->fail('Missing or unrelated image must be rejected.');
            } catch (ItemNotFoundException $e) {}
            $this->assertTrue($db->rolledBack);
            $this->assertFalse($db->committed);
            $this->assertEquals($before, $db->rows);
        }
    }
    function testPartialUpdateFailureRollsBack()
    {
        $db = new ItemImageOrderDatabase();
        $db->failUpdate = 2;
        $before = $db->rows;
        $manager = new ItemManager($db);
        try {
            $manager->moveImage(7, 12, 'up');
            $this->fail('The write must fail.');
        } catch (Exception $e) {
            $this->assertEquals('Write failed.', $e->getMessage());
        }
        $this->assertTrue($db->rolledBack);
        $this->assertFalse($db->committed);
        $this->assertEquals($before, $db->rows);
    }
    function testInvalidDirectionCannotStartAnUpdate()
    {
        foreach (array('', 'UP', 'sideways', array('up'), null) as $direction) {
            $db = new ItemImageOrderDatabase();
            $manager = new ItemManager($db);
            try {
                $manager->moveImage(7, 12, $direction);
                $this->fail('Invalid direction must be rejected.');
            } catch (InvalidArgumentException $e) {}
            $this->assertFalse($db->began);
            $this->assertEquals(array(), $db->calls);
        }
    }
}
