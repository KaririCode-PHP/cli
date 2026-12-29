<?php

declare(strict_types=1);

namespace KaririCode\Cli\Contract;

use KaririCode\Cli\ValueObject\InspectionResult;

/**
 * Scans a source tree for ARFA 1.3 / Spec V4.3.3 violations.
 *
 * ARFA 1.3: P4 (protocol agnosticism). Spec V4.3.3: CLI-owned port that the
 * application or an adapter package implements (§31; ADR-011).
 *
 * Preconditions: the directory exists. Rows carry nonempty code, file and
 * message strings, canonical P0/P1 severity and a positive decimal line string.
 * Complete scans have a positive integer files_scanned, consistent integer
 * p0_violations, p1_violations and total, and a matching static status.
 * Errors and incomplete scans never supply a clean verdict (SPEC-001 §7).
 * Thread-safety: implementation-defined; the CLI calls it from one fiber.
 * Side effects: implementation-defined; the CLI only reads the result.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Contract\ComplianceEngine;
 * use KaririCode\Cli\Core\Inspector\ArfaComplianceInspector;
 * use KaririCode\Cli\ValueObject\InspectionResult;
 *
 * $engine = new class implements ComplianceEngine {
 *     public string $name = 'no-globals';
 *
 *     public function scan(string $directory): InspectionResult
 *     {
 *         return new InspectionResult('Globals', [], ['directory' => $directory]);
 *     }
 * };
 *
 * $result = (new ArfaComplianceInspector('src', $engine))->inspect();
 *
 * assert($result->summary['directory'] === 'src');
 * ```
 *
 * References: ADR-011 (component boundaries).
 * @see https://www.php.net/manual/en/language.oop5.interfaces.php
 *
 * @api
 */
interface ComplianceEngine
{
    /** Engine label reported in the summary (for example "regex" or "ast"). */
    public string $name { get; }

    public function scan(string $directory): InspectionResult;
}
