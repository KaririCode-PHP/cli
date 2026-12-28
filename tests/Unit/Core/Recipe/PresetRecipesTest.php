<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Recipe;

use KaririCode\Cli\Core\Recipe\PresetRecipes;
use KaririCode\Cli\Core\Recipe\RecipeLock;
use KaririCode\Cli\Enum\ProjectPreset;
use KaririCode\Cli\Exception\InvalidRecipeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PresetRecipesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kcli-preset-guard-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->root . '/vendor/composer', 0o700, recursive: true));
        file_put_contents($this->root . '/vendor/composer/installed.json', '{"packages":[{"name":"kariricode/openapi","version":"v3.1.4"},{"name":"kariricode/rest-api","version":"v2.3.1"}]}');
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $entry) {
            \assert($entry instanceof \SplFileInfo);
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->root);
    }

    #[Test]
    public function appliesBothApiRecipesAndRecordsTheInstalledVersionsAndFiles(): void
    {
        $mappings = [
            'openapi'  => ['recipe/openapi.php' => 'config/packages/openapi.php', 'recipe/OpenApiExportTest.php' => 'tests/OpenApiExportTest.php'],
            'rest-api' => ['recipe/rest-api.php' => 'config/packages/rest-api.php', 'recipe/BuildCatalog.php' => 'src/Console/BuildCatalog.php'],
        ];
        foreach ($mappings as $package => $files) {
            $this->writeRecipe($package, ['files' => $files]);
        }

        $paths = new PresetRecipes()->apply($this->root, ProjectPreset::Api);
        $lock  = RecipeLock::read($this->root);
        self::assertSame(['kariricode/openapi', 'kariricode/rest-api'], array_keys($lock));
        self::assertSame('v3.1.4', $lock['kariricode/openapi']->version);
        self::assertSame('v2.3.1', $lock['kariricode/rest-api']->version);
        $expected = [RecipeLock::FILE];
        foreach ($mappings as $package => $files) {
            $entry = $lock['kariricode/' . $package];
            self::assertSame(array_values($files), array_keys($entry->files));
            self::assertSame([], $entry->directories);
            self::assertSame([], $entry->env);
            foreach ($files as $source => $target) {
                $expected[] = $target;
                $content    = "<?php // $package/$source";
                self::assertSame($content, file_get_contents($this->root . '/' . $target));
                self::assertSame(hash('sha256', $content), $entry->files[$target]);
            }
        }
        self::assertEqualsCanonicalizing($expected, $paths);
    }

    #[Test]
    public function minimalDoesNotRequireInstalledPackagesOrCreateALock(): void
    {
        self::assertSame([], new PresetRecipes()->apply($this->root, ProjectPreset::Minimal));
        self::assertFileDoesNotExist($this->root . '/' . RecipeLock::FILE);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesToRecordARecipeWithoutItsInstalledVersion(): void
    {
        file_put_contents($this->root . '/vendor/composer/installed.json', '{"packages":[]}');
        $this->writeRecipe('openapi', ['files' => ['recipe/openapi.php' => 'config/packages/openapi.php']]);
        $this->expectException(InvalidRecipeException::class);
        try {
            new PresetRecipes()->apply($this->root, ProjectPreset::Api);
        } finally {
            self::assertFileDoesNotExist($this->root . '/config/packages/openapi.php');
            self::assertFileDoesNotExist($this->root . '/' . RecipeLock::FILE);
        }
    }

    /** @param array{files?: array<string, string>, directories?: list<string>, env?: array<string, string>} $manifest */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('nonFileRecipes')]
    public function refusesRecipesThatAreNotFileOnly(array $manifest): void
    {
        $this->writeRecipe('openapi', $manifest);
        $this->expectException(InvalidRecipeException::class);
        try {
            new PresetRecipes()->apply($this->root, ProjectPreset::Api);
        } finally {
            self::assertDirectoryDoesNotExist($this->root . '/config');
            self::assertDirectoryDoesNotExist($this->root . '/var');
            self::assertFileDoesNotExist($this->root . '/.env.example');
            self::assertFileDoesNotExist($this->root . '/' . RecipeLock::FILE);
        }
    }

    /** @return iterable<string, array{array{files?: array<string, string>, directories?: list<string>, env?: array<string, string>}}> */
    public static function nonFileRecipes(): iterable
    {
        $files = ['recipe/openapi.php' => 'config/packages/openapi.php'];

        yield 'empty' => [[]];
        yield 'files and directories' => [['files' => $files, 'directories' => ['var/catalog']]];
        yield 'files and environment' => [['files' => $files, 'env' => ['CATALOG_TITLE' => 'Catalog']]];
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('unapprovedMappings')]
    public function rejectsMappingsOutsideThePresetContract(string $package, string $source, string $target): void
    {
        $recipes           = ['openapi' => ['recipe/openapi.php' => 'config/packages/openapi.php'], 'rest-api' => ['recipe/rest-api.php' => 'config/packages/rest-api.php']];
        $recipes[$package] = [$source => $target];
        foreach ($recipes as $name => $files) {
            $this->writeRecipe($name, ['files' => $files]);
        }

        try {
            $this->expectException(InvalidRecipeException::class);
            new PresetRecipes()->apply($this->root, ProjectPreset::Api);
        } finally {
            self::assertFileDoesNotExist($this->root . '/' . $target);
            self::assertFileDoesNotExist($this->root . '/' . RecipeLock::FILE);
        }
    }

    /** @param array{files?: array<string, string>, directories?: list<string>, env?: array<string, string>} $manifest */
    private function writeRecipe(string $package, array $manifest): void
    {
        $directory = $this->root . '/vendor/kariricode/' . $package;
        self::assertTrue(mkdir($directory . '/recipe', 0o700, recursive: true));
        foreach (array_keys($manifest['files'] ?? []) as $source) {
            file_put_contents($directory . '/' . $source, "<?php // $package/$source");
        }
        file_put_contents($directory . '/composer.json', json_encode(
            ['extra' => ['kariricode' => ['recipe' => $manifest]]],
            JSON_THROW_ON_ERROR,
        ));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function unapprovedMappings(): iterable
    {
        yield 'unrelated test destination' => ['openapi', 'recipe/OpenApiExportTest.php', 'tests/OtherTest.php'];
        yield 'unrelated package' => ['rest-api', 'recipe/OpenApiExportTest.php', 'tests/OpenApiExportTest.php'];
        yield 'unrelated source' => ['openapi', 'recipe/OtherTest.php', 'tests/OpenApiExportTest.php'];
    }
}
