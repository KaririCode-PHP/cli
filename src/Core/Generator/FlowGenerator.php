<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Generator;

use KaririCode\Cli\Contract\Generator;
use KaririCode\Cli\Enum\FieldType;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Exception\InvalidFieldDefinitionException;
use KaririCode\Cli\Exception\InvalidFlowEdgeException;
use KaririCode\Cli\ValueObject\FieldDescriptor;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\GeneratorContext;

/**
 * Generates an ARFA flow of kariricode/framework 6: one operation that every
 * edge of the application runs (ADR-015).
 *
 * Files, under `<path>/<Name>/` and the tests directory:
 *   - `<Name>Input`: the input DPO, from DpoGenerator with `mapInput: false`;
 *   - `<Name>Flow`: the business stage, independent of transport and preparation;
 *   - `<Name>FlowProvider`: the composition of preparation, the stage and optional edges;
 *   - `<Name>Http`, with option `http` (`METHOD:/path`): a FlowHandler that
 *     decodes the JSON body and answers 200 with JSON, or RFC 9457 on rejection;
 *   - `<Name>Console`, with option `console` (command name): a FlowCommand
 *     whose arguments are the fields;
 *   - `<Name>FlowTest`: PHPUnit cases for the flow and each edge.
 *
 * Options: `http`, `console`, `tests` (directory, default `tests/Flow`) and
 * `tests-namespace` (default `App\Tests\Flow`).
 *
 * Preconditions: at least one field, each of a type that decodes from JSON
 * and console text (InvalidFieldDefinitionException 8902 otherwise); `http`
 * is POST, PUT or PATCH and an absolute path, `console` a command name
 * (InvalidFlowEdgeException 8903 otherwise).
 *
 * Thread-safety: stateless.
 *
 * Side effects: none; ScaffoldRunner writes the files.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Generator\FlowGenerator;
 * use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
 * use KaririCode\Cli\Enum\GeneratorTarget;
 * use KaririCode\Cli\ValueObject\GeneratedFile;
 * use KaririCode\Cli\ValueObject\GeneratorContext;
 *
 * $fields = (new FieldInferenceEngine())->parseAll('sku:string,quantity:int');
 * $context = new GeneratorContext(
 *     'PlaceOrder',
 *     'App\\Flow',
 *     GeneratorTarget::Flow,
 *     'src/Flow',
 *     $fields,
 *     mapInput: false,
 *     options: ['http' => 'POST:/orders'],
 * );
 *
 * $files = (new FlowGenerator())->generate($context);
 * $names = array_map(static fn (GeneratedFile $file): string => $file->filename(), $files);
 *
 * assert(in_array('PlaceOrderFlow.php', $names, true));
 * assert(in_array('PlaceOrderHttp.php', $names, true));
 * ```
 *
 * References: ADR-012 (generated code), ADR-015.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9457
 *
 * @api
 */
final class FlowGenerator implements Generator
{
    /** Values that pass the rules FieldInferenceEngine infers from these names (integration/dpo). */
    private const array SAMPLES_BY_NAME = [
        'email'    => "'ana@example.com'",
        'password' => "'example-password'",
        'cpf'      => "'529.982.247-25'",
        'cnpj'     => "'04.252.011/0001-10'",
        'username' => "'abc'",
        'phone'    => "'(11) 99999-1234'",
        'age'      => '0',
        'locale'   => "'pt_BR'",
        'timezone' => "'America/Fortaleza'",
        'currency' => "'brl'",
        'color'    => "'#ff00ff'",
        'zipCode'  => "'12345-678'",
    ];

    private const string WRONG_TYPE = <<<'PHP'

            private static function wrongType(string $field, mixed $value, string $expected): PreparationError
            {
                return $value === null
                    ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
                    : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
            }

        PHP;

    public string $type {
        get => 'Flow';
    }

