<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Generator;

use KaririCode\Cli\ValueObject\GeneratedFile;

/**
 * Supplies only the API-specific files for the shared application skeleton.
 *
 * Preconditions: the API preset installs RestApi and OpenAPI before publication.
 * Thread-safety: immutable templates.
 * Side effects: none; files are returned to the scaffold pipeline.
 * Example:
 *     kcli new catalog --preset=api
 *
 * References: ADR-019, ADR-024, kariricode/rest-api, kariricode/openapi.
 * @see https://spec.openapis.org/oas/v3.1.2.html
 * @internal
 */
final readonly class ApiStarter
{
    private const string RESOURCE = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Resource;

        use KaririCode\Hateoas\Core\Link\Link;
        use KaririCode\Hateoas\Core\Resource\Resource;
        use KaririCode\Hateoas\Core\Resource\ResourceCollection;
        use KaririCode\OpenApi\Attribute\Operation;
        use KaririCode\OpenApi\Attribute\Response;
        use KaririCode\RestApi\Core\Responder;
        use Psr\Http\Message\ResponseInterface;
        use Psr\Http\Message\ServerRequestInterface;

        final readonly class {{class}}
        {
            public function __construct(private Responder $responder) {}

            #[Operation(summary: 'List books', tags: ['Catalog'])]
            #[Response(status: 200, description: 'The catalog in the negotiated representation')]
            #[Response(status: 406, description: 'The requested representation is not supported')]
            public function __invoke(ServerRequestInterface $request): ResponseInterface
            {
                $book = new Resource(
                    state: ['sku' => 'BOOK-01', 'name' => 'Designing APIs', 'priceInCents' => 1290],
                    type: 'books',
                    id: 'BOOK-01',
                );
                $catalog = new ResourceCollection(
                    rel: 'books',
                    items: [$book],
                    links: [new Link(rel: 'self', href: '/books')],
                );

                return $this->responder->ok($request, $catalog);
            }
        }

        PHP;

    private const string TEST = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Tests;

        use App\Console\OpenApiExportCommand;
        use KaririCode\Console\Contract\Command;
        use KaririCode\Console\Core\Input\ArgvInput;
        use KaririCode\Console\Core\Output\BufferedOutput;
        use KaririCode\Console\Provider\ConsoleServiceProvider;
        use KaririCode\DependencyInjection\Core\Container;
        use KaririCode\Framework\Core\Http\HttpKernel;
        use KaririCode\Http\Core\Message\ServerRequest;
        use PHPUnit\Framework\Attributes\Test;
        use PHPUnit\Framework\TestCase;

        final class {{class}} extends TestCase
        {
            #[Test]
            public function returnsTheCatalogAndDiscoveryLinkAsHal(): void
            {
                $kernel = self::kernel();
                $response = $kernel->handle(new ServerRequest('GET', '/books', headers: ['Accept' => 'application/hal+json']));

                self::assertSame(200, $response->getStatusCode());
                self::assertStringStartsWith('application/hal+json', $response->getHeaderLine('Content-Type'));
                self::assertStringContainsString('"sku":"BOOK-01"', (string) $response->getBody());
                self::assertStringContainsString('"name":"Designing APIs"', (string) $response->getBody());
                self::assertStringContainsString('"priceInCents":1290', (string) $response->getBody());
                self::assertStringContainsString('"/books"', (string) $response->getBody());
            }

            #[Test]
            public function explainsAnUnsupportedRepresentation(): void
            {
                $kernel = self::kernel();
                $response = $kernel->handle(new ServerRequest('GET', '/books', headers: ['Accept' => 'text/plain']));

                self::assertSame(406, $response->getStatusCode());
                self::assertStringStartsWith('application/problem+json', $response->getHeaderLine('Content-Type'));
            }

            #[Test]
            public function thePublishedCatalogOperationMatchesTheHttpContract(): void
            {
                /** @var array{container: Container, commands: list<string>} $services */
                $services = require \dirname(__DIR__) . '/config/container.php';
                self::assertContains(OpenApiExportCommand::class, $services['commands']);
                $command = $services['container']->get(OpenApiExportCommand::class);
                self::assertInstanceOf(Command::class, $command);
                $console = ConsoleServiceProvider::buildApplication()->add($command);
                $output = new BufferedOutput();

                self::assertSame(0, $console->dispatch(new ArgvInput(['openapi:export', '--output=-']), $output));
                $document = self::jsonObject(json_decode($output->buffer, true, flags: JSON_THROW_ON_ERROR));
                $paths = self::jsonObject($document['paths'] ?? null);
                $route = self::jsonObject($paths['/books'] ?? null);
                $operation = self::jsonObject($route['get'] ?? null);
                self::assertSame('books.list', $operation['operationId'] ?? null);
                self::assertSame([200, 406], array_keys(self::jsonObject($operation['responses'] ?? null)));
            }

            /** @return array<array-key, mixed> */
            private static function jsonObject(mixed $value): array
            {
                self::assertIsArray($value);

                return $value;
            }

            private static function kernel(): HttpKernel
            {
                $kernel = require \dirname(__DIR__) . '/config/http.php';
                self::assertInstanceOf(HttpKernel::class, $kernel);

                return $kernel;
            }
        }

        PHP;

    public const string README = <<<'MD'
        # {{name}}

        A read-only book catalog built with KaririCode. Start the local
        server from this directory:

        ```bash
        kcli serve
        ```

        In another terminal, ask for HAL so you can see the books and their
        collection link:

        ```bash
        curl -i -H 'Accept: application/hal+json' http://127.0.0.1:8000/books
        php bin/console openapi:export --output=-
        composer test
        ```

        The first command returns HTTP 200. Try changing the Accept header to
        `text/plain`: the same URL returns 406 Problem Details. The second
        command describes the registered routes without writing a file.
        Remove `--output=-` to publish the document locally at
        `public/openapi.json`.

        - `config/routes.php` maps `GET /books` to `BookCatalog`.
        - `src/Resource/BookCatalog.php` declares the OpenAPI operation and
          returns a collection through the RestApi responder injected by the container.
        - `config/packages/` and `src/Console/OpenApiExportCommand.php` come
          from the installed packages' recipes. `kariricode.lock` records them.
        - `tests/BookCatalogTest.php` checks HAL and an unsupported media type.
          Use `kcode --no-docker init` and `kcode --no-docker quality` for the
          full DevKit checks (PHPStan max, Psalm 1, style and tests). Commit
          `devkit.lock` with the root tool configurations for reproducibility.
          The scaffold does not attest to ARFA or ASVS compliance.

        To make your first change, add another in-memory book and update the
        test before replacing the fixture with your real data source. This
        preset deliberately does not generate a database, authentication or
        write endpoints. The PHP development server is not a deployment target.

        MD;

    /** @return list<GeneratedFile> */
    public static function files(string $directory): array
    {
        return [
            new GeneratedFile(path: $directory . '/src/Resource/BookCatalog.php', content: str_replace('{{class}}', 'BookCatalog', self::RESOURCE), label: 'Catalog resource'),
            new GeneratedFile(path: $directory . '/tests/BookCatalogTest.php', content: str_replace('{{class}}', 'BookCatalogTest', self::TEST), label: 'Catalog HTTP contract test'),
        ];
    }
}
