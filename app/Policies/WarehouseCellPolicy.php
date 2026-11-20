<?php

namespace App\Policies;

use App\Authorization\PermissionMap;
use App\Models\User;
use App\Models\WarehouseCell;

/**
 * Warehouse cells (Spec 06 section 33): everyone who sees the stock module sees the cells and their
 * contents; the stock manager and the warehouse head set cells up and move goods between them.
 */
class WarehouseCellPolicy
{
    public function viewAny(User $user): bool
    {
        return PermissionMap::allows($user, 'stock.view');
    }

    public function view(User $user, WarehouseCell $cell): bool
    {
        return $this->viewAny($user);
    }

    /** Add cells, switch them on and off, edit the note. */
    public function manage(User $user): bool
    {
        return PermissionMap::allows($user, 'stock.receive');
    }

    /** Put goods into a cell, move them between cells, take them out. */
    public function move(User $user): bool
    {
        return PermissionMap::allows($user, 'stock.receive') || PermissionMap::allows($user, 'stock.deliver');
    }
}
