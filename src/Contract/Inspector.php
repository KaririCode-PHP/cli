<?php

declare(strict_types=1);

namespace KaririCode\Cli\Contract;

use KaririCode\Cli\ValueObject\InspectionResult;

/**
 * Produces a format-agnostic InspectionResult for one component.
 *
 * ARFA 1.3: P4 (protocol agnosticism). Spec V4.3.3: CLI-owned port.
 *
 * Preconditions: the inspected source or port was injected at construction.
 * Thread-safety: implementations hold no mutable state.
 * Side effects: implementation-defined reads; never writes.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Contract\Inspector;
 * use KaririCode\Cli\Core\Template\OutputRenderer;
 * use KaririCode\Cli\Enum\OutputFormat;
 * use KaririCode\Cli\ValueObject\InspectionResult;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 *
 * $inspector = new class implements Inspector {
 *     public string $componentName = 'Queues';
 *
 *     public function inspect(): InspectionResult
 *     {
 *         return new InspectionResult($this->componentName, [['queue' => 'orders', 'pending' => 3]]);
 *     }
 * };
 * $output = new BufferedOutput();
 *
 * (new OutputRenderer())->render($inspector->inspect(), $output, OutputFormat::Plain);
 *
 * assert($output->buffer === "queue=orders | pending=3\n");
 * ```
 *
 * References: ADR-004, ADR-011.
 * @see https://www.php.net/manual/en/language.oop5.interfaces.php
 *
 * @api
 */
interface Inspector
{
    /** Name shown in the header of the rendered result. */
    public string $componentName { get; }

    public function inspect(): InspectionResult;
}
