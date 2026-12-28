<?php

declare(strict_types=1);

namespace KaririCode\Cli\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;
use Override;

// ── Exception: CliCode ───────────────────────────────────────────────
// The codes of block CLI 8900–8999 in kariricode/exception's registry.
// ─────────────────────────────────────────────────────────────────────

/**
 * Every code the package throws. 8900–8902 are scaffolding input the
 * person who runs the command corrects; 8920 and 8942 are a generator
 * registry the application set up wrong; 8940 is a target file that
 * already exists; 8941 is a file system that refused a write; 8943 and
 * 8944 are files of the package that cannot be read; 8945 is a destination
 * reached through a symbolic link; 8946 is a package the application still
 * uses. A code is stable: a case is never renumbered or reused (registry
 * rule 4).
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Exception\CliCode;
 *
 * assert(CliCode::TargetFileExists->value === 8940);
 * assert(CliCode::prefix() === 'CLI');
 * ```
 *
 * References: ADR-009, ADR-014; kariricode/exception, CODE-BLOCKS.md.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
enum CliCode: int implements ErrorCode
{
    case InvalidClassName             = 8900;
    case InvalidNamespace             = 8901;
    case InvalidFieldDefinition       = 8902;
    case InvalidFlowEdge              = 8903;
    case InvalidPackageName           = 8904;
    case GeneratorNotFound            = 8920;
    case InvalidRecipe                = 8921;
    case TargetFileExists             = 8940;
    case WriteFailed                  = 8941;
    case RegistrySealed               = 8942;
    case ScaffoldToolchainUnavailable = 8943;
    case ScaffoldSecurityUnavailable  = 8944;
    case LinkedDestination            = 8945;
    case PackageInUse                 = 8946;

    #[Override]
    public static function prefix(): string
    {
        return 'CLI';
    }

    #[Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(8900, 8999);
    }
}
