<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Generator;

/**
 * The PHP that ResourceGenerator writes for one resource, besides its flow.
 *
 * Preconditions: `name` is a class name, `namespace` the namespace of the
 * resource folder, `route` a collection path that ResourceGenerator::collection()
 * accepted and `depth` the directories from that folder up to the root.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $php = (new ResourceTemplate(name: 'Book', namespace: 'App\Resource\Book', route: '/books', depth: 3))->resource();
 *
 * References: ADR-012 (generated code), ADR-018.
 *
 * @see https://github.com/KaririCode-PHP/rest-api
 *
 * @internal
 */
final readonly class ResourceTemplate
{
    public function __construct(
        public string $name,
        public string $namespace,
        public string $route,
        public int $depth,
    ) {}

    public function store(): string
    {
        $words = $this->words();
        $type  = $this->type();

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$this->namespace};

            /**
             * The {$words} records of {$this->route}, kept in one JSON file.
             *
             * A starting point for development: each write rewrites the whole file,
             * and two processes that write at once can lose a change. Replace it with
             * kariricode/orm (kcli add orm) before production; {$this->name}Resource
             * calls only the five public methods.
             */
            final readonly class {$this->name}Store
            {
                public function __construct(
                    private string \$file,
                ) {
                }

                public static function create(): self
                {
                    return new self(\\dirname(__DIR__, {$this->depth}) . '/var/data/{$type}.json');
                }

                /** @return array<int, array<string, mixed>> every record by id, oldest first */
                public function all(): array
                {
                    return \$this->load()['records'];
                }

                /** @return array<string, mixed>|null */
                public function find(int \$id): ?array
                {
                    return \$this->load()['records'][\$id] ?? null;
                }

                /** @param array<string, mixed> \$fields */
                public function add(array \$fields): int
                {
                    \$data = \$this->load();
                    \$data['records'][\$data['next']] = \$fields;
                    \$this->save(\$data['next'] + 1, \$data['records']);

                    return \$data['next'];
                }

                /** @param array<string, mixed> \$fields */
                public function replace(int \$id, array \$fields): void
                {
                    \$data = \$this->load();
                    \$data['records'][\$id] = \$fields;
                    \$this->save(\$data['next'], \$data['records']);
                }

                public function remove(int \$id): void
                {
                    \$data = \$this->load();
                    unset(\$data['records'][\$id]);
                    \$this->save(\$data['next'], \$data['records']);
                }

                /** @return array{next: int, records: array<int, array<string, mixed>>} */
                private function load(): array
                {
                    /** @var mixed \$decoded */
                    \$decoded = is_file(\$this->file) ? json_decode((string) file_get_contents(\$this->file), true, 512, JSON_THROW_ON_ERROR) : [];
                    \$data = \\is_array(\$decoded) ? \$decoded : [];
                    /** @var mixed \$next */
                    \$next = \$data['next'] ?? 1;
                    /** @var mixed \$entries */
                    \$entries = \$data['records'] ?? null;
                    \$records = [];
                    if (\\is_array(\$entries)) {
                        foreach (\\array_keys(\$entries) as \$id) {
                            /** @var mixed \$record */
                            \$record = \$entries[\$id];
                            if (\\is_int(\$id) && \\is_array(\$record)) {
                                \$records[\$id] = self::fields(\$record);
                            }
                        }
                    }

                    return ['next' => \\is_int(\$next) ? \$next : 1, 'records' => \$records];
                }

                /** @param array<int, array<string, mixed>> \$records */
                private function save(int \$next, array \$records): void
                {
                    if (! is_dir(\\dirname(\$this->file))) {
                        mkdir(\\dirname(\$this->file), 0o775, true);
                    }

                    file_put_contents(\$this->file, json_encode(['next' => \$next, 'records' => \$records], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
                }

                /**
                 * @param array<mixed> \$record
                 *
                 * @return array<string, mixed>
                 */
                private static function fields(array \$record): array
                {
                    \$fields = [];
                    foreach (\\array_keys(\$record) as \$key) {
                        if (\\is_string(\$key)) {
                            \$fields += [\$key => \$record[\$key]];
                        }
                    }

                    return \$fields;
                }
            }

            PHP;
    }

    public function notFound(): string
    {
        $words = $this->words();

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$this->namespace};

            use KaririCode\\Contract\\Exception\\NotFound;
            use OutOfBoundsException;

            /** No {$words} has the id that the request names: 404 as RFC 9457 problem details. */
            final class {$this->name}NotFoundException extends OutOfBoundsException implements NotFound
            {
                public static function forId(int \$id): self
                {
                    return new self(\\sprintf('No {$words} has the id %d.', \$id));
                }
            }

            PHP;
    }

    /** @param list<string> $properties the properties of the input, in the order of its constructor */
    public function resource(array $properties): string
    {
        $fields = implode(', ', array_map(static fn(string $property): string => "'{$property}' => \$input->{$property}", $properties));
        $words  = $this->words();
        $type   = $this->type();
        $routes = implode("\n *     ", ResourceGenerator::routes(name: $this->name, route: $this->route));

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$this->namespace};

            use KaririCode\\Exception\\Failure;
            use KaririCode\\Framework\\Core\\Flow\\Flow;
            use KaririCode\\Framework\\Core\\Flow\\FlowResult;
            use KaririCode\\Hateoas\\Core\\Link\\Link;
            use KaririCode\\Hateoas\\Core\\Pagination\\Page;
            use KaririCode\\Hateoas\\Core\\Resource\\Resource;
            use KaririCode\\Hateoas\\Core\\Resource\\ResourceCollection;
            use KaririCode\\Http\\Core\\Problem\\ProblemDetails;
            use KaririCode\\RestApi\\Core\\JsonBody;
            use KaririCode\\RestApi\\Core\\PatchBody;
            use KaririCode\\RestApi\\Core\\Preconditions;
            use KaririCode\\RestApi\\Core\\Responder;
            use KaririCode\\RestApi\\Integration\\Http\\RequestPageLinks;
            use KaririCode\\RestApi\\ValueObject\\EntityTag;
            use Psr\\Http\\Message\\ResponseInterface;
            use Psr\\Http\\Message\\ServerRequestInterface;

            /**
             * {$this->route}: the {$words} records over HTTP, with kariricode/rest-api.
             *
             * POST and PATCH run each body through {$this->name}Flow, so an invalid field
             * answers 422 as RFC 9457 problem details. GET answers HAL, JSON:API or JSON
             * as the client asks, with an ETag, and 304 to a client that already holds
             * that version. PATCH takes a JSON merge patch or a JSON Patch; with
             * If-Match, PATCH and DELETE answer 412 when the record changed since the
             * client read it. Route it in config/routes.php:
             *
             *     {$routes}
             */
            final readonly class {$this->name}Resource
            {
                private const string PATH = '{$this->route}';

                private const int PAGE_SIZE = 20;

                private const int MAX_PAGE_SIZE = 100;

                private function __construct(
                    private {$this->name}Store \$store,
                    private Flow \$flow,
                    private Responder \$responder = new Responder(),
                    private JsonBody \$body = new JsonBody(),
                    private PatchBody \$patch = new PatchBody(),
                    private Preconditions \$preconditions = new Preconditions(),
                    private RequestPageLinks \$pages = new RequestPageLinks(),
                    private ProblemDetails \$problems = new ProblemDetails(),
                ) {
                }

                public static function create(?{$this->name}Store \$store = null): self
                {
                    return new self(store: \$store ?? {$this->name}Store::create(), flow: {$this->name}FlowProvider::standalone());
                }

                /** GET {$this->route}: one page, with its first, prev, next and last links. */
                public function list(ServerRequestInterface \$request): ResponseInterface
                {
                    \$records = \$this->store->all();
                    \$page = new Page(number: self::page(\$request, 'number', 1), size: min(self::page(\$request, 'size', self::PAGE_SIZE), self::MAX_PAGE_SIZE), total: \\count(\$records));
                    \$items = [];
                    foreach (\\array_slice(\$records, (\$page->number - 1) * \$page->size, \$page->size, true) as \$id => \$fields) {
                        \$items[] = self::resource(\$id, \$fields);
                    }

                    return \$this->responder->ok(\$request, new ResourceCollection(rel: '{$type}', items: \$items, links: \$this->pages->links(\$request, \$page)));
                }

                /** POST {$this->route}: 201 with the record and its Location, or 422. */
                public function add(ServerRequestInterface \$request): ResponseInterface
                {
                    \$result = \$this->flow->run(\$this->body->read(\$request));
                    \$fields = self::fieldsOf(\$result);
                    if (\$fields === null) {
                        return \$this->problems->encode(Failure::invalid(\$result));
                    }

                    \$id = \$this->store->add(\$fields);

                    return \$this->responder->created(\$request, self::resource(\$id, \$fields), self::PATH . '/' . \$id);
                }

                /** GET {$this->route}/{id}: one record, or 404. */
                public function show(ServerRequestInterface \$request): ResponseInterface
                {
                    \$id = self::id(\$request);
                    \$fields = \$this->store->find(\$id);

                    return \$fields === null ? \$this->missing(\$id) : \$this->responder->ok(\$request, self::resource(\$id, \$fields));
                }

                /** PATCH {$this->route}/{id}: a JSON merge patch or a JSON Patch; 404, 412 or 422 when refused. */
                public function update(ServerRequestInterface \$request): ResponseInterface
                {
                    \$id = self::id(\$request);
                    \$current = \$this->store->find(\$id);
                    if (\$current === null) {
                        return \$this->missing(\$id);
                    }

                    \$this->preconditions->assert(\$request, \$this->tag(\$request, \$id, \$current));
                    \$result = \$this->flow->run(\$this->patch->apply(\$request, \$current));
                    \$fields = self::fieldsOf(\$result);
                    if (\$fields === null) {
                        return \$this->problems->encode(Failure::invalid(\$result));
                    }

                    \$this->store->replace(\$id, \$fields);

                    return \$this->responder->ok(\$request, self::resource(\$id, \$fields));
                }

                /** DELETE {$this->route}/{id}: 204, or 404 or 412 when refused. */
                public function remove(ServerRequestInterface \$request): ResponseInterface
                {
                    \$id = self::id(\$request);
                    \$current = \$this->store->find(\$id);
                    if (\$current === null) {
                        return \$this->missing(\$id);
                    }

                    \$this->preconditions->assert(\$request, \$this->tag(\$request, \$id, \$current));
                    \$this->store->remove(\$id);

                    return \$this->responder->noContent();
                }

                /**
                 * The ETag that GET gives this record in the format the request asks for.
                 *
                 * @param array<string, mixed> \$fields
                 */
                private function tag(ServerRequestInterface \$request, int \$id, array \$fields): EntityTag
                {
                    return EntityTag::ofContent((string) \$this->responder->ok(\$request, self::resource(\$id, \$fields))->getBody());
                }

                private function missing(int \$id): ResponseInterface
                {
                    return \$this->problems->encode(Failure::of({$this->name}NotFoundException::forId(\$id)));
                }

                /** @param array<string, mixed> \$fields */
                private static function resource(int \$id, array \$fields): Resource
                {
                    return new Resource(state: \$fields, links: [new Link(rel: 'self', href: self::PATH . '/' . \$id)], type: '{$type}', id: (string) \$id);
                }

                /** @return array<string, mixed>|null the fields that the flow accepted, or null when it rejected them */
                private static function fieldsOf(FlowResult \$result): ?array
                {
                    /** @var mixed \$input */
                    \$input = \$result->run?->state->data;

                    return \$input instanceof {$this->name}Input ? [{$fields}] : null;
                }

                private static function id(ServerRequestInterface \$request): int
                {
                    \$id = filter_var(\$request->getAttribute('id'), FILTER_VALIDATE_INT);

                    return \\is_int(\$id) ? \$id : 0;
                }

                private static function page(ServerRequestInterface \$request, string \$key, int \$default): int
                {
                    /** @var mixed \$page */
                    \$page = \$request->getQueryParams()['page'] ?? null;
                    \$value = \\is_array(\$page) ? filter_var(\$page[\$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

                    return \\is_int(\$value) ? \$value : \$default;
                }
            }

            PHP;
    }

    public function test(string $testNamespace, string $valid, string $wrong): string
    {
        $type = $this->type();

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$testNamespace};

            use {$this->namespace}\\{$this->name}Resource;
            use {$this->namespace}\\{$this->name}Store;
            use KaririCode\\Http\\Core\\Message\\ServerRequest;
            use KaririCode\\Http\\Core\\Message\\Stream;
            use KaririCode\\RestApi\\Exception\\PreconditionFailedException;
            use PHPUnit\\Framework\\Attributes\\Test;
            use PHPUnit\\Framework\\TestCase;

            final class {$this->name}ResourceTest extends TestCase
            {
                private string \$file = '';

                #[\\Override]
                protected function setUp(): void
                {
                    \$this->file = sys_get_temp_dir() . '/{$type}-' . bin2hex(random_bytes(6)) . '.json';
                }

                #[\\Override]
                protected function tearDown(): void
                {
                    if (is_file(\$this->file)) {
                        unlink(\$this->file);
                    }
                }

                #[Test]
                public function addsShowsUpdatesListsAndRemovesARecord(): void
                {
                    \$resource = {$this->name}Resource::create(new {$this->name}Store(\$this->file));

                    \$added = \$resource->add(self::request('POST', '{$this->route}', {$valid}));
                    self::assertSame(201, \$added->getStatusCode());
                    self::assertSame('{$this->route}/1', \$added->getHeaderLine('Location'));

                    \$shown = \$resource->show(self::request('GET', '{$this->route}/1')->withAttribute('id', 1));
                    self::assertSame(200, \$shown->getStatusCode());

                    \$patch = ['Content-Type' => 'application/merge-patch+json', 'If-Match' => \$shown->getHeaderLine('ETag')];
                    \$updated = \$resource->update(self::request('PATCH', '{$this->route}/1', {$valid}, \$patch)->withAttribute('id', 1));
                    self::assertSame(200, \$updated->getStatusCode());

                    \$listed = \$resource->list(self::request('GET', '{$this->route}'));
                    self::assertSame(200, \$listed->getStatusCode());
                    self::assertStringContainsString('"{$type}"', (string) \$listed->getBody());

                    self::assertSame(204, \$resource->remove(self::request('DELETE', '{$this->route}/1')->withAttribute('id', 1))->getStatusCode());
                    self::assertSame(404, \$resource->show(self::request('GET', '{$this->route}/1')->withAttribute('id', 1))->getStatusCode());
                }

                #[Test]
                public function answersAnInvalidRecordWith422(): void
                {
                    \$response = {$this->name}Resource::create(new {$this->name}Store(\$this->file))->add(self::request('POST', '{$this->route}', {$wrong}));

                    self::assertSame(422, \$response->getStatusCode());
                    self::assertSame('application/problem+json', \$response->getHeaderLine('Content-Type'));
                }

                #[Test]
                public function refusesAChangeToAnOlderVersion(): void
                {
                    \$resource = {$this->name}Resource::create(new {$this->name}Store(\$this->file));
                    \$resource->add(self::request('POST', '{$this->route}', {$valid}));

                    \$this->expectException(PreconditionFailedException::class);
                    \$resource->remove(self::request('DELETE', '{$this->route}/1', [], ['If-Match' => '"an-older-version"'])->withAttribute('id', 1));
                }

                /**
                 * @param array<string, mixed>  \$payload
                 * @param array<string, string> \$headers
                 */
                private static function request(string \$method, string \$path, array \$payload = [], array \$headers = ['Content-Type' => 'application/json']): ServerRequest
                {
                    return new ServerRequest(\$method, \$path, \$headers, Stream::fromString(json_encode(\$payload, JSON_THROW_ON_ERROR)));
                }
            }

            PHP;
    }

    /** The last segment of the route: the JSON:API type, the collection relation and the data file. */
    private function type(): string
    {
        return substr($this->route, (int) strrpos($this->route, '/') + 1);
    }

    /** `OrderLine` as `order line`, for messages. */
    private function words(): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $this->name));
    }
}
