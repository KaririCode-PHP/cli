<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Integration\ProjectInspection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectInspection::class)]
final class ProjectInspectionTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kariri-inspect-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->directory, 0700));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    #[Test]
    public function declaredDoesNotEvaluateAdapter(): void
    {
        file_put_contents(
            $this->directory . '/kariri.inspect.php',
            '<?php touch(__DIR__ . "/booted"); throw new RuntimeException("not a declaration");',
        );
        $this->expectOutputString('{"ok":true,"mode":"declared","boot":"not-run","adapter":"kariri.inspect.php"}' . PHP_EOL);

        self::assertSame(0, ProjectInspection::dispatch($this->directory, ['inspect:container', '--declared']));
        self::assertFileDoesNotExist($this->directory . '/booted');
    }

    #[Test]
    public function missingAdapterIsNotSuccessfulInspection(): void
    {
        $this->expectOutputString('{"ok":false,"mode":"declared","boot":"not-run","adapter":"kariri.inspect.php"}' . PHP_EOL);

        self::assertSame(2, ProjectInspection::dispatch($this->directory, ['inspect:router', '--declared']));
    }

    #[Test]
    public function effectiveDispatchUsesTheRequestedProjectPort(): void
    {
        $this->writeAdapter();
        self::assertSame(0, ProjectInspection::dispatch($this->directory, ['inspect:container', '--format=plain']));
        self::assertSame('bindings', file_get_contents($this->directory . '/inspection'));
        self::assertSame(0, ProjectInspection::dispatch($this->directory, ['inspect:router', '--format=plain']));
        self::assertSame('routes', file_get_contents($this->directory . '/inspection'));
    }

    #[Test]
    public function cliReturnsTheProjectRouteAsJson(): void
    {
        $this->writeAdapter();
        [$status, $stdout, $stderr] = $this->runCli(['inspect:router', '--format=json']);
        self::assertSame(0, $status, $stderr);
        self::assertSame('', $stderr);
        self::assertSame([
            'component' => 'Router',
            'summary'   => ['total' => 1, 'GET' => 1, 'showing' => 1],
            'rows'      => [['method' => 'GET', 'path' => '/books', 'handler' => 'Books::list', 'name' => 'books.list']],
        ], json_decode($stdout, true, flags: JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function effectiveDispatchDistinguishesMissingInvalidAndUnsupportedAdapters(): void
    {
        $this->assertCliFailure(['inspect:router'], 2, 'No local inspection adapter. Choose an explicit trusted project root.');

        $path = $this->directory . '/kariri.inspect.php';
        file_put_contents($path, '<?php return new stdClass();');
        $this->assertCliFailure(['inspect:router'], 1, 'The project inspection adapter did not return bindings cleanly.');

        $this->writeAdapter('false');
        $this->assertCliFailure(['inspect:router'], 2, 'This project does not provide the requested inspection capability.');
        self::assertFileDoesNotExist($this->directory . '/inspection');

        $this->writeAdapter('true', 'new stdClass()');
        $this->assertCliFailure(['inspect:router'], 2, 'This project does not provide the requested inspection capability.');
        self::assertFileDoesNotExist($this->directory . '/inspection');
    }

    #[Test]
    public function outputFromTheAdapterCannotBePartOfTheInspectionResult(): void
    {
        $this->writeAdapter(prelude: "echo 'startup notice';");
        $this->assertCliFailure(['inspect:router', '--format=json'], 1, 'The project inspection adapter did not return bindings cleanly.');
        self::assertFileDoesNotExist($this->directory . '/inspection');
    }

    #[Test]
    public function declaredModeRejectsExtraFlagsWithoutLoadingTheAdapter(): void
    {
        file_put_contents($this->directory . '/kariri.inspect.php', '<?php throw new RuntimeException("unexpected boot");');
        $this->assertCliFailure(['inspect:container', '--declared', '--format=json'], 2, 'Use --declared by itself after the inspection command.');
    }

    /** @param list<string> $tokens */
    private function assertCliFailure(array $tokens, int $code, string $message): void
    {
        [$status, $stdout, $stderr] = $this->runCli($tokens);
        self::assertSame($code, $status);
        self::assertSame('', $stdout);
        self::assertSame($message . PHP_EOL, rtrim($stderr, "\r\n") . PHP_EOL);
    }

    /**
     * @param list<string> $tokens
     * @return array{int, string, string}
     */
    private function runCli(array $tokens): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 4) . '/bin/kcli', '--project=' . $this->directory, ...$tokens],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            $this->directory,
            options: ['bypass_shell' => true],
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    private function writeAdapter(string $has = 'true', string $value = '$this', string $prelude = ''): void
    {
        $fixture = <<<'FIXTURE'
            <?php
            use KaririCode\Cli\Contract\BindingSource;
            use KaririCode\Cli\Contract\RouteSource;
            use KaririCode\Cli\ValueObject\BindingEntry;
            use KaririCode\Cli\ValueObject\RouteEntry;
            use KaririCode\Contract\DI\BindableContainer;

            %prelude%
            return new class implements BindableContainer, BindingSource, RouteSource {
                public function has(string $id): bool { return %has%; }
                public function get(string $id): mixed { return %value%; }
                public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void {}
                public function instance(string $abstract, mixed $value): void {}

                public function bindings(): iterable
                {
                    file_put_contents(__DIR__ . '/inspection', 'bindings');
                    yield new BindingEntry('App\Catalog', 'App\BookCatalog');
                }

                public function routes(): iterable
                {
                    file_put_contents(__DIR__ . '/inspection', 'routes');
                    yield new RouteEntry(method: 'GET', path: '/books', handler: 'Books::list', name: 'books.list');
                }
            };
            FIXTURE;
        file_put_contents($this->directory . '/kariri.inspect.php', strtr($fixture, [
            '%prelude%' => $prelude,
            '%has%'     => $has,
            '%value%'   => $value,
        ]));
    }
}
