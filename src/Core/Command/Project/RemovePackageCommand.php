<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Project;

use KaririCode\Cli\Contract\ComposerRunner;
use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Cli\Core\Application\ScaffoldRunner;
use KaririCode\Cli\Core\Recipe\RecipeInstaller;
use KaririCode\Cli\Core\Recipe\RecipeLock;
use KaririCode\Cli\ValueObject\PackageReference;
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
 * Reverts what kcli add wrote for a package, as kariricode.lock records
 * it, and then removes the package with Composer (ADR-017). A file changed
 * since kcli add wrote it is kept unless --force; a directory is removed
 * only when nothing but its .gitkeep is left in it.
 *
 * Preconditions: the working directory is the application root, with
 * composer.json; Composer is on the PATH.
 *
 * Thread-safety: one kcli add or remove at a time in an application.
 *
 * Side effects: removes the recipe's files and directories, rewrites
 * .env.example and kariricode.lock, runs composer remove; lines to Output;
 * exit 1 when Composer fails or on any kariricode/contract exception.
 *
 * Example:
 *   kcli remove orm
 *
 * References: ADR-017.
 *
 * @see https://getcomposer.org/doc/03-cli.md#remove-rm-uninstall
 *
 * @api
 */
#[AsCommand(name: 'remove', description: 'Revert the recipe of a package and remove it with Composer')]
final class RemovePackageCommand implements Command
{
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
            description: 'Remove files of the recipe even when they changed',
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
            $entries = RecipeLock::read($project);
            $entry   = $entries[$package->name] ?? null;
            $kept    = $entry === null ? [] : $this->installer->revert(installed: $entry, project: $project, force: InputValue::flag($input, 'force'));

            if ($entry !== null) {
                unset($entries[$package->name]);
                RecipeLock::write($project, $entries);
            }

            $name = $package->name;
        } catch (ExceptionInterface $e) {
            return ScaffoldRunner::report($e, $output);
        }

        foreach (array_keys($entry === null ? [] : $entry->files) as $file) {
            $output->writeln(\in_array($file, $kept, true)
                ? '<comment>  kept</comment>  ' . AnsiFormatter::escape($file) . ' (changed since kcli add wrote it; --force removes it)'
                : '<info>  removed</info>  ' . AnsiFormatter::escape($file));
        }

        if ($this->composer->run(['remove', $name, '--no-interaction'], $project) !== 0) {
            $output->writeln('<error>✗ composer remove did not complete; the recipe is reverted, so run composer remove again.</error>');

            return ExitCode::Failure;
        }

        $output->writeln('<info>✓</info> ' . $name . ': removed' . ($entry === null ? '; kariricode.lock recorded no recipe of it' : ' with its recipe'));

        return ExitCode::Success;
    }
}
