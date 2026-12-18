# ADR-014 — One Final Class per Failure

**Status:** Accepted (5.0.0)
**Date:** 2026-12-18

## Context

Up to 5.0.0-rc.2 the CLI threw three classes for seven codes:
`InvalidScaffoldRequestException` (8900–8902), `GeneratorNotFoundException`
(8920) and `ScaffoldFailureException` (8940–8942). Specification 4.8.1 §8.4
asks for one `final` class per failure, on the base of its family in
kariricode/exception (E-073, E-074); a private constructor that fixes the
code; one named constructor per rule, none of which takes its text from the
caller; and typed data for what a handler needs. `writeFailed($path,
$reason)` took its reason as text, and the messages of 8940–8942 carried a
path or a target label.

## Decision

- Seven final classes, one per code of `CliCode`:

  | Code | Class | Base | Named constructors | Data |
  |---|---|---|---|---|
  | 8900 | `InvalidClassNameException` | `ValidationException` | `notPascalCase()`, `reservedWord()` | — |
  | 8901 | `InvalidNamespaceException` | `ValidationException` | `notIdentifiers()` | — |
  | 8902 | `InvalidFieldDefinitionException` | `ValidationException` | `notNameAndType()` | — |
  | 8920 | `GeneratorNotFoundException` | `ConfigurationException` | `forTarget(GeneratorTarget)` | `$target` |
  | 8940 | `TargetFileExistsException` | `ConflictException` | `withoutForce(string $path)` | `$path` |
  | 8941 | `WriteFailedException` | `RuntimeException` | `directoryNotCreated($path, $directory)`, `fileNotWritten($path)` | `$path`, `$directory` |
  | 8942 | `RegistrySealedException` | `ConfigurationException` | `afterFirstRead(GeneratorTarget)` | `$target` |

- `InvalidScaffoldRequestException` and `ScaffoldFailureException` become
  interfaces of their codes, and `CliException` the interface of every
  failure, with `$errorCode` typed as kariricode/exception's `ErrorCode`. A
  `catch` of the old names keeps working.
- `GeneratorContext` checks the two rules of a class name apart, so a
  reserved word and a name that is not PascalCase have their own message
  under the same code.
- No message carries a path or what the person typed (E-047). The make:
  commands print the path of a file system failure on the line after the
  message, through `ScaffoldRunner::report()`, which escapes both lines for
  the console's markup.
- `CliCode` is a backed enum: kariricode/exception's `ErrorCode` reads each
  code from `->value`, the number the registry assigns (E-003). The
  self-check of `check:arfa` accepts its V03 finding by name.

## Consequences

- Breaking for code that called the old factories or caught the SPL bases
  (`\InvalidArgumentException`, `\RuntimeException` directly): the README's
  "Upgrading from 5.0.0-rc.2 and 4.x" maps each factory.
- `ExceptionShapeTest` and `NamedConstructorsTest` keep the shape and every
  named constructor's code, family, message and data on every run.
- An adapter of `inspect:*` that throws one of these failures prints its
  message only; the path stays in its data.

## Alternatives Considered

- **Keep the path in the message of a CLI failure.** The person who reads it
  typed the path. Rejected: the rule is the same for every component, and
  the command prints the path anyway, on its own line.
- **A reason enum for 8941.** Rejected: two named constructors state the two
  rules, and the directory is data only where it matters.

## References

- KaririCode Specification 4.8.1 §8.4, E-047, E-073 … E-076.
- ADR-003 (8920, 8942), ADR-005 (8940, 8941), ADR-008 (8900, 8901),
  ADR-009 (the block and its families).
