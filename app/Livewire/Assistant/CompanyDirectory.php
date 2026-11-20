<?php

namespace App\Livewire\Assistant;

use App\Enums\Locale;
use App\Models\CompanyContact;
use App\Models\CompanyLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Telegram assistant > Locations and contacts: our own places (names, addresses and working hours
 * in uz/ru/en) and the contacts that may be given out by topic. Only public and active rows are
 * ever told to an outside person, so "hide" takes a row away from the bot without deleting it.
 * Gate `manageAssistantKnowledge`.
 */
#[Layout('layouts.app')]
class CompanyDirectory extends Component
{
    public const LOCATION_KINDS = ['office', 'showroom', 'service_center', 'warehouse'];

    public const CONTACT_TOPICS = ['sales', 'service', 'accounting', 'delivery', 'general'];

    private const LANGUAGES = ['uz', 'ru', 'en'];

    #[Url(except: 'locations')]
    public string $tab = 'locations';

    public ?int $locationId = null;

    /** @var array{kind: string, names: array<string, string>, addresses: array<string, string>, working_hours: array<string, string>, phone: string, email: string, map_url: string, is_public: bool, is_active: bool, sort_order: string} */
    public array $location = [];

    public ?int $contactId = null;

    /** @var array{company_location_id: string, topic: string, name: string, positions: array<string, string>, phone: string, email: string, telegram_username: string, is_public: bool, is_active: bool, sort_order: string} */
    public array $contact = [];

    public function mount(): void
    {
        $this->authorize('manageAssistantKnowledge');

        $this->tab = in_array($this->tab, ['locations', 'contacts'], true) ? $this->tab : 'locations';
        $this->resetLocation();
        $this->resetContact();
    }

    public function updatedTab(): void
    {
        $this->tab = in_array($this->tab, ['locations', 'contacts'], true) ? $this->tab : 'locations';
        $this->resetErrorBag();
    }

