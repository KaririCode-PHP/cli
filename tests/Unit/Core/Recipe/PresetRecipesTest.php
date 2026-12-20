<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Recipe;

use KaririCode\Cli\Core\Recipe\PresetRecipes;
use KaririCode\Cli\Enum\ProjectPreset;
use KaririCode\Cli\Exception\InvalidRecipeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PresetRecipesTest extends TestCase
{
    #[Test]
    #[DataProvider('unapprovedMappings')]
    public function rejectsTestFilesOutsideTheApprovedRecipeMapping(string $package, string $source, string $target): void
    {
        $root = sys_get_temp_dir() . '/kcli-preset-guard-' . bin2hex(random_bytes(8));
        $api  = $root . '/vendor/kariricode/openapi';
        $rest = $root . '/vendor/kariricode/rest-api';
        self::assertTrue(mkdir($api . '/recipe', 0o700, true));
        self::assertTrue(mkdir($rest . '/recipe', 0o700, true));
        self::assertTrue(mkdir($root . '/vendor/composer'));
        file_put_contents($root . '/vendor/composer/installed.json', '{"packages":[{"name":"kariricode/openapi","version":"v3.1.4"},{"name":"kariricode/rest-api","version":"v2.3.1"}]}');
        foreach ([$api, $rest] as $directory) {
            foreach (['openapi.php', 'rest-api.php', 'OpenApiExportTest.php', 'OtherTest.php'] as $recipeFile) {
                file_put_contents($directory . '/recipe/' . $recipeFile, '<?php return [];');
            }
        }

        $recipes           = ['openapi' => ['recipe/openapi.php' => 'config/packages/openapi.php'], 'rest-api' => ['recipe/rest-api.php' => 'config/packages/rest-api.php']];
        $recipes[$package] = [$source => $target];
        foreach (['openapi' => $api, 'rest-api' => $rest] as $name => $directory) {
            file_put_contents($directory . '/composer.json', json_encode(
                ['extra' => ['kariricode' => ['recipe' => ['files' => $recipes[$name]]]]],
                JSON_THROW_ON_ERROR,
            ));
        }

        try {
            $this->expectException(InvalidRecipeException::class);
            new PresetRecipes()->apply($root, ProjectPreset::Api);
        } finally {
            $targetWasWritten = file_exists($root . '/' . $target);
            $files            = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($files as $entry) {
                self::assertInstanceOf(\SplFileInfo::class, $entry);
                if ($entry->isDir()) {
                    rmdir($entry->getPathname());
                } else {
                    unlink($entry->getPathname());
                }
            }
            rmdir($root);
            self::assertFalse($targetWasWritten);
        }
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function unapprovedMappings(): iterable
    {
        yield 'unrelated test destination' => ['openapi', 'recipe/OpenApiExportTest.php', 'tests/OtherTest.php'];
        yield 'unrelated package' => ['rest-api', 'recipe/OpenApiExportTest.php', 'tests/OpenApiExportTest.php'];
        yield 'unrelated source' => ['openapi', 'recipe/OtherTest.php', 'tests/OpenApiExportTest.php'];
    }
}
