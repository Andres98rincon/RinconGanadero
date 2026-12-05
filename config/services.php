<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'notifications' => [
        'vapid_public_key' => env('VAPID_PUBLIC_KEY'),
        'vapid_private_key' => env('VAPID_PRIVATE_KEY'),
        'vapid_subject' => env('VAPID_SUBJECT', 'mailto:admin@example.com'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL').'/auth/google/callback'),
    ],

    'open_meteo' => [
        'forecast_url' => env('OPEN_METEO_FORECAST_URL', 'https://api.open-meteo.com/v1/forecast'),
        'cache_minutes' => (int) env('OPEN_METEO_CACHE_MINUTES', 30),
    ],

    'nominatim' => [
        'search_url' => env('NOMINATIM_SEARCH_URL', 'https://nominatim.openstreetmap.org/search'),
        'user_agent' => env('NOMINATIM_USER_AGENT', 'RinconGanadero/1.0 (gestion ganadera)'),
    ],

    /*
     * Servicios geoespaciales gratuitos usados por el mapa inteligente de fincas.
     * Ninguno requiere clave; todos se consultan desde el servidor con caché.
     */
    'geospatial' => [
        'user_agent' => env('GEOSPATIAL_USER_AGENT', 'RinconGanadero/1.0 (gestion ganadera)'),
        'timeout' => (int) env('GEOSPATIAL_TIMEOUT', 12),
        'cache_days' => (int) env('GEOSPATIAL_CACHE_DAYS', 30),
        'igac' => [
            'services_url' => env('IGAC_ARCGIS_SERVICES_URL', 'https://services2.arcgis.com/RVvWzU3lgJISqdke/arcgis/rest/services'),
            'service' => env('IGAC_CADASTRE_SERVICE'),
            'service_prefix' => env('IGAC_CADASTRE_SERVICE_PREFIX', 'Base_Catastral_Publica_del_Gestor_IGAC'),
            'fallback_service' => env('IGAC_CADASTRE_FALLBACK_SERVICE', 'Base_Catastral_Publica_del_Gestor_IGAC_10_2026'),
            'rural_parcel_layer' => (int) env('IGAC_RURAL_PARCEL_LAYER', 14),
            'urban_parcel_layer' => (int) env('IGAC_URBAN_PARCEL_LAYER', 7),
        ],
        'elevation_url' => env('OPEN_METEO_ELEVATION_URL', 'https://api.open-meteo.com/v1/elevation'),
        'soilgrids_url' => env('SOILGRIDS_URL', 'https://rest.isric.org/soilgrids/v2.0/properties/query'),
        'overpass_url' => env('OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
    ],

    /*
     * Noticias ganaderas por RSS público. Solo se muestran titular, fecha, fuente y enlace al original.
     */
    'livestock_news' => [
        'enabled' => (bool) env('LIVESTOCK_NEWS_ENABLED', true),
        'feeds' => [
            ['name' => 'CONtexto Ganadero', 'url' => env('LIVESTOCK_NEWS_FEED_CONTEXTO', 'https://www.contextoganadero.com/feed')],
            ['name' => 'FEDEGAN', 'url' => env('LIVESTOCK_NEWS_FEED_FEDEGAN', 'https://www.fedegan.org.co/rss.xml')],
        ],
    ],

    /*
     * Imagen satelital de alta resolución para el mapa de fincas (plan gratuito de ArcGIS Location Platform).
     */
    'esri' => [
        'api_key' => env('ESRI_API_KEY'),
    ],

    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Andrés'),
        'email' => env('SUPER_ADMIN_EMAIL', 'andresatm21@gmail.com'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

];
