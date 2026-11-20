<div class="space-y-6" data-assistant-usage>
    <p class="text-sm text-muted">{{ __('kb.usage.intro') }}</p>

    <section class="card grid gap-2 p-6 text-sm sm:grid-cols-2" aria-labelledby="usage-today" data-usage-today>
        <h2 id="usage-today" class="font-semibold text-ink sm:col-span-2">{{ __('kb.usage.today') }}</h2>
        <p data-today="customer"><span class="text-muted">{{ __('kb.usage.customers') }}:</span> <span class="tabular-nums text-ink">{{ __('kb.usage.used_of', ['used' => $today['customer']['used'], 'limit' => $today['customer']['limit']]) }}</span></p>
        <p data-today="staff"><span class="text-muted">{{ __('kb.usage.staff') }}:</span> <span class="tabular-nums text-ink">{{ __('kb.usage.used_of', ['used' => $today['staff']['used'], 'limit' => $today['staff']['limit']]) }}</span></p>
        <p data-today="drafts"><span class="text-muted">{{ __('kb.usage.drafts') }}:</span> <span class="tabular-nums text-ink">{{ __('kb.usage.used_of', ['used' => $today['drafts']['used'], 'limit' => $today['drafts']['limit']]) }}</span></p>
    </section>

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-line text-sm" data-usage-days>
            <caption class="sr-only">{{ __('kb.usage.per_day') }}</caption>
            <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ __('kb.usage.date') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.customers') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.staff') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.drafts') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.failed') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.input_tokens') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.output_tokens') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.cache_read_tokens') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.avg_duration') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line bg-surface">
                @foreach ($this->days as $day)
                    <tr wire:key="day-{{ $day['date'] }}" data-day="{{ $day['date'] }}">
                        <th scope="row" class="px-4 py-2 text-left font-normal text-ink">{{ \Illuminate\Support\Carbon::parse($day['date'])->translatedFormat(\App\Enums\Locale::current()->dateFormat()) }}</th>
                        <td class="px-4 py-2 text-right tabular-nums" data-col="customer">{{ $day['customer'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums" data-col="staff">{{ $day['staff'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums" data-col="drafts">{{ $day['drafts'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums" data-col="failed">{{ $day['failed'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums" data-col="input">{{ number_format($day['input'], 0, '.', ' ') }}</td>
                        <td class="px-4 py-2 text-right tabular-nums" data-col="output">{{ number_format($day['output'], 0, '.', ' ') }}</td>
                        <td class="px-4 py-2 text-right tabular-nums" data-col="cache-read">{{ number_format($day['cache_read'], 0, '.', ' ') }}</td>
                        <td class="px-4 py-2 text-right tabular-nums" data-col="avg-ms">{{ $day['avg_ms'] !== null ? __('kb.usage.seconds', ['value' => number_format($day['avg_ms'] / 1000, 1, '.', ' ')]) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-line text-sm" data-usage-failures>
            <caption class="px-4 py-3 text-left font-semibold text-ink">{{ __('kb.usage.failure_reasons') }}</caption>
            <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ __('kb.usage.reason') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.usage.runs') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line bg-surface">
                @forelse ($this->failures as $failure)
                    <tr wire:key="failure-{{ $failure['reason'] }}" data-failure="{{ $failure['reason'] }}">
                        <td class="px-4 py-2 font-mono text-ink">{{ $failure['reason'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $failure['count'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="p-0"><x-empty-state :title="__('kb.usage.no_failures')" icon="check" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
