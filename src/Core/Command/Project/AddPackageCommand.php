<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Project;

use KaririCode\Cli\Contract\ComposerRunner;
use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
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
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Console\ValueObject\OptionDescriptor;
use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Installs a package with Composer and applies the recipe it declares in
 * `extra.kariricode.recipe`: its files, its directories and the variables
 * it documents in .env.example. kariricode.lock records what was written,
 * so kcli remove undoes it (ADR-017).
 *
 * Preconditions: the working directory is the application root, with
 * composer.json; Composer is on the PATH.
 *
 * Thread-safety: one kcli add or remove at a time in an application.
 *
 * Side effects: runs composer require; writes the recipe's files and
 * kariricode.lock; lines to Output; exit 1 when Composer fails or on any
 * kariricode/contract exception.
 *
 * Example:
 *   kcli add orm
 *
 * References: ADR-016, ADR-017.
 *
 * @see https://getcomposer.org/doc/03-cli.md#require-r
 *
 * @api
 */
#[AsCommand(name: 'add', description: 'Install a package with Composer and apply its recipe')]
final class AddPackageCommand implements Command
{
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

        try {
            $package = PackageReference::fromArgument(InputValue::argument($input, 'package'));

            if (! is_file($project . '/composer.json') || $this->composer->run(['require', $package->requirement(), '--no-interaction'], $project) !== 0) {
                $output->writeln('<error>✗ composer require did not complete in this directory; kcli add changed no file of the application.</error>');

                return ExitCode::Failure;
            }

            $recipe  = Recipe::fromManifest(self::declared(project: $project, package: $package->name));
            $written = $this->installer->apply(recipe: $recipe, package: $project . '/vendor/' . $package->name, project: $project, force: InputValue::flag($input, 'force'));
            $entries = RecipeLock::read($project);

            $entries[$package->name] = new InstalledRecipe(
                version: RecipeLock::installedVersion(project: $project, package: $package->name),
                files: $written->files,
                directories: $written->directories,
                env: $written->env,
            );
            RecipeLock::write($project, $entries);
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        self::report(written: $written, output: $output);
        $output->writeln('<info>✓</info> ' . $package->name . ($recipe->files === [] && $recipe->directories === [] && $recipe->env === [] ? ': installed; it declares no recipe' : ': installed and its recipe applied'));

        return ExitCode::Success;
    }

    /** extra.kariricode.recipe of the installed package, or null. */
    private static function declared(string $project, string $package): mixed
    {
        /** @var mixed $manifest */
        $manifest = json_decode((string) file_get_contents($project . '/vendor/' . $package . '/composer.json'), true);
        /** @var mixed $extra */
        $extra = \is_array($manifest) ? ($manifest['extra'] ?? null) : null;
        /** @var mixed $kariricode */
        $kariricode = \is_array($extra) ? ($extra['kariricode'] ?? null) : null;

        return \is_array($kariricode) ? ($kariricode['recipe'] ?? null) : null;
    }

    private static function report(InstalledRecipe $written, Output $output): void
    {
        foreach (array_keys($written->files) as $file) {
            $output->writeln('<info>  wrote</info>  ' . AnsiFormatter::escape($file));
        }

        foreach ($written->directories as $directory) {
            $output->writeln('<info>  created</info>  ' . AnsiFormatter::escape($directory) . '/');
        }

        foreach ($written->env as $variable) {
            $output->writeln('<info>  documented</info>  ' . $variable . ' in .env.example');
        }
    }
}
