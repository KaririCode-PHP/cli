<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Project;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ProjectInstaller;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Core\Generator\ProjectGenerator;
use KaririCode\Cli\Core\Recipe\ProcessComposerRunner;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Console\ValueObject\OptionDescriptor;
use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Creates a KaririCode application in a directory: Composer manifest, HTTP
 * and console entries, route and command lists, and a first flow with its
 * test (ADR-016). The Composer name is app/<directory>, in lower case.
 *
 * Preconditions: none of the files exists in the directory, unless --force;
 * the check covers every file before any is written.
 *
 * Thread-safety: stateless between dispatches.
 *
 * Side effects: creates the directory and writes the files through
 * FileWriter unless --dry-run, and lines to Output; exit 1 on any
 * kariricode/contract exception.
 *
 * Example:
 *   kcli new hello-api
 *
 * References: ADR-008, ADR-015, ADR-016.
 *
 * @see https://getcomposer.org/doc/04-schema.md#name
 *
 * @api
 */
#[AsCommand(name: 'new', description: 'Create a KaririCode application with a first flow served over HTTP and the console')]
final class NewProjectCommand implements Command
{
    public string $name {
        get => 'new';
    }

    public string $description {
        get => 'Create a KaririCode application with a first flow served over HTTP and the console';
    }

    public function __construct(
        private readonly GeneratorRegistry $generators,
        private readonly ProjectInstaller $installer = new ProjectInstaller(new ProcessComposerRunner()),
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(
            name: 'directory',
            description: 'Directory to create the application in, such as hello-api ("." for the current one)',
            required: true,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'dry-run',
            description: 'Preview without writing',
            acceptsValue: false,
            default: false,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'install',
            description: 'Install dependencies before publishing a new project directory',
            acceptsValue: false,
            default: false,
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'no-install',
            description: 'Generate only (the default in 5.x)',
            acceptsValue: false,
            default: false,
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'force',
            description: 'Overwrite files that exist',
            shortcut: 'f',
            acceptsValue: false,
            default: false,
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $typed   = trim(InputValue::argument($input, 'directory'));
        $dryRun  = InputValue::flag($input, 'dry-run');
        $force   = InputValue::flag($input, 'force');
        $install = InputValue::flag($input, 'install');

        if ($install && !self::validInstallRequest(input: $input, name: $typed, force: $force)) {
            $output->errorOutput->writeln('Use --install with a new directory name such as hello-api, without --force or --no-install.');

            return ExitCode::Invalid;
        }

        $directory = $typed === '.' ? rtrim((string) getcwd(), '/\\') : ScaffoldRunner::outputPath($typed);

        try {
            $generator = new ProjectGenerator($this->generators->get(GeneratorTarget::Flow));
            $package   = self::package($directory);

            if ($install && !$dryRun) {
                $result = $this->installer->install(
                    generate: static fn(string $stage): array => $generator->generate($stage, $package),
                    target: $directory,
                    output: $output,
                );
                if (!$result->isSuccess()) {
                    return $result;
                }
            } else {
                ScaffoldRunner::write(files: $generator->generate($directory, $package), dryRun: $dryRun, force: $force, output: $output);
            }
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        if ($dryRun) {
            if ($install) {
                $output->writeln('Would install dependencies with Composer and publish the project. No process was started.');
            }
        } else {
            self::nextSteps(directory: $directory, name: $typed, installed: $install, output: $output);
        }

        return ExitCode::Success;
    }

    private static function validInstallRequest(Input $input, string $name, bool $force): bool
    {
        return !$force && !InputValue::flag($input, 'no-install') && ProjectInstaller::validName($name);
    }

    private static function nextSteps(string $directory, string $name, bool $installed, Output $output): void
    {
        $output->writeln('');
        $output->writeln('<info>✓</info> Application: ' . AnsiFormatter::escape($directory));
        $output->writeln('');
        $output->writeln('  cd ' . AnsiFormatter::escape($name));
        if (!$installed) {
            $output->writeln('  composer install');
        }
        $output->writeln('  kcli serve');
    }

    /** app/<directory name>, lower case, with "-" for any run of other characters. */
    private static function package(string $directory): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(basename($directory))), '-');

        return 'app/' . ($slug === '' ? 'application' : $slug);
    }
}
