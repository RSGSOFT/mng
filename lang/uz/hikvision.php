<?php

/*
| The attendance terminal (Hikvision face recognition terminal): Settings > Attendance terminal and
| the messages of App\Services\Hikvision\HikvisionException.
*/

return [

    'title' => 'Davomat terminali',
    'intro' => 'Hikvision terminalining mahalliy tarmoqdagi manzili, qurilma logini va paroli.',
    'read_only_note' => 'Ilova terminaldan faqat ma’lumot o‘qiydi. Qurilmada hech narsani o‘zgartirmaydi: na odamlarni, na yuzlarni, na sozlamalarni.',

    'status' => [
        'configured' => 'Sozlangan',
        'not_configured' => 'Sozlanmagan',
    ],

    'sections' => [
        'connection' => 'Ulanish',
    ],

    'fields' => [
        'address' => 'Terminalning IP-manzili',
        'login' => 'Qurilma logini',
        'password' => 'Qurilma paroli',
        'accept_own_certificate' => 'Qurilmaning o‘z sertifikatini qabul qilish',
    ],

    'help' => [
        'address' => 'Masalan 192.168.1.135. Manzil terminalning o‘z menyusida, tarmoq bo‘limida ko‘rsatilgan.',
        'login' => 'Odatda admin: terminalni faollashtirishda yaratilgan hisob.',
        'accept_own_certificate' => 'Terminal faqat HTTPS orqali javob beradi va ulanishni o‘zi yaratgan sertifikat bilan imzolaydi. Belgini faqat terminalga haqiqiy sertifikat o‘rnatilgan bo‘lsa olib tashlang.',
    ],

    'password' => [
        'saved' => 'Saqlangan',
        'keep_hint' => 'Saqlangan parolni o‘zgartirmaslik uchun maydonni bo‘sh qoldiring.',
        'not_saved' => 'Saqlanmagan',
    ],

    'actions' => [
        'check' => 'Aloqani tekshirish',
        'checking' => 'Tekshirilmoqda…',
    ],

    'check' => [
        'ok' => 'Terminal javob bermoqda.',
    ],

    'device' => [
        'model' => 'Model',
        'name' => 'Nomi',
        'serial_number' => 'Seriya raqami',
        'firmware' => 'Proshivka',
        'device_time' => 'Qurilma soati',
    ],

    'warnings' => [
        'not_terminal' => 'Bu manzilda davomat terminali emas, boshqa Hikvision qurilmasi (:model) javob bermoqda. IP-manzilni tekshiring.',
        'clock_is_off' => 'Terminal soati server soatidan farq qiladi. Kelish va ketish vaqti noto‘g‘ri yoziladi: terminal sozlamalarida vaqtni to‘g‘rilang.',
        'clock_is_manual' => 'Terminalda vaqt qo‘lda o‘rnatilgan va vaqt o‘tishi bilan adashadi. Terminalda vaqtni avtomatik sinxronlashni (NTP) yoqing.',
    ],

    'flash' => [
        'saved' => 'Terminalga ulanish saqlandi.',
    ],

    'errors' => [
        'unauthorized' => 'Terminal login yoki parolni qabul qilmadi. Ularni tekshiring. Besh marta noto‘g‘ri urinishdan keyin terminal kirishni 30 daqiqaga bloklaydi.',
        'forbidden' => 'Terminalning bu foydalanuvchisida o‘qish huquqi yo‘q. Qurilma administratori hisobidan foydalaning.',
        'use_https' => '«:address» manzilidagi terminal faqat HTTPS orqali javob beradi. Manzilni http:// siz yoki https:// bilan kiriting.',
        'certificate' => '«:address» manzilidagi terminal sertifikati qabul qilinmadi. «Qurilmaning o‘z sertifikatini qabul qilish»ni yoqing yoki terminalga haqiqiy sertifikat o‘rnating.',
        'not_hikvision' => '«:address» manzilida Hikvision qurilmasi javob bermayapti. IP-manzilni tekshiring.',
        'unreachable' => 'Terminal «:address» manzilida javob bermayapti. U yoqilganini, tarmoqqa ulanganini va manzil to‘g‘riligini tekshiring.',
        'failed' => 'Terminal :status xatosi bilan javob berdi. Qayta urinib ko‘ring; xato takrorlansa, terminalni qayta yoqing.',
        'not_configured' => 'Terminalga ulanish sozlanmagan. Sozlamalar → Davomat terminali bo‘limida manzil, login va parolni kiriting.',
        'bad_address' => 'Terminalning IP-manzilini kiriting, masalan 192.168.1.135.',
        'bad_login' => 'Qurilma loginida ikki nuqta bo‘lishi mumkin emas.',
    ],

];
