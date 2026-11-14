<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | Off, nothing is inspected or blocked and Livewire behaves as it does
    | without the package.
    |
    */

    'enabled' => env('WIREFENCE_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Signals
    |--------------------------------------------------------------------------
    |
    | How many times an address may trip each signal within the window before
    | it is blocked; 0 turns a signal off.
    |
    | - type_mismatch: an array or object sent to a property typed string, int,
    |   float or bool. No input on a page can produce it.
    | - locked_property: an update to a #[Locked] property.
    | - unknown_property / unknown_method: a property or method the component
    |   does not have. Above one, since a tab left open across a deploy that
    |   renamed one can send it once or twice.
    | - upload_probe: a call to upload a file to a component that takes none,
    |   or to any component when `uploads` is off.
    |
    */

    'signals' => [
        'type_mismatch' => 1,
        'locked_property' => 1,
        'unknown_property' => 3,
        'unknown_method' => 3,
        'upload_probe' => 1,
    ],

    'window_minutes' => 10,

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    |
    | Whether the application takes files through Livewire. Off, every upload
    | call and Livewire's upload and preview routes answer 404, as if Livewire
    | had no uploads, and each upload call counts as an upload_probe. Set here
    | and not in the environment: taking files is part of the application.
    |
    */

    'uploads' => true,

    /*
    |--------------------------------------------------------------------------
    | Blocking
    |--------------------------------------------------------------------------
    |
    | A blocked address gets `blocked_status` on every request to the
    | application for `block_minutes`. A tampered request itself is answered
    | with `status`.
    |
    */

    'block_minutes' => 1440,

    'status' => 400,

    'blocked_status' => 403,

    /*
    |--------------------------------------------------------------------------
    | Keeping the record
    |--------------------------------------------------------------------------
    |
    | Rows whose block ended more than this many days ago are deleted every day
    | (an address is personal data). Null keeps them.
    |
    */

    'keep_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Addresses never blocked
    |--------------------------------------------------------------------------
    |
    | Addresses or CIDR ranges. Private and reserved addresses are never
    | blocked either: seeing one means the application does not see its
    | visitors' real address, and blocking it would block everybody.
    |
    */

    'allow' => [],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare
    |--------------------------------------------------------------------------
    |
    | On, a request coming from one of Cloudflare's ranges is judged by its
    | CF-Connecting-IP header, and an address inside those ranges is never
    | blocked. Leave it off if Laravel's trusted proxies already resolve the
    | visitor's address. Ranges from https://www.cloudflare.com/ips/.
    |
    */

    'cloudflare' => [
        'enabled' => env('WIREFENCE_CLOUDFLARE', false),
        'ranges' => [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Stores
    |--------------------------------------------------------------------------
    |
    | The cache store that answers "is this address blocked" on every request,
    | and the log channel for the one warning line each signal writes. Null
    | uses the application's defaults.
    |
    */

    'cache_store' => null,

    'log_channel' => null,

];
