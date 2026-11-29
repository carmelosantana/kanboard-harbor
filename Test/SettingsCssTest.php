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

    private function assertDeclaration(string $selector, string $property, string $valuePattern): void
    {
        $this->assertMatchesRegularExpression(
            '~(?:^|[{}])\s*' . preg_quote($selector, '~') . '\s*\{\s*(?:[^;{}]*;\s*)*?'
                . preg_quote($property, '~') . '\s*:\s*' . $valuePattern . '~',
            $this->css,
            "Expected $property in $selector"
        );
    }
}
