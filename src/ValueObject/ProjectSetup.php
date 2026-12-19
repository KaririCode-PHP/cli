<?php

declare(strict_types=1);

namespace KaririCode\Cli\ValueObject;

use KaririCode\Cli\Enum\ProjectPreset;

/**
 * Selects opt-in steps executed before a new project is published.
 *
 * Preconditions: contradictory switches were rejected at the command boundary.
 * Thread-safety: immutable values, independent of the working directory.
 * Side effects: none.
 * Example:
 *     $setup = new ProjectSetup(composer: false, git: true);
 *
 * References: ADR-019, ADR-022, ADR-023.
 * @see https://git-scm.com/docs/git-init
 * @internal
 */
final readonly class ProjectSetup
{
    public function __construct(public bool $composer, public bool $git, public ProjectPreset $preset = ProjectPreset::Minimal) {}

    public function staged(): bool
    {
        return $this->composer || $this->git;
    }
}
