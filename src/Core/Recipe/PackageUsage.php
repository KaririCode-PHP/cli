<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Recipe;

/**
 * The files of an application that name a class of a package, among those
 * the application runs: bin/, config/, public/ and src/. kcli remove asks
 * before it takes the package away (ADR-017, amendment of 2026-12-22).
 *
 * A file counts when its code has a name below a namespace of autoload.psr-4
 * that no other installed package declares. Comments and strings do not
 * count, nor does a class a package loads in another way.
 *
 * Preconditions: $project is the application root; the packages are as
 * Composer describes them in installed.json and composer.lock.
 *
 * Thread-safety: stateless.
 *
 * Side effects: reads the PHP files of those directories.
 *
 * Example:
 *
 *     PackageUsage::files(project: $project, namespaces: PackageUsage::lost($installed, $staying), except: []);
 *
 * References: ADR-017.
 *
 * @see https://getcomposer.org/doc/04-schema.md#psr-4
 *
 * @internal
 */
final class PackageUsage
{
    private const array DIRECTORIES = ['bin', 'config', 'public', 'src'];

    /**
     * The namespaces nothing provides once only the packages that stay are left.
     *
     * @param array<string, array<array-key, mixed>> $installed
     * @param array<string, array<array-key, mixed>> $staying
     *
     * @return list<string>
     */
    public static function lost(array $installed, array $staying): array
    {
        return array_values(array_diff(self::namespaces($installed), self::namespaces($staying), ['']));
    }

    /**
     * @param list<string> $namespaces each with its last separator
     * @param list<string> $except     files that go with the package
     *
     * @return list<string> relative paths
     */
    public static function files(string $project, array $namespaces, array $except): array
    {
        if ($namespaces === []) {
            return [];
        }

        $files = array_filter(
            array_diff(array_merge(...array_map(static fn(string $directory): array => self::sources($project, $directory), self::DIRECTORIES)), $except),
            static fn(string $file): bool => self::names($project . '/' . $file, $namespaces),
        );
        sort($files);

        return $files;
    }

    /**
     * @param array<string, array<array-key, mixed>> $packages
     *
     * @return list<string>
     */
    private static function namespaces(array $packages): array
    {
        $namespaces = [];

        foreach ($packages as $package) {
            /** @var mixed $autoload */
            $autoload = $package['autoload'] ?? null;
            /** @var mixed $declared */
            $declared = \is_array($autoload) ? ($autoload['psr-4'] ?? null) : null;

            foreach (\is_array($declared) ? array_keys($declared) : [] as $namespace) {
                $namespaces[] = (string) $namespace;
            }
        }

        return $namespaces;
    }

    /** @return list<string> the PHP files of a directory; in bin/, every file */
    private static function sources(string $project, string $directory): array
    {
        if (! is_dir($project . '/' . $directory)) {
            return [];
        }

        $files = [];

        /** @var \SplFileInfo $file RecursiveDirectoryIterator yields SplFileInfo by default */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($project . '/' . $directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && ($directory === 'bin' || $file->getExtension() === 'php')) {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), \strlen($project) + 1));
            }
        }

        return $files;
    }

    /** @param list<string> $namespaces */
    private static function names(string $path, array $namespaces): bool
    {
        foreach (\PhpToken::tokenize((string) file_get_contents($path)) as $token) {
            $name = $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) ? ltrim($token->text, '\\') . '\\' : '';

            if ($name !== '' && array_any($namespaces, static fn(string $namespace): bool => str_starts_with($name, $namespace))) {
                return true;
            }
        }

        return false;
    }
}
