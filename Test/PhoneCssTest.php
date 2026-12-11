<?php

use PHPUnit\Framework\TestCase;

class PhoneCssTest extends TestCase
{
    private const PHONE_QUERY = '~@media\s*\(max-width:\s*640px\)\s*\{((?:[^{}]|\{[^{}]*\})*)\}~';
    private const BOTTOM_INSET = 'env\(safe-area-inset-bottom,\s*0px\)';

    private string $css;

    protected function setUp(): void
    {
        $css = file_get_contents(__DIR__ . '/../Assets/css/kit-phone.css');
        $this->css = preg_replace('~/\*.*?\*/~s', '', $css);
    }

    public function testTabBarIsHiddenOutsideThePhoneQuery(): void
    {
        $desktop = preg_replace(self::PHONE_QUERY, '', $this->css);
        $this->assertRule('[data-slot="tab-bar"]', 'display:\s*none', $desktop);
        $this->assertDoesNotMatchRegularExpression(
            $this->rulePattern('[data-slot="tab-bar"]', 'display:(?!\s*none\s*;)[^;]+'),
            $desktop
        );
    }

    public function testPhoneTabBarIsFixedAndRespectsTheBottomInset(): void
    {
        $phone = $this->phoneRules();
        foreach ([
            'position:\s*fixed',
            'inset-inline:\s*0',
            'bottom:\s*0',
            'display:\s*grid',
            // Equal columns that still grow to fit a long label ("Dashboard" at 320px).
            'grid-template-columns:\s*repeat\(5,\s*minmax\(max-content,\s*1fr\)\)',
            'padding-bottom:\s*' . self::BOTTOM_INSET,
            '--tab-bar-h:\s*[^;]+',
        ] as $declaration) {
            $this->assertRule('[data-slot="tab-bar"]', $declaration, $phone);
        }
    }

    public function testPhoneTabsHaveTouchTargetsAndAnActiveColour(): void
    {
        $phone = $this->phoneRules();
        $this->assertRule('[data-slot="tab"]', 'min-height:\s*44px', $phone);
        $this->assertRule('[data-slot="tab"][aria-current="page"]', 'color:\s*var\(--primary,\s*[^;]+\)', $phone);
    }

    public function testBodyPaddingReservesTheTabBarAndBottomInset(): void
    {
        $this->assertRule(
            'body:has([data-slot="tab-bar"])',
            'padding-bottom:\s*calc\(var\(--tab-bar-h,\s*3\.5rem\)\s*\+\s*' . self::BOTTOM_INSET . '\)',
            $this->phoneRules()
        );
    }

    public function testSaveBarClearsTheTabBar(): void
    {
        $phone = $this->phoneRules();
        $selector = 'body:has([data-slot="tab-bar"]) [data-slot="save-bar"]';
        $offset = 'bottom:\s*calc\(var\(--tab-bar-h,\s*3\.5rem\)\s*\+\s*' . self::BOTTOM_INSET;
        $this->assertRule($selector, $offset . '\)', $phone);
        $this->assertRule(
            $selector . '[data-dirty]',
            $offset . '\s*\+\s*var\(--space-3,\s*\.75rem\)\)',
            $phone
        );
    }

    public function testPhoneSheetIsBottomAnchoredAndScrollable(): void
    {
        $phone = $this->phoneRules();
        foreach ([
            'inset-block-end:\s*0',
            'inset-inline:\s*0',
            'padding-bottom:\s*' . self::BOTTOM_INSET,
            'max-height:\s*80dvh',
            'overflow-y:\s*auto',
        ] as $declaration) {
            $this->assertRule('[data-slot="phone-sheet"]', $declaration, $phone);
        }
        $this->assertRule('[data-slot="phone-sheet"][hidden]', 'display:\s*none', $phone);
    }

