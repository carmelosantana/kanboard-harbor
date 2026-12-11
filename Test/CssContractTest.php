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

    public function testUserMenuAppearanceRowsPairASubduedLabelWithASegmentedControl(): void
    {
        $css = $this->css('kit-shell.css');
        $rule = function (string $selector) use ($css): string {
            $this->assertSame(1, preg_match('/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $m), $selector);
            return $m[1];
        };

        $group = $rule('[data-slot="user-menu-appearance"] > [role="group"]');
        $this->assertMatchesRegularExpression('/justify-content:\s*space-between/', $group);
        $this->assertStringNotContainsString('border', $group);

        $label = $rule('[data-slot="user-menu-appearance"] > [role="group"] > span:first-child');
        $this->assertMatchesRegularExpression('/color:\s*var\(--muted-foreground,/', $label);

        $pressed = $rule('[data-slot="segmented"] > button[aria-pressed="true"]');
        $this->assertMatchesRegularExpression('/background:\s*var\(--background,/', $pressed);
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

    private static function stripCssComments(string $css): string
    {
        return preg_replace('~/\*.*?\*/~s', '', $css);
    }

    public function testOpenDropdownTriggersKeepTheirShape(): void
    {
        // Core swaps a trigger's dropdown-menu class for active-dropdown-menu while its menu is open,
        // so no sizing rule may depend on the closed class.
        $kit = self::stripCssComments(file_get_contents(__DIR__ . '/../Assets/css/kit.css'));
        $shell = self::stripCssComments(file_get_contents(__DIR__ . '/../Assets/css/kit-shell.css'));

        $this->assertStringNotContainsString('a.dropdown-menu', $kit . $shell);
        $this->assertMatchesRegularExpression('/\.header-creation-menu > a,/', $shell);
        $this->assertMatchesRegularExpression('/\.header-creation-menu > a:is\([^)]*\.active-dropdown-menu\)/', $shell);
        $this->assertMatchesRegularExpression('/\.page-header > ul > li > \.dropdown > a:is\([^)]*\.active-dropdown-menu\)/', $kit);
    }

    public function testRequiredFieldsAreMarkedOnTheLabel(): void
    {
        $kit = self::stripCssComments(file_get_contents(__DIR__ . '/../Assets/css/kit.css'));

        $this->assertMatchesRegularExpression('/\.form-required\s*\{\s*display:\s*none;\s*\}/', $kit);
        $this->assertMatchesRegularExpression('/label:has\(\+ :required\)::after\s*\{[^}]*border-radius:\s*50%;/', $kit);
    }

    public function testModalCloseButtonSitsInsideTheCorner(): void
    {
        $kit = self::stripCssComments(file_get_contents(__DIR__ . '/../Assets/css/kit.css'));

        $this->assertMatchesRegularExpression(
            '/#modal-close-button\s*\{[^}]*top:\s*var\(--space-3, \.75rem\);[^}]*right:\s*var\(--space-3, \.75rem\);[^}]*width:\s*2rem;/',
            $kit
        );
        // The button is a grid, so a hover underline would reach its icon; the id outranks `a:hover`.
        $this->assertMatchesRegularExpression('/#modal-close-button\s*\{[^}]*text-decoration:\s*none;/', $kit);
    }

    public function testControlLinksDoNotUnderlineOnHover(): void
    {
        // A control answers hover with its surface. Only text links underline.
        $kit = self::stripCssComments(file_get_contents(__DIR__ . '/../Assets/css/kit.css'));

        $this->assertMatchesRegularExpression(
            '/nav a:is\(:hover, :focus-visible\),\s*'
            // Core underlines `.page-header li.active a:hover` at (0,3,2); this has to match it.
            . '\.page-header li\.active a:is\(:hover, :focus\),\s*'
            . 'a:is\(\[data-slot\], \[role="button"\], \[role="tab"\], \[class\*="dropdown-menu"\]\):is\(:hover, :focus-visible\)\s*'
            . '\{\s*text-decoration:\s*none;\s*\}/',
            $kit
        );
    }

    public function testHeaderControlsShareOneHeightAndGap(): void
    {
        $shell = self::stripCssComments(file_get_contents(__DIR__ . '/../Assets/css/kit-shell.css'));

        foreach (['html body > header[data-slot="app-header"]', 'header[data-slot="app-header"] > .menus-container'] as $selector) {
            $this->assertMatchesRegularExpression('/' . preg_quote($selector, '/') . '\s*\{[^}]*gap:\s*var\(--space-2, \.5rem\);/', $shell, $selector);
        }
        $this->assertMatchesRegularExpression(
            '/header\[data-slot="app-header"\] \.select-dropdown-input-container\s*\{\s*height:\s*2rem;/',
            $shell
        );
        $this->assertDoesNotMatchRegularExpression('/user-menu-trigger"\]\s*\{[^}]*margin-inline-start/', $shell);

        $header = file_get_contents(__DIR__ . '/../Template/header/app_header.php');
        $this->assertLessThan(strpos($header, 'template:harbor:header:status'), strpos($header, 'template:harbor:header:search'));
    }

    public function testShellIconsCarryNoSidePadding(): void
    {
        // Core pads every icon inside a link by 3px, which pulls a lone glyph off centre.
        foreach ([
            'kit-shell.css' => ['header[data-slot="app-header"] .menus-container .fa', '[data-slot="app-icon"] > .fa'],
            'kit-float.css' => ['[data-slot="dock"] > * > .fa'],
            'kit-phone.css' => ['[data-slot="tab"] > .fa'],
        ] as $file => $selectors) {
            $css = self::stripCssComments(file_get_contents(__DIR__ . '/../Assets/css/' . $file));
            foreach ($selectors as $selector) {
                $this->assertMatchesRegularExpression('/' . preg_quote($selector, '/') . '\s*\{[^}]*padding:\s*0;/', $css, $selector);
            }
        }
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
