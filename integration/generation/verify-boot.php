<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Application\BootReport;
use KaririCode\Framework\Exception\BootFailedException;

// Run only by verify.php, against its disposable generated application: the order of
// its boot, a boot that fails and the next one, and the compiled container against
// the one that is not.
const FIXTURES = [
    'config/packages/generation-boot-proof.php' => <<<'PHP'
    <?php

    use KaririCode\Contract\DI\BindableContainer;
    use KaririCode\Contract\DI\ServiceProvider;

    if (!class_exists(BootProofFirst::class, false)) {
        abstract class BootProof implements ServiceProvider
        {
            /** @var list<string> */
            public static array $log = [];
            public static int $failures = 0;

            public function register(BindableContainer $container): void
            {
                self::$log[] = 'register ' . static::class;
                $container->instance(static::class, $this);
            }

            public function boot(): void
            {
                self::$log[] = 'boot ' . static::class;
            }
        }
        final class BootProofFirst extends BootProof {}
        final class BootProofSecond extends BootProof
        {
            public function boot(): void
            {
                parent::boot();
                self::$failures-- > 0 && throw new RuntimeException('a server is away');
            }
        }
        final class BootProofThird extends BootProof {}
    }

    return static fn (): array => ['providers' => [new BootProofFirst(), new BootProofSecond(), new BootProofThird()]];
    PHP,
    'src/BootProof/Counter.php' => <<<'PHP'
    <?php

    namespace App\BootProof;

    use KaririCode\Configurator\Configuration;
    use KaririCode\DependencyInjection\Attribute\Singleton;

    #[Singleton]
    final readonly class Counter
    {
        public function __construct(public Configuration $settings) {}
    }
    PHP,
    'src/BootProof/Report.php' => <<<'PHP'
    <?php

    namespace App\BootProof;

    use KaririCode\DependencyInjection\Attribute\Singleton;
    use Psr\Clock\ClockInterface;
    use Psr\Log\LoggerInterface;

    #[Singleton]
    final class Report
    {
        public string $name;

        public function __construct(public readonly Counter $counter, public readonly ClockInterface $clock, public readonly ?LoggerInterface $logger = null)
        {
            $this->name = strtoupper($counter->settings->getString('app.name'));
        }
    }
    PHP,
    'src/BootProof/Line.php' => <<<'PHP'
    <?php

    namespace App\BootProof;

    use KaririCode\DependencyInjection\Attribute\Transient;

    #[Transient]
    final readonly class Line
    {
        public function __construct(public Report $report, public Counter $counter) {}
    }
    PHP,
];
const COMPILED = 'var/cache/container.php';

function check(bool $condition, string $failure): void
{
    $condition || throw new RuntimeException($failure);
}

/** The object and what it holds; one that was met before is its number. */
function describe(mixed $value, SplObjectStorage $seen = new SplObjectStorage()): mixed
{
    if (!is_object($value)) {
        return is_scalar($value) ? $value : get_debug_type($value);
    }
    if ($seen->offsetExists($value)) {
        return '#' . $seen[$value];
    }
    $seen[$value] = $seen->count();
    $properties = str_starts_with($value::class, 'App\\') ? get_object_vars($value) : [];

    return [$value::class, array_map(static fn(mixed $property): mixed => describe($property, $seen), $properties)];
}

/** @param list<string> $arguments */
function start(array $arguments): mixed
{
    $process = proc_open([PHP_BINARY, ...$arguments], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes);
    check(is_resource($process), 'Could not start PHP.');

    return [$process, $pipes[1]];
}

function finish(mixed $started): array
{
    $said = (string) stream_get_contents($started[1]);

    return [proc_close($started[0]), $said];
}

chdir($argv[1]);
require 'vendor/autoload.php';

if (($argv[2] ?? '') === 'graph') {
    $container = (require 'config/container.php')['container'];
    $line = $container->get(App\BootProof\Line::class);
    check($line !== $container->get(App\BootProof\Line::class) && $line->report === $container->get(App\BootProof\Report::class), 'The lifetimes are not those declared.');
    echo json_encode([describe($line), describe($container->get(App\BootProof\Report::class))], JSON_THROW_ON_ERROR);
    exit;
}

