<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Make\MakeCommandCommand;
use KaririCode\Cli\Core\Command\Make\MakeDpoCommand;
use KaririCode\Cli\Core\Command\Make\MakeGrammarCommand;
use KaririCode\Cli\Core\Command\Make\MakeRepositoryCommand;
use KaririCode\Cli\Core\Command\Make\MakeResourceCommand;
use KaririCode\Cli\Core\Command\Make\MakeServiceCommand;
use KaririCode\Cli\Core\Command\Make\MakeValueObjectCommand;
use KaririCode\Cli\Core\Command\Make\MakeVisitorCommand;
use KaririCode\Cli\Core\Generator\RepositoryGenerator;
use KaririCode\Cli\Core\Generator\ResourceGenerator;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Console\Core\Application;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MakeCommandCommand::class)]
#[CoversClass(MakeDpoCommand::class)]
#[CoversClass(MakeGrammarCommand::class)]
#[CoversClass(MakeRepositoryCommand::class)]
#[CoversClass(MakeResourceCommand::class)]
#[CoversClass(MakeServiceCommand::class)]
#[CoversClass(MakeValueObjectCommand::class)]
#[CoversClass(MakeVisitorCommand::class)]
#[CoversClass(RepositoryGenerator::class)]
#[CoversClass(ResourceGenerator::class)]
final class ScaffoldCommandsTest extends TestCase
{
    private string $dir;

    private Application $application;

