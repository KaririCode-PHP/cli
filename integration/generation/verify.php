<?php

declare(strict_types=1);

// CLI-only CI harness for a disposable Linux workspace, not an installed command.
const CLI = __DIR__ . '/../../bin/kcli';
const SNAPSHOT = __DIR__ . '/minimal.snapshot.json';
const API_SNAPSHOT = __DIR__ . '/api.snapshot.json';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param list<string> $command */
function run(array $command, string $directory, string $stdout = '/dev/null'): void
{
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => $stdout === '/dev/stdout' ? STDOUT : ['file', $stdout, 'w'], 2 => STDERR], $pipes, $directory);
    check(is_resource($process), 'Could not start ' . $command[0]);
    $status = proc_close($process);
    check($status === 0, implode(' ', $command) . " exited with status $status");
}

/**
 * @param list<string> $excluded Installed outputs verified separately.
 * @return array<string, string>
 */
function snapshot(string $root, array $excluded = []): array
{
    $files = [];
    $tree = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    $filter = new RecursiveCallbackFilterIterator(
        $tree,
        static fn(SplFileInfo $file): bool => !in_array(substr($file->getPathname(), strlen($root) + 1), $excluded, true),
    );
    $iterator = new RecursiveIteratorIterator($filter);

    foreach ($iterator as $file) {
        $relative = substr($file->getPathname(), strlen($root) + 1);
        check(!$file->isLink() && $file->isFile(), "Unexpected generated entry: $relative");
        $hash = hash_file('sha256', $file->getPathname());
        check(is_string($hash), "Could not read generated file: $relative");
        $files[$relative] = $hash;
    }

    ksort($files, SORT_STRING);

    return $files;
}

function removeTree(string $root): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($iterator as $entry) {
        if (!$entry->isLink() && $entry->isDir()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }

    rmdir($root);
}

function verifyHttp(string $project, string $log, bool $api = false): void
{
    // Run the installed-app command without a shell, in its own process group.
    // Port 8000 must be free so another process cannot satisfy the probe.
    $port = @stream_socket_server('tcp://127.0.0.1:8000');
    check(is_resource($port), 'Port 8000 must be available to test kcli serve.');
    fclose($port);

    $server = proc_open(
        ['setsid', PHP_BINARY, CLI, 'serve'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['redirect', 1]],
        $pipes,
        $project,
    );
    check(is_resource($server), 'Could not start kcli serve.');
    $pid = proc_get_status($server)['pid'];

    try {
        $deadline = hrtime(true) + 10_000_000_000;

        $ready = false;
        do {
            check(proc_get_status($server)['running'], "kcli serve stopped:\n" . file_get_contents($log));
            $probe = @stream_socket_client('tcp://127.0.0.1:8000', timeout: 0.25);
            if (is_resource($probe)) {
                fclose($probe);
                $ready = true;
                break;
            }
            usleep(50_000);
        } while (hrtime(true) < $deadline);

        check($ready, "Server did not become ready:\n" . file_get_contents($log));
        $curl = ['curl', '--fail', '--silent', '--show-error', '--max-time', '5',
            '--output', $log . '.body', '--write-out', '%{http_code}'];
        run([...$curl, 'http://127.0.0.1:8000/health'], $project, $log . '.status');
        check(file_get_contents($log . '.status') === '200', 'Expected HTTP 200 on /health.');
        check(file_get_contents($log . '.body') === '{"status":"ok"}', 'Unexpected /health response.');
        if ($api) {
            run([...$curl, '-H', 'Accept: application/hal+json', 'http://127.0.0.1:8000/books'], $project, $log . '.status');
            check(file_get_contents($log . '.status') === '200', 'Expected HTTP 200 on /books.');
            $body = json_decode((string) file_get_contents($log . '.body'), true, flags: JSON_THROW_ON_ERROR);
            check(($body['_embedded']['books'][0]['sku'] ?? null) === 'BOOK-01', 'Expected the catalog in a HAL collection.');
            echo "Generated API passed /health and /books.\n";
        } else {
            run([...$curl, '-H', 'Content-Type: application/json', '-d', '{"email":" maria@example.com ","name":"Maria"}',
                'http://127.0.0.1:8000/subscriptions'], $project, $log . '.status');
            check(file_get_contents($log . '.status') === '200', 'Expected HTTP 200 on /subscriptions.');
            check(file_get_contents($log . '.body') === '{"email":"maria@example.com","name":"Maria"}', 'Unexpected subscription response.');
            echo "Generated server passed /health and /subscriptions.\n";
        }
    } finally {
        if (!posix_kill(-$pid, SIGTERM)) {
            proc_terminate($server);
        }
        proc_close($server);
    }
}

