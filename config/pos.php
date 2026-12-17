<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Terminales POS
    |--------------------------------------------------------------------------
    |
    | Códigos de emparejamiento de terminales POS (cada terminal se ata a una
    | sucursal y almacén del tenant). El token de API se emite al emparejar.
    |
    */

    'pairing_code_ttl_minutes' => (int) env('POS_PAIRING_CODE_TTL_MINUTES', 15),

];
