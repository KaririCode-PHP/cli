# QD-V4110-COMPLIANCE: kariricode/cli

Quality record of version 5.7.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-29 on revision [`dd7172cd5`](https://github.com/KaririCode-PHP/cli/commit/dd7172cd50e190cd63579d66444eb3874921222c),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 156 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 433 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 106 files, 0 findings, 0 accepted | pass |
| Instruction counts | `kcode perf:cachegrind` | required on the request path or with a stated performance number (§13.4) | none declared: the README states no performance number, and a developer or a build runs the command line, not a request (E-078) | not applicable |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 424 tests, 3,807 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 94.94% (3,150 of 3,318), domain 96.47% (2,761 of 2,862); branches: 93.54% (2,188 of 2,339), domain 94.65% (1,734 of 1,832); counted on a copy of `src/` in which the 168 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 86%, 3,827 mutants, 506 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 25 tests, 1,809 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 130 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 82 run, 0 illustrative | pass |

## Reproduction

[CI run 52519805191](https://github.com/KaririCode-PHP/cli/actions/runs/52519805191) ran every check above except coverage,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.

## Not automated

An independent reviewer decided these gates on 2026-12-29, on revision
`dd7172cd50e190cd63579d66444eb3874921222c`. The reviewer is an AI agent (Claude) that wrote
one of the changes, the correction of what `kcli add` and `kcli remove` put back when a step fails
(commit `dd7172cd5`; the coordinating agent read it line by line before it went in), and the wording of
the corrections it asked for, and none of the others. Another such agent had reviewed the library in
depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | This review read the 5.7.0 section of the changelog as a user of 5.6.0 would, and every change of the README, SPEC-001 and SECURITY.md since the earlier review, whose result stands for the rest, and compared them with the code. It followed the update with Composer in applications that kcli 5.1 to 5.6 had created, and had the steps corrected: such an application has to allow version 5 of the validator first, or Composer keeps 5.6.0 and reports no error. It also had the README name the versions that the code of make:flow really needs, the five commands that some field names break, and what an undo does not put back. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect is known at this commit. When kcli add or kcli remove fails, the files come back with their content, mode, owner and group, as far as the system allows it, and a file is named when its content could not be put back or when its group may no longer read it. This was tried as root, as two people who share a project, as someone outside the group of the files, on a full disk and on a mounted file. The 31 recipes in 588 released versions of the KaririCode packages are accepted as in 5.6.0. Every version that a new application requires exists, and applications that kcli 5.1 to 5.6 created with the minimal preset answer over HTTP and on the console as before once they are updated. No class, code or message of an exception changed since 5.6.0. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 1 are the same in composer.json, the README and SPEC-001, and SECURITY.md describes the scope of the ASVS level. This review compared the threat table of SECURITY.md with what each command runs, the new deadlines for corrections with Specification 24.6, and the statements on the supply chain with the workflows, which pin every action by its commit and check the version, the SHA-256, the signed tag and the commit of DevKit. The tests of the refusals pass. For the rows of the ASVS scope that did not change, the earlier review stands. |

The decision covers the commits after that revision as well: they add 14 corrections of documents in the reviewer's own words and this record,
and change nothing else.

This review ran on Linux with PHP 8.4.21 and without a network: Composer resolved the packages from their release tags, not from Packagist. It did not repeat the full test suite, the static analysis of the whole library or mutation testing, which run in CI together with the tests on Windows and the creation of both presets. When a change of packages fails, an empty directory, the mode of a directory that is made again and a deleted symbolic link are not put back; 5.6.0 did the same, and the README names it. Six follow-up points are kept in a public issue; one of them comes with this version, the reason of the system that is lost when a write fails.
