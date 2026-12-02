<?php

$hero = strtolower(trim((string) env('HERO_VARIANT', 'mission')));

return [

    /*
    |--------------------------------------------------------------------------
    | Homepage hero
    |--------------------------------------------------------------------------
    |
    | mission — founder-led headline (option A). This is the default.
    | feature — the previous feature-led H1, kept so it can be restored
    |           for a before/after comparison on the same traffic source.
    |
    */

    'hero_variant' => $hero === 'feature' ? 'feature' : 'mission',

];
