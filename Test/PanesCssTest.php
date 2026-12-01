<?php

use PHPUnit\Framework\TestCase;

class PanesCssTest extends TestCase
{
    private string $css;

    protected function setUp(): void
    {
        $css = file_get_contents(__DIR__ . '/../Assets/css/kit-panes.css');
        $this->css = preg_replace('~/\*.*?\*/~s', '', $css);
    }

    public function testEachLayoutDefinesGridAreas(): void
    {
        foreach (['columns' => 'nav s1 list s2 reader', 'stacked' => 'nav s1 reader', 'list-first' => 'nav s1 main'] as $layout => $row) {
            $this->assertRule('[data-layout="' . $layout . '"]', 'grid-template-areas:\s*[^;]*"' . $row . '"', $this->css);
        }
    }

    public function testListCanTakeRemainingWidth(): void
    {
        $this->assertRule('[data-flex="list"]', '--list-track:\s*minmax\(0,\s*1fr\)\s*;', $this->css);
    }

    public function testStackedLayoutClampsStoredListHeight(): void
    {
        $this->assertRule(
            '[data-layout="stacked"]',
            'grid-template-rows:\s*auto\s+clamp\(120px,\s*var\(--list-h,\s*45%\),\s*80%\)',
            $this->css
        );
    }

    public function testViewMenuHonorsHiddenAttribute(): void
    {
        $this->assertRule('[data-slot="view-menu"][hidden]', 'display:\s*none\s*;', $this->css);
    }

    public function testStatusBarViewButtonStaysOnOneLine(): void
    {
        $selector = '[data-slot="status-bar"] button[data-view-toggle]';
        $this->assertRule($selector, 'white-space:\s*nowrap\s*;', $this->css);
        $this->assertRule($selector, 'flex:\s*none\s*;', $this->css);
    }

    public function testReaderBylineUsesTwoColumnsWithoutAnAvatar(): void
    {
        $this->assertRule(
            '.byline:not(:has(> .avatar))',
            'grid-template-columns:\s*minmax\(0,\s*1fr\)\s+auto\s*;',
            $this->css
        );
    }

    public function testReaderBylineNameCanShrinkAndWrapByWord(): void
    {
        $this->assertRule('.byline .who', 'min-width:\s*0\s*;', $this->css);
        $this->assertRule('.byline .who', 'overflow-wrap:\s*normal\s*;', $this->css);
    }

    public function testMirroredLayoutsPutNavigationLast(): void
    {
        foreach (['list s2 reader s1 nav', 'list s1 nav', 'main s1 nav'] as $row) {
            $this->assertRule('[data-mirror]', 'grid-template-areas:\s*[^;]*"' . $row . '"', $this->css);
        }
    }

    public function testTabletForcesIconRail(): void
    {
        $this->assertIconRail($this->mediaRules('max-width: 900px'));
    }

    public function testPanePageFillsTheViewportBelowTheHeader(): void
    {
        $page = '[data-slot="pane-page"]';
        $base = $this->baseRules();
        $this->assertRule($page, '(?<![\w-])height:\s*calc\(100dvh - var\(--pane-page-offset, 7rem\)\)\s*;', $base);
        $this->assertRule($page, 'min-height:\s*20rem\s*;', $base);
    }

    public function testPhonePanePageLeavesRoomForTheTabBarAndSafeArea(): void
    {
        $page = '[data-slot="pane-page"]';
        $phone = $this->mediaRules('max-width: 640px');
        $this->assertRule($page, '(?<![\w-])height:[^;{}]*-\s*var\(--tab-bar-h, 3.5rem\)', $phone);
        $this->assertRule($page, '(?<![\w-])height:[^;{}]*-\s*env\(safe-area-inset-bottom, 0px\)', $phone);
    }

    public function testSourcesBackControlAppearsOnlyInPhoneLayouts(): void
    {
        $back = '[data-slot="pane-shell"] [data-sources-back]';
        $this->assertRule($back, 'display:\s*none\s*;', $this->baseRules());
        $this->assertRule($back, 'display:\s*inline-grid\s*;', $this->mediaRules('max-width: 640px'));
        $this->assertRule($back, 'display:\s*inline-grid\s*;', $this->conditionalRules('container pane-shell', 'max-width: 640px'));
    }

