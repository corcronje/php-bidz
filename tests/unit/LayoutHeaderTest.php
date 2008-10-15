<?php
class LayoutHeaderTest extends PHPUnit_Framework_TestCase
{
    function testSkipLinkPrecedesNavigationAndTargetsContent()
    {
        $users = array(null, array('id' => 1));
        foreach ($users as $user) {
            ob_start();
            require dirname(__FILE__) . '/../../views/layout/header.php';
            $html = ob_get_clean();

            $link = strpos($html, '<a class="skip-link" href="#content">Skip to content</a>');
            $masthead = strpos($html, '<div id="masthead">');
            $navigation = strpos($html, '<div id="navigation">');
            $content = strpos($html, '<div id="content" tabindex="-1">');
            $this->assertTrue($link !== false);
            $this->assertTrue($masthead !== false && $link < $masthead);
            $this->assertTrue($navigation !== false && $link < $navigation);
            $this->assertTrue($content !== false && $navigation < $content);
        }
    }
}
