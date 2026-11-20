<?php

namespace App\Services\Assistant;

/**
 * One answer of the Claude API in plain PHP values, so nothing outside ClaudeClient depends on
 * the SDK. `content` is the raw assistant turn, passed back unchanged when a tool result follows.
 */
class ClaudeReply
{
    /**
     * @param  list<array{id: string, name: string, input: array<string, mixed>}>  $toolCalls
     * @param  array<int, mixed>  $content
     */
    public function __construct(
        public string $text,
        public ?string $stopReason = 'end_turn',
        public array $toolCalls = [],
        public array $content = [],
        public ?string $id = null,
        public ?string $model = null,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheReadTokens = 0,
        public int $cacheWriteTokens = 0,
    ) {}

    public function wantsTools(): bool
    {
        return $this->stopReason === 'tool_use' && $this->toolCalls !== [];
    }
}
