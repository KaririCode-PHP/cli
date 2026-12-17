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
 * @see https://github.com/KaririCode-PHP/examples/tree/c5b7e0f5fd98e9c4cc102ab8b6fc1a80701f7b44/framework-orders
 * @internal
 */
final class OrdersProfile
{
    public const string NAME     = 'orders-v1';
    public const string MANIFEST = '890444027af36abafb04abf41b1de923bc711ead1aab9feea9a110ddef2482fd';

    private const array LOCKS = [
        '081cc25e12a97502b6cd5a8e6df2befc7650d80750dfe9230d50ff5d31028400' => 'locked',
        '6fa5e874ce5f10943980e6d32e49eb4895b4d6b5bdd3d719a5d62116ecf25905' => 'locked',
        '0428bf851f03b8e634374d71e791de7092965c0f27a4b9d6e1bddb967dfa85cc' => 'lowest',
    ];

    public const array REQUIRED = [
        'kariricode/contract'             => '2.14.1',
        'kariricode/dependency-injection' => '4.0.0',
        'kariricode/exception'            => '2.1.0',
        'kariricode/framework'            => '4.4.0',
        'kariricode/http'                 => '4.2.0',
        'kariricode/property-inspector'   => '3.0.0',
        'kariricode/router'               => '4.2.0',
        'kariricode/sanitizer'            => '2.2.0',
        'kariricode/transformer'          => '3.2.0',
        'kariricode/validator'            => '3.2.0',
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
