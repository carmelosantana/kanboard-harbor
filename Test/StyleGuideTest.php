<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Controller\Runner;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Session\SessionManager;
use Kanboard\Core\Translator;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;
use Symfony\Contracts\EventDispatcher\Event;

class StyleGuideTest extends Base
{
    private const MODULES = ['board', 'activity', 'float', 'chat', 'charts', 'dash', 'ops', 'nav', 'media', 'panes', 'settings', 'phone', 'shell'];

    public function testStyleGuideRequestsEveryModuleThroughTheHook(): void
    {
        $this->routeStyleGuide();
        $modules = [];
        $this->container['hook']->merge('kit:modules', $modules, [
            $this->container['router']->getController(),
            $this->container['router']->getPlugin(),
        ]);
        $this->assertSame(self::MODULES, $modules);

        $this->container['dispatcher']->dispatch(new Event(), 'app.bootstrap');
        $hook = $this->container['hook'];
        foreach (['css' => self::MODULES, 'js' => ['float', 'chat', 'charts', 'dash', 'ops', 'nav', 'panes', 'settings', 'phone']] as $type => $expected) {
            $paths = array_column($hook->getListeners('template:layout:' . $type), 'template');
            foreach ($expected as $module) {
                $path = "plugins/Harbor/Assets/$type/kit-$module.$type";
                $this->assertSame(1, count(array_keys($paths, $path, true)), $path);
            }
        }
    }

    public function testStyleGuideRendersEverySurfaceSlotInAnExampleSection(): void
    {
        $this->routeStyleGuide();
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $response->expects($this->once())->method('html')->with($this->callback(function (string $html): bool {
            $document = new DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            foreach ([
                'activity-row', 'heatmap', 'stage', 'float', 'icon-button', 'fab',
                'chat-thread', 'chat-message', 'tool-chip', 'composer', 'stat-tile',
                'sparkline', 'line-chart', 'chart-legend', 'chart-table', 'usage-bar',
                'status', 'data-table', 'log-viewer', 'step-list', 'step',
                'approval-card', 'typed-confirm', 'service-tile', 'breadcrumbs',
                'date-range', 'skeleton', 'avatar', 'copy-button', 'kbd',
                'shortcut-sheet', 'visually-hidden',
                'pane-shell', 'pane', 'pane-header', 'pane-splitter', 'source-list',
                'source-item', 'item-list', 'item-row', 'list-columns', 'status-bar', 'view-menu',
            ] as $slot) {
                $this->assertGreaterThan(0, $xpath->query("//section//*[@data-slot='$slot']")->length, $slot);
            }
            foreach (['kd-kpi', 'kd-d', 'kd-spark', 'kd-share', 'kd-plot', 'kd-flag', 'kd-band', 'kd-alt'] as $class) {
                $this->assertGreaterThan(0, $xpath->query(
                    "//section//*[contains(concat(' ', @class, ' '), ' kd ')]//*[contains(concat(' ', @class, ' '), ' $class ')]"
                )->length, $class);
            }
            $preview = $xpath->query("//section[@id='style-guide-phone']/iframe/@srcdoc")->item(0);
            $this->assertNotNull($preview, 'tab-bar phone preview');
            $phone = new DOMDocument();
            $phone->loadHTML($preview->nodeValue, LIBXML_NOERROR | LIBXML_NOWARNING);
            $phoneXPath = new DOMXPath($phone);
            foreach (['tab-bar', 'tab', 'phone-sheet', 'column-switcher'] as $slot) {
                $this->assertGreaterThan(0, $phoneXPath->query("//section//*[@data-slot='$slot']")->length, $slot);
            }
            $this->assertSame(2, $phoneXPath->query("//*[@data-slot='phone-sheet']")->length);
            $this->assertSame(1, $phoneXPath->query("//nav[@data-slot='tab-bar'][@aria-label='Example tab bar']")->length);
            $this->assertSame(1, $xpath->query("//nav[@data-slot='tab-bar'][@aria-label='Main']")->length);
            foreach (['self', 'other'] as $from) {
                $this->assertGreaterThan(0, $xpath->query(
                    "//section//*[@data-slot='chat-thread']//*[@data-slot='chat-message'][@data-from='$from']"
                )->length, "chat-message from $from");
            }
            foreach ($xpath->query("//section//*[@data-slot='activity-row']") as $row) {
                $this->assertGreaterThan(0, $xpath->query('.//strong', $row)->length, 'Activity sentence emphasis');
                $this->assertStringNotContainsString('&lt;strong&gt;', $document->saveHTML($row));
            }

            return true;
        }));

        (new Runner($this->container))->execute();
    }

