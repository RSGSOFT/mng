<?php

namespace Database\Factories;

use App\Enums\DepartmentRole;
use App\Enums\UserRole;
use App\Enums\UserType;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** An employee without a role would see nothing, so the default is an operator. */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if ($user->isInternal()) {
                $this->setRoles($user, [UserRole::Operator]);
            }
        });
    }

    /** Exactly these roles (the last call wins); no arguments: a new employee without any role. */
    public function roles(UserRole ...$roles): static
    {
        return $this->afterCreating(fn (User $user) => $this->setRoles($user, $roles));
    }

    public function role(UserRole $role): static
    {
        return $this->roles($role);
    }

    public function withoutRoles(): static
    {
        return $this->roles();
    }

    /**
     * @param  array<int, UserRole>  $roles
     */
    private function setRoles(User $user, array $roles): void
    {
        $user->roleAssignments()->delete();
        $user->roleAssignments()->createMany(array_map(fn (UserRole $role): array => ['role' => $role], $roles));
        $user->unsetRelation('roleAssignments');
    }

    public function admin(): static
    {
        return $this->role(UserRole::Admin);
    }

    public function manager(): static
    {
        return $this->role(UserRole::Manager);
    }

    public function director(): static
    {
        return $this->role(UserRole::Director);
    }

    /** Only the till: the usual "no rights in the back office" person in tests. */
    public function cashier(): static
    {
        return $this->role(UserRole::Cashier);
    }

    public function operator(): static
    {
        return $this->role(UserRole::Operator);
    }

    public function financist(): static
    {
        return $this->role(UserRole::Financist);
    }

    public function accountant(): static
    {
        return $this->role(UserRole::Accountant);
    }

    public function warehouseOperator(): static
    {
        return $this->role(UserRole::WarehouseOperator);
    }

    public function importManager(): static
    {
        return $this->role(UserRole::ImportManager);
    }

    public function exportManager(): static
    {
        return $this->role(UserRole::ExportManager);
    }

    public function serviceEngineer(): static
    {
        return $this->role(UserRole::ServiceEngineer);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * A customer/partner portal user: no global role, no password (Spec 03 DEC-5, DEC-9).
     */
    public function portal(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => UserType::Portal,
            'password' => null,
        ]);
    }

    /**
     * Membership in a seeded department (by code) or a given department, e.g. ->inDepartment('logistics', DepartmentRole::Head).
     */
    public function inDepartment(Department|string $department, DepartmentRole $role = DepartmentRole::Specialist, bool $primary = true): static
    {
        return $this->afterCreating(function (User $user) use ($department, $role, $primary): void {
            $model = $department instanceof Department ? $department : Department::query()->where('code', $department)->firstOrFail();

            $user->departments()->attach($model->id, ['role' => $role->value, 'is_primary' => $primary]);
            $user->unsetRelation('departments');
        });
    }
}
