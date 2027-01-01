<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Project\AddPackageCommand;
use KaririCode\Cli\Core\Command\Project\RemovePackageCommand;
use KaririCode\Cli\Core\Recipe\PackageChange;
use KaririCode\Cli\Core\Recipe\PackageUsage;
use KaririCode\Cli\Core\Recipe\RecipeInstaller;
use KaririCode\Cli\Core\Recipe\RecipeLock;
use KaririCode\Cli\Tests\Support\FakeComposer;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Cli\ValueObject\PackageReference;
use KaririCode\Cli\ValueObject\Recipe;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Enum\Signal;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Console\ValueObject\CommandResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddPackageCommand::class)]
#[CoversClass(RemovePackageCommand::class)]
#[CoversClass(PackageChange::class)]
#[CoversClass(RecipeInstaller::class)]
#[CoversClass(RecipeLock::class)]
#[CoversClass(Recipe::class)]
#[CoversClass(PackageReference::class)]
#[CoversClass(PackageUsage::class)]
final class PackageCommandsTest extends TestCase
{
    private const array RECIPE = [
        'files'       => ['recipe/orm.php' => 'config/packages/orm.php'],
        'directories' => ['database/migrations', 'var'],
        'env'         => ['DATABASE_URL' => '', 'APP_ENV' => 'production'],
    ];

    private string $dir;

    private RecordingOutput $output;

    protected function setUp(): void
    {
        $fixture   = sys_get_temp_dir() . '/kcli-add-' . bin2hex(random_bytes(6));
        $this->dir = $fixture . '/project';
        mkdir($this->dir, 0o700, true);
        file_put_contents($this->dir . '/composer.json', '{}');
        file_put_contents($this->dir . '/.env.example', "APP_ENV=local\n");
        new FakeComposer([])->run(['install'], $this->dir);
    }

