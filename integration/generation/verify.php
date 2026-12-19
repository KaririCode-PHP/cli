<?php

declare(strict_types=1);

// CLI-only CI harness for a disposable Linux workspace, not an installed command.
const CLI = __DIR__ . '/../../bin/kcli';
const SNAPSHOT = __DIR__ . '/minimal.snapshot.json';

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

/** @return array<string, string> */
function snapshot(string $root): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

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

function verifyHttp(string $project, string $log): void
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
        run([...$curl, '-H', 'Content-Type: application/json', '-d', '{"email":" maria@example.com ","name":"Maria"}',
            'http://127.0.0.1:8000/subscriptions'], $project, $log . '.status');
        check(file_get_contents($log . '.status') === '200', 'Expected HTTP 200 on /subscriptions.');
        check(file_get_contents($log . '.body') === '{"email":"maria@example.com","name":"Maria"}', 'Unexpected subscription response.');
        echo "Generated server passed /health and /subscriptions.\n";
    } finally {
        if (!posix_kill(-$pid, SIGTERM)) {
            proc_terminate($server);
        }
        proc_close($server);
    }
}

/** @param list<string> $arguments */
function verify(array $arguments, string $work): void
{
    $command = [PHP_BINARY, CLI, 'new', 'app'];
    $project = $work . '/app';

    run([...$command, '--install', '--dry-run'], $work);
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

    removeTree($project);
    run([...$command, '--install'], $work, '/dev/stdout');
    check(is_file($project . '/composer.lock'), 'Expected Composer to produce an application lock.');
    check(scandir($work) === ['.', '..', 'app'], 'An installed project left staging files behind.');
    foreach ($files as $path => $digest) {
        check(is_file($project . '/' . $path) && hash_file('sha256', $project . '/' . $path) === $digest, 'Installed scaffold differs at ' . $path);
    }
    verifyHttp($project, $work . '/serve.log');
    run(['composer', 'test'], $project, '/dev/stdout');
    run(['kcode', '--no-docker', 'init'], $project, '/dev/stdout');

    $phpstan = (string) file_get_contents($project . '/phpstan.neon.dist');
    $psalm = (string) file_get_contents($project . '/.kcode/psalm.xml');
    check(preg_match('/^\h*level:\h+max\h*$/m', $phpstan) === 1, 'The scaffold must configure PHPStan at max.');
    check(str_contains($psalm, 'errorLevel="1"'), 'The scaffold must configure Psalm at level 1.');

    $reportPath = $work . '/quality.json';
    try {
        run(['kcode', '--no-docker', 'quality', '--json'], $project, $reportPath);
    } finally {
        if (is_file($reportPath)) {
            echo file_get_contents($reportPath);
        }
    }
    $report = json_decode((string) file_get_contents($reportPath), true, flags: JSON_THROW_ON_ERROR);
    $actual = array_column($report['tools'], 'status', 'tool');
    check($report['passed'] === true && $actual === [
        'cs-fixer' => 'passed',
        'phpstan' => 'passed',
        'psalm' => 'passed',
        'phpunit' => 'passed',
    ], 'DevKit must run and pass all four tools.');
}

$work = sys_get_temp_dir() . '/kcli-generation-' . bin2hex(random_bytes(8));
try {
    check(in_array(array_slice($argv, 1), [[], ['--measure'], ['--update-snapshot']], true), 'Usage: php verify.php [--measure|--update-snapshot]');
    check(mkdir($work, 0o700), 'Could not create a disposable workspace.');
    verify(array_slice($argv, 1), $work);
} finally {
    if (is_dir($work)) {
        removeTree($work);
    }
}
