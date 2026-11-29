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
