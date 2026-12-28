<?php

declare(strict_types=1);

namespace KaririCode\Cli\ValueObject;

/**
 * What kcli add wrote for one package, as kariricode.lock keeps it: the
 * version installed, each file with the SHA-256 of what was written, the
 * directories it created and the variables it added to .env.example.
 * kcli remove undoes exactly this.
 *
 * Preconditions: paths are relative to the application.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\ValueObject\InstalledRecipe;
 *
 * $installed = new InstalledRecipe(
 *     version: 'v7.1.0',
 *     files: ['config/packages/orm.php' => hash('sha256', "<?php\n")],
 *     directories: ['var'],
 *     env: ['DATABASE_URL'],
 * );
 *
 * assert(array_keys($installed->files) === ['config/packages/orm.php']);
 * ```
 *
 * References: ADR-017.
 *
 * @see https://www.rfc-editor.org/rfc/rfc6234
 *
 * @api
 */
final readonly class InstalledRecipe
{
    /**
     * @param array<string, string> $files       application path => SHA-256 of the content written
     * @param list<string>          $directories application paths kcli add created
     * @param list<string>          $env         variables kcli add appended to .env.example
     */
    public function __construct(
        public string $version,
        public array $files = [],
        public array $directories = [],
        public array $env = [],
    ) {}
}
