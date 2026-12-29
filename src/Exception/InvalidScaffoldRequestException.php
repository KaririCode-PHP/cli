<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

// ── Exception: InvalidScaffoldRequestException ───────────────────────
// Scaffolding input a make: command cannot take (codes 8900–8902).
// ─────────────────────────────────────────────────────────────────────

/**
 * A class name, a namespace or a --fields entry that a scaffold cannot
 * take. The person who runs the command corrects these.
 *
 * Implemented by the final failures InvalidClassNameException (CLI_8900),
 * InvalidFieldDefinitionException (CLI_8902), InvalidNamespaceException
 * (CLI_8901). Since 5.0.0 it is an interface: each failure is its own
 * final class (ADR-014), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Enum\GeneratorTarget;
 * use KaririCode\Cli\Exception\InvalidClassNameException;
 * use KaririCode\Cli\Exception\InvalidScaffoldRequestException;
 * use KaririCode\Cli\ValueObject\GeneratorContext;
 *
 * try {
 *     new GeneratorContext('class', 'App', GeneratorTarget::Entity, 'src');
 * } catch (InvalidScaffoldRequestException $refused) {
 *     assert($refused instanceof InvalidClassNameException);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-009, ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
interface InvalidScaffoldRequestException extends CliException {}
