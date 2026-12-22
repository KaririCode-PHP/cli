<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Recipe;

use KaririCode\Cli\Core\Recipe\PackageUsage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PackageUsage::class)]
final class PackageUsageTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/kcli-usage-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        $paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($paths as $path) {
            \assert($path instanceof \SplFileInfo);
            $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }

        rmdir($this->dir);
    }

    #[Test]
    public function aFileCountsWhenItsCodeNamesTheNamespace(): void
    {
        $this->write([
            'bin/console'               => "#!/usr/bin/env php\n<?php\nnew \\KaririCode\\ORM\\Migrator();\n",
            'bin/deploy'                => "#!/bin/sh\necho 'KaririCode\\ORM\\Migrator'\n",
            'config/packages/orm.php'   => "<?php\nuse KaririCode\\ORM\\{Connection, Migrator};\n",
            'config/packages/lang.php'  => "<?php\n// KaririCode\\ORM\\Connection was here\nreturn ['KaririCode\\\\ORM\\\\Connection'];\n",
            'config/packages/tools.php' => "<?php\nuse KaririCode\\ORMTools\\Dump;\n",
            'public/notes.txt'          => "<?php\nuse KaririCode\\ORM\\Connection;\n",
            'src/Catalog/Products.php'  => "<?php\nuse Acme\\Clock;\nuse KaririCode\\ORM\\Connection;\n",
            'src/Console/Export.php'    => "<?php\nuse KaririCode\\ORM\\Connection;\n",
            'tests/ProductsTest.php'    => "<?php\nuse KaririCode\\ORM\\Connection;\n",
        ]);

        self::assertSame(
            ['bin/console', 'config/packages/orm.php', 'src/Catalog/Products.php'],
            PackageUsage::files(project: $this->dir, namespaces: ['Acme\\Money\\', 'KaririCode\\ORM\\'], except: ['src/Console/Export.php']),
        );
        self::assertSame([], PackageUsage::files(project: $this->dir, namespaces: [], except: []));
    }

    #[Test]
    public function aNamespaceIsLostWhenNoPackageThatStaysDeclaresIt(): void
    {
        $this->write([]);
        $installed = [
            'kariricode/orm'   => ['autoload' => ['psr-4' => ['KaririCode\\ORM\\' => 'src/', '' => 'lib/']]],
            'psr/http-factory' => ['autoload' => ['psr-4' => ['Psr\\Http\\Message\\' => 'src/']]],
            'psr/http-message' => ['autoload' => ['psr-4' => ['Psr\\Http\\Message\\' => 'src/']]],
            'acme/functions'   => ['autoload' => ['files' => ['functions.php']]],
            'acme/meta'        => [],
        ];

        self::assertSame(['KaririCode\\ORM\\'], PackageUsage::lost($installed, ['psr/http-message' => $installed['psr/http-message']]));
        self::assertSame([], PackageUsage::lost($installed, $installed));
    }

    /** @param array<string, string> $files */
    private function write(array $files): void
    {
        mkdir($this->dir);

        foreach ($files as $path => $content) {
            @mkdir(\dirname($this->dir . '/' . $path), 0o777, true);
            file_put_contents($this->dir . '/' . $path, $content);
        }
    }
}
