<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Check;

use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;

/**
 * Exact lock evidence for the orders example. Package minima provide
 * diagnostics only. A newer release is not evidence of a tested graph.
 *
 * Preconditions: $path is the project's composer.lock.
 * Thread-safety: stateless.
 * Side effects: reads the lock once and writes to Output.
 *
 * Example:
 *   OrdersProfile::check('composer.lock', true, $output);
 *
 * References: integration/orders, Specification 4.6.1, ARFA 1.3 Core.
 *
 * @see https://github.com/KaririCode-PHP/examples/tree/bbac46d73222cf456b6c3fbe09fdce46740bbca2/evidence/framework-orders
 * @internal
 */
final class OrdersProfile
{
    public const string NAME     = 'orders-v1';
    public const string MANIFEST = '890444027af36abafb04abf41b1de923bc711ead1aab9feea9a110ddef2482fd';

    private const array LOCKS = [
        '672ee1fe24499d493c81874481b25b120b0ab074e22d9493d33e40f5cbedf2e7' => 'locked',
        'af912a385b92a732f490d248822b0f46836a68f956ebe6d86b4c0c91e64a0214' => 'lowest',
    ];

    public const array REQUIRED = [
        'kariricode/contract'             => '2.16.0',
        'kariricode/dependency-injection' => '5.4.0',
        'kariricode/exception'            => '3.0.0',
        'kariricode/framework'            => '6.6.0',
        'kariricode/http'                 => '6.3.0',
        'kariricode/property-inspector'   => '4.1.1',
        'kariricode/router'               => '6.0.3',
        'kariricode/sanitizer'            => '3.3.0',
        'kariricode/transformer'          => '4.3.0',
        'kariricode/validator'            => '5.1.0',
    ];

    public static function check(string $path, bool $json, Output $output): ExitCode
    {
        $raw     = self::read($path);
        $digest  = $raw === false ? null : hash('sha256', $raw);
        $variant = self::LOCKS[$digest ?? ''] ?? null;
        $issues  = self::diagnose($raw);
        $action  = $variant === null ? 'Restore a tested composer.lock or validate the new graph in CI.' : 'Lock matched.';
        $report  = [
            'profile'        => self::NAME,
            'manifestSha256' => self::MANIFEST,
            'path'           => $path,
            'lockSha256'     => $digest,
            'variant'        => $variant,
            'issues'         => $issues,
            'action'         => $action,
        ];
        if ($json) {
            $output->writeln(json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        } else {
            $output->writeln(self::NAME . ' ' . $path . ' ' . ($variant ?? 'UNVERIFIED') . ' ' . $action);
            foreach ($issues as $package => $reason) {
                $output->writeln($package . ' ' . $reason);
            }
        }

        return $variant !== null && $issues === [] ? ExitCode::Success : ExitCode::Failure;
    }

    private static function read(string $path): string|false
    {
        return is_file($path) && is_readable($path) ? file_get_contents($path) : false;
    }

    /** @return array<string,string> */
    private static function diagnose(string|false $raw): array
    {
        if ($raw === false) {
            return ['composer.lock' => 'MISSING'];
        }
        $lock = json_decode($raw, true);
        if (!is_array($lock) || !isset($lock['packages']) || !is_array($lock['packages']) || !array_is_list($lock['packages'])) {
            return ['composer.lock' => 'INVALID'];
        }
        return self::missingOrInvalid($lock['packages']);
    }

    /**
     * @param list<mixed> $packages
     * @return array<string,string>
     */
    private static function missingOrInvalid(array $packages): array
    {
        $issues = array_fill_keys(array_keys(self::REQUIRED), 'MISSING');
        foreach ($packages as $entry) {
            if (!is_array($entry) || !isset($entry['name'], $entry['version']) || !is_string($entry['name']) || !is_string($entry['version'])) {
                return ['composer.lock' => 'INVALID'];
            }
            $name = $entry['name'];
            if (!str_starts_with($name, 'kariricode/')) {
                continue;
            }
            unset($issues[$name]);
            $reason = self::issue($name, $entry['version']);
            if ($reason !== null) {
                $issues[$name] = $reason;
            }
        }

        return $issues;
    }

    private static function issue(string $name, string $version): ?string
    {
        $minimum = self::REQUIRED[$name] ?? null;

        return match (true) {
            $minimum === null                                                  => 'UNKNOWN',
            str_starts_with($version, 'dev-'), str_ends_with($version, '-dev') => 'DEV',
            version_compare(ltrim($version, 'v'), $minimum, '<')               => 'OUTDATED',
            default                                                            => null,
        };
    }
}
