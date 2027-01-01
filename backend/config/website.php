<?php

return [
    'url' => rtrim(env('PUBLIC_SITE_URL', 'https://senmiydin.tr'), '/'),
    'support_email' => env('PUBLIC_SUPPORT_EMAIL'),
    // General / legal (KVKK) contact shown on the public pages and in the legal texts.
    'contact_email' => env('PUBLIC_CONTACT_EMAIL'),
    // AdMob publisher id (pub-0000000000000000): published at /app-ads.txt so ad requests from the apps can be verified.
    'admob_publisher_id' => env('ADMOB_PUBLISHER_ID'),
    // Usernames / e-mails (comma separated) of store-test and team accounts that the public member count leaves out.
    'counter_excluded' => array_values(array_filter(array_map(fn ($v) => strtolower(trim($v)), explode(',', (string) env('COUNTER_EXCLUDED_ACCOUNTS', ''))))),
];
