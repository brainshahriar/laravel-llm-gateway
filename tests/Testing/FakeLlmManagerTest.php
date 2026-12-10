<?php

namespace BrainShahriar\LlmGateway\Tests\Testing;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Exceptions\RateLimitException;
use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\LlmManager;
use BrainShahriar\LlmGateway\Testing\FakeLlmManager;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;

class FakeLlmManagerTest extends TestCase
{
    #[Test]
    public function fake_swaps_the_manager_in_the_container(): void
    {
        $fake = Llm::fake();

        $this->assertInstanceOf(FakeLlmManager::class, $fake);
        $this->assertSame($fake, $this->app->make(LlmManager::class));
    }

    #[Test]
    public function queued_strings_come_back_in_order_then_a_default(): void
    {
        Llm::fake(['first', 'second']);

        $this->assertSame('first', Llm::raw('a')->generate()->content);
        $this->assertSame('second', Llm::raw('b')->generate()->content);
        $this->assertSame('fake-response', Llm::raw('c')->generate()->content);
    }

    #[Test]
    public function a_queued_exception_is_thrown_when_reached(): void
    {
        Llm::fake(['ok', new RateLimitException('Too many requests', 30)]);

        Llm::raw('a')->generate();

        $this->expectException(RateLimitException::class);

        Llm::raw('b')->generate();
    }

    #[Test]
    public function no_http_request_is_made(): void
    {
        Llm::fake(['ok']);

        Llm::raw('a')->generate();

        Http::assertNothingSent();
    }

    #[Test]
    public function it_streams_the_canned_content_in_word_sized_chunks(): void
    {
        Llm::fake(['Hello there world']);

        $this->assertSame(['Hello ', 'there ', 'world'], iterator_to_array(Llm::raw('x')->stream(), false));
    }

    #[Test]
    public function assert_sent_passes_for_a_matching_request(): void
    {
        Llm::fake();

        Llm::raw('Where is my refund?')->using('gemini')->generate();

        Llm::assertSent(fn (LlmRequest $request, string $provider) => $provider === 'gemini'
            && $request->messages[0]->content === 'Where is my refund?');
        Llm::assertSentTimes(1);
        Llm::assertSentContaining('refund');
    }

    #[Test]
    public function a_failing_assertion_prints_what_was_actually_sent(): void
    {
        Llm::fake();
        Llm::raw('Where is my refund?')->generate();

        try {
            Llm::assertSent(fn (LlmRequest $request) => false);
            $this->fail('assertSent should have failed.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No LLM request matching the callback was sent.', $e->getMessage());
            $this->assertStringContainsString('[user] Where is my refund?', $e->getMessage());
        }
    }

    #[Test]
    public function assert_sent_containing_fails_with_the_sent_requests(): void
    {
        Llm::fake();
        Llm::raw('Hello')->generate();

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('[user] Hello');

        Llm::assertSentContaining('refund policy');
    }

    #[Test]
    public function assert_nothing_sent(): void
    {
        Llm::fake();

        Llm::assertNothingSent();

        Llm::raw('x')->generate();

        $this->expectException(AssertionFailedError::class);

        Llm::assertNothingSent();
    }

    #[Test]
    public function the_readme_example_works(): void
    {
        Llm::fake(['Thanks for getting in touch - your refund is on the way.']);

        $reply = Llm::raw('Customer asks about our refund policy.')->generate();

        $this->assertSame('Thanks for getting in touch - your refund is on the way.', $reply->content);
        Llm::assertSentContaining('refund policy');
    }
}
