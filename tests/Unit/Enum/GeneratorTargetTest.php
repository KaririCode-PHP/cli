<?php

declare(strict_types=1);

namespace KaririCode\Cli\Tests\Unit\Enum;

use KaririCode\Cli\Enum\GeneratorTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(GeneratorTarget::class)]
final class GeneratorTargetTest extends TestCase
{
    #[Test]
    public function publishesStableLabelsAndDefaultRelativeDirectories(): void
    {
        $contracts = [
            'Dpo'         => ['DPO', 'DataObject'],
            'Command'     => ['Command', 'Command'],
            'ValueObject' => ['ValueObject', 'ValueObject'],
            'Entity'      => ['Entity', 'Domain/Entity'],
            'Service'     => ['Service', 'Service'],
            'Repository'  => ['Repository', 'Repository'],
            'Middleware'  => ['Middleware', 'Middleware'],
            'Event'       => ['Event', 'Event'],
            'Listener'    => ['Listener', 'Listener'],
            'Validator'   => ['Validator', 'Validator'],
            'Sanitizer'   => ['Sanitizer', 'Sanitizer'],
            'Transformer' => ['Transformer', 'Transformer'],
            'Grammar'     => ['Grammar', 'Parser/Grammar'],
            'Visitor'     => ['Visitor', 'Parser/Visitor'],
            'Flow'        => ['Flow', 'Flow'],
            'Resource'    => ['Resource', 'Resource'],
        ];

        $observed = [];
        foreach (GeneratorTarget::cases() as $target) {
            $observed[$target->name] = [$target->label(), $target->defaultSubDirectory()];
        }

        self::assertEqualsCanonicalizing(array_keys($contracts), array_keys($observed));
        foreach ($contracts as $name => $contract) {
            self::assertSame($contract, $observed[$name], $name);
        }
    }
}
