<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'meta' => [
        'token' => env('META_WABA_TOKEN'),
        'phone_number_id' => env('META_PHONE_NUMBER_ID', env('META_WABA_PHONE_NUMBER_ID')),
        'waba_id' => env('META_WABA_ID'),
        'verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),
        'app_secret' => env('META_APP_SECRET'),
        'graph_version' => env('META_GRAPH_VERSION', 'v19.0'),
        'base_url' => env('META_GRAPH_BASE_URL', 'https://graph.facebook.com'),
    ],

    'radar' => [
        'adsb_lol_url' => env('RADAR_ADSB_LOL_URL', 'https://api.adsb.lol/v2'),
        'opensky_url' => env('RADAR_OPENSKY_URL', 'https://opensky-network.org/api/states/all'),
        'opensky_username' => env('RADAR_OPENSKY_USERNAME'),
        'opensky_password' => env('RADAR_OPENSKY_PASSWORD'),
        'flight_api_url' => env('RADAR_FLIGHT_API_URL'),
        'flight_api_key' => env('RADAR_FLIGHT_API_KEY'),
        'nominatim_url' => env('RADAR_NOMINATIM_URL', 'https://nominatim.openstreetmap.org'),
        'marineregions_url' => env('RADAR_MARINEREGIONS_URL', 'https://www.marineregions.org/rest'),
        'openwaters_url' => env('RADAR_OPENWATERS_URL', 'https://ais.openwaters.io'),
        'ais_provider' => env('RADAR_AIS_PROVIDER', 'openwaters'),
        'ais_api_url' => env('RADAR_AIS_API_URL'),
        'ais_api_key' => env('RADAR_AIS_API_KEY'),
        'timeout' => (int) env('RADAR_HTTP_TIMEOUT', 6),
    ],

];
