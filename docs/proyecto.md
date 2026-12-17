# ST Pro: documento de proyecto

**Estado: APROBADO por el usuario** (2026-12-17), con las recomendaciones de la sección 20 salvo las preguntas 2, 7 y 13, que el usuario resolvió distinto (ver 1.2). Lo diseñó el agente `arquitecto`. Las decisiones de la sección 1.2 son del usuario y no se reabren.

## Índice

1. Objetivo, alcance y decisiones
2. Usuarios, roles y permisos
3. Base y Seguridad
4. Configuración del negocio
5. Clientes
6. Equipos
7. Órdenes de trabajo
8. Presupuestos
9. Cobros
10. Entrega y retiro
11. Garantía
12. Agenda (módulo)
13. Avisos al cliente
14. Link público de consulta
15. Comprobantes PDF y etiqueta
16. Inicio e informes
17. Puesta en marcha de una instalación
18. Producción desde el inicio
19. Plan de implementación
20. Preguntas abiertas

---

## 1. Objetivo, alcance y decisiones

### 1.1 Objetivo

ST Pro es un sistema chico y configurable para **servicios técnicos de reparación** (PC, notebooks, celulares, consolas, electrónica). Su núcleo es el **taller**: cubre el circuito completo **turno → ingreso → diagnóstico → presupuesto → aprobación → reparación → aviso → cobro y entrega → garantía**. Se vende a distintas empresas del rubro, y cada una configura su marca, sus datos y sus parámetros sin tocar código.

### 1.2 Decisiones del usuario

| Tema | Decisión |
|---|---|
| Modelo de despliegue | **Una instalación por cliente**: base propia, subdominio propio, sin multiempresa. Cada alta nueva se instala con un comando (sección 17) |
| Código | **Proyecto limpio** con el stack de SAC Mandritta. De SAC se trae **solo Seguridad**; el Taller de SAC es referencia |
| Configuración | **Todo autogestionable**. En `.env` solo infraestructura y secretos |
| Clientes | Administración **básica** |
| Agenda | Turnos cargados por el personal. La reserva online queda como ampliación y no se bloquea |
| Presupuestos | Con aprobación del cliente |
| Garantía | Definida en este documento (sección 11) |
| IVA en presupuestos | **Configurable** en Configuración → Taller: precios finales con texto, o IVA discriminado con alícuota (sección 8) |
| Ticket térmico | **En v1**: comprobante de ingreso en ticket térmico, con QR que identifica el equipo y abre la OT desde el celular (sección 15) |
| Hosting | **Todo individual**: cada cliente en su propio servidor, sin compartir infraestructura (secciones 17 y 18) |
| Repositorio | Repo privado propio `st-pro` en GitHub |
| Nombres técnicos | Carpeta `C:\laragon\www\st-pro`, URL local `http://st-pro.test`, base `st_pro`, base de tests `st_pro_test` |

### 1.3 Stack y convenciones

Laravel 12 (PHP 8.3), MySQL 8.4, Inertia 2, Vue 3 con TypeScript, Tailwind, shadcn-vue, Ziggy, Pest, `spatie/laravel-permission`, `spatie/laravel-activitylog`, `barryvdh/laravel-dompdf`, `chillerlan/php-qrcode`, `brick/math`, `spatie/laravel-backup` y `laravel-vue-i18n`. **Todas las dependencias van con versión exacta.** Se toman de `composer.lock` y `package-lock.json` de SAC al momento del arranque.

Las convenciones son las de SAC Mandritta y se copian al `CLAUDE.md` de ST Pro:

- Código en inglés y textos en español, en `lang/es/`.
- Controladores delgados. La lógica va en `app/Actions/<Modulo>/`, sin `session()`, `request()` ni `Inertia::` fuera de controladores y middleware.
- Validación en Form Requests y autorización en Policies que consultan permisos `<recurso>.<accion>`. Nunca se chequean nombres de rol.
- SoftDeletes en las entidades de negocio.
- `created_by` y `updated_by` con `HasAuditColumns`, más activitylog con un log por módulo. Los cambios de datos no se borran nunca; los de `auth` se borran a los 90 días.
- Listados paginados en el servidor, con filtros por query string.
- Todo envío al cliente pasa por la bandeja `outbound_messages`, independiente del canal.
- Preparado para una API `/api/v1` con Sanctum (no entra en v1).

Diferencias con SAC:

- No existe el rol Gerencia ni su regla. Cada permiso declara sus **roles por defecto** en el enum (sección 2).
- **Moneda única por instalación**, configurable.
- **Zona horaria del negocio** configurable. La aplicación guarda todo en UTC y el "hoy" del negocio sale de `BusinessClock`.

### 1.4 Qué entra en la versión 1

Seguridad, Configuración del negocio con marca, Clientes, Equipos con catálogo, Órdenes de trabajo, Presupuestos, Cobros, Entrega, Garantía, Agenda de turnos, Avisos por mail con link a WhatsApp manual, Link público, Comprobantes PDF y etiqueta, Inicio, Informes mínimos, Instalador, despliegue multi-instancia, respaldos, alertas y CI.

### 1.5 Qué queda fuera de la versión 1

- WhatsApp por API y bot.
- Reserva online de turnos.
- Portal de clientes.
- API móvil.
- Stock de repuestos y proveedores: es la **próxima etapa** y entra como módulo (1.7). La v1 queda preparada.
- Facturación electrónica (AFIP/ARCA), caja diaria y arqueo.
- Fotos del ingreso.
- Firma digital en pantalla.
- Multi-sucursal y servicio a domicilio con ruteo.
- Importación de clientes (ver pregunta 6).
- Campana de notificaciones internas (ver pregunta 10).
- Exportar a Excel o PDF (en v1 solo CSV de informes).
- Panel central del proveedor para sugerencias y errores (etapa 2 de 18.1). La etapa 1, por mail, sí entra en v1 (Paso 10).

---

### 1.6 Sistema modular

ST Pro es **modular**: hay un núcleo que siempre está y módulos que el Administrador prende y apaga en Configuración → Módulos, sin tocar código.

| Módulo | Clave | Estado | Qué agrega |
|---|---|---|---|
| Núcleo | (siempre) | v1 | Seguridad, Configuración, Clientes, Equipos, Órdenes de trabajo, Presupuestos, Cobros, Entrega, Garantía, Avisos por mail, Link público, Comprobantes, Inicio e Informes |
| **Agenda** | `agenda` | v1, prendido por defecto | Turnos que carga el personal, horario de atención, días no laborables, recordatorios y "Recibir equipo" (sección 12) |
| **Stock de repuestos** | `stock` | Próxima etapa | Catálogo de repuestos, existencias, movimientos, proveedores y consumo desde la OT (1.7) |
| Sugerencias y errores | `feedback` | v1, Paso 10 (etapa 1 por mail); panel central después | Botón para mandar sugerencias y reportar errores al desarrollador |
| WhatsApp | `whatsapp` | Futuro | Envío de avisos por la API de WhatsApp |
| Reserva online | `online_booking` | Futuro, requiere Agenda | El cliente saca turno solo |

**Cómo funciona** (`App\Support\Modules`, enum `Module`):

- Cada módulo declara su clave, su nombre, sus dependencias, sus permisos, sus rutas, sus ítems de menú, sus tarjetas de Inicio y sus plantillas de aviso.
- Estado en `settings` (`modules.<clave>`). Lo cambia solo quien tiene `settings.modules` (Administrador) y queda en el log `settings`.
- **Apagado** significa:
  - las rutas responden 404 (middleware `module:<clave>`);
  - desaparece del menú, de Inicio, de Avisos y de la matriz de permisos;
  - los comandos programados del módulo no corren;
  - los permisos del módulo se niegan en el `Gate` aunque el rol los tenga.
- **Apagar no borra nada.** Los datos quedan y vuelven al prenderlo. Una OT que nació de un turno sigue mostrando el dato aunque la Agenda esté apagada.
- Un módulo con dependencias no se prende si falta la otra (por ejemplo, Reserva online sin Agenda).
- El núcleo no depende de ningún módulo. Los módulos se enganchan al núcleo por puntos de extensión: eventos de la OT (`WorkOrderReceived`, `WorkOrderReady`, `WorkOrderDelivered`, `QuoteAccepted`) y secciones opcionales de la ficha de la OT.
- Código por módulo en carpetas propias (`app/Actions/Agenda/`, `routes/agenda.php`, `resources/js/pages/agenda/`, `lang/es/agenda.php`, `tests/Feature/Agenda/`), así un módulo nuevo no toca los existentes.

### 1.7 Preparado para Stock de repuestos (próxima etapa)

La v1 no tiene stock, pero nada lo bloquea:

- `quote_lines.kind = part` ya distingue los repuestos de la mano de obra. El módulo Stock agrega `quote_lines.product_id` (nullable) para elegir el repuesto del catálogo, con precio sugerido.
- La OT tendrá una sección "Repuestos usados" (`work_order_parts`): se descuenta del stock **al usar el repuesto en la reparación**, no al presupuestar, y se devuelve si se anula.
- Tablas previstas: `products` (código, descripción, compatibilidad por tipo, marca y modelo de equipo del catálogo de la sección 6, costo, precio y stock mínimo), `stock_movements` (entradas, salidas, ajustes, siempre con motivo y usuario), `suppliers` y compras simples.
- Montos con `brick/math`, como presupuestos y cobros. Informe de margen por OT (precio menos costo de repuestos).
- Alertas de stock mínimo en Inicio.
- Se diseña en detalle (`docs/modulos/stock.md`) cuando termine la v1.

