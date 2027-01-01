<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Exception;

use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Exception\CliCode;
use KaririCode\Cli\Exception\CliException;
use KaririCode\Cli\Exception\GeneratorNotFoundException;
use KaririCode\Cli\Exception\InvalidClassNameException;
use KaririCode\Cli\Exception\InvalidFieldDefinitionException;
use KaririCode\Cli\Exception\InvalidNamespaceException;
use KaririCode\Cli\Exception\LinkedDestinationException;
use KaririCode\Cli\Exception\PackageInUseException;
use KaririCode\Cli\Exception\RegistrySealedException;
use KaririCode\Cli\Exception\TargetFileExistsException;
use KaririCode\Cli\Exception\WriteFailedException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Each named constructor of each final exception: its code, its family,
 * its message and its typed data (KaririCode Specification 4.8.1 §8.4,
 * ADR-014). A message states the rule and repeats no value it was given
 * (E-047).
 */
#[CoversClass(InvalidClassNameException::class)]
#[CoversClass(InvalidNamespaceException::class)]
#[CoversClass(InvalidFieldDefinitionException::class)]
#[CoversClass(GeneratorNotFoundException::class)]
#[CoversClass(TargetFileExistsException::class)]
#[CoversClass(WriteFailedException::class)]
#[CoversClass(RegistrySealedException::class)]
#[CoversClass(LinkedDestinationException::class)]
#[CoversClass(CliCode::class)]
final class NamedConstructorsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): CliException, CliCode, class-string, string, array<string, mixed>}> */
    public static function constructors(): iterable
    {
        yield 'InvalidClassNameException::notPascalCase' => [static fn(): CliException => InvalidClassNameException::notPascalCase(), CliCode::InvalidClassName, Validation::class, '[CLI_8900] A class name is PascalCase: a capital letter, then letters and digits.', []];
        yield 'InvalidClassNameException::reservedWord' => [static fn(): CliException => InvalidClassNameException::reservedWord(), CliCode::InvalidClassName, Validation::class, '[CLI_8900] A class name is not a word PHP reserves.', []];
        yield 'InvalidNamespaceException::notIdentifiers' => [static fn(): CliException => InvalidNamespaceException::notIdentifiers(), CliCode::InvalidNamespace, Validation::class, '[CLI_8901] A namespace is PHP identifiers separated by backslashes, such as App\\Domain\\User.', []];
        yield 'InvalidFieldDefinitionException::notNameAndType' => [static fn(): CliException => InvalidFieldDefinitionException::notNameAndType(), CliCode::InvalidFieldDefinition, Validation::class, '[CLI_8902] A --fields entry is a name, or a name and a type, such as email:string; the name starts with a letter and holds letters, digits and underscores.', []];
        yield 'InvalidFieldDefinitionException::namedThis' => [static fn(): CliException => InvalidFieldDefinitionException::namedThis(), CliCode::InvalidFieldDefinition, Validation::class, '[CLI_8902] A field cannot be called "this": PHP has no property of that name to write.', []];
        yield 'InvalidFieldDefinitionException::sameProperty' => [static fn(): CliException => InvalidFieldDefinitionException::sameProperty(), CliCode::InvalidFieldDefinition, Validation::class, '[CLI_8902] Two --fields entries give the same property name in camel case; give each field a name of its own.', []];
        yield 'GeneratorNotFoundException::forTarget' => [static fn(): CliException => GeneratorNotFoundException::forTarget(target: GeneratorTarget::Middleware), CliCode::GeneratorNotFound, Configuration::class, '[CLI_8920] No generator is registered for the Middleware target.', ['target' => GeneratorTarget::Middleware]];
        yield 'TargetFileExistsException::withoutForce' => [static fn(): CliException => TargetFileExistsException::withoutForce(path: 'src/Domain/Entity/User.php'), CliCode::TargetFileExists, Conflict::class, '[CLI_8940] A file already exists at the target path; pass --force to replace it.', ['path' => 'src/Domain/Entity/User.php']];
        yield 'WriteFailedException::directoryNotCreated' => [static fn(): CliException => WriteFailedException::directoryNotCreated(path: 'src/Domain/Entity/User.php', directory: 'src/Domain/Entity'), CliCode::WriteFailed, Runtime::class, '[CLI_8941] The directory of the target file could not be created.', ['path' => 'src/Domain/Entity/User.php', 'directory' => 'src/Domain/Entity', 'reason' => '']];
        yield 'WriteFailedException::fileNotWritten' => [static fn(): CliException => WriteFailedException::fileNotWritten(path: 'src/Domain/Entity/User.php'), CliCode::WriteFailed, Runtime::class, '[CLI_8941] The target file could not be written.', ['path' => 'src/Domain/Entity/User.php']];
        yield 'WriteFailedException::fileNotRemoved' => [static fn(): CliException => WriteFailedException::fileNotRemoved(path: 'config/packages/orm.php', systemError: 'Permission denied'), CliCode::WriteFailed, Runtime::class, '[CLI_8941] The file could not be removed.', ['path' => 'config/packages/orm.php', 'directory' => '', 'reason' => 'Permission denied']];
        yield 'RegistrySealedException::afterFirstRead' => [static fn(): CliException => RegistrySealedException::afterFirstRead(target: GeneratorTarget::Middleware), CliCode::RegistrySealed, Configuration::class, '[CLI_8942] The generator registry is sealed; register the Middleware generator before its first read.', ['target' => GeneratorTarget::Middleware]];
        yield 'LinkedDestinationException::throughLink' => [static fn(): CliException => LinkedDestinationException::throughLink(path: '/app/src'), CliCode::LinkedDestination, Conflict::class, '[CLI_8945] The files would be written through a symbolic link; remove the link or pass the real directory.', ['path' => '/app/src']];
        yield 'PackageInUseException::byFiles' => [static fn(): CliException => PackageInUseException::byFiles(files: ['config/packages/orm.php']), CliCode::PackageInUse, Conflict::class, '[CLI_8946] Files of the application use the package, so nothing changed; take it out of them, or pass --force to remove it anyway.', ['files' => ['config/packages/orm.php']]];
    }

    /**
     * @param \Closure(): CliException $build
     * @param class-string $family
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('constructors')]
    public function eachNamedConstructorCarriesItsCodeFamilyMessageAndData(\Closure $build, CliCode $code, string $family, string $message, array $data): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, (new ReflectionProperty($exception, $property))->getValue($exception), $property);
        }
    }
}
