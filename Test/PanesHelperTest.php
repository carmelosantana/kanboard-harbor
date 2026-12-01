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

    public function testAppBarIsOmittedWithoutContentAndNavigationStillHasAToggle(): void
    {
        $xpath = $this->xpath($this->mail([]));

        $this->assertSame(0.0, $xpath->evaluate('count(//*[@data-slot="app-bar"])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//button[@data-nav-toggle])'));
        $this->assertSame(
            $xpath->evaluate('string(//*[@data-pane="nav"]/@id)'),
            $xpath->evaluate('string(//button[@data-nav-toggle]/@aria-controls)')
        );
    }

    public function testAppBarRendersAnEscapedTitle(): void
    {
        $html = $this->mail([], ['appBar' => ['title' => '<Inbox>']]);
        $xpath = $this->xpath($html);

        $this->assertSame(1.0, $xpath->evaluate('count(//*[@data-slot="app-bar"])'));
        $this->assertSame('<Inbox>', trim($xpath->evaluate('string(//*[@data-slot="app-bar"])')));
        $this->assertStringContainsString('&lt;Inbox&gt;', $html);
    }

    public function testAppBarRendersActionsWithoutATitle(): void
    {
        $url = '/mail/compose?draft=1&copy;';
        $html = $this->mail([], ['appBar' => ['actions' => [['label' => '<Compose>', 'url' => $url]]]]);
        $xpath = $this->xpath($html);
        $action = '//*[@data-slot="app-bar"]//a';

        $this->assertSame('<Compose>', $xpath->evaluate("string($action)"));
        $this->assertSame($url, $xpath->evaluate("string($action/@href)"));
        $this->assertStringContainsString('&lt;Compose&gt;', $html);
    }

    public function testAppBarRejectsNonLocalActionUrls(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A pane app bar action requires a label and a local URL.');

        $this->mail([], ['appBar' => ['actions' => [['label' => 'Compose', 'url' => 'https://example.invalid/compose']]]]);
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

    public function testSourceUrlRendersAsALinkAndDefaultsToHash(): void
    {
        $url = '/harbor/inbox?source=3&page=1';
        $sources = [['items' => [
            ['id' => 3, 'label' => 'Project', 'url' => $url],
            ['id' => 'all', 'label' => 'All activity'],
        ]]];
        $xpath = $this->xpath($this->mail(compact('sources')));
        $links = '//a[@data-slot="source-item"]';

        $this->assertSame($url, $xpath->evaluate("string({$links}[@data-source-id='3']/@href)"));
        $this->assertSame('#', $xpath->evaluate("string({$links}[@data-source-id='all']/@href)"));

        $sources[0]['items'][0]['url'] = 'https://evil.example/';
        $this->expectException(InvalidArgumentException::class);
        $this->mail(compact('sources'));
    }

    public function testItemUrlRendersAnEscapedItemLink(): void
    {
        $url = '/harbor/inbox?item=1&copy;';
        $items = [
            ['id' => 1, 'title' => '<b>x</b>', 'url' => $url],
            ['id' => 2, 'title' => 'Second item'],
        ];
        $xpath = $this->xpath($this->mail(compact('items')));
        $link = '//li[@data-item-id="1"]/span[@class="subject"]/a[@data-item-link]';

        $this->assertSame(1.0, $xpath->evaluate("count($link)"));
        $this->assertSame($url, $xpath->evaluate("string($link/@href)"));
        $this->assertSame('<b>x</b>', $xpath->evaluate("string($link)"));
        $this->assertFalse($xpath->evaluate("boolean($link/b | //li[@data-item-id='2']//a)"));

        $items[0]['url'] = 'https://evil.example/';
        $this->expectException(InvalidArgumentException::class);
        $this->mail(compact('items'));
    }

    public function testSelectedItemIsTheOnlySelectedRowAndTabStop(): void
    {
        $items = [['id' => 1], ['id' => 2], ['id' => 3]];
        $rows = '//*[@data-slot="item-row"]';

        foreach ([['3', '3'], [null, '1']] as [$selected, $expected]) {
            $data = $selected === null ? compact('items') : compact('items', 'selected');
            $xpath = $this->xpath($this->mail($data));
            $this->assertSame($expected, $xpath->evaluate("string({$rows}[@aria-selected='true'][@tabindex='0']/@data-item-id)"));
            $this->assertSame(2.0, $xpath->evaluate("count({$rows}[@aria-selected='false'][@tabindex='-1'])"));
        }
    }

    public function testSelectedItemOutsideTheListLeavesOnlyTheFirstRowTabbable(): void
    {
        $items = [['id' => 1], ['id' => 2], ['id' => 3]];
        $xpath = $this->xpath($this->mail(compact('items') + ['selected' => 99]));
        $rows = '//*[@data-slot="item-row"]';

        $this->assertFalse($xpath->evaluate("boolean({$rows}[@aria-selected or @aria-current])"));
        $this->assertSame(1.0, $xpath->evaluate("count({$rows}[@tabindex='0'])"));
        $this->assertSame('1', $xpath->evaluate("string({$rows}[@tabindex='0']/@data-item-id)"));
        $this->assertSame(2.0, $xpath->evaluate("count({$rows}[@tabindex='-1'])"));
    }

    public function testReadHtmlRendersInTheReaderAndMarksTheItem(): void
    {
        $items = [['id' => 1], ['id' => 3]];
        $readHtml = '<div data-slot="reader-header"><h2>Event</h2></div>';
        $xpath = $this->xpath($this->mail(compact('items', 'readHtml') + ['selected' => 3]));
        $reader = '//*[@data-reader-content]';

        $this->assertSame('3', $xpath->evaluate("string($reader/@data-item-id)"));
        $this->assertSame('Event', $xpath->evaluate("string($reader/div[@data-slot='reader-header']/h2)"));
        $this->assertFalse($xpath->evaluate("boolean($reader//*[@class='reader-empty'])"));

        $this->expectException(InvalidArgumentException::class);
        $this->mail(compact('items', 'readHtml'));
    }

    public function testPagerRendersInsideTheListPane(): void
    {
        $next = '/harbor/inbox?page=2';
        $pager = ['range' => 'Page 1', 'prev' => null, 'next' => $next];
        $xpath = $this->xpath($this->mail(compact('pager')));
        $nav = '//*[@data-pane="list"]//nav[@data-slot="pager"][@aria-label="Pagination"]';

        $this->assertSame(1.0, $xpath->evaluate("count($nav)"));
        $this->assertSame('Page 1', $xpath->evaluate("string($nav/span)"));
        $this->assertSame($next, $xpath->evaluate("string($nav/div/a[@rel='next']/@href)"));
        $this->assertFalse($xpath->evaluate("boolean($nav//a[@rel='prev'])"));

        $pager = ['range' => '<Page 2>', 'prev' => '/harbor/inbox?page=1&copy;', 'next' => null];
        $xpath = $this->xpath($this->mail(compact('pager')));
        $this->assertSame($pager['range'], $xpath->evaluate("string($nav/span)"));
        $this->assertSame($pager['prev'], $xpath->evaluate("string($nav/div/a[@rel='prev']/@href)"));
        $this->assertFalse($xpath->evaluate("boolean($nav//a[@rel='next'])"));

        $pager['next'] = 'https://evil.example/';
        $this->expectException(InvalidArgumentException::class);
        $this->mail(compact('pager'));
    }

    public function testBackAndSourcesUrlsRenderAsLinks(): void
    {
        $backUrl = '/harbor/inbox?source=3&pane=list';
        $sourcesUrl = '/harbor/inbox?source=3&pane=sources';
        $xpath = $this->xpath($this->mail([], compact('backUrl', 'sourcesUrl')));
        $reader = '//*[@data-pane="reader"]//*[@data-slot="pane-header"]';
        $list = '//*[@data-pane="list"]//*[@data-slot="pane-header"]';

        $this->assertSame($backUrl, $xpath->evaluate("string($reader//a[@data-back]/@href)"));
        $this->assertSame($sourcesUrl, $xpath->evaluate("string($list//a[@data-sources-back]/@href)"));
        $this->assertSame('Back to sources', $xpath->evaluate("normalize-space($list//a[@data-sources-back])"));

        $xpath = $this->xpath($this->mail([]));
        $this->assertTrue($xpath->evaluate("boolean($reader//button[@data-back])"));
        $this->assertFalse($xpath->evaluate("boolean($list//*[@data-sources-back])"));
    }

    public function testPaneOptionSetsTheServerSidePhonePane(): void
    {
        $shell = '//*[@data-slot="pane-shell"]';
        foreach (['sources', 'reader', 'list', null] as $pane) {
            $xpath = $this->xpath($this->mail([], $pane === null ? [] : compact('pane')));
            $this->assertSame($pane === 'sources', $xpath->evaluate("boolean($shell/@data-nav-open)"));
            $this->assertSame($pane === 'reader', $xpath->evaluate("boolean($shell/@data-reading)"));
        }

        $this->expectException(InvalidArgumentException::class);
        $this->mail([], ['pane' => 'x']);
    }

    public function testCallersWithoutNewKeysRenderAsBefore(): void
    {
        $xpath = $this->xpath($this->mail([
            'sources' => [['items' => [
                ['id' => 'inbox', 'label' => 'Inbox'],
                ['id' => 'archive', 'label' => 'Archive'],
            ]]],
            'items' => [['id' => 1, 'title' => 'First item'], ['id' => 2, 'title' => 'Second item']],
        ]));
        $shell = '//*[@data-slot="pane-shell"]';

        $this->assertSame(2.0, $xpath->evaluate("count($shell//a[@data-slot='source-item'][@href='#'])"));
        $this->assertSame('1', $xpath->evaluate("string($shell//*[@aria-selected='true']/@data-item-id)"));
        $this->assertTrue($xpath->evaluate("boolean($shell//*[@class='reader-empty'])"));
        $this->assertFalse($xpath->evaluate("boolean($shell//*[@data-slot='pager' or @data-item-link or @data-sources-back])"));
        $this->assertFalse($xpath->evaluate("boolean({$shell}[@data-reading or @data-nav-open])"));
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
