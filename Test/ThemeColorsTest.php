<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Harbor\Plugin;
use Kanboard\Plugin\Harbor\Test\Support\Contrast;
use Kanboard\Plugin\Harbor\Theme\PresetRegistry;
use KanboardTests\units\Base;

class ThemeColorsTest extends Base
{
    private const NEWBURGH = ['light' => '#f9f7f5', 'dark' => '#080f17'];
    private const SHADCN = ['light' => '#ffffff', 'dark' => '#0a0a0a'];

    public function testBuiltInMapMatchesTokensCss(): void
    {
        $registry = new PresetRegistry();
        $backgrounds = $this->tokenBackgrounds();

        foreach (['newburgh' => self::NEWBURGH, 'shadcn' => self::SHADCN] as $id => $expected) {
            $hex = array_map(Contrast::hex(...), $backgrounds[$id]);
            $this->assertSame($expected, $hex, $id);
            $this->assertSame($hex, $registry->themeColors($id), $id);
        }
    }

    public function testRegistryBackgroundsStillMatchTokensCss(): void
    {
        $registry = new PresetRegistry();

        foreach ($this->tokenBackgrounds() as $id => $backgrounds) {
            $this->assertSame($backgrounds, $registry->resolve($id)['background'], $id);
        }
    }

    public function testPluginPresetHexBackgroundIsLowercased(): void
    {
        $hook = new Hook();
        $hook->on('harbor:presets', static fn () => self::descriptor(['light' => '#F3EFE2', 'dark' => '#16150F']));

        $this->assertSame(
            ['light' => '#f3efe2', 'dark' => '#16150f'],
            PresetRegistry::fromHook($hook)->themeColors('retro')
        );
    }

    public function testNonHexPluginPresetFallsBackToTheDefaultPair(): void
    {
        $hook = new Hook();
        $hook->on('harbor:presets', static fn () => self::descriptor([
            'light' => 'oklch(.5 .1 30)', 'dark' => 'oklch(.5 .1 30)',
        ]));
        $registry = PresetRegistry::fromHook($hook);

        $this->assertArrayHasKey('retro', $registry->all());
        $this->assertSame(self::NEWBURGH, $registry->themeColors('unknown'));
        $this->assertSame(self::NEWBURGH, $registry->themeColors('retro'));
    }

    public function testColorsFollowTheConfiguredPresetAndAreHexForEveryPreset(): void
    {
        $this->container['hook']->on('harbor:presets', static fn () => self::descriptor([
            'light' => '#F3EFE2', 'dark' => '#16150F',
        ]));
        (new Plugin($this->container))->initialize();
        $config = $this->container['configModel'];
        $this->assertTrue($config->save(['harbor_preset' => 'shadcn']));
        $theme = $this->container['harborTheme'];
        $registry = $this->container['harborPresetRegistry'];
        $this->assertSame(self::SHADCN, $theme->colors());

        foreach (array_keys($registry->all()) as $id) {
            $this->assertTrue($config->save(['harbor_preset' => $id]));
            $colors = $theme->colors();
            $this->assertSame($registry->themeColors($id), $colors, $id);
            $this->assertMatchesRegularExpression('~\A#[0-9a-f]{6}\z~', $colors['light'], $id);
            $this->assertMatchesRegularExpression('~\A#[0-9a-f]{6}\z~', $colors['dark'], $id);
        }
    }

    public function testHelperReturnsTheServicePair(): void
    {
        (new Plugin($this->container))->initialize();
        $theme = $this->container['harborTheme'];
        $this->assertSame(self::NEWBURGH, $theme->colors());
        $this->assertTrue($this->container['configModel']->save(['harbor_preset' => 'shadcn']));
        $this->assertSame($theme->colors(), $this->container['helper']->harbor->themeColors());
    }

    private function tokenBackgrounds(): array
    {
        $css = file_get_contents(__DIR__ . '/../Assets/css/tokens.css');
        $this->assertSame(1, preg_match('~/\* critical:start \*/(.*?)/\* critical:end \*/~s', $css, $region));

        $backgrounds = [];
        $selectors = [
            'newburgh' => ['light' => 'html.theme-light', 'dark' => ':root'],
            'shadcn' => ['light' => 'html.preset-shadcn.theme-light', 'dark' => 'html.preset-shadcn'],
        ];
        foreach ($selectors as $id => $variants) {
            foreach ($variants as $mode => $selector) {
                $rule = '~^\h*' . preg_quote($selector, '~') . '\s*\{[^}]*?--background:\s*([^;]+);~m';
                $this->assertSame(1, preg_match($rule, $region[1], $match), $selector);
                $backgrounds[$id][$mode] = trim($match[1]);
            }
        }
        return $backgrounds;
    }

    private static function descriptor(array $background): array
    {
        return [
            'id' => 'retro',
            'label' => 'Retro',
            'background' => $background,
            'stylesheet' => 'plugins/Retro/Assets/css/retro.css',
        ];
    }
}
