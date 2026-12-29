# Security

This scaffold is not an ASVS attestation. ASVS 5.0 is required for release; selection of the level, threat model, applicable controls, evidence and independent review belongs to the deploying project. Do not add an ASVS level declaration until it is supported by that evidence.

## Check before release

Run `composer security` on a clean Linux checkout after installing the committed lock. This is the required **automated** security gate, not a replacement for an ASVS assessment. It fails closed when inputs or tools are missing and has no opt-out. It checks the toolchain lock, secret scanning, a nonempty fail-closed test group and the six required DevKit providers. The phase does not run active or remote vulnerability probes.

Provision these inputs in the trusted runner, never in the candidate checkout.

By default the gate reads `/etc/kcode/asvs/<app-directory>.config.json` and
`/etc/kcode/asvs/policy.json`, with corresponding `.config.sha256` and
`policy.sha256` files containing the independently pinned digests. Set
`KCODE_ASVS_OWNER_INPUTS_DIR` to use another owner-controlled directory.
Keep this directory read-only to the assessment account. The project `.env`
is never loaded by the gate.

For a single application using the default document paths, put only the
two approved SHA-256 values in the protected runner's `.env`:
`KCODE_ASVS_CONFIG_SHA256` and `KCODE_ASVS_POLICY_SHA256`. Process
environment values take precedence. For multiple applications with
distinct config digests, use per-app digest files or separate jobs with an
explicit config digest for each app.

To override a document path, supply the absolute path and its approved
digest together in the same trusted source. A path without its pin fails.
The protected file uses literal `NAME=value` assignments. Compute the
pins once during owner provisioning, not during candidate assessment.

- `KCODE_ASVS_OWNER_INPUTS_DIR` (optional): owner-controlled directory, defaults to `/etc/kcode/asvs`.

- `KCODE_ASVS_CONFIG`, `KCODE_ASVS_CONFIG_SHA256`: external owner-approved DevKit provider configuration and its independently obtained digest.
- `KCODE_ASVS_POLICY`, `KCODE_ASVS_POLICY_SHA256`: external owner-approved policy and its independently obtained digest. Medium and higher findings must block.
- `KCODE_ASVS_EVIDENCE_DIR`: fresh writable directory outside the checkout for evidence JSON and SARIF.
- `KCODE_ASVS_DEVKIT_PHAR` (optional): explicitly selected, checksum-verified DevKit PHAR. Otherwise use `kcode` on PATH.

Required providers: `composer-audit`, `composer-audit-toolchain`, `psalm-taint`, `semgrep`, `semgrep-config`, `gitleaks`. The repository does not supply tools or owner policy on your behalf. Keep evidence on the trusted runner; keep its digest separately when verifying a release.

## Prepare the owner inputs once

The scaffold writes `security/providers.example.json`,
`security/policy.example.json` and `security/owner.env.example` to help
prepare a trusted runner. These files are examples, never scan inputs.
In the owner directory, copy the examples to the final paths, supply and
verify the six real executable paths, versions and hashes, and review the
policy. The provider example deliberately has invalid placeholder digests.
The DevKit requires the final policy JSON in canonical order with no final
newline; for the example Medium policy its exact bytes are:

```text
{"minimum_blocking_severity":"medium","schema_version":"1.0"}
```

After approving the final documents, obtain the SHA-256 values with
`sha256sum <app-directory>.config.json policy.json` and put those values
in the protected runner's `.env` or its digest sidecars. Do this during
owner provisioning, not inside the application install or assessment.

## Scope and release review

- Assets: request data, configuration and secrets, published endpoint behavior, package locks and generated security evidence.
- Boundaries: user requests into the HTTP application; local development commands; dependency resolution; owner inputs from trusted CI. Add the actual datastore, identity provider, deployment and log transports to your review.
- The fail-closed starter checks that an unexpected HTTP failure cannot be mistaken for a successful response and omits private diagnostic text. Add tests for the actual authentication, authorization, data and error boundaries your application introduces.
- Keep an ASVS requirement-to-test map, document why any requirement is inapplicable, pin dependencies and security providers, and review unresolved risks before a release. Required automated checks do not attest to manual requirements.
- Use your project's private vulnerability reporting channel. Replace this guidance with a verified confidential channel and a supported-version policy before publication.

References: [KaririCode Specification §24](https://github.com/KaririCode-PHP/specification/blob/v4.11.0/spec/04-Security.md#24-security-conformance-gate), [DevKit security scanner](https://github.com/KaririCode-PHP/devkit/blob/v1.15.0/docs/security/SECURITY-SCAN.md), [OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/releases/tag/v5.0.0).
