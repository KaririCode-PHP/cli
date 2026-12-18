<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Enum\WriteStatus;
use KaririCode\Cli\Exception\GeneratorNotFoundException;
use KaririCode\Cli\Exception\TargetFileExistsException;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Cli\ValueObject\GeneratorContext;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScaffoldRunner::class)]
final class ScaffoldRunnerTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function classNames(): iterable
    {
        yield 'appends suffix' => ['UserRegistration', 'Dpo', 'UserRegistrationDpo'];
        yield 'keeps suffix' => ['UserRegistrationDpo', 'Dpo', 'UserRegistrationDpo'];
        yield 'suffix case-insensitive' => ['UserDPO', 'Dpo', 'UserDPO'];
        yield 'upper-cases first char' => ['blade', 'Grammar', 'BladeGrammar'];
        yield 'trims, no suffix' => ['  Money ', '', 'Money'];
    }

    #[DataProvider('classNames')]
    #[Test]
    public function classNameNormalisation(string $raw, string $suffix, string $expected): void
    {
        self::assertSame($expected, ScaffoldRunner::className($raw, $suffix));
    }

    #[Test]
    public function reportPrintsTheMessageThenThePathOfAnExistingFile(): void
    {
        $output = new RecordingOutput();

        self::assertSame(ExitCode::Failure, ScaffoldRunner::report(TargetFileExistsException::withoutForce('/app/src/User.php'), $output));
        self::assertSame([
            '<error>✗ [CLI_8940] A file already exists at the target path; pass --force to replace it.</error>',
            '  /app/src/User.php',
        ], $output->lines);
    }

    #[Test]
    public function reportPrintsThePathOfAWriteTheFileSystemRefused(): void
    {
        $output = new RecordingOutput();

        self::assertSame(ExitCode::Failure, ScaffoldRunner::report(WriteFailedException::fileNotWritten('/app/src/User.php'), $output));
        self::assertSame([
            '<error>✗ [CLI_8941] The target file could not be written.</error>',
            '  /app/src/User.php',
        ], $output->lines);
    }

    #[Test]
    public function reportPrintsOnlyTheMessageOfAFailureWithoutAPath(): void
    {
        $output = new RecordingOutput();

        self::assertSame(ExitCode::Failure, ScaffoldRunner::report(GeneratorNotFoundException::forTarget(GeneratorTarget::Middleware), $output));
        self::assertSame(['<error>✗ [CLI_8920] No generator is registered for the Middleware target.</error>'], $output->lines);
    }

    #[Test]
    public function reportKeepsMarkupInAPathFromOpeningAStyle(): void
    {
        $output = new RecordingOutput();

        ScaffoldRunner::report(TargetFileExistsException::withoutForce('/app/<error>/User.php'), $output);

        self::assertSame('  /app/\\<error>/User.php', $output->lines[1]);
    }

    #[Test]
    public function absolutePathsAreNotJoinedToCwd(): void
    {
        // Regression: "--path=/tmp/out" became "<cwd>/tmp/out".
        self::assertSame('/tmp/out', ScaffoldRunner::outputPath('/tmp/out/'));
        self::assertSame('C:/out', ScaffoldRunner::outputPath('C:/out'));
    }

    #[Test]
    public function relativePathsResolveAgainstCwd(): void
    {
        self::assertSame(rtrim((string) getcwd(), '/') . '/src/Domain', ScaffoldRunner::outputPath('src/Domain'));
    }

    #[Test]
    public function dryRunPrintsSourceWithoutWriting(): void
    {
        $lines  = [];
        $output = $this->createMock(Output::class);
        $output->method('writeln')->willReturnCallback(
            static function (mixed $message = '') use (&$lines): void {
                $lines[] = is_string($message) ? $message : '';
            },
        );

        $context = new GeneratorContext(
            className: 'Money',
            namespace: 'App\\ValueObject',
            target: GeneratorTarget::ValueObject,
            outputPath: '/tmp/kcli-never-written',
            dryRun: true,
        );

        $outcomes = (new ScaffoldRunner(new GeneratorRegistry()))->run($context, $output);

        self::assertCount(1, $outcomes);
        self::assertSame(WriteStatus::DryRun, $outcomes[0]->status);
        self::assertSame('', $lines[0]);
        self::assertSame("<comment>── DRY-RUN: /tmp/kcli-never-written/Money.php ({$outcomes[0]->lineCount} lines) ──</comment>", $lines[1]);
        self::assertStringContainsString('final readonly class Money', $lines[2]);
        self::assertCount(3, $lines, 'a dry run prints no summary line');
        self::assertDirectoryDoesNotExist('/tmp/kcli-never-written');
    }

    #[Test]
    public function aDryRunPrintsEveryFileOfTheScaffold(): void
    {
        $output  = new RecordingOutput();
        $context = new GeneratorContext(
            className: 'User',
            namespace: 'App\\Repository',
            target: GeneratorTarget::Repository,
            outputPath: '/tmp/kcli-never-written',
            dryRun: true,
        );

        $outcomes = (new ScaffoldRunner(new GeneratorRegistry()))->run($context, $output);

        self::assertCount(2, $outcomes);
        self::assertCount(2, array_filter($output->lines, static fn(string $line): bool => str_contains($line, '── DRY-RUN: ')));
        self::assertDirectoryDoesNotExist('/tmp/kcli-never-written');
    }

    #[Test]
    public function aWritePrintsEachFileThenTheClass(): void
    {
        $directory = sys_get_temp_dir() . '/kcli-runner-' . bin2hex(random_bytes(6));
        $output    = new RecordingOutput();
        $context   = new GeneratorContext(
            className: 'Money',
            namespace: 'App\\ValueObject',
            target: GeneratorTarget::ValueObject,
            outputPath: $directory,
        );

        try {
            $outcomes = (new ScaffoldRunner(new GeneratorRegistry()))->run($context, $output);

            self::assertSame([
                "<info>  CREATED</info>  {$directory}/Money.php ({$outcomes[0]->lineCount} lines)",
                '',
                '<info>✓</info> ValueObject: App\\ValueObject\\Money',
            ], $output->lines);
        } finally {
            array_map(unlink(...), glob($directory . '/*') ?: []);
            rmdir($directory);
        }
    }
}
