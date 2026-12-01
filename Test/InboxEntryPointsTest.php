<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Http\Request;
use Kanboard\Plugin\Harbor\Phone\PhoneTabs;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;
use Psr\Log\LoggerInterface;

class InboxEntryPointsTest extends Base
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->container['request'] = new Request($this->container, [
            'REQUEST_METHOD' => 'GET',
            'PHP_SELF' => '/index.php',
        ], [
            'controller' => 'HarborInboxController',
            'action' => 'show',
            'plugin' => 'Harbor',
        ]);
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
        $this->container['router']->dispatch();
    }

    public function testDashboardSidebarLinksToTheInbox(): void
    {
        $user = $this->container['userModel']->getById(1);
        $html = $this->container['template']->render('dashboard/sidebar', ['user' => $user]);
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        $links = $xpath->query("//li/a[normalize-space(.)='Inbox']");
        $this->assertSame(1, $links->length);
        $link = $links->item(0);
        $this->assertSame('/harbor/inbox', $link->getAttribute('href'));
        $this->assertSame(1, $xpath->query("../self::li[contains(concat(' ', normalize-space(@class), ' '), ' active ')]", $link)->length);
    }

    public function testPhoneAppsListsTheInbox(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');
        $tabs = PhoneTabs::fromHook($this->container['hook'], $logger)->all();

        $this->assertSame([[
            'id' => 'inbox',
            'label' => 'Inbox',
            'icon' => 'inbox',
            'url' => $this->container['helper']->url->to('HarborInboxController', 'show', ['plugin' => 'Harbor']),
            'order' => 10,
        ]], $tabs);
    }
}
