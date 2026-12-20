<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The installed CLI is missing the toolchain lock it ships with its scaffold.
 *
 * Preconditions: created only when the packaged lock cannot be read.
 *
 * Thread-safety: one exception per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw ScaffoldToolchainUnavailableException::bundledLockUnavailable();
 *
 * References: ADR-016; KaririCode Specification 4.8.1 §19.6.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @internal
 */
final class ScaffoldToolchainUnavailableException extends RuntimeException implements ScaffoldFailureException
{
    private function __construct()
    {
        parent::__construct(
            errorCode: CliCode::ScaffoldToolchainUnavailable,
            message: 'The bundled DevKit lock is unavailable. Reinstall kcli before generating a project.',
        );
    }

    public static function bundledLockUnavailable(): self
    {
        return new self();
    }
}
