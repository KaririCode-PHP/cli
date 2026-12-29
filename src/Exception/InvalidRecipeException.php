<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A package declares `extra.kariricode.recipe` in a form kcli does not
 * apply, or kariricode.lock is not the file kcli writes.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Configuration failure, code CLI_8921
 * (CliCode::InvalidRecipe).
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a path or value of the package (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Exception\CliCode;
 * use KaririCode\Cli\Exception\InvalidRecipeException;
 * use KaririCode\Cli\ValueObject\Recipe;
 *
 * try {
 *     Recipe::fromManifest(['files' => ['../orm.php' => '/etc/orm.php']]);
 * } catch (InvalidRecipeException $refused) {
 *     assert($refused->errorCode === CliCode::InvalidRecipe);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-014, ADR-017.
 *
 * @see https://getcomposer.org/doc/04-schema.md#extra
 *
 * @api
 */
final class InvalidRecipeException extends ConfigurationException implements CliException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::InvalidRecipe, message: $message);
    }

    public static function malformed(): self
    {
        return new self('extra.kariricode.recipe maps package files to application files, lists directories and maps variables in upper case to example values; every path is relative and stays inside its root.');
    }

    public static function unreadableLock(): self
    {
        return new self('kariricode.lock is not the JSON kcli writes; restore it from version control.');
    }
}
