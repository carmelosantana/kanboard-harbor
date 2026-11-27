<?php

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Harbor\Theme\PresetRegistry;
use Kanboard\Plugin\Harbor\Theme\ThemeResolver;
use PHPUnit\Framework\TestCase;

class ThemeResolverTest extends TestCase
{
    public function testRegisteredPresetUsesItsOwnBackgrounds(): void
    {
        $hook = new Hook();
        $hook->on('harbor:presets', static fn () => [
            'id' => 'retro',
            'label' => 'Retro',
            'background' => ['light' => '#f3efe2', 'dark' => '#16150f'],
            'stylesheet' => 'plugins/Retro/Assets/css/retro.css',
        ]);
        $resolver = new ThemeResolver(PresetRegistry::fromHook($hook));

        $light = $resolver->resolve('light', true, 'dark', 'retro');
        $this->assertSame('theme-light preset-retro', $light['classes']);
        $this->assertSame('#f3efe2', $light['background']);
        $this->assertSame('var(--background, #16150f)', $resolver->resolve(null, false, 'auto', 'retro')['background']);
    }

    /** @dataProvider themeCases */
    public function testResolvesTheme(
        ?string $userTheme,
        bool $loggedIn,
        string $guestTheme,
        string $preset,
        string $classes,
        string $colorScheme,
        string $background,
        bool $autoScript
    ): void {
        $this->assertSame(
            compact('classes', 'colorScheme', 'background', 'autoScript'),
            (new ThemeResolver())->resolve($userTheme, $loggedIn, $guestTheme, $preset)
        );
    }

    public static function themeCases(): iterable
    {
        $newburghDark = 'hsl(210 50% 6%)';
        $newburghLight = 'hsl(30 25% 97%)';
        $shadcnDark = 'oklch(.145 0 0)';
        $shadcnLight = 'oklch(1 0 0)';

        yield 'Newburgh member light' => ['light', true, 'dark', 'newburgh', 'theme-light preset-newburgh', 'light', $newburghLight, false];
        yield 'Newburgh member dark' => ['dark', true, 'light', 'newburgh', 'theme-dark preset-newburgh', 'dark', $newburghDark, false];
        yield 'Newburgh member auto' => ['auto', true, 'dark', 'newburgh', 'theme-dark preset-newburgh', 'light dark', "var(--background, $newburghDark)", true];
        yield 'Newburgh guest with core light' => ['light', false, 'dark', 'newburgh', 'theme-dark preset-newburgh', 'dark', $newburghDark, false];
        yield 'Newburgh guest with core dark' => ['dark', false, 'dark', 'newburgh', 'theme-dark preset-newburgh', 'dark', $newburghDark, false];
        yield 'Newburgh guest with core auto' => ['auto', false, 'dark', 'newburgh', 'theme-dark preset-newburgh', 'dark', $newburghDark, false];

        yield 'Shadcn member light' => ['light', true, 'dark', 'shadcn', 'theme-light preset-shadcn', 'light', $shadcnLight, false];
        yield 'Shadcn member dark' => ['dark', true, 'light', 'shadcn', 'theme-dark preset-shadcn', 'dark', $shadcnDark, false];
        yield 'Shadcn member auto' => ['auto', true, 'dark', 'shadcn', 'theme-dark preset-shadcn', 'light dark', "var(--background, $shadcnDark)", true];
        yield 'Shadcn guest with core light' => ['light', false, 'dark', 'shadcn', 'theme-dark preset-shadcn', 'dark', $shadcnDark, false];
        yield 'Shadcn guest with core dark' => ['dark', false, 'dark', 'shadcn', 'theme-dark preset-shadcn', 'dark', $shadcnDark, false];
        yield 'Shadcn guest with core auto' => ['auto', false, 'dark', 'shadcn', 'theme-dark preset-shadcn', 'dark', $shadcnDark, false];

        yield 'Newburgh guest configured light' => ['dark', false, 'light', 'newburgh', 'theme-light preset-newburgh', 'light', $newburghLight, false];
        yield 'Newburgh guest configured auto' => ['light', false, 'auto', 'newburgh', 'theme-dark preset-newburgh', 'light dark', "var(--background, $newburghDark)", true];
        yield 'Shadcn guest configured light' => ['dark', false, 'light', 'shadcn', 'theme-light preset-shadcn', 'light', $shadcnLight, false];
        yield 'Shadcn guest configured auto' => ['light', false, 'auto', 'shadcn', 'theme-dark preset-shadcn', 'light dark', "var(--background, $shadcnDark)", true];

        yield 'unknown member theme' => ['unknown', true, 'light', 'shadcn', 'theme-dark preset-shadcn', 'dark', $shadcnDark, false];
        yield 'missing member theme' => [null, true, 'light', 'newburgh', 'theme-dark preset-newburgh', 'dark', $newburghDark, false];
        yield 'unknown guest theme' => ['light', false, 'unknown', 'shadcn', 'theme-dark preset-shadcn', 'dark', $shadcnDark, false];
        yield 'unknown preset' => ['light', true, 'dark', 'unknown', 'theme-light preset-newburgh', 'light', $newburghLight, false];
        yield 'unregistered Retro' => ['light', true, 'dark', 'retro', 'theme-light preset-newburgh', 'light', $newburghLight, false];
    }
}
