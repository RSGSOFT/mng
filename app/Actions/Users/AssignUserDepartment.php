<?php

namespace App\Actions\Users;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts an employee into their one department; a person who was in another department moves. The
 * department is a label and gives no rights. The move is written to the change log of the employee
 * and of both departments.
 */
class AssignUserDepartment
{
    public function handle(User $user, Department $department, string $errorKey = 'departmentId'): User
    {
        if (! $user->isInternal()) {
            throw ValidationException::withMessages([$errorKey => __('departments.errors.portal_user')]);
        }

        return DB::transaction(function () use ($user, $department): User {
            $previousId = User::query()->whereKey($user->id)->lockForUpdate()->value('department_id');

            if ($previousId !== null && (int) $previousId === $department->id) {
                return $user;
            }

            $previous = $previousId === null ? null : Department::withTrashed()->find($previousId);

            $user->forceFill(['department_id' => $department->id])->saveQuietly();
            $user->setRelation('department', $department);

            $previous?->logActivity('member_removed', ['old' => ['user' => $user->name]]);
            $department->logActivity('member_added', ['new' => ['user' => $user->name]]);
            $user->logActivity('department_changed', ['old' => ['department' => $previous?->displayName()], 'new' => ['department' => $department->displayName()]]);

            return $user;
        });
    }
}
