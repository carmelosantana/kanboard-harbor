<?php

use Kanboard\Plugin\Harbor\Panes\Preferences;
use PHPUnit\Framework\TestCase;

class PanesPreferencesTest extends TestCase
{
    public function testBuiltInDefaults(): void
    {
        $mail = [
            'layout' => 'stacked',
            'nav' => 'full',
            'reader' => 'open',
            'flex' => 'reader',
            'rows' => 'two-line',
            'mirror' => false,
        ];

        $this->assertSame($mail, Preferences::clean([], Preferences::MAIL, []));
        $this->assertSame(array_replace($mail, [
            'layout' => 'columns',
            'reader' => 'closed',
            'flex' => 'list',
        ]), Preferences::clean([], Preferences::CHAT, []));
    }

    public function testDropsUnknownKeysAndFallsBackForInvalidEnums(): void
    {
        $this->assertSame(Preferences::CHAT, Preferences::clean([
            'layout' => 'grid',
            'nav' => 'open',
            'reader' => false,
            'flex' => ['list'],
            'rows' => 'compact',
            'reading' => true,
            '--other-w' => '99px',
        ], Preferences::CHAT + ['unknown' => true], []));
    }

    public function testKeepsValidOverridesAndUsesDefaultsForLockedKeys(): void
    {
        $defaults = Preferences::CHAT + ['--nav-w' => '240px'];
        $this->assertSame(array_replace($defaults, [
            'layout' => 'list-first',
            'nav' => 'rail',
            'reader' => 'open',
            'flex' => 'reader',
            'mirror' => true,
        ]), Preferences::clean([
            'layout' => 'list-first',
            'nav' => 'rail',
            'reader' => 'open',
            'flex' => 'reader',
            'rows' => 'one-line',
            'mirror' => true,
            '--nav-w' => '310px',
            '--list-w' => '310px',
        ], $defaults, ['rows', '--nav-w', '--list-w']));
    }

    public function testMirrorUsesBooleanValues(): void
    {
        $this->assertFalse(Preferences::clean(['mirror' => 'false'], Preferences::MAIL, [])['mirror']);
        $this->assertFalse(Preferences::clean(['mirror' => false], ['mirror' => true], [])['mirror']);
        $this->assertFalse(Preferences::clean(['mirror' => true], Preferences::MAIL, ['mirror'])['mirror']);
    }

    /** @dataProvider sizes */
    public function testNormalizesSizes(string $key, string $input, ?string $expected): void
    {
        $clean = Preferences::clean([$key => $input], [], []);
        $this->assertSame($expected === null ? [] : [$key => $expected], $clean);
    }

    public static function sizes(): iterable
    {
        yield ['--nav-w', '9999px', '400px'];
        yield ['--nav-w', '100px', '160px'];
        yield ['--list-w', '100px', '240px'];
        yield ['--list-w', '9999px', '640px'];
        yield ['--reader-w', '100px', '280px'];
        yield ['--reader-w', '9999px', '560px'];
        yield ['--reader-w', '00380px', '380px'];
        yield ['--list-h', '100px', '120px'];
        yield ['--list-h', '320px', '320px'];
        yield ['--list-h', '045%', '45%'];
        yield ['--list-h', '90%', '80%'];
        yield ['--nav-w', '40%', null];
        yield ['--list-h', '120px; color:red', null];
    }

    public function testUsesDefaultForMalformedSize(): void
    {
        $this->assertSame(['--nav-w' => '240px'], Preferences::clean(
            ['--nav-w' => ['300px']],
            ['--nav-w' => '240px'],
            []
        ));
    }

    public function testBuildsMetadataKeyForValidViewAtTheColumnBoundary(): void
    {
        $this->assertSame('harbor_panes.mail.inbox', Preferences::viewKey('mail.inbox'));
        $view = '0' . str_repeat('a', 33) . '._-';
        $this->assertSame('harbor_panes.' . $view, Preferences::viewKey($view));
    }

    /** @dataProvider invalidViews */
    public function testRejectsInvalidView(string $view): void
    {
        $this->expectException(InvalidArgumentException::class);
        Preferences::viewKey($view);
    }

    public static function invalidViews(): iterable
    {
        yield ['../x'];
        yield [''];
        yield '38-character view' => [str_repeat('a', 38)];
        yield ['Mail.inbox'];
        yield ["mail.inbox\n"];
    }
}
