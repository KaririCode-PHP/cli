<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Command;

use KaririCode\Cli\Contract\ComposerRunner;
use KaririCode\Cli\Core\Application\ProjectInstaller;
use KaririCode\Cli\Core\Command\Project\NewProjectCommand;
use KaririCode\Cli\Core\Generator\GeneratorRegistry;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\ProjectSetup;
use KaririCode\Console\Core\ConcreteInputDefinition;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Enum\ExitCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(NewProjectCommand::class)]
#[CoversClass(ProjectInstaller::class)]
final class StagedNewProjectTest extends TestCase
{
    private string $cwd;
    private string $directory;
    private RecordingOutput $output;

    protected function setUp(): void
    {
        $cwd = getcwd();
        self::assertIsString($cwd);
        $this->cwd       = $cwd;
        $this->directory = sys_get_temp_dir() . '/kcli-install-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        chdir($this->directory);
        $this->output = new RecordingOutput();
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            \assert($entry instanceof \SplFileInfo);
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->directory);
    }

    #[Test]
    public function installsInPrivateAndPublishesTheCompleteDirectory(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::once())->method('run')->willReturnCallback(
            static function (array $arguments, string $stage): int {
                self::assertSame(['install', '--no-interaction', '--no-progress', '--prefer-dist', '--no-plugins', '--no-scripts'], $arguments);
                self::assertDirectoryDoesNotExist('app');
                self::assertStringContainsString('"name": "app/app"', (string) file_get_contents($stage . '/composer.json'));
                self::writeAutoload($stage);

                return 0;
            },
        );

        self::assertSame(ExitCode::Success, $this->dispatch($composer, ['install' => true]));
        self::assertFileExists('app/vendor/autoload.php');
        self::assertSame(['.', '..', 'app'], scandir('.'));
        self::assertContains('1/3 Generate the application in a private staging directory.', $this->output->lines);
        self::assertContains('2/3 Run the requested setup.', $this->output->lines);
        self::assertContains('Install dependencies with Composer; scripts and plugins are disabled.', $this->output->lines);
        self::assertContains('3/3 Publish the project.', $this->output->lines);
        self::assertNotContains('  composer install', $this->output->lines);
        self::assertContains('  kcli serve', $this->output->lines);
        self::assertContains('  cd app', $this->output->lines);
        self::assertStringContainsString('Application: ' . str_replace('\\', '/', $this->directory) . '/app', str_replace('\\', '/', implode("\n", $this->output->lines)));
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsFailedComposerEvenWithAutoloadAndSuccessfulComposerWithoutAutoload(): void
    {
        foreach ([1, 0] as $status) {
            $composer = $this->createMock(ComposerRunner::class);
            $composer->expects(self::once())->method('run')->willReturnCallback(
                static function (array $arguments, string $stage) use ($status): int {
                    if ($status !== 0) {
                        self::writeAutoload($stage);
                    }

                    return $status;
                },
            );

            self::assertSame(ExitCode::Failure, $this->dispatch($composer, ['install' => true]));
            self::assertSame(['.', '..'], scandir('.'));
        }

        self::assertStringContainsString('Run kcli doctor', implode("\n", $this->output->lines));
    }

    #[Group('fail-closed')]
    #[Test]
    public function preservesAnExistingDirectoryAndNeverInstallsIntoIt(): void
    {
        mkdir('app');
        file_put_contents('app/keep.txt', 'keep');
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::never())->method('run');

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, ['install' => true]));
        self::assertSame(['.', '..', 'keep.txt'], scandir('app'));
        self::assertSame('keep', file_get_contents('app/keep.txt'));
        self::assertContains(
            'The project destination already exists. Choose a new directory name; staged installation does not overwrite it.',
            $this->output->lines,
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function preservesADestinationThatAppearsDuringInstall(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::once())->method('run')->willReturnCallback(
            static function (array $arguments, string $stage): int {
                self::writeAutoload($stage);
                mkdir('app');
                file_put_contents('app/keep.txt', 'concurrent');

                return 0;
            },
        );

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, ['install' => true]));
        self::assertSame(['.', '..', 'app'], scandir('.'));
        self::assertSame(['.', '..', 'keep.txt'], scandir('app'));
    }

    #[Test]
    public function dryRunDoesNotCreateAClaimOrInvokeComposer(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::never())->method('run');

        self::assertSame(ExitCode::Success, $this->dispatch($composer, ['install' => true, 'dry-run' => true]));
        self::assertSame(['.', '..'], scandir('.'));
        self::assertStringContainsString('No process was started', implode("\n", $this->output->lines));
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnotherStagedInstallWithoutTouchingItsClaim(): void
    {
        mkdir('.kcli-install-app');
        file_put_contents('.kcli-install-app/owned', 'preserve');
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::never())->method('run');

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, ['install' => true], 'App'));
        self::assertSame('preserve', file_get_contents('.kcli-install-app/owned'));
        self::assertDirectoryDoesNotExist('app');
        self::assertContains(
            'Could not reserve the project name. Verify the parent is writable and that another kcli install is not running.',
            $this->output->lines,
        );
        $cwd = str_replace('\\', '/', (string) getcwd());
        self::assertContains(
            'Check this reservation directory: ' . $cwd . '/.kcli-install-app',
            array_map(static fn(string $line): string => str_replace('\\', '/', $line), $this->output->lines),
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsGeneratorOutputOutsideItsStageBeforeWritingFiles(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::never())->method('run');

        $status = new ProjectInstaller($composer)->install(
            generate: fn(string $stage): array => [
                new GeneratedFile(path: $stage . '/valid.php', content: 'valid', label: 'Valid'),
                new GeneratedFile(path: $this->directory . '/outside.php', content: 'outside', label: 'Outside'),
            ],
            target: $this->directory . '/app',
            output: $this->output,
        );

        self::assertSame(ExitCode::Failure, $status);
        self::assertSame(['.', '..'], scandir('.'));
        self::assertContains(
            'A generator returned a path outside the staging directory. No project was published.',
            $this->output->lines,
        );
    }

    #[Test]
    public function explicitlyDisablingInstallKeepsTheGenerationOnlyPath(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::never())->method('run');

        self::assertSame(ExitCode::Success, $this->dispatch($composer, ['no-install' => true]));
        self::assertFileExists('app/composer.json');
        self::assertFileDoesNotExist('app/vendor/autoload.php');
        self::assertContains('  composer install', $this->output->lines);
    }

    #[Test]
    public function apiPreviewShowsThePresetWithoutInvokingComposer(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::never())->method('run');

        self::assertSame(ExitCode::Success, $this->dispatch($composer, ['preset' => 'api', 'dry-run' => true]));
        self::assertSame(['.', '..'], scandir('.'));
        self::assertStringContainsString('Would apply the package recipes', implode("\n", $this->output->lines));
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesToPublishApiIfAnInstalledPackageHasNoRecipe(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::once())->method('run')->willReturnCallback(
            static function (array $arguments, string $stage): int {
                self::writeAutoload($stage);
                mkdir($stage . '/vendor/kariricode/openapi', 0o755, recursive: true);
                file_put_contents($stage . '/vendor/kariricode/openapi/composer.json', '{"name":"kariricode/openapi"}');

                return 0;
            },
        );

        self::assertSame(ExitCode::Failure, $this->dispatch($composer, ['preset' => 'api']));
        self::assertSame(['.', '..'], scandir('.'));
        self::assertStringContainsString('CLI_8921', implode("\n", $this->output->lines));
    }

    #[Test]
    public function stagedInstallAllowsExplicitlySkippingGit(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::once())->method('run')->willReturnCallback(
            static function (array $arguments, string $stage): int {
                self::writeAutoload($stage);

                return 0;
            },
        );

        self::assertSame(ExitCode::Success, $this->dispatch($composer, ['install' => true, 'no-git' => true], '  SampleApp  '));
        self::assertFileExists('SampleApp/composer.json');
        self::assertDirectoryDoesNotExist('SampleApp/.git');
    }

    #[Test]
    public function anEmptyScaffoldFailsToPublishAndReleasesItsReservation(): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::never())->method('run');

        $status = new ProjectInstaller($composer)->install(
            generate: static fn(string $stage): array => [],
            target: $this->directory . '/app',
            output: $this->output,
            setup: new ProjectSetup(composer: false, git: false),
        );

        self::assertSame(ExitCode::Failure, $status);
        self::assertSame(['.', '..'], scandir('.'));
        self::assertContains('Could not publish the staged project. Check permissions and choose a new directory name.', $this->output->lines);
        self::assertNotContains('Install dependencies with Composer; scripts and plugins are disabled.', $this->output->lines);
    }

    #[Test]
    public function declaresThePresetValueAndAllOtherSetupOptionsAsFlags(): void
    {
        $command    = new NewProjectCommand(new GeneratorRegistry());
        $definition = new ConcreteInputDefinition();
        $command->configure($definition);

        self::assertTrue($definition->getArgument('directory')->required);
        self::assertTrue($definition->getOption('preset')->acceptsValue);
        foreach (['dry-run', 'install', 'no-install', 'git', 'no-git', 'force'] as $flag) {
            self::assertFalse($definition->getOption($flag)->acceptsValue, $flag);
        }
    }

    /** @return iterable<string, array{string, array<string, bool|string>}> */
    public static function invalidRequests(): iterable
    {
        yield 'current directory' => ['.', ['install' => true]];
        yield 'parent path' => ['../outside', ['install' => true]];
        yield 'absolute path' => ['/tmp/outside', ['install' => true]];
        yield 'reserved Windows name' => ['NUL', ['install' => true]];
        yield 'force' => ['app', ['install' => true, 'force' => true]];
        yield 'contradictory flags' => ['app', ['install' => true, 'no-install' => true]];
        yield 'contradictory Git flags' => ['app', ['git' => true, 'no-git' => true]];
        yield 'Git with force' => ['app', ['git' => true, 'force' => true]];
        yield 'unknown preset' => ['app', ['preset' => 'unknown']];
        yield 'lower-case reserved device' => ['nul', ['install' => true]];
        yield 'API without recipes' => ['app', ['preset' => 'api', 'no-install' => true]];
    }

    /** @param array<string, bool|string> $options */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('invalidRequests')]
    public function rejectsInvalidRequestsWithoutWriting(string $name, array $options): void
    {
        $composer = $this->createMock(ComposerRunner::class);
        $composer->expects(self::never())->method('run');

        self::assertSame(ExitCode::Invalid, $this->dispatch($composer, $options, $name));
        $message = match ($options['preset'] ?? null) {
            'api'     => 'The API preset needs its installed package recipes.',
            'unknown' => 'Unknown preset.',
            default   => 'Use --install or --git with a new directory name',
        };
        self::assertStringContainsString($message, implode("\n", $this->output->lines));
        self::assertSame(['.', '..'], scandir('.'));
    }

    /** @param array<string, bool|string> $options */
    private function dispatch(ComposerRunner $composer, array $options, string $name = 'app'): ExitCode
    {
        $command    = new NewProjectCommand(new GeneratorRegistry(), new ProjectInstaller($composer));
        $input      = new ArrayInput(['directory' => $name], $options);
        $definition = new ConcreteInputDefinition();
        $command->configure($definition);
        $input->parse($definition);

        return $command->execute($input, $this->output);
    }

    private static function writeAutoload(string $stage): void
    {
        mkdir($stage . '/vendor');
        file_put_contents($stage . '/vendor/autoload.php', "<?php\n");
    }
}
