<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidFlowEdgeException ──────────────────────────────
// A make:flow edge option the generator cannot read (code 8903).
// ─────────────────────────────────────────────────────────────────────

/**
 * A `--http` or `--console` value of `make:flow` that names no route or
 * command the edges can serve. The value is the caller's, so the message
 * states the expected form and does not repeat it (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Validation failure, code CLI_8903
 * (CliCode::InvalidFlowEdge). It implements InvalidScaffoldRequestException,
 * so a catch of that name takes it with the other failures of its block.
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
 * use KaririCode\Cli\Core\Generator\FlowGenerator;
 * use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
 * use KaririCode\Cli\Enum\GeneratorTarget;
 * use KaririCode\Cli\Exception\CliCode;
 * use KaririCode\Cli\Exception\InvalidFlowEdgeException;
 * use KaririCode\Cli\ValueObject\GeneratorContext;
 *
 * $context = new GeneratorContext(
 *     'PlaceOrder',
 *     'App',
 *     GeneratorTarget::Flow,
 *     'src',
 *     (new FieldInferenceEngine())->parseAll('sku'),
 *     options: ['http' => 'GET:/orders'],   // a flow takes its input in a POST, PUT or PATCH body
 * );
 * try {
 *     (new FlowGenerator())->generate($context);
 * } catch (InvalidFlowEdgeException $refused) {
 *     assert($refused->errorCode === CliCode::InvalidFlowEdge);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-014, ADR-015.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidFlowEdgeException extends ValidationException implements InvalidScaffoldRequestException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::InvalidFlowEdge, message: $message);
    }

    public static function notMethodAndPath(): self
    {
        return new self('--http is POST, PUT or PATCH and an absolute path, such as POST:/orders; the path holds letters, digits, "-", "_" and "/".');
    }

    public static function notCollectionPath(): self
    {
        return new self('--route is an absolute path of lowercase words joined by hyphens, such as /books or /shop/order-lines.');
    }

    public static function notCommandName(): self
    {
        return new self('--console is a command name, such as orders:place; it starts with a letter and holds lowercase letters, digits, ":", "-" and "_".');
    }
}
