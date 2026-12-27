<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Harbor\Assets\ModuleLoader;
use Kanboard\Plugin\Harbor\Dash\Scale;
use Kanboard\Plugin\Harbor\Helper\DashHelper;
use KanboardTests\units\Base;

/** The dash kit: the analytics look Footfall introduced, for any plugin that has numbers to show. */
class DashKitTest extends Base
{
    private const DASH_GZIP_BUDGET = 7_000;

    public function testTicksReachTheMaximumInRoundSteps(): void
    {
        $this->assertSame(['max' => 800, 'ticks' => [0, 200, 400, 600, 800]], Scale::ticks(610));
        $this->assertSame(['max' => 1, 'ticks' => [0, 1]], Scale::ticks(0));
        $this->assertSame([0, 2.5, 5, 7.5, 10], Scale::ticks(9)['ticks']);
    }

    /** @dataProvider lines */
    public function testLineSpansTheSeriesAndBreaksOnGaps(string $expected, array $values, int $from = 0, ?int $to = null): void
    {
        $this->assertSame($expected, Scale::line($values, 100, 100, 10, $from, $to));
    }

    public static function lines(): array
    {
        return [
            'whole series' => ['M0,100L50,50L100,0', [0, 5, 10]],
            'one point draws across' => ['M0,50L100,50', [5]],
            'a lone point between gaps stays visible' => ['M50,50L50,50', [null, 5, null]],
            'a gap breaks the line' => ['M0,100L25,50M75,50L100,0', [0, 5, null, 5, 10]],
            'part of a series' => ['M50,50L100,0', [0, 5, 10], 1, 2],
            'nothing' => ['', []],
            'only gaps' => ['', [null, null]],
        ];
    }

    public function testAreaIsClosedForEachStretchSoAGapIsNeverFilled(): void
    {
        $this->assertSame('M0,100L25,50L25,100L0,100ZM75,50L100,0L100,100L75,100Z', Scale::area([0, 5, null, 5, 10], 100, 100, 10));
        $this->assertSame('', Scale::area([null, 5, null], 100, 100, 10), 'a lone point has no area');
    }

    /** @dataProvider changes */
    public function testChangesSayDirectionInWordsOrSigns(string $text, string $tone, int|float|null $now, int|float|null $before, bool $lowerIsBetter = false): void
    {
        $delta = Scale::delta($now, $before);
        $this->assertSame($text, Scale::deltaText($delta));
        $this->assertSame($tone, Scale::tone($delta['dir'], $lowerIsBetter));
    }

    public static function changes(): array
    {
        return [
            'up' => ['+22%', 'good', 12755, 10439],
            'down' => ['−5%', 'bad', 95, 100],
            'down is good for response time' => ['−5%', 'good', 95, 100, true],
            'level' => ['0%', 'flat', 5, 5],
            'new' => ['new', 'good', 7, 0],
            'unknown' => ['–', 'flat', 7, null],
        ];
    }

    public function testChartReadsAsAPictureATableAndASentence(): void
    {
        $html = $this->dash()->chart([
            'name' => 'Response time',
            'labels' => ['14:00', '14:15', '14:30', '14:45'],
            'values' => [180, 220, null, 200],
            'format' => static fn (int|float $v): string => $v . ' ms',
        ]);
        $xpath = $this->xpath($html);

        $this->assertSame('Response time, 14:00 to 14:45. Highest 220 ms, lowest 180 ms. Arrow keys read each point.',
            $xpath->evaluate('string(//*[@class="kd-plot"]/@aria-label)'));
        $this->assertSame(['180 ms', '220 ms', '–', '200 ms'], array_map(
            static fn (DOMNode $cell): string => $cell->textContent,
            iterator_to_array($xpath->query('//table//td'))
        ));
        $this->assertSame([60.0, 73.3, null, 66.7], array_map(
            static fn (int|float|null $y): ?float => $y === null ? null : (float) $y,
            json_decode($xpath->evaluate('string(//*[@class="kd-plot"]/@data-chart)'), true)['y']
        ));
    }

