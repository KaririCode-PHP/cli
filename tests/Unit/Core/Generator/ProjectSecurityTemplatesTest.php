<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Core\Generator\ProjectSecurityTemplates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectSecurityTemplates::class)]
final class ProjectSecurityTemplatesTest extends TestCase
{
    #[Test]
    public function modelsEveryRequiredArtifactUsingTheBundledBytesWithoutWriting(): void
    {
        $root     = sys_get_temp_dir() . '/kcli-security-model-' . bin2hex(random_bytes(8));
        $bundle   = dirname(__DIR__, 4) . '/resources/scaffold/security/';
        $manifest = [
            '/bin/security-check'              => ['check.php.stub', 'Mandatory security gate'],
            '/SECURITY.md'                     => ['SECURITY.md', 'Security policy and evidence guide'],
            '/security/owner.env.example'      => ['owner.env.example', 'Owner digest example'],
            '/security/providers.example.json' => ['providers.example.json', 'Security providers example'],
            '/security/policy.example.json'    => ['policy.example.json', 'Owner policy example'],
            '/tests/SecurityBoundaryTest.php'  => ['SecurityBoundaryTest.php.stub', 'Fail-closed security test'],
        ];
        foreach (['/', '\\'] as $separator) {
            $seen = [];
            foreach (ProjectSecurityTemplates::files($root . $separator) as $file) {
                $path = substr($file->path, strlen($root));
                self::assertArrayHasKey($path, $manifest);
                self::assertSame($root . $path, $file->path);
                self::assertArrayNotHasKey($path, $seen);
                [$asset, $label] = $manifest[$path];
                self::assertSame(file_get_contents($bundle . $asset), $file->content);
                self::assertSame($label, $file->label);
                $seen[$path] = true;
            }
            self::assertEqualsCanonicalizing(array_keys($manifest), array_keys($seen));
            self::assertDirectoryDoesNotExist($root);
        }
    }
}
