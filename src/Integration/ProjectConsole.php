<?php

declare(strict_types=1);

namespace KaririCode\Cli\Integration;

use KaririCode\Console\ValueObject\GlobalOptions;

/**
 * Runs a fixed set of commands registered by the project's console.
 *
 * Preconditions: the operator trusts the selected project; its own console
 * and the recipe that registers the requested command must be installed.
 * Thread-safety: does not change the parent process's working directory.
 * Side effects: executes project PHP; the selected command can write files
 * or change the database configured by the project, depending on the command.
 *
 * Example: kcli --project=./books migrate --dry-run
 * References: ADR-016 (application console); ORM ADR-023 (migrations).
 *
 * @see https://www.php.net/manual/en/function.proc-open.php
 * @internal
 */
final class ProjectConsole
{
    private const array COMMANDS = [
        'make:migration',
        'migrate',
        'migrate:status',
        'migrate:rollback',
        'openapi:export',
    ];

    /** @param list<string> $tokens */
    public static function supports(array $tokens): bool
    {
        $options = GlobalOptions::parse($tokens, interactive: true);
        $command = $options->commandName === 'help' ? ($options->passthrough[0] ?? null) : $options->commandName;

        return !$options->wantsVersion && in_array($command, self::COMMANDS, true);
    }

    /** @param list<string> $tokens */
    public static function dispatch(string $root, array $tokens): int
    {
        $directory = $root === '' ? false : realpath($root);
        if (!self::supports($tokens) || $directory === false || !is_file($directory . '/bin/console')) {
            fwrite(STDERR, 'Run from a trusted application root with bin/console, or select it with --project=PATH.' . PHP_EOL);

            return 2;
        }

        // Keep argument boundaries, the application's streams and exit status.
        // The project console owns option parsing, boot and command behavior.
        $process = proc_open(
            [PHP_BINARY, 'bin/console', ...$tokens],
            [STDIN, STDOUT, STDERR],
            $pipes,
            $directory,
            options: ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            fwrite(STDERR, 'Could not start the project console.' . PHP_EOL);

            return 1;
        }

        $status = proc_close($process);

        return $status < 0 ? 1 : $status;
    }
}
