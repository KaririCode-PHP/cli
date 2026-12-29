<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Generator;

use KaririCode\Cli\Contract\Generator;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Enum\ProjectPreset;
use KaririCode\Cli\Exception\ScaffoldToolchainUnavailableException;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\GeneratorContext;

/**
 * Writes the files of a new KaririCode application: the Composer manifest,
 * the HTTP entry and pipeline (framework HttpKernel, RFC 9457 error
 * boundary, router, GET /health),
 * the console entry, the route and command lists, and a first flow,
 * Subscribe, that both entries serve (ADR-016).
 *
 * The flow comes from the generator registered for GeneratorTarget::Flow,
 * so a project that replaces FlowGenerator gets its own flow here too.
 *
 * Preconditions: $directory is absolute; $package is a Composer name.
 *
 * Thread-safety: stateless.
 *
 * Side effects: reads the bundled DevKit lock; ScaffoldRunner writes the files.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Generator\FlowGenerator;
 * use KaririCode\Cli\Core\Generator\ProjectGenerator;
 * use KaririCode\Cli\ValueObject\GeneratedFile;
 *
 * $generator = new ProjectGenerator(new FlowGenerator());
 *
 * $files = $generator->generate('hello-api', 'app/hello-api');   // returns the files, writes none
 * $paths = array_map(static fn (GeneratedFile $file): string => $file->path, $files);
 *
 * assert(in_array('hello-api/composer.json', $paths, true));
 * ```
 *
 * References: ADR-015 (flows), ADR-016 (kcli new).
 *
 * @see https://getcomposer.org/doc/04-schema.md
 *
 * @api
 */
