<?php

declare(strict_types=1);

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\Exception\ImmutableViolationException;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Framework\Enum\Environment;

// Run only by verify.php, against its disposable generated application: boots it
// twice in one process, as a worker that restarts does, and compares what it was given.
if ($argc !== 4) {
    exit(2);
}

[, $project, $encoded, $name] = $argv;
$expected = json_decode($encoded, true, flags: JSON_THROW_ON_ERROR);
require $project . '/vendor/autoload.php';
$before = [$_ENV, array_diff_key($_SERVER, ['REQUEST_TIME' => 0, 'REQUEST_TIME_FLOAT' => 0]), getenv()];

for ($boot = 1; $boot <= 2; ++$boot) {
    try {
        $services = require $project . '/config/container.php';
        $given = [$services['container']->get(Environment::class)->value, ...$GLOBALS['fixture']];
        $settings = $services['container']->get(Configuration::class);

        if ($settings !== $services['settings']) {
            throw new RuntimeException("Environment, $name: a service is given other settings.");
        }

        try {
            $settings->merge(['fixture' => ['size' => 0]]);
            throw new RuntimeException("Environment, $name: the settings changed after the boot.");
        } catch (ImmutableViolationException) {
            // Sealed.
        }
    } catch (ExceptionInterface $exception) {
        preg_match('/\A\[(\w+)\]/', $exception->getMessage(), $code);
        $given = $code[1] ?? $exception->getMessage();

        if (str_contains($exception->getMessage(), 'many')) {
            throw new RuntimeException("Environment, $name: the message repeats the value.");
        }
    }
    if ($given !== $expected) {
        throw new RuntimeException("Environment, $name, boot $boot: expected $encoded, got " . json_encode($given, JSON_THROW_ON_ERROR));
    }
}

if ($before !== [$_ENV, array_diff_key($_SERVER, ['REQUEST_TIME' => 0, 'REQUEST_TIME_FLOAT' => 0]), getenv()]) {
    throw new RuntimeException("Environment, $name: the boot changed the environment of the process.");
}
echo "Generated environment verified: $name.\n";