function verifyEnvironment(string $project): void
{
    $dotenv = $project . '/.env';
    $fixtures = [
        'config/packages/generation-environment-proof.php' => <<<'PHP'
        <?php

        use KaririCode\Configurator\Configuration;
        use KaririCode\Contract\Environment\EnvironmentResolver;

        return static function (EnvironmentResolver $environment, Configuration $settings): array {
            $GLOBALS['fixture'] = [...array_map($environment->get(...), ['FIXTURE_NAME', 'FIXTURE_URL', 'FIXTURE_GREETING']), $settings->get('fixture.name'), $settings->get('fixture.size')];

            return [];
        };
        PHP,
        'config/settings/generation-environment-proof.php' => "<?php\n\nreturn ['fixture' => ['name' => '\${FIXTURE_NAME:default}', 'size' => 'int:\${FIXTURE_SIZE:20}']];\n",
        'config/settings/generation-environment-proof.staging.php' => "<?php\n\nreturn ['fixture' => ['size' => 'int:\${FIXTURE_SIZE:30}']];\n",
    ];
    check(!file_exists($dotenv), 'Unexpected preexisting environment fixture.');
    // env(1), because proc_open() leaves out a variable whose value is empty.
    $command = ['env', '-u', 'APP_ENV', '-u', 'FIXTURE_NAME', '-u', 'FIXTURE_URL', '-u', 'FIXTURE_GREETING', '-u', 'FIXTURE_SIZE'];
    $file = "APP_ENV=local\nFIXTURE_NAME=file\nFIXTURE_URL=file\nFIXTURE_SIZE=5\nFIXTURE_GREETING=\"hello \${FIXTURE_NAME}\"\n";
    // .env, the process, and what the application must be given: its environment, three variables and two settings.
    $cases = [
        'nothing set' => [null, [], ['production', null, null, null, 'default', 20]],
        'the process alone' => [null, ['APP_ENV=staging', 'FIXTURE_URL=process'], ['staging', null, 'process', null, 'default', 30]],
        '.env alone' => [$file, [], ['local', 'file', 'file', 'hello file', 'file', 5]],
        'the process over .env' => [$file, ['APP_ENV=staging', 'FIXTURE_NAME=process', 'FIXTURE_SIZE=7'], ['staging', 'process', 'file', 'hello process', 'process', 7]],
        'an invalid environment of the process' => [$file, ['APP_ENV=prod'], 'FW_9303'],
        'an empty environment of the process' => [$file, ['APP_ENV='], 'FW_9303'],
        'an invalid environment of .env' => ["APP_ENV=prod\n", [], 'FW_9303'],
        'a setting of another type' => [$file, ['FIXTURE_SIZE=many'], 'CFG_2831'],
        'an empty setting that is a number' => [$file, ['FIXTURE_SIZE='], 'CFG_2831'],
    ];

    try {
        foreach ($fixtures as $path => $content) {
            check(!file_exists($project . '/' . $path), 'Unexpected preexisting fixture ' . $path);
            file_put_contents($project . '/' . $path, $content);
        }

        foreach ($cases as $name => [$content, $process, $expected]) {
            $content === null || file_put_contents($dotenv, $content);
            run([...$command, ...$process, PHP_BINARY, __DIR__ . '/verify-environment.php', $project, json_encode($expected, JSON_THROW_ON_ERROR), $name], $project, '/dev/stdout');
            $content === null || unlink($dotenv);
        }
    } finally {
        array_map(unlink(...), array_filter([$dotenv, ...array_map(static fn(string $path): string => $project . '/' . $path, array_keys($fixtures))], is_file(...)));
    }
}

