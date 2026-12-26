<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Make\MakeFlowCommand;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\CommandResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MakeFlowCommand::class)]
final class MakeFlowCommandTest extends TestCase
{
    private string $dir;
    private string $cwd;

    private RecordingOutput $output;

    protected function setUp(): void
    {
        $fixture   = sys_get_temp_dir() . '/kcli-flow-' . bin2hex(random_bytes(6));
        $this->dir = $fixture . '/project';
        $this->cwd = $fixture . '/working';
        mkdir($this->dir, 0o700, true);
        mkdir($this->cwd, 0o700);
    }

    protected function tearDown(): void
    {
        $fixture = \dirname($this->dir);
        $paths   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($fixture, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($paths as $path) {
            \assert($path instanceof \SplFileInfo);
            $path->isDir() && !$path->isLink() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }

        rmdir($fixture);
    }

    #[Test]
    public function flowFixtureOwnsTheCommandWorkingDirectory(): void
    {
        self::assertNotSame(realpath(sys_get_temp_dir()), realpath(\dirname($this->dir)));
        $previous = getcwd();
        self::assertNotFalse($previous);

        $result = $this->make('PlaceOrder', ['fields' => 'sku:string']);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertWorkingDirectory($previous);
        self::assertFileExists($this->dir . '/tests/Flow/PlaceOrderFlowTest.php');
        self::assertSame(['.', '..'], scandir($this->cwd));
    }

    #[Test]
    public function dryRunPrintsEveryFileWithoutWriting(): void
    {
        $result  = $this->make('PlaceOrder', ['fields' => 'sku:string,quantity:int', 'http' => 'POST:/orders', 'console' => 'orders:place', 'dry-run' => true]);
        $printed = implode("\n", $this->output->lines);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertSame([], glob($this->dir . '/*') ?: []);
        self::assertSame(['.', '..'], scandir($this->cwd));

        foreach (['PlaceOrderInput', 'PlaceOrderFlow', 'PlaceOrderFlowProvider', 'PlaceOrderHttp', 'PlaceOrderConsole', 'PlaceOrderFlowTest'] as $class) {
            self::assertMatchesRegularExpression("/final (readonly )?class {$class}\\b/", $printed);
        }
    }

    #[Test]
    public function writesTheFlowIntoAFolderOfItsOwnAndDropsAFlowSuffix(): void
    {
        $result = $this->make('placeOrderFlow', ['fields' => 'sku:string']);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertFileExists($this->dir . '/src/Flow/PlaceOrder/PlaceOrderInput.php');
        self::assertFileExists($this->dir . '/src/Flow/PlaceOrder/PlaceOrderFlow.php');
        self::assertFileExists($this->dir . '/src/Flow/PlaceOrder/PlaceOrderFlowProvider.php');
        self::assertStringContainsString('App\\Flow\\PlaceOrder\\PlaceOrderFlowProvider', implode("\n", $this->output->lines));
        self::assertFileExists($this->dir . '/tests/Flow/PlaceOrderFlowTest.php');
        self::assertFileDoesNotExist($this->dir . '/src/Flow/PlaceOrder/PlaceOrderHttp.php');
    }

    #[Test]
    public function reportsAnEdgeItCannotServe(): void
    {
        $result = $this->make('PlaceOrder', ['fields' => 'sku:string', 'http' => 'GET:/orders']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertStringContainsString('[CLI_8903]', implode("\n", $this->output->lines));
        self::assertSame([], glob($this->dir . '/*') ?: []);
    }

    private static function assertWorkingDirectory(string $expected): void
    {
        // Windows may return a short DOS alias from getcwd().
        $canonical = realpath($expected);
        self::assertNotFalse($canonical);
        self::assertSame($canonical, realpath('.'));
    }

    /** @param array<string, mixed> $options */
    private function make(string $name, array $options): CommandResult
    {
        $this->output = new RecordingOutput();
        $options += ['path' => $this->dir . '/src/Flow', 'tests' => $this->dir . '/tests/Flow'];

        $previous = getcwd();
        self::assertNotFalse($previous);
        self::assertTrue(chdir($this->cwd));
        try {
            self::assertWorkingDirectory($this->cwd);

            return CliServiceProvider::buildApplication()->run('make:flow', new ArrayInput(['name' => $name], $options), $this->output);
        } finally {
            self::assertTrue(chdir($previous));
        }
    }
}
