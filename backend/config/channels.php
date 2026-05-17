<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Channel adapter registry
    |--------------------------------------------------------------------------
    | Each supported chat platform maps to its adapter class + the secret
    | used to verify inbound webhooks. Adding a new channel means writing
    | one adapter class and adding one line here.
    */
    'adapters' => [
        'slack' => [
            'class'           => \App\Services\Channels\SlackAdapter::class,
            'signing_secret'  => env('SLACK_SIGNING_SECRET'),
        ],
        'teams' => [
            'class'           => \App\Services\Channels\TeamsAdapter::class,
            'app_password'    => env('TEAMS_APP_PASSWORD'),
        ],
        'whatsapp' => [
            'class'           => \App\Services\Channels\WhatsAppAdapter::class,
            'verify_token'    => env('WHATSAPP_VERIFY_TOKEN'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default reply formatting
    |--------------------------------------------------------------------------
    | When an adapter doesn't override these, the BaseAdapter falls back
    | to plain text with [n] footnote-style citations. Most channels
    | should override at least the citation rendering.
    */
    'defaults' => [
        'citation_marker_format' => '[%d]',
        'max_inline_citations'   => 6,
    ],

];
