<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Recipe;

use KaririCode\Cli\Core\Application\FileWriter;
use KaririCode\Cli\Core\Application\SystemCall;
use KaririCode\Cli\Exception\InvalidRecipeException;
use KaririCode\Cli\Exception\TargetFileExistsException;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\InstalledRecipe;
use KaririCode\Cli\ValueObject\Recipe;

/**
 * Applies the recipe of a package to an application and reverts what it
 * applied (ADR-017). apply() checks every file before it writes any, then
 * creates the directories that do not exist (with a .gitkeep) and appends
 * to .env.example the variables it does not document yet. revert() removes
 * the files that still hold what was written, the directories left empty
 * and the variables it appended.
 *
 * Preconditions: $package and $project are absolute; the recipe and the
 * installed recipe hold contained paths only (Recipe::contained()).
 *
 * Thread-safety: stateless; one kcli add or remove runs at a time in an
 * application.
 *
 * Side effects: writes and removes files and directories of the
 * application, and rewrites .env.example.
 *
 * Example:
 *
 *     $written = (new RecipeInstaller())->apply(recipe: $recipe, package: $vendorDir, project: $root, force: false);
 *     $kept    = (new RecipeInstaller())->revert(installed: $written, project: $root, force: false);
 *
 * References: ADR-008 (FileWriter), ADR-017.
 *
 * @see https://symfony.com/doc/current/setup/flex.html
 *
 * @internal
 */
final readonly class RecipeInstaller
{
    public const string ENV_FILE = '.env.example';

    /**
     * What apply() would refuse, from the recipe alone: a target that exists.
     *
     * @throws TargetFileExistsException 8940
     */
    public function refuseConflicts(Recipe $recipe, string $project, bool $force): void
    {
        foreach ($force ? [] : $recipe->files as $file) {
            if (file_exists($project . '/' . $file)) {
                throw TargetFileExistsException::withoutForce($project . '/' . $file);
            }
        }
    }

    /**
     * @throws InvalidRecipeException 8921 for a recipe file the package does not have
     */
    public function apply(Recipe $recipe, string $package, string $project, bool $force): InstalledRecipe
    {
        $files  = [];
        $hashes = [];

        foreach ($recipe->files as $source => $target) {
            if (! is_file($package . '/' . $source)) {
                throw InvalidRecipeException::malformed();
            }

            $content         = (string) file_get_contents($package . '/' . $source);
            $files[]         = new GeneratedFile(path: $project . '/' . $target, content: $content, label: 'Recipe file');
            $hashes[$target] = hash('sha256', $content);
        }

        (new FileWriter(dryRun: false, force: $force))->writeAll($files);

        return new InstalledRecipe(
            version: '',
            files: $hashes,
            directories: $this->directories(recipe: $recipe, project: $project),
            env: $this->document(recipe: $recipe, project: $project),
        );
    }

    /**
     * @return list<string> the files kept because they changed since kcli add wrote them
     *
     * @throws WriteFailedException 8941 for a file that the system does not let go, or .env.example when it cannot be written
     */
    public function revert(InstalledRecipe $installed, string $project, bool $force): array
    {
        foreach ($this->removable(installed: $installed, project: $project, force: $force) as $file) {
            self::remove($project . '/' . $file);
            self::pruneEmptyParents(path: \dirname($project . '/' . $file), project: $project);
        }

        foreach (array_reverse($installed->directories) as $directory) {
            self::removeIfEmpty($project . '/' . $directory);
        }

        $this->undocument(installed: $installed, project: $project);

        return array_values(array_filter(array_keys($installed->files), static fn(string $file): bool => is_file($project . '/' . $file)));
    }

    /**
     * @return list<string> the files revert() removes: those that still hold what kcli add wrote, or all of them
     */
    public function removable(InstalledRecipe $installed, string $project, bool $force): array
    {
        $files = [];

        foreach ($installed->files as $file => $hash) {
            $path = $project . '/' . $file;

            if (is_file($path) && ($force || (new SystemCall())->run(static fn(): string|false => hash_file('sha256', $path)) === $hash)) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /** @return list<string> the directories created */
    private function directories(Recipe $recipe, string $project): array
    {
        $created = [];
        $system  = new SystemCall();

        foreach ($recipe->directories as $directory) {
            $path = $project . '/' . $directory;

            if (is_dir($path)) {
                continue;
            }

            if (! $system->run(static fn(): bool => mkdir($path, 0o775, true) && file_put_contents($path . '/.gitkeep', '') !== false)) {
                throw WriteFailedException::directoryNotCreated(path: $path, directory: $path, systemError: $system->reason);
            }

            $created[] = $directory;
        }

        return $created;
    }

    /** @return list<string> the variables appended to .env.example */
    private function document(Recipe $recipe, string $project): array
    {
        $path  = $project . '/' . self::ENV_FILE;
        $text  = self::read($path);
        $added = [];

        foreach ($recipe->env as $name => $value) {
            if (preg_match('/^' . preg_quote($name, '/') . '=/m', $text) === 1) {
                continue;
            }

            $text .= ($text === '' || str_ends_with($text, "\n") ? '' : "\n") . "{$name}={$value}\n";
            $added[] = $name;
        }

        if ($added !== []) {
            self::write($path, $text);
        }

        return $added;
    }

    private function undocument(InstalledRecipe $installed, string $project): void
    {
        $path = $project . '/' . self::ENV_FILE;

        if ($installed->env === [] || ! is_file($path)) {
            return;
        }

        $names = implode('|', array_map(static fn(string $name): string => preg_quote($name, '/'), $installed->env));

        self::write($path, (string) preg_replace('/^(?:' . $names . ')=.*\R?/m', '', self::read($path)));
    }

    /** What the file holds, '' when there is none. One that cannot be read must not be written over. */
    private static function read(string $path): string
    {
        $system  = new SystemCall();
        $content = is_file($path) ? $system->run(static fn(): string|false => file_get_contents($path)) : '';

        return $content === false ? throw WriteFailedException::fileNotWritten($path, $system->reason) : $content;
    }

    private static function write(string $path, string $content): void
    {
        $system = new SystemCall();

        if (! $system->run(static fn(): bool => file_put_contents($path, $content) !== false)) {
            throw WriteFailedException::fileNotWritten($path, $system->reason);
        }
    }

    private static function remove(string $path): void
    {
        $system = new SystemCall();

        if (! $system->run(static fn(): bool => unlink($path))) {
            throw WriteFailedException::fileNotRemoved($path, $system->reason);
        }
    }

    /** Removes the directories that a removed file leaves empty, up to the application root. One that stays harms nobody. */
    private static function pruneEmptyParents(string $path, string $project): void
    {
        $system = new SystemCall();

        while (str_starts_with($path, $project . '/') && $system->run(static fn(): bool => is_dir($path) && scandir($path) === ['.', '..'] && rmdir($path))) {
            $path = \dirname($path);
        }
    }

    private static function removeIfEmpty(string $path): void
    {
        $system  = new SystemCall();
        $listing = is_dir($path) ? $system->run(static fn(): array|false => scandir($path)) : false;
        $entries = $listing === false ? null : array_values(array_diff($listing, ['.', '..']));

        if ($entries === ['.gitkeep']) {
            self::remove($path . '/.gitkeep');
            $entries = [];
        }

        if ($entries === []) {
            $system->run(static fn(): bool => rmdir($path));
        }
    }
}
