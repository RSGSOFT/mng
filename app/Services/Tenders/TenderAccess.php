<?php

namespace App\Services\Tenders;

use App\Authorization\PermissionMap;
use App\Models\Tender;
use App\Models\TenderBid;
use App\Models\User;

/**
 * Record-level tender rights shared by policies and actions (Spec 03 4.10, BR-T.5; Spec 08
 * BR-B.4): who manages a tender and who may read sealed bid content. Before opening everyone, the
 * admin included, reads only the bid versions they entered themselves.
 */
class TenderAccess
{
    /**
     * Edit, submit, publish, invite, answer questions, enter bids, evaluate and propose awards:
     * the owner and whoever the create ability covers for that owner; unowned requests can be taken
     * by anyone allowed to create tenders of the type.
     */
    public static function canManage(User $user, Tender $tender): bool
    {
        $ability = 'tenders.'.$tender->type->value.'.create';

        if ($tender->owner_id === null) {
            return PermissionMap::allows($user, $ability);
        }

        return PermissionMap::allowsFor($user, $ability, $tender->owner_id);
    }

    /**
     * Bid amounts, lines and attachments (BR-T.5, AC-21): before opening only the employee who
     * entered that bid version; after opening users with `tenders.view_bids` who may see the tender,
     * and committee members who declared no conflict of interest.
     */
    public static function canViewBidContent(User $user, TenderBid $bid): bool
    {
        if (! $user->isInternal() || ! $user->is_active) {
            return false;
        }

        $tender = $bid->tender;

        if (! $tender->isOpened()) {
            return $bid->entered_by !== null && $bid->entered_by === $user->id;
        }

        return self::canViewOpenedBids($user, $tender);
    }

    public static function canViewOpenedBids(User $user, Tender $tender): bool
    {
        if (! $tender->isOpened()) {
            return false;
        }

        $member = $tender->committee()->where('user_id', $user->id)->first();

        if ($member !== null) {
            return $member->coi_declared_at !== null;
        }

        // Seeing the tender already limits export managers to transport tenders.
        return PermissionMap::allows($user, 'tenders.view_bids') && Tender::query()->whereKey($tender->id)->visibleTo($user)->exists();
    }
}
