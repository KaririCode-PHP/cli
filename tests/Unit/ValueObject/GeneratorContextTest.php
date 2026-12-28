<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\ValueObject;

use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Exception\InvalidClassNameException;
use KaririCode\Cli\Exception\InvalidNamespaceException;
use KaririCode\Cli\ValueObject\GeneratorContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(GeneratorContext::class)]
final class GeneratorContextTest extends TestCase
{
    #[Test]
    public function derivedPathsAndDate(): void
    {
        $context = $this->context('UserProfile', 'App\\Domain');

        self::assertSame('App\\Domain\\UserProfile', $context->fullyQualifiedClassName());
        self::assertSame('/tmp/out/UserProfile.php', $context->targetFilePath());
    }

    /** @return iterable<string, array{string, string}> the name and the rule it breaks */
    public static function invalidClassNames(): iterable
    {
        yield 'kebab case' => ['user-profile', 'PascalCase'];
        yield 'lower camel' => ['userProfile', 'PascalCase'];
        yield 'leading digit' => ['9Lives', 'PascalCase'];
        yield 'empty' => ['', 'PascalCase'];
        yield 'reserved list' => ['List', 'reserves'];
        yield 'reserved type' => ['String', 'reserves'];
        yield 'reserved keyword' => ['Readonly', 'reserves'];
    }

    #[DataProvider('invalidClassNames')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsInvalidClassNames(string $name, string $rule): void
    {
        $this->expectException(InvalidClassNameException::class);
        $this->expectExceptionCode(8900);
        $this->expectExceptionMessage($rule === 'PascalCase'
            ? InvalidClassNameException::notPascalCase()->getMessage()
            : InvalidClassNameException::reservedWord()->getMessage());

        $this->context($name, 'App');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidNamespaces(): iterable
    {
        yield 'trailing separator' => ['App\\Domain\\'];
        yield 'leading separator' => ['\\App'];
        yield 'slash separator' => ['App/Domain'];
        yield 'double separator' => ['App\\\\Domain'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidNamespaces')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsInvalidNamespaces(string $namespace): void
    {
        $this->expectException(InvalidNamespaceException::class);
        $this->expectExceptionCode(8901);

        $this->context('User', $namespace);
    }

    private function context(string $class, string $namespace): GeneratorContext
    {
        return new GeneratorContext(
            className: $class,
            namespace: $namespace,
            target: GeneratorTarget::Entity,
            outputPath: '/tmp/out',
        );
    }
}