final readonly class ProjectGenerator
{
    private const string HTTP_ENTRY = <<<'PHP'
        <?php

        declare(strict_types=1);

        use KaririCode\Framework\Core\Http\HttpKernel;
        use KaririCode\Http\Core\Emitter\SapiEmitter;
        use KaririCode\Http\Core\Message\ServerRequest;

        require dirname(__DIR__) . '/vendor/autoload.php';

        /** @var HttpKernel $kernel */
        $kernel = require dirname(__DIR__) . '/config/http.php';

        new SapiEmitter()->emit($kernel->handle(ServerRequest::fromGlobals()));

        PHP;

    private const string HTTP_KERNEL = <<<'PHP'
        <?php

        declare(strict_types=1);

        use KaririCode\Framework\Core\Http\HttpKernel;
        use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
        use KaririCode\Http\Integration\RouterRequestHandler;
        use Psr\Http\Server\MiddlewareInterface;
        use Psr\Log\LoggerInterface;

        // In a function, so its variables are not those of who requires this file.
        return (static function (): HttpKernel {
            $routes = require __DIR__ . '/routes.php';

            $services = require __DIR__ . '/container.php';

            // The middleware of the packages that kcli add installed (config/packages/).
            $packages = array_map(static function (string $id) use ($services): MiddlewareInterface {
                $middleware = $services['container']->get($id);
                assert($middleware instanceof MiddlewareInterface, $id . ' is not a PSR-15 middleware.');

                return $middleware;
            }, $services['middleware']);

            // Every failure becomes RFC 9457 Problem Details: 404 and 405 from the
            // router, 422 from a flow, 500 for the rest, which is also logged. A route
            // points to a class, or to [the class, one of its methods]: a callable
            // static create() takes precedence; otherwise use the container.
            return new HttpKernel(
                handler: new RouterRequestHandler(
                    router: $routes,
                    resolver: static function (mixed $handler) use ($services): mixed {
                        $pair = is_array($handler) && array_is_list($handler) && count($handler) === 2;
                        /** @var mixed $class */
                        $class = $pair ? $handler[0] : $handler;

                        if (! is_string($class) || ! class_exists($class)) {
                            return $handler;
                        }

                        $factory = [$class, 'create'];
                        if (method_exists($class, 'create') && is_callable($factory)) {
                            /** @var mixed $instance */
                            $instance = $factory();
                        } else {
                            /** @var mixed $instance */
                            $instance = $services['container']->get($class);
                        }

                        return $pair && $handler[1] !== null ? [$instance, $handler[1]] : $instance;
                    },
                ),
                middleware: [
                    new ProblemDetailsMiddleware(report: static function (Throwable $error) use ($services): void {
                        // Keep the event useful without copying exception text, stack, or input into logs.
                        $type = get_debug_type($error);
                        $report = static function (mixed $logger) use ($type): bool {
                            if (! $logger instanceof LoggerInterface) {
                                return false;
                            }
                            $logger->error('Unexpected HTTP failure', ['error.type' => $type]);

                            return true;
                        };
                        try {
                            $container = $services['container'];
                            if ($container->has(LoggerInterface::class) && $report($container->get(LoggerInterface::class))) {
                                return;
                            }
                        } catch (Throwable) {
                            // A failed log sink must not replace the generic Problem Details response.
                        }
                        error_log('Unexpected HTTP failure [' . $type . ']');
                    }),
                    ...$packages,
                ],
            );
        })();

        PHP;

    private const string APPLICATION_TEST = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Tests;

        {{subscription-console-imports}}use KaririCode\Framework\Core\Http\HttpKernel;
        use KaririCode\Http\Core\Message\ServerRequest;
        {{subscription-test-import}}use PHPUnit\Framework\Attributes\Test;
        use PHPUnit\Framework\TestCase;

        final class {{class}} extends TestCase
        {
            #[Test]
            public function answersTheHealthCheck(): void
            {
                $response = self::kernel()->handle(new ServerRequest('GET', '/health'));

                self::assertSame(200, $response->getStatusCode());
                self::assertSame('{"status":"ok"}', (string) $response->getBody());
            }

            #[Test]
            public function answersAnUnknownRouteWithProblemDetails(): void
            {
                $response = self::kernel()->handle(new ServerRequest('GET', '/missing'));

                self::assertSame(404, $response->getStatusCode());
                self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
            }

        {{subscription-test}}    private static function kernel(): HttpKernel
            {
                $kernel = require \dirname(__DIR__) . '/config/http.php';
                self::assertInstanceOf(HttpKernel::class, $kernel);

                return $kernel;
            }
        }

        PHP;

    private const string SUBSCRIPTION_CONSOLE_IMPORTS = <<<'PHP'
        use KaririCode\Console\Contract\Command;
        use KaririCode\Console\Core\Application as ConsoleApplication;
        use KaririCode\Console\Core\Input\ArrayInput;
        use KaririCode\Console\Core\Output\BufferedOutput;
        use KaririCode\Console\Enum\ExitCode;
        use KaririCode\Console\Provider\ConsoleServiceProvider;
        use KaririCode\DependencyInjection\Core\Container;
        PHP;

    private const string SUBSCRIPTION_TEST = <<<'PHP'
            #[Test]
            public function resolvesTheRegisteredSubscriptionFlow(): void
            {
                $response = self::kernel()->handle(new ServerRequest(
                    'POST',
                    '/subscriptions',
                    ['Content-Type' => 'application/json'],
                    Stream::fromString('{"email":" Ana@Example.COM ","name":" Élodie "}'),
                ));

                self::assertSame(200, $response->getStatusCode());
                self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
                self::assertStringContainsString('Élodie', (string) $response->getBody());
                self::assertSame(
                    ['email' => 'ana@example.com', 'name' => 'Élodie'],
                    json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
                );
            }

            #[Test]
            public function theRegisteredConsoleReturnsTheNormalizedSubscription(): void
            {
                $console = self::subscriptionConsole();
                $output = new BufferedOutput();

                $result = $console->run('subscribe', new ArrayInput(['email' => ' Ana@Example.COM ', 'name' => ' Élodie ']), $output);

                self::assertSame(ExitCode::Success, $result->exitCode);
                self::assertStringContainsString('Élodie', $output->buffer);
                self::assertSame(
                    ['email' => 'ana@example.com', 'name' => 'Élodie'],
                    json_decode($output->buffer, true, flags: JSON_THROW_ON_ERROR),
                );
            }

            #[Test]
            public function theConsoleRejectsAnOmittedArgumentBeforeRunningTheFlow(): void
            {
                $output = new BufferedOutput();
                $result = self::subscriptionConsole()->run('subscribe', new ArrayInput(['email' => 'ana@example.com']), $output);

                self::assertSame(ExitCode::Invalid, $result->exitCode);
                self::assertStringContainsString('name', $output->buffer);
            }

            #[Test]
            public function bothRegisteredEdgesRejectAnInvalidEmail(): void
            {
                $response = self::kernel()->handle(new ServerRequest(
                    'POST',
                    '/subscriptions',
                    ['Content-Type' => 'application/json'],
                    Stream::fromString('{"email":"not-an-email","name":"Ana"}'),
                ));
                self::assertSame(422, $response->getStatusCode());
                self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));

                $output = new BufferedOutput();
                $result = self::subscriptionConsole()->run('subscribe', new ArrayInput(['email' => 'not-an-email', 'name' => 'Ana']), $output);

                self::assertNotSame(ExitCode::Success, $result->exitCode);
                self::assertStringContainsString('email', $output->buffer);
            }

            #[Test]
            public function reportsMissingAndWrongTypeFieldsIndividually(): void
            {
                $kernel = self::kernel();
                foreach ([
                    ['{"email":"ana@example.com"}', 'The name is required.'],
                    ['{"email":"ana@example.com","name":1}', 'The name must be text.'],
                    ['{"email":1,"name":"Ana"}', 'The email must be text.'],
                ] as [$body, $message]) {
                    $response = $kernel->handle(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString($body)));
                    self::assertSame(422, $response->getStatusCode());
                    self::assertStringContainsString($message, (string) $response->getBody());
                }
            }

            #[Test]
            public function appliesTheMaximumNameLengthInclusively(): void
            {
                $kernel = self::kernel();
                foreach ([255 => 200, 256 => 422] as $length => $status) {
                    $body = json_encode(['email' => 'ana@example.com', 'name' => str_repeat('A', $length)], JSON_THROW_ON_ERROR);
                    $response = $kernel->handle(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString($body)));

                    self::assertSame($status, $response->getStatusCode());
                }
            }

            private static function subscriptionConsole(): ConsoleApplication
            {
                /** @var array{container: Container} $services */
                $services = require \dirname(__DIR__) . '/config/container.php';
                /** @var list<class-string> $commands */
                $commands = require \dirname(__DIR__) . '/config/commands.php';
                $console = ConsoleServiceProvider::buildApplication();

                foreach ($commands as $command) {
                    $entry = $services['container']->get($command);
                    self::assertInstanceOf(Command::class, $entry);
                    $console->add($entry);
                }

                return $console;
            }

        PHP;

    private const string CONSOLE_ENTRY = <<<'PHP'
        #!/usr/bin/env php
        <?php

        declare(strict_types=1);

        use KaririCode\Configurator\Configuration;
        use KaririCode\Console\Attribute\AsCommand;
        use KaririCode\Console\Contract\Command;
        use KaririCode\Console\Core\Input\ArgvInput;
        use KaririCode\Console\Core\Output\ConsoleOutput;
        use KaririCode\Console\Provider\ConsoleServiceProvider;
        use KaririCode\Console\ValueObject\CommandDescriptor;
        use KaririCode\DependencyInjection\Core\Container;

        require dirname(__DIR__) . '/vendor/autoload.php';

        /** @var array{container: Container, settings: Configuration, commands: list<string>, middleware: list<string>} $services */
        $services = require dirname(__DIR__) . '/config/container.php';
        /** @var list<Command|class-string> $commands */
        $commands = require dirname(__DIR__) . '/config/commands.php';
        $application = ConsoleServiceProvider::buildApplication(name: $services['settings']->getString('app.name'), version: '0.1.0');

        // The commands of the application, then those of the packages that kcli add
        // installed (config/packages/). One that says its name in #[AsCommand] is built
        // when it runs, so a command whose server is away does not stop the others.
        foreach ([...$commands, ...$services['commands']] as $entry) {
            $build = static function () use ($entry, $services): Command {
                $command = is_string($entry) ? $services['container']->get($entry) : $entry;
                assert($command instanceof Command, get_debug_type($command) . ' is not a console command.');

                return $command;
            };
            $declared = is_string($entry) && class_exists($entry) ? new ReflectionClass($entry)->getAttributes(AsCommand::class) : [];

            if (! is_string($entry) || $declared === []) {
                $application->add($build());

                continue;
            }

            $command = $declared[0]->newInstance();
            $application->registry->register(new CommandDescriptor(
                name: $command->name,
                description: $command->description,
                className: $entry,
                aliases: $command->aliases,
                hidden: $command->hidden,
                factory: $build,
            ));
        }

        exit($application->dispatch(new ArgvInput(), new ConsoleOutput()));

        PHP;

    private const string CONTAINER = <<<'PHP'
        <?php

        declare(strict_types=1);

        {{subscribe-provider-import}}use KaririCode\Configurator\Configuration;
        use KaririCode\Configurator\ConfigurationBuilder;
        use KaririCode\Configurator\Core\Environment\CompositeEnvironmentResolver;
        use KaririCode\Configurator\Core\Environment\SystemEnvironmentResolver;
        use KaririCode\Configurator\Core\Processor\TypeCastProcessor;
        use KaririCode\Contract\DI\ServiceProvider;
        use KaririCode\Contract\Environment\EnvironmentResolver;
        use KaririCode\Contract\Inspection\PropertyChangeApplier;
        use KaririCode\Contract\Inspection\PropertyInspector;
        use KaririCode\DependencyInjection\Integration\Console\CompileContainerCommand;
        use KaririCode\DependencyInjection\Integration\DiscoveredContainer;
        use KaririCode\Dotenv\Dotenv;
        use KaririCode\Dotenv\Enum\LoadMode;
        use KaririCode\Dotenv\Integration\DotenvEnvironmentResolver;
        use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
        use KaririCode\Framework\Core\Application\Application;
        use KaririCode\Framework\Core\Discovery\PackageManifest;
        use KaririCode\Framework\Enum\Environment;
        use KaririCode\Framework\Exception\ManifestUnwritableException;
        use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
        use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;

        // The services of the application: the environment and the settings, then one
        // file per package in config/packages/ (kcli add writes it, kcli remove
        // deletes it), each returning its providers, commands and HTTP middleware,
        // then the classes of src/ with #[Singleton], #[Scoped] or #[Transient], and
        // the providers that the installed packages declare in their composer.json.
        // It runs in a function, so its variables are not those of who requires it.
        return (static function (string $root): array {
            // A variable comes from the process, then from .env, then from the default
            // of whoever reads it. What .env holds stays in $dotenv, out of $_ENV and
            // $_SERVER, so a second boot in this process reads the file again.
            $environment = new SystemEnvironmentResolver();

            if (is_file($root . '/.env')) {
                $dotenv = new Dotenv($root, new DotenvConfiguration(loadMode: LoadMode::SkipExisting, populateEnv: false, populateServer: false));
                $dotenv->load();
                $environment = new CompositeEnvironmentResolver($environment, new DotenvEnvironmentResolver($dotenv));
            }
            $stage = Environment::fromResolver($environment);

            // Every setting of config/settings/, read once and sealed. One that is missing,
            // or is not of its type, stops the boot here, before any provider.
            $settings = ConfigurationBuilder::create()
                ->withEnvironment($stage->value)
                ->withEnvInterpolation($environment)
                ->withValueProcessor(new TypeCastProcessor())
                ->withSchema(['app.name' => 'string'])
                ->withDirectory($root . '/config/settings')
                ->build();

            $providers = [{{subscribe-provider}}];
            $commands = [CompileContainerCommand::class];
            $middleware = [];
            $packages = glob(__DIR__ . '/packages/*.php');

            foreach ($packages === false ? [] : $packages as $file) {
                if (! is_file($file)) {
                    continue;
                }

                /** @var Closure(EnvironmentResolver, Configuration): array{providers?: list<ServiceProvider>, commands?: list<string>, middleware?: list<string>} $package */
                $package = require $file;
                $declared = $package($environment, $settings);
                array_push($providers, ...$declared['providers'] ?? []);
                array_push($commands, ...$declared['commands'] ?? []);
                array_push($middleware, ...$declared['middleware'] ?? []);
            }

            // "php bin/console container:compile" writes the classes to this file on
            // deployment; without the file, src/ is scanned on every boot.
            $container = new DiscoveredContainer(directories: [$root . '/src'], file: $root . '/var/cache/container.php')->load();
            $container->instance(Configuration::class, $settings);
            $container->bind(abstract: PropertyInspector::class, concrete: ReflectionPropertyInspector::class, singleton: true);
            $container->bind(abstract: PropertyChangeApplier::class, concrete: ReflectionChangeApplier::class, singleton: true);

            // The providers that the installed packages declare, kept in var/ until Composer
            // installs again. Where var/ is read only, Composer's own file is read each time.
            try {
                $manifest = PackageManifest::cached($root, $root . '/var/packages.json');
            } catch (ManifestUnwritableException) {
                $manifest = PackageManifest::fromComposer($root);
            }

            Application::create(
                basePath: $root,
                environment: $stage,
                container: $container,
                providers: $manifest->providers(...$providers),
            )->boot();

            return ['container' => $container, 'settings' => $settings, 'commands' => $commands, 'middleware' => $middleware];
        })(dirname(__DIR__));

        PHP;

    private const string SETTINGS = <<<'PHP'
        <?php

        declare(strict_types=1);

        // The settings of the application. ${NAME:default} is the variable NAME, or
        // the default when nothing sets it; ${NAME} alone must be set. int:, float:,
        // bool: and csv: give the type. app.staging.php, beside this file, changes them
        // in staging only, and so on for each environment.
        return [
            'app' => [
                'name' => '${APP_NAME:{{name}}}',
            ],
        ];

        PHP;

    private const string ROUTES = <<<'PHP'
        <?php

        declare(strict_types=1);

        {{handler-import}}
        use KaririCode\Http\Core\Message\Response;
        use KaririCode\Http\Core\Message\Stream;
        use KaririCode\Router\Core\RouteRegistry;

        // One line per HTTP edge. kcli make:flow <Name> --http=POST:/path writes
        // the edge; add its line here.
        return new RouteRegistry()
            ->get('/health', static fn (): Response => new Response(headers: ['Content-Type' => 'application/json'], body: Stream::fromString('{"status":"ok"}')))
            {{resource-route}};

        PHP;

    private const string COMMANDS = <<<'PHP'
        <?php

        declare(strict_types=1);

        use App\Flow\Subscribe\SubscribeConsole;

        // One line per console edge. kcli make:flow <Name> --console=name writes
        // the edge; add its line here.
        return [
            {{subscribe-command}},
        ];

        PHP;

    private const string PHPUNIT = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                 xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
                 bootstrap="vendor/autoload.php"
                 cacheDirectory=".phpunit.cache"
                 colors="true"
                 failOnRisky="true"
                 failOnWarning="true"
                 failOnNotice="true"
                 failOnDeprecation="true">
            <testsuites>
                <testsuite name="application">
                    <directory>tests</directory>
                </testsuite>
            </testsuites>
            <source>
                <include>
                    <directory>src</directory>
                </include>
            </source>
        </phpunit>

        XML;

    private const string DEVKIT = <<<'PHP'
        <?php

        declare(strict_types=1);

        return [
            'root_configs' => true,
            'psalm_level' => 1,
            'source_dirs' => ['src', 'tests'],
            'tools' => [
                'phpunit' => '11.5.56',
                'phpstan' => '2.3.7',
                'psalm' => '6.19.1',
                'php-cs-fixer' => '3.95.27',
                'infection/infection' => '0.35.5',
            ],
        ];

        PHP;

    private const string INFECTION = <<<'JSON'
        {
            "$schema": ".kcode/vendor/infection/infection/resources/schema.json",
            "phpUnit": {
                "customPath": ".kcode/vendor/bin/phpunit"
            },
            "source": {
                "directories": ["src"]
            },
            "tmpDir": ".kcode/build/infection",
            "minMsi": 80,
            "minCoveredMsi": 80
        }

        JSON;

    private const string ENVIRONMENT_README = <<<'MD'
        ## Settings

        `config/settings/app.php` holds the settings of the application, each with
        the variable that changes it, its default and its type:

        ```php
        return [
            'app' => ['name' => '${APP_NAME:{{name}}}'],
            'shop' => [
                'page_size' => 'int:${SHOP_PAGE_SIZE:20}',
                'api_key' => '${SHOP_API_KEY}', // no default: it must be set
            ],
        ];
        ```

        They are read once, when the application boots, and nothing changes them
        afterwards. A value that is missing, or is not of its type, stops the boot.
        `withSchema()` in `config/container.php` lists the ones that must be there.
        A service takes them in its constructor, and so does a file of
        `config/packages/`, after the environment. This standalone example builds
        a sealed configuration with a supplied value and injects it into a service:

        ```php
        use KaririCode\Configurator\Configuration;
        use KaririCode\Configurator\ConfigurationBuilder;

        $settings = ConfigurationBuilder::create()
            ->withOverrides(['shop' => ['page_size' => 20]])
            ->withSchema(['shop.page_size' => 'int'])
            ->build();

        $pagination = new readonly class ($settings) {
            public int $pageSize;

            public function __construct(Configuration $settings)
            {
                $this->pageSize = $settings->getInt('shop.page_size');
            }
        };

        assert($pagination->pageSize === 20);
        ```

        ## Environment

        A variable comes from the process, then from `.env`, then from the default
        that a setting or a file of `config/packages/` gives. On a server, set it in
        the process; `.env` is for development, and Git ignores it.

        ```bash
        cp .env.example .env
        php bin/console list                     # APP_ENV of .env
        APP_ENV=production php bin/console list  # of the process, whatever .env says
        ```

        Without `APP_ENV` the application runs in production. A value that is not
        `local`, `testing`, `staging` or `production` stops the boot. The values of
        `.env` do not reach `$_ENV` or `getenv()`: read them through a setting.
        MD;

    private const string MUTATION_README = <<<'MD'
        ## Mutation testing

        With PCOV or Xdebug enabled for CLI PHP, use the locked DevKit
        toolchain to mutate the application code in `src/`:

        ```bash
        kcode --no-docker init
        kcode --no-docker run infection --with-uncovered --threads=1 --no-progress
        ```

        The generated `infection.json.dist` requires 80% for both MSI and
        covered-code MSI. If either score falls short, strengthen the tests
        for the behavior that escaped. Generating this configuration does
        not mean the generated project's mutation gate has passed.
        MD;

    private const string PHPSTAN = <<<'NEON'
        parameters:
            level: max
            paths:
                - src
                - tests
            tmpDir: .kcode/build/.phpstan

        NEON;

    private const string PSALM = <<<'XML'
        <?xml version="1.0"?>
        <psalm errorLevel="1"
               resolveFromConfigFile="true"
               findUnusedCode="false"
               cacheDirectory=".kcode/build/psalm"
               xmlns="https://getpsalm.org/schema/config">
            <projectFiles>
                <directory name="src"/>
                <directory name="tests"/>
            </projectFiles>
        </psalm>

        XML;

    private const string CODING_STYLE = <<<'PHP'
        <?php

        declare(strict_types=1);

        $finder = PhpCsFixer\Finder::create()->in([__DIR__ . '/src', __DIR__ . '/tests']);

        return (new PhpCsFixer\Config())
            ->setRules(['@PER-CS3x0' => true])
            ->setFinder($finder);

        PHP;

    private const string README = <<<'MD'
        # {{name}}

        A KaririCode application. Its first flow, `Subscribe`, takes an email and
        a name, trims them, validates them and returns them; the HTTP route and the
        console command both run it.

        ## Run

        ```bash
        composer install
        kcli serve
        ```

        In another terminal:

        ```bash
        curl -i http://127.0.0.1:8000/health
        # 200 {"status":"ok"}

        curl -i -X POST http://127.0.0.1:8000/subscriptions \
          -H 'Content-Type: application/json' \
          -d '{"email": "  maria@example.com ", "name": "Maria"}'
        # 200 {"email":"maria@example.com","name":"Maria"}

        curl -i -X POST http://127.0.0.1:8000/subscriptions \
          -H 'Content-Type: application/json' \
          -d '{"email": "not an email", "name": "Maria"}'
        # 422 application/problem+json, one entry per invalid field

        php bin/console subscribe maria@example.com Maria
        ```

        ## Services

        A class of `src/` with `#[Singleton]`, `#[Scoped]` or `#[Transient]`
        (`KaririCode\DependencyInjection\Attribute`) is a service, and its
        constructor receives the others. On deployment, compile them:

        ```bash
        php bin/console container:compile
        ```

        It writes `var/cache/container.php` and fails when a service needs
        something that nothing provides. Delete the file to go back to
        scanning `src/` on every boot, which development needs. The same boot
        leaves `var/packages.json`, the providers of the installed packages,
        which is written again when Composer installs.

        ## Test

        ```bash
        composer test
        ```

        For the same four quality checks as the generator matrix, install
        [KaririCode DevKit](https://github.com/KaririCode-PHP/devkit) and run:

        ```bash
        kcode --no-docker init
        kcode --no-docker quality
        ```

        PHPStan runs at its maximum level and Psalm at level 1, on both
        application source and tests. The HTTP smoke test exercises the boot
        files separately. DevKit keeps its toolchain in the ignored `.kcode/`
        directory. Commit `devkit.lock` with the root tool configurations so the
        same check uses the same versions on another machine. The scaffold does
        not attest to ARFA or ASVS compliance.

        ## Where things are

        | Path | What it holds |
        |---|---|
        | `src/Flow/Subscribe/SubscribeFlow.php` | The business stage; the rule goes in `handle()` |
        | `src/Flow/Subscribe/SubscribeInput.php` | The input and its sanitizer and validator attributes |
        | `src/Flow/Subscribe/SubscribeFlowProvider.php` | Composition of the preparation, business stage and edges |
        | `src/Flow/Subscribe/SubscribeHttp.php` | The HTTP edge: JSON in, JSON or Problem Details out |
        | `src/Flow/Subscribe/SubscribeConsole.php` | The console edge |
        | `config/routes.php`, `config/commands.php` | Which edges the application serves |
        | `config/http.php` | The HTTP pipeline: Problem Details, the middleware of the packages, then the router |
        | `public/index.php`, `bin/console` | The HTTP and console entries |
        | `config/settings/` | The settings, with their variables, defaults and types |
        | `config/container.php`, `config/packages/` | The services: the environment and the settings, then one file per package that kcli add installed |
        | `tests/Flow/SubscribeFlowTest.php` | The flow and both edges, on the real packages |
        | `tests/ApplicationTest.php` | The whole HTTP pipeline: health check and 404 |

        ## Add a package

        ```bash
        kcli add orm
        kcli make:migration "Create the users table"
        kcli migrate --dry-run
        kcli migrate
        ```

        `kcli add` installs the package with Composer and applies its recipe: here
        `config/packages/orm.php`, the `database/migrations` and `var` directories,
        and the database variables in `.env.example`. `kariricode.lock` records
        what it wrote; `kcli remove orm` takes it back out.

        ## Add a resource

        ```bash
        kcli add rest-api
        kcli make:resource Book --fields=title:string,price:int
        ```

        Then add the five lines that `kcli make:resource` prints to
        `config/routes.php`: `/books` lists and adds, `/books/{id}` shows,
        updates and removes, in HAL, JSON:API or JSON, with ETags and pages.

        ## Add a flow

        ```bash
        kcli make:flow PlaceOrder --fields=sku:string,quantity:int --http=POST:/orders --console=orders:place
        ```

        Then add `->post('/orders', PlaceOrderHttp::class)` to `config/routes.php`
        and `PlaceOrderConsole::class` to `config/commands.php`. Add `new PlaceOrderFlowProvider()` to `$providers` in `config/container.php`, and import each class in its config file.

        MD;

    private const array REQUIRE = [
        'php'                             => '^8.4',
        'kariricode/class-discovery'      => '^3.2',
        'kariricode/configurator'         => '^7.1',
        'kariricode/console'              => '^7.1',
        'kariricode/dependency-injection' => '^5.4',
        'kariricode/dotenv'               => '^5.2',
        'kariricode/framework'            => '^6.6',
        'kariricode/http'                 => '^6.3',
        'kariricode/property-inspector'   => '^4.1',
        'kariricode/router'               => '^6.1',
        'kariricode/sanitizer'            => '^3.3',
        'kariricode/validator'            => '^5.1',
    ];

    public function __construct(
        private Generator $flows,
    ) {}

    /** @return list<GeneratedFile> */
    public function generate(string $directory, string $package, ProjectPreset $preset = ProjectPreset::Minimal): array
    {
        $name     = substr($package, (int) strpos($package, '/') + 1);
        $api      = $preset === ProjectPreset::Api;
        $starter  = $api ? ApiStarter::files($directory) : $this->subscribe($directory);
        $readme   = $api ? ApiStarter::README : self::README;
        $provided = !$api && array_any($starter, static fn(GeneratedFile $file): bool => str_ends_with($file->path, 'SubscribeFlowProvider.php'));

        return [
            new GeneratedFile(path: self::path($directory, 'composer.json'), content: self::composer($package, $preset), label: 'Composer manifest'),
            new GeneratedFile(path: self::path($directory, 'public/index.php'), content: self::HTTP_ENTRY, label: 'HTTP entry'),
            new GeneratedFile(path: self::path($directory, 'bin/console'), content: self::CONSOLE_ENTRY, label: 'Console entry'),
            new GeneratedFile(path: self::path($directory, 'config/container.php'), content: self::container($provided), label: 'Container'),
            new GeneratedFile(path: self::path($directory, 'config/settings/app.php'), content: str_replace('{{name}}', $name, self::SETTINGS), label: 'Settings'),
            new GeneratedFile(path: self::path($directory, 'config/packages/.gitkeep'), content: '', label: 'Package files'),
            new GeneratedFile(path: self::path($directory, 'var/.gitkeep'), content: '', label: 'Files of the application'),
            new GeneratedFile(path: self::path($directory, 'config/http.php'), content: self::HTTP_KERNEL, label: 'HTTP kernel'),
            new GeneratedFile(path: self::path($directory, 'config/routes.php'), content: self::routes($preset), label: 'Routes'),
            new GeneratedFile(path: self::path($directory, 'config/commands.php'), content: $api ? "<?php\n\ndeclare(strict_types=1);\n\nreturn [];\n" : self::commands($provided), label: 'Commands'),
            ...$starter,
            new GeneratedFile(path: self::path($directory, 'tests/ApplicationTest.php'), content: self::applicationTest($provided), label: 'Application test'),
            ...ProjectSecurityTemplates::files($directory),
            new GeneratedFile(path: self::path($directory, 'phpunit.xml.dist'), content: self::PHPUNIT, label: 'PHPUnit configuration'),
            new GeneratedFile(path: self::path($directory, 'devkit.php'), content: self::DEVKIT, label: 'DevKit configuration'),
            new GeneratedFile(path: self::path($directory, 'devkit.lock'), content: self::toolchainLock(), label: 'DevKit toolchain lock'),
            new GeneratedFile(path: self::path($directory, 'infection.json.dist'), content: self::INFECTION, label: 'Mutation configuration'),
            new GeneratedFile(path: self::path($directory, 'phpstan.neon.dist'), content: self::PHPSTAN, label: 'PHPStan maximum-level configuration'),
            new GeneratedFile(path: self::path($directory, 'psalm.xml'), content: self::PSALM, label: 'Psalm level-one configuration'),
            new GeneratedFile(path: self::path($directory, '.php-cs-fixer.dist.php'), content: self::CODING_STYLE, label: 'PER coding style configuration'),
            new GeneratedFile(path: self::path($directory, '.env.example'), content: "# Copy to .env to change these; kcli add documents the variables of each package here.\nAPP_ENV=local\n", label: 'Environment example'),
            new GeneratedFile(path: self::path($directory, '.gitignore'), content: "/vendor/\n/.env\n/.env.*\n!/.env.example\n/var/*\n!/var/.gitkeep\n/.kcode/\n/.phpunit.cache/\n/.php-cs-fixer.cache\n", label: 'Git ignore list'),
            new GeneratedFile(path: self::path($directory, 'README.md'), content: str_replace('{{name}}', $name, rtrim($readme) . "\n\n" . self::ENVIRONMENT_README . "\n\n" . self::MUTATION_README . "\n\n" . ProjectSecurityTemplates::README), label: 'Read me'),
        ];
    }

    private static function toolchainLock(): string
    {
        $lock = @file_get_contents(__DIR__ . '/../../../resources/scaffold/devkit.lock');

        if ($lock === false || $lock === '') {
            throw ScaffoldToolchainUnavailableException::bundledLockUnavailable();
        }

        return $lock;
    }

    /** @return list<GeneratedFile> */
    private function subscribe(string $directory): array
    {
        return $this->flows->generate(new GeneratorContext(
            className: 'Subscribe',
            namespace: 'App\\Flow',
            target: GeneratorTarget::Flow,
            outputPath: self::path($directory, 'src/Flow'),
            fields: (new FieldInferenceEngine())->parseAll('email:email,name:string'),
            mapInput: false,
            options: ['http' => 'POST:/subscriptions', 'console' => 'subscribe', 'tests' => self::path($directory, 'tests/Flow'), 'tests-namespace' => 'App\\Tests\\Flow'],
        ));

    }

    private static function container(bool $provided): string
    {
        return strtr(self::CONTAINER, [
            '{{subscribe-provider-import}}' => $provided ? "use App\\Flow\\Subscribe\\SubscribeFlowProvider;\n" : '',
            '{{subscribe-provider}}'        => $provided ? 'new SubscribeFlowProvider()' : '',
        ]);
    }

    private static function applicationTest(bool $provided): string
    {
        return strtr(self::APPLICATION_TEST, [
            '{{class}}'                        => 'ApplicationTest',
            '{{subscription-console-imports}}' => $provided ? self::SUBSCRIPTION_CONSOLE_IMPORTS . "\n" : '',
            '{{subscription-test-import}}'     => $provided ? "use KaririCode\\Http\\Core\\Message\\Stream;\n" : '',
            '{{subscription-test}}'            => $provided ? self::SUBSCRIPTION_TEST . "\n\n" : '',
        ]);
    }

    private static function commands(bool $provided): string
    {
        return str_replace('{{subscribe-command}}', $provided ? 'SubscribeConsole::class' : 'SubscribeConsole::create()', self::COMMANDS);
    }

    private static function routes(ProjectPreset $preset): string
    {
        return match ($preset) {
            ProjectPreset::Api => strtr(self::ROUTES, [
                '{{handler-import}}' => 'use App\Resource\BookCatalog;',
                '{{resource-route}}' => "->get('/books', BookCatalog::class, 'books.list')",
            ]),
            ProjectPreset::Minimal => strtr(self::ROUTES, [
                '{{handler-import}}' => 'use App\Flow\Subscribe\SubscribeHttp;',
                '{{resource-route}}' => "->post('/subscriptions', SubscribeHttp::class)",
            ]),
        };
    }

    private static function composer(string $package, ProjectPreset $preset): string
    {
        $require = self::REQUIRE + $preset->requirements();
        if ($preset !== ProjectPreset::Minimal) {
            uksort($require, static fn(string $a, string $b): int => [$a !== 'php', $a] <=> [$b !== 'php', $b]);
        }
        $manifest = [
            'name'         => $package,
            'description'  => 'A KaririCode application',
            'type'         => 'project',
            'license'      => 'proprietary',
            'require'      => $require,
            'require-dev'  => ['phpunit/phpunit' => '^11.5'],
            'autoload'     => ['psr-4' => ['App\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['App\\Tests\\' => 'tests/']],
            'scripts'      => [
                'serve'    => ['Composer\\Config::disableProcessTimeout', '@php -S 127.0.0.1:8000 -t public'],
                'test'     => 'phpunit',
                'security' => '@php bin/security-check',
            ],
            'config'            => ['sort-packages' => true],
            'minimum-stability' => 'stable',
            'prefer-stable'     => true,
        ];

        return json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    private static function path(string $directory, string $relative): string
    {
        return rtrim($directory, '/\\') . \DIRECTORY_SEPARATOR . str_replace('/', \DIRECTORY_SEPARATOR, $relative);
    }
}