    public function testDockSection(): void
    {
        $xpath = $this->renderStyleGuide();
        $sections = $xpath->query("//section[h3[normalize-space(.)='Quick actions dock']]");
        $this->assertSame(1, $sections->length, 'Quick actions dock');
        $section = $sections->item(0);

        $preview = $xpath->query('.//iframe/@srcdoc', $section)->item(0);
        $this->assertNotNull($preview, 'live dock preview');

        $document = new DOMDocument();
        $document->loadHTML($preview->nodeValue, LIBXML_NOERROR | LIBXML_NOWARNING);
        $demo = new DOMXPath($document);
        $docks = $demo->query("//nav[@data-slot='dock'][@data-demo][@aria-label='Quick actions']");
        $this->assertSame(1, $docks->length);
        $dock = $docks->item(0);
        $this->assertSame(2, $demo->query('./a[@data-dock-action][@href][@aria-label]', $dock)->length);
        $this->assertSame(1, $demo->query('./button[@data-dock-collapse][@aria-expanded]', $dock)->length);

        $code = $xpath->query('.//pre/code', $section);
        $this->assertSame(1, $code->length);
        foreach (['kit:actions', 'reckoner.open', "'slot' => 'dock'", "'icon'", "'panel'"] as $snippet) {
            $this->assertStringContainsString($snippet, $code->item(0)->textContent);
        }
    }

    public function testDockPreviewTracksPageTheme(): void
    {
        $this->container['userModel']->update(['id' => 1, 'theme' => 'dark']);
        $xpath = $this->renderStyleGuide();
        $preview = $xpath->evaluate('string(//section[@id="style-guide-dock"]/iframe/@srcdoc)');
        $document = new DOMDocument();
        $document->loadHTML($preview, LIBXML_NOERROR | LIBXML_NOWARNING);

        $this->assertStringContainsString('theme-dark', $xpath->evaluate('string(/html/@class)'));
        $this->assertSame($xpath->evaluate('string(/html/@class)'), $document->documentElement->getAttribute('class'));
    }

    public function testDockPreviewEscapesTranslatedLabels(): void
    {
        $locales = Translator::$locales;
        try {
            Translator::$locales['Quick actions'] = 'Open "quick actions"';
            Translator::$locales['Collapse quick actions'] = 'Collapse user&#039;s quick actions';
            Translator::$locales['Quick actions dock preview'] = 'User "quick actions" preview';
            $xpath = $this->renderStyleGuide();
        } finally {
            Translator::$locales = $locales;
        }

        $frame = '//section[@id="style-guide-dock"]/iframe';
        $document = new DOMDocument();
        $document->loadHTML($xpath->evaluate("string($frame/@srcdoc)"), LIBXML_NOERROR | LIBXML_NOWARNING);
        $demo = new DOMXPath($document);

        $this->assertSame('Open "quick actions"', $demo->evaluate('string(//nav[@data-demo]/@aria-label)'));
        $this->assertSame("Collapse user's quick actions", $demo->evaluate('string(//button[@data-dock-collapse]/@aria-label)'));
        $this->assertSame('User "quick actions" preview', $xpath->evaluate("string($frame/@title)"));
    }

    public function testStyleGuideRendersTheMediaContract(): void
    {
        $xpath = $this->renderStyleGuide();
        $sections = $xpath->query("//section[@id='style-guide-media']");
        $this->assertSame(1, $sections->length);
        $section = $sections->item(0);
        $has = fn (string $query): int => $xpath->query($query, $section)->length;

        foreach ([
            'media-grid', 'media-card', 'media-card-link', 'media-card-art', 'media-card-title',
            'media-card-meta', 'media-card-action', 'media-hero-art', 'media-hero-body', 'pager', 'pill',
        ] as $slot) {
            $this->assertGreaterThan(0, $has(".//*[@data-slot='$slot']"), $slot);
        }
        foreach (['grid', 'strip'] as $layout) {
            $this->assertSame(1, $has(".//ul[@data-slot='media-grid'][@data-layout='$layout'][@aria-label]"), $layout);
        }
        foreach (['square', 'poster'] as $ratio) {
            $this->assertGreaterThan(0, $has(".//li[@data-slot='media-card'][@data-ratio='$ratio']"), $ratio);
        }
        $this->assertGreaterThan(0, $has(".//*[@data-slot='media-card-art'][not(node())]"), 'placeholder art');
        $this->assertGreaterThan(0, $has(".//*[@data-slot='media-card-art']/img[@alt=''][@loading='lazy']"), 'art image');
        $this->assertSame(0, $has(".//*[@data-slot='media-card-link']//*[@data-slot='media-card-action']"), 'action inside the link');
        $this->assertSame(1, $has(".//div[@data-slot='stage'][@data-kind='hero'][img[@data-slot='media-hero-art']][div[@data-slot='media-hero-body']/h2]"), 'hero');
        $this->assertSame(1, $has(".//nav[@data-slot='pager'][@aria-label='Pagination'][.//a[@rel='prev']][.//a[@rel='next']]"), 'pager');

        $code = $xpath->query('.//pre/code', $section);
        $this->assertSame(1, $code->length, 'the contract as code');
        $this->assertSame(0, $xpath->query('*', $code->item(0))->length, 'the contract is escaped text');
        foreach (['<ul data-slot="media-grid"', '<li data-slot="media-card"', '<div data-slot="stage" data-kind="hero">', '<nav data-slot="pager"'] as $markup) {
            $this->assertStringContainsString($markup, $code->item(0)->textContent);
        }
    }

