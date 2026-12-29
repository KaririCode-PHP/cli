<?php

declare(strict_types=1);

namespace KaririCode\Cli\Contract;

/**
 * Runs Composer in a project, so kcli add and kcli remove install and
 * remove packages through it, and tests replace it.
 *
 * Preconditions: the working directory holds composer.json.
 *
 * Thread-safety: implementations run one process at a time.
 *
 * Side effects: those of Composer: the lock, vendor/ and composer.json.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Contract\ComposerRunner;
 *
 * $composer = new class implements ComposerRunner {
 *     public array $calls = [];
 *
 *     public function run(array $arguments, string $workingDirectory): int
 *     {
 *         $this->calls[] = $arguments;
 *
 *         return 0;
 *     }
 * };
 *
 * $exitCode = $composer->run(['require', 'kariricode/orm'], '/srv/shop');   // as kcli add does
 *
 * assert($exitCode === 0 && $composer->calls[0][1] === 'kariricode/orm');
 * ```
 *
 * References: ADR-017.
 *
 * @see https://getcomposer.org/doc/03-cli.md
 *
 * @api
 */
interface ComposerRunner
{
    /**
     * @param list<string> $arguments the Composer command and its arguments, such as ['require', 'kariricode/orm']
     *
     * @return int Composer's exit code
     */
    public function run(array $arguments, string $workingDirectory): int;
}
