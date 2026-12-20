# Security

This scaffold is not an ASVS attestation. ASVS 5.0 is required for release; selection of the level, threat model, applicable controls, evidence and independent review belongs to the deploying project. Do not add an ASVS level declaration until it is supported by that evidence.

## Check before release

Run `composer security` on a clean Linux checkout after installing the committed lock. This is the required **automated** security gate, not a replacement for an ASVS assessment. It fails closed when inputs or tools are missing and has no opt-out. It checks the toolchain lock, secret scanning, a nonempty fail-closed test group and the six required DevKit providers. The phase does not run active or remote vulnerability probes.

Supply these inputs from a protected release job, not from the candidate:

- `KCODE_ASVS_CONFIG`, `KCODE_ASVS_CONFIG_SHA256`: external owner-approved DevKit provider configuration and its independently obtained digest.
- `KCODE_ASVS_POLICY`, `KCODE_ASVS_POLICY_SHA256`: external owner-approved policy and its independently obtained digest. Medium and higher findings must block.
- `KCODE_ASVS_EVIDENCE_DIR`: fresh writable directory outside the checkout for evidence JSON and SARIF.
- `KCODE_ASVS_DEVKIT_PHAR` (optional): explicitly selected, checksum-verified DevKit PHAR. Otherwise use `kcode` on PATH.

Required providers: `composer-audit`, `composer-audit-toolchain`, `psalm-taint`, `semgrep`, `semgrep-config`, `gitleaks`. The repository does not supply tools or owner policy on your behalf. Keep evidence on the trusted runner; keep its digest separately when verifying a release.

## Scope and release review

- Assets: request data, configuration and secrets, published endpoint behavior, package locks and generated security evidence.
- Boundaries: user requests into the HTTP application; local development commands; dependency resolution; owner inputs from trusted CI. Add the actual datastore, identity provider, deployment and log transports to your review.
- The fail-closed starter checks that an unexpected HTTP failure cannot be mistaken for a successful response and omits private diagnostic text. Add tests for the actual authentication, authorization, data and error boundaries your application introduces.
- Keep an ASVS requirement-to-test map, document why any requirement is inapplicable, pin dependencies and security providers, and review unresolved risks before a release. Required automated checks do not attest to manual requirements.
- Use your project's private vulnerability reporting channel. Replace this guidance with a verified confidential channel and a supported-version policy before publication.

References: [KaririCode Specification §24](https://github.com/KaririCode-PHP/specification/blob/v4.8.1/spec/04-Security.md#24-security-conformance-gate), [DevKit security scanner](https://github.com/KaririCode-PHP/devkit/blob/v1.9.1/docs/security/SECURITY-SCAN.md), [OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/releases/tag/v5.0.0).
