<div class="space-y-6" data-assistant-settings>
    <p class="text-sm text-muted">{{ __('kb.settings.intro') }}</p>

    <x-flash />

    <section class="card grid gap-2 p-6 text-sm sm:grid-cols-2" aria-labelledby="assistant-connection" data-assistant-connection>
        <h2 id="assistant-connection" class="font-semibold text-ink sm:col-span-2">{{ __('kb.settings.connection') }}</h2>
        <p><span class="text-muted">{{ __('kb.settings.api_key') }}:</span> <span class="text-ink" data-api-key>{{ $apiKeySet ? __('kb.settings.key_set') : __('kb.settings.key_not_set') }}</span></p>
        <p><span class="text-muted">{{ __('kb.settings.model') }}:</span> <span class="font-mono text-ink" data-model>{{ $model !== '' ? $model : '—' }}</span></p>
        <p class="text-xs text-muted sm:col-span-2">{{ __('kb.settings.env_hint') }}</p>
    </section>

    <form wire:submit="save" class="card grid gap-4 p-6 sm:grid-cols-2" novalidate>
        <h2 class="font-semibold text-ink sm:col-span-2">{{ __('kb.settings.switches') }}</h2>
        <label class="flex items-start gap-2 text-sm text-ink sm:col-span-2"><input wire:model="enabled" type="checkbox" class="mt-0.5 rounded border-line" data-field="enabled"> <span>{{ __('kb.settings.enabled') }}<span class="block text-xs text-muted">{{ __('kb.settings.enabled_hint') }}</span></span></label>
        <label class="flex items-start gap-2 text-sm text-ink sm:col-span-2"><input wire:model="staffEnabled" type="checkbox" class="mt-0.5 rounded border-line" data-field="staff-enabled"> <span>{{ __('kb.settings.staff_enabled') }}<span class="block text-xs text-muted">{{ __('kb.settings.staff_enabled_hint') }}</span></span></label>
        <label class="flex items-start gap-2 text-sm text-ink sm:col-span-2"><input wire:model="sharePrices" type="checkbox" class="mt-0.5 rounded border-line" data-field="share-prices"> <span>{{ __('kb.settings.share_prices') }}<span class="block text-xs text-muted">{{ __('kb.settings.share_prices_hint') }}</span></span></label>
        <label class="flex items-start gap-2 text-sm text-ink sm:col-span-2"><input wire:model="requireKnownPhone" type="checkbox" class="mt-0.5 rounded border-line" data-field="require-known-phone"> <span>{{ __('kb.settings.require_known_phone') }}<span class="block text-xs text-muted">{{ __('kb.settings.require_known_phone_hint') }}</span></span></label>

        <div>
            <label for="as-trigger" class="form-label">{{ __('kb.settings.group_trigger') }}</label>
            <select wire:model="groupTrigger" id="as-trigger" class="form-input">
                <option value="all">{{ __('kb.settings.trigger_all') }}</option>
                <option value="mention">{{ __('kb.settings.trigger_mention') }}</option>
            </select>
            @error('groupTrigger') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="as-pause" class="form-label">{{ __('kb.settings.pause_after_staff_minutes') }}</label>
            <input wire:model="pauseAfterStaffMinutes" id="as-pause" type="number" min="0" max="1440" class="form-input">
            @error('pauseAfterStaffMinutes') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="as-daily" class="form-label">{{ __('kb.settings.daily_runs_limit') }}</label>
            <input wire:model="dailyRunsLimit" id="as-daily" type="number" min="0" max="100000" class="form-input">
            @error('dailyRunsLimit') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="as-staff-daily" class="form-label">{{ __('kb.settings.staff_daily_runs_limit') }}</label>
            <input wire:model="staffDailyRunsLimit" id="as-staff-daily" type="number" min="0" max="100000" class="form-input">
            @error('staffDailyRunsLimit') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="as-staff-hour" class="form-label">{{ __('kb.settings.staff_rate_per_hour') }}</label>
            <input wire:model="staffRatePerHour" id="as-staff-hour" type="number" min="1" max="1000" class="form-input">
            @error('staffRatePerHour') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="as-staff-day" class="form-label">{{ __('kb.settings.staff_rate_per_day') }}</label>
            <input wire:model="staffRatePerDay" id="as-staff-day" type="number" min="1" max="10000" class="form-input">
            @error('staffRatePerDay') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="as-drafts-daily" class="form-label">{{ __('kb.settings.drafts_daily_limit') }}</label>
            <input wire:model="draftsDailyLimit" id="as-drafts-daily" type="number" min="0" max="1000" class="form-input">
            @error('draftsDailyLimit') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="as-drafts-hour" class="form-label">{{ __('kb.settings.drafts_per_user_per_hour') }}</label>
            <input wire:model="draftsPerUserPerHour" id="as-drafts-hour" type="number" min="1" max="100" class="form-input">
            @error('draftsPerUserPerHour') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div class="flex justify-end sm:col-span-2">
            <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
        </div>
    </form>
</div>
