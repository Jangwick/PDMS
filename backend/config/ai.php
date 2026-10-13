<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI driver
    |--------------------------------------------------------------------------
    |
    | 'ml'    — suggestions come from the committed Rubix/ML models.
    | 'rules' — suggestions come from the deterministic rule engine.
    | null    — auto: 'ml' when at least one model artifact is committed
    |           under ml/models, otherwise 'rules' with a visible notice.
    |
    | Set PDMS_AI_DRIVER in .env to force a driver.
    |
    */

    'driver' => env('PDMS_AI_DRIVER'),

    /*
    |--------------------------------------------------------------------------
    | ML artifact root
    |--------------------------------------------------------------------------
    |
    | Where trained artifacts live: <ml_path>/models/<model>-v<N>.rbx,
    | <model>-v<N>.metrics.json and manifest.json. Datasets sit in
    | <ml_path>/datasets. Override with PDMS_ML_PATH.
    |
    */

    'ml_path' => env('PDMS_ML_PATH', base_path('ml')),

];