    public function testPhoneDockHidesThePillAndFillsTheSafeViewport(): void
    {
        $css = file_get_contents(__DIR__ . '/../Assets/css/kit-float.css');
        preg_match_all(self::PHONE_QUERY, $css, $matches);
        $phone = implode("\n", $matches[1]);
        $this->assertRule('[data-slot="dock"]', 'display:\s*none', $phone);
        $panel = '[data-slot="dock-panel"]';
        $this->assertRule($panel, 'position:\s*fixed', $phone);
        $this->assertRule($panel, 'inset:\s*0', $phone);
        foreach (['top', 'right', 'bottom', 'left'] as $edge) {
            $this->assertRule($panel, 'padding(?:-' . $edge . ')?:[^;]*env\(safe-area-inset-' . $edge . ',\s*0px\)[^;]*', $phone);
        }
    }

    public function testPhoneRulesUseTokensForColours(): void
    {
        preg_match_all('~\{([^{}]*)\}~', $this->css, $rules);
        $this->assertDoesNotMatchRegularExpression('~#[0-9a-f]{3,8}\b|\brgba?\(~i', implode("\n", $rules[1]));
    }

    public function testBoardSnapsToPhoneWidthColumns(): void
    {
        $phone = $this->phoneRules();
        foreach ([
            'scroll-snap-type:\s*x mandatory',
            'max-height:\s*none',
            'overscroll-behavior-x:\s*contain',
        ] as $declaration) {
            $this->assertRule('#board-container', $declaration, $phone);
        }

        $column = '#board :is(th, td)[class*="board-column-"]';
        $this->assertRule($column, 'scroll-snap-align:\s*start', $phone);
        $this->assertRule(
            $column,
            'min-width:\s*' . preg_quote('calc(100vw - 2rem - env(safe-area-inset-left, 0px) - env(safe-area-inset-right, 0px))', '~'),
            $phone
        );
    }

    public function testColumnSwitcherIsHiddenOutsideThePhoneQuery(): void
    {
        $desktop = preg_replace(self::PHONE_QUERY, '', $this->css);
        $this->assertRule('[data-slot="column-switcher"]', 'display:\s*none', $desktop);
        $this->assertDoesNotMatchRegularExpression(
            $this->rulePattern('[data-slot="column-switcher"]', 'display:(?!\s*none\s*;)[^;]+'),
            $desktop
        );
    }

    public function testDashboardAndSearchListsStackOnPhones(): void
    {
        $scope = 'body:has([data-slot="tab-bar"] :is([data-tab="dashboard"], [data-tab="search"])[aria-current="page"])';
        $phone = $this->phoneRules();
        foreach ([
            '.table-list-row' => [
                'display:\s*flex',
                'flex-direction:\s*column',
                'gap:\s*var\(--space-1,\s*\.25rem\)',
            ],
            '.table-list-details' => ['display:\s*flex', 'flex-wrap:\s*wrap'],
            '.table-list-row a' => ['min-height:\s*44px', 'display:\s*inline-flex'],
            '.table-list-header' => ['display:\s*flex', 'flex-direction:\s*column'],
            '.page form .input-addon' => ['width:\s*100%'],
        ] as $selector => $declarations) {
            foreach ($declarations as $declaration) {
                $this->assertRule("$scope $selector", $declaration, $phone);
            }
        }
    }

    public function testDashboardAndSearchListSelectorsAreAbsentOutsideThePhoneQuery(): void
    {
        $desktop = preg_replace(self::PHONE_QUERY, '', $this->css);
        $this->assertDoesNotMatchRegularExpression(
            '~(?:\.table-list-(?:row|details|header)|\.page\s+form\s+\.input-addon)(?![\w-])~',
            $desktop
        );
    }

    public function testTaskSubtasksStackWithLabelsAndTouchTargets(): void
    {
        $phone = $this->phoneRules();
        $this->assertRule('table.subtasks-table tr', 'display:\s*grid', $phone);
        $this->assertRule('table.subtasks-table td[data-label]::before', 'content:\s*attr\(data-label\)', $phone);
        $this->assertRule('table.subtasks-table thead', 'clip-path:\s*inset\(50%\)', $phone);
        $this->assertRule('table.subtasks-table thead', 'position:\s*absolute', $phone);
        $this->assertTouchTarget(':is(.js-subtask-toggle-status, .subtask-table-td a, [data-slot="subtask-actions-trigger"])', $phone);
    }

