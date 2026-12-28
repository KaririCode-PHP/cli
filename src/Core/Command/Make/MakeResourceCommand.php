<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Make;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Core\Generator\ResourceGenerator;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\ValueObject\GeneratorContext;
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
 * `make:resource`: a REST resource of kariricode/rest-api, its flow, its store
 * and its tests (ADR-018).
 *
 * Writes `<Name>Input`, `<Name>Flow`, `<Name>Store`, `<Name>NotFoundException`
 * and `<Name>Resource` under `src/Resource/<Name>/`, and two test classes, then
 * prints the five lines of config/routes.php that serve the collection.
 *
 * Preconditions: as ResourceGenerator; the application has kariricode/rest-api
 * (kcli add rest-api), or the command says so.
 *
 * Thread-safety: not thread-safe; it writes files.
 *
 * Side effects: writes the files, unless --dry-run.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Command\Make\MakeResourceCommand;
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new MakeResourceCommand(new GeneratorRegistry(), new FieldInferenceEngine()));
 * $output = new BufferedOutput();
 *
 * $input = new ArgvInput(['make:resource', 'Book', '--fields=title:string,price:int', '--dry-run']);
 * $status = $application->dispatch($input, $output);
 *
 * assert($status === 0);
 * assert(str_contains($output->buffer, 'BookResource'));
 * ```
 *
 * References: ADR-015, ADR-018.
 *
 * @see https://github.com/KaririCode-PHP/rest-api
 *
 * @api
 */
#[AsCommand(name: 'make:resource', description: 'Generate a REST resource with its flow, store and tests')]
final class MakeResourceCommand implements Command
{
    public string $name {
        get => 'make:resource';
    }

    public string $description {
        get => 'Generate a REST resource with its flow, store and tests';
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
            description: 'Resource name, singular, such as Book (writes BookResource, BookStore and BookFlow)',
            required: true,
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'fields',
            description: 'Fields as name:type, comma-separated (e.g. title:string,price:int)',
            default: '',
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'route',
            description: 'Collection path; default the plural of the name (Book gives /books)',
            default: '',
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'namespace',
            description: 'PHP namespace',
            shortcut: 'N',
            default: 'App\\Resource',
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'path',
            description: 'Output directory; the resource gets a folder of its own inside it',
            shortcut: 'p',
            default: 'src/Resource',
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'tests',
            description: 'Test directory',
            default: 'tests/Resource',
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'tests-namespace',
            description: 'Test namespace',
            default: 'App\\Tests\\Resource',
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
        $path = InputValue::text(input: $input, option: 'path', default: 'src/Resource');

        try {
            $name       = (string) preg_replace('/Resource\z/', '', ucfirst(trim(InputValue::argument($input, 'name'))));
            $route      = InputValue::text(input: $input, option: 'route', default: '');
            $route      = ResourceGenerator::collection(route: $route === '' ? null : $route, name: $name);
            $outputPath = ScaffoldRunner::outputPath($path);
            $context    = new GeneratorContext(
                className: $name,
                namespace: InputValue::text(input: $input, option: 'namespace', default: 'App\\Resource'),
                target: GeneratorTarget::Resource,
                outputPath: $outputPath,
                fields: $this->inference->parseAll(InputValue::text(input: $input, option: 'fields', default: '')),
                dryRun: InputValue::flag($input, 'dry-run'),
                force: InputValue::flag($input, 'force'),
                mapInput: false,
                options: [
                    'route'           => $route,
                    'depth'           => (string) self::depth($outputPath),
                    'tests'           => ScaffoldRunner::outputPath(InputValue::text(input: $input, option: 'tests', default: 'tests/Resource')),
                    'tests-namespace' => InputValue::text(input: $input, option: 'tests-namespace', default: 'App\\Tests\\Resource'),
                ],
            );
            (new ScaffoldRunner($this->generators))->run($context, $output);
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        if (! $context->dryRun) {
            self::next(name: $name, route: $route, output: $output);
        }

        return ExitCode::Success;
    }

    /** Directories from the resource folder up to the application root: `src/Resource` gives 3. */
    private static function depth(string $outputPath): int
    {
        $root      = rtrim(str_replace('\\', '/', (string) getcwd()), '/') . '/';
        $directory = rtrim(str_replace('\\', '/', $outputPath), '/') . '/';
        $inProject = PHP_OS_FAMILY === 'Windows'
            ? strncasecmp($directory, $root, strlen($root)) === 0
            : str_starts_with($directory, $root);
        if (!$inProject) {
            return 3; // Preserve the default layout fallback for external output directories.
        }

        $relative = substr($directory, strlen($root));
        $segments = array_filter(explode('/', $relative), static fn(string $segment): bool => $segment !== '' && $segment !== '.');

        return \count($segments) + 1;
    }

    private static function next(string $name, string $route, Output $output): void
    {
        $output->writeln('');
        $output->writeln('Add these lines to config/routes.php:');
        foreach (ResourceGenerator::routes(name: $name, route: $route) as $line) {
            $output->writeln('    ' . AnsiFormatter::escape($line));
        }

        if (! is_dir((string) getcwd() . '/vendor/kariricode/rest-api')) {
            $output->writeln('');
            $output->writeln('<comment>The resource needs kariricode/rest-api: kcli add rest-api</comment>');
        }
    }
}
