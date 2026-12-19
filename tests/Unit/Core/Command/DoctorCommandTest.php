<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Project\DoctorCommand;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctorCommand::class)]
final class DoctorCommandTest extends TestCase
{
    #[Test]
    public function distinguishesMissingRequirementsFromOptionalTools(): void
    {
        $originalPath = getenv('PATH');
        $directory    = sys_get_temp_dir() . '/kcli-doctor-' . bin2hex(random_bytes(6));
        $composer     = $directory . (PHP_OS_FAMILY === 'Windows' ? '/composer.bat' : '/composer');
        mkdir($directory);
        putenv('PATH=' . $directory);

        try {
            $output = new RecordingOutput();
            $app    = CliServiceProvider::buildApplication();
            $result = $app->run('doctor', new ArrayInput([], ['format' => 'json']), $output);
            self::assertSame(ExitCode::Failure, $result->exitCode);

            /** @var array{ready: bool, checks: list<array{id: string, required: bool, available: bool, remedy: string}>} $report */
            $report = json_decode(implode("\n", $output->lines), true, flags: JSON_THROW_ON_ERROR);
            $checks = array_column($report['checks'], null, 'id');
            self::assertFalse($report['ready']);
            self::assertFalse($checks['composer']['available']);
            self::assertStringContainsString('Install Composer', $checks['composer']['remedy']);
            self::assertFalse($checks['git']['required']);
            self::assertFalse($checks['docker']['required']);

            file_put_contents($composer, 'This fixture must never run.');
            chmod($composer, 0o755);
            $output = new RecordingOutput();
            $app->run('doctor', new ArrayInput(), $output);
            self::assertStringContainsString('OK: composer', implode("\n", $output->lines));
            self::assertStringContainsString('Optional: docker', implode("\n", $output->lines));
            self::assertSame(['.', '..', basename($composer)], scandir($directory));
        } finally {
            putenv($originalPath === false ? 'PATH' : 'PATH=' . $originalPath);
            if (is_file($composer)) {
                unlink($composer);
            }
            rmdir($directory);
        }
    }

    #[Test]
    public function rejectsUnknownReportFormatsWithAnExample(): void
    {
        $output = new RecordingOutput();
        $result = CliServiceProvider::buildApplication()->run('doctor', new ArrayInput([], ['format' => 'xml']), $output);

        self::assertSame(ExitCode::Invalid, $result->exitCode);
        self::assertStringContainsString('Try kcli doctor --format=json', implode("\n", $output->lines));
    }
}
