<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Check;

use KaririCode\Cli\Contract\ComplianceEngine;
use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Inspector\ArfaComplianceInspector;
use KaririCode\Cli\Core\Inspector\RegexComplianceEngine;
use KaririCode\Cli\Core\Template\OutputRenderer;
use KaririCode\Cli\Enum\OutputFormat;
use KaririCode\Cli\Enum\ViolationSeverity;
use KaririCode\Cli\Integration\Parser\AstComplianceEngine;
use KaririCode\Cli\ValueObject\InspectionResult;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\OptionDescriptor;

/**
 * Scans a PHP source tree for ARFA 1.3 / Spec V4.3.3 violations.
 *
 * The result covers only the installed engine's static checks. It is not
 * evidence of behavioral conformance or an ARFA level declaration.
 *
 * Exit code semantics (compatible with CI pipelines):
 *   0  — no static violations, or only P1 without --fail-on-p1
 *   1  — at least one P0 violation, or an incomplete assessment
 *   2  — P1 violations found and --fail-on-p1 is set
 *
 * ARFA 1.3: P4. Spec V4.3.3: Console command, final and stateless.
 *
 * Preconditions: --path names a directory.
 * Thread-safety: stateless between dispatches.
 * Side effects: reads the scanned tree and writes to Output; exit codes in
 * SPEC-001 §5.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Command\Check\CheckArfaCommand;
 * use KaririCode\Cli\Core\Template\OutputRenderer;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $source = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(4));
 * mkdir($source);
 * file_put_contents("{$source}/Order.php", "<?php\nclass Order {}\n");   // no strict_types
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new CheckArfaCommand(new OutputRenderer()));
 * $output = new BufferedOutput();
 *
 * $input = new ArgvInput(['check:arfa', "--path={$source}", '--format=json']);
 * $status = $application->dispatch($input, $output);
 *
 * assert($status === 1);
 * assert(json_decode($output->buffer, true)['summary']['p0_violations'] > 0);
 * unlink("{$source}/Order.php");
 * rmdir($source);
 * ```
 *
 * References: ADR-004.
 * @see https://www.pcre.org/current/doc/html/pcre2pattern.html
 *
 * @api
 */
#[AsCommand(name: 'check:arfa', description: 'Scan source tree for ARFA 1.3 / Spec V4.3.3 violations')]
final class CheckArfaCommand implements Command
{
    private const array STATIC_ASSESSMENT = ['assessment_scope' => 'static-only', 'behavioral_conformance' => 'not-assessed'];

    public string $name {
        get => 'check:arfa';
    }

    public string $description {
        get => 'Scan source tree for ARFA 1.3 / Spec V4.3.3 violations';
    }

