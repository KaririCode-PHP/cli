<?php

declare(strict_types=1);

namespace KaririCode\Cli\Core\Command\Make;

use KaririCode\Cli\Core\Application\InputValue;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Console\ValueObject\OptionDescriptor;

/**
 * Generate independent operation files for the orders starter.
 *
 * Preconditions: run from the project root.
 * Thread-safety: exclusive directory creation reserves the name.
 * Side effects: writes selected files unless previewing.
 *
 * Example:
 *   kcli make:operation CotarPedido --http --test
 *
 * References: orders starter README.
 * @see https://www.php.net/manual/en/function.mkdir.php
 * Deprecated since 5.1.0: the files belong to the orders-v1 example and use
 * no KaririCode package; make:flow replaces it (ADR-015).
 *
 * @internal
 */
#[AsCommand(name: 'make:operation', description: 'Deprecated since 5.1.0, use make:flow: create a starter operation')]
final class MakeOperationCommand implements Command
{
    public string $name {
        get => 'make:operation';
    }

    public string $description {
        get => 'Deprecated since 5.1.0, use make:flow: create a starter operation';
    }

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(name: 'name', description: 'Operation name, e.g. CotarPedido', required: true));
        foreach (['http' => 'Register POST route', 'console' => 'Register console command', 'test' => 'Include a domain test', 'dry-run' => 'Preview files'] as $flag => $description) {
            $definition->addOption(new OptionDescriptor(name: $flag, description: $description, acceptsValue: false, default: false));
        }
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $name = InputValue::argument($input, 'name');
        if (preg_match('/\A[A-Z][A-Za-z0-9]{0,63}\z/', $name) !== 1) {
            $output->writeln('Use a PascalCase operation name (1-64 ASCII letters or digits).');
            return ExitCode::Invalid;
        }

        $directory = 'operation-' . $name;
        $files     = self::files($input, $name);
        foreach (array_keys($files) as $file) {
            $output->writeln($directory . '/' . $file);
        }
        if (InputValue::flag($input, 'dry-run')) {
            return ExitCode::Success;
        }
        if (!@mkdir($directory, 0755)) {
            $output->writeln('Choose a new operation name in a writable directory.');
            return ExitCode::Failure;
        }
        foreach ($files as $file => $body) {
            if (!self::write($directory . '/' . $file, $body)) {
                $output->writeln('Incomplete operation. Review the new directory before retrying.');
                return ExitCode::Failure;
            }
        }
        return ExitCode::Success;
    }

    private static function write(string $path, string $body): bool
    {
        $stream = fopen($path, 'xb');
        if ($stream === false) {
            return false;
        }
        $source  = "<?php\n\ndeclare(strict_types=1);\n\n" . $body . "\n";
        $written = fwrite($stream, $source);
        return fclose($stream) && $written === strlen($source);
    }

    /** @return array<string,string> */
    private static function files(Input $input, string $name): array
    {
        $files = ['action.php' => 'return static fn(int $quantity): int => 1250 * $quantity;'];
        if (InputValue::flag($input, 'test')) {
            $files['test.php'] = <<<'TEST'
                $action = require __DIR__ . '/action.php';
                if ($action(2) !== 2500) {
                    fwrite(STDERR, 'Expected 2500 cents for two items.');
                    exit(1);
                }
                TEST;
        }
        if (InputValue::flag($input, 'console')) {
            $files['console.php'] = "return '{$name}';";
        }
        if (InputValue::flag($input, 'http')) {
            $files['http.php'] = "return '/v1/{$name}';";
        }
        return $files;
    }
}
