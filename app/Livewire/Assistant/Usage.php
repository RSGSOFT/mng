<?php

namespace App\Livewire\Assistant;

use App\Enums\AssistantRunPurpose;
use App\Enums\AssistantRunStatus;
use App\Models\AssistantRun;
use App\Services\Assistant\AssistantIntake;
use App\Services\Assistant\AssistantSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * AI assistant > Usage (Spec 03 section 25.8; gate `manageAssistantKnowledge`: admins, managers,
 * sales heads). Read only, from `assistant_runs` alone (no message text): chat replies per day for
 * the last 30 days by audience, knowledge-base drafts (25.11) as their own column, failed runs,
 * tokens and the average duration of chat replies; today's use against the
 * daily limits; the most frequent failure reasons. Days are the application's (UTC) days, the same
 * window the daily limits use. No money: prices are not stored.
 */
#[Layout('layouts.app')]
class Usage extends Component
{
    public const DAYS = 30;

    public function mount(): void
    {
        $this->authorize('manageAssistantKnowledge');
    }

    /**
     * Counted purposes: customer replies, staff replies and knowledge-base drafts (each its own column).
     *
     * @return list<string>
     */
    public static function purposes(): array
    {
        return [AssistantRunPurpose::ChatReply->value, AssistantRunPurpose::StaffReply->value, AssistantRunPurpose::KbDraft->value];
    }

    /**
     * @return list<array{date: string, customer: int, staff: int, drafts: int, failed: int, input: int, output: int, cache_read: int, avg_ms: int|null}>
     */
    #[Computed]
    public function days(): array
    {
        $from = now()->subDays(self::DAYS - 1)->startOfDay();
        $failed = [AssistantRunStatus::Failed->value, AssistantRunStatus::Refused->value];
        $rows = AssistantRun::query()->toBase()
            ->whereIn('purpose', self::purposes())
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as day, purpose, COUNT(*) as runs, SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as failed, SUM(COALESCE(input_tokens, 0)) as input, SUM(COALESCE(output_tokens, 0)) as output, SUM(COALESCE(cache_read_tokens, 0)) as cache_read, SUM(latency_ms) as latency_sum, COUNT(latency_ms) as latency_count', $failed)
            ->groupByRaw('DATE(created_at), purpose')
            ->get();

        $days = [];

        for ($offset = 0; $offset < self::DAYS; $offset++) {
            $date = now()->subDays($offset)->toDateString();
            $days[$date] = ['date' => $date, 'customer' => 0, 'staff' => 0, 'drafts' => 0, 'failed' => 0, 'input' => 0, 'output' => 0, 'cache_read' => 0, 'latency_sum' => 0, 'latency_count' => 0];
        }

        foreach ($rows as $row) {
            $date = substr((string) $row->day, 0, 10);

            if (! isset($days[$date])) {
                continue;
            }

            $days[$date][match ($row->purpose) {
                AssistantRunPurpose::StaffReply->value => 'staff',
                AssistantRunPurpose::KbDraft->value => 'drafts',
                default => 'customer',
            }] += (int) $row->runs;
            // Drafts take much longer than chat replies: the average duration is of chat replies only.
            $timed = $row->purpose === AssistantRunPurpose::KbDraft->value ? ['failed', 'input', 'output', 'cache_read'] : ['failed', 'input', 'output', 'cache_read', 'latency_sum', 'latency_count'];

            foreach ($timed as $field) {
                $days[$date][$field] += (int) $row->{$field};
            }
        }

        return array_values(array_map(function (array $day): array {
            $day['avg_ms'] = $day['latency_count'] > 0 ? intdiv($day['latency_sum'], $day['latency_count']) : null;
            unset($day['latency_sum'], $day['latency_count']);

            return $day;
        }, $days));
    }

    /**
     * Failure reasons of the last 30 days, most frequent first. Only the reason code is shown
     * (the part before any colon), never a longer error text.
     *
     * @return list<array{reason: string, count: int}>
     */
    #[Computed]
    public function failures(): array
    {
        $counts = [];
        $errors = AssistantRun::query()->toBase()
            ->whereIn('purpose', self::purposes())
            ->whereIn('status', [AssistantRunStatus::Failed->value, AssistantRunStatus::Refused->value])
            ->where('created_at', '>=', now()->subDays(self::DAYS - 1)->startOfDay())
            ->selectRaw('error, COUNT(*) as runs')->groupBy('error')->get();

        foreach ($errors as $error) {
            $reason = mb_substr(trim(explode(':', (string) ($error->error ?? ''), 2)[0]), 0, 60);
            $reason = $reason === '' ? 'unknown' : $reason;
            $counts[$reason] = ($counts[$reason] ?? 0) + (int) $error->runs;
        }

        arsort($counts);

        return array_map(fn (string $reason, int $count): array => ['reason' => $reason, 'count' => $count], array_keys(array_slice($counts, 0, 10, true)), array_slice($counts, 0, 10, true));
    }

    public function render(): View
    {
        return view('livewire.assistant.usage', [
            'today' => [
                'customer' => ['used' => AssistantIntake::runsToday(AssistantRunPurpose::ChatReply), 'limit' => AssistantSettings::dailyRunsLimit()],
                'staff' => ['used' => AssistantIntake::runsToday(AssistantRunPurpose::StaffReply), 'limit' => AssistantSettings::staffDailyRunsLimit()],
                'drafts' => ['used' => AssistantIntake::runsToday(AssistantRunPurpose::KbDraft), 'limit' => AssistantSettings::draftsDailyLimit()],
            ],
        ])->title(__('kb.usage.title'));
    }
}