    public function testTaskCommentsWrapAndHaveATouchMenu(): void
    {
        $phone = $this->phoneRules();
        foreach (['.comment', '.markdown pre'] as $selector) {
            $this->assertRule($selector, 'white-space:\s*pre-wrap', $phone);
            $this->assertRule($selector, 'overflow-wrap:\s*anywhere', $phone);
        }
        $this->assertTouchTarget('.comment-actions .dropdown-menu', $phone);
        $this->assertTouchTarget('.comment-actions .active-dropdown-menu', $phone);
    }

    public function testQuickCreateModalFillsTheSafeViewportAndStacksFields(): void
    {
        $phone = $this->phoneRules();
        $scope = ':where(body:has([data-slot="tab-bar"] [aria-current="page"]:not([data-tab="me"])), #modal-overlay:has(.task-form-container))';
        foreach ([
            'inset:\s*0',
            'width:\s*100%\s*!important',
            'max-width:\s*none',
            'height:\s*100dvh',
            'max-height:\s*none',
            'transform:\s*none',
            'box-sizing:\s*border-box',
            'padding:\s*env\(safe-area-inset-top,\s*0px\)\s+env\(safe-area-inset-right,\s*0px\)'
                . '\s+' . self::BOTTOM_INSET . '\s+env\(safe-area-inset-left,\s*0px\)',
        ] as $declaration) {
            $this->assertRule("$scope #modal-box", $declaration, $phone);
        }
        $this->assertRule("$scope #modal-box .form-column", 'width:\s*100%', $phone);
        $this->assertRule("$scope #modal-box .task-form-container", 'display:\s*block', $phone);
        $this->assertRule("$scope #modal-box :is(input, select, textarea)", 'font-size:\s*max\(16px,\s*1rem\)', $phone);
    }

    public function testSignInAndTwoFactorKeepCardGuttersInsideTheSafeArea(): void
    {
        $phone = $this->phoneRules();
        $stage = 'div.harbor-auth.stage';
        $gutter = 'var\(--space-3,\s*\.75rem\)';
        $this->assertRule(
            $stage,
            'padding:\s*env\(safe-area-inset-top,\s*0px\)'
                . '\s+calc\(' . $gutter . '\s*\+\s*env\(safe-area-inset-right,\s*0px\)\)'
                . '\s+' . self::BOTTOM_INSET
                . '\s+calc\(' . $gutter . '\s*\+\s*env\(safe-area-inset-left,\s*0px\)\)',
            $phone
        );
        $this->assertRule('.harbor-auth > .float.form-login', 'width:\s*100%', $phone);
        $this->assertRule('.harbor-auth > .float.form-login', 'max-width:\s*none', $phone);

        $desktop = preg_replace(self::PHONE_QUERY, '', $this->css);
        $this->assertDoesNotMatchRegularExpression('~\.harbor-auth\b~', $desktop);
    }

    public function testPhoneAuthStageUsesTheSharedHeightAndNeedsNoBodyReset(): void
    {
        $phone = $this->phoneRules();
        $this->assertDoesNotMatchRegularExpression($this->rulePattern('div.harbor-auth.stage', 'min-height:\s*[^;]+'), $phone);
        $this->assertDoesNotMatchRegularExpression($this->rulePattern('body:has(> .harbor-auth)', 'padding-bottom:\s*[^;]+'), $phone);
    }

    public function testPhoneAuthControlHeightExcludesCheckboxesAndRadios(): void
    {
        $phone = $this->phoneRules();
        $this->assertRule(':root .harbor-auth :is(input:not([type="checkbox"], [type="radio"]), button, .btn)', 'min-height:\s*44px', $phone);
        $this->assertDoesNotMatchRegularExpression($this->rulePattern(':root .harbor-auth :is(input, button, .btn)', 'min-height:\s*44px'), $phone);
    }