    /**
     * @return Collection<int, CompanyLocation>
     */
    #[Computed]
    public function locations(): Collection
    {
        return CompanyLocation::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, CompanyContact>
     */
    #[Computed]
    public function contacts(): Collection
    {
        return CompanyContact::query()->with('location')->orderBy('sort_order')->orderBy('id')->get();
    }

    public function resetLocation(): void
    {
        $this->locationId = null;
        $this->location = [
            'kind' => 'office', 'names' => $this->perLanguage(null), 'addresses' => $this->perLanguage(null), 'working_hours' => $this->perLanguage(null),
            'phone' => '', 'email' => '', 'map_url' => '', 'is_public' => true, 'is_active' => true, 'sort_order' => '0',
        ];
        $this->resetErrorBag();
    }

    public function editLocation(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');
        $row = CompanyLocation::query()->findOrFail($id);

        $this->locationId = $row->id;
        $this->location = [
            'kind' => (string) $row->kind, 'names' => $this->perLanguage($row->names), 'addresses' => $this->perLanguage($row->addresses), 'working_hours' => $this->perLanguage($row->working_hours),
            'phone' => (string) $row->phone, 'email' => (string) $row->email, 'map_url' => (string) $row->map_url,
            'is_public' => $row->is_public, 'is_active' => $row->is_active, 'sort_order' => (string) $row->sort_order,
        ];
        $this->resetErrorBag();
    }

    public function saveLocation(): void
    {
        $this->authorize('manageAssistantKnowledge');

        $rules = [
            'location.kind' => ['required', 'string', 'max:30', Rule::in($this->locationKinds())],
            'location.phone' => ['nullable', 'string', 'max:32'],
            'location.email' => ['nullable', 'email', 'max:255'],
            'location.map_url' => ['nullable', 'url:http,https', 'max:500'],
            'location.is_public' => ['boolean'],
            'location.is_active' => ['boolean'],
            'location.sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ];
        $names = [
            'location.kind' => __('kb.fields.kind'), 'location.phone' => __('kb.fields.phone'), 'location.email' => __('kb.fields.email'),
            'location.map_url' => __('kb.fields.map_url'), 'location.sort_order' => __('kb.fields.sort_order'),
        ];

        foreach (self::LANGUAGES as $language) {
            $rules['location.names.'.$language] = ['required', 'string', 'max:160'];
            $rules['location.addresses.'.$language] = ['nullable', 'string', 'max:500'];
            $rules['location.working_hours.'.$language] = ['nullable', 'string', 'max:500'];
            $names['location.names.'.$language] = __('kb.fields.name_in', ['language' => Locale::from($language)->label()]);
            $names['location.addresses.'.$language] = __('kb.fields.address_in', ['language' => Locale::from($language)->label()]);
            $names['location.working_hours.'.$language] = __('kb.fields.working_hours_in', ['language' => Locale::from($language)->label()]);
        }

        $this->validate($rules, [], $names);

        $row = $this->locationId === null ? new CompanyLocation : CompanyLocation::query()->findOrFail($this->locationId);
        $row->fill([
            'kind' => $this->location['kind'],
            'names' => $this->trimmed($this->location['names']),
            'addresses' => $this->filled($this->location['addresses']),
            'working_hours' => $this->filled($this->location['working_hours']),
            'phone' => $this->orNull($this->location['phone']),
            'email' => $this->orNull($this->location['email']),
            'map_url' => $this->orNull($this->location['map_url']),
            'is_public' => (bool) $this->location['is_public'],
            'is_active' => (bool) $this->location['is_active'],
            'sort_order' => (int) $this->location['sort_order'],
        ])->save();

        $this->resetLocation();
        unset($this->locations, $this->contacts);
        session()->flash('status', __('kb.directory.saved'));
    }

    /** Show or hide a location for outside people (`is_public`). */
    public function toggleLocationPublic(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');
        $row = CompanyLocation::query()->findOrFail($id);
        $row->update(['is_public' => ! $row->is_public]);
        unset($this->locations);
    }

    public function deleteLocation(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');
        CompanyLocation::query()->findOrFail($id)->delete();

        if ($this->locationId === $id) {
            $this->resetLocation();
        }

        unset($this->locations, $this->contacts);
        session()->flash('status', __('kb.directory.deleted'));
    }

    public function resetContact(): void
    {
        $this->contactId = null;
        $this->contact = [
            'company_location_id' => '', 'topic' => 'sales', 'name' => '', 'positions' => $this->perLanguage(null), 'phone' => '', 'email' => '',
            'telegram_username' => '', 'is_public' => true, 'is_active' => true, 'sort_order' => '0',
        ];
        $this->resetErrorBag();
    }

    public function editContact(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');
        $row = CompanyContact::query()->findOrFail($id);

        $this->contactId = $row->id;
        $this->contact = [
            'company_location_id' => (string) $row->company_location_id, 'topic' => (string) $row->topic, 'name' => (string) $row->name,
            'positions' => $this->perLanguage($row->positions), 'phone' => (string) $row->phone, 'email' => (string) $row->email,
            'telegram_username' => (string) $row->telegram_username, 'is_public' => $row->is_public, 'is_active' => $row->is_active, 'sort_order' => (string) $row->sort_order,
        ];
        $this->resetErrorBag();
    }

    public function saveContact(): void
    {
        $this->authorize('manageAssistantKnowledge');
        $this->contact['telegram_username'] = ltrim(trim((string) $this->contact['telegram_username']), '@');

        $rules = [
            'contact.company_location_id' => ['nullable', 'integer', Rule::exists('company_locations', 'id')],
            'contact.topic' => ['required', 'string', 'max:30', Rule::in($this->contactTopics())],
            'contact.name' => ['required', 'string', 'max:255'],
            'contact.phone' => ['nullable', 'string', 'max:32'],
            'contact.email' => ['nullable', 'email', 'max:255'],
            'contact.telegram_username' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_]+$/'],
            'contact.is_public' => ['boolean'],
            'contact.is_active' => ['boolean'],
            'contact.sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ];
        $names = [
            'contact.company_location_id' => __('kb.fields.location'), 'contact.topic' => __('kb.fields.topic'), 'contact.name' => __('kb.fields.contact_name'),
            'contact.phone' => __('kb.fields.phone'), 'contact.email' => __('kb.fields.email'), 'contact.telegram_username' => __('kb.fields.telegram_username'),
            'contact.sort_order' => __('kb.fields.sort_order'),
        ];

        foreach (self::LANGUAGES as $language) {
            $rules['contact.positions.'.$language] = ['nullable', 'string', 'max:160'];
            $names['contact.positions.'.$language] = __('kb.fields.position_in', ['language' => Locale::from($language)->label()]);
        }

        $this->validate($rules, [], $names);

        $row = $this->contactId === null ? new CompanyContact : CompanyContact::query()->findOrFail($this->contactId);
        $row->fill([
            'company_location_id' => $this->contact['company_location_id'] !== '' ? (int) $this->contact['company_location_id'] : null,
            'topic' => $this->contact['topic'],
            'name' => trim($this->contact['name']),
            'positions' => $this->filled($this->contact['positions']),
            'phone' => $this->orNull($this->contact['phone']),
            'email' => $this->orNull($this->contact['email']),
            'telegram_username' => $this->orNull($this->contact['telegram_username']),
            'is_public' => (bool) $this->contact['is_public'],
            'is_active' => (bool) $this->contact['is_active'],
            'sort_order' => (int) $this->contact['sort_order'],
        ])->save();

        $this->resetContact();
        unset($this->contacts);
        session()->flash('status', __('kb.directory.saved'));
    }

    /** Show or hide a contact for outside people (`is_public`). */
    public function toggleContactPublic(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');
        $row = CompanyContact::query()->findOrFail($id);
        $row->update(['is_public' => ! $row->is_public]);
        unset($this->contacts);
    }

    public function deleteContact(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');
        CompanyContact::query()->findOrFail($id)->delete();

        if ($this->contactId === $id) {
            $this->resetContact();
        }

        unset($this->contacts);
        session()->flash('status', __('kb.directory.deleted'));
    }

    /**
     * Known kinds plus the kind of the row being edited (rows created elsewhere keep theirs).
     *
     * @return list<string>
     */
    public function locationKinds(): array
    {
        $current = $this->locationId !== null ? (string) CompanyLocation::query()->whereKey($this->locationId)->value('kind') : '';

        return array_values(array_unique(array_filter([...self::LOCATION_KINDS, $current])));
    }

    /**
     * @return list<string>
     */
    public function contactTopics(): array
    {
        $current = $this->contactId !== null ? (string) CompanyContact::query()->whereKey($this->contactId)->value('topic') : '';

        return array_values(array_unique(array_filter([...self::CONTACT_TOPICS, $current])));
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, string>
     */
    private function perLanguage(?array $values): array
    {
        $result = [];

        foreach (self::LANGUAGES as $language) {
            $value = $values[$language] ?? '';
            $result[$language] = is_scalar($value) ? (string) $value : '';
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function trimmed(array $values): array
    {
        return array_map(fn (mixed $value): string => trim((string) $value), $this->perLanguage($values));
    }

    /**
     * Per-language texts without the empty ones; null when nothing is entered.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>|null
     */
    private function filled(array $values): ?array
    {
        $kept = array_filter($this->trimmed($values), fn (string $value): bool => $value !== '');

        return $kept === [] ? null : $kept;
    }

    private function orNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    public function render(): View
    {
        return view('livewire.assistant.company-directory', ['languages' => Locale::cases()])->title(__('kb.directory.title'));
    }
}
