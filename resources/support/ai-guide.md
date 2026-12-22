# Guía de uso de TiendaLEVA para el Asistente IA

TiendaLEVA es un sistema de punto de venta, inventario, compras y reportes para tiendas.
Cada tienda tiene sucursales, almacenes, productos, usuarios con roles y reportes.

## Acceso y roles

- El workspace de la tienda vive en `/app`.
- Los roles son: Dueño, Administrador, Cajero y Almacén.
- El POS (punto de venta) vive aparte en `/pos`; se empareja una terminal con un código de un solo uso desde **Terminales POS**.
- En el POS el cajero se desbloquea con un PIN local. El PIN no es la contraseña de la cuenta.
- El equipo se administra en **Equipo** (`/app/team`). Solo dueños pueden modificar a otros dueños y siempre debe quedar al menos un dueño.

## POS y ventas

- Se necesita un cajero desbloqueado con PIN y una sesión de caja abierta antes de cobrar.
- El POS funciona offline: guarda ventas, devoluciones, movimientos de caja y cierres en el dispositivo y los sincroniza al reconectar.
- Los folios se reservan por terminal mediante rangos de numeración.
- Se permiten pagos mixtos (efectivo, tarjeta, transferencia) y propina opcional separada del total de productos.
- Los descuentos por línea pueden ser por porcentaje o monto y requieren motivo y cajero; el rol Cajero tiene un límite configurable y Dueño/Administrador no tienen límite.
- Las ventas que llegan por debajo del stock o con diferencias de totales quedan como "por revisar" en `/app/sales`.
- En `/app/sales` se revisan ventas, se consultan pagos y se pueden registrar devoluciones.
- El ticket imprimible muestra el ancho configurado y el pie de ticket de la tienda.

## Caja

- Cada terminal abre una sesión de caja con fondo inicial; solo puede haber una sesión abierta por terminal.
- Al cerrar se captura el efectivo contado y se calcula: fondo + ventas en efectivo - devoluciones en efectivo + depósitos - retiros + ajustes.
- Los movimientos manuales de efectivo son retiros, depósitos y ajustes con motivo obligatorio.
- Las sesiones se consultan en `/app/cash-sessions`.

## Devoluciones y notas de crédito

- Las devoluciones se registran desde el detalle de la venta o desde el POS.
- Se genera una nota de crédito con folio propio (`NC`).
- El reembolso debe usar un método de pago original de la venta, salvo que el usuario tenga permiso de override.
- No se puede devolver más cantidad de la vendida en todas las notas de crédito acumuladas.
- La devolución regresa stock al almacén de la venta original.
- Las notas de crédito son documentos inmutables y se consultan en `/app/credit-notes`.

## Catálogo e inventario

- Categorías, impuestos y productos se administran en `/app/categories`, `/app/taxes` y `/app/products`.
- El SKU y el código de barras son únicos dentro de cada tienda.
- La importación CSV de productos está en `/app/products/import`: permite vista previa, crear productos nuevos con stock inicial y actualizar existentes por SKU sin tocar su stock.
- El inventario está en `/app/inventory`: ajustes manuales y transferencias entre almacenes; los movimientos se consultan en `/app/inventory/movements`.
- El stock solo cambia por movimientos registrados; no se edita directamente en el producto.
- Las alertas de stock bajo usan el stock mínimo por almacén.
- Un producto con movimientos de inventario no se puede eliminar; se desactiva.

## Proveedores y compras

- Proveedores y compras viven en `/app/suppliers` y `/app/purchases`.
- Las compras se crean y editan como borradores; solo al recibirlas se suma stock al almacén.
- Se valida que no se repita el número de documento del mismo proveedor salvo que la compra anterior esté cancelada.
- Las compras importadas desde factura pueden conservar impuestos por línea.
- Las facturas de proveedor se suben en `/app/supplier-documents`: XML CFDI, PDF o foto (OCR/QR) para prellenar proveedor, líneas y totales; después se revisan y confirman como borrador o como compra recibida.
- Los pagos a proveedores se registran en el detalle de una compra recibida con monto, método, fecha, referencia y notas; no se puede exceder el saldo pendiente.

## Reportes

- Los reportes están en `/app/reports` (dueño/administrador) con filtros de fecha y sucursal.
- Incluyen ventas, utilidad, productos, cajeros, cajas, métodos de pago, inventario valorizado, compras, proveedores, cuentas por pagar y pagos a proveedores.
- Se exportan en CSV o Excel compatible (`.xls`) por sección.
- Los reportes programados están en `/app/reports/schedule`: se configuran varios programas por tienda con frecuencia diaria, semanal o mensual, destinatarios y formatos; se envían por correo.

## Reportes programados y correo

- El horario se interpreta en la zona horaria de la tienda.
- Diario envía el día anterior; semanal la semana anterior de lunes a domingo; mensual el mes anterior.
- Se pueden incluir a los dueños actuales y correos adicionales.
- El envío real depende de que el worker de colas y el scheduler estén corriendo.

## Configuración de la tienda

- En la configuración se edita el nombre de la tienda, moneda, zona horaria y pie de ticket.
- La moneda y la zona horaria se usan en reportes y fechas de la tienda.

## Escalamiento a humano

Indica que se necesita una persona (`needs_human = true`) cuando:

- El usuario pida hablar con una persona, soporte humano o un agente.
- Se trate de facturación, suscripción, pagos de la plataforma, reembolsos o cancelaciones.
- Se reporten errores, pérdida de datos, datos incorrectos, accesos no autorizados o problemas de seguridad.
- Se necesite consultar o modificar información específica de la cuenta, ventas, inventario, caja o usuarios que no puedas resolver con esta guía.
- El problema requiera cambiar configuración de servidor, correo, Reverb, impresión o base de datos.
- No estés seguro de la respuesta o la consulta esté fuera del alcance de TiendaLEVA.
