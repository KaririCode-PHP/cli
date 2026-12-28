<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Core\Application\DestinationLinks;
use KaririCode\Cli\Exception\LinkedDestinationException;
use KaririCode\Cli\ValueObject\GeneratedFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Real links in a directory of its own (ADR-016, amendment of 2026-12-22). */
#[CoversClass(DestinationLinks::class)]
final class DestinationLinksTest extends TestCase
{
    private string $root;

    /** @var list<string> */
    private array $links = [];

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/kcli-links-' . bin2hex(random_bytes(6));

        foreach (['', '/app/src/Flow', '/elsewhere'] as $directory) {
            mkdir(directory: $this->root . $directory, permissions: 0o755, recursive: true);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->links as $link) {
            // Windows removes a link to a directory with rmdir(), the others with unlink().
            @rmdir($link) || unlink($link);
        }

        @unlink($this->root . '/elsewhere/composer.json');

        foreach (['/app/src/Flow', '/app/src', '/app', '/elsewhere', ''] as $directory) {
            rmdir($this->root . $directory);
        }
    }

    /** @return iterable<string, array{string}> the link, below the root of the test */
    public static function linksInTheWay(): iterable
    {
        yield 'the destination' => ['/linked'];
        yield 'a directory of the destination' => ['/app/config'];
        yield 'a directory further down' => ['/app/src/Flow/Subscribe'];
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('linksInTheWay')]
    public function refusesALinkedDirectoryAFileWouldGoThrough(string $link): void
    {
        $this->link($link, '/elsewhere');

        self::assertSame($this->root . $link, $this->refusal($link === '/linked' ? $link : '/app'));
    }

    #[Group('fail-closed')]
    #[Test]
    #[TestWith([true], 'its target exists')]
    #[TestWith([false], 'its target is gone')]
    public function refusesALinkedFile(bool $targetExists): void
    {
        $target = $this->root . '/elsewhere/composer.json';
        touch($target);
        $this->link('/app/composer.json', '/elsewhere/composer.json');
        if (!$targetExists) {
            unlink($target);
        }

        self::assertSame($this->root . '/app/composer.json', $this->refusal('/app'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function namesTheLinkNearestTheDestination(): void
    {
        $this->link('/linked', '/app');
        $this->link('/app/config', '/elsewhere');

        self::assertSame($this->root . '/linked', $this->refusal('/linked'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aTrailingSlashDoesNotHideALinkedDestination(): void
    {
        $this->link('/linked', '/elsewhere');

        self::assertSame($this->root . '/linked', $this->refusal('/linked/'));
    }

    #[Test]
    public function acceptsLinksNoFileGoesThrough(): void
    {
        $this->link('/app/docs', '/elsewhere');
        $this->link('/parent', '');

        self::assertNull($this->refusal('/app'));
        self::assertNull($this->refusal('/parent/app'), 'A link above the destination is the choice of the person who typed it.');
        self::assertNull($this->refusal('/new'), 'The destination does not need to exist.');
    }

    private function link(string $link, string $target): void
    {
        if (!@symlink($this->root . $target, $this->root . $link)) {
            self::markTestSkipped('This system does not let the test create a symbolic link.');
        }

        $this->links[] = $this->root . $link;
    }

    private function refusal(string $directory): ?string
    {
        $base  = rtrim($this->root . $directory, '/') . \DIRECTORY_SEPARATOR;
        $files = array_map(
            static fn(string $path): GeneratedFile => new GeneratedFile(path: $base . str_replace('/', \DIRECTORY_SEPARATOR, $path), content: '', label: 'File'),
            ['composer.json', 'config/http.php', 'src/Flow/Subscribe/SubscribeFlow.php'],
        );

        try {
            DestinationLinks::refuse(directory: $this->root . $directory, files: $files);
        } catch (LinkedDestinationException $refusal) {
            return str_replace('\\', '/', $refusal->path);
        }

        return null;
    }
}