## 2. Usuarios, roles y permisos

### 2.1 Roles por defecto

Los roles solo agrupan permisos y son editables desde la interfaz, salvo Administrador. La tabla `roles` suma una columna `key` (estable, única y nullable) para que los seeders encuentren los roles por defecto aunque se hayan renombrado (idea de SAC-taller).

| Rol | `key` | `is_system` | Para quién |
|---|---|---|---|
| Administrador | `admin` | sí | Dueño del servicio técnico. Recibe **todos** los permisos (`PermissionSeeder` los sincroniza en cada deploy) |
| Recepción | `reception` | no | Mostrador: clientes, ingreso, turnos, cobros y entrega |
| Técnico | `technician` | no | Diagnóstico, presupuesto y reparación |

**Quién puede ser asignado como técnico** no es un permiso: es un atributo de la persona. Se guarda en `users.is_technician` (boolean, editable en Usuarios), así el Administrador no aparece como técnico solo porque tiene todos los permisos, y un dueño que repara se marca sin crear un rol. Lo usan la asignación de OT y la de turnos (filtro `assignableTechnicians()`: `is_technician` y no desactivado).

### 2.2 Catálogo de permisos

Enum `PermissionName` con `defaultRoles(): list<DefaultRole>`. Un test verifica que todo permiso nuevo declare sus roles. La migración de cada módulo crea los permisos y los asigna según `defaultRoles()`. En la tabla, A = Administrador, R = Recepción, T = Técnico.

| Permiso | Alcance | A | R | T |
|---|---|---|---|---|
| `users.view`, `users.create`, `users.update`, `users.deactivate`, `users.delete`, `users.change_email` | Usuarios (de Seguridad) | ✓ | | |
| `roles.view`, `roles.create`, `roles.update`, `roles.delete`, `roles.assign` | Roles (de Seguridad) | ✓ | | |
| `activity.view` | Registro de actividad global | ✓ | | |
| `settings.business` | Datos del negocio, logo, color, textos y plantillas de avisos | ✓ | | |
| `settings.workshop` | Parámetros del taller y catálogo de equipos | ✓ | | |
| `settings.modules` | Prender y apagar módulos (1.6) | ✓ | | |
| `settings.agenda` | Horario de atención, días no laborables y motivos de turno (módulo Agenda) | ✓ | | |
| `clients.view` | Listado y ficha de clientes | ✓ | ✓ | |
| `clients.create`, `clients.update` | Alta y edición de clientes | ✓ | ✓ | |
| `clients.delete` | Baja (soft delete) | ✓ | | |
| `clients.history` | Historial de cambios del cliente | ✓ | | |
| `work_orders.view` | Listado y ficha de OT y de equipos, presupuestos, comprobantes y etiqueta. Requisito de todos los demás `work_orders.*` | ✓ | ✓ | ✓ |
| `work_orders.create` | Ingreso, incluido el cobro del diagnóstico al ingresar | ✓ | ✓ | |
| `work_orders.update` | Editar datos de ingreso, regenerar comprobante y link, reenviar avisos, notas propias | ✓ | ✓ | ✓ |
| `work_orders.assign` | Asignar o reasignar técnico | ✓ | ✓ | |
| `work_orders.diagnose` | Tomar la OT, diagnosticar, reparar, pausar, marcar lista y evaluar garantía | ✓ | | ✓ |
| `work_orders.quote` | Armar, enviar y revisar presupuestos | ✓ | | ✓ |
| `work_orders.decide` | Registrar aceptación o rechazo y el retiro sin reparar | ✓ | ✓ | ✓ |
| `work_orders.collect` | Registrar cobros | ✓ | ✓ | |
| `work_orders.void_payments` | Anular cobros | ✓ | | |
| `work_orders.deliver` | Registrar el retiro | ✓ | ✓ | |
| `work_orders.cancel` | Anular una OT | ✓ | ✓ | |
| `work_orders.view_password` | Ver la contraseña o patrón del equipo (cada vista queda en el log) | ✓ | | ✓ |
| `work_orders.warranty_override` | Aceptar una garantía fuera de plazo (cortesía) | ✓ | | |
| `work_orders.history` | Historial de cambios de la OT | ✓ | | ✓ |
| `work_orders.notes_all` | Editar y borrar notas internas de otros usuarios | ✓ | | |
| `appointments.view` | Ver la agenda | ✓ | ✓ | ✓ |
| `appointments.manage` | Crear, editar, reprogramar, cambiar estado y recibir el equipo | ✓ | ✓ | |
| `reports.view` | Informes y cobros del día en Inicio | ✓ | | |

Recepción carga la contraseña del equipo pero no la vuelve a ver. El Técnico no recibe `clients.view`: la OT le muestra el nombre y el teléfono del cliente.

---

## 3. Base y Seguridad

### 3.1 Qué se trae de SAC Mandritta

Se trae del HEAD de `main` de SAC, que ya incluye las mejoras de seguridad posteriores al módulo: `disablePutenv`, `dontFlash`, `trustHosts`, limitadores y `ShouldBeEncrypted`. El diseño de referencia es `docs/modulos/seguridad.md`, que se copia y se ajusta.

| Capa | Archivos |
|---|---|
| Migraciones | Las tres de Laravel, `create_permission_tables`, las tres de `activity_log`, `alter_users_table_for_security`, `create_user_invitation_tokens_table`, `add_is_system_to_roles_table`, `add_mobile_phone_to_users_table` (opcional) y `add_notification_preferences` (no, ver 3.2). Nuevas: `add_key_to_roles_table` y `add_is_technician_to_users_table`. **Se reescriben con fecha nueva** y se dejan afuera las de datos de SAC (`move_authentication_events…`, `convert_morph_types…`) |
| Modelos | `User`, `Role`, `Concerns/HasAuditColumns` |
| Acciones | `app/Actions/Security/*` (14 acciones) |
| Controladores | `Security/*`, `Auth/*` del starter kit ya ajustados, `Auth/AcceptInvitationController`, `Settings/ProfileController`, `Settings/PasswordController` |
| Requests, Policies | `Security/*`, `Auth/AcceptInvitationRequest`, `Settings/PasswordUpdateRequest`; `UserPolicy`, `RolePolicy`, `ActivityPolicy` |
| Notificaciones y listeners | `UserInvitationNotification`, `ResetPasswordNotification`, `EmailChangedNotification`, `LogAuthenticationActivity` |
| Comandos | `RecoverAdminAccess` (`admin:recover`), `PruneAuthActivity` (`activity:prune-auth`) |
| Middleware | `EnsureUserIsActive`, `HandleInertiaRequests` (reducido), `TrustProxies` |
| Soporte y enums | `ActivityCauser`, `SecurityActivity`, `AppUrl`; `PermissionName` (solo los casos de Seguridad), `ActivityLog`, `ActivityEvent`, `UserStatus`, `UserUpdateOutcome` |
| Seeders | `PermissionSeeder`, `AdminUserSeeder`, `DefaultRolesSeeder` (reescrito con `key`), `BrowserTestUserSeeder` (`qa@local.test`, solo en local) |
| Frontend | `pages/users`, `pages/roles`, `pages/activity`, `pages/auth`, `pages/settings` (perfil y contraseña); `components/users/UserForm.vue`, `components/roles/PermissionMatrix.vue`, `components/Pagination.vue`, layout y sidebar |
| Textos | `lang/es/{auth,passwords,validation,pagination,users,roles,permissions,invitations,activity}.php`, `lang/es.json` |
| Tests | `tests/Feature/Security/**` (menos `ManagementRoleTest`, que se reemplaza por `DefaultRolesTest`), `tests/Feature/Auth/**`, `tests/Unit/ArchitectureTest.php` |
| Configuración | `config/auth.php` (broker `invitations`, `initial_admin`), `config/permission.php`, `config/activitylog.php`, `bootstrap/app.php`, `phpunit.xml` (base `st_pro_test`), `.env.example` |

### 3.2 Cómo se extrae limpio

1. **No se copia el repo.** Se crea un Laravel nuevo con el starter kit de Vue, con las mismas versiones exactas, y se copian los archivos de 3.1.
2. **Se depura con búsqueda.** `grep -rniE "client|ticket|quote|task|agenda|workshop|work_?order|whatsapp|suggestion|catalog|expiration|Module::|AppSettings|listing"` sobre `app/`, `resources/js/`, `routes/`, `lang/` y `tests/` tiene que dar **cero** resultados, salvo falsos positivos documentados. Puntos conocidos:
   - `HandleInertiaRequests`: se quitan `modules`, `listing_limits`, `notifications_*`, `whatsapp_badge` y `suggestions_new_count`. Quedan `name`, `app.version`, `auth`, `flash` y, más adelante, `brand` (sección 4).
   - `ActivityController::SUBJECT_TYPES`: solo `user` y `role`. Cada módulo suma los suyos.
   - `EndpointAuthorizationTest`: se queda solo con las rutas de Seguridad. Cada módulo agrega las suyas.
   - Sidebar: solo el grupo "Administración".
   - `PermissionName`: solo los casos de 2.2 correspondientes a Seguridad.