    /** @return list<GeneratedFile> */
    #[\Override]
    public function generate(GeneratorContext $context): array
    {
        self::assertDecodable($context->fields);

        $http      = self::route($context->options['http'] ?? null);
        $console   = self::command($context->options['console'] ?? null);
        $name      = $context->className;
        $namespace = $context->namespace . '\\' . $name;
        $directory = $context->outputPath . \DIRECTORY_SEPARATOR . $name;
        $input     = (new DpoGenerator())->generate(new GeneratorContext(
            className: $name . 'Input',
            namespace: $namespace,
            target: GeneratorTarget::Dpo,
            outputPath: $directory,
            fields: $context->fields,
            dryRun: $context->dryRun,
            force: $context->force,
            mapInput: false,
        ))[0];

        $files = [
            new GeneratedFile(path: $input->path, content: $input->content, label: 'Flow input'),
            new GeneratedFile(path: $directory . \DIRECTORY_SEPARATOR . $name . 'Flow.php', content: self::flow(name: $name, namespace: $namespace), label: 'Flow'),
            new GeneratedFile(
                path: $directory . \DIRECTORY_SEPARATOR . $name . 'FlowProvider.php',
                content: $this->provider(
                    name: $name,
                    namespace: $namespace,
                    fields: $context->fields,
                    bindings: self::edgeBindings(name: $name, http: $http !== null, console: $console !== null),
                ),
                label: 'Flow provider',
            ),
        ];

        if ($http !== null) {
            $files[] = new GeneratedFile(path: $directory . \DIRECTORY_SEPARATOR . $name . 'Http.php', content: $this->http(name: $name, namespace: $namespace, route: $http), label: 'HTTP edge');
        }

        if ($console !== null) {
            $files[] = new GeneratedFile(path: $directory . \DIRECTORY_SEPARATOR . $name . 'Console.php', content: $this->console(name: $name, namespace: $namespace, command: $console, fields: $context->fields), label: 'Console edge');
        }

        $tests   = rtrim($context->options['tests'] ?? 'tests/Flow', '/\\');
        $files[] = new GeneratedFile(
            path: $tests . \DIRECTORY_SEPARATOR . $name . 'FlowTest.php',
            content: $this->test(context: $context, testNamespace: $context->options['tests-namespace'] ?? 'App\\Tests\\Flow', http: $http, console: $console),
            label: 'Flow test',
        );

        return $files;
    }

    private static function flow(string $name, string $namespace): string
    {
        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$namespace};

            /**
             * The business stage of {$name}; every transport uses this rule.
             *
             * Preconditions: preparation has validated the input.
             * Thread-safety: the generated stage owns no mutable state.
             * Side effects: none in the generated stage; review changes to the business rule.
             * Example: {$name}Flow::handle(\$input) receives a prepared {$name}Input.
             * References: CLI ADR-015, the shared flow and its edges.
             * @see https://github.com/KaririCode-PHP/cli/blob/main/docs/adr/ADR-015-flows-instead-of-operations.md
             */
            final readonly class {$name}Flow
            {
                public static function handle({$name}Input \$input): {$name}Input
                {
                    return \$input;
                }
            }

