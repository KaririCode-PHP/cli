<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Application;

use KaririCode\Cli\Core\Application\ProjectGit;
use KaririCode\Cli\Tests\Support\RecordingOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectGit::class)]
final class ProjectGitTest extends TestCase
{
    private string $dir;

    private string $stage;

    /** @var array<string, string|false> */
    private array $originalEnvironment = [];

    protected function setUp(): void
    {
        $this->dir   = sys_get_temp_dir() . '/kcli-project-git-' . bin2hex(random_bytes(6));
        $this->stage = $this->dir . '/stage';
        mkdir($this->stage, recursive: true);
        file_put_contents($this->dir . '/gitconfig', '');
        foreach (['GIT_CONFIG_GLOBAL' => $this->dir . '/gitconfig', 'GIT_CONFIG_NOSYSTEM' => '1'] as $key => $value) {
            $this->originalEnvironment[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnvironment as $key => $value) {
            putenv($value === false ? $key : $key . '=' . $value);
        }
        $paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($paths as $path) {
            if (!$path instanceof \SplFileInfo) {
                continue;
            }

            $name = $path->getPathname();
            if ($path->isDir()) {
                rmdir($name);
                continue;
            }

            // Git for Windows marks loose objects read-only in this private fixture.
            if (PHP_OS_FAMILY === 'Windows') {
                chmod($name, 0666);
            }
            unlink($name);
        }
        rmdir($this->dir);
    }

    #[Test]
    public function createsMainAndCommitsOnlyListedShareableFiles(): void
    {
        file_put_contents($this->dir . '/gitconfig', "[user]\nname = Example Developer\nemail = example@example.test\n");
        foreach (['README.md', 'meta[1].txt', 'meta1.txt', '.env.example', '.env', '.ENV.local', 'unlisted.txt'] as $path) {
            file_put_contents($this->stage . '/' . $path, "fixture\n");
        }

        $output = new RecordingOutput();
        $paths  = ['README.md', 'meta[1].txt', '.env.example', '.env', '.ENV.local'];
        self::assertTrue((new ProjectGit())->initialize(stage: $this->stage, paths: $paths, output: $output));
        self::assertSame([0, 'refs/heads/main'], $this->git(['symbolic-ref', 'HEAD']));
        self::assertSame([0, 'Initialize KaririCode project'], $this->git(['log', '-1', '--format=%s']));
        self::assertSame([0, ".env.example\nREADME.md\nmeta[1].txt"], $this->git(['ls-files']));
        self::assertSame("fixture\n", file_get_contents($this->stage . '/.env'));
        self::assertSame("fixture\n", file_get_contents($this->stage . '/.ENV.local'));
    }

    #[Test]
    public function initializesWithoutACommitWhenGitIdentityIsAbsent(): void
    {
        $output = new RecordingOutput();
        file_put_contents($this->stage . '/README.md', 'fixture');

        self::assertTrue((new ProjectGit())->initialize(stage: $this->stage, paths: ['README.md'], output: $output));

        self::assertSame([0, 'refs/heads/main'], $this->git(['symbolic-ref', 'HEAD']));
        self::assertSame(1, $this->git(['rev-parse', '--verify', '--quiet', 'HEAD'])[0]);
        self::assertSame([0, ''], $this->git(['ls-files']));
        self::assertStringContainsString('no commit was created', implode("\n", $output->lines));
    }

    /**
     * @param list<string> $arguments
     * @return array{int, string}
     */
    private function git(array $arguments): array
    {
        $environment = array_filter(getenv(), static fn(string $name): bool => !str_starts_with(strtoupper($name), 'GIT_') || $name === 'GIT_CONFIG_GLOBAL' || $name === 'GIT_CONFIG_NOSYSTEM', ARRAY_FILTER_USE_KEY);
        $process     = proc_open(
            command: ['git', ...$arguments],
            descriptor_spec: [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            pipes: $pipes,
            cwd: $this->stage,
            env_vars: $environment,
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $text = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $text];
    }
}
