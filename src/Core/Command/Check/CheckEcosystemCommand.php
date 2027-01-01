<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Check;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\OptionDescriptor;

/**
 * Compares installed KaririCode packages against the lowest release of
 * each one that works with kariricode/exception 3, the only line with
 * support (MINIMUM_VERSIONS).
 *
 * Reads composer.lock from the working directory — both "packages" and
 * "packages-dev", since the CLI and the Devkit are usually installed as
 * dev dependencies. Branch installs (dev-main, 4.1.x-dev) cannot be
 * compared by version_compare() and are reported as DEV, not OUTDATED.
 *
 * Exit codes: 0 = baseline met, 1 = unverified graph or lock error,
 * 2 = unknown profile. Use orders-v1 for exact lock evidence.
 *
 * ARFA 1.3: P4. Spec V4.3.3: Console command, final and stateless.
 *
 * Preconditions: run from the project root after composer install.
 * Thread-safety: stateless between dispatches.
 * Side effects: reads composer.lock and writes to Output.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Core\Command\Check\CheckEcosystemCommand;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $project = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(4));
 * mkdir($project);
 * $lock = ['packages' => [['name' => 'kariricode/console', 'version' => '4.0.0']]];
 * file_put_contents("{$project}/composer.lock", json_encode($lock));
 * chdir($project);   // the command reads composer.lock of the working directory
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new CheckEcosystemCommand());
 * $output = new BufferedOutput();
 *
 * $status = $application->dispatch(new ArgvInput(['check:ecosystem', '--json']), $output);
 *
 * assert($status === 1);
 * $rows = array_column(json_decode($output->buffer, true), 'status', 'package');
 * assert($rows['kariricode/console'] === 'OUTDATED');
 * unlink("{$project}/composer.lock");
 * rmdir($project);
 * ```
 *
 * References: SPEC-001 §5.
 * @see https://getcomposer.org/doc/01-basic-usage.md#commit-your-composer-lock-file-to-version-control
 *
 * @api
 */
#[AsCommand(name: 'check:ecosystem', description: 'Compare installed KaririCode packages with the Spec V4.3.3 / ARFA 1.3 line')]
final class CheckEcosystemCommand implements Command
{
    public string $name {
        get => 'check:ecosystem';
    }

    public string $description {
        get => 'Compare installed KaririCode packages with the Spec V4.3.3 / ARFA 1.3 line';
    }

