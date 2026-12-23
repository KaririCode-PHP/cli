# QD-V480-COMPLIANCE: kariricode/cli

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `e191ef228455a98f008243171187d46fb0267509`
(2026-12-23), [run 51216803402](https://github.com/KaririCode-PHP/cli/actions/runs/51216803402), on PHP 8.4.29 with
KaririCode Devkit 1.9.1 (`kcode.phar`, SHA-256
`af1dbe384f48608f66f9ab1ede4daa97fa38d9ee409a622127ed3253d8e72e5e`) and the
tools locked in `devkit.lock`. The component version is 5.6.0; its release changes only documentation and the version that `kcli --version` prints.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 155 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 427 methods within the §13 budgets of the Specification 4.8.1; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 106 file(s) in 171 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | required on the request path or with a stated performance number (§13.4) | not required: the component is not on the request path and states no performance number | n/a |
| Unit tests | `composer test` | every suite passes; failOn* set | 385 tests, 3653 assertions, on kariricode/console 7.0.0 and again on the lowest versions (6.1.0); the Unit suite on Windows, 360 tests, skips the three that need signals | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 86%, mutation code coverage 100%, 489 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (8 passed, 0 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 1 example: 1 passed, 0 failed, 0 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` suppresses `PropertyNotSetInConstructor` (see the file).

## Reproduction

CI repeats every row above on each push to `main` and on pull requests
([run 51216803402](https://github.com/KaririCode-PHP/cli/actions/runs/51216803402)), and runs the Unit suite on Windows, where the scaffold
pipeline handles drive paths.

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
| Dependency review in CI needs the repository's dependency graph | author |
