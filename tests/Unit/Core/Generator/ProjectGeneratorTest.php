<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Core\Generator\FlowGenerator;
use KaririCode\Cli\Core\Generator\ProjectGenerator;
use KaririCode\Cli\ValueObject\GeneratedFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectGenerator::class)]
final class ProjectGeneratorTest extends TestCase
{
    #[Test]
    public function writesTheEntriesTheListsAndAFirstFlow(): void
    {
        $files = (new ProjectGenerator(new FlowGenerator()))->generate('/srv/hello-api', 'app/hello-api');
        $paths = array_map(static fn(GeneratedFile $file): string => str_replace(['\\', '/srv/hello-api/'], ['/', ''], $file->path), $files);

        self::assertSame([
            'composer.json', 'public/index.php', 'bin/console', 'config/container.php', 'config/packages/.gitkeep', 'config/http.php', 'config/routes.php', 'config/commands.php',
            'src/Flow/Subscribe/SubscribeInput.php', 'src/Flow/Subscribe/SubscribeFlow.php', 'src/Flow/Subscribe/SubscribeHttp.php',
            'src/Flow/Subscribe/SubscribeConsole.php', 'tests/Flow/SubscribeFlowTest.php', 'tests/ApplicationTest.php', 'phpunit.xml.dist', 'devkit.php', 'phpstan.neon.dist', '.env.example', '.gitignore', 'README.md',
        ], $paths);

        foreach ($files as $file) {
            if (str_ends_with($file->path, '.php') || str_ends_with($file->path, 'console')) {
                \PhpToken::tokenize($file->content, TOKEN_PARSE);
            }

            if ($file->content !== '') {
                self::assertStringEndsWith("\n", $file->content, $file->path);
            }
        }
    }

    #[Test]
    public function theManifestNamesThePackageAndRequiresTheFramework(): void
    {
        [$composer, , $console] = (new ProjectGenerator(new FlowGenerator()))->generate('/srv/hello-api', 'app/hello-api');

        $manifest = json_decode($composer->content, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertSame('app/hello-api', $manifest['name']);
        self::assertIsArray($manifest['require']);
        self::assertSame('^6.3', $manifest['require']['kariricode/framework']);
        self::assertIsArray($manifest['autoload']);
        self::assertSame(['App\\' => 'src/'], $manifest['autoload']['psr-4']);
        self::assertStringContainsString("buildApplication(name: 'hello-api'", $console->content);
    }
}
