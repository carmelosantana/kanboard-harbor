<?php

require_once 'tests/units/Base.php';

use Kanboard\Plugin\Harbor\Helper\KitHelper;
use Kanboard\Plugin\Harbor\Panes\Preferences;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;

class PanesHelperTest extends Base
{
    private KitHelper $kit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        (new Plugin($this->container))->initialize();
        $this->kit = $this->container['template']->kit;
    }

    public function testMailShellRendersDefaultLayoutAndControls(): void
    {
        $xpath = $this->xpath($this->mail(
            ['sources' => [], 'items' => [], 'read' => '/fallback'],
            ['readUrl' => '/mail/read?folder=inbox&format=html']
        ));
        $shell = '//*[@data-slot="pane-shell"]';

        $this->assertSame(1.0, $xpath->evaluate("count($shell)"));
        $this->assertSame('stacked', $xpath->evaluate("string($shell/@data-layout)"));
        $this->assertFalse($xpath->evaluate("boolean($shell/@data-mirror)"));
        $this->assertSame('/mail/read?folder=inbox&format=html', $xpath->evaluate("string($shell/@data-read-url)"));
        $this->assertSame('/harbor/panes/mail.inbox', $xpath->evaluate("string($shell/@data-save-url)"));
        $this->assertTrue($this->container['token']->validateCSRFToken($xpath->evaluate("string($shell/@data-csrf)")));

        $splitter = $shell . '/*[@data-slot="pane-splitter"][@role="separator"]';
        $this->assertSame(1.0, $xpath->evaluate("count({$splitter}[@data-splitter='nav'][@aria-orientation='vertical'])"));
        $this->assertSame(1.0, $xpath->evaluate("count({$splitter}[@data-splitter='list'][@aria-orientation='horizontal'])"));

        $status = $shell . '/*[@data-slot="status-bar"]';
        $viewMenu = $xpath->evaluate("string($status//*[@data-slot='view-menu']/@id)");
        $this->assertNotSame('', $viewMenu);
        $this->assertSame($viewMenu, $xpath->evaluate("string($status//button[contains(., 'View')]/@aria-controls)"));
        $this->assertTrue($xpath->evaluate("boolean($status//input[@name='layout'][@value='stacked'][@checked])"));
    }

    public function testSavedPreferencesAreCleanedForTheCurrentUserAndView(): void
    {
        $this->container['userMetadataModel']->save(1, [
            'harbor_panes.mail.inbox' => '{"layout":"columns","--nav-w":"300px","--list-w":"300px;color:red"}',
        ]);

        $html = $this->mail([]);
        $this->assertStringContainsString('data-layout="columns"', $html);
        $this->assertStringContainsString('style="--nav-w:300px"', $html);

        $locked = $this->mail([], ['locks' => ['layout', '--nav-w']]);
        $this->assertStringContainsString('data-layout="stacked"', $locked);
        $this->assertStringNotContainsString('style=', $locked);
        $this->assertTrue($this->xpath($locked)->evaluate("boolean(//input[@name='layout'][@value='columns'][@disabled])"));
    }

    public function testChatShellUsesTheListAsFlexPaneAndStartsWithReaderClosed(): void
    {
        $html = $this->kit->paneShell('chat.channel', ['read' => '?sample=pane-read'], ['defaults' => Preferences::CHAT]);

        $this->assertStringContainsString('data-flex="list"', $html);
        $this->assertStringContainsString('data-reader="closed"', $html);
        $this->assertStringContainsString('data-read-url="?sample=pane-read"', $html);
        $this->assertStringNotContainsString('data-mirror', $html);
    }

    public function testSourcesAndItemsRenderAsEscapedAccessibleLists(): void
    {
        $html = $this->mail([
            'sources' => [
                ['group' => '<Folders>', 'items' => [
                    ['id' => 'inbox', 'label' => 'Inbox & drafts', 'icon' => '<i>', 'count' => 3, 'current' => true, 'unread' => true],
                    ['id' => 'archive', 'label' => 'Archive'],
                ]],
            ],
            'items' => [
                7 => ['id' => 'message"1', 'title' => '<script>x</script>', 'meta' => 'M & M', 'snippet' => '<Preview>', 'date' => 'Today', 'unread' => true, 'tags' => ['<Work>']],
                9 => ['id' => 2, 'title' => 'Second item'],
            ],
        ]);
        $xpath = $this->xpath($html);
        $current = '//*[@data-slot="source-item"][@aria-current="true"]';
        $listbox = '//*[@data-slot="item-list"][@role="listbox"]';

        $this->assertSame(1.0, $xpath->evaluate("count($current)"));
        $this->assertSame('inbox', $xpath->evaluate("string($current/@data-source-id)"));
        $this->assertSame('3', $xpath->evaluate("string($current//*[@aria-label='3 unread'])"));
        $this->assertSame(2.0, $xpath->evaluate("count($listbox/*[@role='option'])"));
        $this->assertSame(1.0, $xpath->evaluate("count($listbox/*[@role='option'][@tabindex='0'])"));
        $this->assertSame('message"1', $xpath->evaluate("string($listbox/*[@tabindex='0']/@data-item-id)"));

        foreach (['&lt;Folders&gt;', 'Inbox &amp; drafts', '&lt;i&gt;', '&lt;script&gt;x&lt;/script&gt;', 'M &amp; M', '&lt;Preview&gt;', '&lt;Work&gt;'] as $escaped) {
            $this->assertStringContainsString($escaped, $html);
        }
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function testItemWithoutIdIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pane items need an id.');

        $this->mail(['items' => [['title' => 'Missing id']]]);
    }

    public function testNonLocalReadUrlIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A pane shell requires a local read URL.');

        $this->mail([], ['readUrl' => 'https://example.invalid/read']);
    }

    public function testUrlAttributesPreserveLiteralQueryText(): void
    {
        $readUrl = '/mail/read?folder=inbox&copy;';
        $saveUrl = '/harbor/panes/mail.inbox?view=inbox&copy;';
        $xpath = $this->xpath($this->mail([], compact('readUrl', 'saveUrl')));
        $shell = '//*[@data-slot="pane-shell"]';

        $this->assertSame($readUrl, $xpath->evaluate("string($shell/@data-read-url)"));
        $this->assertSame($saveUrl, $xpath->evaluate("string($shell/@data-save-url)"));
    }

    private function mail(array $data, array $options = []): string
    {
        return $this->kit->paneShell('mail.inbox', $data, $options + [
            'defaults' => Preferences::MAIL,
            'locks' => [],
            'flex' => 'reader',
            'saveUrl' => '/harbor/panes/mail.inbox',
            'readUrl' => '/mail/read',
        ]);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
