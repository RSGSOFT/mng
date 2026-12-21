<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One role held by one employee (`user_roles`). Written only by App\Actions\Users\AssignUserRoles.
 *
 * @property UserRole $role
 */
#[Fillable(['user_id', 'role'])]
class UserRoleAssignment extends Model
{
    protected $table = 'user_roles';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['role' => UserRole::class];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
