<?php

return [

    // Public address of the site. Used in canonical links, sitemaps, feeds and structured data
    'url'         => rtrim(env('SITE_URL', 'https://almanyadayiz.de'), '/'),
    'name'        => 'Almanyadayız',
    'description' => "Almanya'da yaşayan Türkler için konserler, etkinlikler, haberler ve rehberler.",
    'logo'        => '/logo.png',
    'image'       => '/images/default.png',
    'same_as'     => ['https://berlindeyiz.de'],

    // Dates are read and shown in this time zone
    'timezone'    => 'Europe/Berlin',

    // Posts of this author are shown as written by the site, not by a person
    'house_author' => 'Yönetici',

    // Images of the events are stored on this server
    'events_storage' => 'https://backend.berlindeyiz.de/storage/',

];
