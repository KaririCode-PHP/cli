<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidNamespaceException ─────────────────────────────
// A namespace a scaffold cannot take (code 8901).
// ─────────────────────────────────────────────────────────────────────

/**
 * The --namespace given to a make: command is not PHP identifiers
 * separated by backslashes. The namespace is the caller's, so the message
 * states the rule and does not repeat it (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Validation failure, code CLI_8901
 * (CliCode::InvalidNamespace). Its private constructor fixes the code;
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
 * use KaririCode\Cli\Exception\InvalidNamespaceException;
 * use KaririCode\Cli\ValueObject\GeneratorContext;
 *
 * try {
 *     new GeneratorContext('User', 'App/Domain', GeneratorTarget::Entity, 'src');
 * } catch (InvalidNamespaceException $refused) {
 *     assert($refused->errorCode === CliCode::InvalidNamespace);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-008; PHP Manual, "Namespaces"; KaririCode Specification
 * 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidNamespaceException extends ValidationException implements InvalidScaffoldRequestException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::InvalidNamespace, message: $message);
    }

    public static function notIdentifiers(): self
    {
        return new self('A namespace is PHP identifiers separated by backslashes, such as App\\Domain\\User.');
    }
}
