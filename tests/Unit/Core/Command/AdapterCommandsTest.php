<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Contract\BindingSource;
use KaririCode\Cli\Contract\ComplianceEngine;
use KaririCode\Cli\Contract\DiagnosticsSource;
use KaririCode\Cli\Contract\RouteSource;
use KaririCode\Cli\Contract\SyntaxTreeDumper;
use KaririCode\Cli\Core\Command\Check\CheckArfaCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectAstCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectContainerCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectDiagnosticsCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectRouterCommand;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Core\Inspector\ContainerInspector;
use KaririCode\Cli\Core\Inspector\RouterInspector;
use KaririCode\Cli\Core\Template\OutputRenderer;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Cli\ValueObject\BindingEntry;
use KaririCode\Cli\ValueObject\InspectionResult;
use KaririCode\Cli\ValueObject\RouteEntry;
use KaririCode\Console\Core\Application;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Console\ValueObject\CommandResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;

/** The inspect commands with their adapters in place, and the input the inference engine accepts. */
#[CoversClass(InspectAstCommand::class)]
#[CoversClass(InspectDiagnosticsCommand::class)]
#[CoversClass(InspectContainerCommand::class)]
#[CoversClass(InspectRouterCommand::class)]
#[CoversClass(RouterInspector::class)]
#[CoversClass(CheckArfaCommand::class)]
#[CoversClass(FieldInferenceEngine::class)]
final class AdapterCommandsTest extends TestCase
{
    private RecordingOutput $output;

    #[Test]
    public function inspectAstDumpsThroughTheAdapter(): void
    {
        $dumper = new class implements SyntaxTreeDumper {
            /** @var list<array{string, string, bool}> */
            public array $calls = [];

            public function dump(string $file, string $format, bool $withPositions): string
            {
                $this->calls[] = [basename($file), $format, $withPositions];

                return 'TREE';
            }
        };
        $application = self::application(new InspectAstCommand($dumper));

        self::assertSame(ExitCode::Success, $this->runOn($application, 'inspect:ast', ['format' => 'json', 'show-positions' => true], ['file' => __FILE__])->exitCode);
        self::assertSame(['TREE'], $this->output->lines);
        self::assertSame([[basename(__FILE__), 'json', true]], $dumper->calls);

        self::assertSame(ExitCode::Invalid, $this->runOn($application, 'inspect:ast', [], ['file' => __DIR__ . '/missing.php'])->exitCode);
        self::assertSame(['<e>✗ The file does not exist or is not readable.</e>'], $this->output->lines);
    }

    #[Test]
    public function inspectAstReportsAnAdapterFailure(): void
    {
        $dumper = new class implements SyntaxTreeDumper {
            public function dump(string $file, string $format, bool $withPositions): string
            {
                throw WriteFailedException::fileNotWritten('x');
            }
        };

        self::assertSame(ExitCode::Failure, $this->runOn(self::application(new InspectAstCommand($dumper)), 'inspect:ast', [], ['file' => __FILE__])->exitCode);
        self::assertStringContainsString('[CLI_8941]', $this->output->lines[0]);
    }

    #[Test]
    public function inspectDiagnosticsValidatesAndFollowsTheErrorCount(): void
    {
        $source = new class implements DiagnosticsSource {
            public int $errors = 0;

            /** @var list<array{string, int}> */
            public array $calls = [];

            public function diagnose(string $path, string $minimumSeverity, int $maxFiles): InspectionResult
            {
                $this->calls[] = [$minimumSeverity, $maxFiles];

                return new InspectionResult('Diagnostics', [['file' => 'a.php', 'message' => 'm']], ['errors' => $this->errors]);
            }
        };
        $application = self::application(new InspectDiagnosticsCommand(new OutputRenderer(), $source));

        self::assertSame(ExitCode::Invalid, $this->runOn($application, 'inspect:diagnostics', ['severity' => 'fatal'], ['path' => __DIR__])->exitCode);
        self::assertSame(ExitCode::Success, $this->runOn($application, 'inspect:diagnostics', ['severity' => 'WARNING', 'max-files' => '3', 'format' => 'json'], ['path' => __DIR__])->exitCode);
        self::assertTrue(json_validate($this->output->lines[0]));
        $source->errors = 2;
        self::assertSame(ExitCode::Failure, $this->runOn($application, 'inspect:diagnostics', ['max-files' => '-4'], ['path' => __DIR__])->exitCode);
        self::assertSame([['warning', 3], ['info', 0]], $source->calls, 'severity lower-cased, max-files never negative');
    }

