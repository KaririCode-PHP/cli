# CLI coverage and mutation follow-up

This record measures the CLI test graph. It does not establish an ARFA level or authenticate an independent behavioral observation.

## Revisions and environment

- Baseline: [`c7508db`](https://github.com/KaririCode-PHP/cli/commit/c7508dbc0026153557340ae2eb17651c4ffcb854).
- Candidate: [`00a5ce5`](https://github.com/KaririCode-PHP/cli/commit/00a5ce5aba85f833f6804feecd8ccab325f8cb3d), which adds only executable scaffold tests.
- Linux, PHP 8.4.27, PCOV 1.0.12, PHPUnit 11.5.56, Infection 0.35.5, Composer 2.11.4, DevKit 1.9.1 and Specification 4.8.1.
- Fresh baseline checkout and separate candidate work directory with the same locked dependencies and toolchain. Four workers per mutation run. The source directories, mutators, and thresholds in `infection.json.dist` were unchanged.

## Reproduction

From each clean revision, using the version of DevKit and digest pinned by the CLI CI workflow:

```bash
composer install --no-interaction --prefer-dist --no-scripts --no-plugins
kcode --no-docker init
kcode --no-docker test --coverage
kcode --no-docker run infection --threads=4 --only-covering-test-cases --with-uncovered --no-progress --logger-summary-json=build/full-mutation.json
```

The extra `--with-uncovered` flag includes mutants on lines where no test ran. It answers a different question from the default CI mutation invocation. Numerical values below come from the PHPUnit line report and the Infection JSON summaries, not the rounded console display.

## Results

| Measure | Baseline | Candidate |
| --- | ---: | ---: |
| Tests | 299 | 307 |
| Assertions | 2,831 | 2,945 |
| Overall line coverage | 70.00% | 84.94% |
| Generated mutants | 3,322 | 3,322 |
| Killed by PHPUnit | 2,026 | 2,116 |
| Uncovered mutants | 765 | 603 |
| Escaped covered mutants | 467 | 542 |
| Syntax errors | 64 | 60 |
| Timeouts | 0 | 1 |
| MSI (all generated mutants) | 62.91% | 65.53% |
| Covered Code MSI | 81.74% | 80.07% |
| Full mutation gate (80% MSI and 80% Covered Code MSI) | Failed | Failed |

The candidate moves more mutants into the covered set but does not kill all of those newly covered mutants, so Covered Code MSI decreases while overall MSI rises. Syntax-error and timeout classifications are recorded separately; they are not credited as proof of meaningful assertions. Neither result warrants declaring the full mutation gate green.

The new tests drive real commands through the console. They check non-writing preview, byte-for-byte agreement between preview and written files, conflict without force, replacement with explicit force, and complete resource generation. No production code or configuration was changed.

## Remaining work

The largest uncovered buckets in this run include `ProjectGit` (99), `OrdersProfile` (82), and `ProjectInspection` (49). Tackle those with behavioral tests first, then address the surviving branches in scaffolding and rerun the complete campaign. Do not raise the displayed score by removing untested source, narrowing mutators, or treating an equivalent mutant as killed.

Separately, the [experimental ARFA evidence crosswalk](https://github.com/KaririCode-PHP/specification/blob/50d3c269cb7a45af23700069e3b18db18f64198e/arfa/experimental-evidence-crosswalk.md) separates the 19 catalog entries from the CLI's actual evidence. It is not a replacement for execution or independent attestation.

## Boundary-test follow-up

A subsequent test-only revision exercises the first local Git commit and the
no-identity path; checks that only listed shareable files are committed;
reviews the pinned orders lock and rejects byte drift even when its dependency
diagnostics are empty; and checks router filtering and declared inspection.
The declared-inspection test proves adapter presence without executing it.
It does not exercise the effective-mode boot path.

The same full-source campaign was repeated with six workers. The number of
generated mutants, syntax errors and timeouts was unchanged from the scaffold
candidate. Counts below therefore describe this exact observed run, not an
assumption that timing-dependent classifications are stable.

| Measure | Scaffold candidate | Boundary-test follow-up |
| --- | ---: | ---: |
| Tests | 307 | 313 |
| Assertions | 2,945 | 2,977 |
| Overall line coverage | 84.94% | 89.52% |
| Generated mutants | 3,322 | 3,322 |
| Killed by PHPUnit | 2,116 | 2,300 |
| Uncovered mutants | 603 | 394 |
| Escaped covered mutants | 542 | 567 |
| Syntax errors | 60 | 60 |
| Timeouts | 1 | 1 |
| MSI (all generated mutants) | 65.53% | 71.07% |
| Covered Code MSI | 80.07% | 80.64% |
| Full mutation gate | Failed | Failed |

The new tests moved 209 mutants into the exercised set and increased
PHPUnit kills by 184. The biggest remaining uncovered buckets are
`ProjectInspection` (49), `FieldType` (39) and `GeneratorTarget` (34).
The biggest tested-but-escaping buckets are `FlowGenerator` (93),
`ProjectGenerator` (40) and `MakeResourceCommand` (34). They call for stronger
behavioral assertions, not just more covered lines. The 80% overall MSI limit
is unchanged.

## Flow generator follow-up

The generated Flow example declared a six-character password valid, although
the inferred Length validator requires eight. The locked DPO integration
reproduces rejection of that particular field before the fix and runs the
actual generated sample through the real sanitizer and validator after it.
The Flow unit suite checks the typed good and bad fixtures, both edge payloads,
and registration of only the selected edge with the documented route.

For a diagnostic run, append `--filter=src/Core/Generator/FlowGenerator.php`
to the full mutation invocation above and use two workers. The baseline
Flow sources and tests are those from `4c445b6`. With the same 262 mutants,
the fixture correction and added tests changed the results as follows:

| Measure | Before | After |
| --- | ---: | ---: |
| Killed by PHPUnit | 113 | 169 |
| Escaped covered mutants | 93 | 37 |
| Syntax errors | 56 | 56 |
| Uncovered mutants | 0 | 0 |
| MSI and Covered Code MSI (Flow only) | 64.50% | 85.88% |

No syntax error is credited here as additional behavioral evidence. The extra
56 PHPUnit kills come from tests, and this focused score is not the repository MSI.

## Project, resource and package scaffolding

This follow-up compared three files under the same Infection invocation
(`--with-uncovered --only-covering-test-cases --threads=3`), selecting
`ProjectGenerator.php`, `MakeResourceCommand.php` and `AddPackageCommand.php`
together. The starting revision was `47a70af`. The published `f273c45`
ProjectGenerator tests eliminated eight additional mutants with the same
211-mutant universe. The next change adds regression tests and fixes two
production defects:

- A resource generated to an absolute directory inside the project used the
  default storage depth instead of its actual location. The test executes
  the generated store for relative and absolute output paths and verifies
  that the persisted row stays in the project data directory.
- Adding a package applied recipe files before reading the existing
  `kariricode.lock`. An invalid lock now aborts before Composer or recipe
  writes. Tests also exercise a package without a recipe and authorized
  replacement with `--force`.

| Measure | `47a70af` | `f273c45` | Resource and package follow-up |
| --- | ---: | ---: | ---: |
| Mutants in the three-file selection | 211 | 211 | 224 |
| Killed by PHPUnit | 99 | 107 | 150 |
| Escaped: ProjectGenerator | 40 | 32 | 32 |
| Escaped: MakeResourceCommand | 34 | 34 | 28 |
| Escaped: AddPackageCommand | 31 | 31 | 6 |
| Uncovered | 3 | 3 | 4 |
| MSI (three-file selection only) | 48.82% | 52.61% | 68.75% |

Infection reported four syntax errors and no timeouts in each focused run.
The source changes also changed the mutation universe, so the last column is
not a one-to-one comparison of mutant IDs.

The full local campaign on PHP 8.4.27 (DevKit 1.9.1, Infection 0.35.5)
measured **73.18% MSI / 83.03% Covered Code MSI** at `f273c45` and
**74.15% MSI / 84.09% Covered Code MSI** after the fixes. PHPUnit kills
rose from 2,367 to 2,408; the generated universe rose from 3,322 to 3,335.
Uncovered mutants stayed at 394 and escaped covered mutants fell from 497
to 468. Syntax errors stayed at 64; the baseline reported no timeout
and the follow-up reported one. The baseline used three workers and the
follow-up used four. This is not a runtime benchmark.

The follow-up passed 323 tests and 3,056 assertions, with 89.55% line
coverage. The unchanged 80% global mutation requirement is still not met.

## Staged installation and preset recipes

The test-only follow-up starts at `e8b4293`. A successful API fixture applies
both package-owned recipes and checks the actual files, installed versions,
recorded digests, and reported paths. Separate cases check the Minimal no-op,
the missing-version boundary and the file-only recipe contract. The staged
installer checks that an empty scaffold fails publication, releases its
reservation and does not invoke Composer. Production files and the mutation
configuration are unchanged.

The same locked local toolchain ran `composer check`, `kcode test --coverage`,
`kcode spec:check` and `kcode perf:audit`. The specification check is a technical
gate, not independent ARFA or ASVS attestation.

| Measure | Baseline | Follow-up |
| --- | ---: | ---: |
| Tests / assertions | 323 / 3,056 | 330 / 3,058 |
| Line coverage | 89.55% | 89.92% |
| Total mutants | 3,335 | 3,335 |
| Killed by PHPUnit | 2,408 | 2,447 |
| Escaped covered mutants | 468 | 439 |
| Uncovered mutants | 394 | 384 |
| Syntax errors / timeouts | 64 / 1 | 64 / 1 |
| Full MSI | 74.15% | 75.32% |
| Covered Code MSI | 84.09% | 85.12% |
| Full mutation gate | Failed | Failed |

The full `--with-uncovered` report shows 26 → 25 escaped mutants for
`ProjectInstaller` and 23 → 1 for `PresetRecipes`. The CLI still does not meet
the 80% full MSI floor. The next test pass should target uncovered public
inspection and generation contracts as well as the remaining installer cases.

The official API generation script (`php integration/generation/verify.php
--preset=api`) exited zero locally: 27 files matched its snapshots, its DevKit
quality run passed (18 tests, 107 assertions), and its separate 73-mutant
campaign reached 87.67% MSI and 92.75% Covered Code MSI.

## Project inspection and generator targets

The test-only follow-up starts at `bc1278b`. It dispatches both inspection
ports against a local fixture, exercises the real CLI JSON result, and checks
that missing, malformed, noisy or unsupported adapters do not write data to
stdout. It also checks the public label and default relative path of each of
the 16 generator targets.

The negative CLI cases capture the child process's stderr and assert on it:
Infection 0.35.5 stops its initial PHPUnit process on the first stderr output.
These subprocess checks prove the CLI responses but do not contribute
line coverage from the child. Neither production nor mutation configuration
changed.

| Measure | Baseline | Follow-up |
| --- | ---: | ---: |
| Tests / assertions | 330 / 3,058 | 336 / 3,115 |
| Line coverage | 89.92% | 91.91% |
| Generated mutants | 3,335 | 3,335 |
| Killed by PHPUnit | 2,447 | 2,507 |
| Escaped covered | 439 | 442 |
| Uncovered | 384 | 321 |
| Syntax errors / timeouts | 64 / 1 | 64 / 1 |
| Full MSI | 75.32% | 77.12% |
| Covered Code MSI | 85.12% | 85.34% |

The full campaign had 34 fewer uncovered mutants in `GeneratorTarget` and 29
fewer in `ProjectInspection`. The three additional covered escapes reflect
newly exercised inspection code; they are not test kills. The same 80% floor
remains unmet. Local `composer check`, coverage execution, Specification Check
and the static performance audit passed.

## Field types, generated security files and inspector contracts

The follow-up starts at `49c6bc4`, which removed an accidentally committed
test emitted by an earlier mutation run. The Linux PHPStan failure was
reproduced locally (16 errors); removing only the orphan fixture restored the
normal gate, with no suppressions or exclusions.

The new tests verify type alias coercion, default field properties, dispatch
options, the separation of API dependencies from its applied recipes, the
exact bytes and paths of the generated security bundle, and the difference
between an empty container graph and a missing adapter. An intermediate
campaign covering only the field and security bundle contracts reached 79.52%
full MSI. The final confirmation uses the complete mutator configuration,
with uncovered source included and no pre-existing generated fixture.

| Measure | Inspection batch | Final local candidate |
| --- | ---: | ---: |
| Tests / assertions | 336 / 3,115 | 343 / 3,299 |
| Line coverage | 91.91% | 94.66% |
| Generated mutants | 3,335 | 3,335 |
| Killed by PHPUnit | 2,507 | 2,615 |
| Escaped covered | 442 | 446 |
| Uncovered | 321 | 209 |
| Syntax errors | 64 | 64 |
| Timeouts | 1 | 1 |
| Full MSI | 77.12% | 80.36% |
| Covered Code MSI | 85.34% | 85.73% |

The full local mutation gate passed; syntax errors and timeouts remain
separate from PHPUnit kills. Full MSI uses Infection’s own accounting.
The candidate also passed `composer check`, coverage execution,
Specification Check, the static performance audit and the documented example.
The CycloneDX SBOM contains 117 components and no unresolved requirements.
