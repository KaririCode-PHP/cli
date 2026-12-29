<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Exception\ConfigurationException;

// ── Exception: GeneratorNotFoundException ────────────────────────────
// A target without a generator in the registry (code 8920).
// ─────────────────────────────────────────────────────────────────────

/**
 * The generator registry holds no generator for the target a command asked
 * for. Each make: command names its own target, so the person who runs it
 * cannot fix this: the application that built the registry registers the
 * generator (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Configuration failure, code CLI_8920
 * (CliCode::GeneratorNotFound). Its private constructor fixes the code;
 * each named constructor states one rule.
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
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Cli\Enum\GeneratorTarget;
 * use KaririCode\Cli\Exception\GeneratorNotFoundException;
 *
 * try {
 *     (new GeneratorRegistry())->get(GeneratorTarget::Middleware);
 * } catch (GeneratorNotFoundException $refused) {
 *     assert($refused->target === GeneratorTarget::Middleware);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-003 (the registry seals itself); KaririCode
 * Specification 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class GeneratorNotFoundException extends ConfigurationException implements CliException
{
    /** The target the registry holds no generator for. */
    public private(set) GeneratorTarget $target = GeneratorTarget::Dpo;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::GeneratorNotFound, message: $message);
    }

    public static function forTarget(GeneratorTarget $target): self
    {
        $failure         = new self('No generator is registered for the ' . $target->label() . ' target.');
        $failure->target = $target;

        return $failure;
    }
}
