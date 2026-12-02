<?php

require_once 'tests/units/Base.php';

use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;

/**
 * Guards the theme's sizing contract: every form control takes its height from
 * one token in tokens.css.
 */
class CssContractTest extends Base
{
    private function css(string $file): string
    {
        return (string) file_get_contents(__DIR__ . '/../Assets/css/' . $file);
    }

    public function testTokensDefineTheControlHeight()
    {
        $this->assertMatchesRegularExpression('/--control-height:\s*2\.25rem;/', $this->css('tokens.css'));
        $this->assertSame(0, preg_match('/--control-height\s*:/', $this->css('kit.css')), 'kit.css redeclares the control height');
    }

    public function testEveryPaletteDefinesChartTokensOneToEight(): void
    {
        $css = preg_replace('~/\*.*?\*/~s', '', $this->css('tokens.css'));
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $palettes = array_filter($rules, static function (array $rule): bool {
            return preg_match('/(?:^|;)\s*--chart-1\s*:/', $rule[2]) === 1;
        });
        $this->assertNotEmpty($palettes, 'Expected at least one chart palette');

        foreach ($palettes as [, $selector, $declarations]) {
            $selector = trim($selector);
            foreach (range(1, 8) as $series) {
                $this->assertMatchesRegularExpression(
                    '/(?:^|;)\s*--chart-' . $series . '\s*:\s*#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})\s*;/i',
                    $declarations,
                    "$selector has no hex value for --chart-$series"
                );
            }
        }
    }

    public function testTokensDefineFieldWidthsAndSettingsLayout(): void
    {
        $css = preg_replace('~/\*.*?\*/~s', '', $this->css('tokens.css'));
        preg_match_all('/(?:^|\})\s*html:root\s*\{([^{}]*)\}/', $css, $roots);
        $shared = array_values(array_filter($roots[1], static function (string $block): bool {
            return preg_match('/(?:^|;)\s*--ring-shadow\s*:/', $block) === 1;
        }));
        $this->assertCount(1, $shared, 'Expected one shared html:root block with --ring-shadow');

        $expected = [
            '--field-xs' => '8ch',
            '--field-sm' => '16ch',
            '--field-md' => '32ch',
            '--field-lg' => '56ch',
            '--field-full' => '100%',
            '--settings-measure' => '46rem',
            '--settings-wide' => '64rem',
            '--settings-label-col' => '17rem',
            '--settings-row-gap' => 'var(--space-5, 1.25rem)',
            '--settings-section-gap' => 'var(--space-8, 2rem)',
        ];

        foreach ($expected as $name => $value) {
            preg_match_all('/(?:^|(?<=;))\s*' . preg_quote($name, '/') . '\s*:\s*([^;]+);/', $shared[0], $values);
            $this->assertNotEmpty($values[1], "No $name in shared html:root");
            $this->assertSame([$value], array_map('trim', $values[1]), "$name in shared html:root");
        }

        foreach (glob(__DIR__ . '/../Assets/css/kit*.css') as $file) {
            $css = preg_replace('~/\*.*?\*/~s', '', $this->css(basename($file)));
            $this->assertDoesNotMatchRegularExpression('/[{;]\s*--field-[\w-]+\s*:/', $css, basename($file));
        }
    }

    public function testCoreSizesControlsFromTheToken()
    {
        $this->assertMatchesRegularExpression('/height:\s*var\(--control-height,\s*2\.25rem\)/', $this->css('kit.css'));
    }

    public function testRangeUsesThemeTokensAndKeepsNativeForcedColours(): void
    {
        $css = $this->css('kit.css');
        $input = preg_quote('[data-slot="range"] input[type=range]', '~');
        $this->assertMatchesRegularExpression('~' . $input . '\s*\{[^}]*accent-color:\s*var\(--primary,~', $css);
        foreach (['-webkit-slider-runnable-track', '-moz-range-track'] as $track) {
            $this->assertMatchesRegularExpression(
                '~' . $input . '::' . $track . '\s*\{[^}]*background:\s*var\(--border,~',
                $css
            );
        }
        $this->assertMatchesRegularExpression(
            '~@media\s*\(forced-colors:\s*active\)\s*\{\s*' . $input . '\s*\{[^}]*accent-color:\s*auto;~',
            $css
        );
    }

