<?php

namespace Database\Seeders;

use App\Enums\KbArticleKind;
use App\Enums\KbArticleStatus;
use App\Models\CellStock;
use App\Models\CompanyContact;
use App\Models\CompanyLocation;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\KbArticle;
use App\Models\LabelTemplate;
use App\Models\PriceCheckerDevice;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseCell;
use App\Services\Stock\CellStorage;
use App\Support\Labels\LabelLayout;
use App\Support\Quantity;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dev/demo data for the showroom and assistant features: warehouse cells with some goods in them
 * (Spec 06 section 33), price checker devices (section 34), a default price tag template, and the
 * knowledge base, location and contacts the Telegram assistant answers from. Idempotent; rows a
 * user changed are left alone. Phones and addresses are fictional. Never runs in production.
 */
class ShowroomDemoSeeder extends Seeder
{
    /** Cells of the first demo warehouse; the last one is switched off. */
    public const CELL_CODES = ['A-01-01', 'A-01-02', 'A-01-03', 'A-02-01', 'B-01-01', 'B-01-02', 'B-02-01', 'C-01-01'];

    public const SWITCHED_OFF_CELL = 'C-01-01';

    /**
     * Non-serialized demo items put away into cells: [cell code, SKU, quantity]. Part of the stock
     * stays without a cell on purpose, so the "Not placed" list has rows.
     */
    private const PLACEMENTS = [
        ['A-01-01', '00-00002001', '40'],
        ['A-01-02', '00-00002001', '30'],
        ['B-01-01', '00-00003003', '61'],
        ['B-01-02', '00-00004002', '50'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Skipping showroom and assistant demo data in production.');

            return;
        }

        DB::transaction(function (): void {
            $this->seedCells();
            $this->seedPriceCheckers();
            $this->seedLabelTemplate();
            $this->seedKnowledgeBase();
            $this->seedDirectory();
        });
    }

    /**
     * Cells and put-away go through CellStorage, so codes, the stock rules and the movement log are
     * the same as on the screens. Nothing here changes a stock total.
     */
    private function seedCells(): void
    {
        $warehouse = Warehouse::query()->where('is_active', true)->orderBy('id')->first();

        if ($warehouse === null) {
            $this->command?->warn('No warehouse yet: run CatalogDemoSeeder first. Cells are skipped.');

            return;
        }

        $storage = app(CellStorage::class);
        $stockManager = $this->user('stock@crm.test');
        $created = $storage->createCells($warehouse, self::CELL_CODES, $stockManager)['created'];

        if (in_array(self::SWITCHED_OFF_CELL, $created, true)) {
            $storage->find($warehouse->id, self::SWITCHED_OFF_CELL)?->update(['is_active' => false, 'note' => 'Demo: shelf under repair']);
        }

        foreach (self::PLACEMENTS as [$code, $sku, $quantity]) {
            $cell = $storage->find($warehouse->id, $code);
            $item = Item::query()->where('sku', $sku)->where('is_serialized', false)->first();

            if ($cell === null || $item === null || ! $cell->is_active || CellStock::query()->where('cell_id', $cell->id)->where('item_id', $item->id)->exists()) {
                continue;
            }

            if (bccomp($quantity, $this->unplacedQuantity($warehouse, $item), Quantity::SCALE) <= 0) {
                $storage->addQuantity($cell, $item, $quantity, $stockManager);
            }
        }
    }

    /**
     * The 1C quantity of the item in the warehouse minus what already lies in its cells.
     */
    private function unplacedQuantity(Warehouse $warehouse, Item $item): string
    {
        $onHand = (string) (ItemStock::query()->where('warehouse_id', $warehouse->id)->where('item_id', $item->id)->value('quantity') ?? '0');
        $inCells = (string) CellStock::query()
            ->where('item_id', $item->id)
            ->whereIn('cell_id', WarehouseCell::query()->where('warehouse_id', $warehouse->id)->select('id'))
            ->sum('quantity');

        return bcsub($onHand, $inCells, Quantity::SCALE);
    }

