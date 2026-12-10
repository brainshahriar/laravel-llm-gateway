<?php

namespace BrainShahriar\LlmGateway\Data;

use InvalidArgumentException;

final readonly class Message
{
    public const SYSTEM = 'system';

    public const USER = 'user';

    public const ASSISTANT = 'assistant';

    public function __construct(
        public string $role,
        public string $content,
    ) {
        if (! in_array($role, [self::SYSTEM, self::USER, self::ASSISTANT], true)) {
            throw new InvalidArgumentException(
                "Invalid message role [{$role}]. Expected one of: system, user, assistant."
            );
        }
    }

    public static function system(string $content): self
    {
        return new self(self::SYSTEM, $content);
    }

    public static function user(string $content): self
    {
        return new self(self::USER, $content);
    }

    public static function assistant(string $content): self
    {
        return new self(self::ASSISTANT, $content);
    }
}
