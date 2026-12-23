<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Support;

use KaririCode\Cli\Contract\ComposerRunner;

/**
 * Installs and removes one fake package, as Composer would: --no-install
 * changes the manifest and the lock that COMPOSER names, and nothing else.
 */
final class FakeComposer implements ComposerRunner
{
    /** @var list<list<string>> the calls that install, as opposed to rehearse */
    public array $calls = [];

    /** @var list<list<string>> */
    public array $rehearsals = [];

    /** @var list<array{string, string, string|null}> the manifest of each rehearsal: its path, its content and its lock */
    public array $copies = [];

    /** @var (\Closure(string, bool): mixed)|null runs before a call ends, with the command and whether it is a rehearsal */
    public ?\Closure $during = null;

    /**
     * @param array<string, mixed> $recipe
     * @param list<string> $failing the commands that end with 1 after they changed the application, and "rehearsal"
     * @param bool $complete whether the package has the files of its recipe
     * @param bool $needed   whether another package requires it, so composer remove leaves it
     */
    public function __construct(
        private readonly array $recipe,
        private readonly array $failing = [],
        private readonly bool $complete = true,
        private readonly bool $needed = false,
    ) {}

    #[\Override]
    public function run(array $arguments, string $workingDirectory): int
    {
        $rehearsal                       = \in_array('--no-install', $arguments, true);
        $manifest                        = getenv('COMPOSER') === false ? $workingDirectory . '/composer.json' : (string) getenv('COMPOSER');
        $rehearsal ? $this->rehearsals[] = $arguments : $this->calls[] = $arguments;

        if ($rehearsal) {
            $lock           = substr($manifest, 0, -5) . '.lock';
            $this->copies[] = [$manifest, (string) file_get_contents($manifest), is_file($lock) ? (string) file_get_contents($lock) : null];
        }

        if ($arguments[0] !== 'install') {
            $this->lock($manifest, $arguments[0] === 'require' || $this->needed);
        }

        if (! $rehearsal) {
            $this->vendor($workingDirectory);
        }

        ($this->during ?? static fn(): null => null)($arguments[0], $rehearsal);

        // As Composer does: remove ends with 2 while vendor/ has the package, and --no-install leaves it there.
        if ($arguments[0] === 'remove' && is_dir($workingDirectory . '/vendor/kariricode/orm')) {
            return 2;
        }

        return \in_array($rehearsal ? 'rehearsal' : $arguments[0], $this->failing, true) ? 1 : 0;
    }

    private function lock(string $manifest, bool $required): void
    {
        file_put_contents($manifest, json_encode(['require' => $required ? ['kariricode/orm' => '^7.1'] : (object) []], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        file_put_contents(substr($manifest, 0, -5) . '.lock', json_encode(['packages' => $required ? [$this->entry()] : []], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** vendor/ as composer.lock says. */
    private function vendor(string $project): void
    {
        $package   = $project . '/vendor/kariricode/orm';
        $installed = str_contains((string) @file_get_contents($project . '/composer.lock'), 'kariricode/orm');
        @mkdir($project . '/vendor/composer', 0o777, true);
        file_put_contents($project . '/vendor/composer/installed.json', json_encode(['packages' => $installed ? [$this->entry()] : []], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        if (! $installed) {
            array_map(static fn(string $path): bool => @unlink($path) || @rmdir($path), [$package . '/composer.json', $package . '/recipe/orm.php', $package . '/recipe', $package, dirname($package)]);

            return;
        }

        @mkdir($package . '/recipe', 0o777, true);
        file_put_contents($package . '/composer.json', json_encode($this->entry(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        if ($this->complete) {
            file_put_contents($package . '/recipe/orm.php', "<?php\n\nreturn [];\n");
        }
    }

    /** @return array<string, mixed> */
    private function entry(): array
    {
        return ['name' => 'kariricode/orm', 'version' => 'v7.1.0', 'autoload' => ['psr-4' => ['KaririCode\\ORM\\' => 'src/']], 'extra' => ['kariricode' => ['recipe' => $this->recipe]]];
    }
}
