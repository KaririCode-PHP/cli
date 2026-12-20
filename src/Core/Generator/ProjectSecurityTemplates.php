<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Generator;

use KaririCode\Cli\ValueObject\GeneratedFile;

/**
 * Provides the mandatory automated security entry point and its starter evidence.
 *
 * Preconditions: the destination is a generated project root.
 * Thread-safety: stateless.
 * Side effects: none; the scaffold writer publishes these files.
 * Example: `ProjectSecurityTemplates::files('/srv/catalog');`
 * References: KaririCode Specification 4.8.1 §24 and OWASP ASVS 5.0.
 */
final class ProjectSecurityTemplates
{
    private const string CHECK = <<<'PHP'
        <?php

        declare(strict_types=1);

        // The project cannot approve its own scan policy. CI supplies owner
        // documents, their independent digests and a separate evidence directory.
        const REQUIRED_PROVIDERS = ['composer-audit', 'composer-audit-toolchain', 'gitleaks', 'psalm-taint', 'semgrep', 'semgrep-config'];

        function incomplete(string $reason): never
        {
            fwrite(STDERR, "Security evidence incomplete: {$reason}\n");
            exit(2);
        }

        function environment(string $name): string
        {
            $value = getenv($name);

            return is_string($value) && $value !== '' ? $value : incomplete("set {$name} from the trusted release runner.");
        }

        /** @param list<string> $command */
        function capture(array $command, string $directory, bool $digest = false): string
        {
            $process = proc_open($command, [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes, $directory);
            if (!is_resource($process)) {
                incomplete('cannot start a source verification command.');
            }
            if ($digest) {
                $hash = hash_init('sha256');
                hash_update_stream($hash, $pipes[1]);
                $output = hash_final($hash);
            } else {
                $output = stream_get_contents($pipes[1]);
            }
            fclose($pipes[1]);
            if (proc_close($process) !== 0 || !is_string($output)) {
                incomplete('cannot measure a Git source revision.');
            }

            return trim($output);
        }

        /** @param list<string> $command */
        function perform(array $command, string $directory): void
        {
            $process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $directory);
            if (!is_resource($process)) {
                incomplete('cannot start a required control.');
            }
            $status = proc_close($process);
            if ($status !== 0) {
                exit($status > 0 ? $status : 2);
            }
        }

        /** @return array{string, string, array<string, mixed>} */
        function ownerDocument(string $name, string $repository): array
        {
            $path = realpath(environment($name));
            $expected = environment($name . '_SHA256');
            if ($path === false || !is_file($path) || !is_readable($path) || str_starts_with($path, $repository . DIRECTORY_SEPARATOR)
                || preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1) {
                incomplete('owner configuration and policy must be trusted files outside the checkout with independently pinned SHA-256 digests.');
            }
            $raw = file_get_contents($path, length: 65_537);
            if (!is_string($raw) || strlen($raw) > 65_536 || !hash_equals($expected, hash('sha256', $raw))) {
                incomplete('an owner document did not match its independent digest or size limit.');
            }
            $document = json_decode($raw, true, 16);
            if (!is_array($document) || array_is_list($document)) {
                incomplete('invalid owner document; use the DevKit security schema.');
            }

            return [$path, $expected, $document];
        }