    public function testPhoneAuthInputFontSizeOverridesTheKitDefault(): void
    {
        $this->assertRule(':root .harbor-auth .form-login input', 'font-size:\s*max\(16px,\s*1rem\)', $this->phoneRules());
    }

    public function testPhoneAuthCheckboxLabelHasATouchTarget(): void
    {
        $phone = $this->phoneRules();
        foreach (['display:\s*flex', 'align-items:\s*center', 'min-height:\s*44px'] as $declaration) {
            $this->assertRule(':root .harbor-auth label:has(> input[type="checkbox"])', $declaration, $phone);
        }
    }

    public function testPhoneAuthLinksHaveTouchTargets(): void
    {
        $phone = $this->phoneRules();
        foreach (['display:\s*inline-flex', 'align-items:\s*center', 'min-height:\s*44px'] as $declaration) {
            $this->assertRule('.harbor-auth :is(.reset-password, .form-actions) a', $declaration, $phone);
        }
    }

    public function testSheetListsAreTouchRows(): void
    {
        $phone = $this->phoneRules();
        $this->assertRule('[data-slot="phone-sheet"] :is(ul, ol)', 'list-style:\s*none', $phone);
        foreach (['display:\s*flex', 'align-items:\s*center', 'min-height:\s*44px'] as $declaration) {
            $this->assertRule('[data-slot="phone-sheet"] li > :is(a, button)', $declaration, $phone);
        }
    }

    public function testDropdownMenuItemsAreTouchTargets(): void
    {
        $phone = $this->phoneRules();
        foreach (['display:\s*flex', 'align-items:\s*center', 'min-height:\s*44px'] as $declaration) {
            $this->assertRule('[role="menu"] [role="menuitem"]', $declaration, $phone);
        }
    }

    public function testProjectViewTabsScrollInOneRow(): void
    {
        // Plugins add view tabs (AgentChat, Chicane...), so on a phone the strip scrolls instead of widening the page.
        $phone = $this->phoneRules();
        foreach ([
            'display:\s*flex', 'flex-wrap:\s*nowrap', 'max-width:\s*100%', 'min-width:\s*0', 'overflow-x:\s*auto',
            'overscroll-behavior-x:\s*contain', 'scrollbar-width:\s*none', 'padding-block:\s*4px',
        ] as $declaration) {
            $this->assertRule(':root ul.views', $declaration, $phone);
        }
        $this->assertRule(':root ul.views::-webkit-scrollbar', 'display:\s*none', $phone);
        foreach (['flex:\s*0\s+0\s+auto', 'white-space:\s*nowrap'] as $declaration) {
            $this->assertRule(':root ul.views li', $declaration, $phone);
        }
        $this->assertRule(':root ul.views li a', 'min-height:\s*44px', $phone);
        $desktop = preg_replace(self::PHONE_QUERY, '', $this->css);
        $this->assertStringNotContainsString('ul.views', $desktop, 'The strip rules stay inside the phone query');
    }

    private function assertTouchTarget(string $selector, string $css): void
    {
        $this->assertRule($selector, 'min-height:\s*44px', $css);
        $this->assertRule($selector, 'min-width:\s*44px', $css);
    }

    private function phoneRules(): string
    {
        preg_match_all(self::PHONE_QUERY, $this->css, $matches);
        $this->assertNotEmpty($matches[1], 'Expected @media (max-width: 640px) rules');

        return implode("\n", $matches[1]);
    }

    private function assertRule(string $selector, string $declaration, string $css): void
    {
        $this->assertMatchesRegularExpression(
            $this->rulePattern($selector, $declaration),
            $css,
            "Expected $declaration in $selector"
        );
    }

    private function rulePattern(string $selector, string $declaration): string
    {
        return '~(?:^|[{},])\s*' . preg_quote($selector, '~') . '\s*(?:,[^{}]*)?\{'
            . '(?:[^{}]*;)?\s*' . $declaration . '\s*;~';
    }
}
