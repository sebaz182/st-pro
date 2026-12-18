# ST Pro

Sistema chico y configurable para **servicios técnicos** de reparación de equipos: PC, notebooks, celulares, electrónica. Se vende a distintas empresas del rubro. El núcleo del negocio es el **taller** y el sistema cubre todo el circuito, desde que el cliente ingresa el equipo hasta la **garantía de la reparación**.

## Estado

- **2026-12-17:** el usuario **aprobó** `docs/proyecto.md`, con las recomendaciones de la sección 20 salvo tres que resolvió distinto: IVA configurable (#2), ticket térmico con QR en v1 (#7) y un servidor por cliente (#13). El documento es la fuente de verdad para implementar.
- Repo privado propio `st-pro` en GitHub (cuenta `sebaz182`).
- **Paso 0 terminado** (2026-12-17): esqueleto y Seguridad extraída de SAC. Dependencias actualizadas con parches de seguridad (ya no son idénticas a SAC; `composer audit` limpio, `npm audit` con 3 moderados en `vue-tsc` 2, solo desarrollo).
- **Paso 1 terminado** (2026-12-17, versión 0.2.0): configuración del negocio (datos, logo, apariencia y regional), color de marca y tema de la empresa, tema por usuario, sistema modular (Agenda prendible; Stock, WhatsApp y Reserva online "Próximamente"), parámetros (`AppSettings`), mails con el nombre del negocio y CI en GitHub Actions. Revisión de seguridad con hallazgos corregidos. 657 tests y smoke de navegador en verde.
- **Paso 2 terminado** (2026-12-17, versión 0.3.0): Clientes con búsqueda normalizada, aviso de duplicados, alta rápida reutilizable (`QuickClientDialog`), historial y permisos para Recepción. Incluye el arreglo de los colores del negocio (selectores `html:root`, `html.dark`, `html.theme-brand`).
- **Paso 3 terminado** (2026-12-17, versión 0.4.0): catálogo de equipos (tipos con checklist, marcas, modelos, fallas frecuentes), equipos de clientes con IMEI y aviso de serie conocida, formulario reutilizable `DeviceFields`, menú lateral plegable y `DestructiveCommandGuard` (bloquea comandos destructivos sobre `st_pro`; para probar un `down()` usar `DB_DATABASE=st_pro_test`). Ojo: correr `db:seed` en una instalación viva repone lo que el negocio borró del catálogo.
- **Paso 4 terminado** (2026-12-18, versión 0.5.0): órdenes de trabajo según `docs/modulos/ordenes-de-trabajo.md` (decisiones en su sección 12): ingreso con checklist y fallas, estados con 409 si cambió, numeración con `NextSequenceValue`, diagnóstico, notas, contraseña cifrada que se revela por JSON, comprobante A4 de dos copias inmutable en `documents`, etiqueta térmica única con QR interno, `/ot/{number}`, página pública mínima `/r/{token}`, Configuración → Taller y PWA. Revisión de seguridad con hallazgos corregidos; quedan 3 recomendaciones bajas sin aplicar (mail y documento del cliente en el buscador del ingreso sin `clients.view`, regenerar link sin lock, 429 de `/r/{token}` sin `noindex`). 1293 tests y smoke de navegador en verde. Ojo: cada corrida del smoke deja una OT de prueba en `st_pro` (las OT no se borran, solo se anulan).
- **Paso 5 en curso** (rama `feature/presupuestos`): diseño aprobado el 2026-12-18 en `docs/modulos/presupuestos.md` (decisiones en su sección 13, todas según la recomendación). Adelanta del Paso 7 la decisión desde el link público y `workshop:daily` solo con el vencimiento. Recién en este paso una OT llega a "en reparación" desde la interfaz: el smoke tiene que recorrer pausar, reanudar y marcar lista desde ese estado.
- **Antivirus:** la PC tiene ESET; `tests/` está excluida porque `LogoHardeningTest.php` lleva muestras de ataques.
- `main` protegida (sin force push ni borrado, sin PR obligatorio). Trabajo en ramas `feature/*` que se mergean con `--no-ff`.
- **Autorización:** el chequeo de permisos de spatie está desactivado (`register_permission_check_method = false`) y lo hace un `Gate::before` propio en `AppServiceProvider`, que además niega los permisos de módulos apagados. Toda ruta de un módulo lleva el middleware `module:<clave>` (lo exige un test).
- **Permisos nuevos de un módulo:** van en `PermissionName` con `defaultRoles()` y, además, en una migración propia que los crea y los agrega a los roles por defecto existentes, buscándolos por `roles.key` (ejemplo: `2026_12_19_100001_grant_clients_permissions_to_default_roles.php`). Corre una sola vez: en una instalación existente agrega los permisos que falten en ese momento, y después lo que el administrador saque a mano no vuelve (ni la migración ni los seeders lo reponen).
- **Local:** los mails se envían por cola; hace falta `php artisan queue:work` corriendo (lo levanta el agente principal). Smoke de navegador: `BROWSER_EMAIL=qa@local.test BROWSER_PASSWORD=<de .env> npm run test:browser`, lo corre el agente principal porque los agentes no leen `.env`.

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
- **Etiqueta térmica** con QR que identifica el equipo y abre la OT desde el celular, en v1: una sola etiqueta por impresión, para pegar en el equipo. El comprobante de ingreso sale solo en A4 (dos copias); no hay ticket térmico del comprobante.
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
- **Definición de terminado:** tests de feature (incluido "sin permiso → 403"), y además `php artisan test`, `vendor/bin/pint --test`, `npm run lint`, `npm run format:check`, `npx vue-tsc --noEmit` y `npm run build` (los mismos controles que corre CI en GitHub).

## Reglas de trabajo con el usuario

- Reportar en español.
- Flujo de agentes: **arquitecto** (diseño que aprueba el usuario) → **base-de-datos** → **backend** → **frontend-ux** → **seguridad** → **qa**.
- Hacer commit y push después de cada paso verificado.
- Nunca commitear `.env`, y los agentes no lo leen ni lo modifican.
- Nunca borrar la base de desarrollo sin el OK explícito del usuario.
- Las pruebas son solo internas: nada de mails externos.