/** A command that cannot be built, as one whose database is away, fails alone. */
function verifyConsole(string $project): void
{
    $package = $project . '/config/packages/generation-console-proof.php';
    check(!file_exists($package), 'Unexpected preexisting console fixture.');
    $console = static function (string $arguments) use ($project): array {
        exec('cd ' . escapeshellarg($project) . ' && ' . escapeshellarg(PHP_BINARY) . ' bin/console ' . $arguments . ' 2>&1', $lines, $status);

        return [$status, implode("\n", $lines)];
    };

    try {
        file_put_contents($package, <<<'PHP'
        <?php

        use KaririCode\Console\Attribute\AsCommand;
        use KaririCode\Console\Contract\Command;
        use KaririCode\Console\Contract\Input;
        use KaririCode\Console\Contract\InputDefinition;
        use KaririCode\Console\Contract\Output;
        use KaririCode\Console\Enum\ExitCode;

        #[AsCommand(name: 'fixture:away', description: 'Needs a server that is away', aliases: ['away'])]
        final class GenerationConsoleProof implements Command
        {
            public string $name { get => 'fixture:away'; }
            public string $description { get => 'Needs a server that is away'; }
            public function __construct() { throw new RuntimeException('the server is away'); }
            public function configure(InputDefinition $definition): void {}
            public function execute(Input $input, Output $output): ExitCode { return ExitCode::Success; }
        }

        return static fn (): array => ['commands' => [GenerationConsoleProof::class]];
        PHP);

        [$status, $said] = $console('list');
        check($status === 0 && str_contains($said, 'fixture:away') && str_contains($said, 'Needs a server that is away'), "Expected list to name every command, got $status: $said");
        [$status, $said] = $console('container:compile');
        check($status === 0, "Expected another command to run, got $status: $said");
        unlink($project . '/var/cache/container.php');
        [$status, $said] = $console('away');
        check($status === 1 && str_contains($said, '[CN_9002]') && !str_contains($said, 'Stack trace'), "Expected the command to fail alone, got $status: $said");
        echo "Generated console verified with a command that cannot be built.\n";
    } finally {
        unlink($package);
    }
}

/** The order of a boot, one that fails, the next one in the same process, and the compiled container. */
function verifyBoot(string $project): void
{
    run([PHP_BINARY, __DIR__ . '/verify-boot.php', $project], $project, '/dev/stdout');
}

function verifyErrorResponse(string $project): void
{
    $routes = $project . '/config/routes.php';
    $original = (string) file_get_contents($routes);
    $package = $project . '/config/packages/generation-error-proof.php';
    check(!file_exists($package), 'Unexpected preexisting failure fixture.');

    try {
        file_put_contents($routes, rtrim(rtrim($original), ';') . <<<'PHP'

            ->get('/generation-test-failure', static function (): never {
                throw new class('internal-fixture-exception') extends RuntimeException {};
            });

        PHP);
        file_put_contents($package, <<<'PHP'
        <?php

        use KaririCode\Contract\DI\BindableContainer;
        use KaririCode\Contract\DI\ServiceProvider;
        use Psr\Log\AbstractLogger;
        use Psr\Log\LoggerInterface;

        return static fn (): array => ['providers' => [new class implements ServiceProvider {
            public function register(BindableContainer $container): void
            {
                $mode = getenv('KCLI_GENERATION_FIXTURE_LOGGER');
                if ($mode === 'fallback') {
                    return;
                }
                $container->instance(LoggerInterface::class, new class($mode === 'logger-failure') extends AbstractLogger {
                    public function __construct(private readonly bool $fails) {}
                    public function log($level, string|Stringable $message, array $context = []): void
                    {
                        if ($this->fails) {
                            throw new RuntimeException('internal-fixture-logger');
                        }
                        error_log('fixture-psr3 ' . $message . ' ' . json_encode($context, JSON_THROW_ON_ERROR));
                    }
                });
            }

            public function boot(): void {}
        }]];
        PHP);
        foreach (['fallback', 'logger', 'logger-failure'] as $mode) {
            run([PHP_BINARY, __DIR__ . '/verify-error-response.php', $project, $mode], $project);
        }
        echo "Generated error responses and safe PSR-3/fallback reporting verified.\n";
    } finally {
        unlink($package);
        file_put_contents($routes, $original);
    }
}

