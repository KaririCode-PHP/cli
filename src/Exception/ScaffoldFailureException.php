<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

// ── Exception: ScaffoldFailureException ──────────────────────────────
// A scaffold not written, or a registry used out of order (codes 8940–8945).
// ─────────────────────────────────────────────────────────────────────

/**
 * A target file that already exists, a destination reached through a link,
 * a write the file system refused, a file of the package that cannot be
 * read, or a generator registered after the registry sealed. Each has its
 * own family: Conflict, Runtime and Configuration.
 *
 * Implemented by the final failures TargetFileExistsException (CLI_8940),
 * WriteFailedException (CLI_8941), RegistrySealedException (CLI_8942),
 * ScaffoldToolchainUnavailableException (CLI_8943),
 * ScaffoldSecurityUnavailableException (CLI_8944) and
 * LinkedDestinationException (CLI_8945).
 * Since 5.0.0 it is an interface: each failure is its own final class
 * (ADR-014), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Application\FileWriter;
 * use KaririCode\Cli\Exception\ScaffoldFailureException;
 * use KaririCode\Cli\Exception\TargetFileExistsException;
 * use KaririCode\Cli\ValueObject\GeneratedFile;
 *
 * try {
 *     (new FileWriter())->write(new GeneratedFile(__FILE__, '', 'Entity'));
 * } catch (ScaffoldFailureException $refused) {
 *     assert($refused instanceof TargetFileExistsException);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
interface ScaffoldFailureException extends CliException {}
