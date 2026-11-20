<?php

/*
| Ombor kataklari (Spec 06, 33-bo‘lim): kataklar ro‘yxati, katak sahifasi, ko‘chirish va yorliqlar.
*/

return [

    'title' => 'Kataklar',
    'intro' => 'Katak — ombor ichidagi saqlash joyi. Qoldiqlarni 1C yuritadi; bu yerda tovar qaysi katakda turganini belgilaysiz.',
    'cell' => 'Katak',
    'search_placeholder' => 'Katak kodi bo‘yicha qidirish',
    'empty' => 'Hozircha kataklar yo‘q.',

    'fields' => [
        'code' => 'Kod',
        'note' => 'Izoh',
        'serial_units' => 'Seriya raqamli donalar',
        'other_items' => 'Seriya raqamsiz tovarlar',
        'on_hand' => 'Mavjud',
        'in_cells' => 'Kataklarda',
        'difference' => 'Farq',
        'when' => 'Qachon',
        'who' => 'Kim',
        'from_to' => 'Qayerdan → qayerga',
        'reason' => 'Nima bo‘ldi',
    ],

    'status' => [
        'on' => 'Yoqilgan',
        'off' => 'O‘chirilgan',
    ],

    'add' => [
        'button' => 'Katak qo‘shish',
        'label' => 'Katak kodlari',
        'hint' => 'Har bir qatorda bitta kod; vergul va nuqtali vergul ham kodlarni ajratadi. Lotin harflari, raqamlar va . _ / - belgilari mumkin, ko‘pi bilan :max ta belgi.',
        'submit' => 'Qo‘shish',
        'created' => 'Qo‘shilgan kataklar: :count',
        'existing' => 'Allaqachon bor:',
        'invalid' => 'Kod noto‘g‘ri, qo‘shilmadi:',
    ],

    'actions' => [
        'print_labels' => 'Katak yorliqlarini chop etish',
        'print_label' => 'Yorliqni chop etish',
        'edit_note' => 'Izohni o‘zgartirish',
        'switch_off' => 'O‘chirish',
        'switch_on' => 'Yoqish',
    ],

    'flash' => [
        'note_saved' => 'Izoh saqlandi.',
        'switched_on' => ':cell katagi yoqildi.',
        'switched_off' => ':cell katagi o‘chirildi.',
    ],

    'errors' => [
        'no_warehouse' => 'Faol ombor yo‘q.',
        'not_empty' => ':cell katagida hali tovar bor. Avval tovarni ko‘chiring, keyin katakni o‘chiring.',
    ],

    'unplaced' => [
        'title' => 'Joylashtirilmagan',
        'hint' => 'Bu ombordagi hali katagi yo‘q tovarlar. Farq = mavjud minus kataklarda; manfiy farq kataklarda 1C ko‘rsatganidan ko‘p ekanini bildiradi.',
        'empty' => 'Hamma tovar kataklarda.',
        'more' => ':total ta tovardan birinchi :shown tasi ko‘rsatilgan.',
    ],

    'show' => [
        'title' => ':cell katagi',
        'back' => 'Barcha kataklar',
        'serials' => 'Seriya raqamli donalar',
        'serials_empty' => 'Bu katakda seriya raqamli donalar yo‘q.',
        'quantities' => 'Seriya raqamsiz tovarlar',
        'quantities_empty' => 'Bu katakda boshqa tovarlar yo‘q.',
        'movements' => 'O‘zgarishlar',
        'movements_hint' => 'Bu katakning oxirgi :count ta o‘zgarishi.',
        'movements_empty' => 'Hozircha o‘zgarishlar yo‘q.',
    ],

    'reasons' => [
        'placed' => 'Joylashtirildi',
        'moved' => 'Ko‘chirildi',
        'picked' => 'Terib olindi',
        'removed' => 'Olib qo‘yildi',
    ],

    'move' => [
        'title' => 'Kataklar bo‘yicha ko‘chirish',
        'intro' => 'Katakni skanerlang, keyin unga qo‘yayotgan donalarning seriya raqamlarini skanerlang. 1C ga hech narsa yuborilmaydi.',
        'scan_label' => 'Katak yoki seriya raqamini skanerlang',
        'scan_hint' => 'Katak kodi katakni tanlaydi. Boshqa har qanday kod seriya raqami hisoblanadi va dona tanlangan katakka qo‘yiladi. Qo‘lda yozgandan keyin Enter bosing.',
        'current_cell' => 'Tovar qo‘yiladigan katak',
        'no_cell' => 'Katak tanlanmagan. Avval katakni skanerlang.',
        'cell_off' => ':cell katagi o‘chirilgan.',
        'cell_unknown' => ':code katagi bu omborda topilmadi.',
        'not_found' => 'Bu katak ham emas, bu omborda mavjud seriya raqami ham emas.',
        'need_cell' => 'Avval katakni skanerlang.',
        'need_item' => 'Avval tovarni tanlang.',
        'choose' => ':serial seriya raqami bir nechta tovarda bor. Tovarni tanlang:',
        'log' => 'Hozir skanerlanganlar',
        'log_empty' => 'Hali hech narsa skanerlanmadi.',
        'ok' => 'Bajarildi',
        'error' => 'Xato',
        'placed' => ':cell katagiga qo‘yildi',
        'moved' => ':from dan :cell ga ko‘chirildi',
        'already' => 'Allaqachon :cell katagida',
        'quantity_title' => 'Seriya raqamsiz tovarlar',
        'quantity_hint' => 'Tovar va miqdorni tanlang. Manba katak ko‘rsatilmasa, miqdor qabul qilish joyidan joylashtiriladi; ko‘rsatilsa, o‘sha katakdan ko‘chiriladi.',
        'lies_in' => 'Turgan joyi:',
        'lies_nowhere' => 'hali hech bir katakda emas',
        'change_item' => 'Boshqa tovar tanlash',
        'item_placeholder' => 'Nomi, SKU, artikul yoki shtrixkod',
        'item_none' => 'Seriya raqamsiz bunday tovar yo‘q.',
        'source_cell' => 'Qaysi katakdan (ixtiyoriy)',
        'source_hint' => 'Qabul qilish joyidan joylashtirish uchun bo‘sh qoldiring.',
        'put' => 'Katakka qo‘yish',
        'take' => 'Katakdan olish',
        'put_done' => ':item :cell katagiga qo‘yildi.',
        'moved_done' => ':item :from dan :cell ga ko‘chirildi.',
        'taken_done' => ':item :cell katagidan olindi.',
    ],

    'labels' => [
        'title' => 'Katak yorliqlari',
        'count' => 'Yorliqlar: :count',
        'hint' => 'Chop etish oynasida yorliq printerini, qog‘oz o‘lchami :width × :height mm, hoshiyalar «Yo‘q» va masshtab 100% ni tanlang.',
        'empty' => 'Chop etish uchun kataklar yo‘q.',
    ],

];
