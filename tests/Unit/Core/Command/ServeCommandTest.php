<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Project\ServeCommand;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
}
