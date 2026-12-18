<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Core\Generator\DpoGenerator;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Exception\GeneratorNotFoundException;
use KaririCode\Cli\Exception\RegistrySealedException;
use KaririCode\Contract\Exception\ExceptionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(GeneratorRegistry::class)]
final class GeneratorRegistryTest extends TestCase
{
    #[Test]
    public function getReturnsDefaultDpoGenerator(): void
    {
        $registry = new GeneratorRegistry();
        self::assertInstanceOf(DpoGenerator::class, $registry->get(GeneratorTarget::Dpo));
    }

    #[Test]
    public function allDefaultTargetsAreRegistered(): void
    {
        $registry = new GeneratorRegistry();

        $targets = [
            GeneratorTarget::Dpo,
            GeneratorTarget::Command,
            GeneratorTarget::ValueObject,
            GeneratorTarget::Entity,
            GeneratorTarget::Service,
            GeneratorTarget::Repository,
            GeneratorTarget::Grammar,
            GeneratorTarget::Visitor,
            GeneratorTarget::Flow,
        ];

        foreach ($targets as $target) {
            self::assertSame($target->label(), $registry->get($target)->type);
        }
    }

    #[Test]
    public function customGeneratorOverridesDefault(): void
    {
        $registry = new GeneratorRegistry();
        $custom   = new DpoGenerator(); // same type, new instance

        $registry->register(GeneratorTarget::Dpo, $custom);

        self::assertSame($custom, $registry->get(GeneratorTarget::Dpo));
    }

    #[Test]
    public function unregisteredTargetThrowsContractException(): void
    {
        $registry = new GeneratorRegistry();

        // GeneratorTarget::Transformer has no default generator
        try {
            $registry->get(GeneratorTarget::Transformer);
            self::fail('Expected GeneratorNotFoundException 8920');
        } catch (GeneratorNotFoundException $e) {
            self::assertInstanceOf(ExceptionInterface::class, $e);
            self::assertSame(GeneratorTarget::Transformer, $e->target);
        }
    }

    #[Test]
    public function registerAfterFirstUseThrowsRegistrySealed(): void
    {
        $registry = new GeneratorRegistry();
        $registry->get(GeneratorTarget::Dpo);

        $this->expectException(RegistrySealedException::class);
        $this->expectExceptionCode(8942);

        $registry->register(GeneratorTarget::Dpo, new DpoGenerator());
    }

    #[Test]
    public function anExplicitSealRefusesTheNextRegistration(): void
    {
        $registry = new GeneratorRegistry();
        $registry->seal();

        try {
            $registry->register(GeneratorTarget::Event, new DpoGenerator());
            self::fail('Expected RegistrySealedException 8942');
        } catch (RegistrySealedException $e) {
            self::assertSame(GeneratorTarget::Event, $e->target);
        }
    }
}
