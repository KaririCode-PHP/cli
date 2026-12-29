<?php

declare(strict_types=1);

namespace KaririCode\Cli\ValueObject;

use KaririCode\Cli\Exception\InvalidRecipeException;

/**
 * What a package asks kcli add to write in an application, read from
 * `extra.kariricode.recipe` of its composer.json: files to copy (package
 * path => application path), directories to create, and variables to
 * document in .env.example with an example value.
 *
 * Preconditions: fromManifest() takes the decoded recipe; every path is
 * relative and has no ".." segment, so a recipe writes only inside the
 * application and reads only inside its package.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\ValueObject\Recipe;
 *
 * $recipe = Recipe::fromManifest(['files' => ['recipe/orm.php' => 'config/packages/orm.php']]);
 *
 * assert($recipe->files['recipe/orm.php'] === 'config/packages/orm.php');
 * assert(!Recipe::contained('../outside.php'));
 * ```
 *
 * References: ADR-017; Symfony Flex, recipes.
 *
 * @see https://getcomposer.org/doc/04-schema.md#extra
 *
 * @api
 */
final readonly class Recipe
{
    /**
     * @param array<string, string> $files       package path => application path
     * @param list<string>          $directories application paths
     * @param array<string, string> $env         variable => example value
     */
    public function __construct(
        public array $files = [],
        public array $directories = [],
        public array $env = [],
    ) {}

    /**
     * The recipe of a package as Composer describes it: its composer.json or
     * its entry in composer.lock. Empty when it declares none.
     *
     * @throws InvalidRecipeException 8921
     */
    public static function ofPackage(mixed $manifest): self
    {
        foreach (['extra', 'kariricode', 'recipe'] as $key) {
            /** @var mixed $manifest */
            $manifest = \is_array($manifest) ? ($manifest[$key] ?? null) : null;
        }

        return self::fromManifest($manifest);
    }

    /** @throws InvalidRecipeException 8921 */
    public static function fromManifest(mixed $recipe): self
    {
        if ($recipe === null) {
            return new self();
        }

        if (! \is_array($recipe)) {
            throw InvalidRecipeException::malformed();
        }

        $files       = self::map($recipe['files'] ?? []);
        $directories = array_values(self::strings($recipe['directories'] ?? []));
        $env         = self::map($recipe['env'] ?? []);

        self::assertSafe(files: $files, directories: $directories, env: $env);

        return new self(files: $files, directories: $directories, env: $env);
    }

    /**
     * @param array<string, string> $files
     * @param list<string>          $directories
     * @param array<string, string> $env
     */
    private static function assertSafe(array $files, array $directories, array $env): void
    {
        foreach ([...array_keys($files), ...array_values($files), ...$directories] as $path) {
            if (! self::contained($path)) {
                throw InvalidRecipeException::malformed();
            }
        }

        foreach ($env as $name => $value) {
            if (preg_match('/\A[A-Z][A-Z0-9_]*\z/', $name) !== 1 || preg_match('/[\r\n]/', $value) === 1) {
                throw InvalidRecipeException::malformed();
            }
        }
    }

    /** @return array<string, string> */
    private static function map(mixed $value): array
    {
        $map = [];

        foreach (self::strings($value) as $key => $item) {
            // PHP keeps a name of digits only as a number, and a list has no names.
            $map[\is_string($key) ? $key : throw InvalidRecipeException::malformed()] = $item;
        }

        return $map;
    }

    /** @return array<array-key, string> */
    private static function strings(mixed $value): array
    {
        if (! \is_array($value)) {
            throw InvalidRecipeException::malformed();
        }

        if (array_filter($value, static fn(mixed $item): bool => ! \is_string($item)) !== []) {
            throw InvalidRecipeException::malformed();
        }

        /** @var array<array-key, string> $value */
        return $value;
    }

    /** Whether the path is relative, without a ".." segment, a backslash or a drive: it stays inside its root. */
    public static function contained(string $path): bool
    {
        return $path !== '' && $path[0] !== '/' && preg_match('#(\A|/)\.\.(/|\z)|\\\\|\A[A-Za-z]:#', $path) !== 1;
    }
}