    #[Test]
    public function inspectContainerFiltersCaseInsensitively(): void
    {
        $source = new class implements BindingSource {
            public function bindings(): iterable
            {
                yield new BindingEntry('Psr\\Log\\LoggerInterface', 'App\\Log', true);
                yield new BindingEntry('App\\Clock', 'App\\SystemClock');
            }
        };
        $application = self::application(new InspectContainerCommand(new ContainerInspector($source), new OutputRenderer()));

        self::assertSame(ExitCode::Success, $this->runOn($application, 'inspect:container', ['filter' => 'LOGGER', 'format' => 'plain'])->exitCode);
        self::assertSame(['abstract=Psr\\Log\\LoggerInterface | concrete=App\\Log | singleton=yes'], $this->output->lines);
        $this->runOn($application, 'inspect:container', ['format' => 'plain']);
        self::assertSame(['abstract=App\\Clock | concrete=App\\SystemClock | singleton=no', 'abstract=Psr\\Log\\LoggerInterface | concrete=App\\Log | singleton=yes'], $this->output->lines, 'sorted by abstract');
    }

    #[Test]
    public function inspectRouterCombinesFiltersWithoutChangingTheRouteTotals(): void
    {
        $source = new class implements RouteSource {
            public function routes(): iterable
            {
                yield new RouteEntry(method: 'post', path: '/Catalog/Books', handler: 'Books::create', name: 'books.create');
                yield new RouteEntry(method: 'get', path: '/health', handler: 'Health::get');
                yield new RouteEntry(method: 'GET', path: '/Catalog/Books/{id}', handler: 'Books::show', name: 'books.show');
                yield new RouteEntry(method: 'HEAD', path: '/Catalog/Books', handler: 'Books::head');
            }
        };
        $application = self::application(new InspectRouterCommand(new RouterInspector($source), new OutputRenderer()));
        $summary     = ['total' => 4, 'GET' => 2, 'HEAD' => 1, 'POST' => 1, 'showing' => 1];

        self::assertSame(ExitCode::Success, $this->runOn($application, 'inspect:router', ['method' => 'gEt', 'path' => 'catalog/BOOKS', 'format' => 'json'])->exitCode);
        self::assertCount(1, $this->output->lines);
        self::assertSame([
            'component' => 'Router',
            'summary'   => $summary,
            'rows'      => [['method' => 'GET', 'path' => '/Catalog/Books/{id}', 'handler' => 'Books::show', 'name' => 'books.show']],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
        self::assertStringContainsString('"rows": [', $this->output->lines[0]);

        self::assertSame(ExitCode::Success, $this->runOn($application, 'inspect:router', ['method' => 'POST', 'path' => 'health', 'format' => 'json'])->exitCode);
        self::assertSame([
            'component' => 'Router',
            'summary'   => [...$summary, 'showing' => 0],
            'rows'      => [],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function inspectRouterDistinguishesNoAdapterFromAnEmptyRouteTable(): void
    {
        $application = self::application(new InspectRouterCommand(new RouterInspector(), new OutputRenderer()));
        self::assertSame(ExitCode::Success, $this->runOn($application, 'inspect:router', ['format' => 'json'])->exitCode);
        self::assertSame([
            'component' => 'Router',
            'summary'   => ['status' => 'No RouteSource registered (ADR-011)', 'showing' => 0],
            'rows'      => [],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function checkArfaListsOnlyTheThresholdAndWarnsOnP1(): void
    {
        $dir = sys_get_temp_dir() . '/kcli-arfa-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/A.php', "<?php\n\ndeclare(strict_types=1);\n\n/**\n * Role.\n *\n * Preconditions: none.\n * Thread-safety: n/a.\n * Side effects: none.\n *\n * Example:\n *   x();\n *\n * References: none.\n */\nfinal class A\n{\n    private const LIMIT = 3;\n}\n");

        try {
            $application = self::application(new CheckArfaCommand(new OutputRenderer()));
            self::assertSame(ExitCode::Success, $this->runOn($application, 'check:arfa', ['path' => $dir, 'format' => 'plain'])->exitCode);
            self::assertCount(1, $this->output->lines);
            self::assertStringStartsWith('code=V11 | severity=P1', $this->output->lines[0]);

            $this->runOn($application, 'check:arfa', ['path' => $dir, 'format' => 'plain', 'severity' => 'P0']);
            self::assertSame([], $this->output->lines, 'P0 threshold hides P1 rows');

            $this->runOn($application, 'check:arfa', ['path' => $dir]);
            self::assertStringContainsString('<comment>⚠ 1 P1 violation(s) — review recommended</comment>', implode("\n", $this->output->lines));

            file_put_contents($dir . '/A.php', "<?php\n\ndeclare(strict_types=1);\n\n/**\n * Role.\n *\n * Preconditions: none.\n * Thread-safety: n/a.\n * Side effects: none.\n *\n * Example:\n *   x();\n *\n * References: none.\n */\nfinal class A {}\n");
            self::assertSame(ExitCode::Success, $this->runOn($application, 'check:arfa', ['path' => $dir, 'fail-on-p1' => true])->exitCode, 'a clean tree passes --fail-on-p1');
        } finally {
            unlink($dir . '/A.php');
            rmdir($dir);
        }
    }

    /**
     * @param list<array<string, scalar|null>> $rows
     * @param array<string, scalar|null> $summary
     */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('invalidArfaReports')]
    public function checkArfaDoesNotPublishAnInvalidVerdict(array $rows, array $summary): void
    {
        $engine = $this->createStub(ComplianceEngine::class);
        $engine->method(PropertyHook::get('name'))->willReturn('adapter');
        $engine->method('scan')->willReturn(new InspectionResult(componentName: 'ARFA', rows: $rows, summary: $summary));
        $application = self::application(new CheckArfaCommand(new OutputRenderer(), $engine));

        $result = $this->runOn($application, 'check:arfa', ['format' => 'json', 'severity' => 'P0']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertCount(1, $this->output->lines);
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([
            'component' => 'ARFA',
            'summary'   => ['status' => 'INCOMPLETE', 'error' => 'Missing or inconsistent static scan evidence.', 'engine' => 'adapter', 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
            'rows'      => [],
        ], $report);
    }

    /** @return iterable<string, array{list<array<string, scalar|null>>, array<string, scalar|null>}> */
    public static function invalidArfaReports(): iterable
    {
        $clean    = ['files_scanned' => 1, 'p0_violations' => 0, 'p1_violations' => 0, 'total' => 0, 'status' => 'NO STATIC VIOLATIONS DETECTED'];
        $p1       = ['severity' => 'P1', 'code' => 'V11', 'file' => 'A.php', 'line' => '1', 'message' => 'Finding'];
        $findings = [...$clean, 'p1_violations' => 1, 'total' => 1, 'status' => 'VIOLATIONS FOUND'];

        yield 'missing counters' => [[], ['status' => $clean['status']]];
        yield 'explicit failure' => [[], [...$clean, 'status' => 'INCOMPLETE']];
        yield 'null error marker' => [[], [...$clean, 'error' => null]];
        yield 'empty source tree' => [[], [...$clean, 'files_scanned' => 0]];
        yield 'negative counter' => [[], [...$clean, 'p0_violations' => -1]];
        yield 'numeric string' => [[], [...$clean, 'p1_violations' => '0']];
        yield 'missing total' => [[], array_diff_key($clean, ['total' => true])];
        yield 'wrong total' => [[], [...$clean, 'total' => 1]];
        yield 'hidden finding cannot be removed before validation' => [[$p1], $clean];
        yield 'missing finding' => [[], $findings];
        yield 'wrong severity count' => [[[...$p1, 'severity' => 'P0']], $findings];
        yield 'unknown severity' => [[[...$p1, 'severity' => 'P2']], $findings];
        yield 'missing severity' => [[array_diff_key($p1, ['severity' => true])], $findings];
        yield 'misleading status' => [[$p1], [...$findings, 'status' => $clean['status']]];
        yield 'invalid line' => [[[...$p1, 'line' => '0']], $findings];
        yield 'nondecimal line' => [[ [...$p1, 'line' => '1e2'] ], $findings];
        yield 'nonstring line' => [[ [...$p1, 'line' => 1] ], $findings];
        yield 'blank message' => [[ [...$p1, 'message' => ' '] ], $findings];
        yield 'missing file' => [[array_diff_key($p1, ['file' => true])], $findings];
        yield 'missing code' => [[array_diff_key($p1, ['code' => true])], $findings];
        yield 'noninteger file count' => [[], [...$clean, 'files_scanned' => '1']];
    }

    #[Test]
    public function checkArfaKeepsTheFilteredRowsAJsonList(): void
    {
        $first   = ['code' => 'V11', 'severity' => 'P1', 'file' => 'A.php', 'line' => '5', 'message' => 'Review'];
        $second  = ['code' => 'V01', 'severity' => 'P0', 'file' => 'B.php', 'line' => '1', 'message' => 'Blocking'];
        $summary = ['files_scanned' => 2, 'p0_violations' => 1, 'p1_violations' => 1, 'total' => 2, 'status' => 'VIOLATIONS FOUND', 'engine' => 'adapter'];
        $engine  = $this->createStub(ComplianceEngine::class);
        $engine->method('scan')->willReturn(new InspectionResult(componentName: 'ARFA', rows: [$first, $second], summary: $summary));
        $application = self::application(new CheckArfaCommand(new OutputRenderer(), $engine));

        $result = $this->runOn($application, 'check:arfa', ['format' => 'json', 'severity' => 'P0']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertSame([
            'component' => 'ARFA',
            'summary'   => [...$summary, 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
            'rows'      => [$second],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
        self::assertStringContainsString('"rows": [', $this->output->lines[0]);
    }

    #[Test]
    public function fieldTokensAreTrimmedAndNamesMatchRulesInAnyCase(): void
    {
        $engine = new FieldInferenceEngine();

        $email = $engine->parseAndEnrich(' Email : string ');
        self::assertSame('Email', $email->name);
        self::assertSame(['NotBlank', 'Email'], $email->validators, 'the name rule applies whatever the case');
        self::assertSame(['Trim', 'Lowercase'], $email->sanitizers);

        $byType = $engine->parseAndEnrich('contact:email');
        self::assertSame(['Email'], $byType->validators, 'the type rule applies when no name rule does');

        $named = $engine->parseAndEnrich('cpf:email');
        self::assertSame(['NotBlank', 'Cpf'], $named->validators, 'a name rule wins over the type rule');
        self::assertSame(['Trim', 'Digits'], $named->sanitizers);

        self::assertSame('String', $engine->parseAndEnrich('note:string:extra')->type->name, 'only the first colon separates the type');
    }

    private static function application(\KaririCode\Console\Contract\Command $command): Application
    {
        return ConsoleServiceProvider::buildApplication()->add($command);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $arguments
     */
    private function runOn(Application $application, string $command, array $options = [], array $arguments = []): CommandResult
    {
        $this->output = new RecordingOutput();

        return $application->run($command, new ArrayInput($arguments, $options), $this->output);
    }
}
