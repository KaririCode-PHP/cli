<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Core\Command\Project\AddPackageCommand;
use KaririCode\Cli\Core\Command\Project\RemovePackageCommand;
use KaririCode\Cli\Core\Recipe\RecipeInstaller;
use KaririCode\Cli\Core\Recipe\RecipeLock;
use KaririCode\Cli\Tests\Support\FakeComposer;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Cli\ValueObject\PackageReference;
use KaririCode\Cli\ValueObject\Recipe;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Console\ValueObject\CommandResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddPackageCommand::class)]
#[CoversClass(RemovePackageCommand::class)]
#[CoversClass(RecipeInstaller::class)]
#[CoversClass(RecipeLock::class)]
#[CoversClass(Recipe::class)]
#[CoversClass(PackageReference::class)]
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
        $this->dir = sys_get_temp_dir() . '/kcli-add-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        file_put_contents($this->dir . '/composer.json', '{}');
        file_put_contents($this->dir . '/.env.example', "APP_ENV=local\n");
    }

    protected function tearDown(): void
    {
        $paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($paths as $path) {
            \assert($path instanceof \SplFileInfo);
            $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }

        rmdir($this->dir);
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

    #[Test]
    public function addRefusesAnExistingFileABadNameAndARecipeThatLeavesTheApplication(): void
    {
        mkdir($this->dir . '/config/packages', 0o777, true);
        file_put_contents($this->dir . '/config/packages/orm.php', '<?php');

        self::assertSame(ExitCode::Failure, $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'orm'])->exitCode);
        self::assertStringContainsString('[CLI_8940]', implode("\n", $this->output->lines));
        self::assertDirectoryDoesNotExist($this->dir . '/var');

        self::assertSame(ExitCode::Failure, $this->dispatch(new FakeComposer(self::RECIPE), 'add', ['package' => 'Orm Tools'])->exitCode);
        self::assertStringContainsString('[CLI_8904]', implode("\n", $this->output->lines));

        self::assertSame(ExitCode::Failure, $this->dispatch(new FakeComposer(['files' => ['recipe/orm.php' => '../outside.php']]), 'add', ['package' => 'orm'])->exitCode);
        self::assertStringContainsString('[CLI_8921]', implode("\n", $this->output->lines));
        self::assertFileDoesNotExist(\dirname($this->dir) . '/outside.php');
    }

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
    public function missingProjectManifestDoesNotInvokeComposer(): void
    {
        unlink($this->dir . '/composer.json');
        $composer = new FakeComposer(self::RECIPE);

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, 'add', ['package' => 'orm'])->exitCode);
        self::assertSame([], $composer->calls);
        self::assertFileDoesNotExist($this->dir . '/' . RecipeLock::FILE);
        self::assertDirectoryDoesNotExist($this->dir . '/vendor');
    }

    #[Test]
    public function aFailedComposerChangesNothing(): void
    {
        self::assertSame(ExitCode::Failure, $this->dispatch(new FakeComposer(self::RECIPE, exitCode: 1), 'add', ['package' => 'orm'])->exitCode);
        self::assertFileDoesNotExist($this->dir . '/' . RecipeLock::FILE);
        self::assertFalse(Recipe::contained('/etc/passwd') || Recipe::contained('a/../../b') || Recipe::contained('C:\\x'));
    }

    /**
     * @param array<string, string> $arguments
     * @param array<string, bool> $options
     */
    private function dispatch(FakeComposer $composer, string $command, array $arguments, array $options = []): CommandResult
    {
        $this->output = new RecordingOutput();
        $console      = ConsoleServiceProvider::buildApplication()->add(new AddPackageCommand($composer))->add(new RemovePackageCommand($composer));
        $cwd          = (string) getcwd();
        chdir($this->dir);

        try {
            return $console->run($command, new ArrayInput($arguments, $options), $this->output);
        } finally {
            chdir($cwd);
        }
    }
}
