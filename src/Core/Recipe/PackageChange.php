<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Recipe;

use KaririCode\Cli\Contract\ComposerRunner;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;

/**
 * One change of the packages of an application, which ends whole or leaves
 * the application as it was (ADR-017, amendment of 2026-12-22).
 *
 * rehearse() asks Composer what it would lock, in a copy of the manifest,
 * so a command can refuse before anything changes. From its construction
 * on, a change remembers what each file held and its mode: undo() writes
 * that back, removes the files and directories that were not there, and runs
 * composer install, which brings vendor/ back to composer.lock. Each file is
 * replaced whole or stays as it is; undo() names those it could not put back
 * and then leaves composer install to the person. A command that gets
 * a signal calls interrupt(): Composer, which a terminal also signals, ends
 * on its own, and what is under way counts as not completed.
 *
 * Preconditions: $project is the application root and has a composer.json;
 * a file is remembered before it changes.
 *
 * Thread-safety: none; one kcli add or remove runs at a time in an
 * application.
 *
 * Side effects: rehearse() writes composer.kcli-*.json and .lock beside
 * composer.json, where Composer finds the same auth.json and path
 * repositories, sets COMPOSER while Composer runs, and removes both;
 * undo() writes and removes files of the application, each through a
 * temporary file beside it, and raises no PHP warning for them.
 *
 * Example:
 *
 *     $change = new PackageChange($composer, $project);
 *     $change->rehearse('require', 'kariricode/orm');   // name => entry of composer.lock, or null
 *     $change->compose(['require', 'kariricode/orm']) || $change->undo($output);
 *
 * References: ADR-017.
 *
 * @see https://getcomposer.org/doc/03-cli.md#composer
 *
 * @internal
 */
final class PackageChange
{
    /** @var array<string, string|false|null> path => what the file held, false when it cannot be read, null when there was none */
    private array $before = [];

    /** @var array<string, int> path => the mode of the file */
    private array $modes = [];

    /** @var array<string, true> the directories that were not there */
    private array $absent = [];

    private bool $interrupted = false;

    public function __construct(
        private readonly ComposerRunner $composer,
        public readonly string $project,
    ) {
        $this->remember(['composer.json', 'composer.lock', RecipeLock::FILE, RecipeInstaller::ENV_FILE]);
    }

    /** @param list<string> $files paths of the application that are about to change */
    public function remember(array $files): void
    {
        foreach ($files as $file) {
            $path                = $this->project . '/' . $file;
            $this->before[$path] = is_file($path) ? self::quietly(static fn(): string|false => file_get_contents($path)) : null;
            $this->modes[$path]  = is_file($path) ? (int) fileperms($path) & 0o7777 : 0;

            for ($directory = \dirname($path); ! is_dir($directory); $directory = \dirname($directory)) {
                $this->absent[$directory] = true;
            }
        }
    }

    /**
     * The packages composer.lock would list after the command, by name; null
     * when Composer does not complete it, which it then explains itself.
     *
     * @return array<string, array<array-key, mixed>>|null
     *
     * @throws WriteFailedException 8941
     */
    public function rehearse(string $command, string $package): ?array
    {
        $copy     = $this->project . '/composer.kcli-' . bin2hex(random_bytes(4));
        $previous = getenv('COMPOSER');
        $run      = [$command, $package, '--no-interaction', '--no-install', '--no-scripts', '--no-audit'];

        try {
            $this->copyManifest($copy);
            putenv('COMPOSER=' . $copy . '.json');

            // With --no-install, composer remove ends with an error while vendor/ has the package: composer.lock tells.
            if ($this->compose([...$run, '--quiet']) || ($command === 'remove' && ! $this->interrupted && ! isset(self::packages($copy . '.lock')[$package]))) {
                return self::packages($copy . '.lock');
            }

            $this->copyManifest($copy);
            $this->interrupted || $this->compose($run);

            return null;
        } finally {
            putenv($previous === false ? 'COMPOSER' : 'COMPOSER=' . $previous);
            array_map(unlink(...), array_filter([$copy . '.json', $copy . '.lock'], is_file(...)));
        }
    }

    /** @return array<string, array<array-key, mixed>> the packages in vendor/, by name */
    public function installed(): array
    {
        return self::packages($this->project . '/vendor/composer/installed.json');
    }

    /**
     * Whether Composer completed the command and nobody interrupted it.
     *
     * @param list<string> $arguments
     */
    public function compose(array $arguments): bool
    {
        return $this->composer->run($arguments, $this->project) === 0 && ! $this->interrupted;
    }

