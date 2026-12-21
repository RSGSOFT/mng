<?php

namespace Tests\Feature\Service;

use App\Actions\Service\ManageServiceTicket;
use App\Enums\AssetSource;
use App\Livewire\Service\Assets;
use App\Livewire\Service\AssetShow;
use App\Livewire\Service\Tickets;
use App\Livewire\Service\TicketShow;
use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Services\Equipment\AssetRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Spec 09 §7 (user decision 2026-10-20): sales read the service tickets and equipment of the
 * customers they own (sales head: department) — list and detail, no manage actions; other owners'
 * records are neither listed nor openable (IDOR).
 */
class SalesServiceAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: CustomerAsset, 1: ServiceTicket}
     */
    private function ticketFor(User $owner, string $serial): array
    {
        $customer = Customer::factory()->create(['owner_id' => $owner->id, 'name' => 'Client of '.$owner->name]);
        $asset = app(AssetRegister::class)->register($customer, ['serial' => $serial, 'model_name' => 'Printer'], $owner, AssetSource::StaffRegistered);
        $ticket = app(ManageServiceTicket::class)->open($asset, ['problem' => 'Paper jam'], $owner, 'staff');

        return [$asset, $ticket];
    }

    public function test_operators_see_every_ticket_and_equipment_without_manage_actions(): void
    {
        $rep = User::factory()->operator()->create(['name' => 'Rep A']);
        $other = User::factory()->operator()->create(['name' => 'Rep B']);
        [$ownAsset, $ownTicket] = $this->ticketFor($rep, 'SRV-001');
        [$foreignAsset, $foreignTicket] = $this->ticketFor($other, 'SRV-002');

        Livewire::actingAs($rep)->test(Tickets::class)->set('queue', 'all')->assertSee($ownTicket->number)->assertSee($foreignTicket->number);
        Livewire::actingAs($rep)->test(Assets::class)->assertSee('SRV-001')->assertSee('SRV-002');

        $this->actingAs($rep)->get(route('service.tickets.show', $ownTicket))->assertOk();
        $this->actingAs($rep)->get(route('service.tickets.show', $foreignTicket))->assertOk();
        $this->actingAs(User::factory()->cashier()->create())->get(route('service.assets.show', $foreignAsset))->assertForbidden();

        Livewire::actingAs($rep)->test(TicketShow::class, ['ticket' => $ownTicket])
            ->assertViewHas('canManage', false)
            ->set('target', 'accepted')->call('moveTicket')->assertForbidden();
        Livewire::actingAs($rep)->test(AssetShow::class, ['asset' => $ownAsset])->assertViewHas('canManage', false);
        $this->assertFalse($rep->can('manage', $ownTicket));
    }

    public function test_the_manager_works_on_all_tickets_and_the_admin_only_looks(): void
    {
        $member = User::factory()->operator()->create();
        [, $ticket] = $this->ticketFor($member, 'SRV-101');

        $this->assertTrue(User::factory()->manager()->create()->can('manage', $ticket));

        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(Tickets::class)->set('queue', 'all')->assertSee($ticket->number);
        $this->assertFalse($admin->can('manage', $ticket));
        $this->actingAs($member)->get(route('dashboard'))->assertOk()->assertDontSee(__('dashboard.tiles.service_overdue'));
    }
}
