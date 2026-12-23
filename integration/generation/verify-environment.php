<?php

declare(strict_types=1);

use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\ConfigurationException;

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
    } catch (ConfigurationException $exception) {
        $given = substr($exception->getMessage(), 1, 7);
    }
    if ($given !== $expected) {
        throw new RuntimeException("Environment, $name, boot $boot: expected $encoded, got " . json_encode($given, JSON_THROW_ON_ERROR));
    }
}

if ($before !== [$_ENV, array_diff_key($_SERVER, ['REQUEST_TIME' => 0, 'REQUEST_TIME_FLOAT' => 0]), getenv()]) {
    throw new RuntimeException("Environment, $name: the boot changed the environment of the process.");
}
echo "Generated environment verified: $name.\n";
