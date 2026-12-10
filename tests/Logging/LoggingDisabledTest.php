<?php

namespace BrainShahriar\LlmGateway\Tests\Logging;

use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\Models\LlmLog;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

class LoggingDisabledTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function no_rows_are_written_when_logging_is_disabled(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('ok'))]);

        Llm::raw('x')->generate();

        $this->assertSame(0, LlmLog::query()->count());
    }
}
