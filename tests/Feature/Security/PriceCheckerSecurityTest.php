<?php

namespace Tests\Feature\Security;

use App\Enums\SerialSource;
use App\Enums\SerialStatus;
use App\Livewire\PriceChecker\Screen;
use App\Livewire\Settings\PriceCheckerDesign;
use App\Livewire\Settings\PriceCheckerDevices;
use App\Models\Item;
use App\Models\ItemImage;
use App\Models\ItemSerial;
use App\Models\PriceCheckerDevice;
use App\Models\User;
use App\Support\PriceChecker\KioskDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Security review of the public price checker (Spec 06 sections 34 and 35): the secret device link,
 * what a scan may reveal, the picture route and the settings screens behind it.
 */
class PriceCheckerSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_locked_properties_of_the_screen_cannot_be_changed_by_the_visitor(): void
    {
        $device = PriceCheckerDevice::factory()->create();

        foreach (['token' => PriceCheckerDevice::factory()->create()->token, 'itemId' => 1, 'state' => 'found', 'scanned' => 'x', 'scans' => 9] as $property => $value) {
            try {
                Livewire::test(Screen::class, ['token' => $device->token])->set($property, $value);
                $this->fail("The {$property} property could be changed from the browser.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_a_serial_number_reveals_only_a_sellable_item_and_never_the_serial_record(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        $sold = Item::factory()->priced('100', 'UZS')->create(['name' => 'Scale on sale']);
        $hidden = Item::factory()->inactive()->priced('100', 'UZS')->create(['name' => 'Withdrawn scale']);
        $this->serialFor($sold, 'SN-OK-1');
        $this->serialFor($hidden, 'SN-HIDDEN-1');

        Livewire::test(Screen::class, ['token' => $device->token])
            ->set('code', 'sn-ok-1')
            ->call('lookup')
            ->assertSet('state', 'found')
            ->assertSee('Scale on sale')
            ->assertDontSee('SN-OK-1')
            ->set('code', 'SN-HIDDEN-1')
            ->call('lookup')
            ->assertSet('state', 'missing')
            ->assertDontSee('Withdrawn scale');
    }

    public function test_like_wildcards_and_overlong_codes_match_nothing(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        Item::factory()->priced('100', 'UZS')->create(['barcode' => '4780012345678', 'sku' => 'SC-15']);

        $screen = Livewire::test(Screen::class, ['token' => $device->token]);

        foreach (['%', '_', '478%', 'SC-1_', str_repeat('4', 5000)] as $code) {
            $screen->set('code', $code)->call('lookup')->assertSet('state', 'missing')->assertSet('itemId', null);
        }

        $this->assertSame(100, mb_strlen($screen->get('scanned')), 'the echoed code is cut to MAX_CODE');
    }

    public function test_scans_are_limited_per_device(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        Item::factory()->priced('100', 'UZS')->create(['barcode' => '4780012345678']);
        $screen = Livewire::test(Screen::class, ['token' => $device->token]);

        for ($scan = 0; $scan < 90; $scan++) {
            $screen->set('code', 'nothing-'.$scan)->call('lookup');
        }

        $screen->set('code', '4780012345678')->call('lookup')->assertSet('state', 'missing')->assertSet('itemId', null);
    }

    public function test_a_screen_whose_link_was_renewed_drops_the_shown_item_on_its_next_call(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        Item::factory()->priced('4850000', 'UZS')->create(['name' => 'Trade scale 15 kg', 'barcode' => '4780012345678']);

        $screen = Livewire::test(Screen::class, ['token' => $device->token])
            ->set('code', '4780012345678')
            ->call('lookup')
            ->assertSee('Trade scale 15 kg');

        $device->issueToken();

        $screen->call('heartbeat')->assertSet('state', 'off')->assertSet('itemId', null)->assertDontSee('Trade scale 15 kg')->assertSeeHtml('data-pc-off');
    }

    public function test_the_public_page_sends_no_referrer_no_store_noindex_and_no_framing(): void
    {
        $device = PriceCheckerDevice::factory()->create();

        $response = $this->get($device->url())->assertOk();
        $response->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $response->assertSee('<meta name="referrer" content="no-referrer">', false);
    }

    public function test_pictures_are_served_only_for_sellable_items_through_a_switched_on_device(): void
    {
        Storage::fake(ItemImage::DISK);
        $device = PriceCheckerDevice::factory()->create();
        $off = PriceCheckerDevice::factory()->inactive()->create();
        $onSale = $this->imageFor(Item::factory()->priced('100', 'UZS')->create(), 'items/a.jpg');
        $withdrawn = $this->imageFor(Item::factory()->inactive()->create(), 'items/b.jpg');
        $notJpeg = $this->imageFor(Item::factory()->create(), 'items/c.php');

        $this->get(route('price-checker.image', ['token' => $device->token, 'image' => $onSale->uuid]))
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('price-checker.image', ['token' => $off->token, 'image' => $onSale->uuid]))->assertNotFound();
        $this->get(route('price-checker.image', ['token' => $device->token, 'image' => $withdrawn->uuid]))->assertNotFound();
        $this->get(route('price-checker.image', ['token' => $device->token, 'image' => $notJpeg->uuid]))->assertNotFound();
        $this->get(route('price-checker.image', ['token' => $device->token, 'image' => '../../.env']))->assertNotFound();
    }

    public function test_settings_actions_refuse_users_without_the_permission(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        $token = $device->token;
        $admin = User::factory()->admin()->create();
        $sales = User::factory()->operator()->create();

        $calls = [
            [PriceCheckerDevices::class, 'show', [$device->id]],
            [PriceCheckerDevices::class, 'renew', [$device->id]],
            [PriceCheckerDevices::class, 'toggle', [$device->id]],
            [PriceCheckerDevices::class, 'delete', [$device->id]],
            [PriceCheckerDevices::class, 'create', []],
            [PriceCheckerDesign::class, 'save', []],
            [PriceCheckerDesign::class, 'applyPreset', ['dark']],
            [PriceCheckerDesign::class, 'restoreDefaults', []],
        ];

        foreach ($calls as [$component, $action, $arguments]) {
            $this->actingAs($admin);
            $screen = Livewire::test($component);

            if ($action === 'create') {
                $screen->set('name', 'Rogue');
            }

            $this->actingAs($sales);
            $screen->call($action, ...$arguments)->assertForbidden();
        }

        $device->refresh();
        $this->assertSame($token, $device->token);
        $this->assertTrue($device->is_active);
        $this->assertDatabaseCount('price_checker_devices', 1);
    }

    public function test_design_values_cannot_inject_css_or_html_into_the_screen(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $payload = 'red;}</style><script>alert(1)</script>';

        Livewire::test(PriceCheckerDesign::class)
            ->set('design.background', $payload)
            ->set('design.title_en', '<img src=x onerror=alert(1)>')
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertDontSeeHtml('<img src=x')
            ->call('save')
            ->assertHasErrors('design.background');

        KioskDesign::save([...KioskDesign::defaults(), 'background' => $payload, 'accent' => 'url(javascript:1)', 'title_en' => '"><script>alert(1)</script>', 'locale' => 'en']);
        $this->assertSame(KioskDesign::defaults()['background'], KioskDesign::current()['background']);

        $device = PriceCheckerDevice::factory()->create();
        $this->get($device->url())
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('javascript:', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    private function serialFor(Item $item, string $raw): ItemSerial
    {
        return ItemSerial::query()->create([
            'item_id' => $item->id,
            'serial_raw' => $raw,
            'serial_normalized' => strtoupper($raw),
            'status' => SerialStatus::Available,
            'source' => SerialSource::OpeningBalance,
            'received_at' => now(),
        ]);
    }

    private function imageFor(Item $item, string $path): ItemImage
    {
        Storage::disk(ItemImage::DISK)->put($path, 'jpeg-bytes');

        return ItemImage::query()->create([
            'item_id' => $item->id, 'position' => 0, 'path' => $path, 'medium_path' => $path, 'thumb_path' => $path,
            'width' => 10, 'height' => 10, 'size_bytes' => 10, 'sha256' => str_repeat('0', 64),
        ]);
    }

    public function test_a_replaced_link_shows_nothing_more_when_the_language_is_switched(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        Item::factory()->priced('100', 'UZS')->create(['name' => 'Hidden after renewal', 'barcode' => '777888999']);

        $screen = Livewire::test(Screen::class, ['token' => $device->token])
            ->set('code', '777888999')
            ->call('lookup')
            ->assertSet('state', 'found');

        $device->issueToken();

        $screen->call('useLocale', 'en')
            ->assertSet('state', 'off')
            ->assertDontSee('Hidden after renewal')
            ->assertDontSeeHtml('data-pc-price');
    }
}