    public function testChartDrawsComparisonMarksBandsAndAFillingLastPoint(): void
    {
        $xpath = $this->xpath($this->dash()->chart([
            'name' => 'Visitors',
            'labels' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
            'values' => [10, 20, 30, 40, 5],
            'compare' => ['name' => 'Last week', 'values' => [8, 25, 30, 20, 40]],
            'partial' => 'Today, still filling',
            'marks' => [['at' => 1, 'text' => 'Deploy #311']],
            'bands' => [['from' => 2, 'to' => 3, 'text' => 'Down 14 min']],
            'caption' => 'Per day, UTC',
        ]));

        $this->assertSame(1, $xpath->query('//*[@class="kd-old"]')->length);
        $this->assertSame(1, $xpath->query('//*[@class="kd-cur part"]')->length);
        $this->assertSame('left:25%', $xpath->evaluate('string(//*[@class="kd-flag"]/@style)'));
        $this->assertSame('left:50%;width:25%', $xpath->evaluate('string(//*[@class="kd-band"]/@style)'));
        $this->assertSame(['1Tue · Deploy #311', 'Wed to Thu · Down 14 min'], array_map(
            static fn (DOMNode $item): string => trim($item->textContent),
            iterator_to_array($xpath->query('//ol[@class="kd-anns"]/li'))
        ), 'marks and bands are written out, not only drawn');
        $this->assertSame('Fri (partial)', $xpath->evaluate('string(//tbody/tr[last()]/th)'));
        $this->assertSame('–', $xpath->evaluate('string(//tbody/tr[last()]/td[last()])'), 'a filling point claims no change');
        $this->assertStringContainsString('Per day, UTC', $xpath->evaluate('string(//figcaption)'));
    }

    public function testStepsHoldAValueUntilItChangesAndBreakOnGaps(): void
    {
        $this->assertSame('M0,50H25H50V25H75', Scale::steps([1, 1, 1.5, 1.5, null], 100, 100, 2));
        $this->assertSame('M0,50h0M50,0H75H100', Scale::steps([1, null, 2, 2, 2], 100, 100, 2));
        $this->assertSame('M0,50L100,50', Scale::steps([1], 100, 100, 2));
        $this->assertSame('', Scale::steps([null, null], 100, 100, 2));
    }

    public function testAFittedAxisLeavesRoomAndNeverPassesZero(): void
    {
        $this->assertSame(['min' => 300, 'max' => 425, 'ticks' => [300, 325, 350, 375, 400, 425]], Scale::ticksRange(319, 400));
        $this->assertSame(0, Scale::ticksRange(1, 1)['min']);
        $flat = Scale::ticksRange(8999, 8999);
        $this->assertTrue($flat['min'] < 8999 && $flat['max'] > 8999);
    }

    public function testAPriceChartStepsFitsItsAxisAndDrawsATarget(): void
    {
        $html = $this->dash()->chart(['name' => 'Price', 'labels' => ['Mon', 'Tue', 'Wed'], 'values' => [400, 400, 319], 'shape' => 'steps', 'scale' => 'fit',
            'lines' => [['value' => 330, 'text' => 'My <target>']], 'format' => static fn (int|float $v): string => '$' . $v]);

        $this->assertMatchesRegularExpression('/class="kd-cur" d="M0,[\d.]+H500H1000V[\d.]+"/', $html);
        $this->assertStringContainsString('class="kd-goal"', $html);
        $this->assertStringContainsString('My &lt;target&gt;', $html);
        $this->assertStringContainsString('The axis starts at $300', $html);
        $this->assertStringNotContainsString('kd-area', $html, 'the height of an area means nothing when the axis does not start at zero');
        $this->assertStringContainsString('<td>$319</td>', $html);
    }

    public function testASmallLineCanFitAndStep(): void
    {
        $this->assertStringContainsString('d="M0,18H50V2H100"', $this->dash()->spark([5, 6, 6], ['shape' => 'steps', 'scale' => 'fit']));
        $this->assertStringContainsString('d="M0,10H100"', $this->dash()->spark([5, 5], ['shape' => 'steps', 'scale' => 'fit']));
    }

    /** @dataProvider emptySeries */
    public function testChartWithNothingToDrawSaysSo(array $labels, array $values): void
    {
        $html = $this->dash()->chart(['name' => 'Response time', 'labels' => $labels, 'values' => $values, 'empty' => 'Not checked yet.']);
        $this->assertSame('<p class="kd-none">Not checked yet.</p>', $html);
    }

    public static function emptySeries(): array
    {
        return ['no points' => [[], []], 'only gaps' => [['14:00', '14:15'], [null, null]]];
    }

    public function testMarksOutsideTheChartAreLeftOutAndBandsAreTrimmed(): void
    {
        $xpath = $this->xpath($this->dash()->chart([
            'name' => 'Visitors', 'labels' => ['a', 'b', 'c'], 'values' => [1, 2, 3],
            'marks' => [['at' => 9, 'text' => 'later'], ['at' => -1, 'text' => 'earlier']],
            'bands' => [['from' => -4, 'to' => 1, 'text' => 'began before'], ['from' => 5, 'to' => 6, 'text' => 'later']],
        ]));
        $this->assertSame(0, $xpath->query('//*[@class="kd-flag"]')->length);
        $this->assertSame(1, $xpath->query('//*[@class="kd-band"]')->length);
        $this->assertSame('left:0%;width:50%', $xpath->evaluate('string(//*[@class="kd-band"]/@style)'));
    }

