<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Enum;

use KaririCode\Cli\Enum\OutputFormat;
use KaririCode\Cli\Enum\ProjectPreset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(OutputFormat::class)]
#[CoversClass(ProjectPreset::class)]
final class ScaffoldOptionsTest extends TestCase
{
    #[Test]
    public function displayFormatsAcceptTheDocumentedNamesAndDefaultToTable(): void
    {
        foreach ([
            'TABLE'   => OutputFormat::Table,
            'TREE'    => OutputFormat::Tree,
            'JSON'    => OutputFormat::Json,
            'PLAIN'   => OutputFormat::Plain,
            'TEXT'    => OutputFormat::Plain,
            'unknown' => OutputFormat::Table,
        ] as $name => $format) {
            self::assertSame($format, OutputFormat::fromString($name), $name);
        }
    }

    #[Test]
    public function onlyTheApiPresetInstallsApiDependenciesAndRecipes(): void
    {
        self::assertSame(ProjectPreset::Minimal, ProjectPreset::fromFlag('minimal'));
        self::assertSame(ProjectPreset::Api, ProjectPreset::fromFlag('api'));
        self::assertNull(ProjectPreset::fromFlag('unknown'));
        self::assertSame([], ProjectPreset::Minimal->requirements());
        self::assertSame([], ProjectPreset::Minimal->recipes());

        $recipes = ['kariricode/openapi' => '^3.1.4', 'kariricode/rest-api' => '^2.3'];
        self::assertSame($recipes, ProjectPreset::Api->recipes());
        self::assertSame(['kariricode/hateoas' => '^3.1', ...$recipes], ProjectPreset::Api->requirements());
    }
}
