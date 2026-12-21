<?php

namespace Database\Seeders;

use App\Actions\Agreements\ManageAgreementBlocks;
use App\Actions\Agreements\ManageAgreementTemplates;
use App\Enums\AgreementBlockKind;
use App\Enums\AgreementKind;
use App\Enums\UserRole;
use App\Models\AgreementBlock;
use App\Models\AgreementTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Default content of the agreement constructor: the block library in Russian and Uzbek, taken
 * from the company's own supply contract (prepayment), with a second variant for the payment and
 * the delivery block, and the block-based templates "Договор поставки (предоплата)" for an order
 * and for a customer without an order. Idempotent (skips blocks and templates whose code exists);
 * created through the Actions so the lint runs. The Russian text keeps the wording of the
 * original contract, including its mix of «Продавец» and «Поставщик». Two things follow the
 * app's data instead: the city comes as the company profile stores it ("г. Ташкент"), and the
 * sentence ending with the Russian long date has no extra full stop ("… 2027 г.").
 */
class AgreementBlockSeeder extends Seeder
{
    /** @var list<string> */
    public const TEMPLATE_BLOCKS = ['preamble', 'subject', 'payment', 'delivery', 'quality', 'liability', 'force_majeure', 'disputes', 'other', 'signatures'];

    public function run(ManageAgreementBlocks $blocks, ManageAgreementTemplates $templates): void
    {
        $publisher = User::query()->withRole(UserRole::Financist)->first() ?? User::query()->orderBy('id')->first();

        if ($publisher === null) {
            return;
        }

        foreach ($this->blocks() as $code => $definition) {
            if (AgreementBlock::query()->where('code', $code)->exists()) {
                continue;
            }

            $block = $blocks->createBlock($code, $definition['kind'], $publisher);

            foreach ($definition['variants'] as $index => $texts) {
                foreach ($texts as $locale => $text) {
                    $blocks->saveVariant($block, null, [
                        'locale' => $locale,
                        'name' => $text['name'],
                        'title' => $text['title'] ?? null,
                        'body' => $text['body'],
                        'position' => $index + 1,
                        'is_default' => $index === 0,
                    ], $publisher);
                }
            }
        }

        $definitions = [
            'supply-prepayment' => ['name' => 'Договор поставки (предоплата)', 'kind' => AgreementKind::Order],
            'supply-prepayment-customer' => ['name' => 'Договор поставки (предоплата), без заказа', 'kind' => AgreementKind::Framework],
        ];

        foreach ($definitions as $code => $definition) {
            if (AgreementTemplate::query()->where('code', $code)->exists()) {
                continue;
            }

            $template = $templates->create($code, $definition['name'], $definition['kind'], $publisher);

            foreach (['ru', 'uz'] as $locale) {
                $templates->publish($templates->saveDraft($template, $locale, '', [], self::TEMPLATE_BLOCKS), $publisher);
            }
        }
    }

