<?php

namespace Tests\Feature\Kb;

use App\Livewire\Assistant\CompanyDirectory;
use App\Models\CompanyContact;
use App\Models\CompanyLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Telegram assistant > Locations and contacts: who may open it, creating, editing, hiding and
 * removing our locations and the contacts the bot may give out.
 */
class CompanyDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_sales_rep_cannot_open_or_change_the_directory(): void
    {
        $location = CompanyLocation::factory()->create();
        $contact = CompanyContact::factory()->create();
        $manager = User::factory()->manager()->create();
        $rep = User::factory()->operator()->create();

        $this->actingAs($rep)->get(route('assistant.directory'))->assertForbidden();
        Livewire::test(CompanyDirectory::class)->assertForbidden();

        foreach (['toggleLocationPublic' => $location, 'deleteLocation' => $location, 'saveLocation' => null, 'toggleContactPublic' => $contact, 'deleteContact' => $contact, 'saveContact' => null] as $action => $row) {
            $page = Livewire::actingAs($manager)->test(CompanyDirectory::class);

            $this->actingAs($rep);
            $page->call($action, ...($row === null ? [] : [$row->id]))->assertForbidden();
        }

        $this->assertTrue($location->refresh()->is_public);
        $this->assertTrue($contact->refresh()->is_public);
    }

    public function test_a_location_is_created_with_texts_per_language(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('assistant.directory'))->assertOk();

        Livewire::test(CompanyDirectory::class)
            ->set('location.names', ['uz' => 'Bosh ofis', 'ru' => 'Главный офис', 'en' => 'Head office'])
            ->set('location.addresses', ['uz' => 'Toshkent, Amir Temur 1', 'ru' => 'Ташкент, Амира Темура 1', 'en' => ''])
            ->set('location.working_hours', ['uz' => 'Du-Sha 09:00-18:00', 'ru' => '', 'en' => ''])
            ->set('location.kind', 'showroom')
            ->set('location.phone', '+998711234567')
            ->set('location.email', 'office@example.test')
            ->set('location.map_url', 'https://maps.example.test/office')
            ->set('location.sort_order', '5')
            ->call('saveLocation')
            ->assertHasNoErrors()
            ->assertSee('Bosh ofis');

        $location = CompanyLocation::query()->sole();

        $this->assertSame(['uz' => 'Bosh ofis', 'ru' => 'Главный офис', 'en' => 'Head office'], $location->names);
        $this->assertSame(['uz' => 'Toshkent, Amir Temur 1', 'ru' => 'Ташкент, Амира Темура 1'], $location->addresses);
        $this->assertSame(['uz' => 'Du-Sha 09:00-18:00'], $location->working_hours);
        $this->assertSame(['showroom', '+998711234567', 'office@example.test', 'https://maps.example.test/office', 5], [$location->kind, $location->phone, $location->email, $location->map_url, $location->sort_order]);
        $this->assertTrue($location->is_public && $location->is_active);
    }

    public function test_a_location_needs_a_name_in_every_language_and_valid_links(): void
    {
        Livewire::actingAs(User::factory()->manager()->create())->test(CompanyDirectory::class)
            ->set('location.names', ['uz' => 'Bosh ofis', 'ru' => '', 'en' => ''])
            ->set('location.email', 'not-an-email')
            ->set('location.map_url', 'javascript:alert(1)')
            ->set('location.kind', 'castle')
            ->call('saveLocation')
            ->assertHasErrors(['location.names.ru', 'location.names.en', 'location.email', 'location.map_url', 'location.kind'])
            ->assertHasNoErrors(['location.names.uz']);

        $this->assertSame(0, CompanyLocation::query()->count());
    }

    public function test_a_location_is_edited_hidden_and_shown_again(): void
    {
        $location = CompanyLocation::factory()->create(['names' => ['uz' => 'Eski nom', 'ru' => 'Старое', 'en' => 'Old name']]);

        $page = Livewire::actingAs(User::factory()->manager()->create())->test(CompanyDirectory::class)
            ->call('editLocation', $location->id)
            ->assertSet('location.names.en', 'Old name')
            ->set('location.names.en', 'New name')
            ->set('location.is_active', false)
            ->call('saveLocation')
            ->assertHasNoErrors()
            ->assertSet('locationId', null);

        $location->refresh();
        $this->assertSame('New name', $location->names['en']);
        $this->assertFalse($location->is_active);
        $this->assertSame(1, CompanyLocation::query()->count());

        $page->call('toggleLocationPublic', $location->id);
        $this->assertFalse($location->refresh()->is_public);
        $this->assertSame(0, CompanyLocation::query()->answerable()->count());

        $page->call('toggleLocationPublic', $location->id);
        $this->assertTrue($location->refresh()->is_public);
    }

    public function test_a_contact_is_created_for_a_location(): void
    {
        $location = CompanyLocation::factory()->create();

        Livewire::actingAs(User::factory()->manager()->create())->test(CompanyDirectory::class)
            ->set('tab', 'contacts')
            ->set('contact.name', 'Aziz Karimov')
            ->set('contact.topic', 'service')
            ->set('contact.company_location_id', (string) $location->id)
            ->set('contact.positions', ['uz' => 'Servis muhandisi', 'ru' => 'Сервисный инженер', 'en' => ''])
            ->set('contact.phone', '+998901112233')
            ->set('contact.email', 'aziz@example.test')
            ->set('contact.telegram_username', '@aziz_service')
            ->set('contact.sort_order', '2')
            ->call('saveContact')
            ->assertHasNoErrors()
            ->assertSee('Aziz Karimov');

        $contact = CompanyContact::query()->sole();

        $this->assertSame(['Aziz Karimov', 'service', $location->id, '+998901112233', 'aziz@example.test', 'aziz_service', 2], [$contact->name, $contact->topic, $contact->company_location_id, $contact->phone, $contact->email, $contact->telegram_username, $contact->sort_order]);
        $this->assertSame(['uz' => 'Servis muhandisi', 'ru' => 'Сервисный инженер'], $contact->positions);
        $this->assertTrue($contact->is_public && $contact->is_active);
    }

    public function test_a_contact_needs_a_name_a_known_topic_and_an_existing_location(): void
    {
        Livewire::actingAs(User::factory()->manager()->create())->test(CompanyDirectory::class)
            ->set('contact.topic', 'gossip')
            ->set('contact.company_location_id', '999999')
            ->set('contact.telegram_username', 'bad name!')
            ->call('saveContact')
            ->assertHasErrors(['contact.name', 'contact.topic', 'contact.company_location_id', 'contact.telegram_username']);

        $this->assertSame(0, CompanyContact::query()->count());
    }

    public function test_a_contact_is_hidden_and_removed(): void
    {
        $contact = CompanyContact::factory()->create(['languages' => ['uz', 'ru']]);
        $page = Livewire::actingAs(User::factory()->manager()->create())->test(CompanyDirectory::class)->set('tab', 'contacts');

        $page->call('toggleContactPublic', $contact->id);
        $this->assertFalse($contact->refresh()->is_public);
        $this->assertSame(0, CompanyContact::query()->answerable()->count());

        $page->call('editContact', $contact->id)->set('contact.name', 'Renamed Person')->call('saveContact')->assertHasNoErrors();
        $contact->refresh();
        $this->assertSame(['Renamed Person', false, ['uz', 'ru']], [$contact->name, $contact->is_public, $contact->languages]);

        $page->call('deleteContact', $contact->id)->assertDontSee('Renamed Person');
        $this->assertModelMissing($contact);
    }

    public function test_removing_a_location_keeps_its_contacts(): void
    {
        $location = CompanyLocation::factory()->create();
        $contact = CompanyContact::factory()->create(['company_location_id' => $location->id]);

        Livewire::actingAs(User::factory()->manager()->create())->test(CompanyDirectory::class)->call('deleteLocation', $location->id);

        $this->assertModelMissing($location);
        $this->assertNull($contact->refresh()->company_location_id);
    }
}