            PHP;
    }

    /** @param list<FieldDescriptor> $fields */
    private function provider(string $name, string $namespace, array $fields, string $bindings): string
    {
        $reads     = '';
        $checks    = [];
        $errors    = '';
        $arguments = [];

        foreach ($fields as $field) {
            $property = $field->camelName();
            $variable = '$' . $property . 'Value';
            $reads .= "        {$variable} = \$payload['{$property}'] ?? null;\n";

            if (self::isNumber($field->type)) {
                $reads .= "        {$variable} = \\is_int({$variable}) ? (float) {$variable} : {$variable};\n";
            }

            $check    = self::check($field->type) . "({$variable})";
            $checks[] = '! ' . $check;
            $errors .= "                ...({$check} ? [] : [self::wrongType('{$property}', {$variable}, '" . self::expected($field->type) . "')]),\n";
            $arguments[] = "{$property}: {$variable}";
        }

        $construct = implode(', ', $arguments);
        $body      = $reads . "\n        if (" . implode(' || ', $checks) . ") {\n            return [\n" . $errors . "            ];\n        }\n\n";
        $helper    = self::WRONG_TYPE;
        $resolve   = $bindings === '' ? '' : self::resolveFlowTemplate();

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$namespace};

            use KaririCode\\Contract\\DI\\BindableContainer;
            use KaririCode\\Contract\\DI\\ServiceProvider;
            use KaririCode\\Contract\\Result\\ValidationResult;
            use KaririCode\\Framework\\Core\\Flow\\Flow;
            use KaririCode\\Framework\\Core\\Pipeline\\Stage;
            use KaririCode\\Framework\\Core\\Pipeline\\StatePipeline;
            use KaririCode\\Framework\\Core\\Preparation\\Preparation;
            use KaririCode\\Framework\\Core\\Preparation\\PreparationError;
            use KaririCode\\Framework\\Core\\State\\RetentionPolicy;
            use KaririCode\\PropertyInspector\\Core\\ReflectionChangeApplier;
            use KaririCode\\PropertyInspector\\Core\\ReflectionPropertyInspector;
            use KaririCode\\Sanitizer\\Core\\AttributeSanitizer;
            use KaririCode\\Sanitizer\\Core\\SanitizerEngine;
            use KaririCode\\Validator\\Core\\AttributeValidator;
            use KaririCode\\Validator\\Core\\ValidatorEngine;

            /**
             * Wires {$name} at the application boundary, not in the business stage.
             *
             * Preconditions: a container provides the sanitizer and validator, or use standalone().
             * Thread-safety: register bindings before concurrent container use.
             * Side effects: register() changes the supplied container; standalone() builds local services.
             * Example: {$name}FlowProvider::standalone()->run(\$payload).
             * References: CLI ADR-015, preparation and flow composition.
             * @see https://github.com/KaririCode-PHP/cli/blob/main/docs/adr/ADR-015-flows-instead-of-operations.md
             */
            final readonly class {$name}FlowProvider implements ServiceProvider
            {
                public const string FLOW = self::class . ':flow';

                #[\\Override]
                public function register(BindableContainer \$container): void
                {
                    \$container->bind(abstract: self::FLOW, concrete: self::fromContainer(...), singleton: true);
            {$bindings}    }

                #[\\Override]
                public function boot(): void {}
            {$resolve}
                private static function fromContainer(BindableContainer \$services): Flow
                {
                    \$sanitizer = \$services->get(AttributeSanitizer::class);
                    \$validator = \$services->get(AttributeValidator::class);
                    \\assert(\$sanitizer instanceof AttributeSanitizer && \$validator instanceof AttributeValidator);

                    return self::compose(sanitizer: \$sanitizer, validator: \$validator);
                }

                /** Standalone composition for direct tests and the one-edge resource factory. */
                public static function standalone(): Flow
                {
                    \$inspector = new ReflectionPropertyInspector();

                    return self::compose(
                        sanitizer: new AttributeSanitizer(engine: new SanitizerEngine(), inspector: \$inspector, applier: new ReflectionChangeApplier()),
                        validator: new AttributeValidator(new ValidatorEngine(), \$inspector),
                    );
                }

                private static function compose(AttributeSanitizer \$sanitizer, AttributeValidator \$validator): Flow
                {
                    return new Flow(
                        preparation: new Preparation(
                            sanitize: static fn(array \$payload): {$name}Input|array => self::sanitize(\$payload, \$sanitizer),
                            validate: static fn({$name}Input|array \$clean): ValidationResult|array => \$clean instanceof {$name}Input ? \$validator->validate(\$clean) : \$clean,
                            transform: static fn(mixed \$clean): mixed => \$clean,
                            construct: static fn(mixed \$ready): mixed => \$ready,
                        ),
                        pipeline: new StatePipeline([Stage::data('handle', {$name}Flow::handle(...))]),
                        retention: RetentionPolicy::disabled(),
                    );
                }

                /**
                 * Reads the payload into the input, or lists the fields whose wire type is wrong.
                 *
                 * @param array<array-key, mixed> \$payload
                 *
                 * @return {$name}Input|list<PreparationError>
                 */
                private static function sanitize(array \$payload, AttributeSanitizer \$sanitizer): {$name}Input|array
                {
            {$body}        \$input = \$sanitizer->sanitize(new {$name}Input({$construct}))->object;
                    \\assert(\$input instanceof {$name}Input);

                    return \$input;
                }

            {$helper}}

            PHP;
    }

    private static function edgeBindings(string $name, bool $http, bool $console): string
    {
        $bindings = '';

        if ($http) {
            $bindings .= "        \$container->bind(abstract: {$name}Http::class, concrete: static fn(BindableContainer \$services): {$name}Http => new {$name}Http(self::resolveFlow(\$services)), singleton: true);\n";
        }

        if ($console) {
            $bindings .= "        \$container->bind(abstract: {$name}Console::class, concrete: static fn(BindableContainer \$services): \\KaririCode\\Framework\\Integration\\Console\\FlowCommand => {$name}Console::create(self::resolveFlow(\$services)), singleton: true);\n";
        }

        return $bindings;
    }

    private static function resolveFlowTemplate(): string
    {
        return <<<'PHP'

                private static function resolveFlow(BindableContainer $services): Flow
                {
                    $flow = $services->get(self::FLOW);
                    \assert($flow instanceof Flow);

                    return $flow;
                }

            PHP;
    }

    /** @param list<FieldDescriptor> $fields */
    private static function assertDecodable(array $fields): void
    {
        if ($fields === []) {
            throw InvalidFieldDefinitionException::noFlowInput();
        }

        foreach ($fields as $field) {
            if ($field->type === FieldType::DateTimeImmutable) {
                throw InvalidFieldDefinitionException::notDecodableByFlow();
            }
        }
    }

    private static function command(?string $console): ?string
    {
        if ($console !== null && preg_match('/\A[a-z][a-z0-9_-]*(?::[a-z0-9_-]+)*\z/', $console) !== 1) {
            throw InvalidFlowEdgeException::notCommandName();
        }

        return $console;
    }

    /**
     * Normalizes "post:/orders" to "POST:/orders". The edge decodes the input from
     * the JSON body, so only POST, PUT and PATCH carry one.
     */
    private static function route(?string $http): ?string
    {
        if ($http === null) {
            return null;
        }

        if (preg_match('#\A(post|put|patch):((?:/[A-Za-z0-9_-]+)+)\z#i', $http, $match) !== 1) {
            throw InvalidFlowEdgeException::notMethodAndPath();
        }

        return strtoupper($match[1]) . ':' . $match[2];
    }

    private function http(string $name, string $namespace, string $route): string
    {
        $colon    = (int) strpos($route, ':');
        $method   = substr($route, 0, $colon);
        $path     = substr($route, $colon + 1);
        $registry = strtolower($method);

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$namespace};

            use KaririCode\\Exception\\Failure;
            use KaririCode\\Framework\\Core\\Flow\\Flow;
            use KaririCode\\Framework\\Core\\Flow\\FlowResult;
            use KaririCode\\Framework\\Core\\Http\\FlowHandler;
            use KaririCode\\Http\\Core\\Message\\Response;
            use KaririCode\\Http\\Core\\Message\\Stream;
            use KaririCode\\Http\\Core\\Problem\\ProblemDetails;
            use Psr\\Http\\Message\\ResponseInterface;
            use Psr\\Http\\Message\\ServerRequestInterface;

            /**
             * {$route}: the HTTP edge of {$name}Flow.
             *
             * The JSON body is the payload; a completed run answers 200 with the
             * stage's result as JSON, a rejected one 422 as RFC 9457 problem details.
             * Route it with kariricode/router: `(new RouteRegistry())->{$registry}('{$path}', {$name}Http::class)`,
             * and register {$name}FlowProvider in your application's container.
             *
             * Preconditions: the supplied Flow is composed; the request body carries the JSON payload.
             * Thread-safety: depends on the supplied Flow and request-owned streams.
             * Side effects: reads the request body and constructs the response; invokes the Flow.
             * Example: (new {$name}Http(\$flow))(\$request).
             * References: CLI ADR-015, PSR-15, RFC 9457.
             * @see https://www.rfc-editor.org/rfc/rfc9457
             */
            final readonly class {$name}Http
            {
                private FlowHandler \$handler;

                public function __construct(Flow \$flow)
                {
                    \$this->handler = new FlowHandler(
                        flow: \$flow,
                        decode: self::decode(...),
                        encode: self::encode(...),
                    );
                }

                public function __invoke(ServerRequestInterface \$request): ResponseInterface
                {
                    return \$this->handler->handle(\$request);
                }

                /** @return array<array-key, mixed> */
                private static function decode(ServerRequestInterface \$request): array
                {
                    /** @var mixed \$payload JSON can also decode to a scalar or null. */
                    \$payload = json_decode((string) \$request->getBody(), true);

                    return \\is_array(\$payload) ? \$payload : [];
                }

                private static function encode(FlowResult \$result): ResponseInterface
                {
                    if (\$result->run === null) {
                        return new ProblemDetails()->encode(Failure::invalid(\$result));
                    }

                    return new Response(
                        statusCode: 200,
                        headers: ['Content-Type' => 'application/json; charset=utf-8'],
                        body: Stream::fromString(json_encode(\$result->run->state->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
                    );
                }
            }

            PHP;
    }

    /** @param list<FieldDescriptor> $fields */
    private function console(string $name, string $namespace, string $command, array $fields): string
    {
        $arguments = '';
        $payload   = '';
        $helpers   = [];

        foreach ($fields as $field) {
            $property = $field->camelName();
            $arguments .= "                \$definition->addArgument(new ArgumentDescriptor(name: '{$property}', description: '{$property} (" . $field->phpType() . ")', required: true));\n";
            $read   = "\$call->input->getArgument('{$property}')";
            $helper = self::consoleHelper($field->type);
            $payload .= $helper === null ? "            '{$property}' => {$read},\n" : "            '{$property}' => self::{$helper}({$read}),\n";

            if ($helper !== null) {
                $helpers[$helper] = self::consoleHelperBody($helper);
            }
        }

        $helperCode = implode('', $helpers);

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$namespace};

            use KaririCode\\Console\\Contract\\InputDefinition;
            use KaririCode\\Console\\Core\\Formatter\\AnsiFormatter;
            use KaririCode\\Console\\Enum\\ExitCode;
            use KaririCode\\Console\\ValueObject\\ArgumentDescriptor;
            use KaririCode\\Framework\\Core\\Flow\\Flow;
            use KaririCode\\Framework\\Core\\Flow\\FlowEdge;
            use KaririCode\\Framework\\Core\\Flow\\FlowResult;
            use KaririCode\\Framework\\Integration\\Console\\ConsoleCall;
            use KaririCode\\Framework\\Integration\\Console\\FlowCommand;

            /**
             * {$command}: the console edge of {$name}Flow.
             *
             * Each field is an argument; a completed run prints the stage's result as
             * JSON and exits 0, a rejected one prints each error and exits 65.
             *
             * Preconditions: the supplied Flow is composed and the command is registered.
             * Thread-safety: depends on the supplied Flow and invocation-owned console streams.
             * Side effects: invokes the Flow and writes to the console output.
             * Example: {$name}Console::create(\$flow) builds the registered command.
             * References: CLI ADR-015, the shared flow and its console edge.
             * @see https://github.com/KaririCode-PHP/cli/blob/main/docs/adr/ADR-015-flows-instead-of-operations.md
             */
            final readonly class {$name}Console
            {
                public static function create(Flow \$flow): FlowCommand
                {
                    return new FlowCommand(
                        name: '{$command}',
                        description: 'Runs the {$name} flow.',
                        edge: new FlowEdge(flow: \$flow, decode: self::decode(...), encode: self::encode(...)),
                        configure: static function (InputDefinition \$definition): void {
            {$arguments}            },
                    );
                }

                /** @return array<string, mixed> */
                private static function decode(ConsoleCall \$call): array
                {
                    return [
            {$payload}        ];
                }

                private static function encode(FlowResult \$result, ConsoleCall \$call): ExitCode
                {
                    if (\$result->run !== null) {
                        \$call->output->writeln(AnsiFormatter::escape(json_encode(\$result->run->state->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)));
                    }

                    return FlowCommand::report(\$result, \$call);
                }
            {$helperCode}}

            PHP;
    }

    private function test(GeneratorContext $context, string $testNamespace, ?string $http, ?string $console): string
    {
        $name         = $context->className;
        $namespace    = $context->namespace . '\\' . $name;
        $fields       = $context->fields;
        $names        = [];
        $consoleValid = [];

        foreach ($fields as $field) {
            $property       = $field->camelName();
            $sample         = self::SAMPLES_BY_NAME[$property] ?? self::sample($field->type);
            $names[]        = "'{$property}'";
            $consoleValid[] = "'{$property}' => " . self::consoleSample($field->type, $sample);
        }

        $validPayload = self::validPayload($fields);
        $wrongPayload = self::wrongPayload($fields);
        $fieldNames   = '[' . implode(', ', $names) . ']';
        $uses         = ["use {$namespace}\\{$name}FlowProvider;", "use {$namespace}\\{$name}Input;"];
        $cases        = '';

        if ($http !== null) {
            $uses[] = "use {$namespace}\\{$name}Http;";
            $uses[] = 'use KaririCode\\Http\\Core\\Message\\ServerRequest;';
            $uses[] = 'use KaririCode\\Http\\Core\\Message\\Stream;';
            $colon  = (int) strpos($http, ':');
            $method = substr($http, 0, $colon);
            $path   = substr($http, $colon + 1);
            $cases .= <<<PHP

                    #[Test]
                    public function theHttpEdgeAnswersJsonOrProblemDetails(): void
                    {
                        \$edge = new {$name}Http({$name}FlowProvider::standalone());
                        \$accepted = \$edge(new ServerRequest('{$method}', '{$path}', ['Content-Type' => 'application/json'], Stream::fromString(json_encode({$validPayload}, JSON_THROW_ON_ERROR))));
                        \$rejected = \$edge(new ServerRequest('{$method}', '{$path}', ['Content-Type' => 'application/json'], Stream::fromString('{}')));

                        self::assertSame(200, \$accepted->getStatusCode());
                        self::assertSame(422, \$rejected->getStatusCode());
                        self::assertSame('application/problem+json', \$rejected->getHeaderLine('Content-Type'));
                    }

                PHP;
        }

        if ($console !== null) {
            $uses[]         = "use {$namespace}\\{$name}Console;";
            $uses[]         = 'use KaririCode\\Console\\Core\\Input\\ArrayInput;';
            $uses[]         = 'use KaririCode\\Console\\Core\\Output\\BufferedOutput;';
            $uses[]         = 'use KaririCode\\Console\\Enum\\ExitCode;';
            $uses[]         = 'use KaririCode\\Console\\Provider\\ConsoleServiceProvider;';
            $consolePayload = '[' . implode(', ', $consoleValid) . ']';
            $cases .= <<<PHP

                    #[Test]
                    public function theConsoleEdgeRunsTheSameFlow(): void
                    {
                        \$console = ConsoleServiceProvider::buildApplication()->add({$name}Console::create({$name}FlowProvider::standalone()));
                        \$result = \$console->run('{$console}', new ArrayInput({$consolePayload}), new BufferedOutput());

                        self::assertSame(ExitCode::Success, \$result->exitCode);
                    }

                PHP;
        }

        sort($uses);
        $useLines = implode("\n", [...$uses, 'use PHPUnit\\Framework\\Attributes\\Test;', 'use PHPUnit\\Framework\\TestCase;']);

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$testNamespace};

            {$useLines}

            final class {$name}FlowTest extends TestCase
            {
                #[Test]
                public function acceptsAValidPayload(): void
                {
                    \$result = {$name}FlowProvider::standalone()->run({$validPayload});

                    self::assertFalse(\$result->isRejected());
                    self::assertInstanceOf({$name}Input::class, \$result->run?->state->data);
                }

                #[Test]
                public function rejectsEachFieldWhoseWireTypeIsWrong(): void
                {
                    \$result = {$name}FlowProvider::standalone()->run({$wrongPayload});

                    self::assertTrue(\$result->isRejected());
                    self::assertSame({$fieldNames}, array_map(static fn(\\KaririCode\\Framework\\Core\\Preparation\\PreparationError \$error): string => \$error->field, \$result->errors));
                }
            {$cases}}

            PHP;
    }

    /**
     * A PHP array literal that the flow of these fields accepts.
     *
     * @param list<FieldDescriptor> $fields
     */
    public static function validPayload(array $fields): string
    {
        $pairs = [];
        foreach ($fields as $field) {
            $pairs[] = "'{$field->camelName()}' => " . (self::SAMPLES_BY_NAME[$field->camelName()] ?? self::sample($field->type));
        }

        return '[' . implode(', ', $pairs) . ']';
    }

    /**
     * A PHP array literal in which every field has the wrong wire type.
     *
     * @param list<FieldDescriptor> $fields
     */
    public static function wrongPayload(array $fields): string
    {
        $pairs = [];
        foreach ($fields as $field) {
            $pairs[] = "'{$field->camelName()}' => " . ($field->type === FieldType::Array ? "'text'" : '[]');
        }

        return '[' . implode(', ', $pairs) . ']';
    }

    private static function isNumber(FieldType $type): bool
    {
        return $type === FieldType::Float || $type === FieldType::Money;
    }

    private static function check(FieldType $type): string
    {
        return match ($type) {
            FieldType::Int                     => '\\is_int',
            FieldType::Float, FieldType::Money => '\\is_float',
            FieldType::Bool                    => '\\is_bool',
            FieldType::Array                   => '\\is_array',
            default                            => '\\is_string',
        };
    }

    private static function expected(FieldType $type): string
    {
        return match ($type) {
            FieldType::Int                     => 'a whole number',
            FieldType::Float, FieldType::Money => 'a number',
            FieldType::Bool                    => 'true or false',
            FieldType::Array                   => 'a list',
            default                            => 'text',
        };
    }

    private static function sample(FieldType $type): string
    {
        return match ($type) {
            FieldType::Int                     => '1',
            FieldType::Float, FieldType::Money => '10.5',
            FieldType::Bool                    => 'true',
            FieldType::Array                   => "['item']",
            FieldType::Email                   => "'ana@example.com'",
            FieldType::Url                     => "'https://kariricode.org'",
            FieldType::Uuid                    => "'123e4567-e89b-42d3-a456-426614174000'",
            FieldType::Phone                   => "'(11) 99999-1234'",
            FieldType::Cpf                     => "'529.982.247-25'",
            FieldType::Cnpj                    => "'04.252.011/0001-10'",
            default                            => "'text'",
        };
    }

    private static function consoleSample(FieldType $type, string $sample): string
    {
        return match ($type) {
            FieldType::Int, FieldType::Float, FieldType::Money => "'" . $sample . "'",
            FieldType::Bool                                    => "'" . $sample . "'",
            FieldType::Array                                   => "'" . str_replace("'", '"', $sample) . "'",
            default                                            => $sample,
        };
    }

    private static function consoleHelper(FieldType $type): ?string
    {
        return match ($type) {
            FieldType::Int                     => 'integer',
            FieldType::Float, FieldType::Money => 'number',
            FieldType::Bool                    => 'boolean',
            FieldType::Array                   => 'list',
            default                            => null,
        };
    }

    private static function consoleHelperBody(string $helper): string
    {
        return match ($helper) {
            'integer' => "\n    private static function integer(mixed \$value): mixed\n    {\n        return \\is_string(\$value) && preg_match('/\\A-?\\d+\\z/', \$value) === 1 ? (int) \$value : \$value;\n    }\n",
            'number'  => "\n    private static function number(mixed \$value): mixed\n    {\n        return \\is_string(\$value) && is_numeric(\$value) ? (float) \$value : \$value;\n    }\n",
            'boolean' => "\n    private static function boolean(mixed \$value): mixed\n    {\n        return match (\$value) {\n            'true', '1', 'yes' => true,\n            'false', '0', 'no' => false,\n            default => \$value,\n        };\n    }\n",
            default   => "\n    private static function list(mixed \$value): mixed\n    {\n        \$decoded = \\is_string(\$value) ? json_decode(\$value, true) : null;\n\n        return \\is_array(\$decoded) ? \$decoded : \$value;\n    }\n",
        };
    }
}
