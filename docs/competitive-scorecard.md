# Project Creation — Competitive Scorecard

Baseline: KaririCode CLI 5.2.0 at `149a321695e2e90d5c841f68fc3ab175ef4f3476`.
The competitor column identifies a documented reference, not a ranking or a
head-to-head test. A capability marked **pending** has not been demonstrated
by this repository's CI. A baseline check is not proof of the final target.

| # | Capability | Reference | kcli 5.2.0 | Target and required proof |
|---|---|---|---|---|
| 1 | Profiles | [Laravel][laravel], [AdonisJS][adonis] | One scaffold with a Subscribe flow | **Pending:** four composed presets; generation matrix |
| 2 | Third-party kits | [Laravel][laravel], [AdonisJS][adonis], [Next.js][next] | No kit resolver | **Pending:** Composer and Git fixtures; scripts denied by default |
| 3 | Questions, flags, preferences | [Next.js][next], [Angular][angular-new] | Directory, `--dry-run`, `--force`; no wizard or preferences | **Pending:** TTY, CI, saved settings, and explicit override tests |
| 4 | Dependency installation and Git | [Rails][rails], [NestJS][nest], [Next.js][next] | Manually installs with Composer; no Git initialization | **Pending:** both run independently and can be disabled |
| 5 | Preview without writing | [NestJS][nest], [.NET][dotnet-new] | `new --dry-run` exists; not a universal write-command contract | **Partial:** baseline no-write check; parsed JSON and all write paths pending |
| 6 | Overwrite and atomicity | [NestJS][nest], [.NET][dotnet-new] | Preflight for colliding generated paths; not protection for all nonempty directories or publication as a unit | **Pending:** unrelated files, failure recovery, concurrent publishing and Windows tests |
| 7 | Generated CI | [Rails][rails], [Laravel][laravel] | CLI has CI; generated project does not | **Pending:** generated workflow validates and passes in Examples |
| 8 | Docker and deployment | [Rails][rails] | Generated project has neither | **Pending:** non-root images, published health endpoint and a documented deployment path |
| 9 | Agent tooling | [Next.js][next], [Phoenix][phoenix], [Angular][angular-new] | No generated agent guidance or project MCP | **Pending:** versioned describe schema, allowlisted protocol tests and non-mutating tools |
| 10 | Recipe updates | [Symfony Flex][flex] | Add/remove lock stores hashes; no update or pristine base | **Pending:** clean, edited-disjoint, conflict and recovery tests. Three-way merge alone is not proof of superiority |
| 11 | Upgrade/codemods | [Angular][angular-update] | Visitors and AST inspection, no upgrade orchestrator | **Pending:** real API transformation, semantics/failure checks and zero-write preview |
| 12 | Strict analysis from generation | No comparable published guarantee established | Generated PHPUnit tests; no committed PHPStan max or Psalm 1 config | **Pending:** four DevKit tools actually pass at strict levels without fixes injected by CI |
| 13 | Long-running workers | [Spiral][spiral], [Phoenix][phoenix] | No generated worker profile | **Pending:** runtime/container matrix, lifecycle and ORM reset/quarantine checks |
| 14 | Commands to HTTP | [NestJS][nest], [Symfony][symfony] | Three, excluding directory changes and observation | **Partial:** baseline HTTP smoke; two-command flow and equivalent competitor measurements pending |
| 15 | Environment diagnostics | [Laravel Sail][sail] documents environment prerequisites; no direct comparator claimed | No `doctor` command | **Pending:** actionable missing-PHP/extension/Composer/Git/Docker tests |

[laravel]: https://laravel.com/docs/13.x/starter-kits
[adonis]: https://docs.adonisjs.com/installation
[next]: https://nextjs.org/docs/app/api-reference/cli/create-next-app
[angular-new]: https://angular.dev/cli/new
[angular-update]: https://angular.dev/cli/update
[rails]: https://guides.rubyonrails.org/getting_started.html
[nest]: https://docs.nestjs.com/cli/usages
[dotnet-new]: https://learn.microsoft.com/dotnet/core/tools/dotnet-new
[phoenix]: https://hexdocs.pm/phx_new/Mix.Tasks.Phx.New.html
[flex]: https://symfony.com/blog/fast-smart-flex-recipe-upgrades-with-recipes-update
[symfony]: https://symfony.com/doc/current/setup.html
[spiral]: https://spiral.dev/docs/start-installation
[sail]: https://laravel.com/docs/13.x/sail

## Measurement boundary

- **First HTTP response:** `kcli new app`, `composer install`,
  `composer serve`. The HTTP probe observes the running app and is not
  a setup command. Do not claim that Laravel always needs a separate frontend
  build: it depends on the kit and what the installer already built.
- **First passing test:** `kcli new app`, `composer install`,
  `composer test`. The PHP development server is not needed.
- **Generated files:** count actual files before Composer and DevKit touch the
  tree, including dotfiles and placeholders. The 5.2.0 sample has **18 files**.
- **Generation latency:** warm up twice, measure 21 fresh directories using
  monotonic wall time around the CLI subprocess, and publish the raw samples
  and median/p95 in the CI log. Includes PHP startup and filesystem writes;
  excludes install, tests, HTTP, and cleanup. Diagnostics, not a timing gate.
- **Quality:** generated PHPUnit, the default DevKit lane and strict static
  analysis are distinct claims. A zero exit from `kcode quality` alone does
  not count if any tool is skipped or if the generated config is not strict.
  Test the scaffold without silent suppressions or template rewrites in CI.

See the [generation matrix](../.github/workflows/generation-matrix.yml) and
[ADR-019](adr/ADR-019-composable-project-generation.md).

### Phase 0 local observations

On Debian 13 x86-64, PHP 8.4.28 and Composer 2.11.4, the 21-run
generation-only sample had a **24.72 ms median** and **32.81 ms p95**.
These are machine-local reference values, not a product SLA or a
comparison with other CLIs. The generated app passed **6 tests / 14
assertions** and returned HTTP 200 for `GET /health` and
`POST /subscriptions` through `composer serve`.

DevKit 1.9.0 ran all four tools successfully at the current default
PHPStan 9 and Psalm 3 levels. A separate diagnostic with PHPStan max
(2.4.0) passed on the analyzed source; Psalm 1 (6.21.5) reported
`MixedAssignment` in the generated HTTP adapter at
`json_decode()`. The candidate has not silently reduced the strict
gate to the default levels: strict generation remains open.

Reproduce from the CLI package root on Linux with PHP, Composer, DevKit
1.9.0, `curl`, and free loopback port 8000:

```bash
composer install --no-interaction --no-scripts --no-plugins
php integration/generation/verify.php
php integration/generation/verify.php --measure
```

Only use `--update-snapshot` for an intentional scaffold change. Review all
path and digest changes in the PR together with the generator diff.
