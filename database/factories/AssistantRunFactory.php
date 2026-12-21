<?php

namespace Database\Factories;

use App\Enums\AssistantRunPurpose;
use App\Enums\AssistantRunStatus;
use App\Models\AssistantRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A finished customer chat reply by default; `staff()` for the staff assistant, `failed()` for an
 * unanswered one.
 *
 * @extends Factory<AssistantRun>
 */
class AssistantRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purpose' => AssistantRunPurpose::ChatReply,
            'status' => AssistantRunStatus::Succeeded,
            'model' => 'claude-test',
            'stop_reason' => 'end_turn',
            'input_tokens' => 1000,
            'output_tokens' => 100,
            'cache_read_tokens' => 0,
            'cache_write_tokens' => 0,
            'latency_ms' => 2000,
            'attempts' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ];
    }

    public function staff(?User $user = null): static
    {
        return $this->state(fn (array $attributes) => ['purpose' => AssistantRunPurpose::StaffReply, 'user_id' => $user?->id ?? User::factory()->operator()]);
    }

    public function failed(string $error = 'api_529'): static
    {
        return $this->state(fn (array $attributes) => ['status' => AssistantRunStatus::Failed, 'error' => $error, 'stop_reason' => null]);
    }
}
