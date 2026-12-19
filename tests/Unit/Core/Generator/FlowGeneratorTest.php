<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Core\Generator\FlowGenerator;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Exception\InvalidFieldDefinitionException;
use KaririCode\Cli\Exception\InvalidFlowEdgeException;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\GeneratorContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowGenerator::class)]
final class FlowGeneratorTest extends TestCase
{
    #[Test]
    public function writesTheInputTheFlowBothEdgesAndTheTest(): void
    {
        $files = self::generate('sku:string,quantity:int,price:money,gift:bool,tags:array', ['http' => 'post:/orders', 'console' => 'orders:place']);

        self::assertSame(
            ['/app/src/Flow/PlaceOrder/PlaceOrderInput.php', '/app/src/Flow/PlaceOrder/PlaceOrderFlow.php', '/app/src/Flow/PlaceOrder/PlaceOrderFlowProvider.php', '/app/src/Flow/PlaceOrder/PlaceOrderHttp.php', '/app/src/Flow/PlaceOrder/PlaceOrderConsole.php', '/app/tests/Flow/PlaceOrderFlowTest.php'],
            array_map(static fn(GeneratedFile $file): string => str_replace('\\', '/', $file->path), $files),
        );

        foreach ($files as $file) {
            \PhpToken::tokenize($file->content, TOKEN_PARSE);
            self::assertStringEndsWith("}\n", $file->content, $file->path);
        }

        [$input, $flow, $provider, $http, $console, $test] = array_map(static fn(GeneratedFile $file): string => $file->content, $files);

        self::assertStringContainsString('final readonly class PlaceOrderInput', $input);
        self::assertStringNotContainsString('MapInput', $input);
        self::assertStringContainsString("Stage::data('handle', PlaceOrderFlow::handle(...))", $provider);
        self::assertStringNotContainsString('AttributeSanitizer', $flow);
        self::assertStringNotContainsString('AttributeValidator', $flow);
        self::assertStringNotContainsString('::create()', $http);
        self::assertStringNotContainsString('PlaceOrderFlow::create()', $console);
        self::assertStringContainsString('->bind(abstract: self::FLOW, concrete: self::fromContainer(...), singleton: true)', $provider);
        self::assertStringContainsString('public static function handle(PlaceOrderInput $input): PlaceOrderInput', $flow);
        self::assertStringContainsString('$priceValue = \is_int($priceValue) ? (float) $priceValue : $priceValue;', $provider);
        self::assertStringContainsString('new FlowHandler(', $http);
        self::assertStringContainsString("'orders:place'", $console);
        self::assertStringContainsString('$services->get(AttributeSanitizer::class)', $provider);
        self::assertStringContainsString('$services->get(AttributeValidator::class)', $provider);
        self::assertStringContainsString("new ServerRequest('POST', '/orders'", $test);
        self::assertStringContainsString("\$console->run('orders:place'", $test);
    }

    #[Test]
    public function withoutEdgesItWritesTheInputTheFlowAndTheTest(): void
    {
        $files = self::generate('email:email', []);

        self::assertSame(['Flow input', 'Flow', 'Flow provider', 'Flow test'], array_map(static fn(GeneratedFile $file): string => $file->label, $files));
        self::assertStringNotContainsString('Edge', $files[3]->content);
    }

    /** @param array<string, string> $options */
    #[Test]
    #[DataProvider('edgesItCannotServe')]
    public function rejectsAnEdgeItCannotServe(array $options): void
    {
        $this->expectException(InvalidFlowEdgeException::class);

        self::generate('sku:string', $options);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function edgesItCannotServe(): iterable
    {
        yield 'GET carries no body' => [['http' => 'GET:/orders']];
        yield 'relative path' => [['http' => 'POST:orders']];
        yield 'route parameter' => [['http' => 'POST:/orders/{id}']];
        yield 'upper-case command' => [['console' => 'Orders:Place']];
        yield 'command with a space' => [['console' => 'orders place']];
    }

    #[Test]
    public function needsAFieldAndRejectsADate(): void
    {
        foreach (['' => 'at least one field', 'placedAt:datetime' => 'declare a date as string'] as $fields => $message) {
            try {
                self::generate((string) $fields, []);
                self::fail('A flow without fields or with a date must be rejected.');
            } catch (InvalidFieldDefinitionException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    /**
     * @param array<string, string> $options
     *
     * @return list<GeneratedFile>
     */
    private static function generate(string $fields, array $options): array
    {
        return (new FlowGenerator())->generate(new GeneratorContext(
            className: 'PlaceOrder',
            namespace: 'App\\Flow',
            target: GeneratorTarget::Flow,
            outputPath: '/app/src/Flow',
            fields: $fields === '' ? [] : (new FieldInferenceEngine())->parseAll($fields),
            mapInput: false,
            options: $options + ['tests' => '/app/tests/Flow'],
        ));
    }
}
