# KaririCode\Cli — Documentation Index

## Specification

- [SPEC-001 — KaririCode\Cli](spec/SPEC-001-cli.md): purpose, commands with their exit codes, generated artifacts, errors

## Architecture Decision Records

| ADR | Title | Status |
|---|---|---|
| [ADR-001](adr/ADR-001-interface-based-commands.md) | Interface-Based Commands: Zero Inheritance | Accepted; amended 2026-11-27 (console 4.6) |
| [ADR-002](adr/ADR-002-field-inference-engine.md) | FieldInferenceEngine: Name-Driven Processor Injection | Accepted |
| [ADR-003](adr/ADR-003-generator-registry-auto-seal.md) | GeneratorRegistry: Two-Phase Lifecycle with Auto-Seal | Accepted |
| [ADR-004](adr/ADR-004-compliance-engines.md) | ArfaComplianceInspector: Dual-Engine Detection | Accepted |
| [ADR-005](adr/ADR-005-filesystem-isolation.md) | Generators: Filesystem Isolation via FileWriter | Accepted |
| [ADR-006](adr/ADR-006-binary-name-kcli.md) | Binary Name `kcli`: Coexistence with KaririCode\Devkit | Accepted |
| [ADR-007](adr/ADR-007-devkit-tooling.md) | Quality Tooling Delegated to KaririCode\Devkit | Superseded by ADR-010 (4.1.0) |
| [ADR-008](adr/ADR-008-scaffold-pipeline.md) | Shared Scaffold Pipeline and Self-Validating Context | Accepted |
| [ADR-009](adr/ADR-009-error-model.md) | Error Model: Contract Exception Families in Block 8900–8999 | Accepted; amended 2026-12-18 (the family says who must act) |
| [ADR-010](adr/ADR-010-spec-tooling-and-supply-chain.md) | Spec Quality Gates and Supply Chain in the Repository | Accepted; amended by ADR-013 |
| [ADR-011](adr/ADR-011-component-boundaries.md) | Component Boundaries: Contract, Console Host and CLI-Owned Ports | Accepted |
| [ADR-012](adr/ADR-012-documentation-and-generated-code.md) | Documentation Elements, Generated Code and No Ambient Time | Accepted |
| [ADR-013](adr/ADR-013-toolchain-through-kcode.md) | Quality Gate through KaririCode Devkit, with the Root Configs | Accepted |
| [ADR-014](adr/ADR-014-one-class-per-failure.md) | One Final Class per Failure | Accepted (5.0.0) |
| [ADR-015](adr/ADR-015-flows-instead-of-operations.md) | Generate Flows, not Starter Operations | Accepted (5.1.0); amended 2027-01-02 (`make:operation` removed) |
| [ADR-016](adr/ADR-016-new-application.md) | `kcli new` Creates an Application That Runs | Accepted (5.1.0); amended 2026-12-22 (links in the destination; the environment; commands built when they run; the scope of the bootstrap; what a boot reads) |
| [ADR-017](adr/ADR-017-recipes-add-and-remove.md) | Recipes: `kcli add` and `kcli remove` | Accepted (5.1.0); amended 2026-12-22 (`add` and `remove` whole or not at all; a package in use) |
| [ADR-018](adr/ADR-018-make-resource.md) | `make:resource`: REST Resources on kariricode/rest-api | Accepted (5.1.0) |
| [ADR-019](adr/ADR-019-composable-project-generation.md) | Compose Projects and Verify the Generated Tree | Proposed; implemented in part |
| [ADR-020](adr/ADR-020-local-development-server.md) | One Local Development Server Command | Accepted (5.3.0) |
| [ADR-021](adr/ADR-021-read-only-environment-check.md) | Check the Workstation Without Running Its Tools | Accepted (5.3.0) |
| [ADR-022](adr/ADR-022-publish-after-composer-install.md) | Publish Only After Opt-In Installation Succeeds | Accepted (5.3.0) |
| [ADR-023](adr/ADR-023-initialize-git-in-staging.md) | Initialize Git in the Staging Directory | Accepted (5.3.0) |
| [ADR-024](adr/ADR-024-api-preset-from-package-recipes.md) | Build the API Preset From Package Recipes | Accepted (5.3.0); amended 2026-12-22 (OpenAPI 3.1.4), 2026-12-23 (no other preset) |
| [ADR-025](adr/ADR-025-generated-quality-toolchain.md) | Version the Generated Application's Quality Toolchain | Accepted (5.4.0) |
| [ADR-026](adr/ADR-026-services-declared-with-attributes.md) | Services Declared With Attributes in a New Application | Accepted (5.4.0) |
| [ADR-027](adr/ADR-027-sealed-settings.md) | A New Application Reads Its Settings Once | Accepted (5.6.0); amended 2026-12-23 (what a request pays) |

## Quality and security

- [Competitive scorecard](competitive-scorecard.md): project creation in kcli 5.2.0, and the proof required per capability
- [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md): gate results of 5.7.0 against Specification 4.11.0
- [QD-V480-COMPLIANCE](quality/QD-V480-COMPLIANCE.md): gate status of 5.6.0, against Specification 4.8.1
- [QD-V460-COMPLIANCE](quality/QD-V460-COMPLIANCE.md): gate status of 5.0.0-rc.2, against Specification 4.6.0
- [QD-V433-COMPLIANCE](quality/QD-V433-COMPLIANCE.md): gate status and conformance evidence of 4.1.0
- [SECURITY](../SECURITY.md): reporting, threat model, ASVS 5.0 level 1 scope
- [CONTRIBUTING](../CONTRIBUTING.md): workflow and code rules
