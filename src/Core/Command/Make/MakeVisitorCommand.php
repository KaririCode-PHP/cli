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
 * Scaffolds a KaririCode\Parser NodeVisitor implementation.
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
 * use KaririCode\Cli\Core\Command\Make\MakeVisitorCommand;
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new MakeVisitorCommand(new GeneratorRegistry()));
 * $output = new BufferedOutput();
 *
 * $input = new ArgvInput(['make:visitor', 'ImportCollector', '--dry-run']);
 * $status = $application->dispatch($input, $output);
 *
 * assert($status === 0);
 * assert(str_contains($output->buffer, 'ImportCollectorVisitor'));
 * ```
 *
 * References: ADR-008.
 * @see https://www.php-fig.org/psr/psr-4/
 *
 * @api
 */
#[AsCommand(name: 'make:visitor', description: 'Scaffold a Parser NodeVisitor implementation')]
final class MakeVisitorCommand implements Command
{
    public string $name {
        get => 'make:visitor';
    }

    public string $description {
        get => 'Scaffold a Parser NodeVisitor implementation';
    }

    public function __construct(
        private readonly GeneratorRegistry $registry,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(
            name: 'name',
            description: 'Visitor class name (e.g. ImportCollector)',
            required: true,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'namespace',
            description: 'Target namespace',
            shortcut: 'N',
            default: 'App\\Parser\\Visitor',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'path',
            description: 'Output directory',
            shortcut: 'p',
            default: 'src/Parser/Visitor',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'dry-run',
            description: 'Preview without writing files',
            acceptsValue: false,
            default: false,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'force',
            description: 'Overwrite existing files',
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
                className: ScaffoldRunner::className(InputValue::argument($input, 'name'), 'Visitor'),
                namespace: InputValue::text(input: $input, option: 'namespace', default: 'App\\Parser\\Visitor'),
                target: GeneratorTarget::Visitor,
                outputPath: ScaffoldRunner::outputPath(InputValue::text(input: $input, option: 'path', default: 'src/Parser/Visitor')),
                dryRun: InputValue::flag($input, 'dry-run'),
                force: InputValue::flag($input, 'force'),
            );

            (new ScaffoldRunner($this->registry))->run($context, $output);
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        return ExitCode::Success;
    }
}