3. **Morph map desde el día uno**: `user` y `role`, con `Relation::enforceMorphMap`.
4. **Ajustes propios de ST Pro**: `roles.key`, `users.is_technician` (en el formulario y en el log) y `DefaultRole` con `defaultRoles()`.
5. **Verificación**: la suite de Seguridad en verde contra `st_pro_test`, más Pint, lint, `vue-tsc` y build.

---

## 4. Configuración del negocio

### 4.1 Almacenamiento

Hay dos piezas, porque los datos son de dos tipos distintos.

- **`business_profile`**: una sola fila con columnas tipadas, para la identidad y los datos que se imprimen. Así hay validación, casts y log por columna. La acción `UpdateBusinessProfile` toma la fila con `lockForUpdate` y la crea si no existe. Columnas:
  - `name` (único campo obligatorio), `legal_name`, `tax_id` (CUIT), `tax_condition` (enum)
  - `street`, `city`, `province` (enum), `postal_code`
  - `phone`, `whatsapp` (E.164), `email`, `website`, `social_media`, `opening_hours_text`
  - `logo_path`, `logo_raster_path` (PNG para PDF y mails), `brand_color` (`#rrggbb`)
  - `timezone` (default `America/Argentina/Buenos_Aires`), `currency_code` (default `ARS`), `currency_symbol` (default `$`)
  - `document_footer`, auditoría y timestamps
- **`settings`**: clave y valor para parámetros y textos (patrón de SAC). Los defaults viven en `config/stpro.php` y los textos por defecto en `lang/es/*`; sin fila, vale el default. Se leen con `AppSettings` y los cambios van al log `settings`. Un parámetro secreto (por ejemplo, un token de API) nunca va en `settings`: va en `.env` o, si debe editarse desde el sistema, cifrado y fuera del log.

### 4.2 Qué se porta de SAC-taller (como idea, con código nuevo)

- **`LogoProcessor`**: PNG y JPG se recodifican con GD; los SVG se sanean con `enshrined/svg-sanitize` y se genera además una versión PNG. El logo se guarda en el disco privado y se sirve por ruta, con caché inmutable.
- **`BrandColor`** y temas (colorimetría del negocio y tema por usuario): ver 4.2.1.
- **`BusinessDetails`**: con la regla "lo que no está cargado no se imprime". La usan los PDF, los mails y el link público.
- **`BusinessClock`**: "hoy" y límites de días en la zona del negocio.
- **Remitente de mails**: el nombre es el del negocio y el Reply-To es su mail de contacto. La dirección SMTP queda en `.env`.

#### 4.2.1 Colorimetría y temas

Hay dos niveles: **la empresa define su identidad** (color de marca y un tema propio) y **cada usuario elige con qué tema trabaja**.

**A. Temas que elige cada usuario**

| Tema | Qué es |
|---|---|
| Claro | Fondos claros, con el color de marca de la empresa en botones, links, foco y menú |
| Oscuro | Fondos oscuros, con el color de marca ajustado para modo oscuro |
| Según el sistema | Claro u oscuro según el sistema operativo o el celular, y cambia solo |
| **Tema de la empresa** | La paleta completa que definió la empresa (B). Solo aparece si la empresa lo activó |

- Se guarda **por usuario en la base** (`users.theme`: `light`, `dark`, `system` o `brand`), así lo sigue en cualquier equipo, y además en una cookie para pintar la primera carga sin parpadeo.
- Se cambia desde Mi perfil → Apariencia y desde un acceso rápido en el menú del usuario.
- **Default de un usuario nuevo**: el tema de la empresa si está activo; si no, "Según el sistema". La empresa puede elegir otro default (`appearance.default_theme`).
- Si la empresa desactiva su tema, quien lo tenía elegido pasa al default sin error.

**B. Lo que define la empresa** (Configuración → Negocio, sección Apariencia, junto con los datos y el logo; `settings.business`)

1. **Color de marca** (`business_profile.brand_color`, `#rrggbb`, nullable): se usa en Claro, Oscuro y Según el sistema. Sin color, tema neutro.
2. **Tema de la empresa** (`business_profile.theme`, json, nullable, y `theme_enabled`): una paleta a gusto, con colores propios:
   - **Base**: clara u oscura (define el punto de partida del resto de las variables).
   - **Colores editables**: principal (botones y links), secundario o acento, fondo de la página, fondo de tarjetas y paneles, fondo del menú lateral, y menú lateral activo.
   - **Lo que no se edita a mano**: los colores de texto encima de cada fondo, los bordes y los estados (error, éxito, aviso). Se calculan solos para que **siempre se lea bien**, sin importar la combinación que elija la empresa.
   - **Puntos de partida**: unas paletas sugeridas para arrancar (por ejemplo, Azul técnico, Verde, Naranja, Grafito y Bordó), que después se retocan.
3. **Pantalla**: selector de color con campo hexadecimal y muestra para cada color, la fila de **colores sugeridos**, la **vista previa en vivo** de los cuatro temas (botón, menú lateral, tarjeta, tabla, aviso y encabezado de PDF) antes de guardar, y "Restablecer".

**C. Cálculo** (`App\Support\BrandColor` y `App\Support\ThemePalette`, clases puras con tests; mecanismo portado de SAC-taller, `docs/modulos/configuracion.md` 4.6 de ese repo)

- Del color de marca: variables HSL de `app.css` para claro y oscuro (`--primary`, `--primary-foreground`, `--ring`, `--sidebar-primary`, `--sidebar-primary-foreground`, `--sidebar-ring`). Si el color no llega a contraste 3:1 contra el fondo, se oscurece (claro) o se aclara (oscuro) hasta llegar.
- Del tema de la empresa: el juego completo de variables (`--background`, `--foreground`, `--card`, `--popover`, `--primary`, `--secondary`, `--accent`, `--muted`, `--border`, `--input`, `--ring`, `--sidebar-*` y sus `*-foreground`).
- **Texto encima de cualquier fondo**: blanco o casi negro, el de mejor contraste (objetivo 4.5:1). Los colores de error, éxito y aviso se ajustan al fondo para llegar a 3:1.
- Validación al guardar: si una combinación queda por debajo de lo mínimo aun después del ajuste, se avisa en la pantalla y se guarda igual.

**D. Cómo se aplica**

- `app.blade.php` imprime `<style id="brand-theme">` con tres bloques: `:root` (claro con marca), `.dark` (oscuro con marca) y `.theme-brand` (tema de la empresa), y pone la clase del tema del usuario en `<html>` desde la cookie, **sin parpadeo**.
- `useAppearance` (del starter kit) se amplía a los cuatro temas y sincroniza con el servidor. `useBrandTheme` actualiza las variables en cada navegación de Inertia, siempre con `textContent`, nunca `innerHTML`.
- **Fuera del sistema**: los mails y los PDF usan siempre el **color de marca** sobre fondo blanco, para que se lean y se impriman bien. El link público usa el tema de la empresa si está activo y, si no, el color de marca. El ticket térmico y la etiqueta van en blanco y negro.
- **Junto con los colores**: logo, favicon generado del logo y nombre del negocio en la pestaña y el menú. El nombre del producto (`APP_NAME`) nunca se muestra al cliente final.
- Se corrige de paso `--sidebar-primary` en `.dark` de `app.css` si viene con comas (rompe la opacidad), como en SAC-taller.

### 4.3 Parámetros (`settings`)

| Clave | Default | Uso |
|---|---|---|
| `numbering.work_order_prefix` / `start` | `OT-` / 1 | Código visible y número inicial, para seguir la numeración en papel |
| `numbering.quote_prefix` | `P-` | Presupuestos |
| `workshop.diagnosis_fee` | 0 | Ingreso de diagnóstico. Con 0 no se cobra |
| `workshop.diagnosis_fee_deductible` | true | Si el diagnóstico se descuenta de la reparación |
| `workshop.warranty_days` | 90 | Garantía por defecto |
| `workshop.warranty_claim_charges_fee` | false | Si una garantía rechazada cobra diagnóstico |
| `workshop.quote_validity_days` | 15 | Validez del presupuesto |
| `workshop.vat_mode` | `included` | `included`: precios finales con el texto `workshop.prices_text`; `itemized`: precios netos con IVA discriminado |
| `workshop.vat_rate` | 21 | Alícuota de IVA para `itemized` (porcentaje, admite 10,5 y 27) |
| `workshop.prices_text` | "Precios con IVA incluido" | Texto del presupuesto en modo `included` |
| `workshop.intake_receipt_format` | `a4` | `a4` (dos copias) o `thermal` (ticket térmico) |
| `workshop.thermal_width_mm` | 80 | Ancho del papel térmico: 58 u 80 |
| `workshop.public_quote_decision` | true | Aceptar o rechazar desde el link público (pregunta 3) |
| `workshop.pickup_reminder_days` / `abandon_warning_days` / `abandon_days` | 7 / 15 / 90 | Retiro y abandono |
| `workshop.pickup_code_enabled` | true | Código de retiro para terceros |
| `workshop.public_link_days_after_close` | 30 | Vigencia del link |
| `workshop.payment_methods` | efectivo, transferencia, débito, crédito, Mercado Pago | Medios habilitados (subconjunto del enum) |
| `workshop.label_size` y medidas, `label_copies` | 62×29 mm, 1 | Etiqueta |
| `workshop.intake_terms`, `warranty_terms`, `pickup_info` | textos de `lang/es` | Condiciones, garantía, dónde y cuándo retirar |
| `workshop.status_texts.<estado>` | textos de `lang/es` | Texto al cliente por estado |
| `messages.<plantilla>.enabled` / `.text` | true / texto de `lang/es` | Aviso activo y párrafo editable de cada aviso |
| `modules.agenda` | true | Módulo Agenda prendido o apagado (1.6) |
| `appearance.default_theme` | `brand` si está activo, si no `system` | Tema de los usuarios nuevos |

