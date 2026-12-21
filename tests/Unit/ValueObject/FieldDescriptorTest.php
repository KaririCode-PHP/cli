<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\ValueObject;

use KaririCode\Cli\Enum\FieldType;
use KaririCode\Cli\ValueObject\FieldDescriptor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldType::class)]
#[CoversClass(FieldDescriptor::class)]
final class FieldDescriptorTest extends TestCase
{
    #[Test]
    public function explicitTypeAliasesPreserveDomainTypeAndGeneratedPhpType(): void
    {
        $contracts = [
            [FieldType::String, 'string', ['string', 'str', 'unknown-field-kind']],
            [FieldType::Int, 'int', ['int', 'integer']],
            [FieldType::Float, 'float', ['float', 'double', 'number']],
            [FieldType::Bool, 'bool', ['bool', 'boolean']],
            [FieldType::Array, 'array', ['array', 'list']],
            [FieldType::DateTimeImmutable, '\DateTimeImmutable', ['datetime', 'date']],
            [FieldType::Uuid, 'string', ['uuid']],
            [FieldType::Email, 'string', ['email']],
            [FieldType::Url, 'string', ['url', 'uri']],
            [FieldType::Phone, 'string', ['phone']],
            [FieldType::Cpf, 'string', ['cpf']],
            [FieldType::Cnpj, 'string', ['cnpj']],
            [FieldType::Money, 'float', ['money', 'currency']],
        ];

        foreach ($contracts as [$type, $phpType, $aliases]) {
            foreach ($aliases as $alias) {
                $field = FieldDescriptor::fromParsedString('order_total', strtoupper($alias));
                self::assertSame('order_total', $field->name);
                self::assertSame($type, $field->type, $alias);
                self::assertSame($phpType, $field->phpType(), $alias);
                self::assertSame('orderTotal', $field->camelName());
            }
        }
    }

    #[Test]
    public function eitherProcessorListIsEnoughForAFieldToNeedProcessing(): void
    {
        $plain = new FieldDescriptor(name: 'label', type: FieldType::String);
        self::assertTrue($plain->required);
        self::assertNull($plain->default);
        self::assertNull($plain->docBlock);
        self::assertFalse($plain->hasProcessors());

        $validated = new FieldDescriptor(name: 'label', type: FieldType::String, validators: ['Required']);
        $sanitized = new FieldDescriptor(name: 'label', type: FieldType::String, sanitizers: ['Trim']);
        self::assertTrue($validated->hasProcessors());
        self::assertTrue($sanitized->hasProcessors());
    }
}
