<?php

namespace App\Livewire\Settings;

use App\Models\Setting;
use App\Services\Dalion\DalionConnection;
use App\Services\Dalion\DalionException;
use App\Services\Dalion\DalionGateway;
use App\Services\Dalion\DalionSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Settings > 1C connection (administrators). Card 1: the OData address, the service login and its
 * password (write-only: an empty field keeps the saved one; the saved password never reaches the
 * browser), with a "Check" that tests the typed values. Card 2: the company-wide references chosen
 * from live 1C lists: sell and purchase price category, main warehouse, firm, currency. The saved
 * choices stay visible as text when 1C does not answer.
 */
#[Layout('layouts.app')]
class Dalion extends Component
{
    /** Choice field => the 1C list it is picked from. */
    public const CHOICE_LISTS = [
        'price_category_sell' => 'price_categories',
        'price_category_purchase' => 'price_categories',
        'warehouse_main' => 'warehouses',
        'firm' => 'firms',
        'currency' => 'currencies',
    ];

    public string $url = '';

    public string $login = '';

    /** Only what the administrator has just typed; never filled from storage. */
    public string $password = '';

    /** Result of the last "Check": null (not checked), "ok" or "failed". */
    #[Locked]
    public ?string $checkState = null;

    #[Locked]
    public string $checkMessage = '';

    /** @var list<string> required 1C objects that are not published, by their 1C names */
    #[Locked]
    public array $checkMissing = [];

    /** @var array<string, list<array{id: string, name: string, code?: string}>> */
    #[Locked]
    public array $lists = ['price_categories' => [], 'warehouses' => [], 'firms' => [], 'currencies' => []];

    #[Locked]
    public bool $listsLoaded = false;

    #[Locked]
    public string $listsError = '';

    /** @var array<string, string> choice field => chosen 1C GUID ('' = nothing) */
    public array $choices = [];

    public function mount(DalionSettings $settings): void
    {
        $this->authorize('manage', Setting::class);

        $this->url = (string) $settings->url();
        $this->login = (string) $settings->login();
        $this->fillChoices($settings);
    }

    /** Test the values typed now (an empty password field means the saved password). */
    public function check(DalionSettings $settings, DalionGateway $gateway): void
    {
        $this->authorize('manage', Setting::class);
        $this->validateConnection($settings);

        try {
            $result = $gateway->ping($this->typedConnection($settings));
            $this->checkState = 'ok';
            $this->checkMessage = __('dalion.check.ok', ['count' => $result->published]);
            $this->checkMissing = $result->missingNames();
        } catch (DalionException $exception) {
            $this->checkState = 'failed';
            $this->checkMessage = $exception->getMessage();
            $this->checkMissing = [];
        }
    }

    public function saveConnection(DalionSettings $settings): void
    {
        $this->authorize('manage', Setting::class);
        $this->validateConnection($settings);

        $settings->saveConnection($this->url, $this->login, $this->password, auth()->user());

        $this->url = (string) $settings->url();
        $this->login = (string) $settings->login();
        $this->password = '';
        session()->flash('status', __('dalion.flash.connection_saved'));
    }

    /** Fill the five pick lists from 1C; on a failure the saved choices stay shown as text. */
    public function loadLists(DalionSettings $settings, DalionGateway $gateway): void
    {
        $this->authorize('manage', Setting::class);

        if (! $settings->isConfigured()) {
            return;
        }

        try {
            $this->lists = [
                'price_categories' => $gateway->priceCategories(),
                'warehouses' => $gateway->warehouses(),
                'firms' => $gateway->firms(),
                'currencies' => $gateway->currencies(),
            ];
            $this->listsLoaded = true;
            $this->listsError = '';
        } catch (DalionException $exception) {
            $this->listsLoaded = false;
            $this->listsError = $exception->getMessage();
        }
    }

    public function saveChoices(DalionSettings $settings): void
    {
        $this->authorize('manage', Setting::class);

        if (! $settings->isConfigured() || ! $this->listsLoaded) {
            $this->addError('choices', __('dalion.errors.lists_not_loaded'));

            return;
        }

        $saved = $settings->references();
        $rules = [];
        $attributes = [];

        foreach (self::CHOICE_LISTS as $field => $list) {
            $known = [...array_column($this->lists[$list], 'id'), (string) ($saved[$field]['id'] ?? '')];
            $rules['choices.'.$field] = [in_array($field, DalionSettings::REQUIRED_REFERENCES, true) ? 'required' : 'nullable', 'string', Rule::in(array_filter($known))];
            $attributes['choices.'.$field] = __('dalion.fields.'.$field);
        }

        $rules['choices.price_category_purchase'][] = 'different:choices.price_category_sell';

        $this->validate($rules, ['choices.price_category_purchase.different' => __('dalion.errors.same_price_category')], $attributes);

        $references = [];

        foreach (self::CHOICE_LISTS as $field => $list) {
            $id = (string) ($this->choices[$field] ?? '');
            $names = array_column($this->lists[$list], 'name', 'id');
            $references[$field] = $id === '' ? null : ['id' => $id, 'name' => $names[$id] ?? (string) ($saved[$field]['name'] ?? '')];
        }

        $settings->saveReferences($references, auth()->user());
        $this->fillChoices($settings);
        session()->flash('status', __('dalion.flash.choices_saved'));
    }

    public function render(DalionSettings $settings): View
    {
        return view('livewire.settings.dalion', [
            'configured' => $settings->isConfigured(),
            'complete' => $settings->isComplete(),
            'passwordSaved' => $settings->hasPassword(),
            'urlFromEnv' => $settings->urlFromEnv(),
            'saved' => $settings->references(),
        ])->title(__('dalion.title'));
    }

    private function fillChoices(DalionSettings $settings): void
    {
        foreach ($settings->references() as $field => $reference) {
            $this->choices[$field] = (string) ($reference['id'] ?? '');
        }
    }

    private function validateConnection(DalionSettings $settings): void
    {
        $this->url = DalionConnection::normalizeUrl($this->url);
        $this->login = trim($this->login);

        $this->validate([
            'url' => ['required', 'string', 'max:500', 'regex:/^https?:\/\/[^\s\/?#]+[^\s?#]*$/i'],
            'login' => ['required', 'string', 'max:255', 'not_regex:/:/'],
            'password' => [$settings->hasPassword() ? 'nullable' : 'required', 'string', 'max:255'],
        ], ['url.regex' => __('dalion.errors.bad_url'), 'login.not_regex' => __('dalion.errors.bad_login')], [
            'url' => __('dalion.fields.url'),
            'login' => __('dalion.fields.login'),
            'password' => __('dalion.fields.password'),
        ]);
    }

    private function typedConnection(DalionSettings $settings): DalionConnection
    {
        return $settings->connectionFor($this->url, $this->login, $this->password)
            ?? throw new DalionException('not_configured');
    }
}
