<?php

return [
    // URL do frontend (links de e-mail e redireccionamentos).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:8080'),

    // Moeda inicial (D18).
    'currency' => 'AOA',

    // Geocodificação inversa (coordenadas -> morada), usada em "Usar a minha localização actual".
    // O serviço público do OpenStreetMap exige um User-Agent que identifique a aplicação e
    // um contacto; para uso intensivo deve ser trocado por um serviço próprio ou pago.
    'geocoding' => [
        'url' => env('GEOCODER_URL', 'https://nominatim.openstreetmap.org/reverse'),
        'user_agent' => env('GEOCODER_USER_AGENT', 'Shego/1.0 (contacto@kikis.ao)'),
        'timeout' => 6,
    ],
];
