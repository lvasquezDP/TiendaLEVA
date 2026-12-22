# Incidencias conocidas de las pruebas E2E

Las pruebas Playwright se implementan por tandas y módulo por módulo. Si una prueba descubre un bug
de frontend, el bug **no se corrige en la misma tanda**: la prueba se deja fallando con una
descripción clara del flujo y se documenta aquí para atacarlo en un cambio aparte.

## Formato

- **Módulo / spec:** archivo de prueba y nombre del test.
- **Comportamiento esperado:** lo que debería hacer la UI.
- **Comportamiento actual:** lo que ocurre en el navegador.
- **Estado:** abierto / corregido.

## Incidencias abiertas

### 1. Mensajes de autenticación muestran claves crudas de traducción

- **Módulo / spec:** `tests/e2e/specs/auth.spec.ts` — credenciales inválidas y reset de contraseña.
- **Comportamiento esperado:** errores y estados traducidos (por ejemplo “These credentials do not match our records.” y “Your password has been reset!”).
- **Comportamiento actual:** en `/login` se muestran literalmente `auth.failed` y `passwords.reset`. Faltan archivos de traducción en `lang/` (o publicar los de Laravel) para las claves usadas por auth y `PasswordBroker`.
- **Tests afectados:** `las credenciales inválidas muestran error y no abren el dashboard`, `permite solicitar recuperación y restablecer la contraseña con token`.
- **Estado:** abierto.

### 2. El flash de éxito del registro no se muestra en la configuración de tienda

- **Módulo / spec:** `tests/e2e/specs/auth.spec.ts` — registro y onboarding.
- **Comportamiento esperado:** tras crear la tienda, `/stores/{id}/settings?onboarding=1` muestra el mensaje `Tu tienda "..." está lista. Completa la configuración inicial.` (el controlador lo envía como `success`).
- **Comportamiento actual:** la página usa `AppLayout` (sin `FlashMessages`), así que el mensaje no se renderiza; solo aparece el aviso estático “Tu tienda está creada”.
- **Test afectado:** `el registro valida slug y contraseña, crea la tienda y muestra el onboarding`.
- **Estado:** abierto.
