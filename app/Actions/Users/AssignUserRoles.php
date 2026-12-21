<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sets the complete list of roles an employee holds (an empty list is allowed: the person then has
 * no rights). Portal users never hold a role. A change is written to the user's change log.
 */
class AssignUserRoles
{
    /**
     * @param  array<int, UserRole>  $roles
     */
    public function handle(User $user, array $roles): User
    {
        if ($roles !== [] && ! $user->isInternal()) {
            throw new InvalidArgumentException('Portal users cannot hold a role.');
        }

        $wanted = $this->ordered($roles);

        return DB::transaction(function () use ($user, $wanted): User {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $user->unsetRelation('roleAssignments');
            $current = $this->ordered($user->roles());

            if ($current !== $wanted) {
                $user->roleAssignments()->whereNotIn('role', $wanted)->delete();

                foreach (array_diff($wanted, $current) as $role) {
                    $user->roleAssignments()->create(['role' => $role]);
                }

                $user->unsetRelation('roleAssignments');
                $user->logActivity('role_changed', ['old' => ['roles' => $current], 'new' => ['roles' => $wanted]]);
            }

            return $user;
        });
    }

    /**
     * Role values once each, in the order of the enum.
     *
     * @param  array<int, UserRole>  $roles
     * @return list<string>
     */
    private function ordered(array $roles): array
    {
        return array_values(array_map(
            fn (UserRole $role): string => $role->value,
            array_filter(UserRole::cases(), fn (UserRole $role): bool => in_array($role, $roles, true)),
        ));
    }
}
