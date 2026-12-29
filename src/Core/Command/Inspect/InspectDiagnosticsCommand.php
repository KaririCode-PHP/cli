<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Inspect;

use KaririCode\Cli\Contract\DiagnosticsSource;
use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Template\OutputRenderer;
use KaririCode\Cli\Enum\OutputFormat;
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
 * Runs source diagnostics through a DiagnosticsSource adapter.
 *
 * ARFA 1.3: P4. Spec V4.3.3: Console command, final and stateless; the
 * parser is reached through a CLI-owned port (ADR-011).
 *
 * Preconditions: a DiagnosticsSource is registered; otherwise exit code 1.
 * Thread-safety: stateless between dispatches.
 * Side effects: the adapter reads sources; writes to Output. Exit 1 = error
 * diagnostics or no adapter, 2 = invalid path or severity.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Command\Inspect\InspectDiagnosticsCommand;
 * use KaririCode\Cli\Core\Template\OutputRenderer;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * // Without a DiagnosticsSource adapter the command says so and fails.
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new InspectDiagnosticsCommand(new OutputRenderer()));
 * $output = new BufferedOutput();
 *
 * $status = $application->dispatch(new ArgvInput(['inspect:diagnostics', 'src']), $output);
 *
 * assert($status === 1);
 * assert(str_contains($output->buffer, 'DiagnosticsSource'));
 * ```
 *
 * References: ADR-011.
 * @see https://www.php.net/manual/en/function.token-get-all.php
 *
 * @api
 */
#[AsCommand(name: 'inspect:diagnostics', description: 'Run source diagnostics through a DiagnosticsSource adapter')]
final class InspectDiagnosticsCommand implements Command
{
    public string $name {
        get => 'inspect:diagnostics';
    }

    public string $description {
        get => 'Run source diagnostics through a DiagnosticsSource adapter';
    }

    /** @var list<string> */
    private const array SEVERITIES = ['error', 'warning', 'info', 'hint'];

    public function __construct(
        private readonly OutputRenderer $renderer,
        private readonly ?DiagnosticsSource $source = null,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(
            name: 'path',
            description: 'File or directory to analyse',
            required: false,
            default: 'src',
        ));
        $definition->addOption(new OptionDescriptor(name: 'severity', description: 'Minimum severity: error, warning, info or hint', default: 'info'));
        $definition->addOption(new OptionDescriptor(name: 'format', description: 'Output format: human or json', default: 'human'));
        $definition->addOption(new OptionDescriptor(name: 'max-files', description: 'Stop after N files (0 = no limit)', default: '0'));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        if ($this->source === null) {
            $output->writeln('<e>✗ inspect:diagnostics needs a DiagnosticsSource adapter; none is registered (ADR-011).</e>');

            return ExitCode::Failure;
        }

        $path     = InputValue::argument(input: $input, name: 'path', default: 'src');
        $severity = strtolower(InputValue::text(input: $input, option: 'severity', default: 'info'));

        if (!file_exists($path) || !in_array($severity, self::SEVERITIES, true)) {
            $output->writeln('<e>✗ The path does not exist or the severity is not error, warning, info or hint.</e>');

            return ExitCode::Invalid;
        }

        try {
            $result = $this->source->diagnose(
                path: $path,
                minimumSeverity: $severity,
                maxFiles: max(0, InputValue::integer(input: $input, option: 'max-files', default: 0)),
            );
        } catch (ExceptionInterface $e) {
            $output->writeln("<e>✗ {$e->getMessage()}</e>");

            return ExitCode::Failure;
        }

        $json = InputValue::text(input: $input, option: 'format', default: 'human') === 'json';
        $this->renderer->render(result: $result, output: $output, format: $json ? OutputFormat::Json : OutputFormat::Table);

        return self::hasErrors($result->summary['errors'] ?? null) ? ExitCode::Failure : ExitCode::Success;
    }

    private static function hasErrors(bool|float|int|string|null $count): bool
    {
        return is_int($count) && $count > 0;
    }
}
