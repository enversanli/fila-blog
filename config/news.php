<?php

return [

    // Public address of an article: {site url}/{path}/{slug}
    'site_url' => rtrim(env('SITE_URL', 'https://almanyadayiz.de'), '/'),
    'path'     => 'haberler',

    // Dates are read and shown in this time zone
    'timezone' => 'Europe/Berlin',

    // Style rules of the site, reported as warnings
    'banned_phrases' => ['bilgilere göre', 'belirtilen', 'açıklanmadı', 'henüz'],

];