    /**
     * @return array<string, array{kind: AgreementBlockKind, variants: list<array<string, array{name: string, title?: string, body: string}>>}>
     */
    protected function blocks(): array
    {
        return [
            'preamble' => ['kind' => AgreementBlockKind::Plain, 'variants' => [[
                'ru' => ['name' => 'Преамбула', 'body' => <<<'TEXT'
<h1>ДОГОВОР № {{ agreement.number }}</h1>

{{ company.city }}
{{ agreement.date }}

{{ company.legal_name }} в лице {{ signatory.position }} {{ signatory.name }}, действующего на основании {{ signatory.basis }}, именуемое в дальнейшем «Продавец», с одной стороны, и {{ customer.legal_name }} в лице {{ customer.signatory_position }} {{ customer.signatory_name }}, действующего(ей) на основании {{ customer.signatory_basis }}, именуемое в дальнейшем «Покупатель», с другой стороны, заключили договор о нижеследующем:
TEXT],
                'uz' => ['name' => 'Muqaddima', 'body' => <<<'TEXT'
<h1>SHARTNOMA № {{ agreement.number }}</h1>

{{ company.city }}
{{ agreement.date }}

Keyingi o‘rinlarda «Sotuvchi» deb yuritiladigan {{ company.legal_name }} nomidan {{ signatory.basis }} asosida ish yurituvchi {{ signatory.position }} {{ signatory.name }} bir tomondan va keyingi o‘rinlarda «Xaridor» deb yuritiladigan {{ customer.legal_name }} nomidan {{ customer.signatory_basis }} asosida ish yurituvchi {{ customer.signatory_position }} {{ customer.signatory_name }} ikkinchi tomondan quyidagilar haqida shartnoma tuzdilar:
TEXT],
            ]]],

            'subject' => ['kind' => AgreementBlockKind::Numbered, 'variants' => [[
                'ru' => ['name' => 'Поставка товаров по перечню', 'title' => 'ПРЕДМЕТ ДОГОВОРА', 'body' => <<<'TEXT'
Поставщик обязуется предоставить на возмездной основе товары, указанные в пункте 1.2, а Покупатель принимает и оплачивает полную стоимость указанных товаров.

Перечень товаров:

{{ order.lines_table }}
TEXT],
                'uz' => ['name' => 'Ro‘yxat bo‘yicha tovarlar yetkazib berish', 'title' => 'SHARTNOMA PREDMETI', 'body' => <<<'TEXT'
Yetkazib beruvchi 1.2-bandda ko‘rsatilgan tovarlarni haq evaziga berish majburiyatini oladi, Xaridor esa ko‘rsatilgan tovarlarni qabul qiladi va ularning to‘liq qiymatini to‘laydi.

Tovarlar ro‘yxati:

{{ order.lines_table }}
TEXT],
            ]]],

            'payment' => ['kind' => AgreementBlockKind::Numbered, 'variants' => [
                [
                    'ru' => ['name' => '100% предоплата', 'title' => 'ПОРЯДОК РАСЧЕТОВ', 'body' => <<<'TEXT'
Условия оплаты: Предоплата в размере 100% от суммы настоящего Договора, что составляет: {{ order.total }} ({{ order.total_in_words }}, в т.ч. НДС: {{ order.vat }}) в течение 10 рабочих дней с момента подписания настоящего Договора. Датой фактической оплаты считается дата поступления денежных средств на расчетный счет Поставщика.
TEXT],
                    'uz' => ['name' => '100% oldindan to‘lov', 'title' => 'HISOB-KITOB TARTIBI', 'body' => <<<'TEXT'
To‘lov shartlari: ushbu Shartnoma summasining 100% miqdorida oldindan to‘lov, bu {{ order.total }} ({{ order.total_in_words }}, shu jumladan QQS: {{ order.vat }}) ni tashkil etadi, ushbu Shartnoma imzolangan paytdan boshlab 10 ish kuni ichida amalga oshiriladi. Pul mablag‘lari Yetkazib beruvchining hisob raqamiga kelib tushgan sana haqiqiy to‘lov sanasi hisoblanadi.
TEXT],
                ],
                [
                    'ru' => ['name' => 'Оплата после отгрузки (в течение N банковских дней)', 'title' => 'ПОРЯДОК РАСЧЕТОВ', 'body' => <<<'TEXT'
Условия оплаты: Оплата в течение {{ terms.payment_days }} банковских дней после отгрузки товара. Сумма настоящего Договора составляет: {{ order.total }} ({{ order.total_in_words }}, в т.ч. НДС: {{ order.vat }}). Датой фактической оплаты считается дата поступления денежных средств на расчетный счет Поставщика.
TEXT],
                    'uz' => ['name' => 'Yuklab jo‘natilgandan keyin to‘lov (N bank kuni ichida)', 'title' => 'HISOB-KITOB TARTIBI', 'body' => <<<'TEXT'
To‘lov shartlari: to‘lov tovar yuklab jo‘natilgandan keyin {{ terms.payment_days }} bank kuni ichida amalga oshiriladi. Ushbu Shartnoma summasi {{ order.total }} ({{ order.total_in_words }}, shu jumladan QQS: {{ order.vat }}) ni tashkil etadi. Pul mablag‘lari Yetkazib beruvchining hisob raqamiga kelib tushgan sana haqiqiy to‘lov sanasi hisoblanadi.
TEXT],
                ],
            ]],

            'delivery' => ['kind' => AgreementBlockKind::Numbered, 'variants' => [
                [
                    'ru' => ['name' => 'Самовывоз со склада Продавца', 'title' => 'УСЛОВИЯ ПОСТАВКИ', 'body' => $this->deliveryRu('Условия поставки: самовывоз — силами и средствами Покупателя со склада Продавца. Доставка осуществляется после получения 100% оплаты.')],
                    'uz' => ['name' => 'Sotuvchi omboridan olib ketish', 'title' => 'YETKAZIB BERISH SHARTLARI', 'body' => $this->deliveryUz('Yetkazib berish shartlari: olib ketish — Xaridorning kuchi va mablag‘lari hisobidan Sotuvchining omboridan. Yetkazib berish 100% to‘lov olingandan keyin amalga oshiriladi.')],
                ],
                [
                    'ru' => ['name' => 'Доставка силами Продавца', 'title' => 'УСЛОВИЯ ПОСТАВКИ', 'body' => $this->deliveryRu('Условия поставки: доставка силами и средствами Продавца по адресу: {{ order.delivery_address }}. Доставка осуществляется после получения 100% оплаты.')],
                    'uz' => ['name' => 'Sotuvchi kuchi bilan yetkazib berish', 'title' => 'YETKAZIB BERISH SHARTLARI', 'body' => $this->deliveryUz('Yetkazib berish shartlari: Sotuvchining kuchi va mablag‘lari hisobidan quyidagi manzilga yetkazib beriladi: {{ order.delivery_address }}. Yetkazib berish 100% to‘lov olingandan keyin amalga oshiriladi.')],
                ],
            ]],

            'quality' => ['kind' => AgreementBlockKind::Numbered, 'variants' => [[
                'ru' => ['name' => 'Приемка при отгрузке, гарантия 6 месяцев', 'title' => 'КАЧЕСТВО И ПРИЕМКА ТОВАРА', 'body' => <<<'TEXT'
Приемка по количеству и качеству производится на момент отгрузки товара. В случае выявления отклонений отгружаемого товара по количеству и качеству стороны составляют соответствующий акт, в противном случае товар считается принятым по количеству и качеству и претензии не принимаются.

Поставщик гарантирует качество поставленных по настоящему Договору товаров в течение 6 месяцев с момента передачи их Покупателю.
TEXT],
                'uz' => ['name' => 'Yuklab jo‘natishda qabul qilish, 6 oy kafolat', 'title' => 'TOVAR SIFATI VA UNI QABUL QILISH', 'body' => <<<'TEXT'
Miqdor va sifat bo‘yicha qabul qilish tovar yuklab jo‘natilayotgan paytda amalga oshiriladi. Yuklab jo‘natilayotgan tovarning miqdori va sifati bo‘yicha tafovutlar aniqlangan taqdirda tomonlar tegishli dalolatnoma tuzadilar, aks holda tovar miqdor va sifat bo‘yicha qabul qilingan hisoblanadi va e’tirozlar qabul qilinmaydi.

Yetkazib beruvchi ushbu Shartnoma bo‘yicha yetkazib berilgan tovarlarning sifatiga ular Xaridorga topshirilgan paytdan boshlab 6 oy davomida kafolat beradi.
TEXT],
            ]]],

            'liability' => ['kind' => AgreementBlockKind::Numbered, 'variants' => [[
                'ru' => ['name' => 'Пеня 0,4% в день, не более 10%', 'title' => 'ОТВЕТСТВЕННОСТЬ СТОРОН', 'body' => <<<'TEXT'
При несвоевременной оплате Покупатель уплачивает Продавцу пеню в размере 0,4% от суммы просроченного платежа за каждый день просрочки, но не более 10% суммы просроченного платежа.

В случае просрочки поставки или недопоставки продукции Продавец уплачивает Покупателю пеню в размере 0,4% от неисполненной части обязательств за каждый день просрочки, но не более 10% от стоимости недопоставленного товара.
TEXT],
                'uz' => ['name' => 'Kuniga 0,4% penya, ko‘pi bilan 10%', 'title' => 'TOMONLARNING JAVOBGARLIGI', 'body' => <<<'TEXT'
To‘lov o‘z vaqtida amalga oshirilmagan taqdirda Xaridor Sotuvchiga kechiktirilgan har bir kun uchun muddati o‘tgan to‘lov summasining 0,4% miqdorida, biroq muddati o‘tgan to‘lov summasining 10% dan ko‘p bo‘lmagan miqdorda penya to‘laydi.

Mahsulotni yetkazib berish kechiktirilgan yoki mahsulot to‘liq yetkazib berilmagan taqdirda Sotuvchi Xaridorga kechiktirilgan har bir kun uchun majburiyatlarning bajarilmagan qismining 0,4% miqdorida, biroq yetkazib berilmagan tovar qiymatining 10% dan ko‘p bo‘lmagan miqdorda penya to‘laydi.
TEXT],
            ]]],

            'force_majeure' => ['kind' => AgreementBlockKind::Numbered, 'variants' => [[
                'ru' => ['name' => 'Форс-мажор', 'title' => 'ФОРС-МАЖОР', 'body' => <<<'TEXT'
Стороны освобождаются от ответственности за частичное или неполное выполнение обязательств по настоящему Договору, если оно явилось следствием обстоятельств непреодолимой силы, а именно: стихийных бедствий, пожара, войн и т.п., или в связи с выходом в свет Правительственных документов, запрещающих те или иные действия сторон.
TEXT],
                'uz' => ['name' => 'Fors-major', 'title' => 'FORS-MAJOR', 'body' => <<<'TEXT'
Tomonlar ushbu Shartnoma bo‘yicha majburiyatlarni qisman yoki to‘liq bajarmaganlik uchun javobgarlikdan ozod qilinadilar, agar bu yengib bo‘lmaydigan kuch holatlari, ya’ni: tabiiy ofatlar, yong‘in, urushlar va shu kabilar oqibatida yoki tomonlarning u yoki bu harakatlarini taqiqlovchi Hukumat hujjatlari chiqishi munosabati bilan yuz bergan bo‘lsa.
TEXT],
            ]]],

            'disputes' => ['kind' => AgreementBlockKind::Numbered, 'variants' => [[
                'ru' => ['name' => 'Экономический суд города Ташкента', 'title' => 'РАЗРЕШЕНИЕ СПОРОВ', 'body' => <<<'TEXT'
Споры, вытекающие из договора, решаются путем переговоров. При недостижении согласия споры по настоящему договору рассматриваются в Экономическом суде города Ташкента.

Претензионный порядок разрешения споров не применяется.
TEXT],
                'uz' => ['name' => 'Toshkent shahri Iqtisodiy sudi', 'title' => 'NIZOLARNI HAL QILISH', 'body' => <<<'TEXT'
Shartnomadan kelib chiqadigan nizolar muzokaralar yo‘li bilan hal qilinadi. Kelishuvga erishilmagan taqdirda ushbu shartnoma bo‘yicha nizolar Toshkent shahri Iqtisodiy sudida ko‘rib chiqiladi.

Nizolarni hal qilishning talabnoma tartibi qo‘llanilmaydi.
TEXT],
            ]]],

            'other' => ['kind' => AgreementBlockKind::Numbered, 'variants' => [[
                'ru' => ['name' => 'Срок действия, изменения, экземпляры', 'title' => 'ДОПОЛНИТЕЛЬНЫЕ УСЛОВИЯ', 'body' => <<<'TEXT'
Настоящий договор вступает в силу с момента подписания его обеими сторонами и действует до {{ agreement.ends_on }}

Любые изменения и дополнения к настоящему договору действительны, если они совершены в письменной форме, скреплены печатями и подписаны уполномоченными на то представителями сторон.

Настоящий договор составлен в двух экземплярах, имеющих одинаковую юридическую силу.

Ни одна из сторон по настоящему Договору не может передать свои права и обязанности, вытекающие из Договора или связанные с его исполнением, третьим лицам без письменного на то согласия другой стороны.
TEXT],
                'uz' => ['name' => 'Amal qilish muddati, o‘zgartirishlar, nusxalar', 'title' => 'QO‘SHIMCHA SHARTLAR', 'body' => <<<'TEXT'
Ushbu shartnoma uni ikkala tomon imzolagan paytdan boshlab kuchga kiradi va {{ agreement.ends_on }} gacha amal qiladi.

Ushbu shartnomaga kiritiladigan har qanday o‘zgartirish va qo‘shimchalar yozma shaklda tuzilgan, muhrlar bilan tasdiqlangan va tomonlarning bunga vakolatli vakillari tomonidan imzolangan taqdirda haqiqiy hisoblanadi.

Ushbu shartnoma bir xil yuridik kuchga ega bo‘lgan ikki nusxada tuzilgan.

Ushbu Shartnoma bo‘yicha tomonlarning hech biri Shartnomadan kelib chiqadigan yoki uning ijrosi bilan bog‘liq o‘z huquq va majburiyatlarini boshqa tomonning yozma roziligisiz uchinchi shaxslarga o‘tkazishi mumkin emas.
TEXT],
            ]]],

            'signatures' => ['kind' => AgreementBlockKind::Plain, 'variants' => [[
                'ru' => ['name' => 'Реквизиты и подписи сторон', 'title' => 'РЕКВИЗИТЫ И ПОДПИСИ СТОРОН', 'body' => <<<'TEXT'
<table><tbody><tr>
<td><strong>Покупатель:</strong><br>{{ customer.legal_name }}<br>Адрес: {{ customer.address }}<br>Р/с: {{ customer_bank.account }}, {{ customer_bank.name }}<br>МФО: {{ customer_bank.mfo }}<br>ИНН: {{ customer.tax_id }}<br>ОКЭД: {{ customer.oked }}<br>Регистрационный код плательщика НДС: {{ customer.vat_code }}<br><br>_______________ / {{ customer.signatory_name }}<br>{{ customer.signatory_position }}</td>
<td><strong>Продавец:</strong><br>{{ company.legal_name }}<br>{{ company.address }}<br>ИНН: {{ company.tax_id }}<br>Тел: {{ company.phone }}<br>Расчетный счет: {{ company_bank.account }} в {{ company_bank.name }}<br>МФО: {{ company_bank.mfo }}<br>ОКЭД: {{ company.oked }}<br><br>_______________ / {{ signatory.name }}<br>{{ signatory.position }}</td>
</tr></tbody></table>
TEXT],
                'uz' => ['name' => 'Tomonlarning rekvizitlari va imzolari', 'title' => 'TOMONLARNING REKVIZITLARI VA IMZOLARI', 'body' => <<<'TEXT'
<table><tbody><tr>
<td><strong>Xaridor:</strong><br>{{ customer.legal_name }}<br>Manzil: {{ customer.address }}<br>H/r: {{ customer_bank.account }}, {{ customer_bank.name }}<br>MFO: {{ customer_bank.mfo }}<br>STIR: {{ customer.tax_id }}<br>IFUT: {{ customer.oked }}<br>QQS to‘lovchisining ro‘yxatdan o‘tish kodi: {{ customer.vat_code }}<br><br>_______________ / {{ customer.signatory_name }}<br>{{ customer.signatory_position }}</td>
<td><strong>Sotuvchi:</strong><br>{{ company.legal_name }}<br>{{ company.address }}<br>STIR: {{ company.tax_id }}<br>Tel: {{ company.phone }}<br>Hisob raqami: {{ company_bank.account }}, {{ company_bank.name }}<br>MFO: {{ company_bank.mfo }}<br>IFUT: {{ company.oked }}<br><br>_______________ / {{ signatory.name }}<br>{{ signatory.position }}</td>
</tr></tbody></table>
TEXT],
            ]]],
        ];
    }

