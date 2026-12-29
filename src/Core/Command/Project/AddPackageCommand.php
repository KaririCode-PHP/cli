<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Project;

use KaririCode\Cli\Contract\ComposerRunner;
use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Recipe\PackageChange;
use KaririCode\Cli\Core\Recipe\RecipeInstaller;
use KaririCode\Cli\Core\Recipe\RecipeLock;
use KaririCode\Cli\ValueObject\InstalledRecipe;
use KaririCode\Cli\ValueObject\PackageReference;
use KaririCode\Cli\ValueObject\Recipe;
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
 * Installs a package with Composer and applies the recipe it declares in
 * `extra.kariricode.recipe`: its files, its directories and the variables
 * it documents in .env.example. kariricode.lock records what was written,
 * so kcli remove undoes it. Composer first works the change out in a copy
 * of the manifest, and a file of the recipe that exists refuses it before
 * anything changes; a later failure, or a signal, puts the application back
 * as it was (ADR-017).
 *
 * Preconditions: the working directory is the application root, with
 * composer.json; Composer is on the PATH.
 *
 * Thread-safety: one kcli add or remove at a time in an application.
 *
 * Side effects: runs composer require, and composer install to undo it;
 * writes the recipe's files and kariricode.lock; lines to Output; exit 1
 * when Composer fails or on any kariricode/contract exception.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Cli\Contract\ComposerRunner;
 * use KaririCode\Cli\Core\Command\Project\AddPackageCommand;
 * use KaririCode\Console\Core\Input\ArgvInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Provider\ConsoleServiceProvider;
 *
 * $project = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(4));
 * mkdir("{$project}/vendor/kariricode/orm", recursive: true);
 * file_put_contents("{$project}/composer.json", '{}');
 * $manifest = '{"extra":{"kariricode":{"recipe":{"env":{"DATABASE_URL":"sqlite::memory:"}}}}}';
 * file_put_contents("{$project}/vendor/kariricode/orm/composer.json", $manifest);
 * chdir($project);
 * $composer = new class implements ComposerRunner {   // stands in for the composer binary
 *     public function run(array $arguments, string $workingDirectory): int
 *     {
 *         return 0;
 *     }
 * };
 * $application = ConsoleServiceProvider::buildApplication();
 * $application->add(new AddPackageCommand($composer));
 * $output = new BufferedOutput();
 *
 * $status = $application->dispatch(new ArgvInput(['add', 'orm']), $output);
 *
 * assert($status === 0);
 * assert(file_get_contents("{$project}/.env.example") === "DATABASE_URL=sqlite::memory:\n");
 * chdir(sys_get_temp_dir());
 * array_map(unlink(...), ["{$project}/.env.example", "{$project}/kariricode.lock"]);
 * unlink("{$project}/composer.json");
 * unlink("{$project}/vendor/kariricode/orm/composer.json");
 * array_map(rmdir(...), ["{$project}/vendor/kariricode/orm", "{$project}/vendor/kariricode"]);
 * array_map(rmdir(...), ["{$project}/vendor", $project]);
 * ```
 *
 * References: ADR-016, ADR-017.
 *
 * @see https://getcomposer.org/doc/03-cli.md#require-r
 *
 * @api
 */
#[AsCommand(name: 'add', description: 'Install a package with Composer and apply its recipe')]
final class AddPackageCommand implements Command, Signalable
{
    /** @var list<Signal> */
    public array $subscribedSignals {
        get => [Signal::Interrupt, Signal::Terminate, Signal::Hangup];
    }

    /** The change under way, which a signal interrupts. */
    private ?PackageChange $change = null;

    public string $name {
        get => 'add';
    }

    public string $description {
        get => 'Install a package with Composer and apply its recipe';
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
            description: 'The package, such as orm (kariricode/orm), with an optional constraint: orm:^7.1',
            required: true,
        ));

        $definition->addOption(new OptionDescriptor(
            name: 'force',
            description: 'Replace files of the recipe that exist',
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
            $recipe  = $this->planned(change: $change, package: $package, force: $force);
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        if ($recipe === null) {
            $output->writeln('<e>✗ composer require did not complete in this directory; kcli add changed nothing.</e>');

            return ExitCode::Failure;
        }

        $written = null;

        try {
            $written = $change->compose(['require', $package->requirement(), '--no-interaction'])
                ? $this->apply(change: $change, package: $package->name, entries: $entries, force: $force)
                : null;
        } catch (ExceptionInterface $e) {
            ScaffoldRunner::report($e, $output);
        } finally {
            $written === null && $change->undo($output);
        }

        return $written === null ? ExitCode::Failure : self::report(package: $package->name, recipe: $recipe, written: $written, output: $output);
    }

    /** False before the change begins: the signal then ends kcli, as without the command. */
    #[\Override]
    public function handleSignal(Signal $signal): bool
    {
        $this->change?->interrupt();

        return $this->change !== null;
    }

    /**
     * The recipe of the version Composer would install, which the application
     * has room for; null when Composer would install none.
     *
     * @throws ExceptionInterface
     */
    private function planned(PackageChange $change, PackageReference $package, bool $force): ?Recipe
    {
        $packages = is_file($change->project . '/composer.json') ? $change->rehearse('require', $package->requirement()) : null;

        if ($packages === null) {
            return null;
        }

        $recipe = Recipe::ofPackage($packages[$package->name] ?? null);
        $this->installer->refuseConflicts(recipe: $recipe, project: $change->project, force: $force);

        return $recipe;
    }

    /**
     * Applies the recipe of the package Composer installed and records it,
     * with what an earlier add of the package recorded.
     *
     * @param array<string, InstalledRecipe> $entries
     *
     * @return InstalledRecipe what this run wrote
     *
     * @throws ExceptionInterface
     */
    private function apply(PackageChange $change, string $package, array $entries, bool $force): InstalledRecipe
    {
        $directory = $change->project . '/vendor/' . $package;
        $recipe    = Recipe::ofPackage(json_decode((string) file_get_contents($directory . '/composer.json'), true));
        $change->remember([...array_values($recipe->files), ...array_map(static fn(string $created): string => $created . '/.gitkeep', $recipe->directories)]);

        $written = $this->installer->apply(recipe: $recipe, package: $directory, project: $change->project, force: $force);
        $earlier = $entries[$package] ?? new InstalledRecipe(version: '');
        $entry   = new InstalledRecipe(
            version: RecipeLock::installedVersion(project: $change->project, package: $package),
            files: $written->files + $earlier->files,
            directories: array_values(array_unique([...$earlier->directories, ...$written->directories])),
            env: array_values(array_unique([...$earlier->env, ...$written->env])),
        );
        RecipeLock::write($change->project, [...$entries, $package => $entry]);

        return $written;
    }

    private static function report(string $package, Recipe $recipe, InstalledRecipe $written, Output $output): ExitCode
    {
        // A file named with digits only is an int key, which escape() does not take: hence the string.
        foreach (array_keys($written->files) as $file) {
            $output->writeln('<info>  wrote</info>  ' . AnsiFormatter::escape("{$file}"));
        }

        foreach ($written->directories as $directory) {
            $output->writeln('<info>  created</info>  ' . AnsiFormatter::escape($directory) . '/');
        }

        foreach ($written->env as $variable) {
            $output->writeln('<info>  documented</info>  ' . $variable . ' in .env.example');
        }

        $output->writeln('<info>✓</info> ' . $package . ($recipe->files === [] && $recipe->directories === [] && $recipe->env === [] ? ': installed; it declares no recipe' : ': installed and its recipe applied'));

        return ExitCode::Success;
    }
}
