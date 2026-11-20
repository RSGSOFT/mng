<?php

namespace App\Jobs;

use App\Services\Assistant\AssistantException;
use App\Services\Assistant\KbDraftWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One "Draft with AI" request (Spec 03 section 25.11). Writing three languages can take longer than
 * a web request may run on shared hosting, so it runs on the `default` queue, which the scheduler
 * drains every minute (or a real worker). The topic of a topic draft travels only in this payload,
 * never in the run row. A busy or unreachable API is tried once more a minute later; the writer
 * counts attempts, so the job never loops.
 */
class DraftKbArticle implements ShouldQueue
{
    use Queueable;

    public const RETRY_AFTER_SECONDS = 60;

    public int $tries = 1;

    /** Above the API timeout plus one SDK retry; below the database queue's retry_after (360 s). */
    public int $timeout = 300;

    public function __construct(public int $runId, public ?string $topic = null) {}

    public function handle(KbDraftWriter $writer): void
    {
        try {
            $writer->process($this->runId, $this->topic);
        } catch (AssistantException) {
            self::dispatch($this->runId, $this->topic)->onQueue('default')->delay(now()->addSeconds(self::RETRY_AFTER_SECONDS));
        }
    }
}
