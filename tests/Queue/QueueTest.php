<?php

namespace BrainShahriar\LlmGateway\Tests\Queue;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Events\LlmJobFailed;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\Jobs\GenerateLlmResponse;
use BrainShahriar\LlmGateway\LlmManager;
use BrainShahriar\LlmGateway\Tests\Fixtures\RecordingHandler;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Queue\Middleware\ThrottlesExceptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;

class QueueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecordingHandler::$calls = [];
    }

    #[Test]
    public function queue_dispatches_the_job_with_the_request_handler_and_queue_name(): void
    {
        Queue::fake();

        Llm::raw('Summarise ticket 5')->using('gemini')->onQueue('llm')->queue(RecordingHandler::class, ['ticketId' => 5]);

        Queue::assertPushedOn('llm', GenerateLlmResponse::class, fn (GenerateLlmResponse $job) => $job->request->messages[0]->content === 'Summarise ticket 5'
            && $job->provider === 'gemini'
            && $job->handlerClass === RecordingHandler::class
            && $job->handlerArgs === ['ticketId' => 5]);
    }

    #[Test]
    public function the_configured_connection_and_queue_are_used_by_default(): void
    {
        config(['llm.queue.connection' => 'redis', 'llm.queue.name' => 'ai']);
        Queue::fake();

        Llm::raw('x')->queue(RecordingHandler::class);

        Queue::assertPushed(GenerateLlmResponse::class, fn (GenerateLlmResponse $job) => $job->connection === 'redis' && $job->queue === 'ai');
    }

    #[Test]
    public function a_closure_or_non_invokable_handler_is_rejected_at_dispatch_time(): void
    {
        Queue::fake();

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('must be an invokable class');

        Llm::raw('x')->queue(\stdClass::class);
    }

    #[Test]
    public function the_job_calls_the_handler_with_the_response(): void
    {
        Llm::fake(['Here is the summary.']);

        $job = new GenerateLlmResponse(new LlmRequest([Message::user('x')]), null, RecordingHandler::class, ['ticketId' => 9]);
        $job->handle($this->app->make(LlmManager::class));

        $this->assertSame([['ticketId' => 9, 'content' => 'Here is the summary.']], RecordingHandler::$calls);
    }

    #[Test]
    public function on_the_sync_queue_the_whole_round_trip_works(): void
    {
        config(['queue.default' => 'sync']);
        Llm::fake(['done']);

        Llm::raw('x')->queue(RecordingHandler::class, ['ticketId' => 3]);

        $this->assertSame([['ticketId' => 3, 'content' => 'done']], RecordingHandler::$calls);
    }

    #[Test]
    public function a_permanent_error_fails_the_job_and_fires_the_event(): void
    {
        config(['queue.default' => 'sync']);
        Event::fake([LlmJobFailed::class]);
        Llm::fake([new ProviderException('Invalid request', 400)]);

        Llm::raw('x')->queue(RecordingHandler::class);

        $this->assertSame([], RecordingHandler::$calls);
        Event::assertDispatched(LlmJobFailed::class, fn (LlmJobFailed $event) => $event->exception->getMessage() === 'Invalid request');
    }

    #[Test]
    public function failed_fires_the_job_failed_event(): void
    {
        Event::fake([LlmJobFailed::class]);
        $job = new GenerateLlmResponse(new LlmRequest([Message::user('x')]), 'openai', RecordingHandler::class);

        $job->failed(new ProviderException('down', 503));

        Event::assertDispatched(LlmJobFailed::class, fn (LlmJobFailed $event) => $event->provider === 'openai');
    }

    #[Test]
    public function the_job_uses_a_deadline_and_throttles_exceptions(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $job = new GenerateLlmResponse(new LlmRequest([Message::user('x')]), null, RecordingHandler::class);

        $this->assertEquals(Carbon::parse('2026-12-10 12:10:00'), $job->retryUntil());
        $this->assertInstanceOf(ThrottlesExceptions::class, $job->middleware()[0]);
        $this->assertTrue(GenerateLlmResponse::worthRetrying(new ProviderException('down', 503)));
        $this->assertFalse(GenerateLlmResponse::worthRetrying(new ProviderException('bad', 400)));
    }
}
