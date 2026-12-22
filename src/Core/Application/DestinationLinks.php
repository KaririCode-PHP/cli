<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Application;

use KaririCode\Cli\Exception\LinkedDestinationException;
use KaririCode\Cli\ValueObject\GeneratedFile;

/**
 * Refuses to write a new application through a symbolic link.
 *
 * kcli new writes a whole tree at once. A link at the destination, or below
 * it on the way to a file, would take that file to a directory nobody
 * named, so the batch is refused before its first write. What is above the
 * destination was typed by the person who runs the command and may be a
 * link, as /tmp is on macOS. Links no file goes through are left alone.
 *
 * Preconditions: the path of every file starts with the destination, as the
 * generators build it.
 * Thread-safety: stateless; a link another process creates after the check
 * is not seen.
 * Side effects: reads the file system; writes nothing.
 *
 * Example:
 *     DestinationLinks::refuse(directory: '/projects/hello-api', files: $files);
 *
 * References: ADR-016 (amendment of 2026-12-22), ADR-019.
 * @see https://www.php.net/manual/en/function.is-link.php
 * @internal
 */
final class DestinationLinks
{
    /**
     * @param list<GeneratedFile> $files
     *
     * @throws LinkedDestinationException 8945 when a file would go through a link
     */
    public static function refuse(string $directory, array $files): void
    {
        $shortest = strlen(rtrim($directory, '/\\'));
        $paths    = [];

        foreach ($files as $file) {
            for ($path = $file->path; strlen($path) >= $shortest && !isset($paths[$path]); $path = dirname($path)) {
                $paths[$path] = true;
            }
        }

        // A directory sorts before what it holds: the link found first is the one to remove.
        ksort($paths, SORT_STRING);

        foreach (array_keys($paths) as $path) {
            if (is_link($path)) {
                throw LinkedDestinationException::throughLink($path);
            }
        }
    }
}
