<?php

namespace BrainShahriar\LlmGateway\Support;

use Generator;
use Psr\Http\Message\StreamInterface;

/**
 * Reads a Server-Sent Events (text/event-stream) body and yields the payload
 * of every "data:" line as soon as that line is complete.
 */
final class ServerSentEvents
{
    /**
     * @return Generator<int, string, mixed, void>
     */
    public static function data(StreamInterface $body): Generator
    {
        $buffer = '';

        while (! $body->eof()) {
            $buffer .= $body->read(8192);

            while (($newline = strpos($buffer, "\n")) !== false) {
                $line = rtrim(substr($buffer, 0, $newline), "\r");
                $buffer = substr($buffer, $newline + 1);

                if (str_starts_with($line, 'data:')) {
                    yield ltrim(substr($line, 5));
                }
            }
        }

        // A last line with no trailing newline.
        $line = trim($buffer);

        if (str_starts_with($line, 'data:')) {
            yield ltrim(substr($line, 5));
        }
    }
}