        if ($argc !== 1) {
            incomplete('use composer security without bypass or provider-selection flags.');
        }
        if (PHP_OS_FAMILY !== 'Linux') {
            incomplete('run the official provider gate on trusted Linux infrastructure.');
        }
        $root = dirname(__DIR__);
        environment('KCODE_ASVS_CONFIG');
        environment('KCODE_ASVS_POLICY');
        $evidenceInput = environment('KCODE_ASVS_EVIDENCE_DIR');
        $repository = capture(['git', 'rev-parse', '--show-toplevel'], $root);
        if ($repository === '' || capture(['git', 'status', '--porcelain', '--untracked-files=all'], $repository) !== '') {
            incomplete('the assessment must use a clean, committed checkout.');
        }
        $revision = capture(['git', 'rev-parse', 'HEAD'], $repository);
        $digest = capture(['git', 'archive', '--format=tar', $revision], $repository, digest: true);
        [$config, $configSha, $providerDocument] = ownerDocument('KCODE_ASVS_CONFIG', $repository);
        [$policy, $policySha, $policyDocument] = ownerDocument('KCODE_ASVS_POLICY', $repository);
        $required = $providerDocument['required'] ?? null;
        if (!is_array($required) || !array_is_list($required)) {
            incomplete('an explicit required-provider list is missing.');
        }
        foreach (REQUIRED_PROVIDERS as $id) {
            if (!in_array($id, $required, true)) {
                incomplete("required provider {$id} is not enabled by the owner.");
            }
        }
        if (!in_array($policyDocument['minimum_blocking_severity'] ?? null, ['medium', 'low', 'info'], true)) {
            incomplete('the owner policy must block medium severity or lower.');
        }
        $evidence = realpath($evidenceInput);
        if ($evidence === false || !is_dir($evidence) || !is_writable($evidence) || $evidence === $repository
            || str_starts_with($evidence, $repository . DIRECTORY_SEPARATOR)
            || file_exists($evidence . '/security-evidence.json') || is_link($evidence . '/security-evidence.json')
            || file_exists($evidence . '/security.sarif') || is_link($evidence . '/security.sarif')) {
            incomplete('provide a fresh writable evidence directory outside the checkout.');
        }
        if (!is_file($root . '/composer.lock') || !is_file($root . '/devkit.lock') || !is_file($root . '/vendor/autoload.php')) {
            incomplete('install the application from its committed dependency and toolchain locks.');
        }
        // CI may name the exact checksum-verified DevKit PHAR. Otherwise use its
        // installed command. No owner input becomes a shell command.
        $phar = getenv('KCODE_ASVS_DEVKIT_PHAR');
        $launcher = is_string($phar) && $phar !== '' ? [PHP_BINARY, $phar] : ['kcode'];
        perform([...$launcher, '--no-docker', 'init'], $root);
        $locked = hash_file('sha256', $root . '/devkit.lock');
        $installed = is_file($root . '/.kcode/composer.lock') ? hash_file('sha256', $root . '/.kcode/composer.lock') : false;
        if (!is_string($locked) || !is_string($installed) || !hash_equals($locked, $installed)) {
            incomplete('the installed DevKit tools do not match devkit.lock.');
        }
        perform([...$launcher, '--no-docker', 'secret:scan', '--self-test'], $root);
        perform([...$launcher, '--no-docker', 'secret:scan'], $root);
        perform([...$launcher, '--no-docker', 'test', '--group', 'fail-closed', '--fail-on-empty-test-suite'], $root);
        if (capture(['git', 'rev-parse', 'HEAD'], $repository) !== $revision
            || capture(['git', 'status', '--porcelain', '--untracked-files=all'], $repository) !== '') {
            incomplete('the source changed during the prerequisite checks.');
        }
        perform([
            ...$launcher, '--no-docker', 'security:scan',
            '--config=' . $config, '--config-sha256=' . $configSha,
            '--policy=' . $policy, '--policy-sha256=' . $policySha,
            '--revision=' . $revision, '--source-sha256=' . $digest, '--state=clean',
            '--json=' . $evidence . '/security-evidence.json', '--sarif=' . $evidence . '/security.sarif',
        ], $root);
        if (capture(['git', 'rev-parse', 'HEAD'], $repository) !== $revision
            || capture(['git', 'status', '--porcelain', '--untracked-files=all'], $repository) !== '') {
            incomplete('the source changed while the providers were running; discard this run.');
        }
        fwrite(STDOUT, "Automated security controls passed. ASVS admission still requires the reviewed requirement-to-test map and a verified declaration.\n");

        PHP;

    private const string DOCUMENT = <<<'MD'
        # Security

        This scaffold is not an ASVS attestation. ASVS 5.0 is required for release; selection of the level, threat model, applicable controls, evidence and independent review belongs to the deploying project. Do not add an ASVS level declaration until it is supported by that evidence.

        ## Check before release

