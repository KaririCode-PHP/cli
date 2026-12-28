<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Core\Generator\ResourceGenerator;
use KaririCode\Cli\Core\Generator\ResourceTemplate;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Exception\InvalidFlowEdgeException;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\GeneratorContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResourceGenerator::class)]
#[CoversClass(ResourceTemplate::class)]
final class ResourceGeneratorTest extends TestCase
{
    #[Test]
    public function writesTheFlowTheStoreTheResourceAndTheTests(): void
    {
        $files = self::generate(['depth' => '3']);

        self::assertSame(
            [
                '/app/src/Resource/Book/BookInput.php',
                '/app/src/Resource/Book/BookFlow.php',
                '/app/src/Resource/Book/BookFlowProvider.php',
                '/app/src/Resource/Book/BookStore.php',
                '/app/src/Resource/Book/BookNotFoundException.php',
                '/app/src/Resource/Book/BookResource.php',
                '/app/tests/Resource/BookFlowTest.php',
                '/app/tests/Resource/BookResourceTest.php',
            ],
            array_map(static fn(GeneratedFile $file): string => str_replace('\\', '/', $file->path), $files),
        );
        foreach ($files as $file) {
            \PhpToken::tokenize($file->content, TOKEN_PARSE);
            self::assertStringEndsWith("}\n", $file->content, $file->path);
        }

        [, , , $store, $missing, $resource, $flowTest, $test] = array_map(static fn(GeneratedFile $file): string => $file->content, $files);
        self::assertStringContainsString("\\dirname(__DIR__, 3) . '/var/data/books.json'", $store);
        self::assertStringContainsString("sprintf('No book has the id %d.', \$id)", $missing);
        self::assertStringContainsString("->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update')", $resource);
        self::assertStringContainsString("new ResourceCollection(rel: 'books'", $resource);
        self::assertStringContainsString('BookFlowProvider::standalone()', $resource);
        self::assertStringContainsString('namespace App\Tests\Resource;', $flowTest);
        self::assertStringContainsString("['title' => 'text', 'price' => 1]", $test);
        self::assertStringContainsString("['title' => [], 'price' => []]", $test);
    }

    #[Test]
    public function takesTheRouteAndTheDepthItIsGiven(): void
    {
        [, , , $store, , $resource] = array_map(static fn(GeneratedFile $file): string => $file->content, self::generate(['route' => '/shop/catalogue', 'depth' => '4']));

        self::assertStringContainsString("\\dirname(__DIR__, 4) . '/var/data/catalogue.json'", $store);
        self::assertStringContainsString("private const string PATH = '/shop/catalogue';", $resource);
        self::assertStringContainsString("type: 'catalogue'", $resource);
    }

    #[Test]
    #[DataProvider('plurals')]
    public function namesTheCollectionWithThePluralOfTheName(string $name, string $route): void
    {
        self::assertSame($route, ResourceGenerator::collection(route: null, name: $name));
    }

    /** @return iterable<string, array{string, string}> */
    public static function plurals(): iterable
    {
        yield 'regular' => ['Book', '/books'];
        yield 'two words' => ['OrderLine', '/order-lines'];
        yield 'consonant and y' => ['Category', '/categories'];
        yield 'vowel and y' => ['Day', '/days'];
        yield 'sibilant' => ['Address', '/addresses'];
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('invalidRoutes')]
    public function refusesARouteThatIsNotACollectionPath(string $route): void
    {
        $this->expectException(InvalidFlowEdgeException::class);

        ResourceGenerator::collection(route: $route, name: 'Book');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidRoutes(): iterable
    {
        yield 'relative' => ['books'];
        yield 'parameter' => ['/books/{id}'];
        yield 'uppercase' => ['/Books'];
        yield 'trailing slash' => ['/books/'];
    }

    /**
     * @param array<string, string> $options
     *
     * @return list<GeneratedFile>
     */
    private static function generate(array $options): array
    {
        return (new ResourceGenerator())->generate(new GeneratorContext(
            className: 'Book',
            namespace: 'App\\Resource',
            target: GeneratorTarget::Resource,
            outputPath: '/app/src/Resource',
            fields: (new FieldInferenceEngine())->parseAll('title:string,price:int'),
            mapInput: false,
            options: $options + ['tests' => '/app/tests/Resource'],
        ));
    }
}
