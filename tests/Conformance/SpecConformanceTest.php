<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Conformance;

use KaririCode\Cli\Exception\CliCode;
use KaririCode\Cli\Exception\CliException;
use KaririCode\Cli\Exception\InvalidScaffoldRequestException;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Unauthenticated;
use KaririCode\Contract\Exception\Validation;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Spec V4.3.3 rules that are cheaper to state as tests than as review notes.
 * Each test names the rule; QD-V433-COMPLIANCE §3 maps rules to tests.
 */
#[CoversNothing]
final class SpecConformanceTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** @var list<string> catch types reviewed for src/ (fail-closed rule) */
    private const array REVIEWED_CATCHES = ['ExceptionInterface', '\JsonException'];

    /** @var list<class-string> */
    private const array FAMILIES = [
        Validation::class, Protocol::class, NotFound::class, Unauthenticated::class, PermissionDenied::class, Conflict::class,
        ResourceExhausted::class, Runtime::class, DeadlineExceeded::class, Configuration::class, ContainerFailure::class,
    ];

    #[Test]
    public function everySourceFileIsStrictAndDeclaresExactlyOneType(): void
    {
        foreach ($this->sources() as $file => $code) {
            self::assertStringContainsString('declare(strict_types=1);', $code, $file);
            self::assertSame(1, preg_match_all('/^(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+\w+/m', $code), $file);
        }
    }

    #[Test]
    public function docblocksCarryTheFiveElementsAndNoBoilerplateTags(): void
    {
        foreach ($this->sources() as $file => $code) {
            self::assertSame(0, preg_match('/^\s*\*\s*@(?:package|author|license|since|copyright)\b/m', $code), $file);

            // The type's own docblock: a generator's template also carries
            // these elements, and a search of the whole file finds those.
            $doc = (string) self::reflect($code)->getDocComment();

            foreach (['Preconditions:', 'Thread-safety:', 'Side effects:', 'Example:', 'References:', '@see https://'] as $element) {
                self::assertStringContainsString($element, $doc, "{$file}: the type's docblock lacks {$element}");
            }
        }
    }

    #[Test]
    public function sectionMarkersAreSeventyTwoColumns(): void
    {
        foreach ($this->sources() as $file => $code) {
            preg_match_all('/^\s*(\/\/ ──.*)$/mu', $code, $matches);

            foreach ($matches[1] as $marker) {
                self::assertSame(72, mb_strlen(rtrim($marker)), $file);
            }
        }
    }

    #[Test]
    public function concreteClassesAreFinalAndConstantsTyped(): void
    {
        foreach ($this->sources() as $file => $code) {
            self::assertSame(0, preg_match('/^(?!final\b)(?:readonly\s+)?class\s+\w+/m', $code), "{$file}: concrete class not final");
            self::assertSame(0, preg_match('/^\s*(?:(?:public|protected|private)\s+)?const\s+[A-Z][A-Z0-9_]*\s*=/m', $code), "{$file}: untyped constant");
        }
    }

    #[Test]
    public function regexesAnchorWithBackslashZAndNoGettersOrObjectParameters(): void
    {
        foreach ($this->sources() as $file => $code) {
            self::assertSame(0, preg_match("/preg_[a-z_]+\\(\\s*'[^']*\\\$\\/(?![a-zA-Z]*m)[a-zA-Z]*'/", $code), "{$file}: \$ end anchor");
            self::assertSame(0, preg_match('/public\s+function\s+get[A-Z]\w*\s*\(\s*\)/', $code), "{$file}: getter");
            self::assertSame(0, preg_match('/function\s+\w+\s*\([^)]*\??\bobject\s+\$/', $code), "{$file}: object parameter (§31)");
        }
    }

    #[Test]
    public function eachExceptionImplementsExactlyOneContractFamily(): void
    {
        foreach ($this->exceptionClasses() as $reflection) {
            $families = array_filter(self::FAMILIES, static fn(string $family): bool => $reflection->implementsInterface($family));
            // A subfamily implies its parent (Conflict extends Runtime): count the most specific ones.
            $specific = array_filter(
                $families,
                static fn(string $family): bool => array_filter($families, static fn(string $other): bool => is_subclass_of($other, $family)) === [],
            );

            self::assertCount(1, $specific, $reflection->getName());
            self::assertTrue($reflection->implementsInterface(CliException::class), $reflection->getName());
            self::assertTrue($reflection->isFinal(), $reflection->getName());
            self::assertTrue($reflection->getConstructor()?->isPrivate() ?? false, $reflection->getName());
        }
    }

    #[Test]
    public function errorCodesAreInsideTheCliBlock(): void
    {
        foreach (CliCode::cases() as $code) {
            self::assertGreaterThanOrEqual(CliCode::block()->first, $code->value, $code->name);
            self::assertLessThanOrEqual(CliCode::block()->last, $code->value, $code->name);
        }

        self::assertSame([8900, 8999], [CliCode::block()->first, CliCode::block()->last]);
    }

    #[Group('security')]
    #[Test]
    public function validationMessagesNeverEchoTheRejectedValue(): void
    {
        $classes = array_filter(
            $this->exceptionClasses(),
            static fn(\ReflectionClass $reflection): bool => $reflection->implementsInterface(InvalidScaffoldRequestException::class),
        );

        self::assertCount(5, $classes);

        foreach ($classes as $reflection) {
            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $factory) {
                if ($factory->isStatic() && $factory->getDeclaringClass()->getName() === $reflection->getName()) {
                    self::assertSame(0, $factory->getNumberOfParameters(), "{$reflection->getShortName()}::{$factory->getName()} must not receive the rejected value (E-047)");
                }
            }
        }
    }

    #[Group('security')]
    #[Test]
    public function everyCatchInSourceIsReviewed(): void
    {
        foreach ($this->sources() as $file => $code) {
            preg_match_all('/catch\s*\(\s*([\\\\\w]+)/', self::withoutComments($code), $matches);

            $generatedLogSink = 0;
            foreach ($matches[1] as $type) {
                if ($type === 'Throwable' && basename($file) === 'ProjectGenerator.php') {
                    // This template boundary contains only an optional sink.
                    // A logger can throw any Throwable; the HTTP failure still
                    // needs a safe diagnostic and a generic response.
                    self::assertSame(1, ++$generatedLogSink);
                    self::assertMatchesRegularExpression(
                        '/catch \(Throwable\) \{\s*\/\/ A failed log sink[^\n]+\n\s*\}\s*error_log\(/',
                        $code,
                        'The generated reporter must keep its local safe-log fallback.',
                    );
                    continue;
                }
                if ($type === 'ManifestUnwritableException' && basename($file) === 'ProjectGenerator.php') {
                    // The generated bootstrap loses its cache and nothing else: it reads the file of Composer.
                    self::assertMatchesRegularExpression('/catch \(ManifestUnwritableException\) \{\s*\$manifest = PackageManifest::fromComposer\(\$root\);\s*\}/', $code);
                    continue;
                }
                if ($type === '\\ParseError' && $file === 'src/Core/Inspector/PhpSourceTreeScan.php') {
                    // The parser boundary rejects the source rather than continuing the scan.
                    self::assertStringContainsString("catch (\\ParseError) {\n            return false;", $code);
                    continue;
                }
                self::assertContains($type, self::REVIEWED_CATCHES, "{$file} catches {$type}");
            }
        }
    }

    #[Test]
    public function composerMetadataFollowsGateG4(): void
    {
        /** @var array{extra: array{kariricode?: array<string, mixed>, arfa?: mixed}, require: array<string, string>} $composer the manifest of this repository */
        $composer   = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $kariricode = $composer['extra']['kariricode'] ?? [];

        self::assertSame(['version' => '1.3', 'level' => 1], $kariricode['arfa'] ?? null);
        self::assertSame(['version' => '5.0', 'level' => 1], $kariricode['asvs'] ?? null);
        self::assertSame('4.11.0', $kariricode['spec'] ?? null);
        self::assertArrayNotHasKey('arfa', $composer['extra'], 'the V4.0 extra.arfa block is superseded');
        self::assertSame('>=8.4', $composer['require']['php'] ?? null);
        self::assertArrayHasKey('kariricode/contract', $composer['require']);
    }

    #[Test]
    public function supplyChainFollowsSection32(): void
    {
        self::assertStringContainsString('kcode sbom', (string) file_get_contents(self::ROOT . '/composer.json'));
        self::assertStringNotContainsString('composer.lock', (string) file_get_contents(self::ROOT . '/.gitignore'));

        preg_match_all('/uses:\s*(\S+)/', (string) file_get_contents(self::ROOT . '/.github/workflows/ci.yml'), $matches);

        self::assertNotEmpty($matches[1]);
        foreach ($matches[1] as $action) {
            self::assertMatchesRegularExpression('/@[0-9a-f]{40}\z/', $action, "{$action} is not pinned by commit SHA");
        }
    }

    #[Test]
    public function documentationFollowsTheCanonicalLayout(): void
    {
        foreach (['docs/spec/SPEC-001-cli.md', 'docs/quality/QD-V433-COMPLIANCE.md', 'SECURITY.md', 'CHANGELOG.md', 'README.md'] as $document) {
            self::assertFileExists(self::ROOT . '/' . $document);
        }

        $adrs = glob(self::ROOT . '/docs/adr/ADR-[0-9][0-9][0-9]-*.md') ?: [];
        self::assertGreaterThanOrEqual(12, count($adrs));

        foreach ($adrs as $adr) {
            preg_match_all('/^## (.+)$/m', (string) file_get_contents($adr), $sections);
            $order = array_values(array_intersect($sections[1], ['Context', 'Decision', 'Consequences', 'Alternatives Considered', 'References']));

            self::assertSame(['Context', 'Decision', 'Consequences', 'Alternatives Considered', 'References'], $order, basename($adr));
        }
    }

    #[Test]
    public function reportedVersionIsTheLatestChangelogRelease(): void
    {
        preg_match('/^## \[(\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)\]/m', (string) file_get_contents(self::ROOT . '/CHANGELOG.md'), $release);

        self::assertSame($release[1] ?? null, CliServiceProvider::buildApplication()->version, 'kcli --version must report the latest release in CHANGELOG.md');
    }

    /** @return \ReflectionClass<object> */
    private static function reflect(string $code): \ReflectionClass
    {
        preg_match('/^namespace\s+([^;]+);/m', $code, $namespace);
        preg_match('/^(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+(\w+)/m', $code, $type);
        $name = ($namespace[1] ?? '') . '\\' . ($type[1] ?? '');

        if (!class_exists($name) && !interface_exists($name) && !trait_exists($name)) {
            self::fail("{$name} does not autoload");
        }

        return new \ReflectionClass($name);
    }

    /** @return list<\ReflectionClass<object>> the final exceptions of src/Exception */
    private function exceptionClasses(): array
    {
        $classes = [];

        foreach (glob(self::ROOT . '/src/Exception/*.php') ?: [] as $path) {
            $class = 'KaririCode\\Cli\\Exception\\' . basename($path, '.php');

            if (class_exists($class) && !enum_exists($class)) {
                $classes[] = new \ReflectionClass($class);
            }
        }

        self::assertCount(14, $classes);

        return $classes;
    }

    /** The code without its comments, so an example in a docblock is not taken for code. */
    private static function withoutComments(string $code): string
    {
        $kept = '';

        foreach (token_get_all($code) as $token) {
            if (!is_array($token)) {
                $kept .= $token;
            } elseif ($token[0] !== T_COMMENT && $token[0] !== T_DOC_COMMENT) {
                $kept .= $token[1];
            }
        }

        return $kept;
    }

    /** @return array<string, string> */
    private function sources(): array
    {
        $files    = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $entry) {
            if ($entry instanceof \SplFileInfo && $entry->getExtension() === 'php') {
                $files[substr($entry->getPathname(), strlen(self::ROOT) + 1)] = (string) file_get_contents($entry->getPathname());
            }
        }

        return $files;
    }
}
