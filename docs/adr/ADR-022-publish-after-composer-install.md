# ADR-022 — Publish Only After Opt-In Installation Succeeds

**Status:** Accepted (5.3.0)
**Date:** 2026-12-19

## Context

The generation-only command has a stable 5.x contract. Running Composer by
default would add network activity and failure modes. Running it in the
final destination also exposes a partially installed application.

## Decision

Introduce `kcli new NAME --install` for a new direct child of the current
directory. Require a portable name, reject an existing directory or link,
and refuse `--force` in this mode. Acquire a sibling directory claim to
serialize cooperating invocations of staged creation. Generate under the
claim, run Composer with scripts and plugins disabled, require a readable
autoload file, recheck the destination, then rename the staged directory on
the same filesystem. An unsuccessful install does not publish a project.

The default is generation-only; `--no-install` expresses that choice.
Dry-run previews source without a claim, writes, processes, or network.
Git initialization, recipe profiles and the future default are separate
changes.

## Consequences

- The generated starter reaches HTTP with `kcli new NAME --install` and
  `kcli serve`, excluding the directory change. The matrix runs both.
- Rename publishes the complete tree in one operation. PHP does not expose
  a portable rename-with-no-replace flag for directories. The claim guards
  cooperating staged writers; choose a trusted parent. A non-cooperating
  writer with access to the parent can race the last check, particularly
  for empty directories on POSIX. This is not the final scorecard claim
  for hostile directory publication or power-loss durability.
- A killed process may leave a claim. The CLI never removes claims belonging
  to another invocation. Inspect and remove a residual claim only after
  verifying that its owner has stopped.

## Alternatives Considered

- **Install directly in the destination:** risks leaving a partial app.
- **Replace an existing directory with a staged copy:** cannot safely
  preserve all unmanaged content or an existing Git working tree.
- **Require platform-specific native helpers:** right to consider for a
  stronger no-replace guarantee, not required for the opt-in trusted path.

## References

- [ADR-019 — Composed project generation](ADR-019-composable-project-generation.md).
- [Composer install](https://getcomposer.org/doc/03-cli.md#install-i).
- [PHP rename](https://www.php.net/manual/en/function.rename.php).
