<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Project;

use KaririCode\Cli\Contract\ComposerRunner;
use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Recipe\PackageChange;
use KaririCode\Cli\Core\Recipe\PackageUsage;
use KaririCode\Cli\Core\Recipe\RecipeInstaller;
use KaririCode\Cli\Core\Recipe\RecipeLock;
use KaririCode\Cli\Exception\PackageInUseException;
use KaririCode\Cli\ValueObject\InstalledRecipe;
use KaririCode\Cli\ValueObject\PackageReference;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Contract\Signalable;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Enum\Signal;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Console\ValueObject\OptionDescriptor;
use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Reverts what kcli add wrote for a package, as kariricode.lock records
 * it, and then removes the package with Composer (ADR-017). Composer first
 * works the change out in a copy of the manifest: while a file that stays
 * in bin/, config/, public/ or src/ names a class that would be gone, the
 * command refuses before anything changes, unless --force. A file changed
 * since kcli add wrote it is kept unless --force; a directory is removed
 * only when nothing but its .gitkeep is left in it. A later failure, or a
 * signal, puts the application back as it was.
 *
 * Preconditions: the working directory is the application root, with
 * composer.json; Composer is on the PATH.
 *
 * Thread-safety: one kcli add or remove at a time in an application.
 *
 * Side effects: removes the recipe's files and directories, rewrites
 * .env.example and kariricode.lock, runs composer remove, and composer
 * install to undo it; lines to Output; exit 1 when Composer fails or on any
 * kariricode/contract exception.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Contract\ComposerRunner;
 * use KaririCode\Cli\Core\Command\Project\RemovePackageCommand;
 * use KaririCode\Cli\ValueObject\InstalledRecipe;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $project = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(4));
 * mkdir($project);
 * file_put_contents("{$project}/composer.json", '{}');
 * file_put_contents("{$project}/orm.php", "<?php\n");
 * $entry = new InstalledRecipe('v7.1.0', files: ['orm.php' => hash('sha256', "<?php\n")]);
 * $lock = ['kariricode/orm' => ['version' => $entry->version, 'files' => $entry->files]];
 * file_put_contents("{$project}/kariricode.lock", json_encode($lock));
 * chdir($project);
 * $composer = new class implements ComposerRunner {   // stands in for the composer binary
 *     public function run(array $arguments, string $workingDirectory): int
 *     {
 *         return 0;
 *     }
 * };
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new RemovePackageCommand($composer));
 * $output = new BufferedOutput();
 *
 * $status = $application->dispatch(new ArgvInput(['remove', 'orm']), $output);
 *
 * assert($status === 0);
 * assert(!is_file("{$project}/orm.php"));   // unchanged since kcli add wrote it
 * array_map(unlink(...), ["{$project}/composer.json", "{$project}/kariricode.lock"]);
 * rmdir($project);
 * ```
 *
 * References: ADR-017.
 *
 * @see https://getcomposer.org/doc/03-cli.md#remove-rm-uninstall
 *
 * @api
 */
#[AsCommand(name: 'remove', description: 'Revert the recipe of a package and remove it with Composer')]
final class RemovePackageCommand implements Command, Signalable
{
    /** @var list<Signal> */
    public array $subscribedSignals {
        get => [Signal::Interrupt, Signal::Terminate, Signal::Hangup];
    }

    /** The change under way, which a signal interrupts. */
    private ?PackageChange $change = null;

    public string $name {
        get => 'remove';
    }

    public string $description {
        get => 'Revert the recipe of a package and remove it with Composer';
    }

    public function __construct(
        private readonly ComposerRunner $composer,
        private readonly RecipeInstaller $installer = new RecipeInstaller(),
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(
            name: 'package',
            description: 'The package, such as orm (kariricode/orm)',
            required: true,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'force',
            description: 'Remove files of the recipe even when they changed, and the package even when a file uses it',
            shortcut: 'f',
            acceptsValue: false,
            default: false,
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $project = rtrim((string) getcwd(), '/\\');
        $force   = InputValue::flag($input, 'force');

        try {
            $package = PackageReference::fromArgument(InputValue::argument($input, 'package'));
            $entries = RecipeLock::read($project);
            $change  = $this->change = new PackageChange($this->composer, $project);
            $using   = $this->using(change: $change, package: $package->name, installed: $entries[$package->name] ?? null, force: $force);
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        if ($using === null) {
            $output->writeln('<e>✗ composer remove did not complete in this directory; kcli remove changed nothing.</e>');

            return ExitCode::Failure;
        }

        $kept = null;

        try {
            $kept = $this->remove(change: $change, package: $package->name, entries: $entries, force: $force);
        } catch (ExceptionInterface $e) {
            ScaffoldRunner::report($e, $output);
        } finally {
            $kept === null && $change->undo($output);
        }

        if ($kept === null) {
            return ExitCode::Failure;
        }

        self::report(files: array_keys($entries[$package->name]->files ?? []), kept: $kept, using: $using, output: $output);
        $output->writeln('<info>✓</info> ' . $package->name . ': removed' . (isset($entries[$package->name]) ? ' with its recipe' : '; kariricode.lock recorded no recipe of it'));

        return ExitCode::Success;
    }

    /** False before the change begins: the signal then ends kcli, as without the command. */
    #[\Override]
    public function handleSignal(Signal $signal): bool
    {
        $this->change?->interrupt();

        return $this->change !== null;
    }

    /**
     * The files of the application that would name a class that is gone; null
     * when Composer would not remove the package.
     *
     * @return list<string>|null
     *
     * @throws PackageInUseException 8946 when there are such files, unless $force
     */
    private function using(PackageChange $change, string $package, ?InstalledRecipe $installed, bool $force): ?array
    {
        $staying = is_file($change->project . '/composer.json') ? $change->rehearse('remove', $package) : null;

        if ($staying === null) {
            return null;
        }

        $files = PackageUsage::files(
            project: $change->project,
            namespaces: PackageUsage::lost($change->installed(), $staying),
            except: $installed === null ? [] : $this->installer->removable(installed: $installed, project: $change->project, force: $force),
        );

        if ($files !== [] && ! $force) {
            throw PackageInUseException::byFiles($files);
        }

        return $files;
    }

    /**
     * Reverts the recipe and then removes the package, so that a script
     * Composer runs never finds settings of a package that is gone.
     *
     * @param array<string, InstalledRecipe> $entries
     *
     * @return list<string>|null the files kept because they changed; null when Composer did not complete
     *
     * @throws ExceptionInterface
     */
    private function remove(PackageChange $change, string $package, array $entries, bool $force): ?array
    {
        $installed = $entries[$package] ?? null;
        $kept      = [];

        if ($installed !== null) {
            $change->remember([...array_keys($installed->files), ...array_map(static fn(string $created): string => $created . '/.gitkeep', $installed->directories)]);
            $kept = $this->installer->revert(installed: $installed, project: $change->project, force: $force);
            unset($entries[$package]);
            RecipeLock::write($change->project, $entries);
        }

        return $change->compose(['remove', $package, '--no-interaction']) ? $kept : null;
    }

    /**
     * @param list<string> $files
     * @param list<string> $kept
     * @param list<string> $using
     */
    private static function report(array $files, array $kept, array $using, Output $output): void
    {
        // A file named with digits only is an int key, which escape() does not take: hence the string.
        foreach ($files as $file) {
            $output->writeln(\in_array($file, $kept, true)
                ? '<comment>  kept</comment>  ' . AnsiFormatter::escape("{$file}") . ' (changed since kcli add wrote it; --force removes it)'
                : '<info>  removed</info>  ' . AnsiFormatter::escape("{$file}"));
        }

        foreach ($using as $file) {
            $output->writeln('<comment>  still uses it</comment>  ' . AnsiFormatter::escape($file));
        }
    }
}
