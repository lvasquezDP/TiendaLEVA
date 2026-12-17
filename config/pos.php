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

    /*
    |--------------------------------------------------------------------------
    | Sincronización POS
    |--------------------------------------------------------------------------
    |
    | Tamaño máximo de registros devueltos por recurso en cada página de pull.
    | Si un recurso o los tombstones tienen más cambios pendientes, la
    | respuesta marca has_more=true y devuelve un cursor para continuar.
    |
    */

    'sync_page_size' => max(1, (int) env('POS_SYNC_PAGE_SIZE', 200)),

];
