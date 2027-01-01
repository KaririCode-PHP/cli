<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidFieldDefinitionException ───────────────────────
// A --fields entry a scaffold cannot read (code 8902).
// ─────────────────────────────────────────────────────────────────────

/**
 * An entry of --fields is not a name, or a name and a type, such as
 * email:string. The entry is the caller's, so the message states the rule
 * and does not repeat it (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Validation failure, code CLI_8902
 * (CliCode::InvalidFieldDefinition). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 * use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
 * use KaririCode\Cli\Exception\CliCode;
 * use KaririCode\Cli\Exception\InvalidFieldDefinitionException;
 *
 * try {
 *     (new FieldInferenceEngine())->parseAll('email:string,2fa:bool');
 * } catch (InvalidFieldDefinitionException $refused) {
 *     assert($refused->errorCode === CliCode::InvalidFieldDefinition);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002 (the field inference engine); KaririCode
 * Specification 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidFieldDefinitionException extends ValidationException implements InvalidScaffoldRequestException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::InvalidFieldDefinition, message: $message);
    }

    public static function notNameAndType(): self
    {
        return new self('A --fields entry is a name, or a name and a type, such as email:string; the name starts with a letter and holds letters, digits and underscores.');
    }

    /** A property of a class is never called $this. */
    public static function namedThis(): self
    {
        return new self('A field cannot be called "this": PHP has no property of that name to write.');
    }

    /** Two names, such as first_name and firstName, that give one property. */
    public static function sameProperty(): self
    {
        return new self('Two --fields entries give the same property name in camel case; give each field a name of its own.');
    }

    /** A flow prepares an input, so make:flow needs at least one field. */
    public static function noFlowInput(): self
    {
        return new self('A flow reads at least one field; pass --fields, such as --fields=sku:string,quantity:int.');
    }

    /** make:flow decodes the input from JSON and console arguments, which carry no dates. */
    public static function notDecodableByFlow(): self
    {
        return new self('A flow field is string, int, float, bool, array or one of their aliases; declare a date as string and parse it in a stage.');
    }
}
