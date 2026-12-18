<?php

use PHPUnit\Framework\TestCase;

class SettingsCssTest extends TestCase
{
    private const SETTING = '[data-slot="setting"]';
    private const CONTROL = self::SETTING . ' [data-part="control"]';

    private string $css;

    protected function setUp(): void
    {
        $css = file_get_contents(__DIR__ . '/../Assets/css/kit-settings.css');
        $this->css = preg_replace('~/\*.*?\*/~s', '', $css);
    }

    public function testSettingStacksLabelDescriptionAndControl(): void
    {
        $this->assertDeclaration(self::SETTING, 'grid-template-areas', '"label"\s+"desc"\s+"control"\s*;');
    }

    public function testEachWidthUsesItsFieldTokenAndFallback(): void
    {
        foreach (['xs' => '8ch', 'sm' => '16ch', 'md' => '32ch', 'lg' => '56ch', 'full' => '100%'] as $width => $fallback) {
            $this->assertDeclaration(
                self::SETTING . '[data-width="' . $width . '"]',
                '--w',
                'var\(--field-' . $width . ',\s*' . $fallback . '\)\s*;'
            );
        }
    }

    public function testControlWidthAddsPaddingAndSelectChevronRoom(): void
    {
        $control = self::CONTROL . ' :is(input:not([type="checkbox"], [type="radio"], [type="range"]), textarea)';
        $calc = '[^;]*calc\(var\(--w,\s*32ch\)\s*\+\s*2\s*\*\s*var\(--control-px,\s*\.75rem\)\s*\+\s*';
        $this->assertDeclaration($control, 'width', $calc . '2px\)');
        $this->assertDeclaration(self::CONTROL . ' select', 'width', $calc . '2rem\)');
    }

    public function testLongSelectOptionsNeverWidenTheControl(): void
    {
        // WebKit sizes a select to its longest option; on a 390px phone Chicane's units select widened the page by 77px.
        $this->assertDeclaration('[data-slot="setting"] > [data-part="control"]', 'grid-template-columns', 'minmax\(0,\s*1fr\)\s*;');
        $select = self::CONTROL . ' select';
        $this->assertDeclaration($select, 'min-width', '0\s*;');
        $this->assertDeclaration($select, 'max-width', '100%\s*;');
        // WebKit still counts long option text as overflow of the control unless the select clips it.
        $this->assertDeclaration($select, 'overflow', 'hidden\s*;');
    }

    public function testSectionHeaderResetsAppHeaderStyles(): void
    {
        $header = '[data-slot="settings-section"] > header';
        $this->assertDeclaration($header, 'background', 'transparent\s*;');
        $this->assertDeclaration($header, 'border', '0\s*;');
        $this->assertDeclaration($header, 'position', 'static\s*;');
    }

    public function testInlineValidationUsesDestructiveTokens(): void
    {
        $this->assertDeclaration(self::SETTING . ' [data-part="error"]', 'color', 'var\(--destructive-text,');
        $this->assertDeclaration(':root ' . self::SETTING . ' [aria-invalid="true"]', 'border-color', 'var\(--destructive,');
    }

    public function testSplitLayoutUsesCardSectionsAndTwoColumnRows(): void
    {
        $split = '[data-layout="split"] ';
        $section = $split . '[data-slot="settings-section"]';
        $this->assertDeclaration($split . self::SETTING, 'grid-template-columns', 'var\(--settings-label-col,\s*17rem\)\s+minmax\(0,\s*1fr\)\s*;');
        $this->assertDeclaration($section, 'border', '1px solid var\(--border,');
        $this->assertDeclaration($section, 'background', 'var\(--card,');
        $this->assertDeclaration($split . '[data-part="editor"] ' . self::SETTING . ':not([data-width="full"], [data-stack])', 'grid-template-columns', '12rem\s+minmax\(0,\s*1fr\)\s*;');
    }

    public function testIndexedLayoutOnlyHidesSectionsAfterInitialization(): void
    {
        $selector = '[data-layout="indexed"][data-ready] [data-slot="settings-section"]:not([data-current])';
        $this->assertDeclaration($selector, 'display', 'none\s*;');
    }

    public function testPhoneLayoutStacksRowsAndScrollsTheIndex(): void
    {
        $this->assertSame(1, preg_match('~@media\s*\(max-width:\s*760px\)\s*\{((?:[^{}]*\{[^{}]*\})*)\s*\}~', $this->css, $phone));
        $this->assertDeclaration('[data-layout="split"] ' . self::SETTING, 'grid-template-columns', 'minmax\(0,\s*1fr\)\s*;', $phone[1]);
        $index = '[data-layout="indexed"] > [data-slot="settings-index"]';
        $this->assertDeclaration($index, 'display', 'flex\s*;', $phone[1]);
        $this->assertDeclaration($index, 'overflow-x', 'auto\s*;', $phone[1]);
    }

