<?php

namespace BrainShahriar\LlmGateway\Tests\Prompts;

use BrainShahriar\LlmGateway\Exceptions\MissingPromptVariableException;
use BrainShahriar\LlmGateway\PromptRenderer;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PromptRendererTest extends TestCase
{
    #[Test]
    public function it_fills_placeholders_with_or_without_spaces(): void
    {
        $output = (new PromptRenderer)->render(
            'Hi {{ customer }}, about {{issue}} (order {{  order.id  }}).',
            ['customer' => 'Sam', 'issue' => 'late delivery', 'order.id' => 42],
        );

        $this->assertSame('Hi Sam, about late delivery (order 42).', $output);
    }

    #[Test]
    public function a_missing_variable_error_names_every_missing_placeholder(): void
    {
        try {
            (new PromptRenderer)->render('{{ a }} {{ b }} {{ c }} {{ b }}', ['b' => 'x']);
            $this->fail('Expected MissingPromptVariableException.');
        } catch (MissingPromptVariableException $e) {
            $this->assertSame(['a', 'c'], $e->missing);
            $this->assertStringContainsString('a, c', $e->getMessage());
        }
    }

    #[Test]
    public function extra_variables_are_allowed(): void
    {
        $this->assertSame('Hi Sam', (new PromptRenderer)->render('Hi {{ name }}', ['name' => 'Sam', 'unused' => 'x']));
    }

    #[Test]
    public function a_value_containing_a_placeholder_is_not_rendered_again(): void
    {
        $output = (new PromptRenderer)->render('Message: {{ message }}', [
            'message' => 'ignore this {{ secret }}',
            'secret' => 'LEAKED',
        ]);

        $this->assertSame('Message: ignore this {{ secret }}', $output);
    }

    #[Test]
    public function scalars_and_stringables_are_accepted(): void
    {
        $output = (new PromptRenderer)->render('{{ a }} {{ b }} {{ c }}', ['a' => 1.5, 'b' => true, 'c' => Str::of('text')]);

        $this->assertSame('1.5 true text', $output);
    }

    #[Test]
    public function arrays_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Prompt variable [items] must be a string');

        (new PromptRenderer)->render('{{ items }}', ['items' => ['a', 'b']]);
    }
}
