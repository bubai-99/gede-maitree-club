<?php

/*
| Reverse proxies in front of the app, whose X-Forwarded-For / -Proto headers may be believed.
|
| The login lockouts and form rate limits count by the visitor's IP address. Behind Cloudflare
| every request arrives from a Cloudflare address, so without this all visitors would look like
| one person (one wrong password could lock everybody out). Only the listed proxies are trusted:
| a forwarded-for header sent by anyone else is ignored, so it cannot be used to fake an address.
|
| TRUSTED_PROXIES:
|   (empty)            no proxy: the connecting address is the visitor (default, DDEV)
|   cloudflare         the site is served through Cloudflare (orange cloud in its DNS)
|   10.0.0.1,10.0.0.2  any other proxies, as IP addresses or CIDR ranges
*/

return [
    'trusted' => env('TRUSTED_PROXIES', ''),

    // Cloudflare's published ranges (https://www.cloudflare.com/ips/). They change rarely;
    // check that page once a year and update this list if it differs.
    'cloudflare' => [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ],
];
