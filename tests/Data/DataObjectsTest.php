<?php

namespace BrainShahriar\LlmGateway\Tests\Data;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Data\TokenUsage;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class DataObjectsTest extends TestCase
{
    #[Test]
    public function a_message_rejects_an_unknown_role(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid message role [robot]');

        new Message('robot', 'beep');
    }

    #[Test]
    public function message_helpers_set_the_role(): void
    {
        $this->assertSame('system', Message::system('a')->role);
        $this->assertSame('user', Message::user('a')->role);
        $this->assertSame('assistant', Message::assistant('a')->role);
    }

    #[Test]
    public function a_request_rejects_things_that_are_not_messages(): void
    {
        $this->expectException(InvalidArgumentException::class);

        /** @phpstan-ignore argument.type */
        new LlmRequest(['hello']);
    }

    #[Test]
    public function with_methods_return_a_new_request_and_leave_the_original_alone(): void
    {
        $original = new LlmRequest([Message::user('a')], model: 'm1', metadata: ['x' => 1]);

        $changed = $original
            ->withAppendedMessages(Message::assistant('b'))
            ->withModel('m2')
            ->withMetadata(['y' => 2]);

        $this->assertCount(1, $original->messages);
        $this->assertSame('m1', $original->model);
        $this->assertSame(['x' => 1], $original->metadata);

        $this->assertCount(2, $changed->messages);
        $this->assertSame('m2', $changed->model);
        $this->assertSame(['x' => 1, 'y' => 2], $changed->metadata);
    }

    #[Test]
    public function token_usage_adds_up(): void
    {
        $usage = (new TokenUsage(10, 4))->plus(new TokenUsage(5, 1));

        $this->assertSame(15, $usage->inputTokens);
        $this->assertSame(5, $usage->outputTokens);
        $this->assertSame(20, $usage->total());
        $this->assertSame(0, TokenUsage::zero()->total());
    }

    #[Test]
    public function a_response_decodes_its_json_content(): void
    {
        $response = new LlmResponse('{"a":1}', 'm', 'p', TokenUsage::zero());

        $this->assertSame(['a' => 1], $response->json());
    }

    #[Test]
    public function json_throws_for_content_that_is_not_json(): void
    {
        $this->expectException(LlmException::class);

        (new LlmResponse('not json', 'm', 'p', TokenUsage::zero()))->json();
    }
}
