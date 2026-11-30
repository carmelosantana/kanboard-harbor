<?php

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Harbor\Theme\PresetRegistry;
use Kanboard\Plugin\Harbor\Theme\ThemeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PresetRegistryTest extends TestCase
{
    public function testHookAddsPresetsAndRefusesToOverrideABuiltIn(): void
    {
        $hook = new Hook();
        $retro = self::descriptor();
        $replacement = ['id' => 'shadcn', 'label' => 'Custom Shadcn'] + $retro;
        $hook->on('harbor:presets', static fn () => $retro);
        $hook->on('harbor:presets', static fn () => [$replacement]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $presets = PresetRegistry::fromHook($hook, $logger)->all();

        $this->assertSame(['newburgh', 'shadcn', 'retro'], array_keys($presets));
        $this->assertSame('Newburgh', $presets['newburgh']['label']);
        $this->assertNull($presets['newburgh']['stylesheet']);
        $this->assertSame('Shadcn', $presets['shadcn']['label']);
        $this->assertSame($retro, $presets['retro']);
    }

    /** @dataProvider allowedBackgrounds */
    public function testAllowedColorBackgroundsAreAccepted(string $background): void
    {
        $hook = new Hook();
        $descriptor = self::descriptor();
        $descriptor['background']['light'] = $background;
        $hook->on('harbor:presets', static fn () => $descriptor);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $presets = PresetRegistry::fromHook($hook, $logger)->all();

        $this->assertSame($background, $presets['retro']['background']['light']);
    }

    public static function allowedBackgrounds(): iterable
    {
        yield 'short hex' => ['#abc'];
        yield 'short hex with alpha' => ['#abcd'];
        yield 'long hex' => ['#abcdef'];
        yield 'long hex with alpha' => ['#abcdef12'];
        yield 'rgb' => ['rgb(0 0 0 / 50%)'];
        yield 'rgba' => ['rgba(0, 0, 0, .5)'];
        yield 'hsl' => ['hsl(30 25% 97%)'];
        yield 'hsla' => ['hsla(30, 25%, 97%, .5)'];
        yield 'oklch' => ['oklch(.145 0 0)'];
        yield 'oklab' => ['oklab(.1 .2 -.3)'];
        yield 'lab' => ['lab(50% 0 0)'];
        yield 'lch' => ['lch(50% 30 40)'];
        yield 'color' => ['color(display-p3 1 0 0 / 50%)'];
    }

    public function testBuiltInPresetBackgroundsSatisfyHookValidation(): void
    {
        $newburgh = ['id' => 'newburgh-copy', 'label' => 'Newburgh copy'] + self::descriptor();
        $newburgh['background'] = ['light' => 'hsl(30 25% 97%)', 'dark' => 'hsl(210 50% 6%)'];
        $shadcn = ['id' => 'shadcn-copy', 'label' => 'Shadcn copy'] + self::descriptor();
        $shadcn['background'] = ['light' => 'oklch(1 0 0)', 'dark' => 'oklch(.145 0 0)'];
        $hook = new Hook();
        $hook->on('harbor:presets', static fn () => [$newburgh, $shadcn]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $presets = PresetRegistry::fromHook($hook, $logger)->all();

        $this->assertSame($newburgh['background'], $presets['newburgh-copy']['background']);
        $this->assertSame($shadcn['background'], $presets['shadcn-copy']['background']);
    }

    public function testThemeColorsFallBackAsAPairWhenOnlyOneBackgroundIsSixDigitHex(): void
    {
        $hook = new Hook();
        $descriptor = self::descriptor();
        $descriptor['background']['dark'] = '#16150fff';
        $hook->on('harbor:presets', static fn () => $descriptor);
        $registry = PresetRegistry::fromHook($hook);

        $this->assertSame($descriptor, $registry->resolve('retro'));
        $this->assertSame($registry->themeColors('newburgh'), $registry->themeColors('retro'));
    }

    public function testThrowingListenerIsLoggedAndDoesNotStopPresetResolution(): void
    {
        $hook = new Hook();
        $hook->on('harbor:presets', static fn () => throw new Error('Preset provider failed'));
        $hook->on('harbor:presets', static fn () => self::descriptor());
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with('Harbor skipped a harbor:presets listener.');

        $resolver = new ThemeResolver(PresetRegistry::fromHook($hook, $logger));
        $theme = $resolver->resolve('light', true, 'dark', 'retro');

        $this->assertSame('theme-light preset-retro', $theme['classes']);
        $this->assertSame('#f3efe2', $theme['background']);
    }

    public function testEmptyListenerResultsAreIgnoredWithoutLogging(): void
    {
        $hook = new Hook();
        $hook->on('harbor:presets', static fn () => []);
        $hook->on('harbor:presets', static fn () => null);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $this->assertSame((new PresetRegistry())->all(), PresetRegistry::fromHook($hook, $logger)->all());
    }

    public function testRegistryStoresOnlyKnownFieldsAndAcceptsLabelLengthBoundaries(): void
    {
        $hook = new Hook();
        $short = ['id' => 'short-label', 'label' => 'R'] + self::descriptor();
        $long = ['id' => 'long-label', 'label' => str_repeat('é', 64)] + self::descriptor();
        $extended = $long + ['extra' => 'ignored'];
        $extended['background']['extra'] = 'ignored';
        $hook->on('harbor:presets', static fn () => [$short, $extended]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $presets = PresetRegistry::fromHook($hook, $logger)->all();

        $this->assertSame($short, $presets['short-label']);
        $this->assertSame($long, $presets['long-label']);
    }

    /** @dataProvider invalidFields */
    public function testInvalidDescriptorsAreLoggedAndSkipped(array $fields): void
    {
        $hook = new Hook();
        $hook->on('harbor:presets', static fn () => $fields + self::descriptor());
        $other = ['id' => 'other'] + self::descriptor();
        $hook->on('harbor:presets', static fn () => $other);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $presets = PresetRegistry::fromHook($hook, $logger)->all();

        $this->assertSame(['newburgh', 'shadcn', 'other'], array_keys($presets));
        $this->assertSame($other, $presets['other']);
    }

    public static function invalidFields(): iterable
    {
        yield 'uppercase id' => [['id' => 'Retro']];
        yield 'short id' => [['id' => 'r']];
        yield 'long id' => [['id' => str_repeat('r', 33)]];
        yield 'id with newline' => [['id' => "retro\n"]];
        yield 'non-string label' => [['label' => 123]];
        yield 'empty label' => [['label' => '']];
        yield 'long label' => [['label' => str_repeat('é', 65)]];
        yield 'remote stylesheet' => [['stylesheet' => 'https://example.test/plugins/Retro/retro.css']];
        yield 'absolute stylesheet' => [['stylesheet' => '/plugins/Retro/retro.css']];
        yield 'path traversal' => [['stylesheet' => 'plugins/Retro/../Harbor/retro.css']];
        yield 'non-CSS stylesheet' => [['stylesheet' => 'plugins/Retro/retro.js']];
        yield 'semicolon in light background' => [['background' => ['light' => 'red;', 'dark' => '#16150f']]];
        yield 'less-than in dark background' => [['background' => ['light' => '#f3efe2', 'dark' => 'red<']]];
        yield 'brace in dark background' => [['background' => ['light' => '#f3efe2', 'dark' => 'red}']]];
        yield 'missing dark background' => [['background' => ['light' => '#f3efe2']]];
        yield 'URL in light background' => [['background' => ['light' => 'url(https://example.test/a.png)', 'dark' => '#16150f']]];
        yield 'mixed-case URL in dark background' => [['background' => ['light' => '#f3efe2', 'dark' => 'UrL(https://example.test/b.png)']]];
        yield 'escaped URL function' => [['background' => ['light' => '\\75rl(https://example.test/a.png)', 'dark' => '#16150f']]];
        yield 'image set' => [['background' => ['light' => 'image-set("a.png" 1x)', 'dark' => '#16150f']]];
        yield 'quote' => [['background' => ['light' => 'rgb("0" 0 0)', 'dark' => '#16150f']]];
        yield 'backslash' => [['background' => ['light' => 'rgb(0 0 \\0)', 'dark' => '#16150f']]];
    }

    private static function descriptor(): array
    {
        return [
            'id' => 'retro',
            'label' => 'Retro',
            'background' => ['light' => '#f3efe2', 'dark' => '#16150f'],
            'stylesheet' => 'plugins/Retro/Assets/css/retro.css',
        ];
    }
}