### 4.4 Pantallas

Configuración con pestañas, cada una con su permiso:

- **Negocio** (`settings.business`): una sola pantalla con todo lo que identifica al comercio, en secciones:
  1. **Datos**: nombre, razón social, CUIT y condición de IVA, domicilio, contacto, redes, horario en texto, pie de los comprobantes.
  2. **Logo**: subir, ver y quitar; de él sale el favicon.
  3. **Apariencia**: color de marca, tema de la empresa con sus colores, tema por defecto de los usuarios, sugeridos y vista previa en vivo (4.2.1).
  4. **Regional**: zona horaria y moneda.
  La vista previa usa el logo y el nombre cargados en la misma pantalla, aunque todavía no se hayan guardado.
- **Avisos**: activar cada plantilla y editar su texto (`settings.business`).
- **Taller**: parámetros, textos, numeración y etiqueta (`settings.workshop`).
- **Equipos**: tipos, marcas, modelos y accesorios por tipo (`settings.workshop`).
- **Agenda**: horario, días no laborables y motivos (`settings.agenda`). Solo con el módulo prendido.
- **Módulos**: prender y apagar cada módulo, con su descripción y dependencias (`settings.modules`).

La numeración solo se puede cambiar mientras no haya OT, o hacia un número mayor al último.

---

## 5. Clientes

**`clients`** (SoftDeletes, auditoría, log `clients`):

| Columna | Notas |
|---|---|
| `type` | Enum `individual` (Particular, default) o `business` (Empresa) |
| `name` | Nombre y apellido o razón social. Obligatorio. Más `name_normalized` para buscar |
| `document_type`, `document_number` | DNI, CUIT u otro. Opcionales. `index(document_number)` |
| `tax_condition` | Opcional; default Consumidor final |
| `mobile_phone`, `mobile_e164` | Celular. `mobile_e164` se calcula al guardar y lleva índice: alimenta la búsqueda, WhatsApp y el bot futuro |
| `phone`, `email` | Opcionales. `index(email)` |
| `address`, `city` | Opcionales |
| `notes` | Interno. Máximo 2000 caracteres |

Reglas:

- Se exige **nombre y al menos un medio de contacto** (celular o mail).
- **Duplicados**: coincidencia de celular normalizado, documento o mail. Es un aviso con "Cargar igual", no un bloqueo.
- **Alta rápida desde el ingreso y desde el turno**, en un diálogo, con la acción `CreateClient`. Es la misma acción del ABM.
- Un cliente con OT abiertas se puede dar de baja con aviso. Sus OT quedan en solo lectura, salvo la entrega.
- No hay contactos múltiples. La OT tiene campos opcionales de "quién trae el equipo" (sección 7) para cubrir al familiar o al cadete.
- **Portal futuro**: se agregaría `clients.user_id` nullable o un guard propio. Nada lo impide.

**Pantallas**:

- `clients/Index`: búsqueda por nombre, celular, documento o mail; filtro por tipo; 15 por página.
- `clients/Create`, `clients/Edit`.
- `clients/Show`: datos; botones de WhatsApp (`wa.me`) y llamada; pestañas de Equipos, OT (con filtros), Turnos e Historial.

---

## 6. Equipos

| Tabla | Campos clave | Notas |
|---|---|---|
| `device_types` | `name` (único), `accessory_options` (json), `intake_checklist` (json: lista de ítems a probar), `requires_imei` (bool), `sort_order`, `is_active` | Sembrados: Celular, Tablet, Notebook, PC, All in one, Consola, Impresora, Monitor, TV, Otro. Cada tipo tiene su lista de accesorios; por ejemplo, Celular: chip, tarjeta SD, funda, cargador |
| `device_brands` | `name`, `name_normalized` (único), `is_active` | Independiente del tipo |
| `device_models` | `device_brand_id`, `device_type_id`, `name`, `name_normalized`; `unique(brand, type, normalized)` | Se crean al vuelo desde el ingreso, con dedupe |
| `devices` (SoftDeletes, auditoría, log `workshop`) | `client_id` (restrict), `device_type_id`, `device_brand_id`, `device_model_id` (nullable), `variant` (texto libre: "128 GB, negro"), `serial_number`, `serial_normalized` (índice, **no único**), `notes` | Ficha con el historial de OT del equipo |

- El catálogo inicial es un seeder idempotente con marcas y modelos comunes, editable.
- Un tipo, marca o modelo en uso no se borra: se desactiva.
- Al cargar un número de serie o IMEI que ya pasó por el taller, el sistema avisa con link a las OT anteriores, sin bloquear.
- **Pantallas**: `devices/Show` (datos y todas sus OT) y `devices/Index` (búsqueda por serie o IMEI).

**Checklist de ingreso** (por tipo de equipo):

- Cada tipo trae su lista de ítems a probar al recibir el equipo, sembrada y editable en Configuración → Equipos. Por ejemplo, Celular: enciende, pantalla, táctil, cámaras, carga, audio, micrófono, wifi y señal, botones, biometría. Notebook: enciende, pantalla, teclado, touchpad, carga, puertos, wifi, audio.
- Al ingresar, cada ítem se marca **Funciona**, **No funciona** o **No se pudo probar** (por ejemplo, porque el equipo no enciende), con una observación opcional.
- Se guarda en la OT (`work_orders.intake_checklist`, json con el texto del ítem copiado, para que cambiar la lista no altere las OT viejas).
- Se imprime en el comprobante de ingreso (A4 y ticket) y el cliente lo firma: es la prueba del estado en que entró el equipo.
- No es obligatorio completarlo, salvo que el negocio lo active (`workshop.intake_checklist_required`).

**Fallas frecuentes** (`common_faults`: `name`, `device_type_id` nullable para las que valen para todos, `sort_order`, `is_active`):

- Textos rápidos para la falla que declara el cliente: "No enciende", "Pantalla rota", "No carga", "Se moja", "Lento", "Virus", "No da imagen".
- En el ingreso aparecen como botones según el tipo de equipo. Un clic agrega el texto a `problem_description`, que sigue siendo editable.
- Sembradas y editables en Configuración → Equipos. Sirven también para el informe de fallas más comunes.

---

## 7. Órdenes de trabajo

### 7.1 `work_orders` (SoftDeletes sin ruta de borrado, auditoría, log `workshop`)

Es la de SAC simplificada.

- **Identificación**: `number` (único, secuencia `work_orders`, route key; accessor `code` con prefijo).
- **Vínculos**: `client_id`, `device_id` (del mismo cliente), `technician_id` (nullable), `appointment_id` (nullable, único), `warranty_of_id` (nullable → `work_orders`).
- **Estado**: `status` y `outcome`. No son fillable; los fijan las acciones.
- **Ingreso**:
  - `brought_by_name` y `brought_by_phone` (opcionales).
  - `problem_description`, `accessories` (json), `accessories_other`, `physical_condition`, `data_backup_authorized`.
  - `device_password` (cast `encrypted`, en `$hidden`, fuera del log) con `device_password_type` (`pin`, `password` o `pattern`; el patrón se carga en una grilla de 3×3) y `device_password_erased_at`.
  - `diagnosis_fee` (copiado de configuración) y `diagnosis_fee_note` (obligatoria si el monto difiere).
- **Diagnóstico y reparación**: `diagnosis`, `diagnosed_at`/`diagnosed_by`, `estimated_delivery_on`, `work_performed`.
- **Fechas**: `received_at`, `ready_at`, `pickup_reminder_sent_at`, `abandon_warning_sent_at`, `abandoned_at`.
- **Entrega**: `delivered_at`/`delivered_by`, `picked_up_by_name`, `pickup_identification`, `picked_up_by_document`, `picked_up_by_holder`, `pickup_code` (encrypted), `delivered_with_balance_note`.
- **Garantía**: `warranty_days`, `warranty_until`, `warranty_scope` (sección 11).
- **Reclamo de garantía**: `warranty_claim_status` (`pending`, `covered` o `not_covered`), `warranty_claim_reason`, `warranty_courtesy` (bool).
- **Anulación**: `cancelled_at`/`cancelled_by`/`cancel_reason`.
- **Avisos y link**: `notify_client`, `public_token_hash` (único), `public_token` (encrypted), `public_token_created_at`.