    public function testEveryTextIsEscapedOnce(): void
    {
        $evil = '<img src=x onerror=alert(1)>&"\'';
        $dash = $this->dash();
        $chart = $dash->chart(['name' => $evil, 'labels' => [$evil, 'b'], 'values' => [1, 2], 'compare' => ['name' => $evil, 'values' => [1, 2]],
            'marks' => [['at' => 0, 'text' => $evil]], 'bands' => [['from' => 0, 'to' => 1, 'text' => $evil]], 'caption' => $evil, 'partial' => $evil,
            'format' => static fn (): string => $evil]);
        $share = $dash->share([['label' => $evil, 'value' => 3], ['label' => 'b', 'value' => 1]], $evil);
        foreach ([$chart, $share, $dash->badge($evil, 'good'), $dash->kpi($evil, $evil, $evil)] as $html) {
            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringNotContainsString('&amp;lt;', $html);
            $this->assertStringContainsString('&lt;img', $html);
        }
        $this->assertStringContainsString('aria-label="', $share);
    }

    public function testAnUnknownToneNeverReachesTheMarkup(): void
    {
        $this->assertSame('<span class="kd-d">x</span>', $this->dash()->badge('x', '" onclick="'));
    }

    public function testShareBarNamesEveryPart(): void
    {
        $xpath = $this->xpath($this->dash()->share([['label' => 'Desktop', 'value' => 3], ['label' => 'Mobile', 'value' => 1]], 'Devices'));
        $this->assertSame('Devices: Desktop 75%, Mobile 25%', $xpath->evaluate('string(//*[@role="img"]/@aria-label)'));
        $this->assertSame('', $this->dash()->share([], 'Devices'));
    }

    public function testModuleLoadsOnlyWhereItIsAskedForAndStaysSmall(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (string $controller): array => $controller === 'LookoutController' ? ['dash'] : []);
        $loader = new ModuleLoader($hook, $this->container['logger']);
        $loader->register('TaskViewController', null);
        $this->assertSame([], $hook->getListeners('template:layout:css'));
        $loader->register('LookoutController', 'Lookout');
        $this->assertSame(['plugins/Harbor/Assets/css/kit-dash.css'], array_column($hook->getListeners('template:layout:css'), 'template'));
        $this->assertSame(['plugins/Harbor/Assets/js/kit-dash.js'], array_column($hook->getListeners('template:layout:js'), 'template'));

        $bytes = strlen(gzencode($this->asset('css/kit-dash.css'), 9)) + strlen(gzencode($this->asset('js/kit-dash.js'), 9));
        $this->assertLessThanOrEqual(self::DASH_GZIP_BUDGET, $bytes);
    }

    public function testTheAxisMarginGrowsWithItsLabels(): void
    {
        $chart = ['name' => 'Response', 'labels' => ['10:00', '10:01'], 'values' => [120, 220]];
        $dash = $this->dash();

        $this->assertStringContainsString('--gutter:42px', $dash->chart($chart));
        $this->assertStringContainsString('--gutter:54px', $dash->chart($chart + ['axis' => static fn (int|float $v): string => $v . ' ms']));
    }

    public function testStylesUseTokensWithFallbacksAndNameNoPlugin(): void
    {
        $css = preg_replace('~/\*.*?\*/~s', '', $this->asset('css/kit-dash.css'));
        preg_match_all('/var\((--(?!kd-)[a-z0-9-]{2,})\)/', $css, $bare);
        $this->assertSame([], array_values(array_unique($bare[1])), 'tokens without a fallback');
        $this->assertDoesNotMatchRegularExpression('/ff-|footfall/i', $css);
        preg_match_all('/[.]([a-z][a-z0-9-]*)/i', preg_replace('/\{[^{}]*\}/', '{}', $css), $classes);
        $states = ['good', 'bad', 'ok', 'poor', 'old', 'part', 'goal', 'end', 'on', 'ev'];
        $this->assertSame([], array_values(array_filter(array_unique($classes[1]),
            static fn (string $c): bool => $c !== 'kd' && !str_starts_with($c, 'kd-') && !in_array($c, $states, true) && !is_numeric($c))));
    }

    private function dash(): DashHelper
    {
        return new DashHelper($this->container);
    }

    private function asset(string $path): string
    {
        return (string) file_get_contents(__DIR__ . '/../Assets/' . $path);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    }
}
