<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Application;

// ── Core: SystemCall ─────────────────────────────────────────────────
// A call to the file system that keeps the reason instead of a warning.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs a call to the file system whose result says whether it worked. PHP
 * raises a warning beside that result, and an error handler that throws on
 * warnings would hide the typed failure of the caller. The warning is kept
 * from it, and $reason holds what the system said.
 *
 * ARFA 1.3: P4. Spec V4.3.3: mutable, one for each group of calls.
 *
 * Preconditions: the result of the call tells a failure.
 * Thread-safety: for one caller; the error handler is that of the process
 * while the call runs.
 * Side effects: those of the call; replaces $reason.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Application\SystemCall;
 *
 * $system = new SystemCall();
 * $made = $system->run(static fn (): bool => mkdir('/proc/kcli'));
 *
 * assert($made === false);
 * assert($system->reason !== '' && ! str_contains($system->reason, '/proc'));
 * ```
 *
 * References: SPEC-001 §3, §8.
 * @see https://www.php.net/manual/en/function.set-error-handler.php
 *
 * @internal
 */
final class SystemCall
{
    /** Why the last call failed, as the system says it, such as "Permission denied"; empty when it said nothing. */
    public private(set) string $reason = '';

    /**
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    public function run(\Closure $call): mixed
    {
        $this->reason = '';
        set_error_handler(function (int $level, string $message): bool {
            $this->reason = $this->reason === '' ? self::reasonOf($message) : $this->reason;

            return true;
        });

        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    /** The end of "mkdir(): Permission denied" and of "… failed with errno=28 No space left on device"; the rest names paths. */
    private static function reasonOf(string $message): string
    {
        return (string) preg_replace('/^.*(?:: |errno=\d+ )/s', '', $message);
    }
}
