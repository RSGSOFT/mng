<?php

namespace App\Services\Assistant;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Messages\ToolUseBlock;
use GuzzleHttp\Client as HttpTransport;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The only caller of the Claude API (api.anthropic.com), through the official Anthropic SDK.
 * Off unless ANTHROPIC_API_KEY is set. Short timeout and one SDK retry: the reply is produced
 * right after a Telegram webhook, so a slow answer is retried later from the queue instead.
 * Logs only the model, stop reason, token counts and duration, never message text.
 * The ERP integration stays pull-only (Spec 02): the architecture test allows this class and the
 * Telegram client as the only outbound HTTP callers.
 */
class ClaudeClient
{
    public function configured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function model(): string
    {
        return (string) config('services.anthropic.model');
    }

    /**
     * @param  list<array<string, mixed>>  $system  text blocks; cache control on the stable one
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @param  array<string, mixed>|null  $schema  JSON schema of the final answer
     * @param  array{timeout?: int, max_tokens?: int, effort?: string|null}  $options  per-call overrides (knowledge-base drafts write longer)
     */
    public function send(array $system, array $messages, array $tools = [], ?array $schema = null, array $options = []): ClaudeReply
    {
        if (! $this->configured()) {
            throw new AssistantException('not_configured');
        }

        $timeout = (int) ($options['timeout'] ?? config('assistant.timeout', 25));
        $outputConfig = array_filter([
            'effort' => ($options['effort'] ?? config('assistant.effort')) ?: null,
            'format' => $schema !== null ? ['type' => 'json_schema', 'schema' => $schema] : null,
        ]);
        $started = microtime(true);

        try {
            $client = new Client(
                apiKey: (string) config('services.anthropic.key'),
                requestOptions: [
                    'timeout' => (float) $timeout,
                    'maxRetries' => 1,
                    'transporter' => new HttpTransport(['timeout' => $timeout, 'connect_timeout' => 5]),
                ],
            );

            $message = $client->messages->create(
                maxTokens: (int) ($options['max_tokens'] ?? config('assistant.max_tokens', 4000)),
                messages: $messages,
                model: $this->model(),
                outputConfig: $outputConfig !== [] ? $outputConfig : null,
                system: $system,
                tools: $tools !== [] ? $tools : null,
            );
        } catch (APIStatusException $exception) {
            $status = (int) $exception->status;
            Log::warning('assistant.call', ['status' => $status, 'type' => $exception->type?->value]);

            throw new AssistantException('api_'.$status, $status === 408 || $status === 409 || $status === 429 || $status >= 500);
        } catch (APIConnectionException) {
            Log::warning('assistant.call', ['status' => 'connection_error']);

            throw new AssistantException('connection_error', true);
        } catch (AssistantException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('assistant.call', ['status' => 'error', 'class' => class_basename($exception)]);

            throw new AssistantException('error_'.class_basename($exception));
        }

        $text = '';
        $toolCalls = [];

        foreach ($message->content as $block) {
            if ($block instanceof ToolUseBlock) {
                $toolCalls[] = ['id' => $block->id, 'name' => $block->name, 'input' => (array) $block->input];
            } elseif ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        Log::info('assistant.call', [
            'model' => $message->model,
            'stop' => $message->stopReason,
            'in' => $message->usage->inputTokens,
            'out' => $message->usage->outputTokens,
            'ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        return new ClaudeReply(
            text: $text,
            stopReason: $message->stopReason,
            toolCalls: $toolCalls,
            content: $message->content,
            id: $message->id,
            model: $message->model,
            inputTokens: (int) $message->usage->inputTokens,
            outputTokens: (int) $message->usage->outputTokens,
            cacheReadTokens: (int) ($message->usage->cacheReadInputTokens ?? 0),
            cacheWriteTokens: (int) ($message->usage->cacheCreationInputTokens ?? 0),
        );
    }
}
