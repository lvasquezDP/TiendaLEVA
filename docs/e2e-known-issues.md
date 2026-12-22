# Incidencias conocidas de las pruebas E2E

Las pruebas Playwright se implementan por tandas y módulo por módulo. Si una prueba descubre un bug
de frontend, el bug **no se corrige en la misma tanda**: la prueba se deja fallando con una
descripción clara del flujo y se documenta aquí para atacarlo en un cambio aparte.

## Formato

- **Módulo / spec:** archivo de prueba y nombre del test.
- **Comportamiento esperado:** lo que debería hacer la UI.
- **Comportamiento actual:** lo que ocurre en el navegador.
- **Estado:** abierto / corregido.

## Incidencias registradas

Las incidencias 1 a 5 ya están corregidas; se conservan como referencia del flujo y su cobertura E2E.

### 1. Mensajes de autenticación muestran claves crudas de traducción

- **Módulo / spec:** `tests/e2e/specs/auth.spec.ts` — credenciales inválidas y reset de contraseña.
- **Comportamiento esperado:** errores y estados traducidos (por ejemplo “These credentials do not match our records.” y “Your password has been reset!”).
- **Comportamiento actual:** en `/login` se muestran literalmente `auth.failed` y `passwords.reset`. Faltan archivos de traducción en `lang/` (o publicar los de Laravel) para las claves usadas por auth y `PasswordBroker`.
- **Tests afectados:** `las credenciales inválidas muestran error y no abren el dashboard`, `permite solicitar recuperación y restablecer la contraseña con token`.
- **Estado:** corregido (traducciones `lang/en/auth.php` y `lang/en/passwords.php`).

### 2. El flash de éxito del registro no se muestra en la configuración de tienda

- **Módulo / spec:** `tests/e2e/specs/auth.spec.ts` — registro y onboarding.
- **Comportamiento esperado:** tras crear la tienda, `/stores/{id}/settings?onboarding=1` muestra el mensaje `Tu tienda "..." está lista. Completa la configuración inicial.` (el controlador lo envía como `success`).
- **Comportamiento actual:** la página usa `AppLayout` (sin `FlashMessages`), así que el mensaje no se renderiza; solo aparece el aviso estático “Tu tienda está creada”.
- **Test afectado:** `el registro valida slug y contraseña, crea la tienda y muestra el onboarding`.
- **Estado:** corregido (`AppSidebarLayout` ahora renderiza `FlashMessages`).

### 3. El detalle de una venta por revisar deja la pantalla en blanco

- **Módulo / spec:** `tests/e2e/specs/sales.spec.ts` — ventas por revisar.
- **Comportamiento esperado:** `/app/sales/{id}` de una venta en estado `needs_review` muestra la cabecera, el aviso “Esta venta fue marcada para revisión”, la lista de motivos traducidos y el botón “Marcar como revisada” con confirmación.
- **Comportamiento actual:** la página queda en blanco por un error de React: `Objects are not valid as a React child (found: object with keys {type, field, client, server})`. `SaleController@show` envía `review_reasons` como objetos crudos (los que guarda `SaleSyncService`: `type`, `field`, `client`, `server`, etc.) y `resources/js/pages/tenant/sales/show.tsx` los trata como strings (`reviewReasonLabel(reason)` devuelve el objeto). Además React avisa de claves duplicadas `[object Object]` en la lista de motivos. Afecta a cualquier venta con `review_reasons` no vacío, incluido el flujo de revisión desde el backoffice.
- **Test afectado:** `muestra los motivos, pide confirmación y marca la venta como revisada` (se deja fallando intencionalmente).
- **Estado:** corregido (`reviewReasonLabel`/`reviewReasonKey` soportan strings y objetos estructurados, sin claves duplicadas).

### 4. El listado y el detalle de notas de crédito fallan con error 500

- **Módulo / spec:** `tests/e2e/specs/returns.spec.ts` — devoluciones y notas de crédito.
- **Comportamiento esperado:** tras registrar una devolución desde el detalle de una venta, redirige a `/app/credit-notes/{id}` mostrando la nota, y `/app/credit-notes` lista las notas emitidas.
- **Comportamiento actual:** `CreditNoteController@index` y `CreditNoteController@show` hacen eager loading de la relación `cashier` con `cashier:id,name`, pero `CreditNote::cashier()` es una relación `belongsTo(Membership::class)` y `memberships` no tiene columna `name`. En cuanto existe una nota, `/app/credit-notes` y `/app/credit-notes/{id}` devuelven 500 con `SQLSTATE[42S22]: Column not found: 1054 Unknown column 'name' in 'SELECT' ... from memberships`. La devolución sí se persiste (nota y reposición de stock), pero el formulario queda con la petición colgada/`nprogress-busy` sin redirigir. La lista vacía sí carga porque no ejecuta el eager load.
- **Test afectado:** `registra una devolución parcial con método distinto al original, muestra la nota y repone stock` (se deja fallando intencionalmente).
- **Estado:** corregido (se eliminó el eager load inválido de `cashier:id,name`; se usan los snapshots de la nota).

### 5. Validación personalizada de reportes programados muestra `validation.required`

- **Módulo / spec:** `tests/e2e/specs/report-schedules.spec.ts` — reportes programados.
- **Comportamiento esperado:** al elegir “Personalizado” sin marcar secciones y guardar, se muestra el mensaje `Selecciona al menos una sección para el reporte personalizado.`
- **Comportamiento actual:** el formulario muestra literalmente `validation.required`. `SaveReportScheduleRequest` define `sections.required_if` y `sections.min`, pero al enviar `sections: []` con `content_mode=custom` la regla `required` falla y no hay mensaje `sections.required` ni archivos de traducción de validación en `lang/`, por lo que se renderiza la clave cruda (misma causa de fondo que la incidencia #1).
- **Test afectado:** `valida que el reporte personalizado requiera al menos una sección` (se deja fallando intencionalmente).
- **Estado:** corregido (`SaveReportScheduleRequest` ahora define `sections.required` con el mensaje exacto en español y se añadió `lang/es/validation.php` con los mensajes predeterminados para evitar claves crudas de validación).
