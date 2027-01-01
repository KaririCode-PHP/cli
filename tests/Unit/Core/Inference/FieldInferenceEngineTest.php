<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Inference;

use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\Enum\FieldType;
use KaririCode\Cli\Exception\InvalidFieldDefinitionException;
use KaririCode\Cli\ValueObject\FieldDescriptor;
use KaririCode\Contract\Exception\ExceptionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldInferenceEngine::class)]
final class FieldInferenceEngineTest extends TestCase
{
    private FieldInferenceEngine $engine;

    protected function setUp(): void
    {
        $this->engine = new FieldInferenceEngine();
    }

    // ── parseAndEnrich ───────────────────────────────────────────────────

    #[Test]
    public function emailFieldInfersEmailTypeAndValidators(): void
    {
        $field = $this->engine->parseAndEnrich('email:string');

        self::assertSame('email', $field->name);
        self::assertSame(FieldType::String, $field->type);
        self::assertContains('Email', $field->validators);
        self::assertContains('NotBlank', $field->validators);
        self::assertContains('Trim', $field->sanitizers);
        self::assertContains('Lowercase', $field->sanitizers);
    }

    #[Test]
    public function passwordFieldInfersLengthValidator(): void
    {
        $field = $this->engine->parseAndEnrich('password:string');

        self::assertContains('Length(min:8)', $field->validators);
        self::assertSame([], $field->sanitizers);
    }

    #[Test]
    public function cpfFieldInfersCpfValidatorAndDigitsSanitizer(): void
    {
        $field = $this->engine->parseAndEnrich('cpf:cpf');

        self::assertContains('Cpf', $field->validators);
        self::assertContains('Digits', $field->sanitizers);
    }

    #[Test]
    public function typeWithoutNameRuleFallsBackToTypeRule(): void
    {
        // Field name 'document' has no name rule, but type 'email' has a type rule
        $descriptor = new FieldDescriptor(name: 'document', type: FieldType::Email);
        $enriched   = $this->engine->enrich($descriptor);

        self::assertContains('Email', $enriched->validators);
        self::assertContains('Lowercase', $enriched->sanitizers);
    }

    #[Test]
    public function plainStringTypeProducesNoInferredProcessors(): void
    {
        $field = $this->engine->parseAndEnrich('notes:string');

        self::assertSame([], $field->validators);
        self::assertSame([], $field->sanitizers);
    }

    #[Test]
    public function explicitValidatorsArePreservedAndMerged(): void
    {
        $base = new FieldDescriptor(
            name: 'email',
            type: FieldType::String,
            validators: ['MyCustomValidator'],
        );

        $enriched = $this->engine->enrich($base);

        self::assertContains('MyCustomValidator', $enriched->validators);
        self::assertContains('Email', $enriched->validators);
        // No duplicates
        self::assertSame(count($enriched->validators), count(array_unique($enriched->validators)));
    }

    // ── parseAll ─────────────────────────────────────────────────────────

    #[Test]
    public function parseAllReturnsMultipleDescriptors(): void
    {
        $fields = $this->engine->parseAll('email:string,name:string,age:int');

        self::assertCount(3, $fields);
        self::assertSame('email', $fields[0]->name);
        self::assertSame('name', $fields[1]->name);
        self::assertSame('age', $fields[2]->name);
        self::assertSame(FieldType::Int, $fields[2]->type);
    }

    #[Test]
    public function parseAllWithEmptyStringReturnsEmptyArray(): void
    {
        self::assertSame([], $this->engine->parseAll(''));
        self::assertSame([], $this->engine->parseAll('   '));
    }

    /** @return iterable<string, array{string, string}> the --fields value, and the message */
    public static function fieldsOfNoClass(): iterable
    {
        yield 'a property called $this' => ['id:int,this:string', '[CLI_8902] A field cannot be called "this": PHP has no property of that name to write.'];
        yield 'a property called $this in camel case' => ['This:string', '[CLI_8902] A field cannot be called "this": PHP has no property of that name to write.'];
        yield 'the same property twice' => ['first_name:string,age:int,firstName:string', '[CLI_8902] Two --fields entries give the same property name in camel case; give each field a name of its own.'];
        yield 'the same name twice' => ['id:int,id:string', '[CLI_8902] Two --fields entries give the same property name in camel case; give each field a name of its own.'];
    }

    /** PHP refuses such a class when it is loaded, after the file is written. */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('fieldsOfNoClass')]
    public function fieldsThatGiveNoClassAreRefused(string $fields, string $message): void
    {
        $this->expectException(InvalidFieldDefinitionException::class);
        $this->expectExceptionMessage($message);
        $this->engine->parseAll($fields);
    }

    /** The names of properties are told apart by case, unlike those of classes. */
    #[Test]
    public function twoNamesThatDifferInCaseAreTwoProperties(): void
    {
        self::assertCount(2, $this->engine->parseAll('url:string,uRL:string'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function invalidFieldNameThrowsContractException(): void
    {
        $this->expectException(ExceptionInterface::class);
        $this->engine->parseAndEnrich('123invalid:string');
    }

    #[Test]
    public function typeDefaultsToStringWhenOmitted(): void
    {
        $field = $this->engine->parseAndEnrich('username');

        self::assertSame(FieldType::String, $field->type);
    }

    // ── Type resolution ──────────────────────────────────────────────────

    #[Test]
    public function datetimeTypeResolved(): void
    {
        $field = $this->engine->parseAndEnrich('birth_date:datetime');
        self::assertSame(FieldType::DateTimeImmutable, $field->type);
        self::assertSame('\DateTimeImmutable', $field->phpType());
    }

    #[Test]
    public function moneyTypePhpTypeIsFloat(): void
    {
        $field = $this->engine->parseAndEnrich('price:money');
        self::assertSame(FieldType::Money, $field->type);
        self::assertSame('float', $field->phpType());
    }
}
