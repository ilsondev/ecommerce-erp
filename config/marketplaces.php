<?php

use App\Services\Marketplaces\MercadoLivreMarketplace;
use App\Services\Marketplaces\MercadoLivreTaxonomy;

return [
    'mercado_livre' => [
        'client_id' => env('MERCADO_LIVRE_CLIENT_ID'),
        'client_secret' => env('MERCADO_LIVRE_CLIENT_SECRET'),
        'redirect_uri' => env('MERCADO_LIVRE_REDIRECT_URI'),
        'oauth_callback_url' => env('MERCADO_LIVRE_OAUTH_CALLBACK_URL'),
    ],
    'reference_connection_id' => env('MERCADO_LIVRE_REFERENCE_CONNECTION_ID'),
    'taxonomy_drivers' => ['mercado_livre' => MercadoLivreTaxonomy::class],
    'drivers' => [
        'mercado_livre' => MercadoLivreMarketplace::class,
    ],
];
