<?php

namespace BrainShahriar\LlmGateway\Tests\Dashboard;

use BrainShahriar\LlmGateway\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

class DashboardDisabledTest extends TestCase
{
    #[Test]
    public function the_route_does_not_exist_by_default(): void
    {
        $this->get('/llm')->assertNotFound();
    }
}
