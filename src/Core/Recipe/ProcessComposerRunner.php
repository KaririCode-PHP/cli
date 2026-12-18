<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Recipe;

use KaririCode\Cli\Contract\ComposerRunner;

/**
 * Runs the `composer` of the PATH with the terminal of kcli, so its
 * progress and its questions reach the person.
 *
 * Preconditions: `composer` is on the PATH.
 *
 * Thread-safety: one process per call.
 *
 * Side effects: starts Composer.
 *
 * Example:
 *
 *     (new ProcessComposerRunner())->run(['remove', 'kariricode/orm'], getcwd());
 *
 * References: ADR-017.
 *
 * @see https://www.php.net/manual/en/function.proc-open.php
 *
 * @internal
 */
final readonly class ProcessComposerRunner implements ComposerRunner
{
    #[\Override]
    public function run(array $arguments, string $workingDirectory): int
    {
        $process = proc_open(['composer', ...$arguments], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $workingDirectory);

        return \is_resource($process) ? proc_close($process) : 127;
    }
}
