<?php

declare(strict_types=1);

namespace KaririCode\Cli\Contract;

/**
 * Renders the syntax tree of one PHP file for inspect:ast.
 *
 * ARFA 1.3: P4 (protocol agnosticism). Spec V4.3.3: CLI-owned port that the
 * application or an adapter package implements (§31; ADR-011).
 *
 * Preconditions: the file exists and is readable.
 * Thread-safety: implementation-defined; the CLI calls it from one fiber.
 * Side effects: implementation-defined; the CLI only reads the result.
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
 *         return "File {$format}: " . basename($file);
 *     }
 * };
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new InspectAstCommand($dumper));
 * $output = new BufferedOutput();
 *
 * $status = $application->dispatch(new ArgvInput(['inspect:ast', __FILE__]), $output);
 *
 * assert($status === 0);
 * assert(str_starts_with($output->buffer, 'File tree: '));
 * ```
 *
 * References: ADR-011 (component boundaries).
 * @see https://www.php.net/manual/en/language.oop5.interfaces.php
 *
 * @api
 */
interface SyntaxTreeDumper
{
    /** @throws \KaririCode\Contract\Exception\ExceptionInterface when the file cannot be parsed */
    public function dump(string $file, string $format, bool $withPositions): string;
}
