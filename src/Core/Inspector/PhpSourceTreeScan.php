<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Inspector;

use KaririCode\Cli\ValueObject\InspectionResult;

/**
 * Scans a deterministic list of PHP files with the selected static inspector.
 *
 * Preconditions: the directory contains PHP sources readable by the CLI.
 * Thread-safety: no mutable state; the supplied inspector owns any state.
 * Side effects: reads files beneath the selected directory.
 *
 * Example:
 *   The regex and AST inspectors supply their file-level callbacks.
 *
 * References: ADR-004, SPEC-001 §7.
 * @see https://www.php.net/manual/en/class.phptoken.php
 * @internal
 */
final class PhpSourceTreeScan
{
    private const string COMPONENT = 'ARFA 1.3 / Spec V4.3.3 compliance';

    /** @param \Closure(string, string): ?list<array{code: string, severity: string, file: string, line: string, message: string}> $inspect */
    public function scan(string $directory, string $engine, \Closure $inspect): InspectionResult
    {
        if (!is_dir($directory)) {
            return new InspectionResult(
                componentName: self::COMPONENT,
                rows: [],
                summary: ['error' => 'Directory not found', 'engine' => $engine],
            );
        }

        $files = $this->phpFiles($directory);
        $rows  = [];

        foreach ($files as $file) {
            // Forward slashes on every platform: on Windows the iterator joins
            // with a backslash, and reports would differ between machines.
            $relative = str_replace('\\', '/', substr($file, strlen(rtrim($directory, '/\\')) + 1));
            $source   = file_get_contents($file);
            if ($source === false || !$this->isPhpSource($source)) {
                return new InspectionResult(
                    componentName: self::COMPONENT,
                    rows: $rows,
                    summary: ['error' => 'Unreadable or invalid PHP source: ' . $relative, 'engine' => $engine],
                );
            }

            $findings = $inspect($relative, $source);
            if ($findings === null) {
                return new InspectionResult(
                    componentName: self::COMPONENT,
                    rows: [],
                    summary: ['error' => 'Parser could not complete: ' . $relative, 'engine' => $engine],
                );
            }

            array_push($rows, ...$findings);
        }

        $p0 = count(array_filter($rows, static fn(array $row): bool => $row['severity'] === 'P0'));

        return new InspectionResult(
            componentName: self::COMPONENT,
            rows: $rows,
            summary: [
                'files_scanned' => count($files),
                'p0_violations' => $p0,
                'p1_violations' => count($rows) - $p0,
                'total'         => count($rows),
                'status'        => $files === [] ? 'INCOMPLETE' : ($rows === [] ? 'NO STATIC VIOLATIONS DETECTED' : 'VIOLATIONS FOUND'),
                'engine'        => $engine,
            ],
        );
    }

    private function isPhpSource(string $source): bool
    {
        try {
            $tokens = \PhpToken::tokenize($source, TOKEN_PARSE);
        } catch (\ParseError) {
            return false;
        }

        foreach ($tokens as $token) {
            if ($token->id === T_OPEN_TAG) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function phpFiles(string $directory): array
    {
        $files    = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        /** @var \SplFileInfo $entry RecursiveDirectoryIterator yields SplFileInfo by default */
        foreach ($iterator as $entry) {
            if ($entry->isFile() && $entry->getExtension() === 'php') {
                $files[] = $entry->getPathname();
            }
        }

        sort($files);

        return $files;
    }

}
