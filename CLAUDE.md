# ST Pro

Sistema chico y configurable para **servicios técnicos** de reparación de equipos: PC, notebooks, celulares, electrónica. Se vende a distintas empresas del rubro. El núcleo del negocio es el **taller** y el sistema cubre todo el circuito, desde que el cliente ingresa el equipo hasta la **garantía de la reparación**.

## Estado

- **2026-12-17:** el usuario **aprobó** `docs/proyecto.md`, con las recomendaciones de la sección 20 salvo tres que resolvió distinto: IVA configurable (#2), ticket térmico con QR en v1 (#7) y un servidor por cliente (#13). El documento es la fuente de verdad para implementar.
- Repo privado propio `st-pro` en GitHub (cuenta `sebaz182`).
- **En curso:** Paso 0 del plan (sección 19), arranque del repo con Seguridad.
- Notas del arquitecto para el Paso 0:
  - En SAC, Seguridad no está aislada. `PermissionName`, `HandleInertiaRequests`, `ActivityController` y `EndpointAuthorizationTest` hacen referencia a otros módulos. La sección 3.2 explica cómo extraerla limpia.
  - Las versiones de las dependencias se fijan exactas, tomadas del `composer.lock` de SAC.

## Decisiones del usuario (no reabrir)

- **Una instalación por cliente**, no multiempresa. Cada servicio técnico tiene su propio sistema, su propia base y su subdominio.
- **Proyecto limpio**: un Laravel nuevo.
  - Del proyecto SAC Mandritta (`C:\laragon\www\erp-mandritta`) se trae **solo el módulo de Seguridad**: usuarios, roles, permisos, invitaciones, activity log y login.
  - La configuración del negocio y los clientes se diseñan de cero.
  - El Taller de SAC Mandritta (`docs/modulos/taller.md` en ese repo) es la referencia principal y se pueden portar piezas, simplificadas.
  - SAC-taller (`C:\laragon\www\sac-taller`), el proyecto para talleres de vehículos, sirve **solo de inspiración**. No es la base.
- **Todo autogestionable**: logo, nombre, datos generales y parámetros del negocio se editan desde el sistema. En `.env` solo van infraestructura y secretos.
- **Clientes básicos**, mucho más simples que en SAC Mandritta.
- **Agenda con turnos** que carga el personal. La reserva online queda para más adelante.
- **Presupuestos de reparación** con aprobación del cliente (también desde el link público), y **garantía de reparación**.
- **IVA configurable** en presupuestos: precios finales o IVA discriminado.
- **Ticket térmico** con QR que identifica el equipo y abre la OT desde el celular, en v1.
- **Hosting todo individual**: un servidor por cliente; el deploy masivo va por SSH.

## Stack (igual que SAC Mandritta)

- **Backend y frontend:** Laravel 12 (PHP 8.3), MySQL 8.4, Inertia 2 + Vue 3 + TypeScript, Tailwind, shadcn-vue, Ziggy.
- **Tests:** Pest. Corren contra la base `st_pro_test`.
- **Entorno local:** Laragon, `C:\laragon\www\st-pro` → http://st-pro.test, base de desarrollo `st_pro`.
- **Mails en local:** Mailpit. Nunca se mandan mails reales desde local.

## Convenciones (las mismas de SAC Mandritta)

- **Idioma:** el código va en inglés y todo texto visible en español, a través de `lang/es/`.
- **Capas:** controladores delgados; la lógica va en `app/Actions/<Modulo>/`, la validación en Form Requests y la autorización en Policies con permisos `<recurso>.<accion>`. Nunca se chequean nombres de rol.
- **Datos de negocio:** `SoftDeletes`, `created_by`/`updated_by` y activity log, que nunca guarda contraseñas ni tokens.
- **Listados:** paginados del lado del servidor, con filtros por query string.
- **Preparado para una API móvil:** nada de `session()`, `request()` ni `Inertia::` fuera de controladores y middleware.
- **Envíos al cliente:** se arman independientes del canal (mail hoy, WhatsApp más adelante).
- **Definición de terminado:** tests de feature (incluido "sin permiso → 403"), y además `php artisan test`, `vendor/bin/pint --test`, `npm run lint` y `npm run build`.

## Reglas de trabajo con el usuario

- Reportar en español.
- Flujo de agentes: **arquitecto** (diseño que aprueba el usuario) → **base-de-datos** → **backend** → **frontend-ux** → **seguridad** → **qa**.
- Hacer commit y push después de cada paso verificado.
- Nunca commitear `.env`, y los agentes no lo leen ni lo modifican.
- Nunca borrar la base de desarrollo sin el OK explícito del usuario.
- Las pruebas son solo internas: nada de mails externos.
