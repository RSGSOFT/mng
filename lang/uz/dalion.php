<?php

/*
| The outbound 1C connection (DALION OData): Settings > 1C connection and the messages of
| App\Services\Dalion\DalionException. 1C object names inside :object are 1C's own (Russian).
*/

return [

    'title' => '1C ga ulanish',
    'intro' => '1C manzili, ilova 1C da ishlaydigan login va kompaniya uchun umumiy bo‘lgan 1C sozlamalari.',
    'read_only_note' => 'Ilova 1C dan faqat o‘qiydi hamda «Счёт» hujjatlari va mijozlarni yaratadi. U 1C da hech narsani o‘zgartirmaydi va o‘chirmaydi.',
    'not_chosen' => '— tanlanmagan —',
    'not_in_list' => ':name (1C ro‘yxatida endi yo‘q)',

    'status' => [
        'ready' => 'Tayyor',
        'incomplete' => 'Ulangan, kompaniya sozlamalari to‘liq emas',
        'not_configured' => 'Sozlanmagan',
    ],

    'sections' => [
        'connection' => 'Ulanish',
        'company' => '1C dan kompaniya sozlamalari',
    ],

    'fields' => [
        'url' => 'OData manzili',
        'login' => 'Xizmat logini',
        'password' => 'Parol',
        'price_category_sell' => 'Sotuv narxi toifasi',
        'price_category_purchase' => 'Xarid narxi toifasi',
        'warehouse_main' => 'Asosiy ombor',
        'firm' => 'Firma',
        'currency' => 'Valyuta',
    ],

    'help' => [
        'url' => '1C bazasining manzili, oxirida /odata/standard.odata.',
        'url_from_env' => 'Bu manzil serverdagi .env faylidan olingan. Saqlaganingizdan keyin shu yerda saqlangan manzil ishlatiladi.',
        'login' => 'Ilova ro‘yxatlar va ma’lumotlarni yuklashda ishlatadigan 1C foydalanuvchisi. Unga e’lon qilingan obyektlarni o‘qish huquqi kerak.',
        'company' => 'Butun kompaniya uchun bir marta tanlanadi. Barcha kassalar, narx tekshirgichlar, narx yorliqlari va buyurtmalar shulardan foydalanadi.',
        'company_locked' => 'Avval manzil, login va parolni saqlang.',
        'price_category_purchase' => 'Majburiy emas. Xarid narxlarini faqat administrator va direktor ko‘radi.',
        'saved_shown' => 'Quyida saqlangan tanlov ko‘rsatilgan.',
    ],

    'password' => [
        'saved' => 'Saqlangan',
        'keep_hint' => 'Saqlangan parolni o‘zgartirmaslik uchun maydonni bo‘sh qoldiring.',
        'not_saved' => 'Saqlanmagan',
    ],

    'actions' => [
        'check' => 'Tekshirish',
        'checking' => 'Tekshirilmoqda…',
        'load_lists' => 'Ro‘yxatlarni 1C dan yuklash',
        'loading_lists' => 'Ro‘yxatlar 1C dan yuklanmoqda…',
    ],

    'check' => [
        'ok' => '1C javob bermoqda. OData da e’lon qilingan obyektlar soni: :count.',
        'missing' => 'Ilovaga kerak bo‘lgan bu obyektlar e’lon qilinmagan. Ularni 1C da OData tarkibiga qo‘shing (НастройкаOData):',
        'all_published' => 'Ilovaga kerak bo‘lgan barcha obyektlar e’lon qilingan.',
    ],

    'flash' => [
        'connection_saved' => '1C ga ulanish saqlandi.',
        'choices_saved' => 'Kompaniya sozlamalari saqlandi.',
    ],

    'errors' => [
        'unauthorized' => '1C loginni qabul qilmadi. 1C foydalanuvchisining login va parolini tekshiring.',
        'forbidden' => ':object uchun huquq yo‘q. 1C da foydalanuvchiga unga huquq bering.',
        'not_published' => 'Obyekt OData da e’lon qilinmagan: :object. Uni 1C da OData tarkibiga qo‘shing (НастройкаOData).',
        'unsupported_query' => '1C :object uchun bu so‘rovni qabul qilmaydi. Dasturchiga xabar bering, so‘rovning boshqa shakli kerak.',
        'not_odata' => '«:url» manzilida DALION OData yo‘q. Manzilni tekshiring.',
        'unreachable' => '1C «:url» manzilida javob bermayapti. 1C serveri ishlayotganini va manzil to‘g‘riligini tekshiring.',
        'failed' => '1C :object uchun :status xatosi bilan javob berdi. Qayta urinib ko‘ring; takrorlansa, 1C ro‘yxatga olish jurnalini ko‘ring.',
        'not_configured' => '1C ga ulanish sozlanmagan. Sozlamalar → 1C ga ulanish bo‘limida manzil, login va parolni kiriting.',
        'write_not_allowed' => 'Ilova 1C da :object yaratmaydi va o‘zgartirmaydi. U faqat «Счёт» va mijoz yaratishi mumkin.',
        'lists_not_loaded' => 'Avval ro‘yxatlarni 1C dan yuklang, keyin tanlang va saqlang.',
        'same_price_category' => 'Xarid narxi toifasi sotuv narxi toifasidan farq qilishi kerak.',
        'bad_url' => 'To‘liq manzilni kiriting, u http yoki https bilan boshlanadi.',
        'bad_login' => '1C loginida ikki nuqta bo‘lishi mumkin emas.',
    ],

];
