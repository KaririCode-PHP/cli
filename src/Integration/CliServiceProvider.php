<?php

declare(strict_types=1);

namespace KaririCode\Cli\Integration;

use KaririCode\Cli\Contract\BindingSource;
use KaririCode\Cli\Contract\ComplianceEngine;
use KaririCode\Cli\Contract\DiagnosticsSource;
use KaririCode\Cli\Contract\RouteSource;
use KaririCode\Cli\Contract\SyntaxTreeDumper;
use KaririCode\Cli\Core\Command\Cache\BuildCacheCommand;
use KaririCode\Cli\Core\Command\Check\CheckArfaCommand;
use KaririCode\Cli\Core\Command\Check\CheckEcosystemCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectAstCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectContainerCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectDiagnosticsCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectRouterCommand;
use KaririCode\Cli\Core\Command\Make\MakeCommandCommand;
use KaririCode\Cli\Core\Command\Make\MakeDpoCommand;
use KaririCode\Cli\Core\Command\Make\MakeEntityCommand;
use KaririCode\Cli\Core\Command\Make\MakeFlowCommand;
use KaririCode\Cli\Core\Command\Make\MakeGrammarCommand;
use KaririCode\Cli\Core\Command\Make\MakeOperationCommand;
use KaririCode\Cli\Core\Command\Make\MakeRepositoryCommand;
use KaririCode\Cli\Core\Command\Make\MakeResourceCommand;
use KaririCode\Cli\Core\Command\Make\MakeServiceCommand;
use KaririCode\Cli\Core\Command\Make\MakeValueObjectCommand;
use KaririCode\Cli\Core\Command\Make\MakeVisitorCommand;
use KaririCode\Cli\Core\Command\Project\AddPackageCommand;
use KaririCode\Cli\Core\Command\Project\DoctorCommand;
use KaririCode\Cli\Core\Command\Project\NewProjectCommand;
use KaririCode\Cli\Core\Command\Project\RemovePackageCommand;
use KaririCode\Cli\Core\Command\Project\ServeCommand;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Core\Inspector\ContainerInspector;
use KaririCode\Cli\Core\Inspector\RegexComplianceEngine;
use KaririCode\Cli\Core\Inspector\RouterInspector;
use KaririCode\Cli\Core\Recipe\ProcessComposerRunner;
use KaririCode\Cli\Core\Template\OutputRenderer;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Core\Application;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

/**
 * Puts the kcli commands, their generators and the field inference in an
 * application's container, and builds the console application of the binary.
 *
 * ARFA 1.3: P4. Spec V4.3.3: implements kariricode/contract's
 * DI\ServiceProvider (§31). Optional adapters — BindingSource, RouteSource,
 * SyntaxTreeDumper, DiagnosticsSource, ComplianceEngine — are taken from the
 * container when bound and left null otherwise (ADR-011).
 *
 * Preconditions: register() only binds and never resolves; factories expect
 * the container to pass itself, as kariricode/dependency-injection does.
 * Thread-safety: no state; static helpers are pure.
 * Side effects: register() binds services; buildApplication() creates a
 * Console Application.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Integration\CliServiceProvider;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 *
 * $output = new BufferedOutput();
 *
 * $status = CliServiceProvider::buildApplication()->dispatch(new ArgvInput(['list']), $output);
 *
 * assert($status === 0 && str_contains($output->buffer, 'make:dpo'));
 * ```
 *
 * References: ADR-001, ADR-011.
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @api
 */
final class CliServiceProvider implements ServiceProvider
{
    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(abstract: GeneratorRegistry::class, concrete: static fn(): GeneratorRegistry => new GeneratorRegistry(), singleton: true);
        $container->bind(abstract: FieldInferenceEngine::class, concrete: static fn(): FieldInferenceEngine => new FieldInferenceEngine(), singleton: true);
        $container->bind(abstract: OutputRenderer::class, concrete: static fn(): OutputRenderer => new OutputRenderer(), singleton: true);

        foreach (array_keys(self::commands()) as $class) {
            $container->bind(
                abstract: $class,
                concrete: static fn(BindableContainer $resolved): Command => self::commands($resolved)[$class],
                singleton: true,
            );
        }
    }

    #[\Override]
    public function boot(): void {}

    /** Standalone application for bin/kcli; adapters come from $container when given. */
    public static function buildApplication(?BindableContainer $container = null): Application
    {
        $application = ConsoleServiceProvider::buildApplication('KaririCode CLI', '5.7.0');

        foreach (self::commands($container) as $command) {
            $application->add($command);
        }

        return $application;
    }

    /** @return array<class-string<Command>, Command> */
    public static function commands(?BindableContainer $container = null): array
    {
        $registry  = self::optional($container, GeneratorRegistry::class) ?? new GeneratorRegistry();
        $inference = self::optional($container, FieldInferenceEngine::class) ?? new FieldInferenceEngine();
        $renderer  = self::optional($container, OutputRenderer::class) ?? new OutputRenderer();
        $engine    = self::optional($container, ComplianceEngine::class) ?? new RegexComplianceEngine();

        $commands = [
            new NewProjectCommand($registry),
            new ServeCommand(),
            new DoctorCommand(),
            new AddPackageCommand(new ProcessComposerRunner()),
            new RemovePackageCommand(new ProcessComposerRunner()),
            new MakeDpoCommand($registry, $inference),
            new MakeFlowCommand($registry, $inference),
            new MakeResourceCommand($registry, $inference),
            new MakeCommandCommand($registry),
            new MakeOperationCommand(),
            new BuildCacheCommand(),
            new MakeEntityCommand($registry, $inference),
            new MakeValueObjectCommand($registry, $inference),
            new MakeRepositoryCommand($registry),
            new MakeServiceCommand($registry),
            new MakeGrammarCommand($registry),
            new MakeVisitorCommand($registry),
            new InspectContainerCommand(new ContainerInspector(self::optional($container, BindingSource::class)), $renderer),
            new InspectRouterCommand(new RouterInspector(self::optional($container, RouteSource::class)), $renderer),
            new InspectAstCommand(self::optional($container, SyntaxTreeDumper::class)),
            new InspectDiagnosticsCommand($renderer, self::optional($container, DiagnosticsSource::class)),
            new CheckArfaCommand($renderer, $engine),
            new CheckEcosystemCommand(),
        ];

        $byClass = [];

        foreach ($commands as $command) {
            $byClass[$command::class] = $command;
        }

        return $byClass;
    }

    /**
     * @template T of object
     * @param  class-string<T> $id
     * @return T|null
     */
    private static function optional(?BindableContainer $container, string $id): ?object
    {
        if ($container === null || !$container->has($id)) {
            return null;
        }

        return self::ofClass($container->get($id), $id);
    }

    /**
     * @template T of object
     * @param  class-string<T> $id
     * @return T|null
     */
    private static function ofClass(mixed $service, string $id): ?object
    {
        return $service instanceof $id ? $service : null;
    }
}
