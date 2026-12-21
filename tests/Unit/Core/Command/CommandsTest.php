<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Cache\BuildCacheCommand;
use KaririCode\Cli\Core\Command\Check\CheckArfaCommand;
use KaririCode\Cli\Core\Command\Check\CheckEcosystemCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectAstCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectContainerCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectDiagnosticsCommand;
use KaririCode\Cli\Core\Command\Make\MakeEntityCommand;
use KaririCode\Cli\Core\Command\Make\MakeOperationCommand;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Console\Core\Application;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The commands run through a real console Application: what they print and
 * the ExitCode they return, including status 2 (Invalid) where the CLI
 * documents it.
 */
#[CoversClass(BuildCacheCommand::class)]
#[CoversClass(CheckArfaCommand::class)]
#[CoversClass(CheckEcosystemCommand::class)]
#[CoversClass(MakeEntityCommand::class)]
#[CoversClass(MakeOperationCommand::class)]
#[CoversClass(InspectAstCommand::class)]
#[CoversClass(InspectDiagnosticsCommand::class)]
#[CoversClass(InspectContainerCommand::class)]
final class CommandsTest extends TestCase
{
    private const string DOC = "/**\n * Role.\n *\n * Preconditions: none.\n * Thread-safety: n/a.\n * Side effects: none.\n *\n * Example:\n *   x();\n *\n * References: none.\n */\n";

    private string $dir;

