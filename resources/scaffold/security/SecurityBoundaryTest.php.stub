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
