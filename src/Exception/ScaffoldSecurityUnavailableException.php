<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The installed CLI is missing a required security template for its scaffold.
 *
 * Preconditions: created only when a packaged security template cannot be read.
 *
 * Thread-safety: one exception per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw ScaffoldSecurityUnavailableException::bundledTemplateUnavailable();
 *
 * References: ADR-016; KaririCode Specification 4.8.1 §19.6.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @internal
 */
final class ScaffoldSecurityUnavailableException extends RuntimeException implements ScaffoldFailureException
{
    private function __construct()
    {
        parent::__construct(
            errorCode: CliCode::ScaffoldSecurityUnavailable,
            message: 'The bundled security template is unavailable. Reinstall kcli before generating a project.',
        );
    }

    public static function bundledTemplateUnavailable(): self
    {
        return new self();
    }
}
