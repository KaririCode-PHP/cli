<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Integration\ProjectConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectConsole::class)]
final class ProjectConsoleTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kariri project console ' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->root . '/bin', 0700, true));
    }

    protected function tearDown(): void
    {
        if (is_file($this->root . '/bin/console')) {
            unlink($this->root . '/bin/console');
        }
        rmdir($this->root . '/bin');
        rmdir($this->root);
    }

    #[Test]
    public function routesOnlyAllowlistedProjectCommandsAndTheirHelp(): void
    {
        foreach (['make:migration', 'migrate', 'migrate:status', 'migrate:rollback', 'openapi:export'] as $command) {
            self::assertTrue(ProjectConsole::supports([$command]));
        }
        self::assertTrue(ProjectConsole::supports(['--no-interaction', 'migrate', '--dry-run']));
        self::assertTrue(ProjectConsole::supports(['help', 'migrate']));
        self::assertTrue(ProjectConsole::supports(['help', 'openapi:export']));
        self::assertFalse(ProjectConsole::supports(['openapi:validate']));
        self::assertFalse(ProjectConsole::supports(['--version', 'migrate']));
        self::assertFalse(ProjectConsole::supports(['make:entity', 'migrate']));
        self::assertFalse(ProjectConsole::supports([]));
    }

    #[Test]
    public function preservesArgumentsProjectDirectoryStreamsAndExitStatus(): void
    {
        file_put_contents($this->root . '/bin/console', <<<'PHP_FIXTURE'
            <?php
            echo realpath(getcwd()), PHP_EOL;
            echo json_encode(array_slice($argv, 1), JSON_THROW_ON_ERROR), PHP_EOL;
            echo trim((string) fgets(STDIN)), PHP_EOL;
            fwrite(STDERR, 'project diagnostic' . PHP_EOL);
            exit(7);
            PHP_FIXTURE);

        $tokens                     = ['make:migration', '--', 'Create books & authors'];
        [$status, $stdout, $stderr] = $this->runCli(['--project=' . $this->root, ...$tokens]);

        self::assertSame(7, $status);
        self::assertSame(
            realpath($this->root) . PHP_EOL . json_encode($tokens, JSON_THROW_ON_ERROR) . PHP_EOL . 'input' . PHP_EOL,
            $stdout,
        );
        self::assertSame('project diagnostic' . PHP_EOL, $stderr);
    }

    #[Test]
    public function exportsOpenApiWithoutAddingToEitherProjectStream(): void
    {
        file_put_contents($this->root . '/bin/console', <<<'PHP_FIXTURE'
            <?php
            if (array_slice($argv, 1) !== ['openapi:export', '--output=-']) {
                exit(3);
            }

            echo '{"openapi":"3.1.2","paths":{}}', PHP_EOL;
            PHP_FIXTURE);

        $expected = [0, '{"openapi":"3.1.2","paths":{}}' . PHP_EOL, ''];

        self::assertSame($expected, $this->runCli(['openapi:export', '--output=-']));
        self::assertSame($expected, $this->runCli(['--project=' . $this->root, 'openapi:export', '--output=-']));
    }

    #[Test]
    public function dispatchReturnsTheProjectConsoleExitStatus(): void
    {
        file_put_contents($this->root . '/bin/console', '<?php exit(9);');

        self::assertSame(9, ProjectConsole::dispatch($this->root, ['migrate:status']));
    }

    #[Test]
    public function missingConsoleFailsWithoutSearchingForOtherProjects(): void
    {
        [$status, $stdout, $stderr] = $this->runCli(['migrate:status']);

        self::assertSame(2, $status);
        self::assertSame('', $stdout);
        self::assertStringContainsString('bin/console', $stderr);
    }

    /** @param list<string> $tokens
     * @return array{int, string, string}
     */
    private function runCli(array $tokens): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 4) . '/bin/kcli', ...$tokens],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            $this->root,
            options: ['bypass_shell' => true],
        );
        self::assertIsResource($process);
        fwrite($pipes[0], 'input' . PHP_EOL);
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }
}
