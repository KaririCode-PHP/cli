<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Recipe;

use KaririCode\Cli\Contract\ComposerRunner;
use KaririCode\Cli\Core\Application\SystemCall;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;

/**
 * One change of the packages of an application, which ends whole or leaves
 * the application as it was (ADR-017, amendment of 2026-12-22).
 *
 * rehearse() asks Composer what it would lock, in a copy of the manifest,
 * so a command can refuse before anything changes. From its construction
 * on, a change remembers what each file held, its mode, its owner and its
 * group: undo() puts them back, removes the files and directories that were
 * not there, and runs composer install, which brings vendor/ back to
 * composer.lock. Each file goes back whole or keeps what it holds; undo()
 * names those it could not put back and then leaves composer install to the
 * person. A command that gets a signal calls interrupt(): Composer, which a
 * terminal also signals, ends on its own, and what is under way counts as not
 * completed.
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

    /** @var array<string, array{int, int, int}> path => the mode, the owner and the group of the file */
    private array $marks = [];

    /** @var array<string, string> path => where the symbolic link of that name leads */
    private array $links = [];

    /** @var array<string, array{int, int, int}> path => the mode, the owner and the group of each directory that was there */
    private array $directories = [];

    /** @var array<string, true> the directories that were not there */
    private array $absent = [];

    private bool $interrupted = false;

    /** Whether vendor/ holds the development packages; Composer notes there when they were left out. */
    private readonly bool $development;

    public function __construct(
        private readonly ComposerRunner $composer,
        public readonly string $project,
    ) {
        $this->development = (self::json($project . '/vendor/composer/installed.json')['dev'] ?? true) !== false;
        $this->remember(['composer.json', 'composer.lock', RecipeLock::FILE, RecipeInstaller::ENV_FILE]);
    }

    /** @param list<string> $files paths of the application that are about to change */
    public function remember(array $files): void
    {
        foreach ($files as $file) {
            $path                = $this->project . '/' . $file;
            $this->before[$path] = is_file($path) ? self::quietly(static fn(): string|false => file_get_contents($path)) : null;
            $this->marks[$path]  = is_file($path) ? self::marks($path) : [0, 0, 0];

            if (is_link($path)) {
                $this->links[$path] = (string) readlink($path);
            }

            for ($directory = \dirname($path); $directory !== $this->project && $directory !== \dirname($directory); $directory = \dirname($directory)) {
                is_dir($directory) ? $this->directories[$directory] ??= self::marks($directory) : $this->absent[$directory] = true;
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

        $lost = $this->directoriesLost();

        foreach ($this->before as $path => $content) {
            if (! $this->link($path) || ! self::put(path: $path, content: $content, marks: $this->marks[$path])) {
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
            $output->writeln('<e>  kcli could not put these back as they were. Restore them from version control and check their owner and group, then run composer install:</e>');
            array_walk($lost, fn(string $path) => $output->writeln('  ' . AnsiFormatter::escape(substr($path, \strlen($this->project) + 1))));

            return;
        }

        $arguments = ['install', '--no-interaction', ...($this->development ? [] : ['--no-dev'])];
        $installed = $this->composer->run($arguments, $this->project) === 0;
        $this->dropNewLock();
        $output->writeln($installed
            ? '  The application is as it was before the command.'
            : '  composer.json, composer.lock and the other files are as they were; run composer ' . implode(' ', array_diff($arguments, ['--no-interaction'])) . ' to bring vendor/ back.');
    }

    /**
     * Makes the directories that are gone, with the mode, the owner and the group they had.
     *
     * @return list<string> those that could not be made like that
     */
    private function directoriesLost(): array
    {
        ksort($this->directories); // a directory before those inside it

        return array_values(array_filter(array_keys($this->directories), fn(string $path): bool => ! is_dir($path) && ! self::quietly(function () use ($path): bool {
            [$mode, $owner, $group] = $this->directories[$path];

            return mkdir($path, 0o700) && self::give(path: $path, owner: $owner, group: $group) && chmod($path, $mode);
        })));
    }

    /** Whether the path is the symbolic link that it was, when it was one. What it leads to was never removed. */
    private function link(string $path): bool
    {
        $target = $this->links[$path] ?? null;

        return $target === null || self::quietly(static fn(): bool => is_link($path)
            ? readlink($path) === $target
            : (! file_exists($path) || unlink($path)) && symlink($target, $path));
    }

    /** composer install writes a composer.lock where there is none. */
    private function dropNewLock(): void
    {
        $path = $this->project . '/composer.lock';

        if ($this->before[$path] === null && is_file($path)) {
            self::quietly(static fn(): bool => unlink($path));
        }
    }

    private function copyManifest(string $copy): void
    {
        foreach (['.json', '.lock'] as $extension) {
            $content = $this->before[$this->project . '/composer' . $extension] ?? null;

            $system = new SystemCall();

            if (\is_string($content) && ! $system->run(static fn(): bool => file_put_contents($copy . $extension, $content) !== false)) {
                throw WriteFailedException::fileNotWritten($copy . $extension, $system->reason);
            }
        }
    }

    /**
     * Whether the file is as it was: with its content and mode, or absent. A file that was gone and comes back
     * without its group counts only when everyone may read it; otherwise it may be closed to a web server now.
     *
     * @param array{int, int, int} $marks
     */
    private static function put(string $path, string|false|null $content, array $marks): bool
    {
        clearstatcache();

        if (! \is_string($content)) {
            // A file that could not be read cannot be written back: it is as it was while it is there.
            return $content === null ? ! is_file($path) || self::quietly(static fn(): bool => unlink($path)) : is_file($path);
        }

        return self::quietly(static function () use ($path, $content, $marks): bool {
            if (is_file($path) && file_get_contents($path) === $content) {
                return self::allow($path, $marks[0]);
            }

            return (is_dir(\dirname($path)) || mkdir(\dirname($path), 0o775, true))
                && self::replace(path: $path, content: $content, marks: $marks)
                && (filegroup($path) === $marks[2] || ($marks[0] & 0o004) !== 0);
        });
    }

    /**
     * Writes beside the file and renames: a write that fails, as on a full disk, leaves the file it would replace.
     * A file whose owner or group the new one cannot have is written into instead, and so keeps them.
     *
     * @param array{int, int, int} $marks
     */
    private static function replace(string $path, string $content, array $marks): bool
    {
        [$mode, $owner, $group] = $marks;

        $target    = is_link($path) ? (string) realpath($path) : $path;
        $temporary = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $written   = file_put_contents($temporary, $content) === \strlen($content);

        if ($written && (self::give(path: $temporary, owner: $owner, group: $group) || ! is_file($target)) && chmod($temporary, $mode) && rename($temporary, $target)) {
            return true;
        }

        is_file($temporary) && unlink($temporary);

        return ($written || ! is_writable(\dirname($target))) && self::overwrite(target: $target, content: $content, mode: $mode);
    }

    /** Whether the file now has the owner and the group. Only root gives it another owner; its owner, a group of theirs. */
    private static function give(string $path, int $owner, int $group): bool
    {
        $owned = fileowner($path) === $owner || chown($path, $owner);

        return (filegroup($path) === $group || chgrp($path, $group)) && $owned;
    }

    /**
     * Writes into the file: a mount of its own refuses the rename, and some directories take no new file.
     * When the content does not fit, what the file held goes back.
     */
    private static function overwrite(string $target, string $content, int $mode): bool
    {
        $held = is_file($target) ? file_get_contents($target) : false;

        if ($held === false || file_put_contents($target, $content) !== \strlen($content)) {
            $held === false || file_put_contents($target, $held);

            return false;
        }

        return self::allow($target, $mode);
    }

    /** Only the owner may set a mode, so one that the file has already is left alone. */
    private static function allow(string $path, int $mode): bool
    {
        return ((int) fileperms($path) & 0o7777) === $mode || chmod($path, $mode);
    }

    /**
     * @template T
     *
     * @param \Closure(): T $step
     *
     * @return T
     */
    private static function quietly(\Closure $step): mixed
    {
        return (new SystemCall())->run($step);
    }

    /** @return array{int, int, int} the mode, the owner and the group */
    private static function marks(string $path): array
    {
        return [(int) fileperms($path) & 0o7777, (int) fileowner($path), (int) filegroup($path)];
    }

    /** @return array<string, array<array-key, mixed>> */
    private static function packages(string $lock): array
    {
        $data = self::json($lock);

        return [...self::byName($data['packages'] ?? null), ...self::byName($data['packages-dev'] ?? null)];
    }

    /** @return array<array-key, mixed> what a JSON file holds; empty when there is none or it holds no object */
    private static function json(string $path): array
    {
        /** @var mixed $data */
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return \is_array($data) ? $data : [];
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
