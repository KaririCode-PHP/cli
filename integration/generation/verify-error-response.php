<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;

// Run only by verify.php, against its disposable generated application.
if ($argc !== 3 || !in_array($argv[2], ['fallback', 'logger', 'logger-failure'], true)) {
    exit(2);
}

$project = $argv[1];
$mode = $argv[2];
$log = $project . '/fixture-' . $mode . '.log';
file_put_contents($log, '');
ini_set('log_errors', '1');
ini_set('error_log', $log);
putenv('KCLI_GENERATION_FIXTURE_LOGGER=' . $mode);

require $project . '/vendor/autoload.php';
$kernel = require $project . '/config/http.php';
if (!$kernel instanceof HttpKernel) {
    throw new RuntimeException('Expected the generated HTTP kernel.');
}
$response = $kernel->handle(new ServerRequest('GET', '/generation-test-failure'));
$body = (string) $response->getBody();
$record = file_get_contents($log);
if ($response->getStatusCode() !== 500 || !str_starts_with($response->getHeaderLine('Content-Type'), 'application/problem+json')
    || !is_string($record) || substr_count($record, 'Unexpected HTTP failure') !== 1
    || !str_contains($record, 'RuntimeException@anonymous')) {
    throw new RuntimeException('Expected a generic HTTP 500 and one safe diagnostic event.');
}
foreach (['internal-fixture-exception', 'internal-fixture-logger', $project, 'Stack trace:'] as $private) {
    if (str_contains($record, $private) || str_contains($body, $private)) {
        throw new RuntimeException('Unexpected diagnostic text in a response or log.');
    }
}
if (str_contains($record, 'fixture-psr3') !== ($mode === 'logger')) {
    throw new RuntimeException('The wrong log sink handled the failure.');
}
unlink($log);
