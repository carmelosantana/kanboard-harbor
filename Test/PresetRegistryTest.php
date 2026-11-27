<?php

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Harbor\Theme\PresetRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PresetRegistryTest extends TestCase
{
    public function testHookAddsPresetsAndCanOverrideABuiltIn(): void
    {
        $hook = new Hook();
        $retro = self::descriptor();
        $replacement = ['id' => 'shadcn', 'label' => 'Custom Shadcn'] + $retro;
        $hook->on('harbor:presets', static fn () => $retro);
        $hook->on('harbor:presets', static fn () => [$replacement]);

        $presets = PresetRegistry::fromHook($hook)->all();

        $this->assertSame(['newburgh', 'shadcn', 'retro'], array_keys($presets));
        $this->assertSame('Newburgh', $presets['newburgh']['label']);
        $this->assertNull($presets['newburgh']['stylesheet']);
        $this->assertSame($replacement, $presets['shadcn']);
        $this->assertSame($retro, $presets['retro']);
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
        yield 'remote stylesheet' => [['stylesheet' => 'https://example.test/plugins/Retro/retro.css']];
        yield 'absolute stylesheet' => [['stylesheet' => '/plugins/Retro/retro.css']];
        yield 'path traversal' => [['stylesheet' => 'plugins/Retro/../Harbor/retro.css']];
        yield 'non-CSS stylesheet' => [['stylesheet' => 'plugins/Retro/retro.js']];
        yield 'semicolon in light background' => [['background' => ['light' => 'red;', 'dark' => '#16150f']]];
        yield 'less-than in dark background' => [['background' => ['light' => '#f3efe2', 'dark' => 'red<']]];
        yield 'brace in dark background' => [['background' => ['light' => '#f3efe2', 'dark' => 'red}']]];
        yield 'missing dark background' => [['background' => ['light' => '#f3efe2']]];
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