    protected function deliveryRu(string $terms): string
    {
        return <<<TEXT
Продавец обязуется отгрузить товар в течение 10 рабочих дней с момента поступления 100 % предоплаты.

Документом, подтверждающим отгрузку товара, является накладная счет-фактура, которая выписывается при наличии материальной доверенности Покупателя и копии паспорта лица, на чье имя выписывается доверенность.

Переход права собственности на товар происходит с момента оформления на него соответствующих бухгалтерских документов, а именно накладной счет-фактуры.

{$terms}
TEXT;
    }

    protected function deliveryUz(string $terms): string
    {
        return <<<TEXT
Sotuvchi 100% oldindan to‘lov kelib tushgan paytdan boshlab 10 ish kuni ichida tovarni yuklab jo‘natish majburiyatini oladi.

Tovar yuklab jo‘natilganini tasdiqlovchi hujjat hisobvaraq-faktura yukxati hisoblanadi; u Xaridorning moddiy ishonchnomasi va ishonchnoma nomiga yozilgan shaxs pasportining nusxasi mavjud bo‘lganda rasmiylashtiriladi.

Tovarga bo‘lgan mulk huquqi unga tegishli buxgalteriya hujjatlari, ya’ni hisobvaraq-faktura yukxati rasmiylashtirilgan paytdan boshlab o‘tadi.

{$terms}
TEXT;
    }
}
