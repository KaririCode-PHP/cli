# Security Policy — KaririCode\Cli

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting

Report vulnerabilities privately to [security@kariricode.org](mailto:security@kariricode.org) with a
reproduction. Do not open a public issue.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supported versions

Start with the [latest stable release](https://github.com/KaririCode-PHP/cli/releases/latest)
when reporting a suspected issue. A tag alone does not establish a
maintenance commitment. Older lines receive
security fixes only when explicitly listed as maintained in release notices.
Report older affected versions if known; that is not a backport commitment.

## Threat model

`kcli` is a local developer tool. It runs with the permissions of the person
who starts it. Generating code, `doctor` and `check:*` start no process. These
commands do, so use them only in a project whose code and packages you trust:

| Command | What it runs |
|---|---|
| `add`, `remove`, `new --install`, `new --preset=api` | Composer, which uses the network |
| `new --git` | Git, in the new directory |
| `serve` | PHP's development server, listening on `127.0.0.1` only |
| `make:migration`, `migrate*`, `openapi:export` | the project's `bin/console` |
| `cache:build` | the project's `app.php` |
| `--project` with `inspect:*` | the project's `kariri.inspect.php`, unless `--declared` is given |

| Asset or input | Control |
|---|---|
| Class names and namespaces | validated before any path is built (8900, 8901); only PHP identifiers reach the file system |
| `--fields` entries | `name[:type]` grammar, no field called `this` and no two that give one property (8902); unknown types fall back to `string` |
| Existing files | never overwritten without `--force` (8940); the batch is checked before the first write; each write takes `LOCK_EX` |
| Recipe of a package (`kcli add`, `kcli remove`) and `kariricode.lock` | each path must stay inside the package or the application, and each variable must fit one line (8921); refused before anything is written |
| Symbolic links in the destination of `kcli new` | refused before the first write, also with `--force` (8945); links above the destination are followed, and a link created after the check is not seen |
| `--path` and output directories | chosen by the operator, who already owns the working copy; printed escaped, so a `<` or a control character cannot change the terminal's output |
| `composer.lock` | decoded with depth 512 and `JSON_THROW_ON_ERROR`; failures exit 1 |
| Error messages | no message repeats an input or a path (E-047); the commands print a path on its own line, escaped for the console's markup |

## ASVS 5.0 — level 1 scope

Applies: input validation (identifiers, field grammar), file handling (no
overwrite, locking, paths derived from validated identifiers), error handling
(contract exception families, no input echo), dependency management (lock,
`composer audit --locked`, SBOM). Not applicable: authentication, sessions,
access control and transport security; the tool has no remote surface.

## Supply chain (§32)

`composer.lock` committed; `composer security` runs the audit, the secret scan
and the `security` and `fail-closed` test groups; `composer sbom` writes a
CycloneDX 1.5 SBOM; CI pins every action by commit SHA with read-only
permissions; release tags are signed (`git tag -s`).

The `fail-closed` group gives the controls above invalid names, paths, links
and results, and checks that each is refused: `kcode test --group=fail-closed`.
