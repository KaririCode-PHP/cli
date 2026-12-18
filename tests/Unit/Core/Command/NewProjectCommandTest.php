<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Project\NewProjectCommand;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\CommandResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(NewProjectCommand::class)]
final class NewProjectCommandTest extends TestCase
{
    private string $dir;

    private RecordingOutput $output;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/kcli-new-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        $paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($paths as $path) {
            \assert($path instanceof \SplFileInfo);
            $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }

        rmdir($this->dir);
    }

    #[Test]
    public function dryRunPrintsTheApplicationWithoutWriting(): void
    {
        $result = $this->create($this->dir . '/Hello API', ['dry-run' => true]);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertSame([], glob($this->dir . '/*') ?: []);
        self::assertStringContainsString('"name": "app/hello-api"', implode("\n", $this->output->lines));
    }

    #[Test]
    public function createsTheApplicationAndRefusesToOverwriteIt(): void
    {
        self::assertSame(ExitCode::Success, $this->create($this->dir . '/hello-api', [])->exitCode);
        self::assertFileExists($this->dir . '/hello-api/public/index.php');
        self::assertFileExists($this->dir . '/hello-api/src/Flow/Subscribe/SubscribeFlow.php');
        self::assertContains('  composer serve', $this->output->lines);

        self::assertSame(ExitCode::Failure, $this->create($this->dir . '/hello-api', [])->exitCode);
        self::assertStringContainsString('[CLI_8940]', implode("\n", $this->output->lines));
    }

    /** @param array<string, mixed> $options */
    private function create(string $directory, array $options): CommandResult
    {
        $this->output = new RecordingOutput();

        return CliServiceProvider::buildApplication()->run('new', new ArrayInput(['directory' => $directory], $options), $this->output);
    }
}
