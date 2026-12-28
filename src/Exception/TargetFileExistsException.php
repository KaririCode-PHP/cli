<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ConflictException;

// ── Exception: TargetFileExistsException ─────────────────────────────
// A target file that already exists (code 8940).
// ─────────────────────────────────────────────────────────────────────

/**
 * A scaffold would replace a file that already exists, and --force was not
 * given. The person who runs the command resolves it: with --force,
 * another --path or another name. The path is typed data, not part of the
 * message (E-047); the commands print it on the next line.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Conflict failure, code CLI_8940
 * (CliCode::TargetFileExists). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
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
 * use KaririCode\Cli\Exception\TargetFileExistsException;
 * use KaririCode\Cli\ValueObject\GeneratedFile;
 *
 * try {
 *     (new FileWriter())->write(new GeneratedFile(__FILE__, '', 'Entity'));
 * } catch (TargetFileExistsException $refused) {
 *     assert($refused->path === __FILE__);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-005 (file system isolation); KaririCode Specification
 * 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class TargetFileExistsException extends ConflictException implements ScaffoldFailureException
{
    /** The path of the file that already exists. */
    public private(set) string $path = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::TargetFileExists, message: $message);
    }

    public static function withoutForce(string $path): self
    {
        $failure       = new self('A file already exists at the target path; pass --force to replace it.');
        $failure->path = $path;

        return $failure;
    }
}