    /**
     * Two devices: one already opened by its screen, one still waiting for activation.
     * The model issues the secret link itself.
     */
    private function seedPriceCheckers(): void
    {
        $admin = $this->user('admin@crm.test');

        $entrance = PriceCheckerDevice::query()->firstOrCreate(
            ['name' => 'Showroom, entrance'],
            ['location' => 'Hall 1, left wall', 'is_active' => true, 'created_by' => $admin?->id],
        );

        if ($entrance->wasRecentlyCreated) {
            $entrance->markSeen('127.0.0.1');
        }

        PriceCheckerDevice::query()->firstOrCreate(
            ['name' => 'Showroom, cash desk'],
            ['location' => 'Hall 2, next to the cash desk', 'is_active' => true, 'created_by' => $admin?->id],
        );
    }

    /**
     * No template is created by the application itself; without one the print screen is empty.
     */
    private function seedLabelTemplate(): void
    {
        if (LabelTemplate::query()->exists()) {
            return;
        }

        LabelTemplate::query()->create([
            'name' => 'Price tag 58 × 40 mm',
            'width_mm' => 58,
            'height_mm' => 40,
            'elements' => LabelLayout::starter(58, 40),
            'is_default' => true,
            'created_by' => $this->user('manager@crm.test')?->id,
        ]);
    }

    /**
     * Published customer articles, one row per language; ru and en point to the uz original.
     */
    private function seedKnowledgeBase(): void
    {
        $manager = $this->user('manager@crm.test');

        foreach ($this->articles() as $article) {
            $original = null;

            foreach (['uz', 'ru', 'en'] as $locale) {
                [$title, $body, $keywords] = $article[$locale];

                $row = KbArticle::withTrashed()->firstOrCreate(
                    ['locale' => $locale, 'title' => $title],
                    [
                        'kind' => $article['kind'],
                        'translation_of_id' => $original?->id,
                        'audience' => KbArticle::AUDIENCE_CUSTOMER,
                        'status' => KbArticleStatus::Published,
                        'body' => $body,
                        'keywords' => $keywords,
                        'created_by' => $manager?->id,
                        'updated_by' => $manager?->id,
                        'published_by' => $manager?->id,
                        'published_at' => now(),
                    ],
                );

                $original ??= $row;
            }
        }
    }

    /**
     * One public showroom and two public contacts, only while the directory is empty.
     */
    private function seedDirectory(): void
    {
        $location = CompanyLocation::query()->orderBy('id')->first();

        if ($location === null) {
            $location = CompanyLocation::query()->create([
                'kind' => 'showroom',
                'names' => ['uz' => 'Namuna shourumi (demo)', 'ru' => 'Демо-шоурум', 'en' => 'Demo showroom'],
                'addresses' => [
                    'uz' => 'Toshkent sh., Namuna ko‘chasi, 1-uy (demo manzil)',
                    'ru' => 'г. Ташкент, ул. Образцовая, дом 1 (демо-адрес)',
                    'en' => '1 Sample street, Tashkent (demo address)',
                ],
                'phone' => '+998710000001',
                'email' => 'showroom@rsg.test',
                'working_hours' => [
                    'uz' => 'Du-Sha 09:00-18:00, yakshanba dam olish kuni',
                    'ru' => 'Пн-Сб 09:00-18:00, воскресенье выходной',
                    'en' => 'Mon-Sat 09:00-18:00, closed on Sunday',
                ],
                'is_public' => true,
                'is_active' => true,
                'sort_order' => 10,
            ]);
        }

        if (CompanyContact::query()->exists()) {
            return;
        }

        CompanyContact::query()->create([
            'company_location_id' => $location->id,
            'topic' => 'sales',
            'name' => 'Demo Sotuvchi',
            'positions' => ['uz' => 'Savdo menejeri', 'ru' => 'Менеджер по продажам', 'en' => 'Sales manager'],
            'phone' => '+998900000002',
            'email' => 'sales@rsg.test',
            'languages' => ['uz', 'ru', 'en'],
            'is_public' => true,
            'is_active' => true,
            'sort_order' => 10,
        ]);

        CompanyContact::query()->create([
            'company_location_id' => $location->id,
            'topic' => 'service',
            'name' => 'Demo Usta',
            'positions' => ['uz' => 'Servis muhandisi', 'ru' => 'Сервисный инженер', 'en' => 'Service engineer'],
            'phone' => '+998900000003',
            'email' => 'service@rsg.test',
            'languages' => ['uz', 'ru'],
            'is_public' => true,
            'is_active' => true,
            'sort_order' => 20,
        ]);
    }

