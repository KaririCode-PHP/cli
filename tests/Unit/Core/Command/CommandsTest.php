<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Cache\BuildCacheCommand;
use KaririCode\Cli\Core\Command\Check\CheckArfaCommand;
use KaririCode\Cli\Core\Command\Check\CheckEcosystemCommand;
use KaririCode\Cli\Core\Command\Check\OrdersProfile;
use KaririCode\Cli\Core\Command\Inspect\InspectAstCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectContainerCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectDiagnosticsCommand;
use KaririCode\Cli\Core\Command\Make\MakeEntityCommand;
use KaririCode\Cli\Core\Command\Make\MakeOperationCommand;
use KaririCode\Cli\Core\Inspector\PhpSourceTreeScan;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Cli\Integration\Parser\AstComplianceEngine;
use KaririCode\Cli\Integration\Parser\AstRuleVisitor;
use KaririCode\Cli\Integration\ProjectInspection;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Console\Core\Application;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The commands run through a real console Application: what they print and
 * the ExitCode they return, including status 2 (Invalid) where the CLI
 * documents it.
 */
#[CoversClass(BuildCacheCommand::class)]
#[CoversClass(CheckArfaCommand::class)]
#[CoversClass(AstComplianceEngine::class)]
#[CoversClass(AstRuleVisitor::class)]
#[CoversClass(PhpSourceTreeScan::class)]
#[CoversClass(CheckEcosystemCommand::class)]
#[CoversClass(OrdersProfile::class)]
#[CoversClass(ProjectInspection::class)]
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
            'summary'   => ['files_scanned' => 1, 'p0_violations' => 0, 'p1_violations' => 1, 'total' => 1, 'status' => 'VIOLATIONS FOUND', 'engine' => 'regex', 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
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

    #[Group('fail-closed')]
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
            'summary'   => ['status' => 'INCOMPLETE', 'error' => 'Unreadable or invalid PHP source: A.php', 'engine' => 'regex', 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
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

    #[Group('fail-closed')]
    #[Test]
    public function checkArfaRejectsAMissingDirectory(): void
    {
        self::assertSame(ExitCode::Failure, $this->runCommand('check:arfa', ['path' => $this->dir . '/missing'])->exitCode);
        self::assertStringContainsString('Directory not found', implode("\n", $this->output->lines));
    }

    #[Test]
    public function astReportsPublicConversionsAndOnlyHooksOwnedByReadonlyClasses(): void
    {
        file_put_contents($this->dir . '/Example.php', <<<'SOURCE'
<?php
declare(strict_types=1);
readonly class Order {
    public string $id { get => 'id'; }
    public function toArray(): array { return []; }
    public static function FROMARRAY(array $data): self { return new self(); }
}
class Adapter {
    public string $id { get => 'id'; }
    private function toArray(): array { return []; }
    protected static function fromArray(): void {}
    // public function toArray()
}
SOURCE);

        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json', 'severity' => 'P0']);
        self::assertSame(ExitCode::Failure, $result->exitCode);
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertIsArray($report['rows']);
        self::assertSame(['V14' => '4', 'V04a' => '5', 'V04b' => '6'], array_column($report['rows'], 'line', 'code'));
        self::assertCount(3, $report['rows']);
    }

    #[Test]
    public function domainScopeChecksNamedTypesInExactNamespaceSegmentsOnly(): void
    {
        file_put_contents($this->dir . '/Domain.php', <<<'SOURCE'
<?php
declare(strict_types=1);
namespace App\Domain;
interface OrderProjection {
    public function toArray(): array;
}
SOURCE);
        file_put_contents($this->dir . '/Mixed.php', <<<'SOURCE'
<?php
declare(strict_types=1);
namespace App\Domain\Orders {
    final class Order {
        public static function FrOmArRaY(array $data): self { return new self(); }
        public function jsonSerialize(): array { return []; }
        private function toArray(): array { return []; }
        public function collaborator(): object {
            return new class { public function toArray(): array { return []; } };
        }
    }
}
namespace App\DomainAdapters {
    final class OrderDto { public function toArray(): array { return []; } }
}
namespace {
    final class TransportMap { public function toArray(): array { return []; } }
}
SOURCE);
        $result = $this->runCommand('check:arfa', [
            'path' => $this->dir, 'engine' => 'ast', 'format' => 'json', 'domain-namespace' => '\App\domain',
        ]);
        self::assertSame(ExitCode::Failure, $result->exitCode);
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertIsArray($report['summary']);
        self::assertIsArray($report['rows']);
        self::assertSame('App\domain', $report['summary']['domain_namespace']);
        self::assertSame(2, $report['summary']['domain_types_scanned']);
        self::assertSame(2, $report['summary']['p0_violations']);
        self::assertSame(1, count(array_keys(array_column($report['rows'], 'code'), 'V07', true)));
        self::assertContains('V09', array_column($report['rows'], 'code'), 'Other static checks still see out-of-scope types.');
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('invalidDomainScopes')]
    public function domainScopeNeverReportsSuccessWhenItsEvidenceIsMissing(string $engine, string $prefix, string $error): void
    {
        file_put_contents($this->dir . '/Domain.php', "<?php declare(strict_types=1); namespace App\\Domain; final class Order {}");
        $result = $this->runCommand('check:arfa', [
            'path' => $this->dir, 'engine' => $engine, 'format' => 'json', 'domain-namespace' => $prefix,
        ]);
        self::assertSame(ExitCode::Failure, $result->exitCode);
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertIsArray($report['summary']);
        self::assertSame('INCOMPLETE', $report['summary']['status']);
        self::assertSame('not-assessed', $report['summary']['behavioral_conformance']);
        $actualError = $report['summary']['error'] ?? null;
        self::assertIsString($actualError);
        self::assertStringContainsString($error, $actualError);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function invalidDomainScopes(): iterable
    {
        yield 'regex cannot classify namespaces' => ['regex', 'App\Domain', 'requires --engine=ast'];
        yield 'scope without any named type' => ['ast', 'Unknown\Domain', 'No named type matched'];
        yield 'wildcard' => ['ast', 'App\*', 'Invalid --domain-namespace'];
        yield 'empty' => ['ast', '', 'Invalid --domain-namespace'];
    }

    #[Test]
    public function astChecksLiteralPatternsThrowsMethodsAndRealMarkers(): void
    {
        file_put_contents($this->dir . '/Rules.php', <<<'SOURCE'
<?php
declare(strict_types=1);
final class Sample {
    public function jsonSerialize(): array { return []; }
}
preg_match('/x$/', 'value');
preg_match(subject: 'text', pattern: '~end$~i');
preg_match('/x$/m', 'value');
preg_match('/x\$/', 'value');
throw new \RuntimeException();
throw new App\Exception();
$text = '// ── fake';
 // ── short
SOURCE);
        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json', 'fail-on-p1' => true]);
        self::assertSame(ExitCode::Invalid, $result->exitCode);
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertIsArray($report['rows']);
        self::assertSame(['V15', 'V07', 'V12', 'V12', 'V16', 'V17'], array_column($report['rows'], 'code'));
        self::assertSame(['3', '4', '6', '7', '10', '13'], array_column($report['rows'], 'line'));
    }

    #[Test]
    public function astReportsStructuresAndCoordinatesAcrossNamespaces(): void
    {
        file_put_contents($this->dir . '/Example.php', <<<'SOURCE'
<?php
declare(strict_types=1);
namespace Alpha {
    final class First
    {
        private const VALUE = 1;
        public function getLabel(): string { return 'x'; }
        private function getSecret(): string { return 'not public'; }
        public function getWithArgument(int $number): int { return $number; }
    }
}
namespace Beta {
    enum Label: string { case X = 'x'; }
    final class Second {}
    final class Third {}
}
SOURCE);

        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json', 'fail-on-p1' => true]);

        self::assertSame(ExitCode::Invalid, $result->exitCode);
        self::assertCount(1, $this->output->lines);
        $missing = 'Type docblock lacks Preconditions:, Thread-safety:, Side effects:, Example:, References: (Spec V4.3.3 §17)';
        self::assertSame([
            'component' => 'ARFA 1.3 / Spec V4.3.3 compliance',
            'summary'   => ['files_scanned' => 1, 'p0_violations' => 0, 'p1_violations' => 8, 'total' => 8, 'status' => 'VIOLATIONS FOUND', 'engine' => 'ast', 'rules' => 'V01,V03,V04a,V04b,V07,V09,V10,V11,V12,V13,V14,V15,V16,V17,V18', 'rules_skipped' => '', 'rules_reserved' => 'V02,V05,V06,V08', 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
            'rows'      => [
                ['code' => 'V15', 'severity' => 'P1', 'file' => 'Example.php', 'line' => '4', 'message' => $missing],
                ['code' => 'V11', 'severity' => 'P1', 'file' => 'Example.php', 'line' => '6', 'message' => 'Untyped class constant'],
                ['code' => 'V13', 'severity' => 'P1', 'file' => 'Example.php', 'line' => '7', 'message' => 'Getter method; expose a property instead'],
                ['code' => 'V03', 'severity' => 'P1', 'file' => 'Example.php', 'line' => '13', 'message' => 'Backed enum: document the external contract that needs the backing (E-003)'],
                ['code' => 'V15', 'severity' => 'P1', 'file' => 'Example.php', 'line' => '13', 'message' => $missing],
                ['code' => 'V09', 'severity' => 'P1', 'file' => 'Example.php', 'line' => '14', 'message' => 'More than one class in one file'],
                ['code' => 'V15', 'severity' => 'P1', 'file' => 'Example.php', 'line' => '14', 'message' => $missing],
                ['code' => 'V15', 'severity' => 'P1', 'file' => 'Example.php', 'line' => '15', 'message' => $missing],
            ],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function astIgnoresTextAndAnonymousClassesForNamedClassRules(): void
    {
        file_put_contents($this->dir . '/Example.php', <<<'SOURCE'
<?php
declare(strict_types=1);
namespace App;
/*
enum Pretend: string { case X = 'x'; }
final class PretendClass {}
public function getFake(): string {}
*/
$text = <<<'TEXT'
final class AnotherPretend {}
private const UNTYPED = 1;
TEXT;
/** Explains this fixture.
 * Preconditions: none.
 * Thread-safety: immutable.
 * Side effects: none.
 * Example: used by this test.
 * References: SPEC-001.
 */
enum Label { case X; }
/** Explains this fixture.
 * Preconditions: none.
 * Thread-safety: immutable.
 * Side effects: none.
 * Example: used by this test.
 * References: SPEC-001.
 */
final class Real { private const int NUMBER = 1; }
$anonymous = new class {};
SOURCE);

        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json', 'fail-on-p1' => true]);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertSame([
            'component' => 'ARFA 1.3 / Spec V4.3.3 compliance',
            'summary'   => ['files_scanned' => 1, 'p0_violations' => 0, 'p1_violations' => 0, 'total' => 0, 'status' => 'NO STATIC VIOLATIONS DETECTED', 'engine' => 'ast', 'rules' => 'V01,V03,V04a,V04b,V07,V09,V10,V11,V12,V13,V14,V15,V16,V17,V18', 'rules_skipped' => '', 'rules_reserved' => 'V02,V05,V06,V08', 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
            'rows'      => [],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(ExitCode::Invalid, $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'regex', 'fail-on-p1' => true])->exitCode);
    }

    #[Test]
    #[DataProvider('invalidStrictDeclarations')]
    public function astRequiresTheStrictTypesDirective(string $source): void
    {
        file_put_contents($this->dir . '/Example.php', $source);

        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertStringContainsString('"code": "V01"', $this->output->lines[0]);
        self::assertStringContainsString('"p0_violations": 1', $this->output->lines[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidStrictDeclarations(): iterable
    {
        yield 'no directive' => ["<?php\nfinal class Example {}"];
        yield 'disabled directive' => ["<?php\ndeclare(strict_types=0);\nfinal class Example {}"];
    }

    #[Test]
    #[DataProvider('strictTypesOneLiterals')]
    public function astAcceptsEquivalentIntegerDirectiveLiterals(string $literal): void
    {
        file_put_contents($this->dir . '/Example.php', "<?php declare(strict_types={$literal});");
        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json']);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertStringContainsString('"p0_violations": 0', $this->output->lines[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function strictTypesOneLiterals(): iterable
    {
        yield 'decimal' => ['1'];
        yield 'octal' => ['0o0_1'];
        yield 'binary' => ['0b0_1'];
        yield 'hexadecimal' => ['0X0_1'];
    }

    #[Group('fail-closed')]
    #[Test]
    public function astRejectsAnInvalidPhpFileWithoutFallingBack(): void
    {
        file_put_contents($this->dir . '/Broken.php', '<?php function broken(');
        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json']);
        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertSame([
            'component' => 'ARFA 1.3 / Spec V4.3.3 compliance',
            'summary'   => ['status' => 'INCOMPLETE', 'error' => 'Unreadable or invalid PHP source: Broken.php', 'engine' => 'ast', 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
            'rows'      => [],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function astFindsObjectParametersButNotObjectReturnTypesOrClassNames(): void
    {
        file_put_contents($this->dir . '/Example.php', <<<'SOURCE'
<?php
declare(strict_types=1);
namespace Demo;
function accepted(\stdClass $value): object { return $value; }
function tooBroad(
    object $plain,
    ?OBJECT $nullable,
    object|null $union,
): void {}
$closure = static fn(object $value): object => $value;
SOURCE);
        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json', 'fail-on-p1' => true]);

        self::assertSame(ExitCode::Invalid, $result->exitCode);
        /** @var array{rows: list<array{code: string, line: string}>} $report */
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['V18', 'V18', 'V18', 'V18'], array_column($report['rows'], 'code'));
        self::assertSame(['6', '7', '8', '10'], array_column($report['rows'], 'line'));
    }

    #[Test]
    public function astReadsOnlyTheAttachedDocblockAndIgnoresFencedExamples(): void
    {
        file_put_contents($this->dir . '/Example.php', <<<'SOURCE'
<?php
declare(strict_types=1);
namespace Demo;
/** A properly documented interface.
Preconditions: none.
Thread-safety: immutable.
Side effects: none.
Example: try the implementing class.
References: SPEC-001.
*/
interface Documented {}
/** Contract with misleading content in a fenced example.
 * Preconditions: supplied by caller.
 * Side effects: none.
 * ~~~~text
 * ~~~
 * Thread-safety: buried in an example.
 * Example: also buried in a fence.
 * @author This line is just example text.
 * ~~~~
 * References: SPEC-001.
 * @since 1.0.0
 */
trait Partial {}
/** @author Actual tag in a bound comment. */
function helper(): void {}
SOURCE);
        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json', 'fail-on-p1' => true]);

        self::assertSame(ExitCode::Invalid, $result->exitCode);
        /** @var array{rows: list<array{code: string, line: string, message: string}>} $report */
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['V10', 'V15', 'V10'], array_column($report['rows'], 'code'));
        self::assertSame(['22', '24', '25'], array_column($report['rows'], 'line'));
        self::assertSame('Type docblock lacks Thread-safety:, Example: (Spec V4.3.3 §17)', $report['rows'][1]['message']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function astDoesNotAcceptThePartialTreeAfterAParserDiagnostic(): void
    {
        // TOKEN_PARSE accepts this token stream, but Parser rejects the readonly property default.
        file_put_contents($this->dir . '/Broken.php', '<?php declare(strict_types=1); final class Broken { public readonly int $value = 1; }');

        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'ast', 'format' => 'json']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertSame([
            'component' => 'ARFA 1.3 / Spec V4.3.3 compliance',
            'summary'   => ['status' => 'INCOMPLETE', 'error' => 'Parser could not complete: Broken.php', 'engine' => 'ast', 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
            'rows'      => [],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
    }

    #[Group('fail-closed')]
    #[Test]
    public function checkArfaRejectsAnUnknownEngine(): void
    {
        $result = $this->runCommand('check:arfa', ['path' => $this->dir, 'engine' => 'unknown', 'format' => 'json']);
        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertSame([
            'component' => 'ARFA static checks',
            'summary'   => ['status' => 'INCOMPLETE', 'error' => 'Unknown static engine. Use configured, regex, or ast.', 'engine' => 'unknown', 'assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'],
            'rows'      => [],
        ], json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function checkEcosystemJudgesTheLockAgainstTheLine(): void
    {
        $this->writeLock(
            [['name' => 'kariricode/contract', 'version' => 'v2.14.2'], ['name' => 'kariricode/console', 'version' => 'v7.0.0'], ['name' => 'kariricode/cache', 'version' => 'dev-main']],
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
        self::assertSame(['package' => 'kariricode/contract', 'installed' => '2.14.2', 'minimum' => '2.14.1', 'status' => 'OK'], $rows[0]);

        $this->writeLock([['name' => 'kariricode/contract', 'version' => 'v2.14.1'], ['name' => 'kariricode/console', 'version' => 'v7.1.0']], []);
        self::assertSame(ExitCode::Success, $this->runInDir('check:ecosystem')->exitCode);
        $text = implode("\n", $this->output->lines);
        self::assertStringContainsString('<info>OK</info>', $text);
        self::assertStringContainsString('<comment>NOT INSTALLED</comment>', $text);
        self::assertStringContainsString('All comparable packages meet', $text);
    }

    #[Test]
    public function unknownPackageCannotPassAsVerified(): void
    {
        $this->writeLock([['name' => 'kariricode/framework', 'version' => 'v6.6.0']], []);
        self::assertSame(ExitCode::Success, $this->runInDir('check:ecosystem')->exitCode);
        self::assertStringContainsString('kariricode/framework', implode("\n", $this->output->lines));
        $this->writeLock([['name' => 'kariricode/unknown', 'version' => 'v1.0.0']], []);
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem')->exitCode);
        self::assertStringContainsString('UNKNOWN', implode("\n", $this->output->lines));
    }

    #[Group('fail-closed')]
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
    public function ordersProfileAcceptsOnlyThePinnedLockBytes(): void
    {
        $pinned = dirname(__DIR__, 4) . '/integration/orders/lowest.lock';
        self::assertFileExists($pinned);
        $lock     = (string) file_get_contents($pinned);
        $digest   = 'af912a385b92a732f490d248822b0f46836a68f956ebe6d86b4c0c91e64a0214';
        $lockPath = $this->dir . '/composer.lock';
        file_put_contents($lockPath, $lock);
        $report = [
            'profile'        => 'orders-v1',
            'manifestSha256' => '890444027af36abafb04abf41b1de923bc711ead1aab9feea9a110ddef2482fd',
            'path'           => realpath($lockPath),
            'lockSha256'     => $digest,
            'variant'        => 'lowest',
            'issues'         => [],
            'action'         => 'Lock matched.',
        ];
        $options = ['profile' => 'orders-v1', 'json' => true];

        self::assertSame(ExitCode::Success, $this->runInDir('check:ecosystem', $options)->exitCode);
        self::assertSame($report, $this->ordersReportWithResolvedPath());

        $drifted = $lock . "\n";
        file_put_contents($lockPath, $drifted);
        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem', $options)->exitCode);
        self::assertSame([
            ...$report,
            'lockSha256' => hash('sha256', $drifted),
            'variant'    => null,
            'action'     => 'Restore a tested composer.lock or validate the new graph in CI.',
        ], $this->ordersReportWithResolvedPath());
    }

    #[Test]
    public function checkEcosystemTableIsPinned(): void
    {
        $this->writeLock([['name' => 'kariricode/contract', 'version' => 'v2.14.2'], ['name' => 'kariricode/console', 'version' => 'v7.0.0'], ['name' => 'kariricode/cache', 'version' => '4.1.x-dev']], []);

        self::assertSame(ExitCode::Failure, $this->runInDir('check:ecosystem')->exitCode);
        $rule = '  ' . str_repeat('─', 70);
        self::assertSame([
            '',
            '  <comment>KaririCode Ecosystem — Spec V4.3.3 / ARFA 1.3 line</comment>',
            $rule,
            '  PACKAGE                                  INSTALLED    MINIMUM      STATUS',
            $rule,
            '  kariricode/contract                      2.14.2       2.14.1       <info>OK</info>',
            '  kariricode/exception                     —            3.0.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/class-discovery               —            2.0.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/property-inspector            —            3.0.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/processor-pipeline            —            3.0.0        <comment>NOT INSTALLED</comment>',
            '  kariricode/cache                         4.1.x-dev    4.1.0        <comment>DEV</comment>',
            '  kariricode/console                       7.0.0        7.1.0        <e>OUTDATED</e>',
            '  kariricode/router                        —            6.0.3        <comment>NOT INSTALLED</comment>',
            '  kariricode/database                      —            4.4.0        <comment>NOT INSTALLED</comment>',
            '',
            '<e>✗ 1 package(s) below the minimum or unknown to this CLI.</e>',
        ], $this->output->lines);
    }

    #[Test]
    public function checkEcosystemJsonIsPrettyAndUnescaped(): void
    {
        $this->writeLock([['name' => 'kariricode/contract', 'version' => 'v2.14.1']], []);

        self::assertSame(ExitCode::Success, $this->runInDir('check:ecosystem', ['json' => true])->exitCode, 'nothing below its minimum');
        self::assertCount(1, $this->output->lines);
        self::assertStringStartsWith("[\n    {\n        \"package\": \"kariricode/contract\",\n        \"installed\": \"2.14.1\",", $this->output->lines[0]);
        self::assertStringContainsString('"installed": "—"', $this->output->lines[0]);
    }

    #[Group('fail-closed')]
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

    #[Group('fail-closed')]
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

    #[Group('fail-closed')]
    #[Test]
    public function makeEntityReportsAnInvalidName(): void
    {
        $result = $this->runCommand('make:entity', ['path' => $this->dir], ['name' => 'class']);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertStringContainsString('[CLI_8900]', implode("\n", $this->output->lines));
    }

    #[Group('fail-closed')]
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
    public function declaredProjectInspectionReportsPresenceWithoutBootingTheAdapter(): void
    {
        $options = ['inspect:router', '--declared'];
        self::assertSame(
            [2, ['ok' => false, 'mode' => 'declared', 'boot' => 'not-run', 'adapter' => 'kariri.inspect.php']],
            $this->declaredInspection($options),
        );

        file_put_contents($this->dir . '/kariri.inspect.php', '<?php echo "booted"; return null;');
        self::assertSame(
            [0, ['ok' => true, 'mode' => 'declared', 'boot' => 'not-run', 'adapter' => 'kariri.inspect.php']],
            $this->declaredInspection($options),
        );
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

    /**
     * @param list<string> $tokens
     * @return array{int, mixed}
     */
    private function declaredInspection(array $tokens): array
    {
        ob_start();
        try {
            $status = ProjectInspection::dispatch($this->dir, $tokens);
            $body   = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return [$status, json_decode($body, true, flags: JSON_THROW_ON_ERROR)];
    }

    /** @return array<array-key, mixed> */
    private function ordersReportWithResolvedPath(): array
    {
        $report = json_decode($this->output->lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        $path = $report['path'] ?? null;
        self::assertIsString($path);
        $resolved = realpath($path);
        self::assertNotFalse($resolved);
        $report['path'] = $resolved;

        return $report;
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