    private Application $application;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/kcli-commands-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->application = CliServiceProvider::buildApplication();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    #[Test]
    public function checkArfaFailsOnP0AndPassesWithOnlyP1(): void
    {
        file_put_contents($this->dir . '/A.php', "<?php\n\n" . self::DOC . "final class A {}\n");
        self::assertSame(ExitCode::Failure, $this->runCommand('check:arfa', ['path' => $this->dir])->exitCode);
        self::assertStringContainsString('P0 violation(s)', implode("\n", $this->output->lines));

        file_put_contents($this->dir . '/A.php', "<?php\n\ndeclare(strict_types=1);\n\n" . self::DOC . "final class A\n{\n    private const LIMIT = 3;\n}\n");
        self::assertSame(ExitCode::Success, $this->runCommand('check:arfa', ['path' => $this->dir])->exitCode, 'P1 alone passes');
        self::assertSame(ExitCode::Invalid, $this->runCommand('check:arfa', ['path' => $this->dir, 'fail-on-p1' => true])->exitCode, 'status 2 with --fail-on-p1');
        $hidden = $this->runCommand('check:arfa', ['path' => $this->dir, 'severity' => 'P0', 'fail-on-p1' => true, 'format' => 'json']);
        self::assertSame(ExitCode::Invalid, $hidden->exitCode, 'The display threshold does not change the verdict.');
        self::assertSame([
            'component' => 'ARFA 1.3 / Spec V4.3.3 compliance',
            'summary'   => ['files_scanned' => 1, 'p0_violations' => 0, 'p1_violations' => 1, 'total' => 1, 'status' => 'VIOLATIONS FOUND', 'engine' => 'regex'],
            'rows'      => [],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(ExitCode::Success, $this->runCommand('check:arfa', ['path' => $this->dir, 'severity' => 'P0'])->exitCode);

        file_put_contents($this->dir . '/A.php', "<?php\n\ndeclare(strict_types=1);\n\n" . self::DOC . "final class A {}\n");
        self::assertSame(ExitCode::Success, $this->runCommand('check:arfa', ['path' => $this->dir])->exitCode);
        self::assertStringContainsString('behavioral conformance not assessed', implode("\n", $this->output->lines));
    }

    #[Test]
    public function checkArfaKeepsMachineFormatsParseable(): void
    {
        file_put_contents($this->dir . '/A.php', "<?php\n\n" . self::DOC . "final class A {}\n");

        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'format' => 'json']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertCount(1, $this->output->lines);
        self::assertTrue(json_validate($this->output->lines[0]));
    }

    #[Test]
    #[DataProvider('invalidPhpSources')]
    public function checkArfaReportsAnIncompleteSourceScan(string $source): void
    {
        file_put_contents($this->dir . '/A.php', $source);

        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'format' => 'json']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertCount(1, $this->output->lines);
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([
            'component' => 'ARFA 1.3 / Spec V4.3.3 compliance',
            'summary'   => ['status' => 'INCOMPLETE', 'error' => 'Unreadable or invalid PHP source: A.php', 'engine' => 'regex'],
            'rows'      => [],
        ], $report);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPhpSources(): iterable
    {
        yield 'empty file' => [''];
        yield 'inline text' => ['This is not PHP.'];
        yield 'invalid syntax' => ["<?php\ndeclare(strict_types=1);\nfunction broken("];
    }

    #[Test]
    public function checkArfaRejectsAMissingDirectory(): void
    {
        self::assertSame(ExitCode::Failure, $this->runCommand('check:arfa', ['path' => $this->dir . '/missing'])->exitCode);
        self::assertStringContainsString('Directory not found', implode("\n", $this->output->lines));
    }

    #[Test]
    public function checkEcosystemJudgesTheLockAgainstTheLine(): void
    {
        $this->writeLock(
            [['name' => 'kariricode/contract', 'version' => 'v2.12.1'], ['name' => 'kariricode/console', 'version' => 'v4.5.0'], ['name' => 'kariricode/cache', 'version' => 'dev-main']],
            [['name' => 'kariricode/processor-pipeline', 'version' => '3.0.0']],
        );

        $result = $this->runInDir('check:ecosystem', ['json' => true]);
        $rows   = json_decode($this->output->lines[0], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($rows);
        $status = array_column($rows, 'status', 'package');

        self::assertSame(ExitCode::Failure, $result->exitCode, 'console 4.5.0 is below 4.6.0');
        self::assertSame('OK', $status['kariricode/contract']);
        self::assertSame('OUTDATED', $status['kariricode/console']);
        self::assertSame('DEV', $status['kariricode/cache']);
        self::assertSame('OK', $status['kariricode/processor-pipeline'], 'packages-dev is read');
        self::assertSame('NOT INSTALLED', $status['kariricode/router']);
        self::assertSame(['package' => 'kariricode/contract', 'installed' => '2.12.1', 'minimum' => '2.12.0', 'status' => 'OK'], $rows[0]);

        $this->writeLock([['name' => 'kariricode/contract', 'version' => 'v2.12.0'], ['name' => 'kariricode/console', 'version' => 'v4.6.0']], []);
        self::assertSame(ExitCode::Success, $this->runInDir('check:ecosystem')->exitCode);
        $text = implode("\n", $this->output->lines);
        self::assertStringContainsString('<info>OK</info>', $text);
        self::assertStringContainsString('<comment>NOT INSTALLED</comment>', $text);
        self::assertStringContainsString('All comparable packages meet', $text);
    }

    #[Test]
    public function unknownPackageCannotPassAsVerified(): void
    {
        $this->writeLock([['name' => 'kariricode/framework', 'version' => 'v4.4.0']], []);
        self::assertSame(ExitCode::Success, $this->runInDir('check:ecosystem')->exitCode);
        self::assertStringContainsString('kariricode/framework', implode("\n", $this->output->lines));
        $this->writeLock([['name' => 'kariricode/unknown', 'version' => 'v1.0.0']], []);
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem')->exitCode);
        self::assertStringContainsString('UNKNOWN', implode("\n", $this->output->lines));
    }

    #[Test]
    public function profileRejectsMissingInvalidUnknownAndDevelopmentGraphs(): void
    {
        $options = ['profile' => 'orders-v1', 'json' => true];
        self::assertSame(ExitCode::Invalid, $this->runInDir('check:ecosystem', ['profile' => 'other'])->exitCode);
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem', $options)->exitCode);
        self::assertStringContainsString('MISSING', $this->output->lines[0]);
        file_put_contents($this->dir . '/composer.lock', '{');
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem', $options)->exitCode);
        self::assertStringContainsString('INVALID', $this->output->lines[0]);
        $this->writeLock([
            ['name' => 'kariricode/contract', 'version' => '2.12.0'],
            ['name' => 'kariricode/http', 'version' => 'dev-main'],
            ['name' => 'kariricode/unknown', 'version' => '1.0.0'],
        ], [['name' => 'kariricode/framework', 'version' => '4.4.0']]);
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem', ['profile' => 'orders-v1'])->exitCode);
        $text = implode("\n", $this->output->lines);
        foreach (['contract OUTDATED', 'http DEV', 'framework MISSING', 'unknown UNKNOWN', 'composer.lock', 'UNVERIFIED'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
    }

    #[Test]
    public function checkEcosystemTableIsPinned(): void
    {
        $this->writeLock([['name' => 'kariricode/contract', 'version' => 'v2.12.1'], ['name' => 'kariricode/console', 'version' => 'v4.5.0'], ['name' => 'kariricode/cache', 'version' => '4.1.x-dev']], []);

        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem')->exitCode);
        $rule = '  ' . str_repeat('─', 70);
        self::assertSame([
            '',
            '  <comment>KaririCode Ecosystem — Spec V4.3.3 / ARFA 1.3 line</comment>',
            $rule,
            '  PACKAGE                                  INSTALLED    MINIMUM      STATUS',
            $rule,
            '  kariricode/contract                      2.12.1       2.12.0       <info>OK</info>',
            '  kariricode/exception                     —            2.0.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/class-discovery               —            2.0.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/property-inspector            —            3.0.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/processor-pipeline            —            3.0.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/cache                         4.1.x-dev    4.1.0        <comment>DEV</comment>',
            '  kariricode/console                       4.5.0        4.6.0        <e>OUTDATED</e>',
            '  kariricode/router                        —            4.1.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/database                      —            4.4.0        <comment>NOT INSTALLED</comment>',
            '',
            '<e>✗ 1 package(s) below the minimum or unknown to this CLI.</e>',
        ], $this->output->lines);
    }

    #[Test]
    public function checkEcosystemJsonIsPrettyAndUnescaped(): void
    {
        $this->writeLock([['name' => 'kariricode/contract', 'version' => 'v2.12.0']], []);

        self::assertSame(ExitCode::Success, $this->runInDir('check:ecosystem', ['json' => true])->exitCode, 'nothing below its minimum');
        self::assertCount(1, $this->output->lines);
        self::assertStringStartsWith("[\n    {\n        \"package\": \"kariricode/contract\",\n        \"installed\": \"2.12.0\",", $this->output->lines[0]);
        self::assertStringContainsString('"installed": "—"', $this->output->lines[0]);
    }

    #[Test]
    public function checkEcosystemReportsAMissingOrBrokenLock(): void
    {
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem')->exitCode);
        self::assertSame(['<e>composer.lock not found — run from the project root after composer install.</e>'], $this->output->lines);

        file_put_contents($this->dir . '/composer.lock', '{"packages": [');
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem')->exitCode);
        self::assertStringContainsString('not valid JSON', implode("\n", $this->output->lines));

        file_put_contents($this->dir . '/composer.lock', '"text"');
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem')->exitCode);
        self::assertSame(['<e>composer.lock has an unexpected structure.</e>'], $this->output->lines);

        $this->writeLock([['name' => 'kariricode/console', 'version' => '4.1.0']], []);
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem')->exitCode);
        self::assertStringContainsString('1 package(s) below the minimum', implode("\n", $this->output->lines));
    }

    #[Test]
    public function checkEcosystemKeepsLockErrorsAsOneJsonObject(): void
    {
        $options = ['json' => true];
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem', $options)->exitCode);
        self::assertCount(1, $this->output->lines);
        self::assertSame(['error' => 'composer.lock not found — run from the project root after composer install.'], json_decode($this->output->lines[0], true, 512, JSON_THROW_ON_ERROR));

        foreach ([
            ['{', 'composer.lock is not valid JSON.'],
            ['[]', 'composer.lock has an unexpected structure.'],
            ['{}', 'composer.lock has an unexpected structure.'],
            ['{"packages":{}}', 'composer.lock has an unexpected structure.'],
            ['{"packages":[],"packages-dev":null}', 'composer.lock has an unexpected structure.'],
            ['{"packages":[{"name":"kariricode/contract"}]}', 'composer.lock has an unexpected structure.'],
            ['{"packages":[],"packages-dev":["not a package"]}', 'composer.lock has an unexpected structure.'],
            ['{"packages":[],"packages-dev":[]}', 'composer.lock contains no KaririCode packages.'],
            ['{"packages":[{"name":"psr/container","version":"2.0.2"}]}', 'composer.lock contains no KaririCode packages.'],
        ] as [$lock, $error]) {
            file_put_contents($this->dir . '/composer.lock', $lock);
            self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem', $options)->exitCode, $lock);
            self::assertCount(1, $this->output->lines);
            self::assertSame(['error' => $error], json_decode($this->output->lines[0], true, 512, JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    public function makeEntityDryRunPrintsWithoutWriting(): void
    {
        $result = $this->runCommand('make:entity', ['path' => $this->dir, 'fields' => 'email:email', 'dry-run' => true], ['name' => 'customer']);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertSame([], glob($this->dir . '/*') ?: []);
        self::assertStringContainsString('final class Customer', implode("\n", $this->output->lines));
    }

    #[Test]
    public function makeEntityReportsAnInvalidName(): void
    {
        $result = $this->runCommand('make:entity', ['path' => $this->dir], ['name' => 'class']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertStringContainsString('[CLI_8900]', implode("\n", $this->output->lines));
    }

    #[Test]
    public function makeEntityPrintsThePathOfAnExistingFileOnTheNextLine(): void
    {
        self::assertSame(ExitCode::Success, $this->runCommand('make:entity', ['path' => $this->dir], ['name' => 'Customer'])->exitCode);
        self::assertSame(ExitCode::Failure, $this->runCommand('make:entity', ['path' => $this->dir], ['name' => 'Customer'])->exitCode);

        self::assertSame([
            '<e>✗ [CLI_8940] A file already exists at the target path; pass --force to replace it.</e>',
            '  ' . $this->dir . '/Customer.php',
        ], $this->output->lines);
    }

    #[Test]
    public function inspectCommandsWithoutAdaptersFail(): void
    {
        self::assertSame(ExitCode::Failure, $this->runCommand('inspect:ast', [], ['file' => __FILE__])->exitCode);
        self::assertStringContainsString('SyntaxTreeDumper', implode("\n", $this->output->lines));
        self::assertSame(ExitCode::Failure, $this->runCommand('inspect:diagnostics', [], ['path' => $this->dir])->exitCode);
        self::assertSame(ExitCode::Success, $this->runCommand('inspect:container', ['format' => 'plain'])->exitCode, 'no BindingSource: an empty report');
    }

    #[Test]
    public function buildOnlyPublishesAValidDigestFromASuccessfulProcess(): void
    {
        self::assertSame(ExitCode::Invalid, $this->runInDir('cache:build')->exitCode);
        $path = $this->dir . '/app.php';
        file_put_contents($path, '<?php echo "invalid";');
        self::assertSame(ExitCode::Failure, $this->runInDir('cache:build')->exitCode);
        file_put_contents($path, '<?php echo hash("sha256", $argv[1]); exit(1);');
        self::assertSame(ExitCode::Failure, $this->runInDir('cache:build')->exitCode);
        file_put_contents($path, '<?php echo hash("sha256", $argv[1]);');
        self::assertSame(ExitCode::Success, $this->runInDir('cache:build')->exitCode);
        self::assertSame([hash('sha256', 'build')], $this->output->lines);
    }

    #[Test]
    public function operationSelectionPreviewAndConflict(): void
    {
        $cwd = (string) getcwd();
        chdir($this->dir);
        $path = 'operation-CotarPedido';
        $args = ['name' => 'CotarPedido'];
        $all  = ['http' => true, 'console' => true, 'test' => true];
        try {
            foreach (['../Bad', 'bad', 'A-', 'X' . str_repeat('x', 64)] as $invalid) {
                self::assertSame(ExitCode::Invalid, $this->runCommand('make:operation', [], ['name' => $invalid])->exitCode);
            }
            self::assertSame(ExitCode::Success, $this->runCommand('make:operation', ['dry-run' => true], $args)->exitCode);
            self::assertSame([$path . '/action.php'], $this->output->lines);
            self::assertDirectoryDoesNotExist($path);
            self::assertSame(ExitCode::Success, $this->runCommand('make:operation', $all, $args)->exitCode);
            foreach (['action', 'http', 'console', 'test'] as $file) {
                self::assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n\n", file_get_contents($path . '/' . $file . '.php') ?: '');
            }
            self::assertSame('/v1/CotarPedido', require $this->dir . '/' . $path . '/http.php');
            self::assertSame('CotarPedido', require $this->dir . '/' . $path . '/console.php');
            require $this->dir . '/' . $path . '/test.php';
            file_put_contents($path . '/action.php', 'edited');
            self::assertSame(ExitCode::Failure, $this->runCommand('make:operation', $all, $args)->exitCode);
            self::assertSame('edited', file_get_contents($path . '/action.php'));
        } finally {
            array_map(unlink(...), glob($path . '/*') ?: []);
            if (is_dir($path)) {
                rmdir($path);
            }
            chdir($cwd);
        }
    }

    private RecordingOutput $output;

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $arguments
     */
    private function runCommand(string $command, array $options = [], array $arguments = []): \KaririCode\Console\ValueObject\CommandResult
    {
        $this->output = new RecordingOutput();

        return $this->application->run($command, new ArrayInput($arguments, $options), $this->output);
    }

    /**
     * @param list<mixed> $packages
     * @param list<mixed> $devPackages
     */
    private function writeLock(array $packages, array $devPackages): void
    {
        file_put_contents($this->dir . '/composer.lock', json_encode(['packages' => $packages, 'packages-dev' => $devPackages], JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $options
     * @phpstan-impure
     */
    private function runInDir(string $command, array $options = []): \KaririCode\Console\ValueObject\CommandResult
    {
        $cwd = (string) getcwd();
        chdir($this->dir);

        try {
            return $this->runCommand($command, $options);
        } finally {
            chdir($cwd);
        }
    }
}
