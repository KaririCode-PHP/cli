<?php

declare(strict_types=1);

namespace KaririCode\Cli\Integration\Parser;

use Composer\InstalledVersions;
use KaririCode\Cli\Contract\ComplianceEngine;
use KaririCode\Cli\Core\Inspector\PhpSourceTreeScan;
use KaririCode\Cli\ValueObject\InspectionResult;
use KaririCode\Parser\Contract\Parser;
use KaririCode\Parser\Core\AST\Stmt\BlockNode;
use KaririCode\Parser\Core\Parser\PhpParser;
use KaririCode\Parser\Core\Visitor\NodeTraverser;
use KaririCode\Parser\Enum\PhpVersion;
use KaririCode\Parser\ValueObject\ParseConfig;

/**
 * Checks the documented structural rule subset on the KaririCode PHP AST.
 *
 * Preconditions: KaririCode Parser 5.0.1 or a compatible 5.x release.
 * Thread-safety: one scan at a time per parser instance.
 * Side effects: reads PHP files without loading or executing them.
 *
 * Example:
 *   kcli check:arfa --engine=ast --path=src
 *
 * References: ADR-004, SPEC-001 §7.
 * @see https://github.com/KaririCode-PHP/parser
 * @internal
 */
final class AstComplianceEngine implements ComplianceEngine
{
    public string $name {
        get => 'ast';
    }

    public function __construct(
        private readonly Parser $parser,
        private readonly ?string $domainNamespace = null,
    ) {}

    public static function fromInstallation(?string $domainNamespace = null): ?self
    {
        $package = 'kariricode/parser';
        if (!InstalledVersions::isInstalled($package) || !class_exists(PhpParser::class)) {
            return null;
        }

        $version = InstalledVersions::getVersion($package) ?? '';
        if (!str_starts_with($version, '5.') || version_compare(version1: $version, version2: '5.0.1.0', operator: '<')) {
            return null;
        }

        return new self(new PhpParser(), $domainNamespace);
    }

    #[\Override]
    public function scan(string $directory): InspectionResult
    {
        $types   = 0;
        $inspect = function (string $file, string $source) use (&$types): ?array {
            return $this->scanFile(file: $file, source: $source, domainTypes: $types);
        };
        $result = (new PhpSourceTreeScan())->scan(directory: $directory, engine: $this->name, inspect: $inspect);
        $scope  = $this->domainSummary($types, $result);

        return new InspectionResult(
            componentName: $result->componentName,
            rows: $result->rows,
            summary: [...$result->summary, ...$scope, 'rules' => 'V01,V03,V04a,V04b,V07,V09,V10,V11,V12,V13,V14,V15,V16,V17,V18', 'rules_skipped' => '', 'rules_reserved' => 'V02,V05,V06,V08'],
        );
    }

    /** @return array<string, scalar> */
    private function domainSummary(int $types, InspectionResult $result): array
    {
        if ($this->domainNamespace === null) {
            return [];
        }

        $scope = ['domain_namespace' => $this->domainNamespace, 'domain_types_scanned' => $types];
        if ($types === 0 && !array_key_exists('error', $result->summary)) {
            $scope['error'] = 'No named type matched --domain-namespace in the scanned files.';
        }

        return $scope;
    }

    /** @return ?list<array{code: string, severity: string, file: string, line: string, message: string}> */
    private function scanFile(string $file, string $source, int &$domainTypes): ?array
    {
        $version = match (PHP_MINOR_VERSION) {
            4       => PhpVersion::Php84,
            5       => PhpVersion::Php85,
            default => PhpVersion::Php86,
        };
        $result = $this->parser->parse($source, new ParseConfig(bind: false, typeCheck: false, targetVersion: $version));
        if ($result->hasErrors() || !$result->ast instanceof BlockNode) {
            return null;
        }

        $visitor = new AstRuleVisitor(file: $file, domainNamespace: $this->domainNamespace, source: $source);
        (new NodeTraverser())->addVisitor($visitor)->traverse($result->ast);

        $visitor->checkMarkers($source);
        $domainTypes += $visitor->domainTypes();

        return $visitor->findings();
    }
}
