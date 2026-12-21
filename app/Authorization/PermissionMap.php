<?php

namespace App\Authorization;

use App\Enums\DataScope;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads config/permissions.php: which data scope a user has for an ability. A user may hold several
 * roles; the widest grant of any of them wins. Roles are the only source of rights, for the admin too.
 * Policies combine the scope with record facts (owner); list queries use applyScope(). Rules that
 * protect the data for every user (sealed bids, maker != checker, own account) stay in the policies
 * and actions.
 */
final class PermissionMap
{
    /**
     * Widest scope granted for the ability, or null when denied.
     */
    public static function scopeFor(User $user, string $ability): ?DataScope
    {
        if (! $user->isInternal() || ! $user->is_active) {
            return null;
        }

        // Ability names contain dots, so they cannot be read with config() dot notation.
        $grants = config('permissions.abilities', [])[$ability] ?? null;

        if (! is_array($grants)) {
            return null;
        }

        $scope = null;

        foreach ($grants as $role => $value) {
            if ($user->hasRole(UserRole::from((string) $role))) {
                $scope = DataScope::widest($scope, DataScope::from($value));
            }
        }

        return $scope;
    }

    public static function allows(User $user, string $ability): bool
    {
        return self::scopeFor($user, $ability) !== null;
    }

    /**
     * Whether the ability covers a record owned by $ownerId.
     */
    public static function allowsFor(User $user, string $ability, ?int $ownerId): bool
    {
        return match (self::scopeFor($user, $ability)) {
            DataScope::All => true,
            DataScope::Own, DataScope::Linked => $ownerId !== null && $ownerId === $user->id,
            null => false,
        };
    }

    /**
     * Restrict a query to the records the user may access for the ability.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function applyScope(Builder $query, User $user, string $ability, string $ownerColumn = 'owner_id'): Builder
    {
        $column = $query->qualifyColumn($ownerColumn);

        return match (self::scopeFor($user, $ability)) {
            DataScope::All => $query,
            DataScope::Own, DataScope::Linked => $query->where($column, $user->id),
            null => $query->whereRaw('1 = 0'),
        };
    }
}
