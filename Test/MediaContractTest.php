<?php

require_once 'tests/units/Base.php';

use KanboardTests\units\Base;

/**
 * Pins kit-media.css to the frozen media markup contract that plugins write
 * in their own templates (grid or strip, card, hero) and the shared pager in kit.css.
 */
class MediaContractTest extends Base
{
    private const CONTRACT = [
        'media-grid', 'media-card', 'media-card-link', 'media-card-art', 'media-card-title',
        'media-card-meta', 'media-card-action', 'media-hero-art', 'media-hero-body',
    ];
    private const SHARED = ['stage', 'pill', 'float'];

    private const GRID = '[data-slot="media-grid"]';
    private const STRIP = '[data-slot="media-grid"][data-layout="strip"]';
    private const CARD = '[data-slot="media-card"]';
    private const ART = '[data-slot="media-card-art"]';
    private const HERO = '[data-slot="stage"][data-kind="hero"]';

    private string $css;

    /** @var list<array{media: ?string, selectors: list<string>, declarations: array<string, string>}> */
    private array $rules = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->css = preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(__DIR__ . '/../Assets/css/kit-media.css'));
        $rest = preg_replace_callback('/@media\s*([^{]+)\{((?:[^{}]*\{[^{}]*\})*)\s*\}/', function (array $m): string {
            $this->parse($m[2], trim($m[1]));
            return '';
        }, $this->css);
        $this->parse($rest, null);
    }

    public function testStylesEveryContractSlotAndNoOtherSlot(): void
    {
        $selectors = implode("\n", array_merge(...array_column($this->rules, 'selectors')));
        foreach (self::CONTRACT as $slot) {
            $this->assertStringContainsString('[data-slot="' . $slot . '"]', $selectors, $slot);
        }
        foreach (['[data-layout="strip"]', '[data-ratio="square"]', '[data-ratio="poster"]', '[data-kind="hero"]'] as $value) {
            $this->assertStringContainsString($value, $selectors, $value);
        }
        // data-layout="grid" is the default layout: the bare media-grid rule draws it.
        $this->assertArrayHasKey('grid-template-columns', $this->rule(self::GRID));

        preg_match_all('/\[data-slot="([^"]+)"\]/', $this->css, $slots);
        $this->assertSame([], array_values(array_diff(array_unique($slots[1]), self::CONTRACT, self::SHARED)));
    }

    public function testGridFillsColumnsThatFitAPhone(): void
    {
        $grid = $this->rule(self::GRID);
        $this->assertSame('grid', $grid['display'] ?? null);
        $this->assertSame('repeat(auto-fill, minmax(min(100%, 8.5rem), 1fr))', $grid['grid-template-columns'] ?? null);
    }

    public function testStripScrollsInsideItselfWithSnap(): void
    {
        $strip = $this->rule(self::STRIP);
        $this->assertSame('auto', $strip['overflow-x'] ?? null);
        $this->assertArrayHasKey('scroll-snap-type', $strip);
        $this->assertArrayHasKey('scroll-snap-align', $this->rule(self::STRIP . ' > ' . self::CARD));
    }

    public function testStripDoesNotWidenAnUnboundedParent(): void
    {
        $this->assertSame('inline-size', $this->rule(self::STRIP)['contain'] ?? null);
    }

    public function testCardLinkShowsTheFocusRing(): void
    {
        $this->assertStringStartsWith('2px solid var(--ring,', $this->rule('[data-slot="media-card-link"]:focus-visible')['outline'] ?? '');
    }

    public function testGapAndCardPaddingFollowDensity(): void
    {
        $this->assertStringContainsString('* var(--density, 1)', $this->rule(self::GRID)['gap'] ?? '');
        $this->assertStringContainsString('* var(--density, 1)', $this->rule(self::CARD)['padding'] ?? '');
    }

    public function testArtRatiosAndPlaceholder(): void
    {
        $this->assertSame('2 / 3', $this->rule(self::CARD . '[data-ratio="poster"] ' . self::ART)['aspect-ratio'] ?? null);
        $this->assertSame('1', $this->rule(self::CARD . '[data-ratio="square"] ' . self::ART)['aspect-ratio'] ?? null);
        // On the base rule: a PHP template leaves whitespace in an empty span, which :empty misses.
        $this->assertMatchesRegularExpression('/^var\(--muted,/', $this->rule(self::ART)['background'] ?? '');
    }

    public function testStageMediaFillsTheWidth(): void
    {
        $this->assertSame('100%', $this->rule('[data-slot="stage"] :is(video, audio)')['width'] ?? null);
    }

    public function testHeroArtSitsBehindAScrimmedBody(): void
    {
        $hero = $this->rule(self::HERO);
        $art = $this->rule(self::HERO . ' > [data-slot="media-hero-art"]');
        $body = $this->rule(self::HERO . ' > [data-slot="media-hero-body"]');

        $this->assertSame('30rem', $hero['min-height'] ?? null);
        $this->assertSame('absolute', $art['position'] ?? null);
        $this->assertSame('cover', $art['object-fit'] ?? null);
        $this->assertSame('relative', $body['position'] ?? null);
        $this->assertLessThan((int) ($body['z-index'] ?? 0), (int) ($art['z-index'] ?? 0));
        $this->assertStringContainsString('var(--background,', $body['background'] ?? '');

        $phone = $this->rule(self::HERO, '(max-width: 480px)')['min-height'] ?? '';
        $this->assertMatchesRegularExpression('/^\d+(?:\.\d+)?rem$/', $phone);
        $this->assertLessThan(30, (float) $phone);
    }

    public function testPagerWrapsWithTheRangeAndLinksApart(): void
    {
        $css = file_get_contents(__DIR__ . '/../Assets/css/kit.css');
        $this->rules = [];
        $this->parse(preg_replace('~/\*.*?\*/~s', '', $css), null);
        $pager = $this->rule('[data-slot="pager"]');
        $this->assertSame('flex', $pager['display'] ?? null);
        $this->assertSame('wrap', $pager['flex-wrap'] ?? null);
        $this->assertSame('space-between', $pager['justify-content'] ?? null);
    }

    public function testMediaStylesUseTheSharedPager(): void
    {
        $this->assertStringNotContainsString('[data-slot="pager"]', $this->css);
    }

    public function testCardHoverOnlyLiftsTheShadowAndMotionResets(): void
    {
        $this->assertSame(['box-shadow'], array_keys($this->rule(self::CARD . ':hover')));
        $this->assertDoesNotMatchRegularExpression('/\btransform\s*:/', $this->css);

        foreach ($this->rules as $rule) {
            if ($rule['media'] === null && isset($rule['declarations']['transition'])) {
                foreach ($rule['selectors'] as $selector) {
                    $this->assertSame('none', $this->rule($selector, '(prefers-reduced-motion: reduce)')['transition'] ?? null, $selector);
                }
            }
        }
        $this->assertArrayHasKey('transition', $this->rule(self::CARD));
    }

    public function testNoBareColourLiterals(): void
    {
        $css = $this->css;
        do {
            $css = preg_replace('/var\(\s*--[\w-]+\s*,(?:[^()]|\([^()]*\))*\)/', 'var()', $css, -1, $count);
        } while ($count > 0);

        $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch|oklab|lab|lch)\(|\b(?:black|white)\b/i', $css);
    }

    /** @return array<string, string> */
    private function rule(string $selector, ?string $media = null): array
    {
        $declarations = [];
        foreach ($this->rules as $rule) {
            if ($rule['media'] === $media && in_array($selector, $rule['selectors'], true)) {
                $declarations = array_merge($declarations, $rule['declarations']);
            }
        }

        return $declarations;
    }

    private function parse(string $css, ?string $media): void
    {
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $selectorList, $body]) {
            $declarations = [];
            foreach (explode(';', $body) as $declaration) {
                if (str_contains($declaration, ':')) {
                    [$property, $value] = explode(':', $declaration, 2);
                    $declarations[trim($property)] = trim(preg_replace('/\s+/', ' ', $value));
                }
            }
            $this->rules[] = ['media' => $media, 'selectors' => $this->split($selectorList), 'declarations' => $declarations];
        }
    }

    /** @return list<string> Selectors split on top-level commas only. */
    private function split(string $list): array
    {
        $selectors = [];
        $depth = 0;
        $current = '';
        foreach (str_split(trim($list)) as $char) {
            $depth += $char === '(' ? 1 : ($char === ')' ? -1 : 0);
            if ($char === ',' && $depth === 0) {
                $selectors[] = trim(preg_replace('/\s+/', ' ', $current));
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $selectors[] = trim(preg_replace('/\s+/', ' ', $current));

        return $selectors;
    }
}
