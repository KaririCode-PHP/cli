<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Core\Generator\ValueObjectGenerator;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Enum\FieldType;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\ValueObject\FieldDescriptor;
use KaririCode\Cli\ValueObject\GeneratorContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ValueObjectGenerator::class)]
final class ValueObjectGeneratorTest extends TestCase
{
    private ValueObjectGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new ValueObjectGenerator();
    }

    #[Test]
    public function getTypeReturnsValueObject(): void
    {
        self::assertSame('ValueObject', $this->generator->type);
    }

    #[Test]
    public function generatesFinalReadonlyClassWithFactory(): void
    {
        $content = $this->generate([]);

        self::assertStringContainsString('final readonly class Money', $content);
        self::assertStringContainsString('public static function of(', $content);
        self::assertStringContainsString('public function equals(self $other): bool', $content);
    }

    #[Test]
    public function propertiesAreAlignedAtEightSpaces(): void
    {
        // Regression: promoted properties must sit at 8 spaces, not 12.
        $content = $this->generate([
            new FieldDescriptor(name: 'amount', type: FieldType::Float),
            new FieldDescriptor(name: 'currency', type: FieldType::String),
        ]);

        self::assertStringContainsString("\n        public float \$amount,", $content);
        self::assertStringContainsString("\n        public string \$currency,", $content);
        self::assertStringNotContainsString("\n            public float \$amount,", $content);
    }

    #[Test]
    public function notBlankGuardIsEmittedAtBodyIndent(): void
    {
        // Regression: guard statements live in the factory body at 8 spaces.
        $content = $this->generate([
            new FieldDescriptor(name: 'slug', type: FieldType::String, validators: ['NotBlank']),
        ]);

        self::assertStringContainsString("\n        if (trim(\$slug) === '') {", $content);
        self::assertStringContainsString('InvalidArgumentException', $content);
        self::assertStringNotContainsString("\n            if (trim(\$slug)", $content);
    }

    #[Test]
    public function noValidatorsProducesGuardPlaceholder(): void
    {
        $content = $this->generate([
            new FieldDescriptor(name: 'code', type: FieldType::String),
        ]);

        self::assertStringContainsString('// TODO: add domain invariant guards', $content);
    }

    /** @return iterable<string, array{string, mixed}> the --fields entry of a required name, and a value of its type */
    public static function requiredFieldsOfEachType(): iterable
    {
        yield 'float' => ['amount:float', 10.5];
        yield 'float zero' => ['price:money', 0.0];
        yield 'int' => ['quantity:int', 3];
        yield 'bool' => ['status:bool', false];
        yield 'array' => ['content:array', []];
        yield 'date' => ['birth_date:date', new \DateTimeImmutable('2001-02-03')];
        yield 'text' => ['name:string', 'Ana'];
        yield 'text with a rule of its own' => ['uuid:uuid', '4b1f'];
    }

    #[Test]
    #[DataProvider('requiredFieldsOfEachType')]
    public function theGeneratedFactoryAcceptsARequiredValueOfEachType(string $field, mixed $value): void
    {
        self::assertSame([$value], array_values(get_object_vars($this->build($field, $value))));
    }

    #[Test]
    public function theGeneratedFactoryStillRefusesBlankTextBesideANumber(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('name cannot be blank.');

        $this->build('amount:float,name:string', 10.5, '  ');
    }

    /** Loads the class generated for the --fields value and calls its factory. */
    private function build(string $fields, mixed ...$values): object
    {
        $class = 'Generated' . bin2hex(random_bytes(6));
        $file  = sys_get_temp_dir() . "/{$class}.php";
        file_put_contents($file, $this->generate((new FieldInferenceEngine())->parseAll($fields), $class));

        try {
            require $file;
        } finally {
            unlink($file);
        }

        $type = "App\\Domain\\ValueObject\\{$class}";
        self::assertTrue(class_exists($type));
        $built = (new \ReflectionMethod($type, 'of'))->invoke(null, ...$values);
        self::assertIsObject($built);

        return $built;
    }

    /** @param list<FieldDescriptor> $fields */
    private function generate(array $fields, string $className = 'Money'): string
    {
        $context = new GeneratorContext(
            className: $className,
            namespace: 'App\\Domain\\ValueObject',
            target: GeneratorTarget::ValueObject,
            outputPath: '/tmp/cli-test',
            fields: $fields,
        );

        return $this->generator->generate($context)[0]->content;
    }

    #[Test]
    public function sectionMarkersAreSeventyTwoColumns(): void
    {
        preg_match_all('/^\s*(\/\/ ──.*)$/mu', $this->generate([]), $matches);

        self::assertNotEmpty($matches[1]);
        foreach ($matches[1] as $marker) {
            self::assertSame(72, mb_strlen($marker), $marker);
        }
    }
}
