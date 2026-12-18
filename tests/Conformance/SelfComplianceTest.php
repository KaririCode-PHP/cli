<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Conformance;

use KaririCode\Cli\Core\Inspector\ArfaComplianceInspector;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Dogfooding: the component that enforces ARFA 1.3 / Spec V4.3.3 must pass
 * its own check. Uses whichever engine is available — AST when
 * kariricode/parser is installed, the regex fallback otherwise.
 */
#[CoversNothing]
final class SelfComplianceTest extends TestCase
{
    /**
     * Findings the source keeps on purpose, each with its reason. CliCode is
     * a backed enum because kariricode/exception's ErrorCode reads each code
     * from ->value: the number the registry of codes assigns (E-003).
     */
    private const array ACCEPTED = ['V03 Exception/CliCode.php'];

    #[Test]
    public function ownSourceTreeHasNoViolations(): void
    {
        $result = (new ArfaComplianceInspector(dirname(__DIR__, 2) . '/src'))->inspect();
        $found  = array_map(static fn(array $row): string => $row['code'] . ' ' . $row['file'], $result->rows);

        self::assertArrayNotHasKey('error', $result->summary);
        self::assertSame(self::ACCEPTED, array_values(array_intersect($found, self::ACCEPTED)), 'an accepted finding no longer occurs: drop it');
        self::assertSame([], array_values(array_diff($found, self::ACCEPTED)), print_r($result->rows, true));
    }
}
