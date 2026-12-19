<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Application;

use KaririCode\Cli\Contract\ComposerRunner;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;

/**
 * Builds and installs a new application before publishing its directory.
 *
 * Preconditions: the target is a new name in the caller's trusted working directory.
 * Thread-safety: concurrent cooperating kcli processes share an exclusive directory claim.
 * Side effects: stages files on disk and runs Composer without scripts or plugins.
 * Example:
 *     kcli new hello-api --install
 *
 * References: ADR-019; ADR-022; ADR-008 (FileWriter).
 * @see https://www.php.net/manual/en/function.rename.php
 * @internal
 */
final readonly class ProjectInstaller
{
    /** @var list<string> */
    private const array INSTALL = ['install', '--no-interaction', '--no-progress', '--prefer-dist', '--no-plugins', '--no-scripts'];

    public function __construct(private ComposerRunner $composer) {}

    public static function validName(string $name): bool
    {
        return preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?\z/i', $name) === 1
            && preg_match('/\A(?:CON|PRN|AUX|NUL|COM[0-9]|LPT[0-9])\z/i', $name) !== 1;
    }

    /** @param \Closure(string): list<GeneratedFile> $generate */
    public function install(\Closure $generate, string $target, Output $output): ExitCode
    {
        if (self::occupied($target)) {
            return self::destinationExists($output);
        }

        $claim = dirname($target) . '/.kcli-install-' . strtolower(basename($target));
        if (!@mkdir($claim, 0o700)) {
            $output->errorOutput->writeln('Could not reserve the project name. Verify the parent is writable and that another kcli install is not running.');
            $output->errorOutput->writeln('Check this reservation directory: ' . AnsiFormatter::escape($claim));

            return ExitCode::Failure;
        }

        $stage = $claim . '/app';

        try {
            return $this->prepareAndPublish(generate: $generate, stage: $stage, target: $target, output: $output);
        } finally {
            if (self::occupied($stage)) {
                self::clean($stage);
            }
            if (!@rmdir($claim)) {
                $output->errorOutput->writeln('Could not clean the staging directory. Review it before retrying: ' . AnsiFormatter::escape($claim));
            }
        }
    }

    /** @param \Closure(string): list<GeneratedFile> $generate */
    private function prepareAndPublish(\Closure $generate, string $stage, string $target, Output $output): ExitCode
    {
        $output->writeln('1/3 Generate the application in a private staging directory.');
        $files = $generate($stage);
        foreach ($files as $file) {
            if (!self::contains($stage, $file->path)) {
                $output->errorOutput->writeln('A generator returned a path outside the staging directory. No project was published.');

                return ExitCode::Failure;
            }
        }
        new FileWriter(dryRun: false, force: false)->writeAll($files);

        $output->writeln('2/3 Install dependencies with Composer; scripts and plugins are disabled.');
        $status = $this->composer->run(self::INSTALL, $stage);
        if ($status !== 0 || !is_readable($stage . '/vendor/autoload.php')) {
            $output->errorOutput->writeln('Composer did not install the application. No project was published. Run kcli doctor and check the Composer diagnostics.');

            return ExitCode::Failure;
        }

        $output->writeln('3/3 Publish the installed project.');
        if (self::occupied($target)) {
            return self::destinationExists($output);
        }

        if (!@rename($stage, $target)) {
            $output->errorOutput->writeln('Could not publish the staged project. Check permissions and choose a new directory name.');

            return ExitCode::Failure;
        }

        return ExitCode::Success;
    }

    private static function contains(string $stage, string $path): bool
    {
        $prefix    = str_replace('\\', '/', $stage) . '/';
        $candidate = str_replace('\\', '/', $path);
        if (!str_starts_with($candidate, $prefix)) {
            return false;
        }

        $segments = explode('/', substr($candidate, strlen($prefix)));

        return array_all($segments, static fn(string $part): bool => $part !== '' && $part !== '.' && $part !== '..' && !str_contains($part, ':'));
    }

    private static function occupied(string $path): bool
    {
        clearstatcache(clear_realpath_cache: true, filename: $path);

        return file_exists($path) || is_link($path);
    }

    private static function destinationExists(Output $output): ExitCode
    {
        $output->errorOutput->writeln('The project destination already exists. Choose a new directory name; staged installation does not overwrite it.');

        return ExitCode::Failure;
    }

    private static function clean(string $stage): void
    {
        if (is_link($stage) || !is_dir($stage)) {
            @unlink($stage);

            return;
        }

        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            \assert($entry instanceof \SplFileInfo);
            if (!$entry->isLink() && $entry->isDir()) {
                @rmdir($entry->getPathname());
            } else {
                @unlink($entry->getPathname());
            }
        }
        @rmdir($stage);
    }
}
