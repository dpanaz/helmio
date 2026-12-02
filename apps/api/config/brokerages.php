<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public brokerage list
    |--------------------------------------------------------------------------
    |
    | Connections are opened through SnapTrade (connection_type "read").
    | SnapTrade shows the institutions enabled on the Helmio SnapTrade
    | account inside its connection portal. This repository does not
    | contain that list, and the marketing page must not invent one.
    |
    | Replace each TODO with an institution that connects today before
    | treating these names as coverage.
    |
    */

    'provider' => 'SnapTrade',

    'supported' => [
        '[TODO: brokerage 1]',
        '[TODO: brokerage 2]',
        '[TODO: brokerage 3]',
    ],

];
