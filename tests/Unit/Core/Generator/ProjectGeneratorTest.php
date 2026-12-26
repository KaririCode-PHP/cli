<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Contract\Generator;
use KaririCode\Cli\Core\Generator\FlowGenerator;
use KaririCode\Cli\Core\Generator\ProjectGenerator;
use KaririCode\Cli\Enum\ProjectPreset;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\GeneratorContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectGenerator::class)]
final class ProjectGeneratorTest extends TestCase
{
    #[Test]
    public function writesTheEntriesTheListsAndAFirstFlow(): void
    {
        $files = (new ProjectGenerator(new FlowGenerator()))->generate('/srv/hello-api', 'app/hello-api');
        $paths = array_map(static fn(GeneratedFile $file): string => str_replace(['\\', '/srv/hello-api/'], ['/', ''], $file->path), $files);

        self::assertSame([
            'composer.json', 'public/index.php', 'bin/console', 'config/container.php', 'config/settings/app.php', 'config/packages/.gitkeep', 'var/.gitkeep', 'config/http.php', 'config/routes.php', 'config/commands.php',
            'src/Flow/Subscribe/SubscribeInput.php', 'src/Flow/Subscribe/SubscribeFlow.php', 'src/Flow/Subscribe/SubscribeFlowProvider.php', 'src/Flow/Subscribe/SubscribeHttp.php',
            'src/Flow/Subscribe/SubscribeConsole.php', 'tests/Flow/SubscribeFlowTest.php', 'tests/ApplicationTest.php', 'bin/security-check', 'SECURITY.md',
            'security/owner.env.example', 'security/providers.example.json', 'security/policy.example.json', 'tests/SecurityBoundaryTest.php', 'phpunit.xml.dist', 'devkit.php', 'devkit.lock', 'infection.json.dist', 'phpstan.neon.dist', 'psalm.xml', '.php-cs-fixer.dist.php', '.env.example', '.gitignore', 'README.md',
        ], $paths);

        foreach ($files as $file) {
            if (str_ends_with($file->path, '.php') || str_ends_with($file->path, 'console') || str_ends_with($file->path, 'security-check')) {
                \PhpToken::tokenize($file->content, TOKEN_PARSE);
            }

            if ($file->label === 'Owner policy example') {
                self::assertSame('{"minimum_blocking_severity":"medium","schema_version":"1.0"}', $file->content);
            } elseif ($file->content !== '') {
                self::assertStringEndsWith("\n", $file->content, $file->path);
            }
        }
    }

    #[Test]
    public function aCustomFlowWithoutAProviderKeepsItsLegacyWiring(): void
    {
        $legacy = new class implements Generator {
            public string $type {
                get => 'Flow';
            }

            /** @return list<GeneratedFile> */
            public function generate(GeneratorContext $context): array
            {
                return array_values(array_filter(
                    (new FlowGenerator())->generate($context),
                    static fn(GeneratedFile $file): bool => $file->label !== 'Flow provider',
                ));
            }
        };

        $files   = (new ProjectGenerator($legacy))->generate('/srv/hello-api', 'app/hello-api');
        $byLabel = array_column($files, 'content', 'label');
        self::assertStringNotContainsString('SubscribeFlowProvider', $byLabel['Container']);
        self::assertStringContainsString('SubscribeConsole::create()', $byLabel['Commands']);
    }

    #[Test]
    public function theContainerFindsTheServicesOfTheApplicationOrReadsThemCompiled(): void
    {
        foreach (ProjectPreset::cases() as $preset) {
            $files     = (new ProjectGenerator(new FlowGenerator()))->generate(directory: '/srv/hello-api', package: 'app/hello-api', preset: $preset);
            $content   = array_column(array_map(static fn(GeneratedFile $file): array => [$file->label, $file->content], $files), 1, 0);
            $container = $content['Container'];

            self::assertStringContainsString("new DiscoveredContainer(directories: [\$root . '/src'], file: \$root . '/var/cache/container.php')->load()", $container);
            self::assertStringContainsString('$commands = [CompileContainerCommand::class];', $container);
            self::assertStringNotContainsString('new Container()', $container);
            self::assertStringContainsString('"kariricode/class-discovery": "^3.2"', $content['Composer manifest']);
            self::assertStringContainsString('"kariricode/dependency-injection": "^5.2"', $content['Composer manifest']);
        }
    }

    /** integration/generation/verify.php runs it with a command that cannot be built. */
    #[Test]
    public function aCommandThatSaysItsNameIsBuiltWhenItRuns(): void
    {
        foreach (ProjectPreset::cases() as $preset) {
            $files   = (new ProjectGenerator(new FlowGenerator()))->generate(directory: '/srv/hello-api', package: 'app/hello-api', preset: $preset);
            $console = array_column(array_map(static fn(GeneratedFile $file): array => [$file->label, $file->content], $files), 1, 0)['Console entry'];

            self::assertStringContainsString('getAttributes(AsCommand::class)', $console);
            self::assertStringContainsString('factory: $build,', $console);
            self::assertStringContainsString('$application->add($build());', $console);
        }
    }

