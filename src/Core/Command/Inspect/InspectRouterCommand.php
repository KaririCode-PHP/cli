<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Inspect;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Inspector\RouterInspector;
use KaririCode\Cli\Core\Template\OutputRenderer;
use KaririCode\Cli\Enum\OutputFormat;
use KaririCode\Cli\ValueObject\InspectionResult;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\OptionDescriptor;

/**
 * Lists all registered routes with method, path, handler, and name.
 *
 * ARFA 1.3: P4. Spec V4.3.3: Console command, final and stateless.
 *
 * Preconditions: bind a RouteSource for real data (ADR-011).
 * Thread-safety: stateless between dispatches.
 * Side effects: writes to Output.
 *
 * Example:
 *   kcli inspect:router --method=GET --format=tree
 *
 * References: ADR-011.
 * @see https://www.php-fig.org/psr/psr-15/
 *
 * @api
 */
#[AsCommand(name: 'inspect:router', description: 'List all registered routes')]
final class InspectRouterCommand implements Command
{
    public string $name {
        get => 'inspect:router';
    }

    public string $description {
        get => 'List all registered routes';
    }

    public function __construct(
        private readonly RouterInspector $inspector,
        private readonly OutputRenderer $renderer,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addOption(new OptionDescriptor(
            name: 'format',
            description: 'Output format: table, tree, json, plain',
            default: 'table',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'method',
            description: 'Filter by HTTP method (GET, POST, …)',
            default: '',
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'path',
            description: 'Filter by path fragment',
            default: '',
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $format       = OutputFormat::fromString(InputValue::text(input: $input, option: 'format', default: 'table'));
        $methodFilter = strtoupper(InputValue::text(input: $input, option: 'method', default: ''));
        $pathFilter   = strtolower(InputValue::text(input: $input, option: 'path', default: ''));

        $result = $this->inspector->inspect();

        $rows = $result->rows;

        if ($methodFilter !== '') {
            $rows = array_values(array_filter($rows, fn($r) => ($r['method'] ?? '') === $methodFilter));
        }

        if ($pathFilter !== '') {
            $rows = array_values(array_filter($rows, fn($r) => str_contains(strtolower((string) ($r['path'] ?? '')), $pathFilter)));
        }

        $filtered = new InspectionResult(
            componentName: $result->componentName,
            rows: $rows,
            summary: array_merge($result->summary, ['showing' => count($rows)]),
        );

        $this->renderer->render(result: $filtered, output: $output, format: $format);

        return ExitCode::Success;
    }
}