function verifyMandatorySecurity(string $project, string $work): void
{
    $model = json_decode((string) file_get_contents($project . '/security/providers.example.json'), true, flags: JSON_THROW_ON_ERROR);
    check($model['required'] === ['composer-audit', 'composer-audit-toolchain', 'gitleaks', 'psalm-taint', 'semgrep', 'semgrep-config'],
        'The owner example must list all required providers.');
    check(array_unique(array_column($model['providers'], 'sha256')) === ['REVIEW_REQUIRED'],
        'The scaffold must not claim approved executable digests.');
    check(parse_ini_file($project . '/security/owner.env.example', false, INI_SCANNER_RAW) === [
        'KCODE_ASVS_CONFIG_SHA256' => '', 'KCODE_ASVS_POLICY_SHA256' => '',
    ], 'The owner environment example must contain blank pins.');
    check(!file_exists($project . '/.env') && !file_exists($project . '/security/.env'), 'Scaffolding must not activate owner inputs.');

    $environment = array_filter(getenv(), static fn(string $name): bool => !str_starts_with($name, 'KCODE_ASVS_'), ARRAY_FILTER_USE_KEY);
    rejectSecurity($project, $work, $environment, ['--', '--only=composer-audit'], 'use composer security without bypass or provider-selection flags');

    run(['git', 'init', '-q'], $project);
    run(['git', 'add', '.'], $project);
    run(['git', '-c', 'user.name=Security Fixture', '-c', 'user.email=scaffold@example.invalid', '-c', 'commit.gpgsign=false',
        'commit', '-qm', 'Security fixture source'], $project);
    $owner = $work . '/asvs-owner';
    check(mkdir($owner, 0o700), 'Could not create the external ASVS fixture directory.');
    $defaults = [...$environment, 'KCODE_ASVS_OWNER_INPUTS_DIR' => $owner];
    rejectSecurity($project, $work, $defaults, [], 'a required ASVS owner file is unavailable');
    $projectEnv = $project . '/.env';
    file_put_contents($projectEnv, "KCODE_ASVS_CONFIG=/candidate-config.json\n");
    try {
        rejectSecurity($project, $work, $defaults, [], 'a required ASVS owner file is unavailable');
    } finally {
        unlink($projectEnv);
    }

    $config = $work . '/owner-config.json';
    $policy = $work . '/owner-policy.json';
    $directory = $work . '/guard-output';
    check(mkdir($directory, 0o700), 'Could not create the private fixture report directory.');
    // Deliberately incomplete fixture documents. No external tool is run.
    file_put_contents($config, '{"required":["composer-audit"]}');
    file_put_contents($policy, '{"minimum_blocking_severity":"medium"}');
    $trusted = [
        'KCODE_ASVS_CONFIG' => $config, 'KCODE_ASVS_CONFIG_SHA256' => hash_file('sha256', $config),
        'KCODE_ASVS_POLICY' => $policy, 'KCODE_ASVS_POLICY_SHA256' => hash_file('sha256', $policy),
        'KCODE_ASVS_EVIDENCE_DIR' => $directory,
    ];
    rejectSecurity($project, $work, [...$environment, ...$trusted], [], 'required provider composer-audit-toolchain');
    rejectSecurity($project, $work, [...$environment, ...$trusted, 'KCODE_ASVS_POLICY_SHA256' => str_repeat('0', 64)], [], 'an owner document did not match its independent digest');
    foreach ([basename($project) . '.config' => $config, 'policy' => $policy] as $stem => $file) {
        copy($file, $owner . '/' . $stem . '.json');
        file_put_contents($owner . '/' . $stem . '.sha256', hash_file('sha256', $file) . "\n");
    }
    rejectSecurity($project, $work, $defaults, [], 'required provider composer-audit-toolchain');
    file_put_contents($owner . '/.env', "KCODE_ASVS_POLICY=$policy\n");
    rejectSecurity($project, $work, $defaults, [], 'set both KCODE_ASVS_POLICY and KCODE_ASVS_POLICY_SHA256');
    file_put_contents($owner . '/.env', 'KCODE_ASVS_POLICY_SHA256=' . str_repeat('0', 64) . "\n", FILE_APPEND);
    rejectSecurity($project, $work, $defaults, [], 'an owner document did not match its independent digest');
    rejectSecurity($project, $work, [...$defaults, ...$trusted], [], 'required provider composer-audit-toolchain');
    file_put_contents($owner . '/.env', "KCODE_ASVS_POLICY=$policy\nKCODE_ASVS_POLICY_SHA256=" . hash_file('sha256', $policy) . "\n");
    rejectSecurity($project, $work, $defaults, [], 'required provider composer-audit-toolchain');
    rejectSecurity($project, $work, [...$defaults, 'KCODE_ASVS_POLICY' => $policy], [], 'set both KCODE_ASVS_POLICY and KCODE_ASVS_POLICY_SHA256');
    unlink($owner . '/policy.sha256');
    unlink($owner . '/' . basename($project) . '.config.sha256');
    $pins = [
        'KCODE_ASVS_CONFIG_SHA256' => hash_file('sha256', $config),
        'KCODE_ASVS_POLICY_SHA256' => hash_file('sha256', $policy),
    ];
    file_put_contents($owner . '/.env', "KCODE_ASVS_CONFIG_SHA256=" . $pins['KCODE_ASVS_CONFIG_SHA256'] . "\n"
        . "KCODE_ASVS_POLICY_SHA256=" . $pins['KCODE_ASVS_POLICY_SHA256'] . "\n");
    rejectSecurity($project, $work, $defaults, [], 'required provider composer-audit-toolchain');
    rejectSecurity($project, $work, [...$defaults, ...$pins, 'KCODE_ASVS_CONFIG_SHA256' => str_repeat('0', 64)], [], 'an owner document did not match its independent digest');
    unlink($owner . '/.env');
    rejectSecurity($project, $work, [...$defaults, ...$pins], [], 'required provider composer-audit-toolchain');
    file_put_contents($owner . '/' . basename($project) . '.config.sha256', $pins['KCODE_ASVS_CONFIG_SHA256'] . "\n");

    check(symlink($project . '/composer.lock', $owner . '/policy.sha256'), 'Could not link the untrusted pin fixture.');
    rejectSecurity($project, $work, $defaults, [], 'a required ASVS owner file is unavailable');

    check(scandir($directory) === ['.', '..'], 'An incomplete fixture produced a security report.');
    echo "Generated security gate refuses missing inputs, provider subsets, bypass flags and a mismatched policy.\n";
}

