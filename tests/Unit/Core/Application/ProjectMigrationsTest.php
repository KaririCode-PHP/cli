<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Integration\ProjectMigrations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectMigrations::class)]
final class ProjectMigrationsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kariri migrations ' . bin2hex(random_bytes(8));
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
    public function routesOnlyTheOrmCommandsAndTheirHelp(): void
    {
        foreach (['make:migration', 'migrate', 'migrate:status', 'migrate:rollback'] as $command) {
            self::assertTrue(ProjectMigrations::supports([$command]));
        }
        self::assertTrue(ProjectMigrations::supports(['--no-interaction', 'migrate', '--dry-run']));
        self::assertTrue(ProjectMigrations::supports(['help', 'migrate']));
        self::assertFalse(ProjectMigrations::supports(['--version', 'migrate']));
        self::assertFalse(ProjectMigrations::supports(['make:entity', 'migrate']));
        self::assertFalse(ProjectMigrations::supports([]));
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
    public function dispatchReturnsTheProjectConsoleExitStatus(): void
    {
        file_put_contents($this->root . '/bin/console', '<?php exit(9);');

        self::assertSame(9, ProjectMigrations::dispatch($this->root, ['migrate:status']));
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