check(!is_file(COMPILED), 'Unexpected compiled container.');
try {
    foreach (FIXTURES as $path => $content) {
        check(!file_exists($path), 'Unexpected preexisting fixture ' . $path);
        is_dir(dirname($path)) || mkdir(dirname($path), recursive: true);
        file_put_contents($path, $content . "\n");
    }

    $first = require 'config/container.php';
    $registered = ['register BootProofFirst', 'register BootProofSecond', 'register BootProofThird'];
    check(BootProof::$log === [...$registered, 'boot BootProofFirst', 'boot BootProofSecond', 'boot BootProofThird'], 'Providers in another order: ' . implode(', ', BootProof::$log));
    $providers = $first['container']->get(BootReport::class)->providers;
    check(array_slice($providers, -3) === [BootProofFirst::class, BootProofSecond::class, BootProofThird::class], 'The providers of the packages are not the last: ' . implode(', ', $providers));

    BootProof::$log = [];
    BootProof::$failures = 1;
    try {
        require 'config/container.php';
        check(false, 'Expected the boot to fail with its provider.');
    } catch (BootFailedException $failure) {
        check($failure->getPrevious()?->getMessage() === 'a server is away', 'Expected the cause of the failure.');
    }
    check(BootProof::$log === [...$registered, 'boot BootProofFirst', 'boot BootProofSecond'], 'Expected nothing to boot after the failure: ' . implode(', ', BootProof::$log));

    $second = require 'config/container.php';
    foreach ([Application::class, BootReport::class, BootProofFirst::class, App\BootProof\Report::class] as $service) {
        check($first['container']->get($service) !== $second['container']->get($service), "Two boots share $service.");
    }
    check(is_file('var/packages.json'), 'The providers of the packages are read again on each boot.');
    unlink('var/packages.json');
    mkdir('var/packages.json');
    $unwritable = require 'config/container.php';
    rmdir('var/packages.json');
    check($unwritable['container']->get(BootReport::class)->providers === $providers, 'With var/ read only the application boots other providers.');

    foreach (['config/container.php', 'config/http.php'] as $file) {
        $left = (static function () use ($file): array {
            require $file;

            return array_diff(array_keys(get_defined_vars()), ['file']);
        })();
        check($left === [], "{$file} writes over the variables of who requires it: " . implode(', ', $left));
    }
    echo "Generated boot verified: its order, a failure, the boot after it, a var/ that is read only and its variables.\n";

    $scanned = finish(start([__FILE__, $argv[1], 'graph']));
    check($scanned[0] === 0, 'The scanned container failed: ' . $scanned[1]);
    $digests = [];
    for ($i = 0; $i < 2; ++$i) {
        [$status, $said] = finish(start(['bin/console', 'container:compile']));
        check($status === 0, 'Expected container:compile to succeed: ' . $said);
        $digests[] = hash_file('sha256', COMPILED);
    }
    check($digests[0] === $digests[1], 'Compiling again from the compiled container gives another file.');
    check(finish(start([__FILE__, $argv[1], 'graph'])) === $scanned, 'The compiled container gives other objects than the scanned one.');

    // Requests while deployments replace the file.
    for ($round = 0; $round < 10; ++$round) {
        $started = [start(['bin/console', 'container:compile'])];
        for ($request = 0; $request < 5; ++$request) {
            $started[] = start([__FILE__, $argv[1], 'graph']);
        }
        foreach ($started as $process) {
            [$status, $said] = finish($process);
            check($status === 0, 'A boot failed while the container was compiled again: ' . $said);
        }
    }
    check(glob(dirname(COMPILED) . '/*.tmp') === [] && hash_file('sha256', COMPILED) === $digests[0], 'Compiling at the same time left something behind.');
    echo "Generated container verified: compiled as scanned, and replaced under fifty boots.\n";
} finally {
    array_map(unlink(...), array_filter([...array_keys(FIXTURES), COMPILED], is_file(...)));
    is_dir('src/BootProof') && rmdir('src/BootProof');
}
