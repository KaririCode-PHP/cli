<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Project\ServeCommand;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Enum\Signal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ServeCommand::class)]
final class ServeCommandTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function invalidPorts(): iterable
    {
        yield 'zero' => ['0'];
        yield 'overflow' => ['65536'];
        yield 'negative' => ['-1'];
        yield 'non-numeric' => ['8e3'];
        yield 'address' => ['127.0.0.1:8000'];
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('invalidPorts')]
    public function rejectsInvalidPortsBeforeStartingAProcess(string $port): void
    {
        $output = new RecordingOutput();

        self::assertSame(ExitCode::Invalid, CliServiceProvider::buildApplication()->run('serve', new ArrayInput([], ['port' => $port]), $output)->exitCode);
        self::assertStringContainsString('Try kcli serve --port=8000.', implode("\n", $output->lines));
    }

    #[Test]
    public function diagnosesMissingAppAndDependencies(): void
    {
        $cwd = getcwd();
        self::assertIsString($cwd);
        $directory = sys_get_temp_dir() . '/kcli-serve-' . bin2hex(random_bytes(6));
        mkdir($directory);
        chdir($directory);

        try {
            $output = new RecordingOutput();
            self::assertSame(ExitCode::Failure, new ServeCommand()->execute(new ArrayInput(), $output));
            self::assertStringContainsString('No application entry point found', implode("\n", $output->lines));

            mkdir('public');
            file_put_contents('public/index.php', "<?php\n");
            file_put_contents('composer.json', "{}\n");
            $output = new RecordingOutput();
            self::assertSame(ExitCode::Failure, new ServeCommand()->execute(new ArrayInput(), $output));
            self::assertStringContainsString('Run composer install', implode("\n", $output->lines));
        } finally {
            chdir($cwd);
            foreach (['public/index.php', 'composer.json'] as $file) {
                if (is_file($directory . '/' . $file)) {
                    unlink($directory . '/' . $file);
                }
            }
            if (is_dir($directory . '/public')) {
                rmdir($directory . '/public');
            }
            rmdir($directory);
        }
    }

    /** @return iterable<string, array{int}> */
    public static function endingSignals(): iterable
    {
        yield 'SIGHUP' => [1];
        yield 'SIGINT' => [2];
        yield 'SIGTERM' => [15];
    }

    #[Test]
    #[DataProvider('endingSignals')]
    public function aSignalThatEndsKcliEndsTheServerToo(int $signal): void
    {
        if (!Signal::isSupported()) {
            self::markTestSkipped('ext-pcntl delivers the signals.');
        }

        $directory = sys_get_temp_dir() . '/kcli-serve-' . bin2hex(random_bytes(6));
        mkdir($directory . '/public', recursive: true);
        mkdir($directory . '/vendor');
        foreach (['composer.json' => '{}', 'vendor/autoload.php' => '<?php', 'public/index.php' => 'served'] as $file => $content) {
            file_put_contents($directory . '/' . $file, $content);
        }
        $port = self::freePort();
        $kcli = proc_open([PHP_BINARY, dirname(__DIR__, 4) . '/bin/kcli', 'serve', '--port=' . $port], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, $directory);
        self::assertIsResource($kcli);

        try {
            self::assertTrue(self::eventually(static fn(): bool => self::listens($port)), 'the server starts');

            proc_terminate($kcli, $signal);

            // PHP gives the signal only in the first status after the end.
            $status = [];
            self::assertTrue(self::eventually(static function () use ($kcli, &$status): bool {
                $status = proc_get_status($kcli);

                return !$status['running'];
            }), 'kcli ends');
            self::assertSame($signal, $status['termsig'], 'with the status of the signal');
            self::assertTrue(self::eventually(static fn(): bool => !self::listens($port)), 'and leaves the port free');
        } finally {
            proc_close($kcli);
            foreach (['composer.json', 'vendor/autoload.php', 'public/index.php'] as $file) {
                unlink($directory . '/' . $file);
            }
            array_map(rmdir(...), [$directory . '/vendor', $directory . '/public', $directory]);
        }
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, remote: false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function listens(int $port): bool
    {
        $client = @stream_socket_client('tcp://127.0.0.1:' . $port, $code, $message, timeout: 1.0);

        return is_resource($client) && fclose($client);
    }

    /** @param \Closure(): bool $condition */
    private static function eventually(\Closure $condition): bool
    {
        for ($attempt = 0; $attempt < 200; ++$attempt) {
            if ($condition()) {
                return true;
            }
            usleep(25_000);
        }

        return false;
    }
}
