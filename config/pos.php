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

    /*
    |--------------------------------------------------------------------------
    | Numeración de ventas POS
    |--------------------------------------------------------------------------
    |
    | Cada terminal reclama rangos de folios para vender sin conexión. Los
    | rangos de una misma serie son disjuntos por tenant y terminal.
    |
    */

    'numbering_series' => env('POS_NUMBERING_SERIES', 'POS'),
    'numbering_range_size' => max(1, (int) env('POS_NUMBERING_RANGE_SIZE', 100)),
    'numbering_max_range_size' => max(1, (int) env('POS_NUMBERING_MAX_RANGE_SIZE', 1000)),

    /*
    |--------------------------------------------------------------------------
    | Notas de crédito / devoluciones
    |--------------------------------------------------------------------------
    |
    | Serie del folio consecutivo por tenant para notas de crédito.
    |
    */

    'return_series' => env('POS_RETURN_SERIES', 'NC'),

    /*
    |--------------------------------------------------------------------------
    | Descuentos y propina
    |--------------------------------------------------------------------------
    |
    | Porcentaje máximo de descuento por línea que puede aplicar un cajero.
    | Los roles owner/admin no tienen límite.
    |
    */

    'cashier_discount_limit_percent' => env('POS_CASHIER_DISCOUNT_LIMIT_PERCENT', 10),

];
