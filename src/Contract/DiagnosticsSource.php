<?php

declare(strict_types=1);

namespace KaririCode\Cli\Contract;

use KaririCode\Cli\ValueObject\InspectionResult;

/**
 * Runs source diagnostics over a file or directory for inspect:diagnostics.
 *
 * ARFA 1.3: P4 (protocol agnosticism). Spec V4.3.3: CLI-owned port that the
 * application or an adapter package implements (§31; ADR-011).
 *
 * Preconditions: minimum severity is error, warning, info or hint; summary['errors'] counts error-level findings.
 * Thread-safety: implementation-defined; the CLI calls it from one fiber.
 * Side effects: implementation-defined; the CLI only reads the result.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Contract\DiagnosticsSource;
 * use KaririCode\Cli\Core\Command\Inspect\InspectDiagnosticsCommand;
 * use KaririCode\Cli\Core\Template\OutputRenderer;
 * use KaririCode\Cli\ValueObject\InspectionResult;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $source = new class implements DiagnosticsSource {
 *     public function diagnose(string $path, string $minimumSeverity, int $maxFiles): InspectionResult
 *     {
 *         $row = ['file' => $path . '/Order.php', 'line' => 12];
 *
 *         return new InspectionResult('Diagnostics', [$row]);
 *     }
 * };
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new InspectDiagnosticsCommand(new OutputRenderer(), $source));
 * $output = new BufferedOutput();
 *
 * $input = new ArgvInput(['inspect:diagnostics', __DIR__, '--format=json']);
 * $status = $application->dispatch($input, $output);
 *
 * assert($status === 0);
 * assert(json_decode($output->buffer, true)['rows'][0]['line'] === 12);
 * ```
 *
 * References: ADR-011 (component boundaries).
 * @see https://www.php.net/manual/en/language.oop5.interfaces.php
 *
 * @api
 */
interface DiagnosticsSource
{
    /**
     * @param 'error'|'warning'|'info'|'hint' $minimumSeverity
     * @param int<0, max>                    $maxFiles 0 means no limit
     */
    public function diagnose(string $path, string $minimumSeverity, int $maxFiles): InspectionResult;
}
