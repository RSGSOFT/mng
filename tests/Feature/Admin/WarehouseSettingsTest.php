<?php

namespace Tests\Feature\Admin;

use App\Livewire\Settings\Warehouse;
use App\Models\User;
use App\Support\BusinessSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Settings > Warehouse: the admin switch for new serial numbers at packing (Spec 06 BR-SN.6a).
 */
class WarehouseSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_switches_new_serials_at_packing_off_and_on(): void
    {
        $admin = User::factory()->admin()->create();
        $this->assertTrue(BusinessSettings::bool('serials.register_at_packing'), 'On by default.');

        $this->actingAs($admin)->get(route('settings.warehouse'))->assertOk()->assertSee(__('settings.warehouse.keys.serials__register_at_packing'));

        Livewire::actingAs($admin)->test(Warehouse::class)
            ->assertSet('switches.serials__register_at_packing', true)
            ->set('switches.serials__register_at_packing', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertFalse(BusinessSettings::bool('serials.register_at_packing'));

        Livewire::actingAs($admin)->test(Warehouse::class)
            ->set('switches.serials__register_at_packing', true)
            ->call('save');
        $this->assertTrue(BusinessSettings::bool('serials.register_at_packing'));
    }

    public function test_warehouse_staff_cannot_change_it(): void
    {
        $stockManager = User::factory()->warehouseOperator()->create();

        $this->actingAs($stockManager)->get(route('settings.warehouse'))->assertForbidden();
        Livewire::actingAs($stockManager)->test(Warehouse::class)->assertForbidden();
    }
}
