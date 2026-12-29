<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Generator;

use KaririCode\Cli\Exception\ScaffoldSecurityUnavailableException;
use KaririCode\Cli\ValueObject\GeneratedFile;

/**
 * Provides the mandatory automated security entry point and its starter evidence.
 *
 * Preconditions: the destination is a generated project root.
 * Thread-safety: stateless.
 * Side effects: none; the scaffold writer publishes these files.
 * Example: `ProjectSecurityTemplates::files('/srv/catalog');`
 * References: KaririCode Specification 4.11.0 §24 and OWASP ASVS 5.0.
 * @see https://github.com/KaririCode-PHP/specification/blob/v4.11.0/spec/04-Security.md#24-security-conformance-gate
 *
 * @internal
 */
final class ProjectSecurityTemplates
{
    public const string README = <<<'MD'
        ## Security

        ASVS evidence is required before release. Run `composer security` with
        the trusted inputs described in [SECURITY.md](SECURITY.md). The
        generated scaffold does not declare a verified ASVS level.

        MD;

    /** @return list<GeneratedFile> */
    public static function files(string $directory): array
    {
        $root = rtrim($directory, '/\\');

        return [
            new GeneratedFile(path: $root . '/bin/security-check', content: self::read('check.php.stub'), label: 'Mandatory security gate'),
            new GeneratedFile(path: $root . '/SECURITY.md', content: self::read('SECURITY.md'), label: 'Security policy and evidence guide'),
            new GeneratedFile(path: $root . '/security/owner.env.example', content: self::read('owner.env.example'), label: 'Owner digest example'),
            new GeneratedFile(path: $root . '/security/providers.example.json', content: self::read('providers.example.json'), label: 'Security providers example'),
            new GeneratedFile(path: $root . '/security/policy.example.json', content: self::read('policy.example.json'), label: 'Owner policy example'),
            new GeneratedFile(path: $root . '/tests/SecurityBoundaryTest.php', content: self::read('SecurityBoundaryTest.php.stub'), label: 'Fail-closed security test'),
        ];
    }

    private static function read(string $template): string
    {
        $content = @file_get_contents(__DIR__ . '/../../../resources/scaffold/security/' . $template);
        if ($content === false || $content === '') {
            throw ScaffoldSecurityUnavailableException::bundledTemplateUnavailable();
        }

        return $content;
    }
}