Índices: los de SAC, es decir `(status, received_at)`, `(technician_id, status)`, `(client_id, received_at)`, `(device_id, received_at)`, `(status, ready_at)`, `(status, estimated_delivery_on)`, `warranty_of_id` y `delivered_at`.

Tablas hijas:

- `work_order_notes`: notas internas; nunca van al cliente.
- `work_order_payments`: sección 9.
- `documents`: sección 15.

### 7.2 Estados y transiciones

Enum `WorkOrderStatus` con `label()`, `clientText()`, `isOpen()`, `isFinal()` y `canTransitionTo()`.

| Desde | Hacia | Acción | Permiso y condición |
|---|---|---|---|
| (alta) | `received` | `CreateWorkOrder` | `work_orders.create` |
| `received` | `in_diagnosis` | `StartDiagnosis` | `diagnose`. Sin técnico asignado, se asigna a quien la toma |
| `in_diagnosis` | `awaiting_approval` | `SendQuote` | `quote`. Exige diagnóstico y fecha tentativa de entrega |
| `in_diagnosis` | `in_repair` | `StartRepair` | `diagnose`. **Solo garantía cubierta** o reparación sin cargo confirmada (pregunta 4) |
| `in_diagnosis` | `ready_for_pickup` | `MarkReady` (`not_repairable`, `no_fault_found`) | `diagnose`. Diagnóstico obligatorio |
| `awaiting_approval` | `in_repair` | `AcceptQuote` | `decide`, o el cliente desde el link público |
| `awaiting_approval` | `ready_for_pickup` (`quote_rejected`) | `RejectQuote` | `decide`, o el link público. El diagnóstico queda cobrado |
| `awaiting_approval` (ampliación) | `in_repair` | `RejectQuote` del adicional | Se sigue con lo ya aceptado |
| `in_repair` | `awaiting_approval` | `SendQuote` adicional (ampliación) | `quote` |
| `in_repair` ↔ `waiting_parts` | | `Pause` / `Resume` | `diagnose`. Motivo obligatorio |
| `in_repair`, `waiting_parts` | `ready_for_pickup` | `MarkReady` (`repaired` o `not_repairable`) | `diagnose`. `work_performed` o motivo obligatorio |
| `ready_for_pickup` (`quote_rejected`) | `awaiting_approval` | `SendQuote` revisión | El cliente cambió de opinión antes de retirar |
| `received`, `in_diagnosis`, `awaiting_approval` | `ready_for_pickup` (`withdrawn`) | `WithdrawWorkOrder` | `decide` |
| `ready_for_pickup`, `abandoned` | `delivered` | `DeliverWorkOrder` | `deliver` |
| `ready_for_pickup` | `abandoned` | Comando diario | Sistema, a los N días de `ready_at`. Solo marca |
| `received`, `in_diagnosis` | `cancelled` | `CancelWorkOrder` | `cancel`. Motivo obligatorio y sin cobros vigentes |

Reglas:

- Toda transición corre en transacción con `lockForUpdate`, verifica el estado esperado (si cambió: 409 "La OT cambió, recargá") y registra un evento con `from` y `to` en el log `workshop`.
- Los estados ligados al presupuesto solo los mueven las acciones de presupuesto.
- `delivered` y `cancelled` son finales. Un problema posterior es un reingreso: una garantía o una OT nueva.
- La contraseña del equipo se borra al entregar, anular o abandonar.
- La fecha tentativa de entrega se puede cambiar; cada cambio queda en el log. El listado marca "Atrasada" si pasó la fecha y la OT no está lista.

### 7.3 Pantallas

- **`work-orders/Index`**:
  - Pestañas rápidas: Abiertas, Para diagnosticar, Esperando aprobación, En reparación, Listas, Abandonadas, Garantías.
  - Filtros: búsqueda por OT, cliente, celular, serie o IMEI, marca o modelo; técnico; "Mis OT"; "Atrasadas"; "Con saldo"; "Presupuesto vencido"; fechas.
- **`work-orders/Create`**, pensada para el mostrador: cliente con alta rápida, equipo (existente o nuevo), falla con botones de fallas frecuentes, checklist de ingreso del tipo de equipo, accesorios según el tipo de equipo, estado físico, contraseña o patrón, respaldo autorizado, diagnóstico (cobrar ahora o dejar pendiente), "Garantía de OT-…" y "Avisar al cliente". Al guardar abre el diálogo de impresión de etiqueta y comprobante.
- **`work-orders/Show`**: encabezado con acciones según los permisos (`can`), cliente, equipo y sus OT anteriores, ingreso, contraseña ("Ver"), diagnóstico, presupuestos, trabajo realizado, cobros y saldo, garantía, comprobantes, avisos enviados, link público, notas internas e historial.
- **`work-orders/Edit`**: datos de ingreso, sin cambiar el cliente.

---

## 8. Presupuestos

Como en ST Pro solo hay presupuestos de taller, **no se usa el motor compartido de SAC** ni la columna `origin`: son tablas propias y simples.

**`quotes`** (auditoría, log `workshop`, sin SoftDeletes):

- `work_order_id`, `number` (único, secuencia `quotes`), `revision` (1, 2, …), `previous_quote_id` (nullable).
- `kind`: `initial` o `extension` (ampliación).
- `status`: `draft`, `sent`, `accepted`, `rejected`, `expired` o `superseded`.
- `subtotal`, `vat_mode` y `vat_rate` (copiados de configuración al crear; editables en `draft`), `vat_amount` (0 en modo `included`), `deduction_amount` (diagnóstico a descontar, solo en el inicial si `diagnosis_fee_deductible`), `total` (subtotal + IVA), `amount_due` (máximo entre 0 y total menos deducción).
- `valid_until`, `estimated_delivery_on` (copiada al enviar), `notes_for_client`.
- `sent_at`/`sent_by`.
- `decided_at`, `decided_by` (nullable si decidió el cliente), `decision_channel` (`counter`, `phone`, `whatsapp`, `email` o `public_link`), `decision_ip` (solo para `public_link`), `rejection_reason`.
- `snapshot` (json).

**`quote_lines`**: `quote_id`, `kind` (`labor`, `part` u `other`), `description`, `quantity` (decimal 10,2), `unit_price` (decimal 12,2), `line_total`, `sort_order`.

Reglas:

- Se crea **solo desde la OT**. Las líneas se editan solo en `draft`. Los cálculos se hacen en el servidor con `brick/math`.
- **Enviar** congela el presupuesto: queda inmutable, genera el PDF y lo encola como aviso.
- **Revisión**: crea una copia en borrador con `revision + 1`. Al enviarla, la anterior pasa a `superseded`.
- **Ampliación** (`extension`): un presupuesto nuevo mientras la OT está en `in_repair`. No lleva deducción.
- **Vencimiento**: el comando diario pasa a `expired` los presupuestos `sent` con `valid_until` vencido. La OT sigue en `awaiting_approval` con la marca "Presupuesto vencido". Recepción lo puede aceptar fuera de término (queda en el log) o enviar una revisión.
- **Aceptar o rechazar**: en el mostrador o por teléfono lo registra el personal (`decide`), y el cliente puede hacerlo desde el link público (sección 14). Llama a `SyncWorkOrderWithQuote` dentro de la misma transacción.
- **Precios e IVA** (pregunta 2, configurable): en modo `included` los precios de las líneas son finales y el PDF muestra `workshop.prices_text`; en modo `itemized` son netos y el presupuesto discrimina subtotal, IVA (`vat_rate`) y total. El modo queda congelado en cada presupuesto, así que cambiar la configuración no altera los ya enviados. El diagnóstico se descuenta del total final.
- **Pantallas**: `work-orders/quotes/Create|Edit|Show`, con editor de líneas, vista previa en PDF y diálogos de envío, aceptación y rechazo.

---

## 9. Cobros

**`work_order_payments`** (auditoría, log `workshop`, sin SoftDeletes porque se anulan):

- `work_order_id`, `kind` (`diagnosis_fee`, `deposit` (seña) o `balance`), `amount` (mayor que 0), `method` (enum, filtrado por los medios habilitados), `reference`, `paid_at`, `received_by`, `notes`.
- `voided_at`/`voided_by`/`void_reason`.
- Índices: `(work_order_id, voided_at)` y `paid_at`.

Cuánto debe el cliente (`WorkOrder::charges()`):

| Situación | Monto |
|---|---|
| Con presupuestos aceptados | `max(diagnosis_fee, Σ total aceptado)` si el diagnóstico es deducible; si no, `diagnosis_fee + Σ total aceptado` |
| `not_repairable`, rechazado, sin falla o retirado | `diagnosis_fee` |
| Garantía cubierta | 0 |

- **Saldo** = `charges()` menos los cobros vigentes. Un saldo negativo se muestra como "A favor del cliente".
- Un cobro no se edita: se anula con motivo (`void_payments`) y se carga otro.
- No hay facturación ni caja. Los datos alcanzan para el informe "Cobros por día y medio".

---

## 10. Entrega y retiro

`DeliverWorkOrder` abre un diálogo y hace todo en una sola transacción:

1. **Quién retira**: nombre obligatorio, titular o tercero.
2. **Identificación**: DNI (número obligatorio) o talón de ingreso. Si retira un tercero con talón y `pickup_code_enabled` está activo, se tipea el código impreso en la copia del cliente. La comparación es con `hash_equals` y la ruta tiene throttle.
3. **Saldo**: se muestra y se puede cobrar en el mismo diálogo. Entregar con saldo pendiente pide confirmación y una nota obligatoria.
4. Se registran `delivered_at`/`delivered_by` y la garantía (sección 11), se borra la contraseña, se generan el **comprobante de entrega** y, si corresponde, el **certificado de garantía**, y se encola el aviso.

**Abandono**: comando diario `workshop:daily`. Manda el recordatorio a los N días, el último aviso K días antes del plazo y a los M días marca la OT como Abandonada. Una OT abandonada se puede entregar igual. El texto de las condiciones de ingreso informa el plazo; conviene que cada negocio lo revise con su asesor legal.

---

## 11. Garantía

### 11.1 Cómo nace

- Solo con `outcome = repaired`.
- Al marcar la OT como lista, el técnico confirma:
  - `warranty_days`: precargado de configuración. Se puede poner 0 ("Sin garantía") con motivo obligatorio, por ejemplo software o equipo mojado.
  - `warranty_scope`: qué cubre. Se precarga con `work_performed` y se puede editar; por ejemplo, "Cambio de pantalla y batería".
- Al entregar: `warranty_until = fecha de entrega + warranty_days`, en la zona del negocio.
- El certificado imprime el alcance y el texto `workshop.warranty_terms`.

### 11.2 Qué cubre

- Cubre la **misma falla o el trabajo realizado** descripto en `warranty_scope`.
- No cubre, según el texto por defecto y editable: golpes, humedad, mal uso, intervención de terceros, ni fallas distintas a las reparadas.
- La decisión final la toma el técnico al evaluar el reingreso.

### 11.3 Reingreso por garantía

1. **Desde la OT original** (botón "Reingreso por garantía", visible mientras está vigente) o desde el ingreso, buscando la OT.
2. **Validaciones**:
   - La original está `delivered`, con `repaired`, mismo cliente y mismo equipo, y `warranty_until` igual o posterior a hoy.
   - Fuera de plazo: solo con `work_orders.warranty_override`, con motivo. Queda `warranty_courtesy = true`.
3. La OT nueva nace con `warranty_of_id`, `diagnosis_fee = 0` y `warranty_claim_status = pending`.
4. **Evaluación** (`EvaluateWarrantyClaim`, permiso `diagnose`, en `in_diagnosis`):
   - **Cubierta**: `StartRepair` sin presupuesto, y la OT cobra 0.
   - **No cubierta**: el motivo es obligatorio y va al cliente. La OT sigue el circuito normal con presupuesto. Si `warranty_claim_charges_fee` está activo, se fija el diagnóstico configurado.
5. **Una garantía cubierta no extiende el plazo**: la OT de garantía hereda el `warranty_until` de la original (pregunta 5).
6. Las dos fichas quedan enlazadas, y el listado tiene la pestaña "Garantías", útil para el informe de reingresos.

---

## 12. Agenda (módulo)

Es el módulo `agenda` (1.6): se prende y se apaga desde Configuración → Módulos. Cada registro es un **turno**. Las ideas vienen de SAC-taller (`agenda.md`), adaptadas a equipos.

| Tabla | Campos clave |
|---|---|
| `appointment_reasons` | `key` (sembrados), `name` (único), `default_duration_minutes`, `creates_work_order` (bool), `sort_order`, `is_active`. Sembrados: Ingreso de equipo (15 min, crea OT), Retiro de equipo (10), Consulta o presupuesto (15), Visita a domicilio (60), Otro (15) |
| `business_hours` | `weekday` (1 a 7), `opens_at`, `closes_at` (hora local, varias franjas por día) |
| `non_working_days` | `starts_on`, `ends_on`, `description` |
| `appointments` (SoftDeletes, auditoría, log `appointments`) | `starts_at` y `ends_at` (dateTime UTC; `ends_at` derivado), `duration_minutes`, `client_id` (nullable), `contact_name` y `contact_phone` (si todavía no es cliente), `device_id` (nullable), `device_description` (texto libre), `appointment_reason_id`, `technician_id` (nullable), `status`, `origin` (`front_desk`, `phone`, `whatsapp` o `web`; `web` reservado), `observations` (internas), `notify_client`, `confirmation_sent_at`, `reminder_sent_at`, `cancellation_reason`, `work_order_id` (nullable, único). Índices: `starts_at`, `(technician_id, starts_at)`, `(client_id, starts_at)`, `(status, starts_at)` |

**Estados**:

| Desde | Hacia |
|---|---|
| `booked` | `confirmed`, `arrived`, `no_show`, `cancelled` |
| `confirmed` | `arrived`, `no_show`, `cancelled` |
| `no_show` | `arrived` (solo el mismo día) |
| `arrived`, `cancelled` | finales |

**Reglas**:

- Los avisos **no bloquean**: superposición del técnico, fuera de horario, día no laborable, fecha pasada (no se permite un día anterior a hoy).
- El turno termina el mismo día local en que empieza.
- **Turno → OT**: "Recibir equipo" (`appointments.manage` y `work_orders.create`) abre el ingreso precargado con el cliente (o el alta rápida con `contact_name` y `contact_phone`), el equipo o su descripción, y las observaciones. Al guardar la OT, en la misma transacción, el turno pasa a `arrived` con `work_order_id`. Un turno de retiro enlaza con la OT lista del cliente.
- **Mails**: confirmación al reservar o reprogramar y recordatorio el día anterior (comando horario, idempotente). Son activables desde Avisos y por turno.
- **Reserva online futura**: el cálculo de disponibilidad va en una acción `AvailableSlots` sin sesión, el turno admite `client_id` nullable con datos de contacto, existe `origin = web`, y el link público es la base del autoservicio.
- **Pantallas**: `appointments/Index` con vistas de día (móvil primero), semana y lista, filtro por técnico y "Pendientes de cerrar"; diálogo de alta y edición con alta rápida de cliente. La vista mensual queda para v1.1.

---

## 13. Avisos al cliente

**`outbound_messages`** (portada y simplificada de SAC):

- `channel`: `mail`; queda reservado `whatsapp`.
- `template`, `subject_type`/`subject_id` (morph), `recipient_name`, `recipient_address`.
- `payload` (json sin HTML), `attachments` (json con referencias a `documents.id`).
- `status`: `queued`, `sent`, `failed` o `skipped`; más `skip_reason`.
- `idempotency_key` (único), `attempts`, `last_error`, `sent_at`, `created_by`.
- Job `DeliverOutboundMessage` encolado, con `afterCommit`.

**Plantillas** (enum `MessageTemplate`):

| Plantilla | Adjunto |
|---|---|
| `work_order_received` | Comprobante de ingreso |
| `quote_sent` | PDF del presupuesto, con link para aceptar o rechazar |
| `work_order_ready` | Texto según el resultado |
| `pickup_reminder` | |
| `abandon_warning` | |
| `work_order_delivered` | Comprobante de entrega y certificado de garantía |
| `warranty_claim_result` | |
| `appointment_booked` | |
| `appointment_reminder` | |

**Reglas**:

- El payload nunca lleva contraseña, notas ni diagnóstico; esos datos viajan en el PDF.
- Sin mail del cliente, la fila queda `skipped` (`no_address`) y la ficha dice "Avisale por teléfono".
- Se respetan el `notify_client` de la OT y el `messages.<plantilla>.enabled` de configuración.
- Reenvío manual con `work_orders.update`.
- **WhatsApp manual en v1**: el botón "Enviar por WhatsApp" abre `wa.me/<E.164>` con el texto del aviso y el link público. Queda en el log, sin API ni costo. La **API de WhatsApp** es una ampliación: agrega `WhatsAppChannel` y nombres de plantilla aprobados, y no cambia acciones ni payloads.
- **Seguridad fuera de producción**: `MailSafety` fuerza Mailpit (`127.0.0.1:1025`). El SMTP real va en el `.env` de cada instalación.

---

## 14. Link público de consulta

Es el de SAC, con el agregado de la decisión sobre el presupuesto.

**Token**:

- 32 bytes en base64url. Se guarda el SHA-256 (para buscar) y el valor encriptado (para reenviar).
- Ruta `GET /r/{token}`, fuera de `auth`, con throttle de 30 por minuto por IP.
- Todo caso inválido devuelve la misma 404.
- Vista Blade sin Inertia ni JS, con `noindex`, `no-referrer` y `no-store`.

**Qué muestra**:

- Logo y datos del negocio, número de OT, equipo y fecha de ingreso.
- El estado en texto para el cliente, la fecha tentativa de entrega y la información de retiro.
- Si hay un presupuesto `sent` vigente: líneas, total, deducción y saldo a abonar, con los botones **Aceptar** y **Rechazar**.

**Qué no muestra**: nombre ni teléfono del cliente, número de serie, diagnóstico interno, notas, técnico ni contraseña.

**Decisión del cliente desde el link**:

- `POST /r/{token}/quote/{number}/accept|reject`, con CSRF, confirmación en pantalla, motivo opcional al rechazar y throttle.
- Queda registrado `decision_channel = public_link` con `decision_ip`. Se puede apagar con `workshop.public_quote_decision`.

**Vigencia**: hasta X días después del cierre. Se puede regenerar el link.

El presentador `WorkOrderPublicStatus` sirve también para el bot futuro.

---

## 15. Comprobantes PDF y etiqueta

**`documents`** (inmutables, sin log propio):

- `documentable_type`/`documentable_id` (morph: OT o presupuesto), `type` (`intake_receipt`, `quote`, `delivery_receipt` o `warranty_certificate`).
- `path` en el disco privado, `sha256`, `size`, `snapshot` (json, nunca la contraseña), `created_by`, `created_at`.
- `updating` y `deleting` lanzan una excepción. "Regenerar" crea una fila nueva; vale la última.
- Las descargas pasan por una ruta autorizada que verifica el SHA-256.

| Comprobante | Contenido | Formato |
|---|---|---|
| Ingreso | Negocio, OT, fecha, quién recibió, cliente, equipo, falla, accesorios, estado físico, respaldo, "contraseña informada sí o no", diagnóstico y si está abonado, condiciones, QR al link público, código de retiro solo en la copia del cliente, firma | Según `workshop.intake_receipt_format`: A4 con dos copias, o ticket térmico de 58/80 mm (pregunta 7) |
| Presupuesto | Negocio, cliente, equipo, diagnóstico, líneas, total, deducción, saldo, validez, fecha tentativa, texto de precios | A4 |
| Entrega | Trabajo realizado o motivo de devolución, presupuestos aceptados, cobros, saldo, quién retiró y cómo se identificó, accesorios devueltos, firma | A4 |
| Certificado de garantía | OT, equipo con serie o IMEI, alcance, fecha de entrega, **válida hasta**, condiciones de garantía, QR al link | A4 (media hoja) |

- **Ticket térmico** (pregunta 7): versión angosta del comprobante de ingreso, en HTML con `@page` del ancho configurado para imprimir directo desde el navegador a la impresora térmica (sin drivers ni servicios locales). Lleva negocio, OT, fecha, cliente, equipo, falla, accesorios, condiciones resumidas, código de retiro y **dos QR**: el del link público (para el cliente) y el **QR interno de la OT**. Se puede imprimir una segunda tira corta para pegar en el equipo.
- **QR interno**: codifica `APP_URL/ot/{number}`. Escaneado con la cámara del celular abre la ficha de la OT (pide login y respeta permisos). Por eso `work-orders/Show` se diseña **móvil primero**, con las acciones del técnico a mano (tomar, diagnosticar, pausar, marcar lista, notas). La ruta `/ot/{number}` redirige a la ficha y, si la OT no existe o no hay permiso, da 404 o 403 sin revelar datos.
- **Etiqueta**: se genera al vuelo, sin guardarse. Lleva número de OT, cliente, teléfono, fecha y equipo, más un QR a la OT interna (que pide login). Sale en PDF con el tamaño configurado, o en vista HTML con `@page` para imprimir.
- **dompdf** sin remoto, sin PHP y sin JS, con `chroot`.

---

### 15.1 App instalable en el celular (PWA)

- `manifest.webmanifest` generado con el **nombre, el color y el logo del negocio** (íconos PNG desde `logo_raster_path`), `display: standalone` y `start_url: /dashboard`.
- Service worker mínimo: guarda solo los recursos estáticos del build (JS, CSS, fuentes e íconos) y una página "Sin conexión". **Nunca guarda páginas ni datos** del sistema, porque son privados y cambian.
- Botón "Instalar en este equipo" en el menú del usuario cuando el navegador lo permite, con instrucciones para iPhone.
- Abierto desde el ícono, escanear el QR del ticket con la cámara abre la OT dentro de la app.
- Pantallas pensadas para celular primero en lo que usa el técnico: ficha de la OT, sus acciones y la Agenda del día.

## 16. Inicio e informes

**Inicio** (cada tarjeta según permiso, con props perezosas):

- Con `work_orders.view`: OT por estado, Listas sin retirar, Atrasadas, Mis OT (técnico), Presupuestos esperando respuesta.
- Con `appointments.view`: turnos de hoy.
- Con `reports.view`: cobros del día por medio.
- Con `settings.business`: **checklist de puesta en marcha** (logo, datos, horario, textos, diagnóstico y garantía) mientras quede algo pendiente.

**Informes** (`reports.view`, rango de fechas, exportables a CSV):

1. OT ingresadas y entregadas por período, por tipo de equipo y por técnico.
2. Cobros por día y por medio.
3. Presupuestos: enviados, aceptados, rechazados y tasa de aceptación.
4. Garantías: reingresos sobre entregadas y cubiertas contra no cubiertas.
5. Tiempo promedio de ingreso a lista.
6. Equipos abandonados.

---

## 17. Puesta en marcha de una instalación

### 17.1 En el servidor (operador)

**Todo individual** (pregunta 13): cada cliente tiene **su propio servidor** (VPS), sin compartir infraestructura con otros clientes.

`scripts/new-instance.sh <slug> <dominio>` corre en el servidor nuevo del cliente (Ubuntu LTS), usa las plantillas de `deploy/` y hace lo siguiente:

0. Prepara el servidor: Nginx, PHP-FPM 8.3 con extensiones, MySQL 8.4, supervisor, firewall (solo 22, 80 y 443), usuario de deploy sin root y actualizaciones de seguridad automáticas.
1. Crea la carpeta, la base y el usuario MySQL con permisos solo sobre su base.
2. Genera el `.env` desde la plantilla: `APP_KEY`, `APP_URL`, DB, SMTP, `BACKUP_*` y `INITIAL_ADMIN_*`.
3. Crea el vhost Nginx con certificado, el worker en supervisor y el cron del scheduler.
4. Hace el primer deploy de la versión vigente.

Cada instancia se anota en `deploy/instances.txt` (slug, host SSH, ruta y dominio; sin secretos), que usa el deploy masivo por SSH (sección 18).

### 17.2 En la aplicación: `php artisan stpro:install`

El comando es idempotente y se puede reintentar.

1. **Chequeos** (`ops:preflight`): versión de PHP y extensiones (gd, intl, bcmath, zip), `APP_KEY`, conexión a la base, permisos de escritura en `storage`, cola y zona horaria.
2. Corre `migrate --force` y los seeders de base: `PermissionSeeder`, `DefaultRolesSeeder`, catálogo de equipos y motivos de turno.
3. **Preguntas**, o las mismas opciones por línea de comando (`--no-interaction`): nombre del negocio, zona horaria, moneda y símbolo, número inicial de OT, y datos del primer administrador (nombre y mail). Guarda `business_profile` y `settings`.
4. **Primer administrador** con `AdminUserSeeder`: en producción manda una invitación por mail; en local usa una contraseña.
5. Muestra un resumen y los próximos pasos.

### 17.3 Primer ingreso

El administrador ve en Inicio el **checklist de puesta en marcha** con links a cada pestaña de Configuración. Hasta completar el nombre, el logo y los datos de contacto, los PDF salen con lo que haya, según la regla "lo que no está cargado no se imprime".

**Datos de ejemplo**: el `DemoSeeder` es solo para local y demos y nunca corre en producción, así que no hace falta `demo:purge`.

---

## 18. Producción desde el inicio

| Se trae (adaptado de SAC `produccion.md`) | Cuándo |
|---|---|
| Versión única en `config/app.php`, `CHANGELOG.md` en español, tags semver, versión en el pie del menú | Paso 1 |
| CI con GitHub Actions: tests, Pint, lint, `vue-tsc`, build, `composer audit` y `npm audit`, y un release con el frontend compilado | Paso 1 |
| `TrustHosts` con el host de `APP_URL`, `SESSION_SECURE_COOKIE` y `MailSafety` | Paso 0 (vienen con Seguridad) |
| `scripts/deploy.sh <tag>` con releases, symlink `current` y `--rollback`, parametrizado por instancia; **`scripts/deploy-all.sh <tag>`** recorre `instances.txt` y se conecta **por SSH a cada servidor** para correr `deploy.sh`; frena ante el primer error y deja un registro | Paso 10 |
| Respaldos con `spatie/laravel-backup` (base y `storage/app`: logos y PDF), diarios y previos al deploy, con destino local y S3 compatible. Un prefijo por instancia y una clave sin permiso de borrar | Paso 10 |
| Salud: `/up` y `ops:check` (cola, scheduler, disco, último respaldo), heartbeat de la cola y alertas de errores por mail a la casilla del proveedor (nosotros), no a la del cliente | Paso 10 |
| Checklist del `.env` y de puesta en marcha (`docs/instalacion.md`) | Paso 10 |

No se trae el botón de sugerencias de SAC tal cual (allá las sugerencias quedan en la propia base) ni `demo:purge`. En ST Pro las sugerencias tienen que llegarle al desarrollador desde todas las instalaciones: ver 18.1.

### 18.1 Sugerencias y reporte de errores

**Decisión del usuario:** la etapa 1 (por mail) entra en el **Paso 10**; la etapa 2 (panel central) queda para después de la v1.

