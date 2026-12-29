<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Core\Generator\FlowGenerator;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Core\Inspector\RegexComplianceEngine;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Exception\InvalidFieldDefinitionException;
use KaririCode\Cli\Exception\InvalidFlowEdgeException;
use KaririCode\Cli\ValueObject\GeneratedFile;
use KaririCode\Cli\ValueObject\GeneratorContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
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
    public function generatedFlowTypesPassTheDocumentationRule(): void
    {
        $directory = sys_get_temp_dir() . '/kcli-flow-docblocks-' . bin2hex(random_bytes(6));
        mkdir($directory);
        try {
            $files = self::generate('email:email,name:string', ['http' => 'post:/orders', 'console' => 'orders:place']);
            foreach ($files as $file) {
                if (!str_ends_with($file->path, 'Test.php')) {
                    file_put_contents($directory . '/' . basename($file->path), $file->content);
                }
            }

            $result = (new RegexComplianceEngine())->scan($directory);
            self::assertSame(5, $result->summary['files_scanned']);
            self::assertNotContains('V15', array_column($result->rows, 'code'));
            self::assertSame([], $result->rows);
        } finally {
            array_map(unlink(...), glob($directory . '/*') ?: []);
            rmdir($directory);
        }
    }

    #[Test]
    public function providesTypedFixturesForTheSupportedWireFields(): void
    {
        $fields = (new FieldInferenceEngine())->parseAll(
            'label:string,units:int,precision:float,cost:money,active:bool,tags:array,address:email,site:url,reference:uuid,recipient:phone,person_id:cpf,company_id:cnpj,password:string',
        );
        self::assertSame(
            "['label' => 'text', 'units' => 1, 'precision' => 10.5, 'cost' => 10.5, 'active' => true, 'tags' => ['item'], 'address' => 'ana@example.com', 'site' => 'https://kariricode.org', 'reference' => '123e4567-e89b-42d3-a456-426614174000', 'recipient' => '(11) 99999-1234', 'personId' => '529.982.247-25', 'companyId' => '04.252.011/0001-10', 'password' => 'example-password']",
            FlowGenerator::validPayload($fields),
        );
        self::assertSame(
            "['label' => [], 'units' => [], 'precision' => [], 'cost' => [], 'active' => [], 'tags' => 'text', 'address' => [], 'site' => [], 'reference' => [], 'recipient' => [], 'personId' => [], 'companyId' => [], 'password' => []]",
            FlowGenerator::wrongPayload($fields),
        );
    }

    #[Test]
    public function printsTheSameValidPasswordInTheHttpAndConsoleFixtures(): void
    {
        $files = self::generate('password:string,tags:array,active:bool,price:money,ratio:float,units:int', [
            'http'    => 'POST:/orders',
            'console' => 'orders:place',
        ]);
        $test = $files[5]->content;
        self::assertStringContainsString("['password' => 'example-password', 'tags' => ['item'], 'active' => true, 'price' => 10.5, 'ratio' => 10.5, 'units' => 1]", $test);
        self::assertStringContainsString("['password' => 'example-password', 'tags' => '[\"item\"]', 'active' => 'true', 'price' => '10.5', 'ratio' => '10.5', 'units' => '1']", $test);
        self::assertStringNotContainsString("'password' => '123456'", $test);
    }

    #[Test]
    public function generatesOnlyTheRequestedEdgeAndPreservesTheRegisteredHttpRoute(): void
    {
        $http = self::generate('units:int', ['http' => 'pAtCh:/Catalog/Stock-Item']);
        self::assertSame(['Flow input', 'Flow', 'Flow provider', 'HTTP edge', 'Flow test'], array_map(static fn(GeneratedFile $file): string => $file->label, $http));
        self::assertStringContainsString('bind(abstract: PlaceOrderHttp::class', $http[2]->content);
        self::assertStringNotContainsString('PlaceOrderConsole::class', $http[2]->content);
        self::assertStringContainsString('function resolveFlow(', $http[2]->content);
        self::assertStringContainsString("->patch('/Catalog/Stock-Item', PlaceOrderHttp::class)", $http[3]->content);
        self::assertStringContainsString("new ServerRequest('PATCH', '/Catalog/Stock-Item'", $http[4]->content);
        self::assertStringContainsString('namespace App\\Tests\\Flow;', $http[4]->content);

        $console = self::generate('units:int,rate:float', ['console' => 'orders:change']);
        self::assertSame(['Flow input', 'Flow', 'Flow provider', 'Console edge', 'Flow test'], array_map(static fn(GeneratedFile $file): string => $file->label, $console));
        self::assertStringContainsString('bind(abstract: PlaceOrderConsole::class', $console[2]->content);
        self::assertStringNotContainsString('PlaceOrderHttp::class', $console[2]->content);
        self::assertStringContainsString("new ArgumentDescriptor(name: 'units', description: 'units (int)', required: true)", $console[3]->content);
        self::assertStringContainsString("new ArgumentDescriptor(name: 'rate', description: 'rate (float)', required: true)", $console[3]->content);
        self::assertStringContainsString("'units' => self::integer(\$call->input->getArgument('units'))", $console[3]->content);
        self::assertStringContainsString("'rate' => self::number(\$call->input->getArgument('rate'))", $console[3]->content);
        self::assertStringContainsString("use App\\Flow\\PlaceOrder\\PlaceOrderInput;", $console[4]->content);
        self::assertStringNotContainsString('new ServerRequest(', $console[4]->content);
    }

    #[Test]
    public function withoutEdgesItWritesTheInputTheFlowAndTheTest(): void
    {
        $files = self::generate('email:email', []);

        self::assertSame(['Flow input', 'Flow', 'Flow provider', 'Flow test'], array_map(static fn(GeneratedFile $file): string => $file->label, $files));
        self::assertStringNotContainsString('Edge', $files[3]->content);
        self::assertStringNotContainsString('function resolveFlow(', $files[2]->content);
    }

    /** @param array<string, string> $options */
    #[Group('fail-closed')]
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

    #[Group('fail-closed')]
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
