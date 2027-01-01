<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: WriteFailedException ──────────────────────────────────
// A scaffold the file system did not let the command write (code 8941).
// ─────────────────────────────────────────────────────────────────────

/**
 * The file system refused a scaffold: the directory of the target file
 * could not be created, or the file could not be written, as when a
 * permission or disk space is missing. The paths are typed data, not part
 * of the message (E-047); the commands print the path on the next line.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Runtime failure, code CLI_8941
 * (CliCode::WriteFailed). Its private constructor fixes the code; each
 * named constructor states one rule. It implements
 * ScaffoldFailureException, so a catch of that name takes it with the
 * other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Application\FileWriter;
 * use KaririCode\Cli\Exception\WriteFailedException;
 * use KaririCode\Cli\ValueObject\GeneratedFile;
 *
 * try {
 *     // __FILE__ is a file, so no directory can be made under it
 *     (new FileWriter())->write(new GeneratedFile(__FILE__ . '/Order.php', '', 'Entity'));
 * } catch (WriteFailedException $refused) {
 *     assert($refused->directory === __FILE__);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-005; PHP Manual, "file_put_contents"; KaririCode
 * Specification 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class WriteFailedException extends RuntimeException implements ScaffoldFailureException
{
    /** The path of the target file. */
    public private(set) string $path = '';

    /** The directory that could not be created; empty when the file itself could not be written. */
    public private(set) string $directory = '';

    /** Why, as the system says it, such as "Permission denied"; empty when it gave no reason. */
    public private(set) string $reason = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::WriteFailed, message: $message);
    }

    public static function directoryNotCreated(string $path, string $directory, string $systemError = ''): self
    {
        $failure            = new self('The directory of the target file could not be created.');
        $failure->path      = $path;
        $failure->directory = $directory;
        $failure->reason    = $systemError;

        return $failure;
    }

    public static function fileNotWritten(string $path, string $systemError = ''): self
    {
        $failure         = new self('The target file could not be written.');
        $failure->path   = $path;
        $failure->reason = $systemError;

        return $failure;
    }

    public static function fileNotRemoved(string $path, string $systemError = ''): self
    {
        $failure         = new self('The file could not be removed.');
        $failure->path   = $path;
        $failure->reason = $systemError;

        return $failure;
    }
}
