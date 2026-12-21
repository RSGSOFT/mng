<?php

namespace Tests\Feature\Offers;

use App\Enums\OfferStatus;
use App\Enums\UserRole;
use App\Livewire\Offers\Builder;
use App\Livewire\Offers\Index;
use App\Livewire\Offers\Show;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsOffers;
use Tests\TestCase;

/**
 * Spec 05 section 4.1: visibility scopes (own + own customers' for sales, department for
 * heads, all for manager/finance/admin), read-only roles, and no IDOR on any offer route or
 * Livewire action.
 */
class OfferPolicyTest extends TestCase
{
    use BuildsOffers, RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function offerRoutes(): array
    {
        return ['show' => ['offers.show'], 'edit' => ['offers.edit'], 'print' => ['offers.print']];
    }

    #[DataProvider('offerRoutes')]
    public function test_a_person_without_offer_rights_cannot_open_an_offer(string $route): void
    {
        $owner = User::factory()->operator()->create();
        $intruder = User::factory()->cashier()->create();
        $offer = $this->draftOffer($owner);

        $this->actingAs($intruder)->get(route($route, $offer))->assertForbidden();
        $this->actingAs($owner)->get(route($route, $offer))->assertOk();
    }

    public function test_livewire_actions_are_refused_without_the_right(): void
    {
        $owner = User::factory()->operator()->create();
        $intruder = User::factory()->cashier()->create();
        ['offer' => $offer, 'lines' => $lines] = $this->fixtureOffer($owner);

        Livewire::actingAs($intruder)->test(Show::class, ['offer' => $offer])->assertForbidden();
        Livewire::actingAs($intruder)->test(Builder::class, ['offer' => $offer])->assertForbidden();

        // A component mounted by the owner cannot be driven by someone else: every action re-authorises.
        $builder = Livewire::actingAs($owner)->test(Builder::class, ['offer' => $offer]);
        $this->actingAs($intruder);
        $builder->call('removeLine', $lines['fixed']->id)->assertForbidden();

        $show = Livewire::actingAs($owner)->test(Show::class, ['offer' => $offer]);
        $this->actingAs($intruder);
        $show->set('channel', 'email')->call('send')->assertForbidden();

        $this->assertNotNull($lines['fixed']->fresh());
        $this->assertSame(OfferStatus::Draft, $offer->fresh()->status);
    }

    public function test_operators_see_and_edit_every_offer(): void
    {
        $operator = User::factory()->operator()->create();
        $mine = $this->draftOffer($operator);
        $theirs = $this->draftOffer(User::factory()->operator()->create());

        Livewire::actingAs($operator)->test(Index::class)->assertSee($mine->number)->assertSee($theirs->number);
        $this->assertTrue($operator->can('view', $theirs));
        $this->assertTrue($operator->can('update', $theirs));
    }

    public function test_finance_and_admin_read_only_and_the_manager_does_everything(): void
    {
        $rep = User::factory()->operator()->create();
        $offer = $this->draftOffer($rep);

        $finance = User::factory()->financist()->create();
        $this->assertTrue($finance->can('view', $offer));
        $this->assertTrue($finance->can('print', $offer));
        $this->assertFalse($finance->can('update', $offer));
        $this->assertFalse($finance->can('create', Offer::class));

        $admin = User::factory()->admin()->create();
        $this->assertTrue($admin->can('view', $offer));
        $this->assertFalse($admin->can('update', $offer));
        $this->assertFalse($admin->can('cancel', $offer));
        $this->assertFalse($admin->can('create', Offer::class));

        foreach ([User::factory()->manager()->create(), User::factory()->roles(UserRole::Admin, UserRole::Manager)->create()] as $user) {
            $this->assertTrue($user->can('view', $offer));
            $this->assertTrue($user->can('update', $offer));
            $this->assertTrue($user->can('cancel', $offer));
            $this->assertTrue($user->can('create', Offer::class));
        }
    }

    public function test_withdrawing_a_sent_offer_needs_a_manager(): void
    {
        $rep = User::factory()->operator()->create();
        $offer = Offer::factory()->ownedBy($rep)->status(OfferStatus::Sent)->create();

        $this->assertFalse($rep->can('cancel', $offer));
        $this->assertTrue(User::factory()->manager()->create()->can('cancel', $offer));
        $this->assertTrue($rep->can('recordDecision', $offer));
        $this->assertTrue($rep->can('revise', $offer));
    }

    public function test_staff_without_offer_rights_cannot_open_offers(): void
    {
        $logistics = User::factory()->exportManager()->create();

        $this->actingAs($logistics)->get(route('offers.index'))->assertForbidden();
    }
}
