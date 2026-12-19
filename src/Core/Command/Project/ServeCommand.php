<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Project;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\OptionDescriptor;

/**
 * Start the PHP development server for an installed KaririCode application.
 *
 * Preconditions: run from a trusted project root with Composer dependencies.
 * Thread-safety: each invocation owns one foreground server process.
 * Side effects: listens on loopback and writes server diagnostics to the terminal.
 * Example:
 *     kcli serve --port=8080
 *
 * References: ADR-016, ADR-019; PHP CLI development server manual.
 * @see https://www.php.net/manual/en/features.commandline.webserver.php
 * @internal
 */
#[AsCommand(name: 'serve', description: 'Start the local PHP development server')]
final class ServeCommand implements Command
{
    public string $name {
        get => 'serve';
    }

    public string $description {
        get => 'Start the local PHP development server';
    }

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addOption(new OptionDescriptor(
            name: 'port',
            description: 'Local port, from 1 to 65535 (default: 8000)',
            acceptsValue: true,
            default: '8000',
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $port = InputValue::text(input: $input, option: 'port', default: '8000');

        if (preg_match('/\A[1-9][0-9]{0,4}\z/', $port) !== 1 || (int) $port > 65535) {
            $output->errorOutput->writeln('The port must be an integer from 1 to 65535. Try kcli serve --port=8000.');

            return ExitCode::Invalid;
        }

        if (!is_file('composer.json') || !is_file('public/index.php')) {
            $output->errorOutput->writeln('No application entry point found. Run kcli serve from a project with composer.json and public/index.php.');

            return ExitCode::Failure;
        }

        if (!is_readable('vendor/autoload.php')) {
            $output->errorOutput->writeln('Dependencies are missing. Run composer install, then kcli serve.');

            return ExitCode::Failure;
        }

        if (!function_exists('proc_open')) {
            $output->errorOutput->writeln('PHP cannot start a process. Enable proc_open in your CLI PHP configuration.');

            return ExitCode::Failure;
        }

        $address = '127.0.0.1:' . $port;
        $output->writeln('Starting the development server at http://' . $address . ' (Ctrl+C to stop).');
        $process = proc_open(command: [PHP_BINARY, '-S', $address, '-t', 'public'], descriptor_spec: [STDIN, STDOUT, STDERR], pipes: $pipes);
        if (!is_resource($process) || proc_close($process) !== 0) {
            $output->errorOutput->writeln('The development server exited with an error. See the PHP message above; if the port is in use, try kcli serve --port=8080.');

            return ExitCode::Failure;
        }

        return ExitCode::Success;
    }
}