/** @param array<string,string|false> $environment @param list<string> $arguments */
function rejectSecurity(string $project, string $work, array $environment, array $arguments, string $reason): void
{
    $output = $work . '/mandatory-security.txt';
    $process = proc_open(
        ['composer', '--no-ansi', 'security', ...$arguments],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $output, 'w'], 2 => ['redirect', 1]],
        $pipes,
        $project,
        $environment,
    );
    check(is_resource($process), 'Could not start the generated security gate.');
    check(proc_close($process) === 2, 'Invalid owner inputs must leave security incomplete.');
    check(str_contains((string) file_get_contents($output), 'Security evidence incomplete: ' . $reason), 'Unexpected security gate diagnostic.');
}

function verifyGit(string $work): void
{
    $global = $work . '/git-config';
    $keys = ['GIT_CONFIG_GLOBAL', 'GIT_CONFIG_NOSYSTEM', 'GIT_DIR', 'GIT_INDEX_FILE'];
    $original = [];
    foreach ($keys as $key) {
        $original[$key] = getenv($key);
    }

    putenv('GIT_CONFIG_GLOBAL=' . $global);
    putenv('GIT_CONFIG_NOSYSTEM=1');

    try {
        file_put_contents($global, "[user]\n\tname = Scaffold Fixture\n\temail = scaffold@example.invalid\n");
        putenv('GIT_DIR=' . $work . '/do-not-use');
        putenv('GIT_INDEX_FILE=' . $work . '/do-not-use-index');
        run([PHP_BINARY, CLI, 'new', 'tracked', '--git', '--no-install'], $work, '/dev/stdout');
        putenv('GIT_DIR');
        putenv('GIT_INDEX_FILE');

        $project = $work . '/tracked';
        check(!file_exists($work . '/do-not-use') && !file_exists($work . '/do-not-use-index'), 'Git wrote outside the new project.');
        check(!is_dir($project . '/vendor'), 'Git-only mode installed dependencies.');
        run(['git', 'log', '-1', '--format=%an <%ae>%n%s'], $project, $work . '/git-message');
        check(trim((string) file_get_contents($work . '/git-message')) === "Scaffold Fixture <scaffold@example.invalid>\nInitialize KaririCode project", 'Unexpected initial commit.');
        run(['git', 'ls-files'], $project, $work . '/git-files');
        $files = file($work . '/git-files', FILE_IGNORE_NEW_LINES);
        check(is_array($files) && in_array('.env.example', $files, true) && !in_array('.env.local', $files, true), 'Unexpected environment files in the initial commit.');
        run(['git', 'check-ignore', '.env', '.env.local'], $project, $work . '/git-ignored');
        check(file($work . '/git-ignored', FILE_IGNORE_NEW_LINES) === ['.env', '.env.local'], 'Local environment files need to be ignored.');

        run([PHP_BINARY, CLI, 'new', 'installed', '--git', '--install'], $work);
        run(['git', 'ls-files'], $work . '/installed', $work . '/git-installed-files');
        $installed = file($work . '/git-installed-files', FILE_IGNORE_NEW_LINES);
        check(is_array($installed) && in_array('composer.lock', $installed, true), 'The installed app should commit its dependency lock.');
        check(array_filter($installed, static fn(string $path): bool => str_starts_with($path, 'vendor/')) === [], 'Vendor files must not be in Git.');

        file_put_contents($global, '');
        run([PHP_BINARY, CLI, 'new', 'uncommitted', '--git'], $work, $work . '/git-uncommitted');
        run(['git', 'status', '--porcelain=v2', '--branch'], $work . '/uncommitted', $work . '/git-status');
        check(str_starts_with((string) file_get_contents($work . '/git-status'), '# branch.oid (initial)'), 'Git should initialize without committing when there is no identity.');
        check(str_contains((string) file_get_contents($work . '/git-uncommitted'), 'no commit was created'), 'Missing identity should explain why no commit was made.');

        run([PHP_BINARY, CLI, 'new', 'untracked', '--no-git'], $work);
        check(!is_dir($work . '/untracked/.git'), '--no-git must not initialize Git.');
        echo "Git-only, Git with Composer, no-identity and disabled-Git paths verified.\n";
    } finally {
        foreach ($original as $key => $value) {
            putenv($value === false ? $key : $key . '=' . $value);
        }
    }
}

