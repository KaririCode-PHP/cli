<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidClassNameException ─────────────────────────────
// A class name a scaffold cannot take (code 8900).
// ─────────────────────────────────────────────────────────────────────

/**
 * The name given to a make: command is not a class name the scaffold can
 * take: it is not PascalCase, or it is a word PHP reserves. The name is
 * the caller's, so the message states the rule and does not repeat it
 * (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Validation failure, code CLI_8900
 * (CliCode::InvalidClassName). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * InvalidScaffoldRequestException, so a catch of that name takes it with
 * the other failures of its block.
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
 * use KaririCode\Cli\Enum\GeneratorTarget;
 * use KaririCode\Cli\Exception\CliCode;
 * use KaririCode\Cli\Exception\InvalidClassNameException;
 * use KaririCode\Cli\ValueObject\GeneratorContext;
 *
 * try {
 *     new GeneratorContext('user', 'App', GeneratorTarget::Entity, 'src');
 * } catch (InvalidClassNameException $refused) {
 *     assert($refused->errorCode === CliCode::InvalidClassName);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-008 (the scaffold pipeline); PHP Manual, "List of
 * Keywords"; KaririCode Specification 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidClassNameException extends ValidationException implements InvalidScaffoldRequestException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::InvalidClassName, message: $message);
    }

    public static function notPascalCase(): self
    {
        return new self('A class name is PascalCase: a capital letter, then letters and digits.');
    }

    public static function reservedWord(): self
    {
        return new self('A class name is not a word PHP reserves.');
    }
}
