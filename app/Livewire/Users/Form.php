<?php

namespace App\Livewire\Users;

use App\Actions\Users\AssignUserDepartment;
use App\Actions\Users\AssignUserRoles;
use App\Enums\Locale;
use App\Enums\UserRole;
use App\Enums\UserType;
use App\Models\Department;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Form extends Component
{
    #[Locked]
    public ?int $userId = null;

    /** Realm of the edited user. New users created here are always internal (portal users are invited). */
    #[Locked]
    public string $type = 'internal';

    public string $name = '';

    public string $email = '';

    /** @var list<string> Role values; empty = no rights yet. */
    public array $roles = [];

    public string $phone = '';

    public string $position = '';

    /** Default language for the CRM (users.locale): sign-in, notifications, e-mails, Telegram. */
    public string $locale = 'uz';

    /** Primary department; memberships in further departments are managed on the Departments page. */
    public ?int $departmentId = null;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->authorize('update', $user);

            $this->userId = $user->id;
            $this->type = $user->type->value;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->roles = array_column($user->roles(), 'value');
            $this->phone = (string) $user->phone;
            $this->position = (string) $user->position;
            $this->locale = ($user->locale ?? Locale::default())->value;

            $this->departmentId = $user->department_id;

            return;
        }

        $this->authorize('create', User::class);
    }

    public function isEditing(): bool
    {
        return $this->userId !== null;
    }

    public function isInternal(): bool
    {
        return $this->type === UserType::Internal->value;
    }

    public function canChangeRoles(): bool
    {
        return ! $this->isEditing() || auth()->user()->can('changeRole', $this->editedUser());
    }

    /**
     * Active departments, plus the one the person is already in.
     *
     * @return Collection<int, Department>
     */
    protected function departments(): Collection
    {
        $currentId = $this->isEditing() ? $this->editedUser()->department_id : null;

        return Department::query()
            ->where(fn ($query) => $query->where('is_active', true)->when($currentId !== null, fn ($q) => $q->orWhere('id', $currentId)))
            ->orderBy('sort_order')
            ->get();
    }

    protected function editedUser(): User
    {
        return User::findOrFail($this->userId);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $internal = $this->isInternal();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique(User::class, 'email')->ignore($this->userId),
            ],
            'roles' => ['array'],
            'roles.*' => ['string', 'distinct', Rule::enum(UserRole::class)],
            'phone' => ['nullable', 'string', 'max:32'],
            'position' => ['nullable', 'string', 'max:120'],
            'locale' => ['required', Rule::enum(Locale::class)],
            'departmentId' => [
                $internal ? 'required' : 'nullable', 'integer',
                Rule::in($this->departments()->modelKeys()),
            ],
            'password' => [
                $this->isEditing() || ! $internal ? 'nullable' : 'required',
                'string', 'confirmed', Password::defaults(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'roles' => __('users.roles_label'),
            'roles.*' => __('users.roles_label'),
            'phone' => __('users.phone'),
            'position' => __('users.position'),
            'locale' => __('users.locale'),
            'departmentId' => __('users.department'),
        ];
    }

    public function save(): void
    {
        $this->email = mb_strtolower(trim($this->email));

        if ($this->isEditing()) {
            $user = $this->editedUser();
            $this->authorize('update', $user);
        } else {
            $this->authorize('create', User::class);
        }

        $validated = $this->validate();

        $roles = $this->isInternal() ? array_map(UserRole::from(...), array_values($validated['roles'])) : [];
        $rolesChanged = ! $this->isEditing() || array_diff(array_column($user->roles(), 'value'), $validated['roles']) !== [] || array_diff($validated['roles'], array_column($user->roles(), 'value')) !== [];

        if ($this->isEditing() && $this->isInternal() && $rolesChanged) {
            $this->authorize('changeRole', $user);
        }

        $user = DB::transaction(function () use ($validated, $roles): User {
            $attributes = [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => filled($validated['phone']) ? trim($validated['phone']) : null,
                'position' => filled($validated['position']) ? trim($validated['position']) : null,
                'locale' => $validated['locale'],
            ];

            if ($this->isEditing()) {
                $user = $this->editedUser()->fill($attributes);

                if (filled($validated['password'])) {
                    $user->password = $validated['password'];
                }

                $user->save();
            } else {
                $user = User::create([
                    ...$attributes,
                    'type' => UserType::Internal,
                    'password' => $validated['password'],
                    'is_active' => true,
                ]);
            }

            if ($this->isInternal()) {
                app(AssignUserRoles::class)->handle($user, $roles);
            }

            if ($this->isInternal()) {
                app(AssignUserDepartment::class)->handle($user, Department::query()->findOrFail($validated['departmentId']));
            }

            return $user;
        });

        session()->flash('status', __($this->isEditing() ? 'users.updated' : 'users.created', ['name' => $user->name]));

        $this->redirectRoute('users.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.users.form', [
            'roleOptions' => UserRole::options(),
            'departments' => $this->departments(),
        ])->title($this->isEditing() ? __('users.edit') : __('users.new'));
    }
}
