<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Support;

use KaririCode\Cli\Contract\ComposerRunner;

/** Installs and removes one fake package in vendor/, as Composer would, and records the calls. */
final class FakeComposer implements ComposerRunner
{
    /** @var list<list<string>> */
    public array $calls = [];

    /** @param array<string, mixed> $recipe */
    public function __construct(
        private readonly array $recipe,
        private readonly int $exitCode = 0,
    ) {}

    #[\Override]
    public function run(array $arguments, string $workingDirectory): int
    {
        $this->calls[] = $arguments;
        $package       = $workingDirectory . '/vendor/kariricode/orm';

        if ($this->exitCode === 0 && $arguments[0] === 'require') {
            @mkdir($package . '/recipe', 0o777, true);
            @mkdir($workingDirectory . '/vendor/composer', 0o777, true);
            file_put_contents($package . '/composer.json', json_encode(['name' => 'kariricode/orm', 'extra' => ['kariricode' => ['recipe' => $this->recipe]]], JSON_THROW_ON_ERROR));
            file_put_contents($package . '/recipe/orm.php', "<?php\n\nreturn [];\n");
            file_put_contents($workingDirectory . '/vendor/composer/installed.json', json_encode(['packages' => [['name' => 'kariricode/orm', 'version' => 'v7.1.0']]], JSON_THROW_ON_ERROR));
        }

        return $this->exitCode;
    }
}
