<?php

namespace BrainShahriar\LlmGateway\Tests\Logging;

use BrainShahriar\LlmGateway\Data\TokenUsage;
use BrainShahriar\LlmGateway\Support\CostCalculator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CostCalculatorTest extends TestCase
{
    private function calculator(): CostCalculator
    {
        return new CostCalculator([
            'model-a' => ['input' => 2.5, 'output' => 10.0],
            'model-a-mini' => ['input' => 0.5, 'output' => 1.0],
            'broken' => ['input' => 'free'],
        ]);
    }

    #[Test]
    public function it_prices_per_million_tokens(): void
    {
        $this->assertSame(0.0075, $this->calculator()->calculate('model-a', new TokenUsage(1000, 500)));
    }

    #[Test]
    public function a_dated_snapshot_uses_the_longest_matching_name(): void
    {
        $this->assertSame(['input' => 0.5, 'output' => 1.0], $this->calculator()->priceFor('model-a-mini-2026-01-15'));
        $this->assertSame(['input' => 2.5, 'output' => 10.0], $this->calculator()->priceFor('model-a-2026-01-15'));
    }

    #[Test]
    public function unknown_or_malformed_prices_give_null_never_zero(): void
    {
        $this->assertNull($this->calculator()->calculate('model-b', new TokenUsage(1000, 500)));
        $this->assertNull($this->calculator()->calculate('model-ab', new TokenUsage(1000, 500)));
        $this->assertNull($this->calculator()->calculate('broken', new TokenUsage(1000, 500)));
    }
}