Un botón para que cualquier usuario de cualquier instalación mande una sugerencia o reporte un error, y **le llegue al desarrollador** (el proveedor de ST Pro), no al administrador del comercio.

**Para el usuario**

- Botón "Sugerencias y errores" en el menú del usuario, con un diálogo corto: tipo (**Sugerencia**, **Error** o **Consulta**), texto, una captura opcional (la pantalla actual tomada en el navegador o un archivo, con tope de tamaño) y un "¿Te podemos contactar?".
- Al enviar ve "¡Gracias! Lo recibimos" y puede consultar sus envíos y su estado en "Mis sugerencias".

**Qué se manda sin que el usuario lo escriba**

- Instalación (slug y nombre del negocio), versión de ST Pro, pantalla y URL interna, fecha y hora, navegador y tamaño de pantalla, y el rol del usuario.
- Si es un error, el último error del servidor asociado a esa sesión (código y mensaje, sin datos de la request) si hubo uno en los últimos minutos.
- **Nunca** datos de clientes, contraseñas, tokens ni el contenido de los formularios. El nombre y el mail del usuario van solo si marcó que lo pueden contactar.

**Cómo le llega al desarrollador**

- **Etapa 1 (simple)**: se guarda en la propia instalación (`feedback_reports`, con estado) y se envía por la cola a la **casilla del proveedor** (`FEEDBACK_MAIL_TO` en `.env`, la misma infraestructura de las alertas de errores), con el asunto `[<instalación>] Sugerencia: <primeras palabras>` y la captura adjunta. Respondés desde tu mail y queda el contacto.
- **Etapa 2 (central)**: un pequeño **panel del proveedor** que recibe los reportes de todas las instalaciones por una API autenticada con un token por instancia (`FEEDBACK_ENDPOINT` y `FEEDBACK_TOKEN` en `.env`), con listado, filtros por instalación y tipo, estados (nuevo, en análisis, planificado, resuelto, descartado) y respuesta al usuario, que la ve en "Mis sugerencias". Si el panel no responde, el envío queda en la cola y se reintenta; si sigue fallando, cae al mail de la etapa 1.
- Las **alertas automáticas de errores** (`ops:check` y el canal de log `alerts`) siguen por su lado y pueden sumarse al mismo panel en la etapa 2.

**Encaje en el sistema**

- Es un módulo más (1.6, clave `feedback`), prendido por defecto, con permiso `feedback.create` para todos los roles. Ver los envíos de todos los usuarios de la instalación (`feedback.view`) queda solo para el Administrador.
- Throttle (por ejemplo, 10 envíos por hora por usuario) y validación del adjunto (solo imagen, recodificada como el logo).



---

## 19. Plan de implementación

Cada paso cierra con la definición de terminado: tests de feature con casos 403, más `php artisan test`, `pint --test`, `npm run lint`, `vue-tsc` y `npm run build`. Una sesión equivale aproximadamente a una conversación de trabajo completa.

| # | Paso | Agentes | Sesiones |
|---|---|---|---|
| 0 | **Arranque del repo con Seguridad**: Laravel nuevo con versiones exactas, bases `st_pro` y `st_pro_test`, vhost `st-pro.test`, copia y depuración de Seguridad (sección 3), `roles.key`, `is_technician`, `DefaultRole`, `CLAUDE.md` y agentes de ST Pro, suite de Seguridad en verde | base-de-datos → backend → frontend-ux → qa | 2 |
| 1 | Configuración del negocio y base modular (1.6: `Modules`, middleware `module:`, pantalla Módulos): `business_profile`, `settings`, logo, colorimetría y temas por usuario (4.2.1), `BusinessClock`, `BusinessDetails`, remitente de mails; versión, CHANGELOG y CI | base-de-datos → backend → frontend-ux → qa | 2 |
| 2 | Clientes | base-de-datos → backend → frontend-ux → qa | 1 |
| 3 | Equipos y catálogo con seeder, checklist de ingreso por tipo y fallas frecuentes | base-de-datos → backend → frontend-ux → qa | 1 |
| 4 | OT, núcleo: ingreso, estados, asignación, diagnóstico, notas, contraseña, etiqueta, comprobante de ingreso (A4 y ticket térmico con QR), ruta `/ot/{number}`, checklist y fallas frecuentes en el ingreso, PWA (15.1), `documents` | base-de-datos → backend → frontend-ux → seguridad → qa | 3 |
| 5 | Presupuestos, con PDF, IVA configurable, revisiones, ampliaciones y vencimiento | backend → frontend-ux → qa | 1,5 |
| 6 | Cobros, entrega, garantía, comprobante de entrega y certificado | base-de-datos → backend → frontend-ux → seguridad → qa | 2 |
| 7 | Avisos (bandeja y mail, `wa.me`), link público con decisión de presupuesto, comando `workshop:daily` | backend → frontend-ux → seguridad → qa | 1,5 |
| 8 | Agenda de turnos y "Recibir equipo" | base-de-datos → backend → frontend-ux → qa | 2 |
| 9 | Inicio con checklist e informes mínimos | backend → frontend-ux → qa | 1 |
| 10 | Instalador `stpro:install`, `new-instance.sh` (con preparación del servidor), `deploy.sh` y `deploy-all.sh`, respaldos, salud y alertas, sugerencias y reporte de errores por mail (18.1, etapa 1), `docs/instalacion.md` | backend → seguridad → qa | 2 |
| 11 | Revisión de seguridad integral, prueba de navegador del circuito completo (turno → garantía) e instalación de prueba desde cero | seguridad → qa | 1 |
| | **Total estimado** | | **≈ 20** |

Antes de cada paso de módulo, el `arquitecto` puede detallar el diseño en `docs/modulos/<modulo>.md` partiendo de este documento. Para ahorrar, en Clientes y Equipos alcanza con este documento.

---

## 20. Preguntas abiertas

Si el usuario aprueba "con todas las recomendaciones", rige la columna Recomendación.

| # | Pregunta | Recomendación |
|---|---|---|
| 1 | ¿Roles por defecto? | **Administrador, Recepción y Técnico**. Sin "Encargado": el dueño usa Administrador y puede crear más roles desde la interfaz |
| 2 | ¿Presupuestos con IVA discriminado? | **Resuelta por el usuario: configurable** en Configuración → Taller (precios finales o IVA discriminado con alícuota). Ver sección 8 |
| 3 | ¿El cliente puede aceptar o rechazar el presupuesto desde el link público? | **Sí**, activado por defecto y apagable. Queda registro de fecha, canal e IP. Acorta los tiempos más que cualquier otra función |
| 4 | ¿Se puede reparar sin presupuesto fuera de la garantía (por ejemplo, un arreglo menor)? | **No en v1**: todo trabajo con cargo pasa por presupuesto, aunque sea de una línea aceptado en el mostrador. Así queda constancia |
| 5 | ¿Una reparación por garantía extiende el plazo? | **No**: hereda la fecha de vencimiento de la OT original |
| 6 | ¿Importación de clientes? | **No en v1**. En v1.1, un CSV simple (nombre, celular, mail, documento) para migrar desde planillas, con salteo de duplicados |
| 7 | ¿Comprobante en A4 o en ticket térmico de 80 mm? | **Resuelta por el usuario: los dos en v1**, configurable. El ticket térmico lleva el QR interno que identifica el equipo y abre la OT desde el celular. Ver sección 15 |
| 8 | ¿Diagnóstico pago por defecto? | **Monto 0 (desactivado) por defecto** y deducible. Cada negocio lo configura en el checklist inicial |
| 9 | ¿Plazos de garantía, recordatorio y abandono por defecto? | **90, 7, 15 y 90 días**, como en SAC. Recomendar a cada cliente revisar los plazos y el texto de abandono con su asesor |
| 10 | ¿Campana de notificaciones internas (OT asignada, presupuesto aceptado)? | **No en v1**: Inicio muestra "Mis OT" y "Presupuestos respondidos". Se agrega en v1.1 |
| 11 | ¿El SMTP se configura desde la interfaz? | **No**: es infraestructura y va en el `.env` que arma el instalador. Desde la interfaz solo el nombre del remitente y el Reply-To |
| 12 | ¿Alertas de errores a quién? | **A la casilla del proveedor** (nosotros), por mail, con el slug de la instancia en el asunto |
| 13 | ¿Hosting? | **Resuelta por el usuario: todo individual**, un servidor por cliente. El deploy masivo va por SSH. Ver secciones 17 y 18 |
| 14 | ¿Fotos del equipo al ingreso? | **v1.1**: suma mucho valor como prueba del estado físico, pero agrega almacenamiento, respaldos y privacidad |
| 15 | ¿Servicio a domicilio? | **Solo como motivo de turno** en v1 ("Visita a domicilio"), sin OT de campo ni ruteo |
| 16 | ¿Repositorio de ST Pro? | **Repo privado nuevo `st-pro`** en la misma cuenta de GitHub, con `main` protegido y ramas `feature/*` como en SAC |
| 17 | ¿Multi-sucursal dentro de una instalación? | **No**. Si un cliente tiene dos locales, dos instalaciones, o se evalúa más adelante con `branch_id` |
