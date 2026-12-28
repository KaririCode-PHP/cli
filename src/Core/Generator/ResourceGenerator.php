<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Generator;

use KaririCode\Cli\Contract\Generator;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Exception\InvalidFlowEdgeException;
use KaririCode\Cli\ValueObject\FieldDescriptor;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\GeneratorContext;

/**
 * Generates a REST resource of kariricode/rest-api 2: a collection that HTTP
 * lists, adds to, shows, updates and removes from (ADR-018).
 *
 * Files, under `<path>/<Name>/` and the tests directory:
 *   - `<Name>Input`, `<Name>Flow` and `<Name>FlowProvider`: from FlowGenerator; every body that POST
 *     and PATCH receive runs this flow, so its #[Sanitize] and #[Validate]
 *     rules decide what is stored;
 *   - `<Name>Store`: the records in one JSON file under `var/data/`, a
 *     starting point to replace with kariricode/orm;
 *   - `<Name>NotFoundException`: the 404 of an id that names no record;
 *   - `<Name>Resource`: the five operations, answering HAL, JSON:API or JSON
 *     as the client asks, with ETags, pages and RFC 9457 problem details;
 *   - `<Name>FlowTest` and `<Name>ResourceTest`: PHPUnit cases.
 *
 * Options: `route` (the collection path, default the plural of the name in
 * kebab case), `depth` (directories from the resource folder up to the
 * application root, default 3), `tests` (default `tests/Resource`) and
 * `tests-namespace` (default `App\Tests\Resource`).
 *
 * Preconditions: the fields FlowGenerator accepts (InvalidFieldDefinitionException
 * 8902 otherwise); `route` is an absolute path of lowercase words joined by
 * hyphens (InvalidFlowEdgeException 8903 otherwise).
 *
 * Thread-safety: stateless.
 *
 * Side effects: none; ScaffoldRunner writes the files.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Generator\ResourceGenerator;
 *
 * assert(ResourceGenerator::collection(null, 'Category') === '/categories');
 *
 * $routes = ResourceGenerator::routes('Book', '/books');
 *
 * assert($routes[1] === "->post('/books', [BookResource::class, 'add'], 'books.add')");
 * ```
 *
 * References: ADR-012 (generated code), ADR-015, ADR-018.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-13
 *
 * @api
 */
final class ResourceGenerator implements Generator
{
    public string $type {
        get => 'Resource';
    }

    /** @return list<GeneratedFile> */
    #[\Override]
    public function generate(GeneratorContext $context): array
    {
        $name      = $context->className;
        $route     = self::collection(route: $context->options['route'] ?? null, name: $name);
        $directory = $context->outputPath . \DIRECTORY_SEPARATOR . $name;
        $tests     = rtrim($context->options['tests'] ?? 'tests/Resource', '/\\');
        $template  = new ResourceTemplate(
            name: $name,
            namespace: $context->namespace . '\\' . $name,
            route: $route,
            depth: max(1, (int) ($context->options['depth'] ?? '3')),
        );

        $flow = (new FlowGenerator())->generate(new GeneratorContext(
            className: $name,
            namespace: $context->namespace,
            target: GeneratorTarget::Flow,
            outputPath: $context->outputPath,
            fields: $context->fields,
            dryRun: $context->dryRun,
            force: $context->force,
            mapInput: false,
            options: ['tests' => $tests, 'tests-namespace' => $context->options['tests-namespace'] ?? 'App\\Tests\\Resource'],
        ));

        // FlowGenerator writes the input, the flow, the provider and the flow test, in that order.
        return [
            ...\array_slice($flow, 0, 3),
            new GeneratedFile(path: $directory . \DIRECTORY_SEPARATOR . $name . 'Store.php', content: $template->store(), label: 'Store'),
            new GeneratedFile(path: $directory . \DIRECTORY_SEPARATOR . $name . 'NotFoundException.php', content: $template->notFound(), label: 'Not found'),
            new GeneratedFile(path: $directory . \DIRECTORY_SEPARATOR . $name . 'Resource.php', content: $template->resource(array_map(static fn(FieldDescriptor $field): string => $field->camelName(), $context->fields)), label: 'Resource'),
            ...\array_slice($flow, 3),
            new GeneratedFile(
                path: $tests . \DIRECTORY_SEPARATOR . $name . 'ResourceTest.php',
                content: $template->test(
                    testNamespace: $context->options['tests-namespace'] ?? 'App\\Tests\\Resource',
                    valid: FlowGenerator::validPayload($context->fields),
                    wrong: FlowGenerator::wrongPayload($context->fields),
                ),
                label: 'Resource test',
            ),
        ];
    }

    /**
     * The collection path: `route` as given, or the plural of the name in kebab
     * case (`OrderLine` gives `/order-lines`).
     */
    public static function collection(?string $route, string $name): string
    {
        $route ??= '/' . self::plural(strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name)));

        if (preg_match('#\A(?:/[a-z0-9]+(?:-[a-z0-9]+)*)+\z#', $route) !== 1) {
            throw InvalidFlowEdgeException::notCollectionPath();
        }

        return $route;
    }

    /**
     * The five lines of config/routes.php that serve the resource.
     *
     * @return list<string>
     */
    public static function routes(string $name, string $route): array
    {
        $type = substr($route, (int) strrpos($route, '/') + 1);

        return [
            "->get('{$route}', [{$name}Resource::class, 'list'], '{$type}.list')",
            "->post('{$route}', [{$name}Resource::class, 'add'], '{$type}.add')",
            "->get('{$route}/{id:int}', [{$name}Resource::class, 'show'], '{$type}.show')",
            "->patch('{$route}/{id:int}', [{$name}Resource::class, 'update'], '{$type}.update')",
            "->delete('{$route}/{id:int}', [{$name}Resource::class, 'remove'], '{$type}.remove')",
        ];
    }

    private static function plural(string $word): string
    {
        return match (true) {
            preg_match('/[^aeiou]y\z/', $word) === 1       => substr($word, 0, -1) . 'ies',
            preg_match('/(?:s|x|z|ch|sh)\z/', $word) === 1 => $word . 'es',
            default                                        => $word . 's',
        };
    }
}
