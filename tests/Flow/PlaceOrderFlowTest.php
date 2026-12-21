<?php

declare(strict_types=1);

namespace App\Tests\Flow;

use App\Flow\PlaceOrder\PlaceOrderFlowProvider;
use App\Flow\PlaceOrder\PlaceOrderInput;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PlaceOrderFlowTest extends TestCase
{
    #[Test]
    public function acceptsAValidPayload(): void
    {
        $result = PlaceOrderFlowProvider::standalone()->run(['sku' => 'text']);

        self::assertFalse($result->isRejected());
        self::assertInstanceOf(PlaceOrderInput::class, $result->run?->state->data);
    }

    #[Test]
    public function rejectsEachFieldWhoseWireTypeIsWrong(): void
    {
        $result = PlaceOrderFlowProvider::standalone()->run(['sku' => []]);

        self::assertTrue($result->isRejected());
        self::assertSame(['sku'], array_map(static fn(\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->field, $result->errors));
    }
}
