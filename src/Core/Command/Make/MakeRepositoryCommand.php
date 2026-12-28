<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Make;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\ValueObject\GeneratorContext;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Console\ValueObject\OptionDescriptor;
use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Generates a Repository interface + DbRepository implementation.
 *
 * ARFA 1.3: P4. Spec V4.3.3: Console command, final and stateless; delegates to
 * ScaffoldRunner (ADR-008).
 *
 * Preconditions: the working directory is the project root; GeneratorContext validates
 * names and namespaces.
 * Thread-safety: stateless between dispatches.
 * Side effects: writes files through FileWriter unless --dry-run, and lines to
 * Output; exit 1 on any kariricode/contract exception.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Command\Make\MakeRepositoryCommand;
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new MakeRepositoryCommand(new GeneratorRegistry()));
 * $output = new BufferedOutput();
 *
 * $status = $application->dispatch(new ArgvInput(['make:repository', 'Order', '--dry-run']), $output);
 *
 * assert($status === 0);
 * assert(str_contains($output->buffer, 'DbOrderRepository'));
 * ```
 *
 * References: ADR-008.
 * @see https://www.php-fig.org/psr/psr-4/
 *
 * @api
 */
#[AsCommand(name: 'make:repository', description: 'Generate a Repository interface + DB implementation skeleton')]
final class MakeRepositoryCommand implements Command
{
    public string $name {
        get => 'make:repository';
    }

    public string $description {
        get => 'Generate a Repository interface + DB implementation skeleton';
    }

    public function __construct(
        private readonly GeneratorRegistry $generators,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(
            name: 'name',
            description: 'Repository name (e.g. UserRepository)',
            required: true,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'namespace',
            shortcut: 'N',
            description: 'PHP namespace',
            default: 'App\\Repository',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'path',
            shortcut: 'p',
            description: 'Output directory',
            default: 'src/Repository',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'dry-run',
            description: 'Preview without writing',
            acceptsValue: false,
            default: false,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'force',
            shortcut: 'f',
            description: 'Overwrite if exists',
            acceptsValue: false,
            default: false,
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        try {
            $context = new GeneratorContext(
                className: ScaffoldRunner::className(InputValue::argument($input, 'name'), 'Repository'),
                namespace: InputValue::text(input: $input, option: 'namespace', default: 'App\\Repository'),
                target: GeneratorTarget::Repository,
                outputPath: ScaffoldRunner::outputPath(InputValue::text(input: $input, option: 'path', default: 'src/Repository')),
                dryRun: InputValue::flag($input, 'dry-run'),
                force: InputValue::flag($input, 'force'),
            );

            (new ScaffoldRunner($this->generators))->run($context, $output);
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        return ExitCode::Success;
    }
}
