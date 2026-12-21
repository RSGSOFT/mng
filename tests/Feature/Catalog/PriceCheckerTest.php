<?php

namespace Tests\Feature\Catalog;

use App\Livewire\Catalog\Items\Show;
use App\Livewire\PriceChecker\Screen;
use App\Livewire\Settings\PriceCheckerDesign;
use App\Livewire\Settings\PriceCheckerDevices;
use App\Models\Item;
use App\Models\PriceCheckerDevice;
use App\Models\User;
use App\Support\Labels\QrCode;
use App\Support\Money;
use App\Support\PriceChecker\KioskDesign;
use App\Support\PriceChecker\KioskItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PriceCheckerTest extends TestCase
{
    use RefreshDatabase;

    public function test_qr_code_has_the_size_and_fixed_patterns_of_its_version(): void
    {
        // Byte mode, level M: 14 bytes fit version 1 (21 modules), 15 need version 2 (25 modules).
        $this->assertCount(21, QrCode::matrix(str_repeat('a', 14)));
        $this->assertCount(25, QrCode::matrix(str_repeat('a', 15)));
        $this->assertCount(57, QrCode::matrix(str_repeat('a', QrCode::MAX_BYTES)));

        $matrix = QrCode::matrix('https://crm.example.test/price-checker/'.str_repeat('aB3x', 8));
        $size = count($matrix);
        $finder = [true, true, true, true, true, true, true];

        $this->assertSame($finder, array_slice($matrix[0], 0, 7));
        $this->assertSame($finder, array_slice($matrix[0], $size - 7));
        $this->assertSame($finder, array_slice($matrix[$size - 1], 0, 7));
        $this->assertFalse($matrix[7][0], 'separator under the top left finder');
        $this->assertTrue($matrix[$size - 8][8], 'the dark module');

        for ($i = 8; $i < $size - 8; $i++) {
            $this->assertSame($i % 2 === 0, $matrix[6][$i], 'timing row at '.$i);
        }
    }

    public function test_qr_code_refuses_texts_that_do_not_fit_and_renders_svg(): void
    {
        $this->assertFalse(QrCode::canEncode(''));
        $this->assertNull(QrCode::svg(str_repeat('a', QrCode::MAX_BYTES + 1)));
        $this->assertStringStartsWith('<svg', (string) QrCode::svg('hello'));
        $this->assertStringContainsString('viewBox="0 0 29 29"', (string) QrCode::svg('hello'));
    }

    public function test_price_is_grouped_and_shows_decimals_only_when_needed(): void
    {
        $this->assertSame(['whole' => "4\u{00A0}850\u{00A0}000", 'fraction' => null, 'currency' => 'UZS'], KioskItem::price(Money::of(485000000, 'UZS')));
        $this->assertSame(['whole' => '12', 'fraction' => '50', 'currency' => 'USD'], KioskItem::price(Money::of(1250, 'USD')));
        $this->assertNull(KioskItem::price(null));
    }

    public function test_the_screen_opens_only_with_the_link_of_a_switched_on_device(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        $off = PriceCheckerDevice::factory()->inactive()->create();

        $this->get($device->url())->assertOk()->assertSee('data-pc-idle', false)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($off->url())->assertNotFound();
        $this->get(route('price-checker.show', ['token' => str_repeat('x', 32)]))->assertNotFound();
        $this->get(route('price-checker.show', ['token' => 'short']))->assertNotFound();

        $device->refresh();
        $this->assertNotNull($device->activated_at);
        $this->assertSame('online', $device->status());
        $this->assertSame('off', $off->status());
    }

    public function test_scanning_a_barcode_shows_the_item_and_its_price(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        $item = Item::factory()->priced('4850000', 'UZS', true)->create(['name' => 'Trade scale 15 kg', 'barcode' => '4780012345678', 'sku' => 'SC-15']);

        Livewire::test(Screen::class, ['token' => $device->token])
            ->assertSet('state', 'idle')
            ->set('code', '4780012345678')
            ->call('lookup')
            ->assertSet('state', 'found')
            ->assertSet('itemId', $item->id)
            ->assertSet('code', '')
            ->assertSee('Trade scale 15 kg')
            ->assertSee("4\u{00A0}850\u{00A0}000")
            ->assertSeeHtml('data-pc-price')
            ->set('code', 'SC-15')
            ->call('lookup')
            ->assertSet('state', 'found')
            ->call('clear')
            ->assertSet('state', 'idle')
            ->assertDontSee('Trade scale 15 kg');
    }

    public function test_unknown_codes_and_items_that_are_not_sold_are_not_found(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        Item::factory()->inactive()->priced('100', 'UZS')->create(['barcode' => '111222333']);

        Livewire::test(Screen::class, ['token' => $device->token])
            ->set('code', '111222333')
            ->call('lookup')
            ->assertSet('state', 'missing')
            ->assertSeeHtml('data-pc-missing')
            ->set('code', 'no-such-code')
            ->call('lookup')
            ->assertSet('state', 'missing')
            ->assertSee('no-such-code');
    }

    public function test_an_item_without_a_price_asks_to_see_a_consultant(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        Item::factory()->create(['barcode' => '999000111', 'sale_price_minor' => null, 'sale_currency' => null]);

        Livewire::test(Screen::class, ['token' => $device->token])
            ->set('code', '999000111')
            ->call('lookup')
            ->assertSet('state', 'found')
            ->assertSeeHtml('data-pc-no-price')
            ->assertDontSeeHtml('data-pc-price');
    }

    public function test_a_screen_stops_answering_when_its_device_is_switched_off_or_gets_a_new_code(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        Item::factory()->priced('100', 'UZS')->create(['barcode' => '555666777']);
        $screen = Livewire::test(Screen::class, ['token' => $device->token]);
        $oldUrl = $device->url();

        $device->issueToken();

        $screen->set('code', '555666777')->call('lookup')->assertSet('state', 'off')->assertSeeHtml('data-pc-off');
        $this->get($oldUrl)->assertNotFound();
        $this->get($device->refresh()->url())->assertOk();
    }

    public function test_language_and_idle_title_follow_the_design(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        KioskDesign::save([...KioskDesign::defaults(), 'locale' => 'ru', 'title_ru' => 'Проверьте цену здесь']);

        Livewire::test(Screen::class, ['token' => $device->token])
            ->assertSet('locale', 'ru')
            ->assertSee('Проверьте цену здесь')
            ->call('useLocale', 'en')
            ->assertSee('Scan the barcode to see the price');
    }

    public function test_a_scan_never_reads_stock(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        Item::factory()->priced('100', 'UZS')->create(['barcode' => '321321321']);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        Livewire::test(Screen::class, ['token' => $device->token])->set('code', '321321321')->call('lookup')->assertSet('state', 'found');

        $this->assertNotEmpty($queries);
        $this->assertSame([], array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'item_stocks'))));
        $this->assertArrayNotHasKey('show_stock', KioskDesign::current());
    }

    public function test_the_item_web_link_is_shown_as_a_qr_code_only_when_the_item_has_one(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        $url = 'https://shop.example.test/scales/sc-15?a=1&b=2';
        Item::factory()->priced('100', 'UZS')->create(['barcode' => '111000111', 'web_url' => $url]);
        Item::factory()->priced('100', 'UZS')->create(['barcode' => '222000222', 'web_url' => null]);

        $screen = Livewire::test(Screen::class, ['token' => $device->token])
            ->set('code', '111000111')
            ->call('lookup')
            ->assertSeeHtml('data-pc-link')
            ->assertSeeHtml((string) QrCode::svg($url));

        $screen->set('code', '222000222')->call('lookup')->assertSet('state', 'found')->assertDontSeeHtml('data-pc-link');

        // Also without pictures on the screen.
        KioskDesign::save([...KioskDesign::defaults(), 'show_image' => false]);
        $screen->set('code', '111000111')->call('lookup')->assertSeeHtml('data-pc-link')->assertDontSeeHtml('class="pc-photo"');
    }

    public function test_the_web_link_is_typed_on_the_item_page_and_checked(): void
    {
        $this->actingAs(User::factory()->manager()->create());
        $item = Item::factory()->create();
        $page = Livewire::test(Show::class, ['item' => $item]);

        foreach (['javascript:alert(1)', 'ftp://example.test/a', 'not a link', 'https://example.test/'.str_repeat('a', QrCode::MAX_BYTES)] as $refused) {
            $page->set('web_url', $refused)->call('saveLocalFields')->assertHasErrors('web_url');
        }

        $this->assertNull($item->refresh()->web_url);

        $page->set('web_url', ' https://example.test/item ')->call('saveLocalFields')->assertHasNoErrors();
        $this->assertSame('https://example.test/item', $item->refresh()->web_url);

        $page->set('web_url', '')->call('saveLocalFields')->assertHasNoErrors();
        $this->assertNull($item->refresh()->web_url);
    }

    public function test_only_administrators_manage_devices_and_see_the_activation_qr_code(): void
    {
        $this->actingAs(User::factory()->operator()->create())->get(route('settings.price-checkers'))->assertForbidden();
        $this->get(route('settings.price-checker-design'))->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('settings.price-checkers'))->assertOk();

        $component = Livewire::test(PriceCheckerDevices::class)
            ->set('name', 'Showroom entrance')
            ->set('location', 'Hall 1')
            ->call('create')
            ->assertHasNoErrors();

        $device = PriceCheckerDevice::query()->sole();
        $this->assertSame('waiting', $device->status());
        $this->assertSame(64, strlen($device->token_hash));
        $this->assertNotSame($device->token, $device->getRawOriginal('token'), 'the link is stored encrypted');

        $component->assertSet('showing', $device->id)->assertSeeHtml('data-activation-qr')->assertSee($device->url());

        $oldToken = $device->token;
        $component->call('renew', $device->id);
        $this->assertNotSame($oldToken, $device->refresh()->token);

        $component->call('toggle', $device->id)->assertDontSeeHtml('data-activation-qr');
        $this->assertFalse($device->refresh()->is_active);

        $component->call('delete', $device->id);
        $this->assertDatabaseCount('price_checker_devices', 0);
    }

    public function test_the_design_is_saved_and_unreadable_colours_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('settings.price-checker-design'))->assertOk()->assertSee('data-preview="found"', false);

        Livewire::test(PriceCheckerDesign::class)
            ->call('applyPreset', 'dark')
            ->set('design.reset_seconds', 25)
            ->set('design.show_barcode', true)
            ->set('design.title_en', 'Check a price')
            ->call('save')
            ->assertHasNoErrors();

        $design = KioskDesign::current();
        $this->assertSame('#0f1115', $design['background']);
        $this->assertSame(25, $design['reset_seconds']);
        $this->assertTrue($design['show_barcode']);
        $this->assertSame('Check a price', KioskDesign::title($design, 'en'));
        $this->assertStringContainsString('--pc-reset:25s', KioskDesign::cssVariables($design));

        Livewire::test(PriceCheckerDesign::class)
            ->set('design.text', '#101010')
            ->call('save')
            ->assertHasErrors('contrast');
        $this->assertSame('#ffffff', KioskDesign::current()['text']);

        Livewire::test(PriceCheckerDesign::class)
            ->set('design.accent', 'red')
            ->set('design.reset_seconds', 500)
            ->call('save')
            ->assertHasErrors(['design.accent', 'design.reset_seconds']);
    }

    public function test_item_pictures_are_served_only_to_a_switched_on_device(): void
    {
        $this->get(route('price-checker.image', ['token' => str_repeat('x', 32), 'image' => '00000000-0000-0000-0000-000000000000']))->assertNotFound();
    }
}
