<?php

require_once 'tests/units/Base.php';

use Kanboard\Plugin\Harbor\Plugin;
use Kanboard\Plugin\Harbor\Shell\UserMenuRows;
use KanboardTests\units\Base;

/** harbor:user-menu:rows lets a plugin add a segmented row under Theme, Density and Single-key shortcuts. */
class UserMenuRowsHookTest extends Base
{
    private const ROW = [
        'label' => 'Privacy',
        'plugin' => 'Veil',
        'controller' => 'VeilController',
        'action' => 'toggle',
        'current' => 'off',
        'options' => ['on' => 'On', 'off' => 'Off'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        (new Plugin($this->container))->initialize();
    }

    public function testThePluginNamesTheHook(): void
    {
        $this->assertSame('harbor:user-menu:rows', Plugin::USER_MENU_ROWS_HOOK);
    }

    public function testARowRendersAfterHarborsOwnInsideTheSameForm(): void
    {
        $this->container['hook']->on(Plugin::USER_MENU_ROWS_HOOK, static fn (): array => [self::ROW]);

        $html = $this->menu();
        $form = $this->between($html, '<form method="post" data-slot="user-menu-appearance"', '</form>');

        $this->assertStringContainsString('aria-label="Privacy"', $form);
        $this->assertGreaterThan(strpos($form, 'aria-label="Single-key shortcuts"'), strpos($form, 'aria-label="Privacy"'));
        $this->assertStringContainsString('formaction="?controller=VeilController&amp;action=toggle&amp;plugin=Veil&amp;mode=on"', $form);
        $this->assertMatchesRegularExpression('~mode=off"\s+aria-pressed="true"~', $form);
        $this->assertMatchesRegularExpression('~mode=on"\s+aria-pressed="false"~', $form);
        $this->assertSame(1, substr_count($form, 'name="csrf_token"'));
    }

    public function testASingleRowWithoutAListIsAccepted(): void
    {
        $this->container['hook']->on(Plugin::USER_MENU_ROWS_HOOK, static fn (): array => self::ROW);

        $this->assertCount(1, UserMenuRows::fromHook($this->container['hook'])->all());
    }

    public function testMalformedRowsAreSkipped(): void
    {
        $bad = [
            ['label' => ''] + self::ROW,
            ['controller' => 'Veil/../Controller'] + self::ROW,
            ['plugin' => 'Veil Plugin'] + self::ROW,
            ['options' => []] + self::ROW,
            ['options' => ['On<script>' => 'On']] + self::ROW,
            ['options' => ['on' => ['nested']]] + self::ROW,
            ['current' => 3] + self::ROW,
            'not a row',
        ];
        $this->container['hook']->on(Plugin::USER_MENU_ROWS_HOOK, static fn (): array => $bad);
        $this->container['hook']->on(Plugin::USER_MENU_ROWS_HOOK, static function (): array {
            throw new RuntimeException('listener failed');
        });
        $this->container['hook']->on(Plugin::USER_MENU_ROWS_HOOK, static fn (): ?array => null);
        $this->container['hook']->on(Plugin::USER_MENU_ROWS_HOOK, static fn (): array => [self::ROW]);

        $rows = UserMenuRows::fromHook($this->container['hook'], new NullLogger());

        $this->assertSame([self::ROW], $rows->all());
    }

    public function testLabelsAreEscaped(): void
    {
        $this->container['hook']->on(Plugin::USER_MENU_ROWS_HOOK, static fn (): array => [
            ['label' => 'Pri<b>vacy', 'options' => ['on' => 'O"n', 'off' => 'Off']] + self::ROW,
        ]);

        $html = $this->menu();

        $this->assertStringContainsString('aria-label="Pri&lt;b&gt;vacy"', $html);
        $this->assertStringContainsString('O&quot;n', $html);
        $this->assertStringNotContainsString('Pri<b>vacy', $html);
    }

    public function testWithoutAListenerTheMenuIsUnchanged(): void
    {
        $html = $this->menu();
        $form = $this->between($html, '<form method="post" data-slot="user-menu-appearance"', '</form>');

        $this->assertSame(3, substr_count($form, 'role="group"'));
    }

    private function menu(): string
    {
        return $this->container['template']->render('Harbor:header/user_menu', ['extras' => '']);
    }

    private function between(string $html, string $start, string $end): string
    {
        $from = strpos($html, $start);
        $this->assertNotFalse($from);

        return substr($html, $from, strpos($html, $end, $from) - $from);
    }
}

final class NullLogger extends Psr\Log\AbstractLogger
{
    public function log($level, string|Stringable $message, array $context = []): void
    {
    }
}
