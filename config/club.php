<?php

/*
| Club details used when the committee has not yet saved its own in the
| console (site_settings). SAMPLE values from the prototype: the address,
| phone numbers and UPI ID are placeholders until the club confirms them.
| The registration number and founding year are real.
*/

return [
    'name' => 'Gede Maitree Club',
    'name_bn' => 'গেদে মৈত্রী ক্লাব',
    'para' => 'Gede Uttarpara',
    'para_bn' => 'গেদে উত্তরপাড়া',
    'estd' => 2014,
    'reg_no' => 'S-0027153 / 2022-23',
    // From the club's Google Maps place (Gede Maitri club)
    'address' => 'BSF Ground, Banpur–Gede Road, Gede Uttarpara, Gede, Nadia, West Bengal 741503',
    'address_bn' => 'বিএসএফ মাঠ, বনপুর–গেদে রোড, গেদে উত্তরপাড়া, গেদে, নদিয়া, পশ্চিমবঙ্গ ৭৪১৫০৩',
    'street' => 'BSF Ground, Banpur–Gede Road, Gede Uttarpara',
    'locality' => 'Gede, Nadia',
    'region' => 'West Bengal',
    'postal_code' => '741503',
    'geo' => ['lat' => 23.4943573, 'lon' => 88.788812],
    'maps_url' => 'https://maps.google.com/?cid=460773406056512842',
    'phone' => '+91 90935 24255',
    'whatsapp' => '919093524255', // the club's phone has WhatsApp
    // The club's WhatsApp group: a "Join our WhatsApp group" link on the website (Settings → Contact)
    'whatsapp_group' => 'https://chat.whatsapp.com/Bs8STUEjjO0CZrZvG7XFjF',
    'email' => 'hello@example.org',
    'upi' => 'maitriclub@sbi',
    'hours' => 'Open daily, 6 – 9 pm',
    'hours_bn' => 'প্রতিদিন সন্ধ্যা ৬টা – ৯টা',
    'opening_hours' => 'Mo-Su 18:00-21:00',
    'monthly_fee' => 100,
    'admission_fee' => 500,
    'member_discount_percent' => 10,

    // Catering: advance asked for with the quote, and the wage of one server for one booking. SAMPLE.
    'catering_advance_percent' => 20,
    'catering_server_wage' => 500,

    // SAMPLE numbers shown on the home and About pages until the committee sets them.
    'stats' => [
        'volunteers' => 61,
        'bhog_plates' => 4200,
        'year' => '2025–26',
    ],
    'social' => [
        'facebook' => 'https://www.facebook.com/gedemaitreeclub',
        'instagram' => 'https://www.instagram.com/gedemaitreeclub',
        'youtube' => 'https://www.youtube.com/@gedemaitreeclub',
    ],

    // Languages the site can be shown in.
    'locales' => ['en', 'bn'],
];
