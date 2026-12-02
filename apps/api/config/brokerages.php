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
    | contain that list, so the public page names none until they are
    | added here.
    |
    */

    'provider' => 'SnapTrade',

    'supported' => [
    ],

];
