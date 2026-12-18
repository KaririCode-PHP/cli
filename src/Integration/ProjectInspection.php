<?php

declare(strict_types=1);

namespace KaririCode\Cli\Integration;

use KaririCode\Cli\Contract\BindingSource;
use KaririCode\Cli\Contract\RouteSource;
use KaririCode\Cli\Core\Command\Inspect\InspectContainerCommand;
use KaririCode\Cli\Core\Command\Inspect\InspectRouterCommand;
use KaririCode\Cli\Core\Inspector\ContainerInspector;
use KaririCode\Cli\Core\Inspector\RouterInspector;
use KaririCode\Cli\Core\Template\OutputRenderer;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Core\Input\ArgvInput;
use KaririCode\Console\Core\Output\ConsoleOutput;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Contract\DI\BindableContainer;

/**
 * Dispatches inspection through adapters provided by an explicitly selected project.
 *
 * Preconditions: the operator trusts the project; effective mode executes PHP.
 * Thread-safety: this boundary runs once in a dedicated CLI process.
 * Side effects: emits diagnostics; effective mode loads the selected adapter.
 * Example: kcli --project=. inspect:container --declared
 * References: ADR-011, CLI adapter ports and component boundaries.
 *
 * @see https://www.php.net/manual/en/function.require.php
 * @internal
 */
final class ProjectInspection
{
    private const string ADAPTER = 'kariri.inspect.php';

    /** @param list<string> $tokens */
    public static function dispatch(string $root, array $tokens): int
    {
        $command = $tokens[0] ?? '';
        $port    = match ($command) {
            'inspect:container' => BindingSource::class,
            'inspect:router'    => RouteSource::class,
            default             => null,
        };
        if ($port === null) {
            return self::fail('Project mode only accepts inspect:container or inspect:router.', 2);
        }
        if (array_intersect(['--help', '-h', '--version', '-V'], $tokens) !== []) {
            return CliServiceProvider::buildApplication()->dispatch(new ArgvInput($tokens), new ConsoleOutput());
        }
        if (in_array('--declared', $tokens, true)) {
            return $tokens === [$command, '--declared']
                ? self::declared($root)
                : self::fail('Use --declared by itself after the inspection command.', 2);
        }

        return self::effective(root: $root, tokens: $tokens, port: $port);
    }

    private static function declared(string $root): int
    {
        $present = self::adapter($root) !== null;
        echo json_encode(['ok' => $present, 'mode' => 'declared', 'boot' => 'not-run',
            'adapter'          => self::ADAPTER], JSON_THROW_ON_ERROR), PHP_EOL;

        return $present ? 0 : 2;
    }

    /**
     * @param list<string> $tokens
     * @param class-string<BindingSource|RouteSource> $port
     */
    private static function effective(string $root, array $tokens, string $port): int
    {
        $file = self::adapter($root);
        if ($file === null) {
            return self::fail('No local inspection adapter. Choose an explicit trusted project root.', 2);
        }

        $container = self::load($file);
        if ($container === null) {
            return self::fail('The project inspection adapter did not return bindings cleanly.', 1);
        }
        $command = self::resolve($container, $port);
        if ($command === null) {
            return self::fail('This project does not provide the requested inspection capability.', 2);
        }

        $application = ConsoleServiceProvider::buildApplication('KaririCode CLI');
        $application->add($command);

        return $application->dispatch(new ArgvInput($tokens), new ConsoleOutput());
    }

    /** @param class-string<BindingSource|RouteSource> $port */
    private static function resolve(BindableContainer $container, string $port): ?Command
    {
        if (!$container->has($port)) {
            return null;
        }

        /** @var mixed $source */
        $source   = $container->get($port);
        $renderer = new OutputRenderer();

        return match (true) {
            $port === BindingSource::class && $source instanceof BindingSource
                => new InspectContainerCommand(new ContainerInspector($source), $renderer),
            $port === RouteSource::class && $source instanceof RouteSource
                    => new InspectRouterCommand(new RouterInspector($source), $renderer),
            default => null,
        };
    }

    private static function adapter(string $root): ?string
    {
        if ($root === '' || str_contains($root, '://')) {
            return null;
        }
        $directory = realpath($root);
        if ($directory === false || !is_dir($directory)) {
            return null;
        }
        $file = $directory . DIRECTORY_SEPARATOR . self::ADAPTER;

        return !is_link($file) && is_file($file) && is_readable($file) ? $file : null;
    }

    private static function load(string $file): ?BindableContainer
    {
        ob_start();
        try {
            // The path has already been checked against the explicitly chosen project root.
            /** @psalm-suppress UnresolvableInclude Psalm resolves only include paths it can read in the code; this one is the project's adapter, found at run time (E-077). */
            /** @var mixed $value */
            $value = (static fn(string $adapter): mixed => require $adapter)($file);

            return $value instanceof BindableContainer && ob_get_length() === 0 ? $value : null;
        } finally {
            ob_end_clean();
        }
    }

    private static function fail(string $reason, int $code): int
    {
        fwrite(STDERR, $reason . PHP_EOL);

        return $code;
    }
}