    public function __construct(
        private readonly OutputRenderer $renderer,
        private readonly ComplianceEngine $engine = new RegexComplianceEngine(),
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addOption(new OptionDescriptor(
            name: 'path',
            description: 'Source directory to scan (default: src)',
            shortcut: 'p',
            default: 'src',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'format',
            description: 'Output format: table, tree, json, plain',
            default: 'table',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'engine',
            description: 'Static engine: configured (default), regex, or ast (KaririCode Parser 5)',
            default: 'configured',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'domain-namespace',
            description: 'With --engine=ast, restrict E-001 checks to this declared namespace and its children',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'severity',
            description: 'Minimum severity to list: P1 (all, default) or P0 (build-breaking only)',
            default: 'P1',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'fail-on-p1',
            description: 'Exit 2 when only P1 violations are found (default: only P0 fails the build)',
            acceptsValue: false,
            default: false,
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $path      = InputValue::text(input: $input, option: 'path', default: 'src');
        $format    = OutputFormat::fromString(InputValue::text(input: $input, option: 'format', default: 'table'));
        $threshold = ViolationSeverity::fromLabel(InputValue::text(input: $input, option: 'severity', default: 'P1'));
        $failOnP1  = InputValue::flag($input, 'fail-on-p1');

        $requested = InputValue::text(input: $input, option: 'engine', default: 'configured');
        $domain    = $this->domainNamespaceInput($input->getOption('domain-namespace'));
        $error     = $this->domainNamespaceError($domain, $requested);
        if ($error !== null) {
            $this->renderIncomplete(
                result: new InspectionResult(componentName: 'ARFA static checks', rows: [], summary: ['error' => $error]),
                output: $output,
                format: $format,
                engine: $requested,
            );

            return ExitCode::Failure;
        }

        $engine = $this->selectEngine($requested, $domain !== null ? ltrim($domain, '\\') : null);
        $result = $engine === null
            ? $this->unavailableEngine($requested)
            : (new ArfaComplianceInspector(sourcePath: $path, engine: $engine))->inspect();
        if (!$this->hasValidSummary($result)) {
            $this->renderIncomplete(result: $result, output: $output, format: $format, engine: $engine->name ?? $requested);

            return ExitCode::Failure;
        }

        // Threshold P1 lists every violation; P0 lists only build-breaking ones.
        $filtered = new InspectionResult(
            componentName: $result->componentName,
            rows: $threshold === ViolationSeverity::P0
                ? array_values(array_filter($result->rows, static fn(array $row): bool => $row['severity'] === 'P0'))
                : $result->rows,
            summary: [...$result->summary, ...self::STATIC_ASSESSMENT],
        );

        $this->renderer->render(result: $filtered, output: $output, format: $format);

        return $this->verdict(result: $result, output: $output, format: $format, failOnP1: $failOnP1);
    }

    private function domainNamespaceInput(mixed $value): ?string
    {
        return $value === null ? null : (is_string($value) ? $value : '');
    }

    private function domainNamespaceError(?string $domain, string $engine): ?string
    {
        if ($domain === null) {
            return null;
        }
        if ($engine !== 'ast') {
            return '--domain-namespace requires --engine=ast.';
        }
        if (preg_match('~\A(?:\x5c)?[A-Za-z_][A-Za-z0-9_]*(?:\x5c[A-Za-z_][A-Za-z0-9_]*)*\z~', $domain) !== 1) {
            return 'Invalid --domain-namespace. Use a PHP namespace prefix such as App\\Domain.';
        }

        return null;
    }

    private function selectEngine(string $requested, ?string $domainNamespace): ?ComplianceEngine
    {
        return match ($requested) {
            'configured' => $this->engine,
            'regex'      => new RegexComplianceEngine(),
            'ast'        => AstComplianceEngine::fromInstallation($domainNamespace),
            default      => null,
        };
    }

    private function unavailableEngine(string $requested): InspectionResult
    {
        $error = $requested === 'ast'
            ? 'AST engine unavailable. Install kariricode/parser:^5.0.1 in the same Composer environment as kcli.'
            : 'Unknown static engine. Use configured, regex, or ast.';

        return new InspectionResult(componentName: 'ARFA static checks', rows: [], summary: ['error' => $error]);
    }

    private function verdict(InspectionResult $result, Output $output, OutputFormat $format, bool $failOnP1): ExitCode
    {
        $p0 = (int) $result->summary['p0_violations'];
        $p1 = (int) $result->summary['p1_violations'];

        // ExitCode::Invalid is status 2, the status check:arfa documents for
        // "P1 violations with --fail-on-p1" (README); console 4.6 has no
        // other way to return 2.
        $exitCode = match (true) {
            $p0 > 0              => ExitCode::Failure,
            $p1 > 0 && $failOnP1 => ExitCode::Invalid,
            default              => ExitCode::Success,
        };

        // Machine formats stay parseable: the exit code carries the verdict.
        if ($this->renderer->isMachineFormat($format)) {
            return $exitCode;
        }

        $this->renderVerdict(output: $output, p0: $p0, p1: $p1);

        return $exitCode;
    }

    private function hasValidSummary(InspectionResult $result): bool
    {
        $summary = $result->summary;
        $files   = $summary['files_scanned'] ?? null;
        if (array_key_exists('error', $summary) || !is_int($files) || $files < 1) {
            return false;
        }

        $counts = $this->countFindings($result);
        if ($counts === null) {
            return false;
        }

        $total    = $result->rowCount();
        $expected = [
            'p0_violations' => $counts['P0'],
            'p1_violations' => $counts['P1'],
            'total'         => $total,
            'status'        => $total === 0 ? 'NO STATIC VIOLATIONS DETECTED' : 'VIOLATIONS FOUND',
        ];
        foreach ($expected as $key => $value) {
            if (($summary[$key] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }

    /** @return array{P0: int, P1: int}|null */
    private function countFindings(InspectionResult $result): ?array
    {
        $counts = ['P0' => 0, 'P1' => 0];
        foreach ($result->rows as $row) {
            $severity = $row['severity'] ?? null;
            if (!in_array($severity, ['P0', 'P1'], true) || !$this->hasValidFinding($row)) {
                return null;
            }

            ++$counts[$severity];
        }

        return $counts;
    }

    /** @param array<string, scalar|null> $row */
    private function hasValidFinding(array $row): bool
    {
        foreach (['code', 'file', 'message'] as $key) {
            $value = $row[$key] ?? null;
            if (!is_string($value) || trim($value) === '') {
                return false;
            }
        }

        $line = $row['line'] ?? null;

        return is_string($line) && ctype_digit($line) && (int) $line > 0;
    }

    private function renderIncomplete(InspectionResult $result, Output $output, OutputFormat $format, string $engine): void
    {
        $error = $result->summary['error'] ?? null;
        $this->renderer->render(
            result: new InspectionResult(
                componentName: $result->componentName,
                rows: [],
                summary: [
                    'status' => 'INCOMPLETE',
                    'error'  => is_string($error) ? $error : 'Missing or inconsistent static scan evidence.',
                    'engine' => $engine,
                    ...self::STATIC_ASSESSMENT,
                ],
            ),
            output: $output,
            format: $format,
        );
    }

    private function renderVerdict(Output $output, int $p0, int $p1): void
    {
        if ($p0 > 0) {
            $output->writeln("<e>✗ {$p0} P0 violation(s) — build will fail</e>");
        } elseif ($p1 > 0) {
            $output->writeln("<comment>⚠ {$p1} P1 violation(s) — review recommended</comment>");
        } else {
            $output->writeln('<info>✓ No violations detected by the static ARFA 1.3 / Spec V4.3.3 checks; behavioral conformance not assessed</info>');
        }
    }
}