    public function testMediaExampleHasNoInlineStyleHandlerOrFocusableHero(): void
    {
        $xpath = $this->renderStyleGuide();
        $section = $xpath->query("//section[@id='style-guide-media']")->item(0);
        $this->assertNotNull($section);

        $this->assertSame(0, $xpath->query('.//@style', $section)->length, 'style attribute');
        $this->assertSame(0, $xpath->query(".//@*[starts-with(name(), 'on')]", $section)->length, 'inline handler');
        $this->assertSame(0, $xpath->query(".//*[@data-kind='hero'][@tabindex]", $section)->length, 'focusable hero');

        $source = (string) file_get_contents(__DIR__ . '/../Template/style_guide/media.php');
        $this->assertDoesNotMatchRegularExpression('/\bstyle\s*=/i', $source);
        $this->assertDoesNotMatchRegularExpression('#\son[a-z]+\s*=#i', $source);
        $this->assertDoesNotMatchRegularExpression('/\btabindex\s*=/i', $source);
    }

    public function testPaneLayoutsRenderBDAndFWithCopyableSnippets(): void
    {
        $xpath = $this->renderStyleGuide();
        $sections = $xpath->query("//section[@id='style-guide-panes']");
        $this->assertSame(1, $sections->length);
        $section = $sections->item(0);
        $this->assertSame('Pane layouts', $xpath->evaluate('normalize-space(./h3)', $section));
        $figures = $xpath->query('.//figure', $section);
        $this->assertSame(3, $figures->length);
        $this->assertSame(3, $xpath->query(".//*[@data-slot='pane-shell']", $section)->length);
        $this->assertSame(0, $xpath->query('.//@data-mirror', $section)->length);

        $layouts = [
            ['B', 'stacked', 'open', 'MAIL'],
            ['D', 'stacked', 'open', 'MAIL'],
            ['F', 'columns', 'closed', 'CHAT'],
        ];
        foreach ($layouts as $index => [$letter, $layout, $reader, $defaults]) {
            $figure = $figures->item($index);
            $caption = $xpath->evaluate('normalize-space(./figcaption)', $figure);
            $this->assertStringStartsWith($letter, $caption);
            if ($letter === 'D') {
                $this->assertStringContainsString('Retro', $caption);
            }

            $shells = $xpath->query(".//*[@data-slot='pane-shell']", $figure);
            $this->assertSame(1, $shells->length, $letter);
            $shell = $shells->item(0);
            $this->assertSame($layout, $shell->getAttribute('data-layout'), $letter);
            $this->assertSame($reader, $shell->getAttribute('data-reader'), $letter);
            if ($letter === 'F') {
                $this->assertSame('list', $shell->getAttribute('data-flex'));
            } else {
                $this->assertSame(1, $xpath->query(".//*[@data-slot='item-row'][@data-item-id='2']", $shell)->length);
            }
            $this->assertSame(3, $xpath->query(".//*[@data-slot='pane']", $shell)->length, $letter);
            $this->assertGreaterThan(0, $xpath->query(".//a[@data-slot='source-item'][@href='#']", $shell)->length);
            parse_str((string) parse_url($shell->getAttribute('data-read-url'), PHP_URL_QUERY), $route);
            $this->assertSame('pane-read', $route['sample'] ?? null);

            $pre = $xpath->query('.//pre', $figure);
            $buttons = $xpath->query(".//*[@data-slot='copy-button']", $figure);
            $this->assertSame(1, $pre->length, $letter);
            $this->assertSame(1, $buttons->length, $letter);
            $snippet = $pre->item(0)->textContent;
            $this->assertSame($snippet, $buttons->item(0)->getAttribute('data-copy'), $letter);
            $this->assertStringContainsString('$this->kit->paneShell(', $snippet);
            $this->assertStringContainsString('Preferences::' . $defaults, $snippet);
            $this->assertStringEndsWith(')', $snippet);
            foreach (token_get_all('<?php ' . $snippet) as $token) {
                if (is_array($token)) {
                    $this->assertNotContains($token[0], [T_BAD_CHARACTER, T_CLOSE_TAG], $letter);
                }
            }
        }
    }

