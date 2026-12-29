<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Inspector;

use KaririCode\Cli\Contract\BindingSource;
use KaririCode\Cli\Contract\Inspector;
use KaririCode\Cli\ValueObject\BindingEntry;
use KaririCode\Cli\ValueObject\InspectionResult;

/**
 * Lists container bindings through the BindingSource port.
 *
 * ARFA 1.3: P4. Spec V4.3.3: stateless service; replaces the duck-typed
 * `object` container of 4.0 (§31, ADR-011).
 *
 * Preconditions: none; without a source the result carries a status line.
 * Thread-safety: holds only the injected port.
 * Side effects: none beyond the port's own reads.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Inspector\ContainerInspector;
 *
 * $result = (new ContainerInspector())->inspect();   // no BindingSource registered
 *
 * assert($result->isEmpty());
 * assert($result->summary['status'] === 'No BindingSource registered (ADR-011)');
 * ```
 *
 * References: ADR-011.
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @api
 */
final class ContainerInspector implements Inspector
{
    public string $componentName {
        get => 'DI Container';
    }

    public function __construct(
        private readonly ?BindingSource $source = null,
    ) {}

    #[\Override]
    public function inspect(): InspectionResult
    {
        if ($this->source === null) {
            return new InspectionResult(
                componentName: $this->componentName,
                rows: [],
                summary: ['status' => 'No BindingSource registered (ADR-011)'],
            );
        }

        $bindings = iterator_to_array($this->source->bindings(), false);
        usort($bindings, static fn(BindingEntry $a, BindingEntry $b): int => strcmp($a->abstract, $b->abstract));
        $rows = [];

        foreach ($bindings as $binding) {
            $rows[] = [
                'abstract'  => $binding->abstract,
                'concrete'  => $binding->concrete,
                'singleton' => $binding->singleton ? 'yes' : 'no',
            ];
        }

        return new InspectionResult(
            componentName: $this->componentName,
            rows: $rows,
            summary: [
                'total_bindings' => count($rows),
                'singletons'     => count(array_filter($rows, static fn(array $row): bool => $row['singleton'] === 'yes')),
            ],
        );
    }
}
