<?php

declare(strict_types=1);

namespace KaririCode\Cli\ValueObject;

use KaririCode\Cli\Exception\InvalidPackageNameException;

/**
 * The package that kcli add or kcli remove takes: `orm` is kariricode/orm,
 * a vendor of its own is kept (`acme/billing`), and kcli add passes a
 * Composer constraint after a colon (`orm:^7.1`).
 *
 * Preconditions: none; fromArgument() rejects what Composer would not
 * read as a package name.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\ValueObject\PackageReference;
 *
 * $package = PackageReference::fromArgument('orm:^7.1');
 *
 * assert($package->name === 'kariricode/orm');
 * assert($package->requirement() === 'kariricode/orm:^7.1');
 * ```
 *
 * References: ADR-017.
 *
 * @see https://getcomposer.org/doc/04-schema.md#name
 *
 * @api
 */
final readonly class PackageReference
{
    private function __construct(
        public string $name,
        public string $constraint,
    ) {}

    /** @throws InvalidPackageNameException 8904 */
    public static function fromArgument(string $argument): self
    {
        if (preg_match('#\A(?:([a-z0-9][a-z0-9_.-]*)/)?([a-z0-9][a-z0-9_.-]*)(?::(\S+))?\z#', trim($argument), $match) !== 1) {
            throw InvalidPackageNameException::notAPackage();
        }

        return new self(name: ($match[1] === '' ? 'kariricode' : $match[1]) . '/' . $match[2], constraint: $match[3] ?? '');
    }

    /** The argument of composer require: the name, and the constraint when one was given. */
    public function requirement(): string
    {
        return $this->constraint === '' ? $this->name : $this->name . ':' . $this->constraint;
    }
}
