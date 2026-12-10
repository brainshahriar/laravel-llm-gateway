<?php

namespace BrainShahriar\LlmGateway\Tests\StructuredOutput;

use BrainShahriar\LlmGateway\StructuredOutput\SchemaValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SchemaValidatorTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $schema = [
        'type' => 'object',
        'required' => ['items'],
        'properties' => [
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['title', 'priority'],
                    'properties' => [
                        'title' => ['type' => 'string'],
                        'priority' => ['enum' => ['low', 'high']],
                    ],
                ],
            ],
        ],
    ];

    #[Test]
    public function valid_data_has_no_errors(): void
    {
        $data = ['items' => [['title' => 'A', 'priority' => 'low']]];

        $this->assertSame([], (new SchemaValidator)->validate($data, $this->schema));
    }

    #[Test]
    public function an_enum_error_names_the_path_the_allowed_values_and_the_actual_value(): void
    {
        $data = ['items' => [['title' => 'A', 'priority' => 'very high']]];

        $this->assertSame(
            ["/items/0/priority: expected one of [low, high], got 'very high'"],
            (new SchemaValidator)->validate($data, $this->schema),
        );
    }

    #[Test]
    public function several_problems_are_all_reported(): void
    {
        $data = ['items' => [['priority' => 'low'], ['title' => 5, 'priority' => 'low']]];

        $this->assertSame([
            "/items/0: missing required property 'title'",
            '/items/1/title: expected type string, got integer',
        ], (new SchemaValidator)->validate($data, $this->schema));
    }
}
