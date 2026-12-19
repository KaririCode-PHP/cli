<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Project;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\OptionDescriptor;

/**
 * Report the prerequisites for generating, installing and testing an application.
 *
 * Preconditions: CLI PHP is already bootstrapped; no application is required.
 * Thread-safety: read-only, using the current PHP process and PATH.
 * Side effects: output only; never runs a discovered binary or contacts a daemon.
 * Example:
 *     kcli doctor --format=json
 *
 * References: ADR-019; Composer platform packages; generated PHPUnit requirements.
 * @see https://getcomposer.org/doc/articles/composer-platform-dependencies.md
 * @internal
 */
#[AsCommand(name: 'doctor', description: 'Check the local environment before creating a project')]
final class DoctorCommand implements Command
{
    /** Extensions needed by the CLI, generated test suite and basic DevKit runners. */
    private const array EXTENSIONS = ['ctype', 'dom', 'filter', 'iconv', 'json', 'libxml', 'mbstring', 'openssl', 'phar', 'simplexml', 'tokenizer', 'xml', 'xmlwriter'];

    public string $name {
        get => 'doctor';
    }

    public string $description {
        get => 'Check the local environment before creating a project';
    }

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addOption(new OptionDescriptor(
            name: 'format',
            description: 'Report format: text or json',
            acceptsValue: true,
            default: 'text',
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $format = InputValue::text(input: $input, option: 'format', default: 'text');

        if (!in_array(needle: $format, haystack: ['text', 'json'], strict: true)) {
            $output->errorOutput->writeln('Unknown report format. Try kcli doctor --format=json or kcli doctor.');

            return ExitCode::Invalid;
        }

        $checks = self::checks();
        $ready  = array_all($checks, static fn(array $check): bool => !$check['required'] || $check['available']);

        if ($format === 'json') {
            $output->writeln(json_encode(['schema_version' => '1.0', 'php_version' => PHP_VERSION, 'ready' => $ready, 'checks' => $checks], JSON_THROW_ON_ERROR));
        } else {
            self::writeText($output, $checks);
        }

        return $ready ? ExitCode::Success : ExitCode::Failure;
    }

    /** @return list<array{id: string, required: bool, available: bool, remedy: string}> */
    private static function checks(): array
    {
        $checks = [
            ['id' => 'php', 'required' => true, 'available' => true, 'remedy' => ''],
            self::check(id: 'proc_open', required: true, available: function_exists('proc_open'), remedy: 'Enable proc_open in the CLI PHP configuration for local processes.'),
        ];

        foreach (self::EXTENSIONS as $extension) {
            $checks[] = self::check(id: 'ext-' . $extension, required: true, available: extension_loaded($extension), remedy: 'Enable the ' . $extension . ' extension in CLI PHP. Run php --ini to find its configuration.');
        }

        $checks[] = self::check(id: 'composer', required: true, available: self::onPath('composer'), remedy: 'Install Composer and add its executable directory to PATH.');
        $checks[] = self::check(id: 'git', required: false, available: self::onPath('git'), remedy: 'Install Git if you want version control.');
        $checks[] = self::check(id: 'docker', required: false, available: self::onPath('docker'), remedy: 'Install Docker if you want to run a container workflow.');

        return $checks;
    }

    /** @return array{id: string, required: bool, available: bool, remedy: string} */
    private static function check(string $id, bool $required, bool $available, string $remedy): array
    {
        return ['id' => $id, 'required' => $required, 'available' => $available, 'remedy' => $available ? '' : $remedy];
    }

    /** Finds a launcher, without executing it or interpreting a shell alias. */
    private static function onPath(string $name): bool
    {
        $suffixes = PHP_OS_FAMILY === 'Windows' ? ['.exe', '.com', '.bat', '.cmd'] : [''];

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $directory = PHP_OS_FAMILY === 'Windows' ? trim($directory, '"') : $directory;
            if ($directory === '') {
                continue;
            }

            foreach ($suffixes as $suffix) {
                $candidate = $directory . DIRECTORY_SEPARATOR . $name . $suffix;
                if (is_file($candidate) && (PHP_OS_FAMILY === 'Windows' || is_executable($candidate))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param list<array{id: string, required: bool, available: bool, remedy: string}> $checks */
    private static function writeText(Output $output, array $checks): void
    {
        $output->writeln('Environment check (PHP ' . PHP_VERSION . ')');

        foreach ($checks as $check) {
            $status = $check['available'] ? 'OK' : ($check['required'] ? 'Missing' : 'Optional');
            $suffix = $check['available'] ? '' : ' — ' . $check['remedy'];
            $output->writeln('  ' . $status . ': ' . $check['id'] . $suffix);
        }
    }
}
