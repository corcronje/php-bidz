<?php
require_once dirname(__FILE__) . '/../includes/ItemManager.php';
class ItemManagerTest extends PHPUnit_Framework_TestCase
{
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
}
