<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Cache;

use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;

/**
 * Compile an application's boot artifacts in its own PHP process.
 *
 * Preconditions: run in a trusted project with an app.php build command.
 * Thread-safety: the application owns atomic publication.
 * Side effects: runs the local build and prints only its release digest.
 *
 * Example:
 *
 *     kcli cache:build
 *
 * References: KC-28B, orders starter.
 *
 * @see https://www.php.net/manual/en/function.proc-open.php
 * @internal
 */
#[AsCommand(name: 'cache:build', description: 'Compile application routes, services and settings')]
final class BuildCacheCommand implements Command
{
    public string $name {
        get => 'cache:build';
    }

    public string $description {
        get => 'Compile application routes, services and settings';
    }

    #[\Override]
    public function configure(InputDefinition $definition): void {}

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        if (!is_file('app.php') || getenv('APP_BUILD') !== false) {
            $output->writeln('Run from a trusted application root with APP_BUILD unset.');

            return ExitCode::Invalid;
        }

        $null    = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open([PHP_BINARY, 'app.php', 'build'], [
            ['file', $null, 'r'],
            ['pipe', 'w'],
            ['file', $null, 'w'],
        ], $pipes);
        if (!is_resource($process)) {
            return ExitCode::Failure;
        }

        $digest = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1) {
            $output->writeln('Build failed. Check php app.php build in the application.');

            return ExitCode::Failure;
        }

        $output->writeln($digest);

        return ExitCode::Success;
    }
}
