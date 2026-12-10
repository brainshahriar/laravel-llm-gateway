<?php

namespace BrainShahriar\LlmGateway\Tests\StructuredOutput;

use BrainShahriar\LlmGateway\Exceptions\SchemaValidationException;
use BrainShahriar\LlmGateway\StructuredOutput\JsonExtractor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class JsonExtractorTest extends TestCase
{
    #[Test]
    public function it_decodes_plain_json(): void
    {
        $this->assertSame(['a' => 1], (new JsonExtractor)->extract('{"a": 1}'));
    }

    #[Test]
    public function it_strips_a_markdown_fence(): void
    {
        $this->assertSame(['a' => 1], (new JsonExtractor)->extract("```json\n{\"a\": 1}\n```"));
    }

    #[Test]
    public function it_finds_json_inside_commentary(): void
    {
        $raw = 'Sure! Here is the result: {"note": "use {braces} and [brackets]", "list": [1, 2]} Hope this helps.';

        $this->assertSame(['note' => 'use {braces} and [brackets]', 'list' => [1, 2]], (new JsonExtractor)->extract($raw));
    }

    #[Test]
    public function it_throws_with_the_raw_output_and_the_decode_error(): void
    {
        try {
            (new JsonExtractor)->extract('{"a": 1,}');
            $this->fail('Expected SchemaValidationException.');
        } catch (SchemaValidationException $e) {
            $this->assertSame('{"a": 1,}', $e->rawOutput);
            $this->assertStringStartsWith('invalid JSON:', $e->errors[0]);
        }
    }

    #[Test]
    public function a_bare_scalar_is_not_accepted(): void
    {
        $this->expectException(SchemaValidationException::class);

        (new JsonExtractor)->extract('"just a string"');
    }
}
