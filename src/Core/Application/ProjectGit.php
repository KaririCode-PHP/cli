<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Application;

use KaririCode\Console\Contract\Output;

/**
 * Initializes Git and records only known scaffolding files.
 *
 * Preconditions: work in a new private staging directory with no Git metadata.
 * Thread-safety: independent staging directories use independent repositories.
 * Side effects: local Git processes; writes repository metadata only in staging.
 * Example:
 *     kcli new hello-api --git --no-install
 *
 * References: ADR-023; git-init and git-config manuals.
 * @see https://git-scm.com/docs/git-init
 * @internal
 */
final readonly class ProjectGit
{
    private const string MESSAGE = 'Initialize KaririCode project';

    /** @param list<string> $paths */
    public function initialize(string $stage, array $paths, Output $output): bool
    {
        if (!function_exists('proc_open') || !self::run($stage, ['init', '--quiet', '--template=', '--initial-branch=main'])) {
            $output->errorOutput->writeln('Git did not initialize the project. Run kcli doctor or retry without --git.');

            return false;
        }

        if (!self::hasIdentity($stage)) {
            $output->writeln('Git is initialized, but no commit was created. Set user.name and user.email in this project, then commit the generated files.');

            return true;
        }

        $paths = array_values(array_filter($paths, self::isShareable(...)));
        if (!self::commit(stage: $stage, paths: $paths)) {
            $output->errorOutput->writeln('Git could not record the initial commit. Check the Git diagnostics or retry without --git.');

            return false;
        }

        return true;
    }

    /** @param list<string> $paths */
    private static function commit(string $stage, array $paths): bool
    {
        return self::run($stage, ['add', '--', ...$paths])
            && self::run($stage, ['commit', '--quiet', '--no-gpg-sign', '-m', self::MESSAGE]);
    }

    private static function isShareable(string $path): bool
    {
        $name = strtolower(basename($path));

        return !str_starts_with($name, '.env') || $name === '.env.example';
    }

    private static function hasIdentity(string $stage): bool
    {
        return self::run(stage: $stage, arguments: ['config', '--get', 'user.name'], requireOutput: true)
            && self::run(stage: $stage, arguments: ['config', '--get', 'user.email'], requireOutput: true);
    }

    /** @param list<string> $arguments */
    private static function run(string $stage, array $arguments, bool $requireOutput = false): bool
    {
        $command = [
            'git',
            '--literal-pathspecs',
            '-c', 'core.hooksPath=' . $stage . '/.git/kcli-disabled-hooks',
            '-c', 'core.attributesFile=' . $stage . '/.git/kcli-no-global-attributes',
            ...$arguments,
        ];
        $process = @proc_open(
            command: $command,
            descriptor_spec: [
                0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
                1 => $requireOutput ? ['pipe', 'w'] : STDOUT,
                2 => STDERR,
            ],
            pipes: $pipes,
            cwd: $stage,
            env_vars: self::environment(),
        );
        if (!is_resource($process)) {
            return false;
        }

        $hasOutput = true;
        if ($requireOutput) {
            $hasOutput = trim((string) stream_get_contents($pipes[1])) !== '';
            fclose($pipes[1]);
        }

        return proc_close($process) === 0 && $hasOutput;
    }

    /** @return array<string, string> */
    private static function environment(): array
    {
        $vars                      = array_filter(getenv(), self::inherits(...), ARRAY_FILTER_USE_KEY);
        $vars['GIT_ATTR_NOSYSTEM'] = '1';

        return $vars;
    }

    private static function inherits(int|string $name): bool
    {
        return is_string($name) && (!str_starts_with(strtoupper($name), 'GIT_')
            || in_array(needle: $name, haystack: ['GIT_CONFIG_GLOBAL', 'GIT_CONFIG_SYSTEM', 'GIT_CONFIG_NOSYSTEM'], strict: true));
    }
}
