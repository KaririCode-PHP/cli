# ADR-019 — Compose Projects and Verify the Generated Tree

**Status:** Proposed; implemented in part. ADR-022, ADR-023 and ADR-024 (5.3.0) cover the staged publication, the Git step and the API preset, and an amendment of ADR-016 the refusal of links. The project plan, the refusal of a directory that is not empty, saved preferences and the web and worker presets are not implemented
**Date:** 2026-12-19

## Context

ADR-016 establishes a working HTTP and console application. ADR-017 establishes
package-owned recipes. Neither defines a full-project installation transaction.
The current single scaffold contains a Subscribe tutorial; it is the baseline
named `minimal` in CI, not an existing public `--preset` flag.

## Decision

**One skeleton, composed before any write.** A preset is an ordered selection of
recipes plus a documented runtime and entry points, not another complete template
tree. Start with the existing HTTP and console skeleton. The API preset should
compose Rest API and OpenAPI; ORM is selected explicitly by database choice. The
web preset is server-rendered PHP using the existing HTTP stack, not a JavaScript
starter and not a reason to introduce a view package. Add authentication choices
only after the owning packages ship and test their recipes. Do not expose the
worker preset until it can boot and stop cleanly.

**Separate resolve, preview, apply, and verify.** The plan carries template origin,
relative path, action, and required executables. Resolve all path and ownership
conflicts first; reject symlinks in the destination path and reject escapes and
reserved Windows names. Preview the plan, with no writes, subprocesses, preference
updates, or network. For inputs that would need external resolution, report that
the preview is incomplete rather than downloading content. Resolve paths again at
publication; tests must cover failure and concurrent destination creation. Do not
claim a cross-platform no-replace guarantee from plain rename alone.

**Publish a new application only after staging succeeds.** Use a private sibling
directory on the same filesystem. Install dependencies and initialize Git there,
with argument-vector subprocesses and scripts/plugins disabled by default. The
new destination is published by rename. Never delete an unrelated file to make
room. An existing nonempty directory is refused unless explicitly forced; the
design must not present a multi-file update or an existing Git worktree as an
atomic replacement. Until an existing-directory recovery protocol is proven,
reject unsupported forced cases rather than applying a partial write. An absent
Git identity skips the first commit with a remedy; it must not write global Git
configuration or add local secret files to the index.

**One contract for interactive and automated use.** Resolve explicit flags first,
then user-authorized saved preferences, then profile defaults. Non-TTY/CI and
`--no-interaction` never prompt or save preferences. `--yes` uses resolved
defaults. Keep saving preferences opt-in; reset is an explicit write, incompatible
with a zero-write preview. Persist only preset choices, never secrets. Use XDG on
Unix/macOS and AppData on Windows.

**No silent 5.x behavior change.** Installing packages or creating a Git
repository by default changes a previously generation-only invocation.
If made the default, ship it as 6.0.0 with migration examples for scripts that
used the old behavior. A 5.x release may only introduce it as explicit opt-in.
Keep `--no-install` and `--no-git` independently usable in 6.0.0. Phase 0
does not update Examples or publish a tag.

## Consequences

- An existing project can still use `kcli add`; the generator must not invoke that
  interactive entry point to apply each selected recipe. Reuse the recipe model
  and apply layers under one project plan.
- Future recipe updates need a retained pristine base. Today's recipe lock
  stores hashes, not original bytes. Do not attempt three-way merges of legacy
  entries without a verifiable base.
- A second server command is justified only when it starts the verified
  generated runtime. It is not a production deployment manager.
- The matrix checks a real generated tree before installation and uses the
  generated app for smoke tests, not the CLI package tests as a proxy.
- Phase 0 freezes the current output. The strict lane is a separate result until
  a clean scaffold actually passes the full gate at the required levels.

## Alternatives Considered

- **Clone a repository per preset:** cheaper to prototype, but duplicates boot,
  testing and upkeep and drifts from `make:flow`.
- **Mutate the live destination as recipes install:** cheaper on disk, but a
  failed Composer invocation can leave the project half-configured.
- **Copy competitor options wholesale:** maximizes feature count, not clarity.
  Every preset and flag must have a concrete application use case and proof.

## References

- [ADR-016 — Application skeleton](ADR-016-new-application.md).
- [ADR-017 — Package-owned recipes](ADR-017-recipes-add-and-remove.md).
- [Competitive scorecard and measurement boundary](../competitive-scorecard.md).
