<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

// ── Exception: ScaffoldFailureException ──────────────────────────────
// A scaffold not written, or a registry used out of order (codes 8940–8942).
// ─────────────────────────────────────────────────────────────────────

/**
 * A target file that already exists, a write the file system refused, or a
 * generator registered after the registry sealed. Each has its own family:
 * Conflict, Runtime and Configuration.
 *
 * Implemented by the final failures RegistrySealedException (CLI_8942),
 * TargetFileExistsException (CLI_8940), WriteFailedException (CLI_8941).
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
 *     try { $writer->write($file); } catch (ScaffoldFailureException $e) { $output->writeln($e->getMessage()); }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
interface ScaffoldFailureException extends CliException {}
