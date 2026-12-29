<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Make;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Application\WriteOutcome;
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
 * Generates a framework flow: its input, its preparation and its stage, an
 * optional HTTP edge and console edge that call the same flow, and a test
 * that runs them against the real packages.
 *
 * Supersedes make:operation, whose files belonged to the orders-v1 example and
 * used no KaririCode package (ADR-015).
 *
 * Preconditions: the working directory is the project root; GeneratorContext
 * validates names and namespaces; FlowGenerator validates the fields and edges.
 *
 * Thread-safety: stateless between dispatches.
 *
 * Side effects: writes files through FileWriter unless --dry-run, and lines to
 * Output; exit 1 on any kariricode/contract exception.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Command\Make\MakeFlowCommand;
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new MakeFlowCommand(new GeneratorRegistry(), new FieldInferenceEngine()));
 * $output = new BufferedOutput();
 *
 * $input = new ArgvInput([
 *     'make:flow', 'PlaceOrder', '--fields=sku:string', '--http=POST:/orders', '--dry-run',
 * ]);
 * $status = $application->dispatch($input, $output);
 *
 * assert($status === 0);
 * assert(str_contains($output->buffer, 'PlaceOrderHttp'));
 * ```
 *
 * References: ADR-008, ADR-015.
 *
 * @see https://www.php-fig.org/psr/psr-15/
 *
 * @api
 */
#[AsCommand(name: 'make:flow', description: 'Generate a flow with its input, HTTP and console edges, and test')]
final class MakeFlowCommand implements Command
{
    public string $name {
        get => 'make:flow';
    }

    public string $description {
        get => 'Generate a flow with its input, HTTP and console edges, and test';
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
            description: 'Flow name, such as PlaceOrder (writes PlaceOrderInput, PlaceOrderFlow and the edges)',
            required: true,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'fields',
            description: 'Input fields as name:type, comma-separated (e.g. sku:string,quantity:int,email:email)',
            default: '',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'http',
            description: 'HTTP edge as METHOD:/path, with POST, PUT or PATCH (e.g. POST:/orders)',
            default: '',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'console',
            description: 'Console edge as a command name (e.g. orders:place)',
            default: '',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'namespace',
            description: 'PHP namespace',
            shortcut: 'N',
            default: 'App\\Flow',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'path',
            description: 'Output directory; the flow gets a folder of its own inside it',
            shortcut: 'p',
            default: 'src/Flow',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'tests',
            description: 'Test directory',
            default: 'tests/Flow',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'tests-namespace',
            description: 'Test namespace',
            default: 'App\\Tests\\Flow',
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
        $options = [
            'tests'           => ScaffoldRunner::outputPath(InputValue::text(input: $input, option: 'tests', default: 'tests/Flow')),
            'tests-namespace' => InputValue::text(input: $input, option: 'tests-namespace', default: 'App\\Tests\\Flow'),
        ];

        foreach (['http', 'console'] as $edge) {
            $value = InputValue::text(input: $input, option: $edge, default: '');

            if ($value !== '') {
                $options[$edge] = $value;
            }
        }

        try {
            $context = new GeneratorContext(
                className: (string) preg_replace('/Flow\z/', '', ucfirst(trim(InputValue::argument($input, 'name')))),
                namespace: InputValue::text(input: $input, option: 'namespace', default: 'App\\Flow'),
                target: GeneratorTarget::Flow,
                outputPath: ScaffoldRunner::outputPath(InputValue::text(input: $input, option: 'path', default: 'src/Flow')),
                fields: $this->inference->parseAll(InputValue::text(input: $input, option: 'fields', default: '')),
                dryRun: InputValue::flag($input, 'dry-run'),
                force: InputValue::flag($input, 'force'),
                mapInput: false,
                options: $options,
            );

            $files = (new ScaffoldRunner($this->generators))->run($context, $output);
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        if (! $context->dryRun && array_any($files, static fn(WriteOutcome $file): bool => str_ends_with($file->path, $context->className . 'FlowProvider.php'))) {
            self::next($context, $output);
        }

        return ExitCode::Success;
    }

    private static function next(GeneratorContext $context, Output $output): void
    {
        $name   = $context->className;
        $prefix = $context->fullyQualifiedClassName() . '\\' . $name;

        $output->writeln("Add new \\{$prefix}FlowProvider() to \$providers in config/container.php for the application's providers.");

        if (isset($context->options['http'])) {
            [$method, $route] = explode(':', $context->options['http'], 2) + [1 => ''];
            $method           = strtolower($method);
            $output->writeln("Add to config/routes.php: ->{$method}('{$route}', \\{$prefix}Http::class)");
        }

        if (isset($context->options['console'])) {
            $output->writeln("Add to config/commands.php: \\{$prefix}Console::class");
        }
    }
}
