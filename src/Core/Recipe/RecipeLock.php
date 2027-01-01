<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Recipe;

use KaririCode\Cli\Core\Application\SystemCall;
use KaririCode\Cli\Exception\InvalidRecipeException;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Cli\ValueObject\InstalledRecipe;
use KaririCode\Cli\ValueObject\Recipe;

/**
 * kariricode.lock: one entry per package that kcli add installed, with
 * what its recipe wrote, so kcli remove undoes exactly that. The file is
 * JSON sorted by package and belongs in version control, as composer.lock
 * does.
 *
 * Preconditions: $project is the application root.
 *
 * Thread-safety: read and write are not atomic together; one kcli add or
 * remove runs at a time in an application.
 *
 * Side effects: write() replaces kariricode.lock.
 *
 * Example:
 *
 *     $entries = RecipeLock::read($project);
 *     unset($entries['kariricode/orm']);
 *     RecipeLock::write($project, $entries);
 *
 * References: ADR-017; Symfony Flex, symfony.lock.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8259
 *
 * @internal
 */
final readonly class RecipeLock
{
    public const string FILE = 'kariricode.lock';

    /**
     * @return array<string, InstalledRecipe>
     *
     * @throws InvalidRecipeException 8921 when the file is not the JSON kcli writes
     */
    public static function read(string $project): array
    {
        $path = $project . '/' . self::FILE;

        if (! is_file($path)) {
            return [];
        }

        /** @var mixed $data */
        $data = json_decode((string) file_get_contents($path), true);

        if (! \is_array($data)) {
            throw InvalidRecipeException::unreadableLock();
        }

        $entries = [];

        /** @var mixed $entry */
        foreach ($data as $package => $entry) {
            $entries[(string) $package] = self::entry($entry);
        }

        return $entries;
    }

    /**
     * @param array<string, InstalledRecipe> $entries
     *
     * @throws WriteFailedException 8941
     */
    public static function write(string $project, array $entries): void
    {
        ksort($entries);
        $data = array_map(static fn(InstalledRecipe $entry): array => [
            'version'     => $entry->version,
            'files'       => (object) $entry->files,
            'directories' => $entry->directories,
            'env'         => $entry->env,
        ], $entries);

        $path   = $project . '/' . self::FILE;
        $json   = json_encode((object) $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $system = new SystemCall();

        if (! $system->run(static fn(): bool => file_put_contents($path, $json) !== false)) {
            throw WriteFailedException::fileNotWritten($path, $system->reason);
        }
    }

    /** The version Composer installed, from vendor/composer/installed.json; "" when it is not listed there. */
    public static function installedVersion(string $project, string $package): string
    {
        $path = $project . '/vendor/composer/installed.json';
        /** @var mixed $installed */
        $installed = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        /** @var mixed $packages */
        $packages = \is_array($installed) ? ($installed['packages'] ?? null) : null;

        /** @var mixed $entry */
        foreach (\is_array($packages) ? $packages : [] as $entry) {
            $version = self::versionOf(entry: $entry, package: $package);

            if ($version !== null) {
                return $version;
            }
        }

        return '';
    }

    private static function versionOf(mixed $entry, string $package): ?string
    {
        if (! \is_array($entry) || ($entry['name'] ?? null) !== $package) {
            return null;
        }

        /** @var mixed $version */
        $version = $entry['version'] ?? null;

        return \is_string($version) ? $version : null;
    }

    private static function entry(mixed $entry): InstalledRecipe
    {
        /** @var mixed $version */
        $version = \is_array($entry) ? ($entry['version'] ?? null) : null;

        if (! \is_array($entry) || ! \is_string($version)) {
            throw InvalidRecipeException::unreadableLock();
        }

        $files       = self::strings($entry['files'] ?? []);
        $directories = array_values(self::strings($entry['directories'] ?? []));
        $env         = array_values(self::strings($entry['env'] ?? []));

        foreach ([...array_keys($files), ...$directories] as $path) {
            if (! Recipe::contained((string) $path)) {
                throw InvalidRecipeException::unreadableLock();
            }
        }

        /** @var array<string, string> $files */
        return new InstalledRecipe(version: $version, files: $files, directories: $directories, env: $env);
    }

    /** @return array<array-key, string> */
    private static function strings(mixed $value): array
    {
        if (! \is_array($value) || array_filter($value, static fn(mixed $item): bool => ! \is_string($item)) !== []) {
            throw InvalidRecipeException::unreadableLock();
        }

        /** @var array<array-key, string> $value */
        return $value;
    }
}