    /**
     * Lowest Packagist release of each package that the Spec V4.3.3 /
     * ARFA 1.3 line works with (contract 2.12.0: console 4.6 and
     * property-inspector 3.0 require it). A package joins the list when its
     * release for the line is published; until then it is not judged.
     */
    private const array MINIMUM_VERSIONS = [
        'kariricode/contract'           => '2.14.1',
        'kariricode/exception'          => '3.0.0',
        'kariricode/class-discovery'    => '2.0.0',
        'kariricode/property-inspector' => '3.0.0',
        'kariricode/processor-pipeline' => '3.0.0',
        'kariricode/cache'              => '4.1.0',
        'kariricode/console'            => '7.1.0',
        'kariricode/router'             => '6.0.3',
        'kariricode/database'           => '4.4.0',
    ];

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addOption(new OptionDescriptor(
            name: 'profile',
            description: 'Optional exact graph check: orders-v1',
            default: '',
        ));
        $definition->addOption(new OptionDescriptor(
            name: 'json',
            description: 'Output as JSON',
            acceptsValue: false,
            default: false,
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $profile = InputValue::text(input: $input, option: 'profile', default: '');
        if ($profile === OrdersProfile::NAME) {
            return OrdersProfile::check(path: (string) getcwd() . '/composer.lock', json: InputValue::flag($input, 'json'), output: $output);
        }
        if ($profile !== '') {
            $output->writeln(InputValue::flag($input, 'json')
                ? '{"error":"Unknown profile. Use orders-v1."}'
                : 'Unknown profile. Use orders-v1.');

            return ExitCode::Invalid;
        }

        $json      = InputValue::flag($input, 'json');
        $installed = $this->readLock($output, $json);

        if ($installed === null) {
            return ExitCode::Failure;
        }

        $results = $this->compare($installed);
        $failed  = count(array_filter($results, static fn(array $row): bool => $row['status'] === 'OUTDATED' || $row['status'] === 'UNKNOWN'));

        if ($json) {
            $output->writeln(json_encode(
                $results,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ));

            return $failed > 0 ? ExitCode::Failure : ExitCode::Success;
        }

        $this->renderTable($results, $output);
        $output->writeln($failed === 0
            ? '<info>✓ All comparable packages meet their minimum. DEV is not verified.</info>'
            : "<e>✗ {$failed} package(s) below the minimum or unknown to this CLI.</e>");

        return $failed === 0 ? ExitCode::Success : ExitCode::Failure;
    }

    /** @return array<string, string>|null null once the problem has been reported */
    private function readLock(Output $output, bool $json): ?array
    {
        $lockFile = (string) getcwd() . '/composer.lock';

        if (!is_file($lockFile)) {
            self::lockError(output: $output, json: $json, message: 'composer.lock not found — run from the project root after composer install.');

            return null;
        }

        $raw = is_readable($lockFile) ? file_get_contents($lockFile) : false;
        if ($raw === false) {
            self::lockError(output: $output, json: $json, message: 'composer.lock is not readable.');

            return null;
        }

        try {
            /** @var mixed $lock */
            $lock = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            self::lockError(output: $output, json: $json, message: 'composer.lock is not valid JSON.');

            return null;
        }

        $installed = $lock instanceof \stdClass ? self::installedVersions($lock) : null;
        if ($installed === null) {
            self::lockError(output: $output, json: $json, message: 'composer.lock has an unexpected structure.');

            return null;
        }
        if (!array_any($installed, static fn(string $version, string $name): bool => str_starts_with($name, 'kariricode/'))) {
            self::lockError(output: $output, json: $json, message: 'composer.lock contains no KaririCode packages.');

            return null;
        }

        return $installed;
    }

    private static function lockError(Output $output, bool $json, string $message): void
    {
        $output->writeln($json ? json_encode(['error' => $message], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : '<e>' . $message . '</e>');
    }

    /**
     * @param  array<string, string> $installed
     * @return list<array{package: string, installed: string, minimum: string, status: string}>
     */
    private function compare(array $installed): array
    {
        $results = [];

        $known = self::MINIMUM_VERSIONS + array_intersect_key(OrdersProfile::REQUIRED, $installed);
        foreach ($known as $package => $minimum) {
            $version   = $installed[$package] ?? null;
            $results[] = [
                'package'   => $package,
                'installed' => $version ?? '—',
                'minimum'   => $minimum,
                'status'    => $this->evaluate($version, $minimum),
            ];
        }

        foreach (array_diff_key($installed, $known) as $name => $version) {
            if (str_starts_with($name, 'kariricode/')) {
                $results[] = ['package' => $name, 'installed' => $version, 'minimum' => '—', 'status' => 'UNKNOWN'];
            }
        }

        return $results;
    }

    // ── Private ──────────────────────────────────────────────────────────

    /** OK | OUTDATED | DEV (branch install, not comparable) | NOT INSTALLED (optional) */
    private function evaluate(?string $version, string $minimum): string
    {
        return match (true) {
            $version === null                                                    => 'NOT INSTALLED',
            str_starts_with($version, 'dev-') || str_ends_with($version, '-dev') => 'DEV',
            version_compare($version, $minimum, '>=')                            => 'OK',
            default                                                              => 'OUTDATED',
        };
    }

    /** @return array<string, string>|null */
    private static function installedVersions(\stdClass $lock): ?array
    {
        /** @var mixed $packages */
        $packages = $lock->packages ?? null;
        /** @var mixed $dev */
        $dev = property_exists($lock, 'packages-dev') ? $lock->{'packages-dev'} : [];
        if (!is_array($packages) || !array_is_list($packages) || !is_array($dev) || !array_is_list($dev)) {
            return null;
        }

        return self::indexPackages([...$packages, ...$dev]);
    }

    /**
     * @param list<mixed> $packages
     * @return array<string, string>|null
     */
    private static function indexPackages(array $packages): ?array
    {
        /** @var array<string, string> $index */
        $index = [];
        foreach ($packages as $package) {
            if (!$package instanceof \stdClass) {
                return null;
            }
            $entry   = (array) $package;
            $name    = $entry['name'] ?? null;
            $version = $entry['version'] ?? null;
            if (!is_string($name) || !is_string($version)) {
                return null;
            }
            if (!str_contains($name, '/') || trim($version) === '') {
                return null;
            }
            $version = ltrim($version, 'v');
            if ($version === '') {
                return null;
            }
            $index[$name] = $version;
        }

        return $index;
    }

    /** @param list<array{package:string,installed:string,minimum:string,status:string}> $results */
    private function renderTable(array $results, Output $output): void
    {
        $output->writeln('');
        $output->writeln('  <comment>KaririCode Ecosystem — Spec V4.3.3 / ARFA 1.3 line</comment>');
        $output->writeln('  ' . str_repeat('─', 70));
        $output->writeln(sprintf('  %-40s %-12s %-12s %s', 'PACKAGE', 'INSTALLED', 'MINIMUM', 'STATUS'));
        $output->writeln('  ' . str_repeat('─', 70));

        foreach ($results as $row) {
            $tag = match ($row['status']) {
                'OK'       => 'info',
                'OUTDATED' => 'e',
                default    => 'comment',
            };

            // mb_str_pad: "—" is one column but three bytes, and sprintf()
            // pads by bytes, which shifted the MINIMUM column.
            $output->writeln('  ' . mb_str_pad($row['package'], 40) . ' ' . mb_str_pad($row['installed'], 12)
                . ' ' . mb_str_pad($row['minimum'], 12) . " <{$tag}>{$row['status']}</{$tag}>");
        }

        $output->writeln('');
    }
}
