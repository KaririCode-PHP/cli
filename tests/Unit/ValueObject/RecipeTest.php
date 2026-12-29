<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\ValueObject;

use KaririCode\Cli\Core\Recipe\RecipeLock;
use KaririCode\Cli\Exception\InvalidRecipeException;
use KaririCode\Cli\ValueObject\Recipe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Recipe::class)]
#[CoversClass(RecipeLock::class)]
final class RecipeTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function unsafeRecipes(): iterable
    {
        yield 'a source outside the package' => [['files' => ['../../../.env' => 'config/orm.php']]];
        yield 'a target outside the application' => [['files' => ['recipe/orm.php' => '../outside.php']]];
        yield 'an absolute target' => [['files' => ['recipe/orm.php' => '/etc/cron.d/orm']]];
        yield 'a target that climbs in the middle' => [['files' => ['recipe/orm.php' => 'config/../../orm.php']]];
        yield 'a target with a drive' => [['files' => ['recipe/orm.php' => 'C:/orm.php']]];
        yield 'a directory outside the application' => [['directories' => ['../var']]];
        yield 'a variable name that is not one' => [['env' => ["A=1\nB" => 'x']]];
        yield 'a variable value of two lines' => [['env' => ['ORM_DSN' => "x\nAPP_ENV=production"]]];
        yield 'a path that is not text' => [['directories' => [1]]];
        yield 'a source with a name of digits' => [['files' => ['123' => 'config/orm.php']]];
        yield 'a variable with a name of digits' => [['env' => ['123' => 'x']]];
        yield 'a list in the place of a map' => [['files' => ['recipe/orm.php']]];
        yield 'a recipe that is not a map' => ['recipe'];
    }

    #[Test]
    #[DataProvider('unsafeRecipes')]
    #[Group('fail-closed')]
    public function refusesARecipeThatCouldWriteOutsideItsRoot(mixed $recipe): void
    {
        $this->expectException(InvalidRecipeException::class);
        $this->expectExceptionCode(8921);

        Recipe::ofPackage(['extra' => ['kariricode' => ['recipe' => $recipe]]]);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function unsafeLockEntries(): iterable
    {
        yield 'a file outside the application' => [['version' => '1.0.0', 'files' => ['../outside.php' => 'hash']]];
        yield 'a directory outside the application' => [['version' => '1.0.0', 'directories' => ['/var']]];
        yield 'no version' => [['files' => []]];
    }

    /** @param array<string, mixed> $entry */
    #[Test]
    #[DataProvider('unsafeLockEntries')]
    #[Group('fail-closed')]
    public function refusesALockThatCouldRemoveOutsideTheApplication(array $entry): void
    {
        $project = sys_get_temp_dir() . '/kcli-lock-' . bin2hex(random_bytes(6));
        mkdir($project);
        file_put_contents($project . '/' . RecipeLock::FILE, json_encode(['kariricode/orm' => $entry], JSON_THROW_ON_ERROR));

        try {
            $this->expectException(InvalidRecipeException::class);
            $this->expectExceptionCode(8921);

            RecipeLock::read($project);
        } finally {
            unlink($project . '/' . RecipeLock::FILE);
            rmdir($project);
        }
    }
}
