<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Inspect;

use KaririCode\Cli\Contract\SyntaxTreeDumper;
use KaririCode\Cli\Core\Application\InputValue;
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
 * Dumps the syntax tree of one PHP file through a SyntaxTreeDumper adapter.
 *
 * ARFA 1.3: P4. Spec V4.3.3: Console command, final and stateless. The
 * parser is reached through a CLI-owned port, never by class name (ADR-011).
 *
 * Preconditions: a SyntaxTreeDumper is registered; otherwise exit code 1.
 * Thread-safety: stateless between dispatches.
 * Side effects: reads the file; writes to Output. Exit 2 = unreadable file.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Contract\SyntaxTreeDumper;
 * use KaririCode\Cli\Core\Command\Inspect\InspectAstCommand;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $dumper = new class implements SyntaxTreeDumper {
 *     public function dump(string $file, string $format, bool $withPositions): string
 *     {
 *         return $withPositions ? 'Namespace (1:1)' : 'Namespace';
 *     }
 * };
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new InspectAstCommand($dumper));
 * $output = new BufferedOutput();
 *
 * $input = new ArgvInput(['inspect:ast', __FILE__, '--show-positions']);
 * $status = $application->dispatch($input, $output);
 *
 * assert($status === 0);
 * assert(str_contains($output->buffer, 'Namespace (1:1)'));
 * ```
 *
 * References: ADR-011.
 * @see https://www.php.net/manual/en/function.token-get-all.php
 *
 * @api
 */
#[AsCommand(name: 'inspect:ast', description: 'Dump the syntax tree of a PHP file through a SyntaxTreeDumper adapter')]
final class InspectAstCommand implements Command
{
    public string $name {
        get => 'inspect:ast';
    }

    public string $description {
        get => 'Dump the syntax tree of a PHP file through a SyntaxTreeDumper adapter';
    }

    public function __construct(
        private readonly ?SyntaxTreeDumper $dumper = null,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(name: 'file', description: 'PHP file to parse', required: true));
        $definition->addOption(new OptionDescriptor(name: 'format', description: 'Output format: tree or json', default: 'tree'));
        $definition->addOption(new OptionDescriptor(
            name: 'show-positions',
            description: 'Include line and column of each node',
            acceptsValue: false,
            default: false,
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        if ($this->dumper === null) {
            $output->writeln('<e>✗ inspect:ast needs a SyntaxTreeDumper adapter; none is registered (ADR-011).</e>');

            return ExitCode::Failure;
        }

        $file = InputValue::argument($input, 'file');

        if (!is_file($file) || !is_readable($file)) {
            $output->writeln('<e>✗ The file does not exist or is not readable.</e>');

            return ExitCode::Invalid;
        }

        try {
            $output->writeln($this->dumper->dump(
                file: $file,
                format: InputValue::text(input: $input, option: 'format', default: 'tree'),
                withPositions: InputValue::flag($input, 'show-positions'),
            ));
        } catch (ExceptionInterface $e) {
            $output->writeln("<e>✗ {$e->getMessage()}</e>");

            return ExitCode::Failure;
        }

        return ExitCode::Success;
    }
}
