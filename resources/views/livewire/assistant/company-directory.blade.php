<div class="space-y-6" data-company-directory>
    <p class="text-sm text-muted">{{ __('kb.directory.intro') }}</p>
    <x-flash />

    <x-tabs :tabs="['locations' => ['label' => __('kb.directory.locations'), 'count' => $this->locations->count()], 'contacts' => ['label' => __('kb.directory.contacts'), 'count' => $this->contacts->count()]]" :active="$tab" property="tab" prefix="dir" :label="__('kb.directory.title')">
        @if ($tab === 'locations')
            <div class="card">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-line text-sm" data-locations-table>
                        <thead class="bg-sidebar text-left text-xs text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.name') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.kind') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.address') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.phone') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.sort_order') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('common.status') }}</th>
                                <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('common.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @forelse ($this->locations as $row)
                                <tr wire:key="loc-{{ $row->id }}" data-location="{{ $row->id }}">
                                    <td class="px-3 py-2 text-ink">{{ $row->name() }}</td>
                                    <td class="px-3 py-2">{{ in_array($row->kind, \App\Livewire\Assistant\CompanyDirectory::LOCATION_KINDS, true) ? __('kb.location_kinds.'.$row->kind) : $row->kind }}</td>
                                    <td class="px-3 py-2">{{ $row->address() !== '' ? $row->address() : '—' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $row->phone ?? '—' }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $row->sort_order }}</td>
                                    <td class="px-3 py-2">
                                        <x-badge :tone="$row->is_public ? 'dark' : 'outline'" data-public-badge>{{ $row->is_public ? __('kb.directory.public') : __('kb.directory.hidden') }}</x-badge>
                                        @unless ($row->is_active)<x-badge tone="outline">{{ __('common.inactive') }}</x-badge>@endunless
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        <button type="button" wire:click="editLocation({{ $row->id }})" class="btn btn-secondary btn-sm" data-action="edit-location">{{ __('common.edit') }}</button>
                                        <button type="button" wire:click="toggleLocationPublic({{ $row->id }})" class="btn btn-secondary btn-sm" data-action="toggle-location">{{ $row->is_public ? __('kb.directory.hide') : __('kb.directory.show') }}</button>
                                        <button type="button" wire:click="deleteLocation({{ $row->id }})" wire:confirm="{{ __('kb.directory.confirm_delete') }}" class="btn btn-danger-outline btn-sm" data-action="delete-location">{{ __('common.remove') }}</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="p-0"><x-empty-state :title="__('kb.directory.no_locations')" icon="departments" /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <form wire:submit="saveLocation" class="grid gap-4 border-t border-line p-4 sm:grid-cols-3" data-form="location" novalidate>
                    <h3 class="font-semibold text-ink sm:col-span-3">{{ $locationId !== null ? __('kb.directory.edit_location') : __('kb.directory.add_location') }}</h3>
                    @foreach ($languages as $language)
                        <div wire:key="loc-name-{{ $language->value }}">
                            <label for="loc-name-{{ $language->value }}" class="form-label">{{ __('kb.fields.name_in', ['language' => $language->label()]) }} <x-required-mark /></label>
                            <input wire:model="location.names.{{ $language->value }}" id="loc-name-{{ $language->value }}" type="text" maxlength="160" class="form-input" lang="{{ $language->value }}">
                            @error('location.names.'.$language->value) <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    @foreach ($languages as $language)
                        <div wire:key="loc-address-{{ $language->value }}">
                            <label for="loc-address-{{ $language->value }}" class="form-label">{{ __('kb.fields.address_in', ['language' => $language->label()]) }}</label>
                            <textarea wire:model="location.addresses.{{ $language->value }}" id="loc-address-{{ $language->value }}" rows="2" maxlength="500" class="form-input" lang="{{ $language->value }}"></textarea>
                            @error('location.addresses.'.$language->value) <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    @foreach ($languages as $language)
                        <div wire:key="loc-hours-{{ $language->value }}">
                            <label for="loc-hours-{{ $language->value }}" class="form-label">{{ __('kb.fields.working_hours_in', ['language' => $language->label()]) }}</label>
                            <textarea wire:model="location.working_hours.{{ $language->value }}" id="loc-hours-{{ $language->value }}" rows="2" maxlength="500" class="form-input" lang="{{ $language->value }}"></textarea>
                            @error('location.working_hours.'.$language->value) <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    <p class="text-xs text-muted sm:col-span-3">{{ __('kb.hints.working_hours') }}</p>
                    <div>
                        <label for="loc-kind" class="form-label">{{ __('kb.fields.kind') }}</label>
                        <select wire:model="location.kind" id="loc-kind" class="form-input">
                            @foreach ($this->locationKinds() as $value)
                                <option value="{{ $value }}">{{ in_array($value, \App\Livewire\Assistant\CompanyDirectory::LOCATION_KINDS, true) ? __('kb.location_kinds.'.$value) : $value }}</option>
                            @endforeach
                        </select>
                        @error('location.kind') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="loc-phone" class="form-label">{{ __('kb.fields.phone') }}</label>
                        <input wire:model="location.phone" id="loc-phone" type="tel" maxlength="32" class="form-input">
                        @error('location.phone') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="loc-email" class="form-label">{{ __('kb.fields.email') }}</label>
                        <input wire:model="location.email" id="loc-email" type="email" maxlength="255" class="form-input">
                        @error('location.email') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="loc-map" class="form-label">{{ __('kb.fields.map_url') }}</label>
                        <input wire:model="location.map_url" id="loc-map" type="url" maxlength="500" class="form-input">
                        @error('location.map_url') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="loc-sort" class="form-label">{{ __('kb.fields.sort_order') }}</label>
                        <input wire:model="location.sort_order" id="loc-sort" type="number" min="0" class="form-input">
                        @error('location.sort_order') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap items-center gap-6 sm:col-span-3">
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input wire:model="location.is_public" type="checkbox" class="size-4 accent-brand-600">
                            {{ __('kb.fields.is_public') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input wire:model="location.is_active" type="checkbox" class="size-4 accent-brand-600">
                            {{ __('kb.fields.is_active') }}
                        </label>
                    </div>
                    <div class="flex gap-3 sm:col-span-3">
                        <button type="submit" class="btn btn-primary" data-action="save-location">{{ $locationId !== null ? __('common.save') : __('common.add') }}</button>
                        @if ($locationId !== null)
                            <button type="button" wire:click="resetLocation" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                        @endif
                    </div>
                </form>
            </div>
        @else
            <div class="card">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-line text-sm" data-contacts-table>
                        <thead class="bg-sidebar text-left text-xs text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.contact_name') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.topic') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.position') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.phone') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('kb.fields.location') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('common.status') }}</th>
                                <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('common.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @forelse ($this->contacts as $row)
                                <tr wire:key="con-{{ $row->id }}" data-contact="{{ $row->id }}">
                                    <td class="px-3 py-2 text-ink">
                                        {{ $row->name }}
                                        @if ($row->telegram_username)<span class="block font-mono text-xs text-muted">&#64;{{ $row->telegram_username }}</span>@endif
                                    </td>
                                    <td class="px-3 py-2">{{ in_array($row->topic, \App\Livewire\Assistant\CompanyDirectory::CONTACT_TOPICS, true) ? __('kb.topics.'.$row->topic) : $row->topic }}</td>
                                    <td class="px-3 py-2">{{ ($row->positions[app()->getLocale()] ?? $row->positions['uz'] ?? '') ?: '—' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $row->phone ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $row->location?->name() ?? '—' }}</td>
                                    <td class="px-3 py-2">
                                        <x-badge :tone="$row->is_public ? 'dark' : 'outline'" data-public-badge>{{ $row->is_public ? __('kb.directory.public') : __('kb.directory.hidden') }}</x-badge>
                                        @unless ($row->is_active)<x-badge tone="outline">{{ __('common.inactive') }}</x-badge>@endunless
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        <button type="button" wire:click="editContact({{ $row->id }})" class="btn btn-secondary btn-sm" data-action="edit-contact">{{ __('common.edit') }}</button>
                                        <button type="button" wire:click="toggleContactPublic({{ $row->id }})" class="btn btn-secondary btn-sm" data-action="toggle-contact">{{ $row->is_public ? __('kb.directory.hide') : __('kb.directory.show') }}</button>
                                        <button type="button" wire:click="deleteContact({{ $row->id }})" wire:confirm="{{ __('kb.directory.confirm_delete') }}" class="btn btn-danger-outline btn-sm" data-action="delete-contact">{{ __('common.remove') }}</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="p-0"><x-empty-state :title="__('kb.directory.no_contacts')" icon="contact" /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <form wire:submit="saveContact" class="grid gap-4 border-t border-line p-4 sm:grid-cols-3" data-form="contact" novalidate>
                    <h3 class="font-semibold text-ink sm:col-span-3">{{ $contactId !== null ? __('kb.directory.edit_contact') : __('kb.directory.add_contact') }}</h3>
                    <div>
                        <label for="con-name" class="form-label">{{ __('kb.fields.contact_name') }} <x-required-mark /></label>
                        <input wire:model="contact.name" id="con-name" type="text" maxlength="255" class="form-input">
                        @error('contact.name') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="con-topic" class="form-label">{{ __('kb.fields.topic') }} <x-required-mark /></label>
                        <select wire:model="contact.topic" id="con-topic" class="form-input">
                            @foreach ($this->contactTopics() as $value)
                                <option value="{{ $value }}">{{ in_array($value, \App\Livewire\Assistant\CompanyDirectory::CONTACT_TOPICS, true) ? __('kb.topics.'.$value) : $value }}</option>
                            @endforeach
                        </select>
                        @error('contact.topic') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="con-location" class="form-label">{{ __('kb.fields.location') }}</label>
                        <select wire:model="contact.company_location_id" id="con-location" class="form-input">
                            <option value="">—</option>
                            @foreach ($this->locations as $place)
                                <option value="{{ $place->id }}">{{ $place->name() }}</option>
                            @endforeach
                        </select>
                        @error('contact.company_location_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    @foreach ($languages as $language)
                        <div wire:key="con-position-{{ $language->value }}">
                            <label for="con-position-{{ $language->value }}" class="form-label">{{ __('kb.fields.position_in', ['language' => $language->label()]) }}</label>
                            <input wire:model="contact.positions.{{ $language->value }}" id="con-position-{{ $language->value }}" type="text" maxlength="160" class="form-input" lang="{{ $language->value }}">
                            @error('contact.positions.'.$language->value) <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    <div>
                        <label for="con-phone" class="form-label">{{ __('kb.fields.phone') }}</label>
                        <input wire:model="contact.phone" id="con-phone" type="tel" maxlength="32" class="form-input">
                        @error('contact.phone') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="con-email" class="form-label">{{ __('kb.fields.email') }}</label>
                        <input wire:model="contact.email" id="con-email" type="email" maxlength="255" class="form-input">
                        @error('contact.email') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="con-telegram" class="form-label">{{ __('kb.fields.telegram_username') }}</label>
                        <input wire:model="contact.telegram_username" id="con-telegram" type="text" maxlength="64" class="form-input font-mono">
                        @error('contact.telegram_username') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="con-sort" class="form-label">{{ __('kb.fields.sort_order') }}</label>
                        <input wire:model="contact.sort_order" id="con-sort" type="number" min="0" class="form-input">
                        @error('contact.sort_order') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap items-center gap-6 sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input wire:model="contact.is_public" type="checkbox" class="size-4 accent-brand-600">
                            {{ __('kb.fields.is_public') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input wire:model="contact.is_active" type="checkbox" class="size-4 accent-brand-600">
                            {{ __('kb.fields.is_active') }}
                        </label>
                    </div>
                    <div class="flex gap-3 sm:col-span-3">
                        <button type="submit" class="btn btn-primary" data-action="save-contact">{{ $contactId !== null ? __('common.save') : __('common.add') }}</button>
                        @if ($contactId !== null)
                            <button type="button" wire:click="resetContact" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                        @endif
                    </div>
                </form>
            </div>
        @endif
    </x-tabs>
</div>