    public function testStyleGuidePaneSampleReturnsAReaderFragment(): void
    {
        $this->routeStyleGuide(['sample' => 'pane-read', 'id' => '2']);
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $response->expects($this->once())->method('html')->with($this->callback(function (string $html): bool {
            $this->assertStringContainsString('data-slot="reader-header"', $html);
            $this->assertStringContainsString('Nightly backup finished', $html);
            $this->assertStringNotContainsString('data-slot="pane-shell"', $html);

            return true;
        }));

        (new Runner($this->container))->execute();
    }

    public function testStyleGuideRendersTheSettingsContract(): void
    {
        $xpath = $this->renderStyleGuide();
        $sections = $xpath->query("//section[@id='settings']");
        $this->assertSame(1, $sections->length);
        $section = $sections->item(0);

        foreach ([
            'settings-page', 'settings-intro', 'settings-index', 'settings-section', 'setting',
            'switch', 'secret', 'test-action', 'list-editor', 'record-list', 'fact-list',
            'check-list', 'save-bar',
        ] as $slot) {
            $this->assertGreaterThan(0, $xpath->query(".//*[@data-slot='$slot']", $section)->length, $slot);
        }
        foreach (['split', 'indexed'] as $layout) {
            $pages = $xpath->query(".//*[@data-slot='settings-page'][@data-layout='$layout']", $section);
            $this->assertSame(1, $pages->length, $layout);
            $this->assertSame(1, $xpath->query(".//form[@data-settings-form][.//*[@data-slot='save-bar']]", $pages->item(0))->length, $layout);
        }
        $this->assertGreaterThan(0, $xpath->query(".//section[@data-slot='settings-section'][@data-variant='extra']", $section)->length);
        $confirm = $xpath->query(
            ".//section[@data-slot='settings-section'][@data-tone='danger']//form[@method='post'][.//button[@type='submit']]",
            $section
        );
        $this->assertSame(1, $confirm->length);
        parse_str((string) parse_url($confirm->item(0)->getAttribute('action'), PHP_URL_QUERY), $route);
        $this->assertSame('settings-confirm', $route['sample'] ?? null);
    }

    public function testSettingsDocumentationListsEveryFieldWidthToken(): void
    {
        $path = __DIR__ . '/../docs/settings-kit.md';
        $this->assertFileExists($path);
        $doc = file_get_contents($path);
        foreach (['xs' => '8ch', 'sm' => '16ch', 'md' => '32ch', 'lg' => '56ch', 'full' => '100%'] as $width => $value) {
            $this->assertMatchesRegularExpression(
                '/^\|\s*`' . $width . '`\s*\|\s*`--field-' . $width . '`\s*\|\s*`' . $value . '`\s*\|/m',
                $doc
            );
        }
    }

    public function testSettingsDocumentationDescribesProjectAndUserScope(): void
    {
        $doc = file_get_contents(__DIR__ . '/../docs/settings-kit.md');
        $this->assertSame(1, preg_match('/^## Project and user pages\h*\R(.*?)(?=^## |\z)/ms', $doc, $section));
        foreach ([
            'data-scope="project"',
            'data-scope="user"',
            '`.sidebar-content`',
            '`#user-section .sidebar-content`',
            'data-kind="radio"',
            'role="radiogroup"',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $section[1]);
        }
        $this->assertStringContainsString(
            'assertSettingsContract(string $html, string $layout, string $contentSelector, ?string $scope = null): void',
            $doc
        );
    }

    private function renderStyleGuide(): DOMXPath
    {
        $this->routeStyleGuide();
        $html = '';
        $response = $this->createMock(Response::class);
        $this->container['response'] = $response;
        $response->expects($this->once())->method('html')->with($this->callback(function (string $page) use (&$html): bool {
            $html = $page;
            return true;
        }));

        (new Runner($this->container))->execute();

        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function routeStyleGuide(array $params = []): void
    {
        (new Plugin($this->container))->initialize();
        $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        $this->container['sessionManager'] = $this->createMock(SessionManager::class);
        $this->container['request']->setParams([
            'controller' => 'HarborStyleGuideController',
            'action' => 'show',
            'plugin' => 'Harbor',
        ] + $params);
        $this->container['router']->dispatch();
    }
}
