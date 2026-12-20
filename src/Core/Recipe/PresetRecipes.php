<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Recipe;

use KaririCode\Cli\Enum\ProjectPreset;
use KaririCode\Cli\Exception\InvalidRecipeException;
use KaririCode\Cli\ValueObject\InstalledRecipe;
use KaririCode\Cli\ValueObject\Recipe;

/**
 * Apply the package-owned recipes of a first-party starter preset.
 *
 * Preconditions: Composer installed the selected preset in a private stage.
 * Thread-safety: the caller owns the stage and its recipe lock.
 * Side effects: applies recipes and writes kariricode.lock under the stage.
 * Example:
 *     kcli new catalog --preset=api
 *
 * References: ADR-017, ADR-019, ADR-024.
 * @see https://getcomposer.org/doc/04-schema.md#extra
 * @internal
 */
final readonly class PresetRecipes
{
    public function __construct(private RecipeInstaller $installer = new RecipeInstaller()) {}

    /** @return list<string> application paths owned by this preset */
    public function apply(string $root, ProjectPreset $preset): array
    {
        $paths   = [];
        $entries = [];

        foreach (array_keys($preset->recipes()) as $package) {
            $directory = $root . '/vendor/' . $package;
            $recipe    = self::read($directory, $package);
            $version   = RecipeLock::installedVersion(project: $root, package: $package);
            if ($version === '') {
                throw InvalidRecipeException::malformed();
            }

            $written           = $this->installer->apply(recipe: $recipe, package: $directory, project: $root, force: false);
            $entries[$package] = new InstalledRecipe(version: $version, files: $written->files, directories: $written->directories, env: $written->env);
            array_push($paths, ...array_keys($written->files));
        }

        if ($entries !== []) {
            RecipeLock::write($root, $entries);
            $paths[] = RecipeLock::FILE;
        }

        return $paths;
    }

    private static function read(string $directory, string $package): Recipe
    {
        $path = $directory . '/composer.json';
        if (!is_readable($path)) {
            throw InvalidRecipeException::malformed();
        }

        /** @var mixed $raw */
        $raw    = json_decode((string) file_get_contents($path), true);
        $recipe = Recipe::fromManifest(self::value(self::value(self::value($raw, 'extra'), 'kariricode'), 'recipe'));

        if ($recipe->files === [] || $recipe->directories !== [] || $recipe->env !== []) {
            throw InvalidRecipeException::malformed();
        }

        foreach ($recipe->files as $source => $target) {
            if (!self::allowed(package: $package, source: $source, target: $target)) {
                throw InvalidRecipeException::malformed();
            }
        }

        return $recipe;
    }

    private static function value(mixed $map, string $key): mixed
    {
        return is_array($map) ? ($map[$key] ?? null) : null;
    }

    private static function allowed(string $package, string $source, string $target): bool
    {
        if ($package === 'kariricode/openapi'
            && $source === 'recipe/OpenApiExportTest.php'
            && $target === 'tests/OpenApiExportTest.php') {
            return true;
        }

        return str_starts_with($source, 'recipe/')
            && preg_match('#\A(?:config/packages/|src/Console/)[a-zA-Z0-9_-]+\.php\z#', $target) === 1;
    }
}