    private RecordingOutput $output;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/kcli-scaffolds-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->application = CliServiceProvider::buildApplication();
    }

    protected function tearDown(): void
    {
        foreach ($this->entries() as $path) {
            $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }
        rmdir($this->dir);
    }

    /** @return iterable<string, array{string, string, array<string, string>, array<string, string>}> */
    public static function scaffolds(): iterable
    {
        yield 'command' => ['make:command', 'invoice', [], ['InvoiceCommand.php' => 'class InvoiceCommand implements Command']];
        yield 'dpo' => ['make:dpo', 'invoice', ['fields' => 'email:email'], ['InvoiceDpo.php' => 'class InvoiceDpo']];
        yield 'value object' => ['make:value-object', 'Invoice', ['fields' => 'total:int'], ['Invoice.php' => 'class Invoice']];
        yield 'service' => ['make:service', 'InvoiceService', [], ['InvoiceService.php' => 'class InvoiceService']];
        yield 'repository' => ['make:repository', 'Invoice', [], [
            'InvoiceRepository.php'   => 'interface InvoiceRepository',
            'DbInvoiceRepository.php' => 'class DbInvoiceRepository implements InvoiceRepository',
        ]];
        yield 'grammar' => ['make:grammar', 'Invoice', [], ['InvoiceGrammar.php' => 'class InvoiceGrammar implements Grammar']];
        yield 'visitor' => ['make:visitor', 'InvoiceVisitor', [], ['InvoiceVisitor.php' => 'class InvoiceVisitor implements NodeVisitor']];
    }

    /**
     * @param array<string, string> $options
     * @param array<string, string> $expected
     */
    #[Test]
    #[DataProvider('scaffolds')]
    public function scaffoldsPreviewWriteAndRejectAnUnapprovedOverwrite(string $command, string $name, array $options, array $expected): void
    {
        $options = [...$options, 'namespace' => 'Acme\\Billing', 'path' => $this->dir . '/generated'];

        self::assertSame(ExitCode::Success, $this->invoke($command, $name, [...$options, 'dry-run' => true]));
        self::assertSame([], $this->relativeFiles());
        $preview = implode("\n", $this->output->lines);

        self::assertSame(ExitCode::Success, $this->invoke($command, $name, $options));
        $paths = array_map(static fn(string $name): string => 'generated/' . $name, array_keys($expected));
        sort($paths);
        self::assertSame($paths, $this->relativeFiles());
        $originals = [];
        foreach ($expected as $file => $declaration) {
            $path = $this->dir . '/generated/' . $file;
            self::assertFileExists($path);
            $source = (string) file_get_contents($path);
            self::assertStringContainsString('namespace Acme\\Billing;', $source);
            self::assertStringContainsString($declaration, $source);
            self::assertStringContainsString($source, $preview);
            self::assertNotEmpty(\PhpToken::tokenize($source, TOKEN_PARSE));
            $originals[$path] = $source;
        }

        $edited = (string) array_key_first($originals);
        file_put_contents($edited, 'local changes');
        self::assertSame(ExitCode::Failure, $this->invoke($command, $name, $options));
        self::assertStringContainsString('[CLI_8940]', implode("\n", $this->output->lines));
        self::assertSame('local changes', file_get_contents($edited));
        self::assertSame(ExitCode::Success, $this->invoke($command, $name, [...$options, 'force' => true]));
        foreach ($originals as $path => $source) {
            self::assertSame($source, file_get_contents($path));
        }
    }

    #[Test]
    public function resourceRespectsTheExplicitRouteAndPublishesACompleteBatch(): void
    {
        $options = [
            'fields'          => 'title:string,price:int',
            'path'            => $this->dir . '/src',
            'tests'           => $this->dir . '/tests',
            'namespace'       => 'Acme\\Catalog',
            'tests-namespace' => 'Acme\\Tests',
            'route'           => '/inventory',
        ];
        self::assertSame(ExitCode::Success, $this->invoke('make:resource', 'BookResource', [...$options, 'dry-run' => true]));
        self::assertSame([], $this->relativeFiles());
        self::assertStringNotContainsString('Add these lines to config/routes.php:', implode("\n", $this->output->lines));
        self::assertSame(ExitCode::Success, $this->invoke('make:resource', 'BookResource', $options));
        self::assertSame([
            'src/Book/BookFlow.php', 'src/Book/BookFlowProvider.php', 'src/Book/BookInput.php',
            'src/Book/BookNotFoundException.php', 'src/Book/BookResource.php', 'src/Book/BookStore.php',
            'tests/BookFlowTest.php', 'tests/BookResourceTest.php',
        ], $this->relativeFiles());
        $lines = implode("\n", $this->output->lines);
        self::assertStringContainsString('Add these lines to config/routes.php:', $lines);
        self::assertStringContainsString('/inventory', $lines);
        self::assertStringNotContainsString('/books', $lines);
        self::assertStringContainsString('namespace Acme\\Catalog\\Book;', (string) file_get_contents($this->dir . '/src/Book/BookResource.php'));
        self::assertStringContainsString('namespace Acme\\Tests;', (string) file_get_contents($this->dir . '/tests/BookResourceTest.php'));
    }

    #[Test]
    #[DataProvider('resourceOutputPaths')]
    public function resourceStoreKeepsDataInTheProject(bool $absolute): void
    {
        $project = $this->dir . '/project';
        mkdir($project . '/vendor/kariricode/rest-api', recursive: true);
        $cwd = (string) getcwd();
        chdir($project);
        try {
            self::assertSame(ExitCode::Success, $this->invoke('make:resource', 'StockCategoryResource', [
                'fields' => 'title:string',
                'path'   => $absolute ? $project . '/inventory' : 'inventory',
            ]));
        } finally {
            chdir($cwd);
        }

        self::assertSame([
            "    ->get('/stock-categories', [StockCategoryResource::class, 'list'], 'stock-categories.list')",
            "    ->post('/stock-categories', [StockCategoryResource::class, 'add'], 'stock-categories.add')",
            "    ->get('/stock-categories/{id:int}', [StockCategoryResource::class, 'show'], 'stock-categories.show')",
            "    ->patch('/stock-categories/{id:int}', [StockCategoryResource::class, 'update'], 'stock-categories.update')",
            "    ->delete('/stock-categories/{id:int}', [StockCategoryResource::class, 'remove'], 'stock-categories.remove')",
        ], array_slice($this->output->lines, -5));
        self::assertStringNotContainsString('kcli add rest-api', implode("\n", $this->output->lines));

        $script = $project . '/verify-store.php';
        file_put_contents($script, <<<'SOURCE'
<?php
require __DIR__ . '/inventory/StockCategory/StockCategoryStore.php';
$store = App\Resource\StockCategory\StockCategoryStore::create();
$id = $store->add(['title' => 'Garden']);
echo json_encode(['id' => $id, 'record' => $store->find($id)], JSON_THROW_ON_ERROR);
SOURCE);
        $process = proc_open([PHP_BINARY, $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $project);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $value = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), (string) $error);
        self::assertSame(['id' => 1, 'record' => ['title' => 'Garden']], json_decode((string) $value, true, flags: JSON_THROW_ON_ERROR));
        self::assertFileExists($project . '/var/data/stock-categories.json');
        self::assertDirectoryDoesNotExist($this->dir . '/var');
    }

    /** @return iterable<string, array{bool}> */
    public static function resourceOutputPaths(): iterable
    {
        yield 'absolute' => [true];
        yield 'relative' => [false];
    }

    /** @param array<string, bool|string> $options */
    private function invoke(string $command, string $name, array $options): ExitCode
    {
        $this->output = new RecordingOutput();

        return $this->application->run($command, new ArrayInput(['name' => $name], $options), $this->output)->exitCode;
    }

    /** @return iterable<\SplFileInfo> */
    private function entries(): iterable
    {
        $paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($paths as $path) {
            if ($path instanceof \SplFileInfo) {
                yield $path;
            }
        }
    }

    /** @return list<string> */
    private function relativeFiles(): array
    {
        $files = [];
        foreach ($this->entries() as $path) {
            if ($path->isFile()) {
                $files[] = str_replace('\\', '/', substr($path->getPathname(), strlen($this->dir) + 1));
            }
        }
        sort($files);

        return $files;
    }

}