    protected function tearDown(): void
    {
        $fixture = \dirname($this->dir);
        $paths   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($fixture, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($paths as $path) {
            \assert($path instanceof \SplFileInfo);
            $path->isDir() && !$path->isLink() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }

        rmdir($fixture);
    }

    #[Test]
    public function fixtureOwnsAndCleansASiblingEscapeCanary(): void
    {
        $outer = \dirname($this->dir);
        self::assertNotSame(realpath(sys_get_temp_dir()), realpath($outer));
        $canary = $outer . '/outside.php';
        self::assertFileDoesNotExist($canary);
        file_put_contents($canary, '<?php return [];');
        self::assertFileExists($canary);

        try {
            $this->tearDown();
            self::assertDirectoryDoesNotExist($outer);
        } finally {
            $this->setUp();
        }
    }

    #[Test]
    public function addAppliesTheRecipeAndRemoveTakesItBackOut(): void
    {
        $composer = new FakeComposer(self::RECIPE);

        self::assertSame(ExitCode::Success, $this->dispatch($composer, 'add', ['package' => 'orm:^7.1'])->exitCode);
        self::assertSame(['require', 'kariricode/orm:^7.1', '--no-interaction'], $composer->calls[0]);
        self::assertFileExists($this->dir . '/config/packages/orm.php');
        self::assertFileExists($this->dir . '/database/migrations/.gitkeep');
        self::assertSame("APP_ENV=local\nDATABASE_URL=\n", file_get_contents($this->dir . '/.env.example'));
        self::assertContains('<info>  documented</info>  DATABASE_URL in .env.example', $this->output->lines);

        $entry = RecipeLock::read($this->dir)['kariricode/orm'];
        self::assertSame('v7.1.0', $entry->version);
        self::assertSame(['database/migrations', 'var'], $entry->directories);
        self::assertSame(['DATABASE_URL'], $entry->env);

        self::assertSame(ExitCode::Success, $this->dispatch($composer, 'remove', ['package' => 'orm'])->exitCode);
        self::assertSame(['remove', 'kariricode/orm', '--no-interaction'], $composer->calls[1]);
        self::assertDirectoryDoesNotExist($this->dir . '/config');
        self::assertDirectoryDoesNotExist($this->dir . '/database/migrations');
        self::assertSame("APP_ENV=local\n", file_get_contents($this->dir . '/.env.example'));
        self::assertSame([], RecipeLock::read($this->dir));
    }

    #[Test]
    public function removeKeepsWhatChangedSinceAddUnlessForced(): void
    {
        $composer = new FakeComposer(self::RECIPE);
        $this->dispatch($composer, 'add', ['package' => 'kariricode/orm']);
        file_put_contents($this->dir . '/config/packages/orm.php', "<?php\n\nreturn ['edited' => true];\n");
        file_put_contents($this->dir . '/database/migrations/Migration_1.php', '<?php');

        self::assertSame(ExitCode::Success, $this->dispatch($composer, 'remove', ['package' => 'orm'])->exitCode);
        self::assertFileExists($this->dir . '/config/packages/orm.php');
        self::assertDirectoryExists($this->dir . '/database/migrations');
        self::assertStringContainsString('kept', implode("\n", $this->output->lines));
    }

    #[Group('fail-closed')]
    #[Test]
    public function removeRefusesWhileAFileOfTheApplicationUsesThePackage(): void
    {
        $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'orm']);
        file_put_contents($this->dir . '/config/packages/orm.php', "<?php\n\nuse KaririCode\\ORM\\Provider;\n\nreturn ['providers' => [new Provider()]];\n");
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/Products.php', '<?php class Products extends \KaririCode\ORM\Repository {}');
        $before   = $this->tree();
        $composer = new FakeComposer(self::RECIPE);

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'remove', ['package' => 'orm'])->exitCode);
        self::assertStringContainsString('[CLI_8946]', $this->output->lines[0]);
        self::assertSame(['  config/packages/orm.php', '  src/Products.php'], \array_slice($this->output->lines, 1));
        self::assertSame([], $composer->calls);
        self::assertSame($before, $this->tree());

        self::assertSame(ExitCode::Success, $this->dispatch($composer, 'remove', ['package' => 'orm'], ['force' => true])->exitCode);
        self::assertFileDoesNotExist($this->dir . '/config/packages/orm.php');
        self::assertContains('<info>  removed</info>  config/packages/orm.php', $this->output->lines);
        self::assertContains('<comment>  still uses it</comment>  src/Products.php', $this->output->lines);
        self::assertSame([], RecipeLock::read($this->dir));
    }

    #[Test]
    public function removeSaysWhatItRemovedAndWhatItKept(): void
    {
        $recipe = ['files' => ['recipe/orm.php' => 'config/packages/orm.php', 'composer.json' => 'lang/en.json']];
        $this->dispatch(new FakeComposer($recipe), 'add', ['package' => 'orm']);
        file_put_contents($this->dir . '/lang/en.json', '{"hello": "Hi"}');

        $this->dispatch(new FakeComposer($recipe), 'remove', ['package' => 'orm']);
        self::assertSame([
            '<info>  removed</info>  config/packages/orm.php',
            '<comment>  kept</comment>  lang/en.json (changed since kcli add wrote it; --force removes it)',
            '<info>✓</info> kariricode/orm: removed with its recipe',
        ], $this->output->lines);
        self::assertStringEqualsFile($this->dir . '/lang/en.json', '{"hello": "Hi"}');

        $this->dispatch(new FakeComposer([]), 'remove', ['package' => 'orm']);
        self::assertSame(['<info>✓</info> kariricode/orm: removed; kariricode.lock recorded no recipe of it'], $this->output->lines);
    }

    #[Test]
    public function removeThatCannotCompleteLeavesTheApplicationAsItWas(): void
    {
        $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'orm']);
        $before = $this->tree();

        foreach ([
            'another package needs it'           => [new FakeComposer(self::RECIPE, needed: true), 2, [], 'kcli remove changed nothing'],
            'composer remove ends with an error' => [new FakeComposer(self::RECIPE, failing: ['remove']), 1, ['remove', 'install'], 'as it was before the command'],
            'an unexpected error'                => [new FakeComposer(self::RECIPE), 1, ['remove', 'install'], 'as it was before the command'],
        ] as $case => [$composer, $rehearsals, $calls, $said]) {
            $case === 'an unexpected error' && $composer->during = static fn(string $command, bool $rehearsal): null => ! $rehearsal && $command === 'remove' ? throw new \LogicException('unexpected') : null;
            self::assertNotSame(ExitCode::Success, $this->dispatch($composer, 'remove', ['package' => 'orm'])->exitCode, $case);
            self::assertStringContainsString($said, implode("\n", $this->output->lines), $case);
            self::assertCount($rehearsals, $composer->rehearsals, $case);
            self::assertSame($calls, array_column($composer->calls, 0), $case);
            self::assertSame($before, $this->tree(), $case);
        }

        unlink($this->dir . '/composer.json');
        self::assertSame(ExitCode::Failure, $this->dispatch(new FakeComposer(self::RECIPE), 'remove', ['package' => 'orm'])->exitCode);
        self::assertFileExists($this->dir . '/config/packages/orm.php');
    }

    #[Group('fail-closed')]
    #[Test]
    public function addRefusesBeforeAnythingChanges(): void
    {
        mkdir($this->dir . '/config/packages', 0o777, true);
        file_put_contents($this->dir . '/config/packages/orm.php', '<?php // mine');
        $before = $this->tree();

        foreach ([
            '[CLI_8940]'               => [self::RECIPE, 'orm', 1],
            '[CLI_8904]'               => [self::RECIPE, 'Orm Tools', 0],
            '[CLI_8921]'               => [['files' => ['recipe/orm.php' => '../outside.php']], 'orm', 1],
            'kcli add changed nothing' => [self::RECIPE, 'orm:^99', 2],
        ] as $said => [$recipe, $package, $rehearsals]) {
            $composer = new FakeComposer($recipe, failing: $package === 'orm:^99' ? ['rehearsal'] : []);

            self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'add', ['package' => $package])->exitCode, $said);
            self::assertStringContainsString($said, implode("\n", $this->output->lines));
            self::assertCount($rehearsals, $composer->rehearsals, $said);
            self::assertSame([], $composer->calls, $said);
            self::assertSame($before, $this->tree(), $said);
        }

        self::assertFileDoesNotExist(\dirname($this->dir) . '/outside.php');
    }

    /** auth.json and a relative path repository are read from the directory of the manifest. */
    #[Test]
    public function composerRehearsesWithACopyBesideTheManifest(): void
    {
        file_put_contents($this->dir . '/composer.json', '{"name": "app/shop"}');

        foreach ([null, '{"packages": []}'] as $lock) {
            $lock === null || file_put_contents($this->dir . '/composer.lock', $lock);
            $composer = new FakeComposer(self::RECIPE, failing: ['require']);
            $this->dispatch($composer, 'add', ['package' => 'orm']);

            [[$path, $manifest, $copied]] = $composer->copies;
            self::assertSame(realpath($this->dir), realpath(\dirname($path)));
            self::assertMatchesRegularExpression('#\Acomposer\.kcli-[0-9a-f]{8}\.json\z#', basename($path));
            self::assertSame('{"name": "app/shop"}', $manifest);
            self::assertSame($lock, $copied);
        }
    }

    /** The rehearsal that fails runs a second time without --quiet, so that Composer says why. */
    #[Test]
    public function theRehearsalLeavesTheVariableOfComposerAsItWas(): void
    {
        $composer = new FakeComposer(self::RECIPE, failing: ['rehearsal']);

        foreach ([false, 'other.json'] as $value) {
            putenv($value === false ? 'COMPOSER' : 'COMPOSER=' . $value);

            try {
                $this->dispatch($composer, 'add', ['package' => 'orm']);
                self::assertSame($value, getenv('COMPOSER'));
            } finally {
                putenv('COMPOSER');
            }
        }

        $command = ['require', 'kariricode/orm', '--no-interaction', '--no-install', '--no-scripts', '--no-audit'];
        self::assertSame([[...$command, '--quiet'], $command, [...$command, '--quiet'], $command], $composer->rehearsals);
        self::assertStringContainsString('kcli add changed nothing', implode("\n", $this->output->lines));
    }

    #[Group('fail-closed')]
    #[Test]
    public function addThatFailsLaterPutsTheApplicationBack(): void
    {
        mkdir($this->dir . '/config/packages', 0o777, true);
        file_put_contents($this->dir . '/config/packages/orm.php', '<?php // mine');
        $before = $this->tree();

        foreach ([
            'composer require ends with an error'    => [new FakeComposer(self::RECIPE, failing: ['require']), 'did not complete'],
            'the package lacks a file of its recipe' => [new FakeComposer(self::RECIPE, complete: false), '[CLI_8921]'],
            'the last write, of kariricode.lock'     => [new FakeComposer(self::RECIPE), '[CLI_8941]'],
        ] as $case => [$composer, $said]) {
            $case === 'the last write, of kariricode.lock' && $composer->during = fn(string $command, bool $rehearsal): bool => ! $rehearsal && $command === 'require' && mkdir($this->dir . '/' . RecipeLock::FILE);
            $result                                                             = @$this->dispatch($composer, 'add', ['package' => 'orm'], ['force' => true]);
            is_dir($this->dir . '/' . RecipeLock::FILE) && rmdir($this->dir . '/' . RecipeLock::FILE);

            self::assertSame(ExitCode::Failure, $result->exitCode, $case);
            self::assertStringContainsString($said, implode("\n", $this->output->lines), $case);
            self::assertStringContainsString('as it was before the command', implode("\n", $this->output->lines), $case);
            self::assertSame(['install', '--no-interaction'], $composer->calls[1], $case);
            self::assertSame($before, $this->tree(), $case);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function anUnexpectedErrorAlsoPutsTheApplicationBackWithTheDirectoriesItHad(): void
    {
        $before           = $this->tree();
        $composer         = new FakeComposer(['files' => ['recipe/orm.php' => 'lang/orm.php'], 'directories' => ['lang/en/orm', 'lang/en']]);
        $composer->during = fn(string $command, bool $rehearsal): bool => ! $rehearsal && $command === 'require' && mkdir($this->dir . '/' . RecipeLock::FILE);
        @$this->dispatch($composer, 'add', ['package' => 'orm']);
        rmdir($this->dir . '/' . RecipeLock::FILE);
        self::assertStringContainsString('[CLI_8941]', implode("\n", $this->output->lines));
        self::assertSame($before, $this->tree());

        $composer->during = static fn(string $command, bool $rehearsal): null => ! $rehearsal && $command === 'require' ? throw new \LogicException('unexpected') : null;

        self::assertNotSame(ExitCode::Success, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        self::assertSame($before, $this->tree());
    }

    #[Test]
    public function anUndoThatComposerDoesNotCompleteSaysWhatIsLeftToDo(): void
    {
        $before = $this->tree();

        self::assertSame(ExitCode::Failure, $this->dispatch(new FakeComposer(self::RECIPE, failing: ['require', 'install']), 'add', ['package' => 'orm'])->exitCode);
        self::assertStringContainsString('run composer install to bring vendor/ back', implode("\n", $this->output->lines));
        self::assertSame($before, $this->tree());
    }

    /** A directory in the place of composer.json refuses the write, as a full disk does. */
    #[Group('fail-closed')]
    #[Test]
    public function anUndoThatCannotWriteAFileBackNamesItAndDoesNotClaimSuccess(): void
    {
        $manifest         = $this->dir . '/composer.json';
        $before           = $this->tree();
        $composer         = new FakeComposer(self::RECIPE, failing: ['require']);
        $composer->during = static fn(string $command, bool $rehearsal): bool => ! $rehearsal && $command === 'require' && unlink($manifest) && mkdir($manifest . '/kept', recursive: true);

        set_error_handler(static fn(int $level, string $message): bool => (error_reporting() & $level) === 0 || throw new \ErrorException($message));

        try {
            self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        } finally {
            restore_error_handler();
        }

        self::assertStringNotContainsString('as it was before the command', implode("\n", $this->output->lines));
        self::assertStringContainsString('kcli could not put these back', implode("\n", $this->output->lines));
        self::assertSame(['  composer.json'], \array_slice($this->output->lines, -1));
        self::assertSame(['require'], array_column($composer->calls, 0));
        self::assertSame([], glob($this->dir . '/*.tmp'));
        self::assertFileDoesNotExist($this->dir . '/composer.lock');

        rmdir($manifest . '/kept');
        rmdir($manifest);
        file_put_contents($manifest, '{}');
        $composer->run(['install'], $this->dir);
        self::assertSame($before, $this->tree());
    }

    /** The same way back serves a composer.json that is a mount of its own, which refuses the rename. */
    #[Test]
    public function anUndoWritesIntoTheFileWhenItsDirectoryTakesNoNewFile(): void
    {
        $manifest = $this->dir . '/composer.json';
        file_put_contents($manifest, '{"name": "app/shop"}');
        chmod($manifest, 0o640);
        $before           = $this->tree();
        $composer         = new FakeComposer(self::RECIPE, failing: ['require']);
        $composer->during = fn(string $command, bool $rehearsal): bool => ! $rehearsal && $command === 'require'
            && file_put_contents($manifest, '{"name": "app/shop", "require": {"kariricode/orm": "^7.1"}}') !== false
            && chmod($this->dir, 0o555);

        try {
            self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        } finally {
            chmod($this->dir, 0o755);
        }

        clearstatcache();
        self::assertSame('{"name": "app/shop"}', file_get_contents($manifest));
        self::assertSame(\PHP_OS_FAMILY === 'Windows' ? 0o666 : 0o640, fileperms($manifest) & 0o777);
        self::assertStringNotContainsString('composer.json', implode("\n", $this->output->lines));
        self::assertSame($before['composer.json'] ?? null, $this->tree()['composer.json'] ?? null);
    }

    /** A web server often reads the files of an application through a group that is not the first one of the person. */
    #[Test]
    public function anUndoKeepsTheGroupOfAFile(): void
    {
        $manifest = $this->dir . '/composer.json';
        $others   = \function_exists('posix_getgroups') ? array_diff((array) posix_getgroups(), [filegroup($manifest)]) : [];
        $group    = (int) (array_values($others)[0] ?? filegroup($manifest));
        chgrp($manifest, $group);
        chmod($manifest, 0o640);
        $before = $this->tree();

        $this->dispatch(new FakeComposer(self::RECIPE, failing: ['require']), 'add', ['package' => 'orm']);

        clearstatcache();
        self::assertStringContainsString('as it was before the command', implode("\n", $this->output->lines));
        self::assertSame($before, $this->tree());
        self::assertSame($group, filegroup($manifest));
        self::assertSame(\PHP_OS_FAMILY === 'Windows' ? 0o666 : 0o640, fileperms($manifest) & 0o777);
    }

    #[Test]
    public function aFileThatRemoveHadDeletedComesBackWithItsGroup(): void
    {
        $composer = new FakeComposer(self::RECIPE, failing: ['remove']);
        $this->dispatch($composer, 'add', ['package' => 'orm']);
        $file   = $this->dir . '/config/packages/orm.php';
        $others = \function_exists('posix_getgroups') ? array_diff((array) posix_getgroups(), [filegroup($file)]) : [];
        $group  = (int) (array_values($others)[0] ?? filegroup($file));
        chgrp($file, $group);
        chmod($file, 0o640);
        $before = $this->tree();

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'remove', ['package' => 'orm'])->exitCode);

        clearstatcache();
        self::assertStringContainsString('as it was before the command', implode("\n", $this->output->lines));
        self::assertSame($before, $this->tree());
        self::assertSame($group, filegroup($file));
        self::assertSame(\PHP_OS_FAMILY === 'Windows' ? 0o666 : 0o640, fileperms($file) & 0o777);
    }

    /** Only root makes a file of a group that the person is not in, so the test changes what the undo remembers. */
    #[Group('fail-closed')]
    #[RequiresPhpExtension('posix')]
    #[Test]
    public function anUndoNamesAClosedFileThatComesBackWithoutItsGroup(): void
    {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('Root can give a file to every group.');
        }

        $file = $this->dir . '/orm.php';

        foreach ([0o640 => '  orm.php', 0o644 => '  The application is as it was before the command.'] as $mode => $end) {
            file_put_contents($file, '<?php return [];');
            chmod($file, $mode);
            $output = new RecordingOutput();
            $change = new PackageChange(new FakeComposer([]), $this->dir);
            $change->remember(['orm.php']);
            $marks = new \ReflectionProperty($change, 'marks');
            /** @var array<string, array{int, int, int}> $kept */
            $kept           = $marks->getValue($change);
            $kept[$file][2] = max((int) filegroup($file), ...(posix_getgroups() ?: [0])) + 1;
            $marks->setValue($change, $kept);
            unlink($file);

            $change->undo($output);

            clearstatcache();
            self::assertSame('<?php return [];', file_get_contents($file));
            self::assertSame($mode, fileperms($file) & 0o777);
            self::assertSame([$end], \array_slice($output->lines, -1));
        }
    }

    /** The limit on the size of a file ends a write in its middle, as a full disk does. */
    #[Group('fail-closed')]
    #[RequiresPhpExtension('pcntl')]
    #[RequiresPhpExtension('posix')]
    #[Test]
    public function anUndoThatDoesNotFitLeavesWhatTheFileHolds(): void
    {
        $manifest = $this->dir . '/composer.json';
        $left     = '{"name": "app/shop"}';
        file_put_contents($manifest, json_encode(['name' => 'app/shop', 'description' => str_repeat('x', 200)], JSON_THROW_ON_ERROR));
        $composer         = new FakeComposer(self::RECIPE, failing: ['require']);
        $composer->during = fn(string $command, bool $rehearsal): bool => ! $rehearsal && $command === 'require'
            && file_put_contents($manifest, $left) !== false
            && chmod($this->dir, 0o555)
            && pcntl_signal(\SIGXFSZ, \SIG_IGN)
            && posix_setrlimit(\POSIX_RLIMIT_FSIZE, 100, \POSIX_RLIMIT_INFINITY);

        try {
            self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        } finally {
            posix_setrlimit(\POSIX_RLIMIT_FSIZE, \POSIX_RLIMIT_INFINITY, \POSIX_RLIMIT_INFINITY);
            pcntl_signal(\SIGXFSZ, \SIG_DFL);
            chmod($this->dir, 0o755);
        }

        self::assertSame($left, file_get_contents($manifest));
        self::assertContains('  composer.json', $this->output->lines);
        self::assertStringNotContainsString('as it was before the command', implode("\n", $this->output->lines));
        self::assertSame([], glob($this->dir . '/*.tmp'));
    }

    #[Test]
    public function anUndoKeepsTheModeOfAFileAndTheLinkThatNamesIt(): void
    {
        $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'orm']);
        $settings = $this->dir . '/config/packages/orm.php';
        chmod($settings, 0o755);
        rename($this->dir . '/composer.json', \dirname($this->dir) . '/shared.json');
        symlink(\dirname($this->dir) . '/shared.json', $this->dir . '/composer.json');
        $before = $this->tree();

        $this->dispatch(new FakeComposer(self::RECIPE, failing: ['remove']), 'remove', ['package' => 'orm']);

        clearstatcache();
        self::assertSame($before, $this->tree());
        self::assertSame(\PHP_OS_FAMILY === 'Windows' ? 0o666 : 0o755, fileperms($settings) & 0o777);
        self::assertTrue(is_link($this->dir . '/composer.json'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aSignalDuringTheChangeUndoesIt(): void
    {
        $before = $this->tree();

        foreach (['the rehearsal' => [true, 1, []], 'composer require' => [false, 1, ['require', 'install']]] as $moment => [$early, $rehearsals, $calls]) {
            $composer         = new FakeComposer(self::RECIPE);
            $add              = new AddPackageCommand($composer);
            $composer->during = static fn(string $command, bool $rehearsal): bool => $rehearsal === $early && $command === 'require' && $add->handleSignal(Signal::Interrupt);

            self::assertFalse($add->handleSignal(Signal::Interrupt));
            self::assertSame([Signal::Interrupt, Signal::Terminate, Signal::Hangup], $add->subscribedSignals);
            self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'add', ['package' => 'orm'], command: $add)->exitCode, $moment);
            self::assertCount($rehearsals, $composer->rehearsals, $moment);
            self::assertSame($calls, array_column($composer->calls, 0), $moment);
            self::assertSame($before, $this->tree(), $moment);
        }

        $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'orm']);
        $before           = $this->tree();
        $composer         = new FakeComposer(self::RECIPE);
        $remove           = new RemovePackageCommand($composer);
        $composer->during = static fn(string $command, bool $rehearsal): bool => ! $rehearsal && $command === 'remove' && $remove->handleSignal(Signal::Interrupt);

        self::assertFalse($remove->handleSignal(Signal::Interrupt));
        self::assertSame([Signal::Interrupt, Signal::Terminate, Signal::Hangup], $remove->subscribedSignals);
        self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'remove', ['package' => 'orm'], command: $remove)->exitCode);
        self::assertSame($before, $this->tree());
    }

    #[Group('fail-closed')]
    #[Test]
    public function invalidExistingRecipeLockStopsBeforeComposerOrApplicationWrites(): void
    {
        $path = $this->dir . '/' . RecipeLock::FILE;
        file_put_contents($path, '{invalid');
        $composer = new FakeComposer(self::RECIPE);

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        self::assertSame([], $composer->calls);
        self::assertSame('{invalid', file_get_contents($path));
        self::assertDirectoryDoesNotExist($this->dir . '/config');
        self::assertDirectoryDoesNotExist($this->dir . '/var');
        self::assertSame("APP_ENV=local\n", file_get_contents($this->dir . '/.env.example'));
        self::assertStringContainsString('restore it from version control', implode("\n", $this->output->lines));
    }

    #[Test]
    public function addDistinguishesNoRecipeFromAnAppliedRecipe(): void
    {
        $composer = new FakeComposer([]);
        self::assertSame(ExitCode::Success, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        self::assertSame(['<info>✓</info> kariricode/orm: installed; it declares no recipe'], $this->output->lines);
        $entry = RecipeLock::read($this->dir)['kariricode/orm'];
        self::assertSame('v7.1.0', $entry->version);
        self::assertSame([], $entry->files);
        self::assertSame([], $entry->directories);
        self::assertSame([], $entry->env);
    }

    #[Test]
    public function forceReplacesTheRecipeFileAndPreservesTheUnrelatedLockEntry(): void
    {
        $path = $this->dir . '/config/packages/orm.php';
        mkdir(dirname($path), recursive: true);
        file_put_contents($path, 'local copy');
        file_put_contents($this->dir . '/kariricode.lock', '{"kariricode/cache":{"version":"v1.0.0","files":{},"directories":[],"env":[]}}');
        $composer = new FakeComposer(self::RECIPE);

        self::assertSame(ExitCode::Success, $this->dispatch($composer, 'add', ['package' => 'orm'], ['force' => true])->exitCode);

        $expected = "<?php\n\nreturn [];\n";
        self::assertSame($expected, file_get_contents($path));
        $entries = RecipeLock::read($this->dir);
        self::assertSame('v1.0.0', $entries['kariricode/cache']->version);
        self::assertSame(hash('sha256', $expected), $entries['kariricode/orm']->files['config/packages/orm.php']);
        self::assertContains('<info>  wrote</info>  config/packages/orm.php', $this->output->lines);
        self::assertContains('<info>  created</info>  database/migrations/', $this->output->lines);
        self::assertContains('<info>✓</info> kariricode/orm: installed and its recipe applied', $this->output->lines);
    }

    #[Test]
    public function aSecondAddKeepsWhatTheFirstOneRecorded(): void
    {
        $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'orm']);
        unlink($this->dir . '/var/.gitkeep');
        rmdir($this->dir . '/var');
        $newer = ['files' => ['recipe/orm.php' => 'config/packages/database.php'], 'directories' => ['var', 'cache'], 'env' => ['APP_ENV' => 'production', 'DATABASE_USER' => '']];

        self::assertSame(ExitCode::Success, $this->dispatch(new FakeComposer($newer), 'add', ['package' => 'orm'], ['force' => true])->exitCode);
        self::assertSame([
            '<info>  wrote</info>  config/packages/database.php',
            '<info>  created</info>  var/',
            '<info>  created</info>  cache/',
            '<info>  documented</info>  DATABASE_USER in .env.example',
            '<info>✓</info> kariricode/orm: installed and its recipe applied',
        ], $this->output->lines);

        $entry = RecipeLock::read($this->dir)['kariricode/orm'];
        self::assertSame(['config/packages/database.php', 'config/packages/orm.php'], array_keys($entry->files));
        self::assertSame(['database/migrations', 'var', 'cache'], $entry->directories);
        self::assertSame(['DATABASE_URL', 'DATABASE_USER'], $entry->env);

        $this->dispatch(new FakeComposer($newer), 'remove', ['package' => 'orm']);
        self::assertDirectoryDoesNotExist($this->dir . '/config');
        self::assertDirectoryDoesNotExist($this->dir . '/database/migrations');
        self::assertSame("APP_ENV=local\n", file_get_contents($this->dir . '/.env.example'));
    }

    #[Test]
    public function aRecipeFileNamedWithDigitsOnlyIsReported(): void
    {
        $composer = new FakeComposer(['files' => ['recipe/orm.php' => '123']]);

        self::assertSame(ExitCode::Success, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        self::assertContains('<info>  wrote</info>  123', $this->output->lines);

        self::assertSame(ExitCode::Success, $this->dispatch($composer, 'remove', ['package' => 'orm'])->exitCode);
        self::assertContains('<info>  removed</info>  123', $this->output->lines);
        self::assertFileDoesNotExist($this->dir . '/123');
    }

    #[Test]
    public function missingProjectManifestDoesNotInvokeComposer(): void
    {
        unlink($this->dir . '/composer.json');
        $composer = new FakeComposer(self::RECIPE);
        $before   = $this->tree();

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        self::assertSame([], [...$composer->rehearsals, ...$composer->calls]);
        self::assertSame($before, $this->tree());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aPathThatLeavesItsRootIsNotContained(): void
    {
        self::assertFalse(Recipe::contained('/etc/passwd') || Recipe::contained('a/../../b') || Recipe::contained('C:\\x'));
    }

    /**
     * @param array<string, string> $arguments
     * @param array<string, bool> $options
     */
    private function dispatch(FakeComposer $composer, string $name, array $arguments, array $options = [], ?Command $command = null): CommandResult
    {
        $this->output = new RecordingOutput();
        $console      = ConsoleServiceProvider::buildApplication()->add($command ?? ($name === 'add' ? new AddPackageCommand($composer) : new RemovePackageCommand($composer)));
        $cwd          = (string) getcwd();
        chdir($this->dir);

        try {
            return $console->run($name, new ArrayInput($arguments, $options), $this->output);
        } finally {
            chdir($cwd);
        }
    }

    /** @return array<string, string|null> every path of the application, with the content of a file */
    private function tree(): array
    {
        $tree = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $path) {
            \assert($path instanceof \SplFileInfo);
            $tree[$path->getPathname()] = $path->isDir() ? null : (string) file_get_contents($path->getPathname());
        }

        ksort($tree);

        return $tree;
    }

    /** The system refuses a deletion: that is no file that the person changed, so nothing is removed. */
    #[Test]
    #[Group('fail-closed')]
    #[RequiresPhpExtension('posix')]
    public function aFileThatTheSystemDoesNotLetGoStopsRemoveWithItsReason(): void
    {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('Root removes a file from any directory.');
        }

        $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'orm']);
        $before = $this->tree();
        $closed = $this->dir . '/config/packages';
        chmod($closed, 0o555);
        set_error_handler(static fn(int $level, string $message): never => throw new \ErrorException($message));

        try {
            $result = $this->dispatch($composer = new FakeComposer(self::RECIPE), 'remove', ['package' => 'orm']);
        } finally {
            restore_error_handler();
            chmod($closed, 0o755);
        }

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertContains('<e>✗ [CLI_8941] The file could not be removed.</e>', $this->output->lines);
        self::assertContains('  ' . $closed . '/orm.php', $this->output->lines);
        self::assertContains('  Permission denied', $this->output->lines);
        self::assertSame([['install', '--no-interaction']], $composer->calls, 'composer remove never ran');
        self::assertSame($before, $this->tree());
    }

    /** An application with what only the undo of files cannot bring back: an empty directory, a mode and a link. */
    #[Test]
    public function anUndoBringsBackDirectoriesWithTheirModeAndTheLinkOfAFile(): void
    {
        $composer = new FakeComposer(self::RECIPE);
        $this->dispatch($composer, 'add', ['package' => 'orm']);
        $settings = $this->dir . '/config/packages/orm.php';
        $shared   = \dirname($this->dir) . '/orm.php';
        rename($settings, $shared);

        if (! @symlink('../../../orm.php', $settings)) {
            self::markTestSkipped('This system does not let the test create a symbolic link.');
        }

        unlink($this->dir . '/var/.gitkeep');
        chmod($this->dir . '/var', 0o2770);
        chmod($this->dir . '/config/packages', 0o750);
        $before = $this->tree();

        self::assertSame(ExitCode::Failure, $this->dispatch(new FakeComposer(self::RECIPE, failing: ['remove']), 'remove', ['package' => 'orm'])->exitCode);

        clearstatcache();
        self::assertSame('../../../orm.php', readlink($settings));
        self::assertSame([0o2770, 0o750], [fileperms($this->dir . '/var') & 0o7777, fileperms($this->dir . '/config/packages') & 0o7777]);
        self::assertSame($before, $this->tree());
        self::assertContains('  The application is as it was before the command.', $this->output->lines);
    }

    /** composer install would bring the development packages that were left out, and write a lock. */
    #[Test]
    public function anUndoInstallsWhatWasInstalledAndLeavesNoNewLock(): void
    {
        $installed = $this->dir . '/vendor/composer/installed.json';
        file_put_contents($installed, '{"packages": [], "dev": false}');
        $composer         = new FakeComposer(self::RECIPE, failing: ['require']);
        $composer->during = fn(string $command): int|false => $command === 'install' ? file_put_contents($this->dir . '/composer.lock', '{}') : 0;

        self::assertFileDoesNotExist($this->dir . '/composer.lock');
        $this->dispatch($composer, 'add', ['package' => 'orm']);

        self::assertSame(['install', '--no-interaction', '--no-dev'], $composer->calls[1]);
        self::assertFileDoesNotExist($this->dir . '/composer.lock');
        self::assertContains('  The application is as it was before the command.', $this->output->lines);

        file_put_contents($installed, '{"packages": [], "dev": false}');
        $this->dispatch(new FakeComposer(self::RECIPE, failing: ['require', 'install']), 'add', ['package' => 'orm']);
        self::assertContains('  composer.json, composer.lock and the other files are as they were; run composer install --no-dev to bring vendor/ back.', $this->output->lines);
    }

    /** Writing over it would lose what it holds. */
    #[Test]
    #[Group('fail-closed')]
    #[RequiresPhpExtension('posix')]
    public function variablesAreNotWrittenOverAFileThatCannotBeRead(): void
    {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('Root reads every file.');
        }

        chmod($this->dir . '/.env.example', 0o200);
        $result = $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'orm']);
        chmod($this->dir . '/.env.example', 0o644);

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertSame("APP_ENV=local\n", file_get_contents($this->dir . '/.env.example'));
        self::assertContains('  Permission denied', $this->output->lines);
    }
}
