# ADR-023 — Initialize Git in the Staging Directory

**Status:** Accepted (5.3.0)
**Date:** 2026-12-19

## Context

An initial commit makes the generated project easy to inspect and compare.
A 5.x generation-only invocation must not start using Git implicitly.

## Decision

`kcli new NAME --git` initializes an independent repository in staging, with
a fixed initial branch and commit message. It can run with or without Composer.
`--no-git` keeps the 5.x default; Git flags never act during dry-run.

Before committing, read the configured `user.name` and `user.email`. If either
is absent or blank, publish the app with an initialized repository but no
commit. Do not set identity, change global configuration, sign or push.
Known generated files and the Composer lock are the only candidates for Git's
index. Ignore local environment files and never take them from arbitrary files
staged by a preceding step.

Invoke Git with argument vectors. Do not inherit repository redirection variables
or implicit Git command configuration from an enclosing process. Do not load
Git templates, run hooks or use global/system attributes during initialization.
An unexpected Git failure aborts publication; missing author identity is not a failure.

## Consequences

- The application remains usable on workstations without Git unless the caller
  opts in. Templates and hooks can be added manually after creation.
- Automatic first commits are deliberately unsigned. Teams may sign a
  subsequent commit using their own policy.
- The conservative staging contract and documented rename boundary of
  ADR-022 also apply to Git-only generation.

## Alternatives Considered

- **Always initialize and commit:** silently changes 5.x behavior.
- **Stage everything with `git add .`:** tied to ignore configuration and
  can collect incidental files from setup steps.
- **Invent an author identity:** produces misleading attribution.

## References

- [ADR-019 — Composed project generation](ADR-019-composable-project-generation.md).
- [ADR-022 — Publish after installation](ADR-022-publish-after-composer-install.md).
- [Git init](https://git-scm.com/docs/git-init).
