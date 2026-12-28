<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

// ── Exception: CliException ──────────────────────────────────────────
// What every exception of the package has in common.
// ─────────────────────────────────────────────────────────────────────

/**
 * Catches every failure of the package in one place. Each exception also
 * belongs to one kariricode/contract family through its kariricode/exception
 * base: Validation for scaffolding input, Conflict for a target file that
 * already exists, Runtime for a write the file system refused, and
 * Configuration for a generator registry set up wrong.
 *
 * Preconditions: none.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Exception\CliCode;
 * use KaririCode\Cli\Exception\CliException;
 * use KaririCode\Cli\ValueObject\PackageReference;
 *
 * try {
 *     PackageReference::fromArgument('orm tools');
 * } catch (CliException $refused) {
 *     assert($refused->errorCode === CliCode::InvalidPackageName);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
interface CliException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
