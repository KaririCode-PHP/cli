<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Integration\ProjectInspection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectInspection::class)]
final class ProjectInspectionTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kariri-inspect-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->directory, 0700));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    #[Test]
    public function declaredDoesNotEvaluateAdapter(): void
    {
        file_put_contents(
            $this->directory . '/kariri.inspect.php',
            '<?php touch(__DIR__ . "/booted"); throw new RuntimeException("not a declaration");',
        );
        $this->expectOutputString('{"ok":true,"mode":"declared","boot":"not-run","adapter":"kariri.inspect.php"}' . PHP_EOL);

        self::assertSame(0, ProjectInspection::dispatch($this->directory, ['inspect:container', '--declared']));
        self::assertFileDoesNotExist($this->directory . '/booted');
    }

    #[Test]
    public function missingAdapterIsNotSuccessfulInspection(): void
    {
        $this->expectOutputString('{"ok":false,"mode":"declared","boot":"not-run","adapter":"kariri.inspect.php"}' . PHP_EOL);

        self::assertSame(2, ProjectInspection::dispatch($this->directory, ['inspect:router', '--declared']));
    }
}
