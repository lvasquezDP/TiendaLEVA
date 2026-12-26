<?php

return [

    'units' => [
        'unit' => 'Unidad',
        'kg' => 'Kilogramo',
        'g' => 'Gramo',
        'l' => 'Litro',
        'ml' => 'Mililitro',
        'pack' => 'Paquete',
        'box' => 'Caja',
    ],

    'default_unit' => 'unit',

    'seed' => [
        'csv_path' => env(
            'SEED_CATALOG_CSV',
            base_path('database/data/seed-catalog/catalogo_abarrotes_mexico_semilla_v2.csv'),
        ),
        'disk' => env('SEED_CATALOG_DISK', 'local'),
        'image_timeout_seconds' => (int) env('SEED_CATALOG_IMAGE_TIMEOUT', 20),
        'image_max_bytes' => (int) env('SEED_CATALOG_IMAGE_MAX_BYTES', 8 * 1024 * 1024),
        'thumbnail_size' => (int) env('SEED_CATALOG_THUMBNAIL_SIZE', 320),
        'allowed_image_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env(
                'SEED_CATALOG_IMAGE_HOSTS',
                'images.openfoodfacts.org,images.openbeautyfacts.org,images.openpetfoodfacts.org,images.openproductsfacts.org',
            )),
        ))),
    ],

    'product_images' => [
        'max_upload_kb' => (int) env('PRODUCT_IMAGE_MAX_KB', 5120),
        'thumbnail_size' => (int) env('PRODUCT_IMAGE_THUMBNAIL_SIZE', 320),
    ],

];
