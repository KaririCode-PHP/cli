<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Application;

use KaririCode\Cli\Enum\WriteStatus;
use KaririCode\Cli\Exception\TargetFileExistsException;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Cli\ValueObject\GeneratedFile;

/**
 * Writes generated files to disk or reports them in dry-run mode.
 *
 * All filesystem I/O is isolated here so generators remain pure
 * (ARFA 1.3 P4 — protocol agnosticism). Tests inject FileWriter
 * with dryRun=true to assert content without touching the FS.
 *
 * writeAll() runs a collision pre-flight over the whole batch before the
 * first byte is written, so for a multi-file generator (make:repository emits
 * an interface and an implementation) one file that exists stops them all. A
 * write that fails part-way leaves the files already written in place. A write
 * the file system refuses raises no PHP warning, only WriteFailedException.
 *
 * ARFA 1.3: P4 (generators stay pure). Spec V4.3.3: stateless service.
 *
 * Preconditions: target directories are writable.
 * Thread-safety: stateless; LOCK_EX serialises each single write, not a batch.
 * Side effects: creates directories and files; nothing in dry-run mode.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Application\FileWriter;
 * use KaririCode\Cli\Enum\WriteStatus;
 * use KaririCode\Cli\ValueObject\GeneratedFile;
 *
 * $file = new GeneratedFile('src/Order.php', "<?php\n", 'Entity: App\\Order');
 *
 * $outcome = (new FileWriter(dryRun: true))->write($file);   // nothing touches the disk
 *
 * assert($outcome->status === WriteStatus::DryRun && $outcome->content === "<?php\n");
 * ```
 *
 * References: ADR-005.
 * @see https://www.php.net/manual/en/function.file-put-contents.php
 *
 * @api
 */
final class FileWriter
{
    public function __construct(
        private readonly bool $dryRun = false,
        private readonly bool $force = false,
    ) {}

    // ── Public API ───────────────────────────────────────────────────────

    /**
     * Writes $file to disk (or returns a dry-run report).
     *
     * @throws TargetFileExistsException 8940 when the file exists and force is off
     * @throws WriteFailedException      8941 when the directory or the file cannot be written
     */
    public function write(GeneratedFile $file): WriteOutcome
    {
        if ($this->dryRun) {
            return new WriteOutcome(
                path: $file->path,
                status: WriteStatus::DryRun,
                content: $file->content,
                lineCount: $file->lineCount(),
            );
        }

        $existed = file_exists($file->path);

        if ($existed && !$this->force) {
            throw TargetFileExistsException::withoutForce($file->path);
        }

        $directory = $file->directory();

        if (!is_dir($directory) && !self::quietly(static fn(): bool => mkdir($directory, 0755, recursive: true)) && !is_dir($directory)) {
            throw WriteFailedException::directoryNotCreated($file->path, $directory);
        }

        if (!self::quietly(static fn(): bool => file_put_contents($file->path, $file->content, LOCK_EX) !== false)) {
            throw WriteFailedException::fileNotWritten($file->path);
        }

        return new WriteOutcome(
            path: $file->path,
            status: $existed ? WriteStatus::Updated : WriteStatus::Created,
            content: null,
            lineCount: $file->lineCount(),
        );
    }

    /**
     * Writes a batch with an all-or-nothing collision pre-flight.
     *
     * @param  list<GeneratedFile> $files
     * @return list<WriteOutcome>
     *
     * @throws TargetFileExistsException 8940 before any write when one target already exists
     * @throws WriteFailedException      8941 when a directory or a file cannot be written
     */
    public function writeAll(array $files): array
    {
        if (!$this->dryRun && !$this->force) {
            foreach ($files as $file) {
                if (file_exists($file->path)) {
                    throw TargetFileExistsException::withoutForce($file->path);
                }
            }
        }

        return array_map($this->write(...), $files);
    }

    // ── Private ──────────────────────────────────────────────────────────

    /**
     * Runs a write whose result says whether it worked, without the PHP warning:
     * an error handler that throws on it would hide the WriteFailedException.
     *
     * @param \Closure(): bool $write
     */
    private static function quietly(\Closure $write): bool
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $write();
        } finally {
            restore_error_handler();
        }
    }
}