        Run `composer security` on a clean Linux checkout after installing the committed lock. This is the required **automated** security gate, not a replacement for an ASVS assessment. It fails closed when inputs or tools are missing and has no opt-out. It checks the toolchain lock, secret scanning, a nonempty fail-closed test group and the six required DevKit providers. The phase does not run active or remote vulnerability probes.

        Supply these inputs from a protected release job, not from the candidate:

        - `KCODE_ASVS_CONFIG`, `KCODE_ASVS_CONFIG_SHA256`: external owner-approved DevKit provider configuration and its independently obtained digest.
        - `KCODE_ASVS_POLICY`, `KCODE_ASVS_POLICY_SHA256`: external owner-approved policy and its independently obtained digest. Medium and higher findings must block.
        - `KCODE_ASVS_EVIDENCE_DIR`: fresh writable directory outside the checkout for evidence JSON and SARIF.
        - `KCODE_ASVS_DEVKIT_PHAR` (optional): explicitly selected, checksum-verified DevKit PHAR. Otherwise use `kcode` on PATH.

        Required providers: `composer-audit`, `composer-audit-toolchain`, `psalm-taint`, `semgrep`, `semgrep-config`, `gitleaks`. The repository does not supply tools or owner policy on your behalf. Keep evidence on the trusted runner; keep its digest separately when verifying a release.

        ## Scope and release review

        - Assets: request data, configuration and secrets, published endpoint behavior, package locks and generated security evidence.
        - Boundaries: user requests into the HTTP application; local development commands; dependency resolution; owner inputs from trusted CI. Add the actual datastore, identity provider, deployment and log transports to your review.
        - The fail-closed starter checks that an unexpected HTTP failure cannot be mistaken for a successful response and omits private diagnostic text. Add tests for the actual authentication, authorization, data and error boundaries your application introduces.
        - Keep an ASVS requirement-to-test map, document why any requirement is inapplicable, pin dependencies and security providers, and review unresolved risks before a release. Required automated checks do not attest to manual requirements.
        - Use your project's private vulnerability reporting channel. Replace this guidance with a verified confidential channel and a supported-version policy before publication.

        References: [KaririCode Specification §24](https://github.com/KaririCode-PHP/specification/blob/v4.8.1/spec/04-Security.md#24-security-conformance-gate), [DevKit security scanner](https://github.com/KaririCode-PHP/devkit/blob/v1.9.1/docs/security/SECURITY-SCAN.md), [OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/releases/tag/v5.0.0).

        MD;

    private const string TEST = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Tests;

        use KaririCode\Framework\Core\Http\HttpKernel;
        use KaririCode\Http\Core\Message\ServerRequest;
        use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
        use PHPUnit\Framework\Attributes\Group;
        use PHPUnit\Framework\Attributes\Test;
        use PHPUnit\Framework\TestCase;
        use Psr\Http\Message\ResponseInterface;
        use Psr\Http\Message\ServerRequestInterface;
        use Psr\Http\Server\RequestHandlerInterface;

        #[Group('fail-closed')]
        final class SecurityBoundaryTest extends TestCase
        {
            #[Test]
            public function anInternalFailureReturnsOnlyGenericProblemDetails(): void
            {
                $handler = new class implements RequestHandlerInterface {
                    #[\Override]
                    public function handle(ServerRequestInterface $request): ResponseInterface
                    {
                        throw new \RuntimeException('fixture-internal-detail');
                    }
                };
                $kernel = new HttpKernel($handler, [new ProblemDetailsMiddleware()]);
                $response = $kernel->handle(new ServerRequest('GET', '/fixture'));

                self::assertSame(500, $response->getStatusCode());
                self::assertStringStartsWith('application/problem+json', $response->getHeaderLine('Content-Type'));
                self::assertStringNotContainsString('fixture-internal-detail', (string) $response->getBody());
            }
        }

        PHP;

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
            new GeneratedFile(path: $root . '/bin/security-check', content: self::CHECK, label: 'Mandatory security gate'),
            new GeneratedFile(path: $root . '/SECURITY.md', content: self::DOCUMENT, label: 'Security policy and evidence guide'),
            new GeneratedFile(path: $root . '/tests/SecurityBoundaryTest.php', content: self::TEST, label: 'Fail-closed security test'),
        ];
    }
}
