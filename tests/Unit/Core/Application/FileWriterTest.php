<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Core\Application\FileWriter;
use KaririCode\Cli\Enum\WriteStatus;
use KaririCode\Cli\Exception\TargetFileExistsException;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Contract\Exception\ExceptionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FileWriter::class)]
#[CoversClass(TargetFileExistsException::class)]
#[CoversClass(WriteFailedException::class)]
final class FileWriterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/kcli-writer-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    #[Test]
    public function dryRunReturnsContentAndWritesNothing(): void
    {
        $outcome = (new FileWriter(dryRun: true))->write($this->file('A.php'));

        self::assertSame(WriteStatus::DryRun, $outcome->status);
        self::assertTrue($outcome->isDryRun());
        self::assertSame("<?php\n", $outcome->content);
        self::assertDirectoryDoesNotExist($this->dir);
    }

    #[Test]
    public function createsThenUpdatesWithForce(): void
    {
        $created = (new FileWriter())->write($this->file('A.php'));
        $updated = (new FileWriter(force: true))->write($this->file('A.php'));

        self::assertSame(WriteStatus::Created, $created->status);
        self::assertSame(WriteStatus::Updated, $updated->status);
        self::assertFileExists($this->dir . '/A.php');
    }

    #[Group('fail-closed')]
    #[Test]
    public function existingFileWithoutForceThrows(): void
    {
        (new FileWriter())->write($this->file('A.php'));

        $this->expectException(ExceptionInterface::class);
        $this->expectExceptionCode(8940);

        (new FileWriter())->write($this->file('A.php'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function batchPreflightWritesNothingWhenAnyTargetExists(): void
    {
        // Regression: make:repository wrote the interface, then failed on the
        // implementation and left a half-generated pair behind.
        (new FileWriter())->write($this->file('B.php'));

        try {
            (new FileWriter())->writeAll([$this->file('A.php'), $this->file('B.php')]);
            self::fail('Expected ScaffoldFailureException 8940');
        } catch (ExceptionInterface $e) {
            self::assertSame(8940, $e->getCode());
        }

        self::assertFileDoesNotExist($this->dir . '/A.php');
    }

    #[Test]
    public function aBatchOfNewFilesWritesEachOne(): void
    {
        $outcomes = (new FileWriter())->writeAll([$this->file('A.php'), $this->file('B.php')]);

        self::assertSame([WriteStatus::Created, WriteStatus::Created], array_map(static fn($outcome) => $outcome->status, $outcomes));
        self::assertFileExists($this->dir . '/A.php');
        self::assertFileExists($this->dir . '/B.php');
    }

    #[Test]
    public function aDryRunBatchIgnoresFilesThatExist(): void
    {
        (new FileWriter())->write($this->file('A.php'));

        $outcomes = (new FileWriter(dryRun: true))->writeAll([$this->file('A.php')]);

        self::assertSame(WriteStatus::DryRun, $outcomes[0]->status);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aDirectoryTheFileSystemRefusesCarriesBothPaths(): void
    {
        touch($this->dir); // a file where the directory of the target must go
        set_error_handler(static fn(int $severity, string $message): never => throw new \ErrorException($message, severity: $severity));

        try {
            (new FileWriter())->write($this->file('sub/A.php'));
            self::fail('Expected WriteFailedException 8941');
        } catch (WriteFailedException $e) {
            self::assertSame(8941, $e->getCode());
            self::assertSame("{$this->dir}/sub/A.php", $e->path);
            self::assertSame("{$this->dir}/sub", $e->directory);
            self::assertStringNotContainsString($this->dir, $e->getMessage());
        } finally {
            restore_error_handler();
            unlink($this->dir);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aFileTheFileSystemRefusesCarriesItsPath(): void
    {
        mkdir($this->dir . '/A.php', recursive: true); // a directory where the file must go
        set_error_handler(static fn(int $severity, string $message): never => throw new \ErrorException($message, severity: $severity));

        try {
            (new FileWriter(force: true))->write($this->file('A.php'));
            self::fail('Expected WriteFailedException 8941');
        } catch (WriteFailedException $e) {
            self::assertSame(8941, $e->getCode());
            self::assertSame("{$this->dir}/A.php", $e->path);
            self::assertSame('', $e->directory);
            self::assertStringNotContainsString($this->dir, $e->getMessage());
        } finally {
            restore_error_handler();
            rmdir($this->dir . '/A.php');
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function anExistingFileCarriesItsPathOutsideTheMessage(): void
    {
        (new FileWriter())->write($this->file('A.php'));

        try {
            (new FileWriter())->write($this->file('A.php'));
            self::fail('Expected TargetFileExistsException 8940');
        } catch (TargetFileExistsException $e) {
            self::assertSame("{$this->dir}/A.php", $e->path);
            self::assertStringNotContainsString($this->dir, $e->getMessage());
        }
    }

    private function file(string $name): GeneratedFile
    {
        return new GeneratedFile(path: "{$this->dir}/{$name}", content: "<?php\n", label: $name);
    }
}
