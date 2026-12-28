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
 * Generates an application Service class.
 *
 * ServiceGenerator was registered in GeneratorRegistry since 4.0.0 but had
 * no command, so the target was unreachable from the CLI (added in 4.1.0).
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
 * use KaririCode\Cli\Core\Command\Make\MakeServiceCommand;
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new MakeServiceCommand(new GeneratorRegistry()));
 * $output = new BufferedOutput();
 *
 * $status = $application->dispatch(new ArgvInput(['make:service', 'Checkout', '--dry-run']), $output);
 *
 * assert($status === 0);
 * assert(str_contains($output->buffer, 'class CheckoutService'));
 * ```
 *
 * References: ADR-008.
 * @see https://www.php-fig.org/psr/psr-4/
 *
 * @api
 */
#[AsCommand(name: 'make:service', description: 'Generate an application service class')]
final class MakeServiceCommand implements Command
{
    public string $name {
        get => 'make:service';
    }

    public string $description {
        get => 'Generate an application service class';
    }

    public function __construct(
        private readonly GeneratorRegistry $generators,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(
            name: 'name',
            description: 'Class name (e.g. UserRegistration → UserRegistrationService)',
            required: true,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'namespace',
            description: 'PHP namespace',
            shortcut: 'N',
            default: 'App\\Service',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'path',
            description: 'Output directory',
            shortcut: 'p',
            default: 'src/Service',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'dry-run',
            description: 'Preview without writing',
            acceptsValue: false,
            default: false,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'force',
            description: 'Overwrite if exists',
            shortcut: 'f',
            acceptsValue: false,
            default: false,
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        try {
            $context = new GeneratorContext(
                className: ScaffoldRunner::className(InputValue::argument($input, 'name'), 'Service'),
                namespace: InputValue::text(input: $input, option: 'namespace', default: 'App\\Service'),
                target: GeneratorTarget::Service,
                outputPath: ScaffoldRunner::outputPath(InputValue::text(input: $input, option: 'path', default: 'src/Service')),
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
