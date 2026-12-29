<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ConflictException;

// ── Exception: LinkedDestinationException ────────────────────────────
// A destination reached through a symbolic link (code 8945).
// ─────────────────────────────────────────────────────────────────────

/**
 * kcli new would write its files through a symbolic link, so they would
 * land in a directory the command did not name. The person who runs it
 * resolves it: by removing the link, or with the directory it points to.
 * --force replaces files and does not follow links. The path of the link is
 * typed data, not part of the message (E-047); the command prints it on the
 * next line.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Conflict failure, code CLI_8945
 * (CliCode::LinkedDestination). Its private constructor fixes the code;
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
 * use KaririCode\Cli\Core\Application\DestinationLinks;
 * use KaririCode\Cli\Exception\LinkedDestinationException;
 * use KaririCode\Cli\ValueObject\GeneratedFile;
 *
 * $app = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(4));
 * symlink(sys_get_temp_dir(), $app);
 * try {
 *     DestinationLinks::refuse($app, [new GeneratedFile("{$app}/index.php", '', 'Entry')]);
 * } catch (LinkedDestinationException $refused) {
 *     assert($refused->path === $app);
 * }
 * assert(isset($refused));
 * unlink($app);
 * ```
 *
 * References: ADR-016 (amendment of 2026-12-22); KaririCode Specification
 * 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class LinkedDestinationException extends ConflictException implements ScaffoldFailureException
{
    /** The path of the symbolic link. */
    public private(set) string $path = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::LinkedDestination, message: $message);
    }

    public static function throughLink(string $path): self
    {
        $failure       = new self('The files would be written through a symbolic link; remove the link or pass the real directory.');
        $failure->path = $path;

        return $failure;
    }
}
