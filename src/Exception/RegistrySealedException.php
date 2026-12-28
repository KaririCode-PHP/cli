<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Exception\ConfigurationException;

// ── Exception: RegistrySealedException ───────────────────────────────
// A generator registered after the registry sealed (code 8942).
// ─────────────────────────────────────────────────────────────────────

/**
 * A generator was registered after the registry sealed, which it does when
 * it is first read. Only a change of the application's bootstrap fixes it:
 * register every generator before the first get() (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Configuration failure, code CLI_8942
 * (CliCode::RegistrySealed). Its private constructor fixes the code; each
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
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Cli\Core\Generator\ServiceGenerator;
 * use KaririCode\Cli\Enum\GeneratorTarget;
 * use KaririCode\Cli\Exception\RegistrySealedException;
 *
 * $registry = new GeneratorRegistry();
 * $registry->get(GeneratorTarget::Service);   // the first read seals the registry
 * try {
 *     $registry->register(GeneratorTarget::Event, new ServiceGenerator());
 * } catch (RegistrySealedException $refused) {
 *     assert($refused->target === GeneratorTarget::Event);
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
final class RegistrySealedException extends ConfigurationException implements ScaffoldFailureException
{
    /** The target whose generator came after the seal. */
    public private(set) GeneratorTarget $target = GeneratorTarget::Dpo;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::RegistrySealed, message: $message);
    }

    public static function afterFirstRead(GeneratorTarget $target): self
    {
        $failure         = new self('The generator registry is sealed; register the ' . $target->label() . ' generator before its first read.');
        $failure->target = $target;

        return $failure;
    }
}