    public function testPhoneRecordListStacksActionsUnderTheDetails(): void
    {
        // At 390px the auto-width actions column squeezed the details until words broke letter by letter.
        $this->assertSame(1, preg_match('~@media\s*\(max-width:\s*760px\)\s*\{((?:[^{}]*\{[^{}]*\})*)\s*\}~', $this->css, $phone));
        $record = '[data-slot="record-list"] > [data-part="record"]';
        $this->assertDeclaration($record, 'grid-template-columns', 'minmax\(0,\s*1fr\)\s*;', $phone[1]);
        $actions = '[data-slot="record-list"] [data-part="actions"]';
        $this->assertDeclaration($actions, 'grid-column', '1\s*;', $phone[1]);
        $this->assertDeclaration($actions, 'grid-row', 'auto\s*;', $phone[1]);
        $this->assertDeclaration($actions, 'flex-wrap', 'wrap\s*;');
    }

    public function testCheckedSwitchUsesAMovingThumb(): void
    {
        $selector = ':root input[type="checkbox"][data-slot="switch"]:checked::after';
        $this->assertDeclaration($selector, 'mask', 'none\s*;');
        $this->assertDeclaration($selector, 'transform', 'translateX\(1rem\)\s*;');
    }

    public function testSwitchHasAVisibleBorderInForcedColors(): void
    {
        $this->assertSame(1, preg_match('~@media\s*\(forced-colors:\s*active\)\s*\{((?:[^{}]*\{[^{}]*\})*)\s*\}~', $this->css, $forcedColors));
        $this->assertDeclaration(':root input[type="checkbox"][data-slot="switch"]', 'border', '1px\s+solid\s+CanvasText\s*;', $forcedColors[1]);
    }

    public function testControlAndListSlotsHaveStyles(): void
    {
        $this->assertDeclaration('[data-slot="secret"]', 'display', 'grid\s*;');
        $this->assertDeclaration('[data-slot="test-action"] > output[data-state="ok"]', 'color', 'var\(--success,');
        $this->assertDeclaration('[data-slot="list-editor"] textarea', 'font-family', 'var\(--font-mono,\s*monospace\)\s*;');
        $this->assertDeclaration('[data-slot="record-list"]', 'display', 'grid\s*;');
        $this->assertDeclaration('[data-slot="fact-list"]', 'display', 'grid\s*;');
        $this->assertDeclaration('[data-slot="check-list"] > li[data-state="warn"]::before', 'content', '"!"\s*;');
    }

    public function testSaveBarSticksToTheBottomAndRaisesWhenDirty(): void
    {
        $this->assertDeclaration('[data-slot="save-bar"]', 'position', 'sticky\s*;');
        $this->assertDeclaration('[data-slot="save-bar"]', 'bottom', '0\s*;');
        $this->assertDeclaration('[data-slot="save-bar"][data-dirty]', 'box-shadow', 'var\(--shadow-lg,');
    }

    public function testDangerSectionMixesDestructiveTextIntoItsBorder(): void
    {
        $this->assertDeclaration('[data-slot="settings-section"][data-tone="danger"]', 'border-color', 'color-mix\([^;]*var\(--destructive-text,');
    }

    public function testHiddenPartsOverrideSlotDisplay(): void
    {
        $this->assertDeclaration('[data-part][hidden]', 'display', 'none\s*!important\s*;');
    }

    public function testIntroColumnShrinksAndCodeBlocksScroll(): void
    {
        // A long code line in the intro (Foreman's cron line) must not widen the page on phones.
        $this->assertDeclaration('[data-slot="settings-intro"]', 'grid-template-columns', 'minmax\(0,\s*1fr\)\s*;');
        $this->assertDeclaration('[data-slot="settings-intro"] > pre', 'overflow-x', 'auto\s*;');
    }

    public function testStoredSecretEntryCollapsesOnlyOnceTheKitIsBound(): void
    {
        // Without kit-settings.js the entry stays visible, so a stored key can still be replaced.
        $this->assertDeclaration(
            '[data-slot="settings-page"][data-bound] [data-slot="secret"][data-state="stored"] > [data-part="entry"][data-collapsed]',
            'display',
            'none\s*;'
        );
        $this->assertDoesNotMatchRegularExpression(
            '~(?:^|[{}])\s*\[data-slot="secret"\]\[data-state="stored"\]\s*>\s*\[data-part="entry"\]\[data-collapsed\]\s*\{~',
            $this->css,
            'The collapse rule must not apply before the kit marks the page ready'
        );
    }

    private function assertDeclaration(string $selector, string $property, string $valuePattern, ?string $css = null): void
    {
        $this->assertMatchesRegularExpression(
            '~(?:^|[{}])\s*' . preg_quote($selector, '~') . '\s*\{\s*(?:[^;{}]*;\s*)*?'
                . preg_quote($property, '~') . '\s*:\s*' . $valuePattern . '~',
            $css ?? $this->css,
            "Expected $property in $selector"
        );
    }
}
