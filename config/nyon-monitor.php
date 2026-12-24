<?php

return [
    /*
    | The address of your monitoring server (HTTPS) and the key it issued for
    | this application. Without both the package does nothing at all.
    */
    'url' => env('NYON_MONITOR_URL'),

    'key' => env('NYON_MONITOR_KEY'),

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