    /** integration/generation/verify-environment.php boots it. */
    #[Test]
    public function aVariableOfTheProcessComesBeforeTheOneOfTheFile(): void
    {
        foreach (ProjectPreset::cases() as $preset) {
            $files   = (new ProjectGenerator(new FlowGenerator()))->generate(directory: '/srv/hello-api', package: 'app/hello-api', preset: $preset);
            $content = array_column(array_map(static fn(GeneratedFile $file): array => [$file->label, $file->content], $files), 1, 0);

            self::assertStringContainsString('$environment = new CompositeEnvironmentResolver($environment, new DotenvEnvironmentResolver($dotenv));', $content['Container']);
            self::assertStringContainsString('new DotenvConfiguration(loadMode: LoadMode::SkipExisting, populateEnv: false, populateServer: false)', $content['Container']);
            self::assertStringContainsString('"kariricode/configurator": "^7.0"', $content['Composer manifest']);
            self::assertStringContainsString('## Environment', $content['Read me']);
        }
    }

    /** integration/generation/verify-environment.php and verify-boot.php boot it. */
    #[Test]
    public function theSettingsAreReadOnceAndSealed(): void
    {
        foreach (ProjectPreset::cases() as $preset) {
            $files   = (new ProjectGenerator(new FlowGenerator()))->generate(directory: '/srv/hello-api', package: 'app/hello-api', preset: $preset);
            $content = array_column(array_map(static fn(GeneratedFile $file): array => [$file->label, $file->content], $files), 1, 0);

            self::assertStringContainsString("'name' => '\${APP_NAME:hello-api}',", $content['Settings']);
            self::assertStringContainsString("->withSchema(['app.name' => 'string'])", $content['Container']);
            self::assertStringContainsString('$declared = $package($environment, $settings);', $content['Container']);
            self::assertStringContainsString('$container->instance(Configuration::class, $settings);', $content['Container']);
            self::assertStringNotContainsString('sealed(false)', $content['Container']);
            self::assertStringContainsString('## Settings', $content['Read me']);
        }
    }

