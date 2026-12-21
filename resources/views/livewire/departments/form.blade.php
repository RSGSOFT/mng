<div class="space-y-6">
    <a href="{{ route('departments.index') }}" wire:navigate class="link text-sm">&larr; {{ __('departments.back') }}</a>

    <x-flash />

    @php($editable = $this->canEdit())

    <form wire:submit="save" class="card" novalidate>
        <div class="flex items-center justify-between border-b border-line px-6 py-4">
            <h2 class="text-base font-semibold text-ink">{{ __('departments.details') }}</h2>
            @if ($this->isEditing())
                @if ($is_active)
                    <x-badge tone="dark" icon="check">{{ __('common.active') }}</x-badge>
                @else
                    <x-badge tone="outline">{{ __('common.inactive') }}</x-badge>
                @endif
            @endif
        </div>

        <fieldset @disabled(! $editable) class="space-y-5 p-6">
            <div class="grid gap-5 sm:grid-cols-3">
                <div>
                    <label for="code" class="form-label">{{ __('departments.code') }}</label>
                    <input wire:model="code" id="code" type="text" autocomplete="off" class="form-input font-mono" maxlength="40">
                    <p class="mt-1 text-xs text-muted">{{ __('departments.code_hint') }}</p>
                    @error('code') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="parent_id" class="form-label">{{ __('departments.parent') }}</label>
                    <select wire:model="parent_id" id="parent_id" class="form-input">
                        <option value="">{{ __('departments.no_parent') }}</option>
                        @foreach ($parents as $parent)
                            <option value="{{ $parent->id }}" wire:key="parent-{{ $parent->id }}">{{ $parent->displayName() }}</option>
                        @endforeach
                    </select>
                    @error('parent_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="sort_order" class="form-label">{{ __('departments.sort_order') }}</label>
                    <input wire:model="sort_order" id="sort_order" type="number" min="0" class="form-input">
                    @error('sort_order') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-3">
                @foreach ($locales as $locale)
                    <div wire:key="name-{{ $locale->value }}">
                        <label for="name-{{ $locale->value }}" class="form-label">{{ __('departments.name_in', ['language' => $locale->label()]) }}</label>
                        <input wire:model="names.{{ $locale->value }}" id="name-{{ $locale->value }}" type="text" lang="{{ $locale->value }}" class="form-input" maxlength="120">
                        @error('names.'.$locale->value) <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-muted">{{ __('departments.names_hint') }}</p>

            <label class="flex items-center gap-2 text-sm text-ink">
                <input wire:model="is_active" type="checkbox" class="size-4 accent-brand-600">
                {{ __('departments.is_active') }}
            </label>
        </fieldset>

        @if ($editable)
            <div class="flex justify-end gap-3 border-t border-line bg-neutral-50 px-6 py-4">
                <a href="{{ route('departments.index') }}" wire:navigate class="btn btn-secondary">{{ __('common.cancel') }}</a>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                    {{ $this->isEditing() ? __('common.save') : __('departments.create') }}
                </button>
            </div>
        @endif
    </form>

    @if ($this->isEditing())
        @php($canManageMembers = auth()->user()->can('manageMembers', $this->department))

        <section class="card" aria-labelledby="members-heading">
            <div class="border-b border-line px-6 py-4">
                <h2 id="members-heading" class="text-base font-semibold text-ink">{{ __('departments.members') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('departments.members_hint') }}</p>
            </div>

            <ul class="divide-y divide-line">
                @forelse ($this->members as $member)
                    <li wire:key="member-{{ $member->id }}" class="px-6 py-3 text-sm">
                        <span class="block font-medium text-ink">{{ $member->name }}</span>
                        <span class="block text-xs text-muted">{{ $member->position ?: $member->email }}</span>
                    </li>
                @empty
                    <li><x-empty-state :title="__('departments.no_members')" icon="users" /></li>
                @endforelse
            </ul>

            @if ($canManageMembers)
                <form wire:submit="addMember" class="grid gap-3 border-t border-line bg-neutral-50 p-4 sm:grid-cols-[1fr_auto] sm:items-end" novalidate>
                    <div>
                        <label for="memberUserId" class="form-label">{{ __('departments.member') }}</label>
                        <select wire:model="memberUserId" id="memberUserId" class="form-input">
                            <option value="">{{ __('departments.choose_user') }}</option>
                            @foreach ($this->candidates as $candidate)
                                <option value="{{ $candidate->id }}" wire:key="candidate-{{ $candidate->id }}">{{ $candidate->name }} ({{ $candidate->department?->displayName() ?? __('departments.without') }})</option>
                            @endforeach
                        </select>
                        @error('memberUserId') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                        <x-icon name="plus" class="size-4" /> {{ __('departments.add_member') }}
                    </button>
                </form>
            @endif
        </section>

        <section class="card" aria-labelledby="activity-heading">
            <div class="border-b border-line px-6 py-4">
                <h2 id="activity-heading" class="text-base font-semibold text-ink">{{ __('activity.title') }}</h2>
            </div>
            <x-activity-log :entries="$activities" />
        </section>
    @endif
</div>
