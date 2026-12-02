<?php

require_once 'tests/units/Base.php';

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Harbor\Assets\ModuleLoader;
use Kanboard\Plugin\Harbor\Plugin;
use KanboardTests\units\Base;
use Psr\Log\LoggerInterface;

class ModuleLoaderTest extends Base
{
    private ?string $assetDirectory = null;

    protected function tearDown(): void
    {
        if ($this->assetDirectory !== null) {
            foreach (glob($this->assetDirectory . '/*/*') as $path) {
                unlink($path);
            }
            rmdir($this->assetDirectory . '/css');
            rmdir($this->assetDirectory . '/js');
            rmdir($this->assetDirectory);
        }
        parent::tearDown();
    }

    /** @dataProvider routes */
    public function testRegistersChartsOnlyOnTheRequestedRoute(string $controller, ?string $plugin, bool $expected): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (string $controller, ?string $plugin): array =>
            $controller === 'TaskViewController' && $plugin === null ? ['charts'] : []
        );

        $this->loader($hook)->register($controller, $plugin);

        $this->assertAssets($hook, $expected ? ['charts'] : [], $expected ? ['charts'] : []);
    }

    public static function routes(): array
    {
        return [
            'task' => ['TaskViewController', null, true],
            'dashboard' => ['DashboardController', null, false],
            'plugin' => ['TaskViewController', 'Example', false],
        ];
    }

    public function testRegistersPanesAssetsForTheRequestedTaskRoute(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (string $controller): array =>
            $controller === 'TaskViewController' ? ['panes'] : []
        );

        (new ModuleLoader($hook, $this->container['logger']))->register('TaskViewController', null);

        $this->assertAssets($hook, ['panes'], ['panes']);
    }

    public function testRegistersSettingsAssetsOnce(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (): array => ['settings']);
        $hook->on('kit:modules', static fn (): array => ['settings']);

        $loader = $this->loader($hook);
        touch($this->assetDirectory . '/css/kit-settings.css');
        touch($this->assetDirectory . '/js/kit-settings.js');
        $loader->register('ConfigController', null);

        $this->assertAssets($hook, ['settings'], ['settings']);
    }

    public function testRegistersEachAssetOnceAcrossListeners(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (): array => ['charts']);
        $hook->on('kit:modules', static fn (): array => ['charts']);

        $this->loader($hook)->register('TaskViewController', null);

        $this->assertAssets($hook, ['charts'], ['charts']);
    }

    public function testRegistersPhoneAssetsOnce(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (): array => ['phone']);
        $hook->on('kit:modules', static fn (): array => ['phone']);

        $loader = $this->loader($hook);
        touch($this->assetDirectory . '/css/kit-phone.css');
        touch($this->assetDirectory . '/js/kit-phone.js');
        $loader->register('TaskViewController', null);

        $this->assertAssets($hook, ['phone'], ['phone']);
    }

    public function testSkipsAndLogsUnknownModules(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (): array => ['unknown', 'charts']);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            $this->stringContains('kit:modules'),
            ['module' => 'unknown']
        );

        $this->loader($hook, $logger)->register('TaskViewController', null);

        $this->assertAssets($hook, ['charts'], ['charts']);
    }

    public function testRegistersStylesheetForModuleWithoutJavaScript(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (): array => ['board']);

        $this->loader($hook)->register('BoardViewController', null);

        $this->assertAssets($hook, ['board'], []);
    }

    /** @dataProvider mediaRequests */
    public function testMediaLoadsWithFloatEachOnceAndNoScriptOfItsOwn(array $requested): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (): array => $requested);

        (new ModuleLoader($hook, $this->container['logger']))->register('MediaController', 'Example');

        $this->assertAssets($hook, ['float', 'media'], ['float']);
    }

    public static function mediaRequests(): array
    {
        return [
            'media alone' => [['media']],
            'media and float' => [['media', 'float']],
        ];
    }

    public function testDockPullsFloat(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (): array => ['dock']);

        (new ModuleLoader($hook, $this->container['logger']))->register('DashboardController', null);

        $this->assertAssets($hook, ['float'], ['float', 'dock']);
    }

    public function testNonStringModuleNamesAreSkippedWithoutAPhpError(): void
    {
        $hook = new Hook();
        $hook->on('kit:modules', static fn (): array => [['x'], null, 'media']);
        $errors = [];
        set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;
            return true;
        });

        try {
            (new ModuleLoader($hook, $this->container['logger']))->register('MediaController', 'Example');
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $errors);
        $this->assertAssets($hook, ['float', 'media'], ['float']);
    }

    public function testHarborRequestsBoardForTheCoreBoardController(): void
    {
        (new Plugin($this->container))->initialize();
        $modules = [];

        $this->container['hook']->merge('kit:modules', $modules, ['BoardViewController', null]);

        $this->assertSame(['board'], $modules);
    }

    private function loader(Hook $hook, ?LoggerInterface $logger = null): ModuleLoader
    {
        $this->assetDirectory = sys_get_temp_dir() . '/harbor-module-assets-' . bin2hex(random_bytes(8));
        mkdir($this->assetDirectory . '/css', 0700, true);
        mkdir($this->assetDirectory . '/js', 0700);
        touch($this->assetDirectory . '/css/kit-charts.css');
        touch($this->assetDirectory . '/js/kit-charts.js');
        touch($this->assetDirectory . '/css/kit-board.css');
        touch($this->assetDirectory . '/css/kit-unknown.css');

        return new ModuleLoader($hook, $logger ?? $this->container['logger'], $this->assetDirectory);
    }

    private function assertAssets(Hook $hook, array $css, array $js): void
    {
        $this->assertSame(
            array_map(static fn (string $name): string => "plugins/Harbor/Assets/css/kit-$name.css", $css),
            array_column($hook->getListeners('template:layout:css'), 'template')
        );
        $this->assertSame(
            array_map(static fn (string $name): string => "plugins/Harbor/Assets/js/kit-$name.js", $js),
            array_column($hook->getListeners('template:layout:js'), 'template')
        );
    }
}
