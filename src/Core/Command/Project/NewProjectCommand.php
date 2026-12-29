<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Project;

use KaririCode\Cli\Core\Application\DestinationLinks;
use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ProjectInstaller;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Core\Generator\ProjectGenerator;
use KaririCode\Cli\Core\Recipe\ProcessComposerRunner;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Enum\ProjectPreset;
use KaririCode\Cli\ValueObject\ProjectSetup;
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
 *
 * ```php
 * use KaririCode\Cli\Core\Command\Project\NewProjectCommand;
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new NewProjectCommand(new GeneratorRegistry()));
 * $output = new BufferedOutput();
 *
 * $status = $application->dispatch(new ArgvInput(['new', 'hello-api', '--dry-run']), $output);
 *
 * assert($status === 0);
 * assert(str_contains($output->buffer, 'hello-api/composer.json'));
 * ```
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
            name: 'preset',
            description: 'Application preset: minimal or api. The api preset installs its official recipes.',
            acceptsValue: true,
            default: 'minimal',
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
            name: 'git',
            description: 'Initialize Git and record the generated files if an identity is configured',
            acceptsValue: false,
            default: false,
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'no-git',
            description: 'Do not initialize Git (the default in 5.x)',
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
        $typed  = trim(InputValue::argument($input, 'directory'));
        $dryRun = InputValue::flag($input, 'dry-run');
        $force  = InputValue::flag($input, 'force');
        $setup  = self::setup($input, $output);
        if ($setup === null) {
            return ExitCode::Invalid;
        }

        if ($setup->staged() && !self::validSetupRequest(input: $input, name: $typed, force: $force, setup: $setup)) {
            $output->errorOutput->writeln('Use --install or --git with a new directory name such as hello-api, without --force or contradictory switches.');

            return ExitCode::Invalid;
        }

        $directory = $typed === '.' ? rtrim((string) getcwd(), '/\\') : ScaffoldRunner::outputPath($typed);

        try {
            $generator = new ProjectGenerator($this->generators->get(GeneratorTarget::Flow));
            $package   = self::package($directory);

            if ($setup->staged() && !$dryRun) {
                $result = $this->installer->install(
                    generate: static fn(string $stage): array => $generator->generate(directory: $stage, package: $package, preset: $setup->preset),
                    target: $directory,
                    output: $output,
                    setup: $setup,
                );
                if (!$result->isSuccess()) {
                    return $result;
                }
            } else {
                $files = $generator->generate(directory: $directory, package: $package, preset: $setup->preset);
                DestinationLinks::refuse(directory: $directory, files: $files);
                ScaffoldRunner::write(files: $files, dryRun: $dryRun, force: $force, output: $output);
            }
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        if ($dryRun) {
            self::preview($setup, $output);
        } else {
            self::nextSteps(directory: $directory, name: $typed, installed: $setup->composer, output: $output);
        }

        return ExitCode::Success;
    }

    private static function setup(Input $input, Output $output): ?ProjectSetup
    {
        $preset = ProjectPreset::fromFlag(InputValue::text(input: $input, option: 'preset', default: 'minimal'));
        if ($preset === null) {
            $output->errorOutput->writeln('Unknown preset. Choose --preset=minimal or --preset=api.');

            return null;
        }

        if ($preset === ProjectPreset::Api && InputValue::flag($input, 'no-install')) {
            $output->errorOutput->writeln('The API preset needs its installed package recipes. Omit --no-install or use --dry-run to preview.');

            return null;
        }

        return new ProjectSetup(
            composer: $preset === ProjectPreset::Api || InputValue::flag($input, 'install'),
            git: InputValue::flag($input, 'git'),
            preset: $preset,
        );
    }

    private static function validSetupRequest(Input $input, string $name, bool $force, ProjectSetup $setup): bool
    {
        return !$force && ProjectInstaller::validName($name)
            && !($setup->composer && InputValue::flag($input, 'no-install'))
            && !($setup->git && InputValue::flag($input, 'no-git'));
    }

    private static function preview(ProjectSetup $setup, Output $output): void
    {
        if ($setup->composer) {
            $output->writeln('Would install dependencies with Composer. No process was started.');
        }
        if ($setup->git) {
            $output->writeln('Would initialize Git. No process was started.');
        }
        if ($setup->preset === ProjectPreset::Api) {
            $output->writeln('Would apply the package recipes for kariricode/openapi and kariricode/rest-api.');
        }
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
