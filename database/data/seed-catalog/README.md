# Catálogo semilla de abarrotes — México (CSV v2)

Archivo versionado: `catalogo_abarrotes_mexico_semilla_v2.csv`
Generado: 24 de diciembre de 2026

## Contenido

- **2,000 productos** únicos por código de barras, seleccionados de un conjunto válido de 25,162
  productos vendidos en México o con código que empieza con `750`.
- 1,991 de los 2,000 códigos empiezan con `750`, 1,991 tienen `imagen_url` y 9 no tienen imagen.
- Columnas: `codigo_barras`, `nombre`, `marca`, `presentacion`, `categoria`, `unidad`,
  `precio_venta`, `costo`, `iva`, `clave_sat`, `imagen_url`, `fuente`, `fuente_url`,
  `completitud`, `escaneos`.
- `precio_venta`, `costo`, `iva` y `clave_sat` van en blanco a propósito: cada tienda captura su
  precio/impuesto (la clave SAT queda para después). `codigo_barras` es texto para conservar ceros
  iniciales.
- `fuente` y `fuente_url` se conservan por producto como atribución.

## Fuentes y licencia / atribución

Datos de Open Food Facts (1,830), Open Beauty Facts (120), Open Pet Food Facts (39) y Open
Products Facts (11), filtrados por venta en México o código `750`, deduplicados por código de
barras y validados con dígito verificador GTIN.

La base de datos de Open Food Facts y sus proyectos hermanos está bajo la **Open Database License
(ODbL)**; el contenido individual está bajo la Database Contents License y las imágenes bajo
**Creative Commons Attribution-ShareAlike (CC BY-SA)**. Si distribuyes una base derivada, atribuye
la fuente y comparte esa base bajo los mismos términos de la ODbL. Esto no es asesoría legal;
revisa los términos antes de comercializar el catálogo precargado.

Las imágenes del catálogo no se versionan en Git: se descargan una sola vez en cada servidor
desde `imagen_url` hacia el disco compartido (`storage/app/private/seed-catalog/`) con
`php artisan seed-catalog:import --download` y
`php artisan seed-catalog:download-images --retry-failed`.

## Carga local / producción

```bash
php artisan migrate --force
php artisan seed-catalog:import --download   # lee este CSV por defecto
php artisan seed-catalog:download-images --retry-failed
php artisan seed-catalog:stats
```

El comando `seed-catalog:import` también acepta otra ruta de CSV con las mismas columnas para
suplementos futuros, por ejemplo:
`php artisan seed-catalog:import database/data/seed-catalog/otro_suplemento.csv --download`.
La ruta por defecto se puede sobrescribir con `SEED_CATALOG_CSV`.
