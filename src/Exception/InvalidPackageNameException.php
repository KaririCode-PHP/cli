<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\ValidationException;

/**
 * The package of `kcli add` or `kcli remove` is not a Composer package
 * name. The name is the caller's, so the message states the expected form
 * and does not repeat it (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-014): a kariricode/contract Validation failure, code CLI_8904
 * (CliCode::InvalidPackageName). It implements
 * InvalidScaffoldRequestException, so a catch of that name takes it with
 * the other failures of its block.
 *
 * Preconditions: built only by its named constructor; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Exception\CliCode;
 * use KaririCode\Cli\Exception\InvalidPackageNameException;
 * use KaririCode\Cli\ValueObject\PackageReference;
 *
 * try {
 *     PackageReference::fromArgument('orm tools');
 * } catch (InvalidPackageNameException $refused) {
 *     assert($refused->errorCode === CliCode::InvalidPackageName);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-014, ADR-017.
 *
 * @see https://getcomposer.org/doc/04-schema.md#name
 *
 * @api
 */
final class InvalidPackageNameException extends ValidationException implements InvalidScaffoldRequestException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CliCode::InvalidPackageName, message: $message);
    }

    public static function notAPackage(): self
    {
        return new self('kcli add and kcli remove take a package, such as orm or kariricode/orm, and kcli add an optional Composer constraint after a colon, such as orm:^7.1.');
    }
}
