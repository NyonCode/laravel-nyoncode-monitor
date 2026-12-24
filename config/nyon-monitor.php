<?php

return [
    /*
    | The key of the source issued in the NyonCode admin (Monitoring → Weby
    | a servery). Without a key the package does nothing at all.
    */
    'key' => env('NYON_MONITOR_KEY'),

    'url' => env('NYON_MONITOR_URL', 'https://nyoncode.cz'),

    'enabled' => env('NYON_MONITOR_ENABLED', true),

    /*
    | Environments that never report, so a key left in a copied .env does not
    | mix test failures into production data.
    */
    'except_environments' => ['testing'],

    /*
    | Version shown with an exception. Empty = the REVISION file in the project
    | root, otherwise the commit Composer recorded for the application.
    */
    'release' => env('NYON_MONITOR_RELEASE'),

    /*
    | Where records wait until they are sent. A file, not the database, so that
    | an outage of the database can be reported too.
    */
    'spool' => [
        'path' => storage_path('nyon-monitor'),
        'max_kilobytes' => 5120,
    ],

    'exceptions' => [
        'enabled' => true,

        // On top of what the application itself does not report.
        'ignore' => [],
    ],

    'schedule' => [
        'enabled' => true,
    ],

    /*
    | A small job goes through every queue every five minutes. When nobody
    | picks it up in time, the worker is down or cannot keep up.
    |
    | "names" is a list of "connection:queue". null = the default queue, or all
    | queues of Horizon when it is installed.
    */
    'queues' => [
        'enabled' => true,
        'names' => null,
        'grace_minutes' => 10,
    ],

    // Extra regular expressions; what they match is replaced before storing.
    'scrub' => [],

    // Seconds for one request. It runs inside the scheduler, so keep it short.
    'timeout' => 10,
];
