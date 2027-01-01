<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Core\Application\SystemCall;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SystemCall::class)]
final class SystemCallTest extends TestCase
{
    /** @return iterable<string, array{list<string>, string}> the warnings of PHP, and the reason */
    public static function warnings(): iterable
    {
        yield 'a function without a path' => [['mkdir(): Permission denied'], 'Permission denied'];
        yield 'a path that looks like a reason' => [['file_put_contents(/srv/a: b/x.php): Failed to open stream: No such file or directory'], 'No such file or directory'];
        yield 'a full disk, which PHP tells twice' => [['file_put_contents(): Write of 8192 bytes failed with errno=28 No space left on device', 'file_put_contents(): Only 0 of 12 bytes written, possibly out of free disk space'], 'No space left on device'];
        yield 'nothing said' => [[], ''];
    }

    /** @param list<string> $warnings */
    #[Test]
    #[DataProvider('warnings')]
    public function theReasonOfTheSystemIsKeptAndNoWarningLeaves(array $warnings, string $reason): void
    {
        $system = new SystemCall();
        $seen   = [];
        set_error_handler(static function (int $level, string $message) use (&$seen): bool {
            $seen[] = $message;

            return true;
        });

        try {
            $result = $system->run(static function () use ($warnings): bool {
                array_map(static fn(string $warning): bool => trigger_error($warning, E_USER_WARNING), $warnings);

                return false;
            });
            self::assertSame([false, $reason, []], [$result, $system->reason, $seen]);

            trigger_error('after', E_USER_WARNING);
            self::assertSame(['after'], $seen, 'the handler that was there is back');
        } finally {
            restore_error_handler();
        }
    }

    #[Test]
    public function aCallThatWorksHasNoReasonLeft(): void
    {
        $system = new SystemCall();
        $system->run(static fn(): bool => trigger_error('mkdir(): Permission denied', E_USER_WARNING));

        self::assertSame(['done', ''], [$system->run(static fn(): string => 'done'), $system->reason]);
    }
}
