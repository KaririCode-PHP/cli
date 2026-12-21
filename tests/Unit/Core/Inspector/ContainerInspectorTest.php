<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Inspector;

use KaririCode\Cli\Contract\BindingSource;
use KaririCode\Cli\Core\Inspector\ContainerInspector;
use KaririCode\Cli\ValueObject\BindingEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContainerInspector::class)]
final class ContainerInspectorTest extends TestCase
{
    #[Test]
    public function distinguishesAMissingAdapterFromAnEmptyBindingGraph(): void
    {
        $missing = new ContainerInspector()->inspect();
        self::assertSame('DI Container', $missing->componentName);
        self::assertSame([], $missing->rows);
        self::assertSame(['status' => 'No BindingSource registered (ADR-011)'], $missing->summary);

        $empty = new ContainerInspector(new class implements BindingSource {
            public function bindings(): iterable
            {
                return [];
            }
        })->inspect();

        self::assertSame('DI Container', $empty->componentName);
        self::assertSame([], $empty->rows);
        self::assertSame(['total_bindings' => 0, 'singletons' => 0], $empty->summary);
    }

    #[Test]
    public function preservesEveryBindingEvenWhenTheSourceRepeatsIterationKeys(): void
    {
        $result = new ContainerInspector(new class implements BindingSource {
            public function bindings(): iterable
            {
                yield 0 => new BindingEntry(abstract: 'BookStore', concrete: 'InMemoryStore', singleton: true);
                yield 0 => new BindingEntry(abstract: 'AuthorStore', concrete: 'SqlStore', singleton: false);
            }
        })->inspect();

        self::assertSame('DI Container', $result->componentName);
        self::assertSame([
            ['abstract' => 'AuthorStore', 'concrete' => 'SqlStore', 'singleton' => 'no'],
            ['abstract' => 'BookStore', 'concrete' => 'InMemoryStore', 'singleton' => 'yes'],
        ], $result->rows);
        self::assertSame(['total_bindings' => 2, 'singletons' => 1], $result->summary);
    }
}
