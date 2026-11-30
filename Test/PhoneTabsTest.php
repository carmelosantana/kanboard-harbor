<?php

use Kanboard\Core\Plugin\Hook;
use Kanboard\Plugin\Harbor\Phone\PhoneTabs;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PhoneTabsTest extends TestCase
{
    private const WARNING = 'Harbor skipped an invalid harbor:phone:tabs entry.';

    public function testSingleEntriesAndListsAreSortedByOrderThenId(): void
    {
        $hook = new Hook();
        $last = array_replace(self::entry(), ['id' => 'reports', 'order' => 30]);
        $first = self::entry();
        $second = array_replace(self::entry(), ['id' => 'wiki']);
        $third = array_replace(self::entry(), ['id' => 'files', 'order' => 20]);
        $hook->on('harbor:phone:tabs', static fn () => $last);
        $hook->on('harbor:phone:tabs', static fn () => [$second, $first, $third]);

        $this->assertSame([$first, $second, $third, $last], PhoneTabs::fromHook($hook)->all());
    }

    public function testCoreIdsAreReserved(): void
    {
        $hook = new Hook();
        $coreIds = ['dashboard', 'boards', 'search', 'new', 'me'];
        $hook->on('harbor:phone:tabs', static fn () => array_map(
            static fn (string $id): array => ['id' => $id] + self::entry(),
            $coreIds
        ));

        $this->assertSame($coreIds, PhoneTabs::CORE_IDS);
        $this->assertSame([], PhoneTabs::fromHook($hook, $this->logger(5))->all());
    }

    public function testDuplicateIdKeepsTheFirstEntryAcrossListeners(): void
    {
        $hook = new Hook();
        $first = self::entry();
        $hook->on('harbor:phone:tabs', static fn () => $first);
        $hook->on('harbor:phone:tabs', static fn () => ['label' => 'Replacement', 'order' => 1] + $first);

        $this->assertSame([$first], PhoneTabs::fromHook($hook, $this->logger(1))->all());
    }

    /** @dataProvider invalidFields */
    public function testInvalidFieldsAreSkipped(string $field, mixed $value): void
    {
        $hook = new Hook();
        $hook->on('harbor:phone:tabs', static fn () => [$field => $value] + self::entry());

        $this->assertSame([], PhoneTabs::fromHook($hook, $this->logger(1))->all());
    }

    public static function invalidFields(): iterable
    {
        yield 'non-string id' => ['id', 25];
        yield 'short id' => ['id', 'a'];
        yield 'long id' => ['id', str_repeat('a', 33)];
        yield 'uppercase id' => ['id', 'Chat'];
        yield 'id starting with a digit' => ['id', '2chat'];
        yield 'id with newline' => ['id', "chat\n"];
        yield 'non-string label' => ['label', 25];
        yield 'empty label' => ['label', ''];
        yield 'whitespace-only label' => ['label', '   '];
        yield 'invalid UTF-8 label' => ['label', "Chat\xFF"];
        yield 'label with a control character' => ['label', "Chat\0"];
        yield 'label with a format character' => ['label', "Chat\u{202E}"];
        yield 'long label' => ['label', str_repeat('é', 65)];
        yield 'non-string icon' => ['icon', 25];
        yield 'empty icon' => ['icon', ''];
        yield 'long icon' => ['icon', str_repeat('a', 33)];
        yield 'icon with an invalid character' => ['icon', 'comment_dots'];
        yield 'string order' => ['order', '10'];
        yield 'float order' => ['order', 10.0];
        yield 'non-string URL' => ['url', 25];
        yield 'empty URL' => ['url', ''];
        yield 'path without leading slash' => ['url', 'reports'];
        yield 'URL too long in bytes' => ['url', '?' . str_repeat('é', 1024)];
        yield 'javascript URL' => ['url', 'javascript:alert(1)'];
        yield 'absolute URL' => ['url', 'https://example.org/'];
        yield 'protocol-relative URL' => ['url', '//evil.example/'];
        yield 'slash followed by a backslash' => ['url', '/\\evil.example/'];
        yield 'second slash after a tab' => ['url', "/\t/evil.example/"];
        yield 'second slash after a newline' => ['url', "/\n/evil.example/"];
        yield 'second slash after a carriage return' => ['url', "/\r/evil.example/"];
    }

    public function testValidBoundaryValuesAndLabelsArePreserved(): void
    {
        $hook = new Hook();
        $pathTab = [
            'id' => 'a' . str_repeat('0', 31),
            'label' => str_repeat('é', 64),
            'icon' => str_repeat('a', 32),
            'url' => '/' . str_repeat('a', 2047),
            'order' => -1,
        ];
        $queryTab = ['id' => 'a1', 'label' => '<b>Chat</b>', 'icon' => 'x'] + self::entry();
        $hook->on('harbor:phone:tabs', static fn () => [$pathTab + ['extra' => true], $queryTab]);

        $this->assertSame([$pathTab, $queryTab], PhoneTabs::fromHook($hook, $this->logger(0))->all());
    }

    public function testThrowingListenerAndMalformedEntriesAreLoggedWithoutStoppingOtherEntries(): void
    {
        $hook = new Hook();
        $hook->on('harbor:phone:tabs', static fn () => throw new Error('Tab provider failed'));
        $hook->on('harbor:phone:tabs', static fn () => ['invalid', ['id' => 'incomplete'], self::entry()]);

        $contexts = [];
        $logger = $this->logger(3);
        $logger->method('warning')->willReturnCallback(static function (string $message, array $context) use (&$contexts): void {
            $contexts[] = $context;
        });

        $this->assertSame([self::entry()], PhoneTabs::fromHook($hook, $logger)->all());
        $this->assertSame([
            ['listener' => 0, 'id' => null],
            ['listener' => 1, 'id' => null],
            ['listener' => 1, 'id' => 'incomplete'],
        ], $contexts);
    }

    /** @dataProvider scalarListenerResults */
    public function testScalarListenerResultIsLoggedWithoutStoppingOtherListeners(string|int|bool $result): void
    {
        $hook = new Hook();
        $hook->on('harbor:phone:tabs', static fn () => $result);
        $hook->on('harbor:phone:tabs', static fn () => self::entry());

        $this->assertSame([self::entry()], PhoneTabs::fromHook($hook, $this->logger(1))->all());
    }

    public static function scalarListenerResults(): iterable
    {
        yield 'string' => ['oops'];
        yield 'integer' => [42];
        yield 'boolean' => [false];
    }

    public function testEmptyListenerResultsAreIgnored(): void
    {
        $hook = new Hook();
        $hook->on('harbor:phone:tabs', static fn () => []);
        $hook->on('harbor:phone:tabs', static fn () => null);

        $this->assertSame([], PhoneTabs::fromHook($hook, $this->logger(0))->all());
    }

    private function logger(int $warnings): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly($warnings))->method('warning')->with(self::WARNING);

        return $logger;
    }

    private static function entry(): array
    {
        return [
            'id' => 'chat',
            'label' => 'Chat',
            'icon' => 'comment-dots',
            'url' => '?controller=ChatController',
            'order' => 10,
        ];
    }
}
