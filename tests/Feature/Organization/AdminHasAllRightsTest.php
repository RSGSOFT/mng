<?php

namespace Tests\Feature\Organization;

use App\Authorization\PermissionMap;
use App\Enums\DataScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 03 section 26 (user decision 2026-11-17, replaces DEC-10): an active internal admin has
 * every ability of config/permissions.php with scope `all`; an inactive admin has none.
 */
class AdminHasAllRightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_admin_has_every_ability_of_the_permission_map_with_scope_all(): void
    {
        $admin = User::factory()->admin()->create();
        $abilities = array_keys(config('permissions.abilities'));

        $this->assertNotEmpty($abilities);

        foreach ($abilities as $ability) {
            $this->assertSame(DataScope::All, PermissionMap::scopeFor($admin, $ability), "Admin lacks scope all for {$ability}.");
        }
    }

    public function test_an_inactive_admin_has_no_ability(): void
    {
        $admin = User::factory()->admin()->inactive()->create();

        foreach (array_keys(config('permissions.abilities')) as $ability) {
            $this->assertNull(PermissionMap::scopeFor($admin, $ability), "Inactive admin still has {$ability}.");
        }
    }

    public function test_abilities_missing_from_the_map_stay_denied_for_an_admin(): void
    {
        $this->assertNull(PermissionMap::scopeFor(User::factory()->admin()->create(), 'nothing.here'));
    }
}