    private function user(string $email): ?User
    {
        return User::query()->where('email', $email)->first();
    }

    /**
     * Demo answers; each language is [title, body, keywords].
     *
     * @return list<array{kind: KbArticleKind, uz: array{string, string, string}, ru: array{string, string, string}, en: array{string, string, string}}>
     */
    private function articles(): array
    {
        return [
            [
                'kind' => KbArticleKind::Faq,
                'uz' => ['Yetkazib berish', 'Toshkent shahri bo‘ylab buyurtmani to‘lovdan keyin 1-2 ish kunida yetkazamiz. Viloyatlarga transport kompaniyasi orqali 3-5 ish kunida jo‘natamiz. Tovarni shourumdan o‘zingiz olib ketishingiz ham mumkin. Yetkazish narxini menejer buyurtma bo‘yicha aytadi.', 'yetkazib berish, dostavka, olib ketish, viloyat, muddat'],
                'ru' => ['Доставка', 'По Ташкенту доставляем заказ за 1-2 рабочих дня после оплаты. В регионы отправляем транспортной компанией за 3-5 рабочих дней. Товар можно забрать самому из шоурума. Стоимость доставки менеджер называет по заказу.', 'доставка, самовывоз, регионы, сроки, привезти'],
                'en' => ['Delivery', 'In Tashkent we deliver an order within 1-2 working days after payment. To the regions we send it with a transport company within 3-5 working days. You can also pick the goods up from the showroom. The manager tells the delivery cost for your order.', 'delivery, shipping, pick-up, regions, how long'],
            ],
            [
                'kind' => KbArticleKind::Policy,
                'uz' => ['Kafolat', 'Uskunalarga sotilgan kundan boshlab 12 oy kafolat beriladi. Kafolat seriya raqami bo‘yicha tekshiriladi, shuning uchun seriya raqamini va xarid hujjatini saqlang. Mexanik shikast, suv tekkan yoki o‘zboshimchalik bilan ochilgan uskuna kafolatga kirmaydi.', 'kafolat, garantiya, seriya raqami, muddat'],
                'ru' => ['Гарантия', 'На оборудование действует гарантия 12 месяцев со дня продажи. Гарантию проверяем по серийному номеру, поэтому сохраняйте серийный номер и документ о покупке. Гарантия не действует при механических повреждениях, попадании воды и самостоятельном вскрытии.', 'гарантия, гарантийный срок, серийный номер'],
                'en' => ['Warranty', 'Equipment has a 12-month warranty from the day of sale. We check the warranty by the serial number, so keep the serial number and the purchase document. The warranty does not cover mechanical damage, water damage or units opened by the owner.', 'warranty, guarantee, serial number, period'],
            ],
            [
                'kind' => KbArticleKind::Faq,
                'uz' => ['To‘lov usullari', 'Tashkilotlar shartnoma va hisob-faktura asosida pul o‘tkazish yo‘li bilan to‘laydi. Jismoniy shaxslar shourumda naqd pul yoki bank kartasi (Uzcard, Humo) bilan to‘lashi mumkin. To‘lov so‘mda qabul qilinadi.', 'to‘lov, pul o‘tkazish, naqd, karta, Uzcard, Humo, hisob'],
                'ru' => ['Способы оплаты', 'Организации платят перечислением по договору и счёту. Физические лица могут оплатить в шоуруме наличными или банковской картой (Uzcard, Humo). Оплата принимается в сумах.', 'оплата, перечисление, наличные, карта, Uzcard, Humo, счёт'],
                'en' => ['Payment methods', 'Companies pay by bank transfer under an agreement and an invoice. Private customers can pay in the showroom in cash or by bank card (Uzcard, Humo). Payment is accepted in UZS.', 'payment, bank transfer, cash, card, Uzcard, Humo, invoice'],
            ],
            [
                'kind' => KbArticleKind::Faq,
                'uz' => ['Ish vaqti', 'Shourum va ofis dushanbadan shanbagacha 09:00 dan 18:00 gacha ishlaydi. Yakshanba dam olish kuni. Bayram kunlari ish vaqti o‘zgarishi mumkin, kelishdan oldin aniqlab oling.', 'ish vaqti, soat nechida, dam olish kuni, grafik'],
                'ru' => ['Время работы', 'Шоурум и офис работают с понедельника по субботу с 09:00 до 18:00. Воскресенье выходной. В праздничные дни время работы может меняться, уточните перед визитом.', 'время работы, график, часы работы, выходной'],
                'en' => ['Working hours', 'The showroom and the office are open Monday to Saturday from 09:00 to 18:00. Sunday is a day off. Hours may change on public holidays, so please check before you come.', 'working hours, opening hours, schedule, day off'],
            ],
            [
                'kind' => KbArticleKind::Policy,
                'uz' => ['Tovarni qaytarish', 'Ishlatilmagan, qadog‘i butun tovarni xarid qilingan kundan boshlab 10 kun ichida qaytarish yoki almashtirish mumkin. Xarid hujjati kerak bo‘ladi. Nosoz tovar avval servis markazida tekshiriladi. Qaytarishni menejer rasmiylashtiradi.', 'qaytarish, almashtirish, vozvrat, pulni qaytarish'],
                'ru' => ['Возврат товара', 'Товар без следов использования и в целой упаковке можно вернуть или обменять в течение 10 дней со дня покупки. Нужен документ о покупке. Неисправный товар сначала проверяет сервисный центр. Возврат оформляет менеджер.', 'возврат, обмен, вернуть деньги, вернуть товар'],
                'en' => ['Returns', 'Unused goods in undamaged packaging can be returned or exchanged within 10 days from the day of purchase. The purchase document is needed. A faulty unit is first checked by the service centre. The manager registers the return.', 'return, exchange, refund, give back'],
            ],
            [
                'kind' => KbArticleKind::Troubleshooting,
                'uz' => ['Servis va ta’mirlash', 'Uskuna ishlamay qolsa, uning seriya raqamini va nosozlik tavsifini yuboring. Servis markazi so‘rovni ro‘yxatga oladi va muddatni aytadi. Kafolat davrida ta’mir bepul, kafolatdan keyin narx tashxisdan so‘ng aytiladi. Uskunani shourumga olib kelishingiz mumkin.', 'servis, ta’mirlash, remont, nosozlik, ishlamayapti'],
                'ru' => ['Сервис и ремонт', 'Если оборудование не работает, пришлите его серийный номер и описание неисправности. Сервисный центр зарегистрирует заявку и назовёт срок. В гарантийный срок ремонт бесплатный, после гарантии стоимость называют после диагностики. Оборудование можно привезти в шоурум.', 'сервис, ремонт, неисправность, не работает, сломался'],
                'en' => ['Service and repair', 'If a unit does not work, send its serial number and describe the fault. The service centre registers the request and tells you the time needed. Repair is free during the warranty; after it the price is told after diagnostics. You can bring the unit to the showroom.', 'service, repair, fault, not working, broken'],
            ],
        ];
    }
}
