<?php

declare(strict_types=1);

namespace KaririCode\Cli\Enum;

/**
 * Selects the application content and its package-owned recipes.
 *
 * Preconditions: the command validates user input before selecting a case.
 * Thread-safety: immutable configuration.
 * Side effects: none; selection does not read or install packages.
 * Example:
 *     kcli new catalog --preset=api
 *
 * References: ADR-016, ADR-019, ADR-024.
 * @see https://getcomposer.org/doc/04-schema.md#require
 * @internal
 */
enum ProjectPreset
{
    case Minimal;
    case Api;

    public static function fromFlag(string $value): ?self
    {
        return match ($value) {
            'minimal' => self::Minimal,
            'api'     => self::Api,
            default   => null,
        };
    }

    /** @return array<string, string> */
    public function requirements(): array
    {
        return $this === self::Api ? ['kariricode/hateoas' => '^3.1', ...$this->recipes()] : [];
    }

    /** @return array<string, string> */
    public function recipes(): array
    {
        return $this === self::Api ? [
            'kariricode/openapi'  => '^3.1.4',
            'kariricode/rest-api' => '^2.3',
        ] : [];
    }
}