/** @param list<string> $arguments */
function verify(array $arguments, string $work): void
{
    $command = [PHP_BINARY, CLI, 'new', 'app'];
    $project = $work . '/app';

    run([...$command, '--install', '--git', '--dry-run'], $work);
    check(scandir($work) === ['.', '..'], 'Dry run changed the empty workspace.');
    run($command, $work, '/dev/stdout');
    $files = snapshot($project);
    $contents = json_encode($files, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

    if ($arguments === ['--update-snapshot']) {
        check(file_put_contents(SNAPSHOT, $contents) === strlen($contents), 'Could not update snapshot.');
        return;
    }

    $expected = json_decode((string) file_get_contents(SNAPSHOT), true, flags: JSON_THROW_ON_ERROR);
    $changed = array_diff_assoc($files, $expected) + array_diff_assoc($expected, $files);
    check($changed === [], 'Review scaffold snapshot differences: ' . implode(', ', array_keys($changed)));
    echo count($files) . " generated files match the snapshot.\n";

    if ($arguments === ['--measure']) {
        $samples = [];
        for ($i = -2; $i < 21; ++$i) {
            $start = hrtime(true);
            run([PHP_BINARY, CLI, 'new', 'probe-' . ($i + 2)], $work);
            if ($i >= 0) {
                $samples[] = round((hrtime(true) - $start) / 1_000_000, 3);
            }
        }

        $sorted = $samples;
        sort($sorted, SORT_NUMERIC);
        echo json_encode(['unit' => 'ms', 'median' => $sorted[10], 'p95' => $sorted[19], 'samples' => $samples], JSON_THROW_ON_ERROR) . "\n";
        return;
    }

    check(mkdir($work . '/git-fixtures', 0o700), 'Could not create Git fixtures.');
    verifyGit($work . '/git-fixtures');
    removeTree($work . '/git-fixtures');
    removeTree($project);
    run([...$command, '--install'], $work, '/dev/stdout');
    check(is_file($project . '/composer.lock'), 'Expected Composer to produce an application lock.');
    check(scandir($work) === ['.', '..', 'app'], 'An installed project left staging files behind.');
    foreach ($files as $path => $digest) {
        check(is_file($project . '/' . $path) && hash_file('sha256', $project . '/' . $path) === $digest, 'Installed scaffold differs at ' . $path);
    }
    verifyHttp($project, $work . '/serve.log');
    run(['composer', 'test'], $project, '/dev/stdout');
    verifyScaffoldMutation($project, $work);
    verifyQuality($project, $work);
    verifyEnvironment($project);
    verifyConsole($project);
    verifyBoot($project);
    verifyErrorResponse($project);
    verifyMandatorySecurity($project, $work);
    run([PHP_BINARY, __DIR__ . '/verify-packages.php', $project], $project, '/dev/stdout');
}

function verifyApi(string $work, bool $update = false): void
{
    run([PHP_BINARY, CLI, 'new', 'catalog', '--preset=api', '--dry-run'], $work);
    check(scandir($work) === ['.', '..'], 'API dry run changed the workspace.');
    run([PHP_BINARY, CLI, 'new', 'catalog', '--preset=api'], $work, '/dev/stdout');
    $project = $work . '/catalog';
    check(!is_dir($project . '/src/Flow/Subscribe'), 'The API did not replace the sample flow.');
    $recipes = json_decode((string) file_get_contents($project . '/kariricode.lock'), true, flags: JSON_THROW_ON_ERROR);
    check(isset($recipes['kariricode/openapi']['files']['tests/OpenApiExportTest.php']),
        'The API preset must install the published OpenAPI export test through its recipe.');
    $excluded = ['vendor', 'composer.lock', 'kariricode.lock'];
    foreach (['kariricode/openapi', 'kariricode/rest-api'] as $package) {
        check(!empty($recipes[$package]['version']) && !empty($recipes[$package]['files']), 'Missing recipe evidence for ' . $package);
        foreach ($recipes[$package]['files'] as $path => $hash) {
            check(hash_file('sha256', $project . '/' . $path) === $hash, 'Recipe file differs from its lock: ' . $path);
            $excluded[] = $path;
        }
    }

    $files = snapshot($project, $excluded);
    if ($update) {
        $contents = json_encode($files, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        check(file_put_contents(API_SNAPSHOT, $contents) === strlen($contents), 'Could not update the API snapshot.');
        return;
    }
    $expected = json_decode((string) file_get_contents(API_SNAPSHOT), true, flags: JSON_THROW_ON_ERROR);
    $changed = array_diff_assoc($files, $expected) + array_diff_assoc($expected, $files);
    check($changed === [], 'Review API snapshot differences: ' . implode(', ', array_keys($changed)));
    echo count($files) . " API scaffold files match the snapshot.\n";

    $openapi = $work . '/openapi.json';
    run([PHP_BINARY, CLI, 'openapi:export', '--output=-'], $project, $openapi);
    $document = json_decode((string) file_get_contents($openapi), true, flags: JSON_THROW_ON_ERROR);
    $operation = $document['paths']['/books']['get'] ?? null;
    check(is_array($operation) && ($operation['operationId'] ?? null) === 'books.list'
        && isset($operation['responses']['200'], $operation['responses']['406']), 'OpenAPI must describe the real route and its responses.');
    check(!is_file($project . '/public/openapi.json'), 'Stdout export must not create the web document.');
    echo "OpenAPI export and package recipe lock verified.\n";

    verifyHttp($project, $work . '/serve.log', api: true);
    verifyScaffoldMutation($project, $work);
    run([PHP_BINARY, CLI, 'make:resource', 'InventoryItem', '--fields=title:string,price:int'], $project, '/dev/stdout');
    check(is_file($project . '/tests/Resource/InventoryItemResourceTest.php'), 'Expected a generated resource test.');
    run(['composer', 'test'], $project, '/dev/stdout');
    verifyQuality($project, $work);
    verifyEnvironment($project);
    verifyConsole($project);
    verifyBoot($project);
    verifyErrorResponse($project);
    verifyMandatorySecurity($project, $work);
}

function verifyScaffoldMutation(string $project, string $work): void
{
    $lock = $project . '/devkit.lock';
    check(is_file($lock), 'The scaffold must contain a DevKit lock.');
    $expectedHash = hash_file('sha256', $lock);
    run(['kcode', '--no-docker', 'init'], $project, '/dev/stdout');
    check($expectedHash !== false && hash_file('sha256', $project . '/.kcode/composer.lock') === $expectedHash,
        'DevKit must install the committed lock without resolving a different toolchain.');
    $mutation = json_decode((string) file_get_contents($project . '/infection.json.dist'), true, flags: JSON_THROW_ON_ERROR);
    check(($mutation['minMsi'] ?? null) === 80 && ($mutation['minCoveredMsi'] ?? null) === 80
        && ($mutation['source'] ?? null) === ['directories' => ['src']]
        && ($mutation['tmpDir'] ?? null) === '.kcode/build/infection'
        && ($mutation['phpUnit']['customPath'] ?? null) === '.kcode/vendor/bin/phpunit',
        'The scaffold must configure mutation thresholds for all application source, use the locked PHPUnit and isolate temporary coverage.');
    run(['kcode', '--no-docker', 'run', 'infection', '--version'], $project, $work . '/infection-version.txt');
    check(str_contains((string) file_get_contents($work . '/infection-version.txt'), '0.35.5'),
        'The pinned Infection runner must be available from the installed toolchain.');
    $summary = $work . '/scaffold-mutation.json';
    run([
        'kcode', '--no-docker', 'run', 'infection', '--threads=1', '--with-uncovered',
        '--no-progress', '--logger-summary-json=' . $summary,
    ], $project, '/dev/stdout');
    $result = json_decode((string) file_get_contents($summary), true, flags: JSON_THROW_ON_ERROR);
    $stats = $result['stats'] ?? [];
    check(($stats['totalMutantsCount'] ?? 0) > 0 && ($stats['msi'] ?? 0) >= 80
        && ($stats['coveredCodeMsi'] ?? 0) >= 80, 'Both scaffold mutation thresholds must pass on a nonempty campaign.');
    foreach (['errorCount', 'syntaxErrorCount', 'timeOutCount', 'ignoredCount', 'skippedCount'] as $count) {
        check(($stats[$count] ?? null) === 0, "Unexpected scaffold mutation result: $count");
    }
    echo "Scaffold mutation: " . file_get_contents($summary) . "\n";
}

function verifyQuality(string $project, string $work): void
{
    run(['composer', 'validate', '--strict'], $project, '/dev/stdout');
    run(['composer', 'audit', '--locked', '--abandoned=fail'], $project, '/dev/stdout');
    run(['composer', 'audit', '--locked', '--abandoned=fail', '--working-dir=.kcode'], $project, '/dev/stdout');
    run(['kcode', '--no-docker', 'secret:scan', '--self-test'], $project, '/dev/stdout');
    run(['kcode', '--no-docker', 'secret:scan'], $project, '/dev/stdout');
    run(['kcode', '--no-docker', 'docs:examples:run'], $project, '/dev/stdout');

    $phpstan = (string) file_get_contents($project . '/phpstan.neon.dist');
    $psalm = (string) file_get_contents($project . '/psalm.xml');
    check(preg_match('/^\h*level:\h+max\h*$/m', $phpstan) === 1, 'The scaffold must configure PHPStan at max.');
    check(str_contains($psalm, 'errorLevel="1"'), 'The scaffold must configure Psalm at level 1.');
    $phpunit = (string) file_get_contents($project . '/phpunit.xml.dist');
    foreach (['failOnRisky', 'failOnWarning', 'failOnNotice', 'failOnDeprecation'] as $attribute) {
        check(str_contains($phpunit, $attribute . '="true"'), 'The scaffold must enable PHPUnit ' . $attribute . '.');
    }
    $style = (string) file_get_contents($project . '/.php-cs-fixer.dist.php');
    check(str_contains($style, '@PER-CS3x0'), 'The scaffold must configure PER Coding Style.');


    $reportPath = $work . '/quality.json';
    try {
        run(['kcode', '--no-docker', 'quality', '--json'], $project, $reportPath);
    } finally {
        if (is_file($reportPath)) {
            echo file_get_contents($reportPath);
        }
    }
    $report = json_decode((string) file_get_contents($reportPath), true, flags: JSON_THROW_ON_ERROR);
    $actual = array_column($report['tools'], null, 'tool');
    check($report['passed'] === true && array_keys($actual) === [
        'cs-fixer', 'phpstan', 'psalm', 'phpunit', 'config-providers',
    ], 'DevKit must report every configured quality control.');
    foreach (['cs-fixer', 'phpstan', 'psalm', 'phpunit'] as $tool) {
        check($actual[$tool]['status'] === 'passed' && $actual[$tool]['exit_code'] === 0,
            "DevKit must run and pass $tool.");
    }
    $providers = $actual['config-providers'];
    check(($providers['status'] === 'passed' && $providers['exit_code'] === 0)
        || ($providers['status'] === 'skipped' && $providers['exit_code'] === null
            && $providers['output'] === 'does not apply: no class of the source implements ConfigProvider'),
        'DevKit must pass the configuration-provider control or explicitly attest that it does not apply.');
}

$work = sys_get_temp_dir() . '/kcli-generation-' . bin2hex(random_bytes(8));
try {
    $args = array_slice($argv, 1);
    check(in_array($args, [[], ['--measure'], ['--update-snapshot'], ['--preset=api'], ['--update-api-snapshot']], true), 'Usage: php verify.php [--measure|--update-snapshot|--preset=api|--update-api-snapshot]');
    check(mkdir($work, 0o700), 'Could not create a disposable workspace.');
    if ($args === ['--preset=api'] || $args === ['--update-api-snapshot']) {
        verifyApi($work, update: $args === ['--update-api-snapshot']);
    } else {
        verify($args, $work);
    }
} finally {
    if (is_dir($work)) {
        removeTree($work);
    }
}
