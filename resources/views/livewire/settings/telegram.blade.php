<div class="space-y-6" data-telegram-settings>
    <x-flash />

    {{-- Connection: token, bot and admin alert id come from the server .env (TELEGRAM_*); this card only shows them and runs the checks. --}}
    <section class="card space-y-4 p-6" aria-labelledby="tg-connection-heading" data-telegram-connection>
        <div>
            <h2 id="tg-connection-heading" class="text-base font-semibold text-ink">{{ __('telegram.settings.connection_title') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('telegram.settings.intro') }}</p>
        </div>

        <dl class="divide-y divide-line rounded-md border border-line text-sm">
            <div class="grid gap-2 px-4 py-3 sm:grid-cols-[14rem_1fr]" data-telegram-token="{{ $tokenSource ?? 'none' }}">
                <dt class="font-medium text-ink">{{ __('telegram.settings.token') }}</dt>
                <dd class="flex flex-wrap items-center gap-2">
                    @if ($tokenSource === 'env')
                        <x-badge tone="dark" icon="check">{{ __('telegram.settings.source_env') }}</x-badge>
                    @elseif ($tokenSource === 'saved')
                        <x-badge tone="outline">{{ __('telegram.settings.source_saved') }}</x-badge>
                        <button type="button" wire:click="forgetSavedToken" wire:confirm="{{ __('telegram.settings.use_env_token_confirm') }}" class="btn btn-secondary btn-sm">{{ __('telegram.settings.use_env_token') }}</button>
                    @else
                        <x-badge tone="danger-outline">{{ __('telegram.settings.not_set') }}</x-badge>
                        <span class="text-muted">{{ __('telegram.settings.token_missing_hint') }}</span>
                    @endif
                </dd>
            </div>

            <div class="grid gap-2 px-4 py-3 sm:grid-cols-[14rem_1fr]">
                <dt class="font-medium text-ink">{{ __('telegram.settings.username') }}</dt>
                <dd>
                    @if ($username)
                        <span class="font-mono">{{ '@'.$username }}</span>@if ($botName) <span class="text-muted">· {{ $botName }}</span>@endif
                    @else
                        <span class="text-muted">{{ __('telegram.settings.bot_unknown') }}</span>
                    @endif
                </dd>
            </div>

            <div class="grid gap-2 px-4 py-3 sm:grid-cols-[14rem_1fr]" data-telegram-admin>
                <dt class="font-medium text-ink">{{ __('telegram.settings.admin_chat_id') }}</dt>
                <dd class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($adminChatId)
                            <span class="font-mono">{{ $adminChatId }}</span>
                            <x-badge :tone="$adminSource === 'env' ? 'dark' : 'outline'">{{ __($adminSource === 'env' ? 'telegram.settings.source_env' : 'telegram.settings.source_saved') }}</x-badge>
                            <button type="button" wire:click="testAdmin" class="btn btn-secondary btn-sm" @disabled(! $tokenSource)>{{ __('telegram.settings.test_admin') }}</button>
                            @if ($adminSource === 'saved')
                                <button type="button" wire:click="forgetSavedAdminId" class="btn btn-secondary btn-sm">{{ __('telegram.settings.use_env_admin') }}</button>
                            @endif
                        @else
                            <x-badge tone="silver">{{ __('telegram.settings.not_set') }}</x-badge>
                            <span class="text-muted">{{ __('telegram.settings.admin_missing_hint') }}</span>
                        @endif
                    </div>
                    <p class="text-xs text-muted">{{ __('telegram.settings.admin_chat_help') }}</p>
                </dd>
            </div>

            <div class="grid gap-2 px-4 py-3 sm:grid-cols-[14rem_1fr]">
                <dt class="font-medium text-ink">{{ __('telegram.settings.webhook') }}</dt>
                <dd class="space-y-1">
                    <p class="break-all font-mono text-xs">{{ route('telegram.webhook') }}</p>
                    <p class="text-xs text-muted">{{ $secretSet ? __('telegram.settings.secret_set') : __('telegram.settings.secret_not_set') }}</p>
                    @if ($webhookStatus !== '')<p class="text-ink">{{ $webhookStatus }}</p>@endif
                </dd>
            </div>
        </dl>

        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="test" class="btn btn-secondary" @disabled(! $tokenSource)>{{ __('telegram.settings.test') }}</button>
            <button type="button" wire:click="setWebhook" class="btn btn-primary" @disabled(! $tokenSource)>{{ __('telegram.settings.set_webhook') }}</button>
            <button type="button" wire:click="regenerateSecret" wire:confirm="{{ __('telegram.settings.regenerate_confirm') }}" class="btn btn-secondary">{{ __('telegram.settings.regenerate_secret') }}</button>
        </div>
        <p class="text-xs text-muted">{{ __('telegram.settings.env_note') }}</p>
    </section>

    {{-- Behaviour: what the bot does; stored in the CRM. --}}
    <form wire:submit="save" class="card grid gap-4 p-6 sm:grid-cols-2" aria-labelledby="tg-behaviour-heading" novalidate data-telegram-behaviour>
        <h2 id="tg-behaviour-heading" class="text-base font-semibold text-ink sm:col-span-2">{{ __('telegram.settings.behaviour_title') }}</h2>
        <label class="flex items-start gap-2 text-sm text-ink sm:col-span-2"><input wire:model="enabled" type="checkbox" class="mt-0.5 rounded border-line"> <span>{{ __('telegram.settings.enabled') }}<span class="block text-xs text-muted">{{ __('telegram.settings.enabled_help') }}</span></span></label>
        <label class="flex items-start gap-2 text-sm text-ink sm:col-span-2" data-service-group-updates><input wire:model="serviceGroupUpdates" type="checkbox" class="mt-0.5 rounded border-line"> <span>{{ __('service.telegram.global_setting') }}<span class="block text-xs text-muted">{{ __('service.telegram.global_setting_hint') }}</span></span></label>
        <div data-telegram-retention>
            <label for="tg-retention" class="form-label">{{ __('telegram.settings.retention_days') }}</label>
            <input wire:model="retentionDays" id="tg-retention" type="number" min="30" max="3650" class="form-input">
            <p class="mt-1 text-xs text-muted">{{ __('telegram.settings.retention_help') }}</p>
            @error('retentionDays') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div class="flex justify-end sm:col-span-2">
            <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
        </div>
    </form>

    @can('manageTelegramNotifications')
        <livewire:settings.telegram-notifications />
    @endcan
    @can('viewAny', \App\Models\User::class)
        <livewire:telegram.unmatched />
    @endcan
</div>