    public function testThemeMenuDensityGroupIsASubduedSection(): void
    {
        $css = $this->css('kit.css');
        $rule = function (string $selector) use ($css): string {
            $this->assertSame(1, preg_match('/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $m), $selector);
            return $m[1];
        };

        $group = $rule('.harbor-theme-toggle [role="group"]');
        $this->assertMatchesRegularExpression('/border-top:\s*1px solid var\(--border,/', $group);

        $label = $rule('.harbor-theme-toggle [role="group"] > span');
        $this->assertMatchesRegularExpression('/display:\s*block/', $label);
        $this->assertMatchesRegularExpression('/font-size:\s*0\.75rem/', $label);
        $this->assertMatchesRegularExpression('/color:\s*var\(--muted-foreground,/', $label);
        $this->assertMatchesRegularExpression('/padding:\s*0\.25rem 0\.5rem/', $label);
    }

    public function testKitVariablesHaveFallbacks(): void
    {
        $tokens = preg_replace('~/\*.*?\*/~s', '', $this->css('tokens.css'));
        preg_match_all('/(?:^|})\s*(?::root|html:root|html)\s*\{([^{}]*)\}/m', $tokens, $roots);
        preg_match_all('/(?:^|;)\s*(--[\w-]+)\s*:/m', implode("\n", $roots[1]), $alwaysDefined);

        $directory = __DIR__ . '/../Assets/css/';
        foreach ([$directory . 'kit.css', ...glob($directory . 'kit-*.css')] as $file) {
            $css = preg_replace('~/\*.*?\*/~s', '', file_get_contents($file));
            preg_match_all('/\bvar\(\s*(--[\w-]+)\s*\)/i', $css, $bare);
            // Core must stand on its own. Surface modules can use the shared root tokens.
            $exempt = basename($file) === 'kit.css' ? [] : $alwaysDefined[1];
            $this->assertSame([], array_values(array_unique(array_diff($bare[1], $exempt))), basename($file));
        }
    }

    public function testTokenStylesheetContainsOnlyRootRulesAndCriticalPaint(): void
    {
        $css = $this->css('tokens.css');
        $css = preg_replace('~/\* critical:start \*/.*?/\* critical:end \*/~s', '', $css);
        $css = preg_replace('~/\*.*?\*/~s', '', $css);
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $roots = [
            ':root', 'html', 'html.theme-light', 'html.preset-shadcn', 'html.preset-shadcn.theme-light',
            'html[data-density="compact"]:root', 'html:root', 'html:root:not(.theme-light)',
        ];

        $this->assertNotEmpty($rules);
        foreach ($rules as [, $selector, $declarations]) {
            $this->assertContains(trim($selector), $roots);
            $this->assertMatchesRegularExpression('/\A(?:\s*--[\w-]+\s*:[^;]+;)*\s*\z/', $declarations, $selector);
        }
        $this->assertSame('', trim(preg_replace('/[^{}]+\{[^{}]*\}/', '', $css)));
    }

    public function testThemeAndLoginFilesDoNotResizeControls()
    {
        foreach (['tokens.css', 'login.css'] as $file) {
            $css = $this->css($file);
            $this->assertDoesNotMatchRegularExpression('/\bmin-height:\s*2/', $css, "$file sets a control min-height");
            $this->assertDoesNotMatchRegularExpression('/input\[type="(text|password|email)"\][^{]*\{[^}]*\bpadding:/', $css, "$file pads text inputs");
        }
    }

    public function testHiddenAttributeWinsOverEverySlotDisplay(): void
    {
        // [data-slot="callout"] { display: grid } and friends outrank the UA [hidden] rule.
        $css = preg_replace('~/\*.*?\*/~s', '', $this->css('kit.css'));
        $this->assertMatchesRegularExpression('/(?:^|\})\s*\[data-slot\]\[hidden\]\s*\{\s*display:\s*none\s*!important;?\s*\}/', $css);
    }

    public function testLightThemeStageRemapsTheCoreHeadingColour(): void
    {
        // Core colours h1-h3 with --color-primary, which tokens.css resolves at :root to the
        // light foreground. The stage's dark tokens have to re-point it at their own foreground.
        $css = preg_replace('~/\*.*?\*/~s', '', $this->css('kit-float.css'));
        $this->assertSame(1, preg_match('/(?:^|\})\s*html\.theme-light \[data-slot="stage"\]\s*\{([^}]*)\}/', $css, $block));
        $this->assertMatchesRegularExpression('/(?:^|;)\s*--color-primary:\s*var\(--foreground[,)]/', $block[1]);
    }

    public function testDockPillRules(): void
    {
        $css = preg_replace('~/\*.*?\*/~s', '', $this->css('kit-float.css'));
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $declarations = [];
        foreach ($rules as [, $selectors, $block]) {
            foreach (explode(',', $selectors) as $selector) {
                $selector = trim($selector);
                $declarations[$selector] = ($declarations[$selector] ?? '') . $block;
            }
        }

        $pill = $declarations['[data-slot="dock"]'] ?? '';
        $this->assertMatchesRegularExpression('/(?:^|;)\s*position:\s*fixed\s*;/', $pill);
        $this->assertMatchesRegularExpression('/(?:^|;)\s*bottom:\s*[^;]+;/', $pill);
        foreach (['[data-slot="stage"]', 'dialog[open]', '#modal-overlay'] as $blocker) {
            $selector = ':root:has(' . $blocker . ') [data-slot="dock"]';
            $this->assertMatchesRegularExpression('/(?:^|;)\s*display:\s*none\s*;/', $declarations[$selector] ?? '', $selector);
        }
        $this->assertMatchesRegularExpression('/bottom:\s*[^;]*var\(--dock-offset,\s*[^)]+\)/', $declarations['[data-slot="toaster"]'] ?? '');
        $this->assertDoesNotMatchRegularExpression('/\bvar\(\s*--[\w-]+\s*\)/', $css);
    }

    public function testPluginRegistersTheTokenStylesheetBeforeTheKit(): void
    {
        (new Plugin($this->container))->initialize();

        $this->assertSame([
            'plugins/Harbor/Assets/css/tokens.css',
            'plugins/Harbor/Assets/css/kit.css',
        ], array_column($this->container['hook']->getListeners('template:layout:css'), 'template'));
    }
}
