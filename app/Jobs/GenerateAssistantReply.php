<?php

namespace App\Jobs;

use App\Enums\AssistantRunPurpose;
use App\Models\AssistantRun;
use App\Services\Assistant\AssistantException;
use App\Services\Assistant\AssistantResponder;
use App\Services\Assistant\StaffAssistantResponder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One assistant reply. First run right after the Telegram webhook has answered (no queue wait,
 * which matters on shared hosting where the scheduler empties the queue once a minute); when the
 * Claude API is busy or down the reply goes to the `telegram` queue and is tried again later.
 * The responder counts attempts and gives up with a fallback message, so the job never loops.
 * The run's purpose picks the audience: staff runs go to the staff responder, all others to the
 * customer responder.
 */
class GenerateAssistantReply implements ShouldQueue
{
    use Queueable;

    public const RETRY_AFTER_SECONDS = 30;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(AssistantResponder $responder, StaffAssistantResponder $staffResponder): void
    {
        $staff = AssistantRun::query()->whereKey($this->runId)->first(['id', 'purpose'])?->purpose === AssistantRunPurpose::StaffReply;

        try {
            $staff ? $staffResponder->respond($this->runId) : $responder->respond($this->runId);
        } catch (AssistantException) {
            self::dispatch($this->runId)->onQueue('telegram')->delay(now()->addSeconds(self::RETRY_AFTER_SECONDS));
        }
    }
}
