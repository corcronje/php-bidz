<?php
if (!function_exists('itemEscape')) {
    function itemEscape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}

class ItemAdminLayoutTest extends PHPUnit_Framework_TestCase
{
    function testEquipmentViewsUseAdminShell()
    {
        $pageTitle = 'Equipment & tools';
        $search = '';
        $withoutImages = false;
        $items = array();
        $errors = array();
        $fields = array('title' => '', 'description' => '', 'manufacturer' => '', 'model' => '', 'serial_number' => '', 'manufacture_year' => '');
        $images = array();
        $csrfToken = 'token';
        $message = 'Item not found.';
        $views = array(
            array('items.php', 0, 'action="items.php"'),
            array('item-form.php', 0, 'action="item-create.php"'),
            array('item-form.php', 7, 'action="item-edit.php?id=7"'),
            array('error.php', 0, 'Item not found.')
        );
        foreach ($views as $view) {
            $id = $view[1];
            ob_start();
            require dirname(__FILE__) . '/../../views/admin/' . $view[0];
            $html = ob_get_clean();

            $skip = strpos($html, '<a class="skip-link" href="#content">');
            $navigation = strpos($html, '<div id="navigation">');
            $content = strpos($html, '<div id="content" tabindex="-1">');
            $footer = strpos($html, '<div id="footer">');
            $this->assertTrue(strpos($html, 'href="../assets/css/site.css"') !== false);
            $this->assertTrue(strpos($html, 'href="../index.php"') !== false);
            $this->assertTrue(strpos($html, 'href="../account.php"') !== false);
            $this->assertTrue(strpos($html, 'href="items.php"') !== false);
            $this->assertFalse(strpos($html, 'logout.php') !== false);
            $this->assertTrue(strpos($html, '<div id="page">') !== false);
            $this->assertTrue($skip !== false && $navigation !== false && $skip < $navigation);
            $this->assertTrue($content !== false && $navigation < $content);
            $this->assertTrue($footer !== false && $content < $footer);
            $this->assertTrue(strpos($html, '<h2>Equipment &amp; tools</h2>') !== false);
            $this->assertTrue(strpos($html, $view[2]) !== false);
        }
    }
}
