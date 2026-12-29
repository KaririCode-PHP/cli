<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Make;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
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
 * Generates a domain Entity class.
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
 * use KaririCode\Cli\Core\Command\Make\MakeEntityCommand;
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new MakeEntityCommand(new GeneratorRegistry(), new FieldInferenceEngine()));
 * $output = new BufferedOutput();
 *
 * $input = new ArgvInput(['make:entity', 'Customer', '--fields=name:string,email', '--dry-run']);
 * $status = $application->dispatch($input, $output);
 *
 * assert($status === 0);
 * assert(str_contains($output->buffer, 'class Customer'));
 * ```
 *
 * References: ADR-008.
 * @see https://www.php-fig.org/psr/psr-4/
 *
 * @api
 */
#[AsCommand(name: 'make:entity', description: 'Generate a domain Entity class')]
final class MakeEntityCommand implements Command
{
    public string $name {
        get => 'make:entity';
    }

    public string $description {
        get => 'Generate a domain Entity class';
    }

    public function __construct(
        private readonly GeneratorRegistry $generators,
        private readonly FieldInferenceEngine $inference,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(
            name: 'name',
            description: 'Entity class name (e.g. User, Order)',
            required: true,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'fields',
            description: 'Comma-separated fields: name:type,...',
            default: '',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'namespace',
            description: 'PHP namespace',
            shortcut: 'N',
            default: 'App\\Domain\\Entity',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'path',
            description: 'Output directory',
            shortcut: 'p',
            default: 'src/Domain/Entity',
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
                className: ScaffoldRunner::className(InputValue::argument($input, 'name'), ''),
                namespace: InputValue::text(input: $input, option: 'namespace', default: 'App\\Domain\\Entity'),
                target: GeneratorTarget::Entity,
                outputPath: ScaffoldRunner::outputPath(InputValue::text(input: $input, option: 'path', default: 'src/Domain/Entity')),
                fields: $this->inference->parseAll(InputValue::text(input: $input, option: 'fields', default: '')),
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
