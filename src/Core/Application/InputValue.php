<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Application;

use KaririCode\Console\Contract\Input;

/**
 * Reads parsed console input as the scalar a command needs. Console 4.6
 * returns arguments and options as mixed; a command used to cast them, and
 * a cast turns an array or an object into "Array" or a fatal error. Here a
 * value of the wrong shape falls back to the default instead.
 *
 * ARFA 1.3: P4. Spec V4.3.3: stateless functions over the Input port; no
 * state, no I/O.
 *
 * Preconditions: the input was parsed against the command's definition.
 * Thread-safety: stateless.
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Application\InputValue;
 * use KaririCode\Console\Core\ConcreteInputDefinition;
 * use KaririCode\Console\Core\Input\ArrayInput;
 * use KaririCode\Console\ValueObject\OptionDescriptor;
 *
 * $input = new ArrayInput(options: ['path' => 'app', 'force' => true]);
 * $definition = new ConcreteInputDefinition();
 * $definition->addOption(new OptionDescriptor('path', 'Source directory'));
 * $force = new OptionDescriptor('force', 'Replace files', acceptsValue: false, default: false);
 * $definition->addOption($force);
 * $input->parse($definition);
 *
 * assert(InputValue::text($input, 'path', 'src') === 'app');
 * assert(InputValue::flag($input, 'force'));
 * assert(InputValue::integer($input, 'path', 10) === 10);   // 'app' is not a number
 * ```
 *
 * References: ADR-008; console SPEC-001 (Input port).
 * @see https://www.php.net/manual/en/language.types.type-juggling.php
 *
 * @api
 */
final class InputValue
{
    public static function text(Input $input, string $option, string $default): string
    {
        return self::scalarText($input->getOption($option)) ?? $default;
    }

    public static function argument(Input $input, string $name, string $default = ''): string
    {
        return self::scalarText($input->getArgument($name)) ?? $default;
    }

    public static function integer(Input $input, string $option, int $default): int
    {
        $text = self::scalarText($input->getOption($option));

        return $text !== null && preg_match('/\A-?\d+\z/', $text) === 1 ? (int) $text : $default;
    }

    /** A flag is set when the parser stored true, or a truthy string ("1", "true", "yes", "on"). */
    public static function flag(Input $input, string $option): bool
    {
        return self::isSet($input->getOption($option));
    }

    private static function isSet(mixed $value): bool
    {
        return $value === true || (is_string($value) && filter_var($value, FILTER_VALIDATE_BOOLEAN));
    }

    private static function scalarText(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }
}