    public function testItemLinkInheritsRowColorWithoutAnUnderline(): void
    {
        $link = '[data-slot="item-row"] [data-item-link]';
        $base = $this->baseRules();
        $this->assertRule($link, 'color:\s*inherit\s*;', $base);
        $this->assertRule($link, 'text-decoration:\s*none\s*;', $base);
    }

    public function testPhoneShowsOnePaneAtATime(): void
    {
        $this->assertSinglePane($this->mediaRules('max-width: 640px'));
    }

    public function testEmbeddedShellUsesHostWidth(): void
    {
        $this->assertRule('[data-slot="pane-host"]', 'container:\s*pane-shell\s*/\s*inline-size\s*;', $this->css);
        $this->assertIconRail($this->conditionalRules('container pane-shell', 'max-width: 900px'));
        $this->assertSinglePane($this->conditionalRules('container pane-shell', 'max-width: 640px'));
    }

    private function assertIconRail(string $rail): void
    {
        $this->assertRule('[data-slot="pane-shell"]', '--nav-track:\s*var\(--rail-w,\s*48px\)\s*;', $rail);
        $this->assertRule('[data-slot="source-list"]', 'clip-path:\s*inset\(50%\)', $rail);
    }

    private function assertSinglePane(string $phone): void
    {
        $this->assertRule('[data-slot="pane-shell"]', 'grid-template-columns:\s*minmax\(0,\s*1fr\)\s*;', $phone);
        $this->assertRule(':not([data-nav-open]) > [data-pane="nav"]', 'display:\s*none\s*;', $phone);
        $this->assertRule('[data-nav-open] > [data-pane]:not([data-pane="nav"])', 'display:\s*none\s*;', $phone);
        $this->assertRule(':not([data-reading]) > [data-pane="reader"]', 'display:\s*none\s*;', $phone);
        $this->assertRule('[data-reading] > [data-pane="list"]', 'display:\s*none\s*;', $phone);
    }

    public function testForcedColorsUseSystemColors(): void
    {
        $forced = $this->mediaRules('forced-colors: active');
        $this->assertRule('[aria-selected="true"]', 'background:\s*Highlight\s*;', $forced);
        $this->assertRule('[data-slot="pane-splitter"]', 'background:\s*CanvasText\s*;', $forced);
        $this->assertRule(
            '[data-slot="pane"][data-focused]',
            'outline:\s*2px\s+solid\s+CanvasText\s*;[^{}]*outline-offset:\s*-2px\s*;',
            $forced
        );
    }

    public function testReducedMotionDisablesTransitionsAndAnimations(): void
    {
        $reduced = $this->mediaRules('prefers-reduced-motion: reduce');
        $this->assertRule('[data-slot="pane-shell"]', 'transition:\s*none\b', $reduced);
        $this->assertRule('[data-slot="pane-shell"]', 'animation:\s*none\b', $reduced);
    }

    public function testPrototypeOnlySelectorsAreAbsent(): void
    {
        foreach (['.menu-item', 'data-slot="connect"', '.connect-inner'] as $selector) {
            $this->assertStringNotContainsString($selector, $this->css);
        }
    }

    private function baseRules(): string
    {
        return preg_replace('~@(?:media|container)\b[^{]+\{(?:[^{}]|\{[^{}]*\})*\}~', '', $this->css);
    }

    private function mediaRules(string $condition): string
    {
        return $this->conditionalRules('media', $condition);
    }

    private function conditionalRules(string $query, string $condition): string
    {
        preg_match(
            '~@' . preg_quote($query, '~') . '\s*\(' . preg_quote($condition, '~') . '\)\s*\{((?:[^{}]|\{[^{}]*\})*)\}~',
            $this->css,
            $match
        );
        $this->assertNotEmpty($match[1] ?? '', 'Expected @' . $query . ' rules for ' . $condition);

        return $match[1];
    }

    private function assertRule(string $selector, string $declaration, string $css): void
    {
        $this->assertMatchesRegularExpression(
            '~' . preg_quote($selector, '~') . '[^{}]*\{[^{}]*' . $declaration . '~',
            $css
        );
    }
}
