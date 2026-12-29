<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ConflictException;

// ── Exception: PackageInUseException ─────────────────────────────────
// A package the application still uses (code 8946).
// ─────────────────────────────────────────────────────────────────────

/**
 * kcli remove would take away a package whose classes a file of the
 * application names, so the application would stop where it reads that
 * file; one of config/packages/ is read at every boot. The person who runs
 * the command resolves it: by taking the package out of the files, or with
 * --force. The files are typed data, not part of the message (E-047); the
 * command prints them on the next lines.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Conflict failure, code CLI_8946
 * (CliCode::PackageInUse). Its private constructor fixes the code; each
 * named constructor states one rule.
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
 * use KaririCode\Cli\Exception\PackageInUseException;
 *
 * try {
 *     throw PackageInUseException::byFiles(['config/packages/orm.php']);   // as kcli remove does
 * } catch (PackageInUseException $refused) {
 *     assert($refused->files === ['config/packages/orm.php']);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-017 (amendment of 2026-12-22); KaririCode Specification
 * 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class PackageInUseException extends ConflictException implements CliException
{
    /** @var list<string> the files, relative to the application */
    public private(set) array $files = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::PackageInUse, message: $message);
    }

    /** @param list<string> $files */
    public static function byFiles(array $files): self
    {
        $failure        = new self('Files of the application use the package, so nothing changed; take it out of them, or pass --force to remove it anyway.');
        $failure->files = $files;

        return $failure;
    }
}