    public function interrupt(): void
    {
        $this->interrupted = true;
    }

    /** Puts the application back as it was and says so, or names the files it could not put back. */
    public function undo(Output $output): void
    {
        $output->writeln('<e>✗ The change did not complete; kcli puts the application back.</e>');

        $lost = [];

        foreach ($this->before as $path => $content) {
            if (! self::put(path: $path, content: $content, mode: $this->modes[$path])) {
                $lost[] = $path;
            }
        }

        krsort($this->absent);

        foreach (array_keys($this->absent) as $directory) {
            if (is_dir($directory) && scandir($directory) === ['.', '..']) {
                self::quietly(static fn(): bool => rmdir($directory));
            }
        }

        if ($lost !== []) {
            $output->writeln('<e>  kcli could not put these files back. Restore them from version control, then run composer install:</e>');
            array_walk($lost, fn(string $path) => $output->writeln('  ' . AnsiFormatter::escape(substr($path, \strlen($this->project) + 1))));

            return;
        }

        $output->writeln($this->composer->run(['install', '--no-interaction'], $this->project) === 0
            ? '  The application is as it was before the command.'
            : '  composer.json, composer.lock and the other files are as they were; run composer install to bring vendor/ back.');
    }

    private function copyManifest(string $copy): void
    {
        foreach (['.json', '.lock'] as $extension) {
            $content = $this->before[$this->project . '/composer' . $extension] ?? null;

            if (\is_string($content) && file_put_contents($copy . $extension, $content) === false) {
                throw WriteFailedException::fileNotWritten($copy . $extension);
            }
        }
    }

    /** Whether the file is as it was: with its content and mode, or absent. */
    private static function put(string $path, string|false|null $content, int $mode): bool
    {
        clearstatcache();

        if (! \is_string($content)) {
            // A file that could not be read cannot be written back: it is as it was while it is there.
            return $content === null ? ! is_file($path) || self::quietly(static fn(): bool => unlink($path)) : is_file($path);
        }

        return self::quietly(static function () use ($path, $content, $mode): bool {
            if (is_file($path) && file_get_contents($path) === $content) {
                return ((int) fileperms($path) & 0o7777) === $mode || chmod($path, $mode);
            }

            return (is_dir(\dirname($path)) || mkdir(\dirname($path), 0o775, true)) && self::replace(path: $path, content: $content, mode: $mode);
        });
    }

    /** Writes beside the file and renames: a write that fails, as on a full disk, leaves the file it would replace. */
    private static function replace(string $path, string $content, int $mode): bool
    {
        $target    = is_link($path) ? (string) realpath($path) : $path;
        $temporary = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';

        $written = file_put_contents($temporary, $content) === \strlen($content);

        // Run as root in a container, the file keeps its owner; anyone else already owns what was written.
        $written && is_file($target) && chown($temporary, (int) fileowner($target));

        if ($written && chmod($temporary, $mode) && rename($temporary, $target)) {
            return true;
        }

        is_file($temporary) && unlink($temporary);

        return ($written || ! is_writable(\dirname($target))) && self::overwrite(target: $target, content: $content, mode: $mode);
    }

    /** Writes into the file: a mount of its own refuses the rename, and some directories take no new file. */
    private static function overwrite(string $target, string $content, int $mode): bool
    {
        return is_file($target) && file_put_contents($target, $content) === \strlen($content) && chmod($target, $mode);
    }

    /**
     * Runs a step whose result says whether it worked, without the PHP warning:
     * an error handler that throws on it would stop the steps that follow.
     *
     * @template T
     *
     * @param \Closure(): T $step
     *
     * @return T
     */
    private static function quietly(\Closure $step): mixed
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $step();
        } finally {
            restore_error_handler();
        }
    }

    /** @return array<string, array<array-key, mixed>> */
    private static function packages(string $lock): array
    {
        /** @var mixed $data */
        $data = is_file($lock) ? json_decode((string) file_get_contents($lock), true) : null;

        return \is_array($data) ? [...self::byName($data['packages'] ?? null), ...self::byName($data['packages-dev'] ?? null)] : [];
    }

    /** @return array<string, array<array-key, mixed>> */
    private static function byName(mixed $entries): array
    {
        $packages = [];

        /** @var mixed $entry */
        foreach (\is_array($entries) ? $entries : [] as $entry) {
            /** @var mixed $name */
            $name = \is_array($entry) ? ($entry['name'] ?? null) : null;

            if (\is_array($entry) && \is_string($name)) {
                $packages[$name] = $entry;
            }
        }

        return $packages;
    }
}