    #[Test]
    public function generatedCoreFilesMatchTheReviewedPresetSnapshots(): void
    {
        $snapshots = \dirname(__DIR__, 4) . '/integration/generation';
        foreach (ProjectPreset::cases() as $preset) {
            $name      = ProjectPreset::Api === $preset ? 'catalog' : 'app';
            $directory = '/srv/' . $name;
            $files     = (new ProjectGenerator(new FlowGenerator()))->generate(directory: $directory, package: 'app/' . $name, preset: $preset);
            $actual    = [];
            foreach ($files as $file) {
                $relative          = substr(str_replace('\\', '/', $file->path), \strlen($directory) + 1);
                $actual[$relative] = hash('sha256', $file->content);
            }
            ksort($actual);

            $snapshot = $snapshots . '/' . (ProjectPreset::Api === $preset ? 'api' : 'minimal') . '.snapshot.json';
            $expected = json_decode((string) file_get_contents($snapshot), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($expected, $actual, $preset->name);
        }
    }

    #[Test]
    public function generatedReadmePhpExamplesAreStandalonePrograms(): void
    {
        foreach (ProjectPreset::cases() as $preset) {
            $files  = (new ProjectGenerator(new FlowGenerator()))->generate(directory: '/srv/hello-api', package: 'app/hello-api', preset: $preset);
            $readme = array_find($files, static fn(GeneratedFile $file): bool => $file->label === 'Read me');
            self::assertNotNull($readme);
            $count = preg_match_all('/^```php\R(.*?)^```$/ms', $readme->content, $matches);
            self::assertGreaterThan(0, $count);
            foreach ($matches[1] as $example) {
                self::assertNotEmpty(\PhpToken::tokenize("<?php\n" . $example, TOKEN_PARSE));
            }
        }
    }

    /** integration/generation/verify-boot.php requires both inside a function. */
    #[Test]
    public function theBootstrapKeepsItsVariables(): void
    {
        foreach (ProjectPreset::cases() as $preset) {
            $files   = (new ProjectGenerator(new FlowGenerator()))->generate(directory: '/srv/hello-api', package: 'app/hello-api', preset: $preset);
            $content = array_column(array_map(static fn(GeneratedFile $file): array => [$file->label, $file->content], $files), 1, 0);

            self::assertStringContainsString("\nreturn (static function (string \$root): array {\n", $content['Container']);
            self::assertStringEndsWith("\n})(dirname(__DIR__));\n", $content['Container']);
            self::assertStringContainsString("\nreturn (static function (): HttpKernel {\n", $content['HTTP kernel']);
            self::assertStringEndsWith("\n})();\n", $content['HTTP kernel']);
        }
    }

    /** Composer sorts the packages again on the first kcli add, and php goes first. */
    #[Test]
    public function theManifestIsInTheOrderOfComposer(): void
    {
        foreach (ProjectPreset::cases() as $preset) {
            $manifest = json_decode((new ProjectGenerator(new FlowGenerator()))->generate(directory: '/srv/hello-api', package: 'app/hello-api', preset: $preset)[0]->content, true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($manifest);
            self::assertIsArray($manifest['require']);
            $packages = array_keys($manifest['require']);
            self::assertSame('php', array_shift($packages));
            $sorted = $packages;
            sort($sorted);
            self::assertSame($sorted, $packages);
        }
    }

    #[Test]
    public function theBootReadsWhatComposerInstalledOnce(): void
    {
        foreach (ProjectPreset::cases() as $preset) {
            $files   = (new ProjectGenerator(new FlowGenerator()))->generate(directory: '/srv/hello-api', package: 'app/hello-api', preset: $preset);
            $content = array_column(array_map(static fn(GeneratedFile $file): array => [$file->label, $file->content], $files), 1, 0);

            self::assertStringContainsString("PackageManifest::cached(\$root, \$root . '/var/packages.json');", $content['Container']);
            self::assertStringContainsString('} catch (ManifestUnwritableException) {', $content['Container']);
        }
    }

    #[Test]
    public function theReadmeShowsTheRealTree(): void
    {
        $paths = array_map(static fn(GeneratedFile $file): string => str_replace('\\', '/', $file->path), (new ProjectGenerator(new FlowGenerator()))->generate('hello-api', 'app/hello-api'));
        $shown = str_replace("\r\n", "\n", (string) file_get_contents(\dirname(__DIR__, 4) . '/README.md'));

        self::assertStringContainsString("```text\nhello-api/\n" . self::drawn(array_map(static fn(string $path): string => substr($path, \strlen('hello-api/')), $paths)) . "```\n", $shown);
    }

    #[Test]
    public function theManifestNamesThePackageAndRequiresTheFramework(): void
    {
        [$composer, , $console] = (new ProjectGenerator(new FlowGenerator()))->generate('/srv/hello-api', 'app/hello-api');

        $manifest = json_decode($composer->content, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertSame('app/hello-api', $manifest['name']);
        self::assertIsArray($manifest['require']);
        self::assertSame('^6.4', $manifest['require']['kariricode/framework']);
        self::assertSame('^7.0', $manifest['require']['kariricode/console']);
        self::assertIsArray($manifest['scripts']);
        self::assertSame('@php bin/security-check', $manifest['scripts']['security']);
        self::assertArrayNotHasKey('extra', $manifest);
        self::assertIsArray($manifest['autoload']);
        self::assertSame(['App\\' => 'src/'], $manifest['autoload']['psr-4']);
        self::assertStringContainsString("buildApplication(name: \$services['settings']->getString('app.name')", $console->content);
    }
    #[Test]
    public function theDefaultProjectWiresBothSubscriptionEdges(): void
    {
        $files   = (new ProjectGenerator(new FlowGenerator()))->generate('/srv/hello-api/', 'app/hello-api');
        $byLabel = array_column($files, 'content', 'label');

        self::assertStringContainsString('use App\\Flow\\Subscribe\\SubscribeFlowProvider;', $byLabel['Container']);
        self::assertStringContainsString('new SubscribeFlowProvider()', $byLabel['Container']);
        self::assertStringContainsString('SubscribeConsole::class', $byLabel['Commands']);
        self::assertStringNotContainsString('SubscribeConsole::create()', $byLabel['Commands']);
        self::assertStringContainsString("->post('/subscriptions', SubscribeHttp::class)", $byLabel['Routes']);
        self::assertStringContainsString('use KaririCode\\Http\\Core\\Message\\Stream;', $byLabel['Application test']);
        self::assertStringContainsString('function subscriptionConsole()', $byLabel['Application test']);
        self::assertStringContainsString('hello-api', $byLabel['Read me']);
        self::assertStringNotContainsString('{{name}}', $byLabel['Read me']);
        self::assertSame('/srv/hello-api' . \DIRECTORY_SEPARATOR . 'composer.json', $files[0]->path);
    }

    /**
     * The directories, then the files, by name.
     *
     * @param list<string> $paths inside one directory
     */
    private static function drawn(array $paths, string $before = ''): string
    {
        $inside = [];

        foreach ($paths as $path) {
            $name            = strtok($path, '/') . (str_contains($path, '/') ? '/' : '');
            $inside[$name][] = substr($path, \strlen($name));
        }

        uksort($inside, static fn(string $a, string $b): int => [! str_ends_with($a, '/'), $a] <=> [! str_ends_with($b, '/'), $b]);
        $lines = '';

        foreach ($inside as $name => $rest) {
            $last = $name === array_key_last($inside);
            $lines .= $before . ($last ? '└── ' : '├── ') . $name . "\n" . (str_ends_with($name, '/') ? self::drawn($rest, $before . ($last ? '    ' : '│   ')) : '');
        }

        return $lines;
    }
}
