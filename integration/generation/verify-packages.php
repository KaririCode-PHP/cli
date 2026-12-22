<?php

declare(strict_types=1);

// Run only by verify.php, against its disposable generated application: kcli add
// and kcli remove with the real Composer, whole or not at all.
if ($argc !== 2 || !chdir($argv[1])) {
    exit(2);
}

/** @return array<string, string> every file with its digest and every directory, vendor/ included */
function tree(): array
{
    $tree = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('.', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $path => $file) {
        $tree[$path] = $file->isDir() ? 'directory' : hash_file('sha256', $path);
    }
    ksort($tree);

    return $tree;
}

function kcli(string ...$arguments): bool
{
    $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/kcli', ...$arguments], [['file', '/dev/null', 'r'], STDERR, STDERR], $pipes);

    return is_resource($process) && proc_close($process) === 0;
}

function boots(): bool
{
    $process = proc_open([PHP_BINARY, 'bin/console', 'list'], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], STDERR], $pipes);

    return is_resource($process) && proc_close($process) === 0;
}

function check(bool $condition, string $failure): void
{
    $condition || throw new RuntimeException($failure);
}

/** Runs the command and requires that it fails and leaves every byte of the application where it was. */
function refused(string $case, string ...$arguments): void
{
    $before = tree();
    check(!kcli(...$arguments), "Expected kcli to refuse: $case.");
    $after = tree();
    check($before === $after, "The application changed, $case: " . implode(', ', array_slice(array_keys(array_diff_assoc($after, $before) + array_diff_assoc($before, $after)), 0, 5)));
    echo "Generated application unchanged: $case.\n";
}

function withFailingScript(string $manifest): string
{
    $data = json_decode($manifest, true, flags: JSON_THROW_ON_ERROR);

    return json_encode(['scripts' => ['post-update-cmd' => '@php -r "exit(3);"'] + $data['scripts']] + $data, JSON_THROW_ON_ERROR);
}
// The steps before this one made the application a git repository, and Composer
// writes the version it reads there in vendor/: the baseline is what it writes now.
$install = proc_open(['composer', 'install', '--no-interaction', '--quiet'], [['file', '/dev/null', 'r'], STDERR, STDERR], $pipes);
check(is_resource($install) && proc_close($install) === 0, 'Expected composer install to complete.');

$settings = 'config/packages/cache.php';
file_put_contents($settings, "<?php\n\nreturn static fn (): array => [];\n");
refused('add with a file of the recipe that exists', 'add', 'cache');
unlink($settings);

refused('add of a version that does not exist', 'add', 'cache:^999');

$manifest = (string) file_get_contents('composer.json');
file_put_contents('composer.json', withFailingScript($manifest));
refused('add with a script of the application that fails after the installation', 'add', 'cache');
file_put_contents('composer.json', $manifest);

$before = tree();
check(kcli('add', 'cache') && is_file($settings) && is_dir('vendor/kariricode/cache') && boots(), 'Expected kcli add to install kariricode/cache.');
echo "Generated application with an added package verified.\n";

$written = (string) file_get_contents($settings);
file_put_contents($settings, $written . "\n// changed by the application\n");
refused('remove with settings of the package that the application changed', 'remove', 'cache');
check(boots(), 'Expected the application to start after a refused removal.');
file_put_contents($settings, $written);

file_put_contents('src/UsesCache.php', "<?php\n\nnamespace App;\n\nuse KaririCode\\Cache\\Provider\\CacheServiceProvider;\n\nfinal class UsesCache extends CacheServiceProvider {}\n");
refused('remove with a class of the application that uses the package', 'remove', 'cache');
unlink('src/UsesCache.php');

refused('remove of a package that another one needs', 'remove', 'contract');

$manifest = (string) file_get_contents('composer.json');
file_put_contents('composer.json', withFailingScript($manifest));
refused('remove with a script of the application that fails', 'remove', 'cache');
file_put_contents('composer.json', $manifest);

check(kcli('remove', 'cache') && !is_file($settings) && !is_dir('vendor/kariricode/cache') && boots(), 'Expected kcli remove to take kariricode/cache away.');
$left = array_diff_assoc(tree(), $before) + array_diff_assoc($before, tree());
ksort($left);
// The boots in between write this one when Composer installed something.
unset($left['./var/packages.json']);
check(array_keys($left) === ['./kariricode.lock'], 'The application differs after add and remove: ' . implode(', ', array_slice(array_keys($left), 0, 5)));
echo "Generated application as it was after add and remove, with an empty kariricode.lock.\n";
