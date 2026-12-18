<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Core\Generator;

use KaririCode\Cli\Core\Generator\DpoGenerator;
use KaririCode\Cli\Enum\FieldType;
use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\ValueObject\FieldDescriptor;
use KaririCode\Cli\ValueObject\GeneratorContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DpoGenerator::class)]
final class DpoGeneratorTest extends TestCase
{
    private DpoGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new DpoGenerator();
    }

    #[Test]
    public function getTypeReturnsDpo(): void
    {
        self::assertSame('DPO', $this->generator->type);
    }

    #[Test]
    public function generateReturnsOneFile(): void
    {
        $context = $this->makeContext();
        $files   = $this->generator->generate($context);

        self::assertCount(1, $files);
    }

    #[Test]
    public function generatedFileHasCorrectPath(): void
    {
        $context = $this->makeContext();
        $files   = $this->generator->generate($context);

        self::assertStringEndsWith('UserRegistrationDpo.php', $files[0]->path);
    }

    #[Test]
    public function generatedContentHasDeclareStrictTypes(): void
    {
        $context = $this->makeContext();
        $content = $this->generator->generate($context)[0]->content;

        self::assertStringContainsString('declare(strict_types=1)', $content);
    }

    #[Test]
    public function generatedContentHasFinalReadonlyClass(): void
    {
        $context = $this->makeContext();
        $content = $this->generator->generate($context)[0]->content;

        self::assertStringContainsString('final readonly class UserRegistrationDpo', $content);
    }

    #[Test]
    public function generatedContentHasMapInputAttribute(): void
    {
        $context = $this->makeContext();
        $content = $this->generator->generate($context)[0]->content;

        self::assertStringContainsString('#[MapInput]', $content);
    }

    #[Test]
    public function generatedContentContainsFieldTypes(): void
    {
        $context = $this->makeContextWithFields();
        $content = $this->generator->generate($context)[0]->content;

        self::assertStringContainsString('string $email', $content);
        self::assertStringContainsString('string $password', $content);
        self::assertStringContainsString('int $age', $content);
    }

    #[Test]
    public function generatedContentContainsValidateAttribute(): void
    {
        $context = $this->makeContextWithFields();
        $content = $this->generator->generate($context)[0]->content;

        self::assertStringContainsString('#[Validate(', $content);
        self::assertStringContainsString('#[Sanitize(', $content);
    }

    #[Test]
    public function generatedContentHasCorrectNamespace(): void
    {
        $context = $this->makeContext();
        $content = $this->generator->generate($context)[0]->content;

        self::assertStringContainsString('namespace App\\Domain\\Auth;', $content);
    }

    #[Test]
    public function emptyFieldsProducesPlaceholderComment(): void
    {
        $context = $this->makeContext();
        $content = $this->generator->generate($context)[0]->content;

        self::assertStringContainsString('TODO: Add fields', $content);
    }

    #[Test]
    public function lineCountIsAccurate(): void
    {
        $context = $this->makeContextWithFields();
        $file    = $this->generator->generate($context)[0];

        $expected = substr_count($file->content, "\n") + 1;
        self::assertSame($expected, $file->lineCount());
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function makeContext(): GeneratorContext
    {
        return new GeneratorContext(
            className: 'UserRegistrationDpo',
            namespace: 'App\\Domain\\Auth',
            target: GeneratorTarget::Dpo,
            outputPath: '/tmp/cli-test',
        );
    }

    private function makeContextWithFields(): GeneratorContext
    {
        return new GeneratorContext(
            className: 'UserRegistrationDpo',
            namespace: 'App\\Domain\\Auth',
            target: GeneratorTarget::Dpo,
            outputPath: '/tmp/cli-test',
            fields: [
                new FieldDescriptor(
                    name: 'email',
                    type: FieldType::Email,
                    validators: ['NotBlank', 'Email'],
                    sanitizers: ['Trim', 'Lowercase'],
                ),
                new FieldDescriptor(
                    name: 'password',
                    type: FieldType::String,
                    validators: ['NotBlank', 'Length(min:8)'],
                    sanitizers: ['Trim'],
                ),
                new FieldDescriptor(
                    name: 'age',
                    type: FieldType::Int,
                ),
            ],
        );
    }
}
