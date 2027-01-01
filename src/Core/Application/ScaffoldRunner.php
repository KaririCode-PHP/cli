<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Application;

use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Exception\LinkedDestinationException;
use KaririCode\Cli\Exception\PackageInUseException;
use KaririCode\Cli\Exception\TargetFileExistsException;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\GeneratorContext;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Shared generate → write → report pipeline for every make:* command.
 *
 * Commands stay thin: they translate Input into a validated
 * GeneratorContext and delegate here. Composition instead of an abstract
 * base command keeps ADR-001 (zero inheritance) intact, and a single
 * pipeline means dry-run output, status lines and error codes are
 * identical across all generators.
 *
 * ARFA 1.3: P4. Spec V4.3.3: stateless service, composition instead of a base
 * command (ADR-001).
 *
 * Preconditions: the context is valid and its target has a registered generator.
 * Thread-safety: holds only the registry.
 * Side effects: writes files through FileWriter and lines to Output.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Application\ScaffoldRunner;
 * use KaririCode\Cli\Core\Generator\GeneratorRegistry;
 * use KaririCode\Cli\Enum\GeneratorTarget;
 * use KaririCode\Cli\ValueObject\GeneratorContext;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 *
 * $context = new GeneratorContext(
 *     ScaffoldRunner::className('payment', 'Service'),
 *     'App\\Service',
 *     GeneratorTarget::Service,
 *     'src/Service',
 *     dryRun: true,
 * );
 * $output = new BufferedOutput();
 *
 * $outcomes = (new ScaffoldRunner(new GeneratorRegistry()))->run($context, $output);
 *
 * assert($outcomes[0]->path === 'src/Service/PaymentService.php');
 * assert(str_contains($output->buffer, 'DRY-RUN'));
 * ```
 *
 * References: ADR-008.
 * @see https://www.php-fig.org/psr/psr-4/
 *
 * @api
 */
final class ScaffoldRunner
{
    public function __construct(
        private readonly GeneratorRegistry $registry,
    ) {}

    /**
     * Normalises a raw class-name argument: trims, upper-cases the first
     * letter and appends $suffix unless already present (case-insensitive,
     * so "UserDPO" is not turned into "UserDPODpo").
     */
    public static function className(string $raw, string $suffix = ''): string
    {
        $name = ucfirst(trim($raw));

        if ($suffix === '' || str_ends_with(strtolower($name), strtolower($suffix))) {
            return $name;
        }

        return $name . $suffix;
    }

    /**
     * Resolves --path against the working directory. Absolute paths
     * (POSIX "/..." or a Windows drive such as "C:/...") are used as given; they were
     * previously glued onto getcwd(), producing "<cwd>/tmp/out".
     */
    public static function outputPath(string $path): string
    {
        if (str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1) {
            return rtrim($path, '/\\');
        }

        return rtrim((string) getcwd(), '/\\') . '/' . ltrim($path, '/\\');
    }

    /**
     * Writes a failure for the person who ran the command: its message,
     * then the path a failure of the file system carries as data, and why
     * the system refused, since the message leaves them out (E-047). Returns
     * the exit code of a failure.
     */
    public static function report(ExceptionInterface $failure, Output $output): ExitCode
    {
        $output->writeln('<e>✗ ' . AnsiFormatter::escape($failure->getMessage()) . '</e>');

        if ($failure instanceof TargetFileExistsException || $failure instanceof WriteFailedException || $failure instanceof LinkedDestinationException) {
            $output->writeln('  ' . AnsiFormatter::escape($failure->path));
        }

        if ($failure instanceof WriteFailedException && $failure->reason !== '') {
            $output->writeln('  ' . AnsiFormatter::escape($failure->reason));
        }

        foreach ($failure instanceof PackageInUseException ? $failure->files : [] as $file) {
            $output->writeln('  ' . AnsiFormatter::escape($file));
        }

        return ExitCode::Failure;
    }

    /**
     * @return list<WriteOutcome>
     *
     * @throws ExceptionInterface on unknown target, existing files or write failures
     */
    public function run(GeneratorContext $context, Output $output): array
    {
        $outcomes = self::write(
            files: $this->registry->get($context->target)->generate($context),
            dryRun: $context->dryRun,
            force: $context->force,
            output: $output,
        );

        if (!$context->dryRun) {
            $output->writeln('');
            $output->writeln("<info>✓</info> {$context->target->label()}: {$context->fullyQualifiedClassName()}");
        }

        return $outcomes;
    }

    /**
     * Writes the files as one batch, which FileWriter checks before writing
     * any, and prints each outcome, or each file's content under --dry-run.
     * kcli new writes through it the files of several generators (5.1.0).
     *
     * @param list<GeneratedFile> $files
     *
     * @return list<WriteOutcome>
     */
    public static function write(array $files, bool $dryRun, bool $force, Output $output): array
    {
        $outcomes = (new FileWriter(dryRun: $dryRun, force: $force))->writeAll($files);

        foreach ($outcomes as $outcome) {
            if ($outcome->isDryRun()) {
                $output->writeln('');
                $output->writeln(
                    '<comment>── DRY-RUN: ' . AnsiFormatter::escape($outcome->path) . " ({$outcome->lineCount} lines) ──</comment>",
                );
                $output->writeln($outcome->content ?? '');

                continue;
            }

            $output->writeln(
                "<info>  {$outcome->status->label()}</info>  " . AnsiFormatter::escape($outcome->path) . " ({$outcome->lineCount} lines)",
            );
        }

        return $outcomes;
    }
}
