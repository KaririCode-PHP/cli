<?php

declare(strict_types=1);

namespace KaririCode\Cli\Contract;

use KaririCode\Cli\ValueObject\RouteEntry;

/**
 * Lists the application's routes for inspect:router.
 *
 * ARFA 1.3: P4 (protocol agnosticism). Spec V4.3.3: CLI-owned port that the
 * application or an adapter package implements (§31; ADR-011).
 *
 * Preconditions: routes are registered before the CLI runs.
 * Thread-safety: implementation-defined; the CLI calls it from one fiber.
 * Side effects: implementation-defined; the CLI only reads the result.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Contract\RouteSource;
 * use KaririCode\Cli\Core\Inspector\RouterInspector;
 * use KaririCode\Cli\ValueObject\RouteEntry;
 *
 * $source = new class implements RouteSource {
 *     public function routes(): iterable
 *     {
 *         yield new RouteEntry('GET', '/orders', 'OrderController::list', 'orders.list');
 *     }
 * };
 *
 * $result = (new RouterInspector($source))->inspect();
 *
 * assert($result->summary === ['total' => 1, 'GET' => 1]);
 * ```
 *
 * References: ADR-011 (component boundaries).
 * @see https://www.php.net/manual/en/language.oop5.interfaces.php
 *
 * @api
 */
interface RouteSource
{
    /** @return iterable<RouteEntry> */
    public function routes(): iterable;
}
