# Seguridad (usuarios, roles, permisos y actividad)

Estado: **traído del sistema de origen y ajustado a ST Pro** (2026-12-17). Es el diseño de referencia del módulo; las decisiones propias de ST Pro están en `docs/proyecto.md` (secciones 2 y 3) y mandan sobre este documento.

**Ajustes de ST Pro** (resumen; el resto del documento describe el módulo tal como se trajo):

- Los roles por defecto son Administrador (`key = admin`, `is_system`), Recepción (`reception`) y Técnico (`technician`). `roles.key` (único, nullable) los identifica aunque se renombren; donde este documento dice "rol `admin`" se refiere al rol con `key = admin` (nombre visible "Administrador").
- `PermissionName::defaultRoles()` declara los roles por defecto de cada permiso; `DefaultRolesSeeder` crea Recepción y Técnico con esos permisos. No existe el rol Gerencia.
- `users.is_technician` (boolean): quién puede ser asignado como técnico. Se edita en Usuarios, queda en el registro de actividad y lo filtra `User::assignableTechnicians()`.
- No se trajeron el celular ni el cargo del usuario ni las preferencias de notificación.
- El morph map (`user`, `role`, `permission`) se aplica con `enforceMorphMap` desde el inicio.

## 1. Alta de usuarios por invitación

- Un usuario con `users.create` crea al usuario (nombre, email, roles). El usuario queda **pendiente**: `password = NULL`, no puede loguearse.
- Se le envía un **link de invitación** (nunca una contraseña por mail). Al aceptarlo elige su contraseña; eso también verifica el email (`email_verified_at = now()`).
- Implementación: segundo broker de contraseñas `invitations` en `config/auth.php`:
  - tabla propia `user_invitation_tokens` (mismo esquema que `password_reset_tokens`);
  - vencimiento `INVITATION_EXPIRE_MINUTES` (por defecto 4320 = 72 h), `throttle` 60 s.
- El token se crea con `Password::broker('invitations')->createToken($user)` y se manda con una notificación propia. Al aceptar se usa `Password::broker('invitations')->reset(...)`: guarda la contraseña, verifica el email, regenera `remember_token` y consume el token. Luego redirige al **login** (sin login automático).
- Invitación vencida o inválida: mensaje "La invitación es inválida o venció. Pedile a un administrador que te la reenvíe". El admin tiene la acción **Reenviar invitación** para usuarios pendientes (borra el token anterior y crea uno nuevo).

**Estado del usuario** (derivado, sin columna de estado):

| Estado | Condición |
|---|---|
| pendiente | `password` null y `deactivated_at` null |
| activo | `password` no null y `deactivated_at` null |
| inactivo | `deactivated_at` no null |

## 2. Modelo de datos

### `users` (migración nueva `alter_users_table_for_security`, no se edita la original)

| Columna | Tipo | Notas |
|---|---|---|
| `password` | string **nullable** | null = invitación pendiente |
| `deactivated_at` | timestamp nullable, index | no null = desactivado |
| `last_login_at` | timestamp nullable | se actualiza en cada login exitoso (sin tocar `updated_by`) |
| `created_by` | foreignId nullable → users, `nullOnDelete` | auditoría |
| `updated_by` | foreignId nullable → users, `nullOnDelete` | auditoría |

- `email` sigue `unique`; se normaliza a minúsculas con un mutator.
- Sin SoftDeletes en users (ver sección 4, regla 9).

### `user_invitation_tokens`
`email` (PK), `token`, `created_at` nullable.

### spatie/laravel-permission
- Migración publicada sin teams, guard `web`.
- Migración `add_is_system_to_roles_table`: `is_system` boolean, por defecto false.
- Modelo `App\Models\Role extends Spatie\Permission\Models\Role` registrado en `config/permission.php`.

### spatie/laravel-activitylog
- Migraciones publicadas (`activity_log`). Ver sección 8.

### Auditoría
Trait `App\Models\Concerns\HasAuditColumns` (reutilizable en todos los módulos): completa `created_by`/`updated_by` con `Auth::id()` en `creating`/`updating`, **solo si hay usuario autenticado**. Relaciones `creator()` y `updater()`.

### Modelo `User`
- Traits: `HasRoles`, `HasAuditColumns`, `LogsActivity`.
- Scopes: `active()`, `inactive()`, `pending()`, `search($term)` (name y email).
- Helpers: `isActive()`, `isPending()`, `sendInvitation()`, `deactivate()`.
- `fillable`: solo `name` y `email`. Contraseña, estado y auditoría se asignan con `forceFill`.

## 3. Permisos

Catálogo en código: enum `App\Enums\PermissionName` (string). Las Policies usan `$user->can(PermissionName::X)`. Los permisos **no se crean desde la interfaz**. Etiquetas en `lang/es/permissions.php`.

| Permiso | Etiqueta |
|---|---|
| `users.view` | Ver usuarios |
| `users.create` | Crear usuarios y reenviar invitaciones |
| `users.update` | Editar usuarios y enviar link de restablecimiento de contraseña |
| `users.deactivate` | Activar y desactivar usuarios |
| `users.delete` | Eliminar usuarios con invitación pendiente |
| `users.change_email` | Cambiar el email de los usuarios (solo el rol Administrador) |
| `roles.view` | Ver roles |
| `roles.create` | Crear roles |
| `roles.update` | Editar roles y sus permisos |
| `roles.delete` | Eliminar roles |
| `roles.assign` | Asignar roles a usuarios |
| `activity.view` | Ver el registro de actividad completo (auditoría de todos los módulos) |

- Rol del sistema: Administrador (`key = admin`, `is_system = true`), con todos los permisos. Recepción y Técnico se crean por defecto y son editables; otros roles se crean desde la interfaz.
- `PermissionSeeder` idempotente (se corre en cada deploy): `firstOrCreate` de cada valor del enum y `syncPermissions(all)` sobre admin.
- **No** se usa `Gate::before` por rol.

## 4. Reglas de negocio

1. **Desactivar:** pone `deactivated_at`, borra sus filas de `sessions`, regenera `remember_token`, borra la invitación pendiente. Middleware `EnsureUserIsActive` (grupo `web`) desloguea a cualquier usuario autenticado inactivo.
2. **Login:** `LoginRequest` usa `Auth::attemptWhen(..., fn ($u) => $u->isActive())`. Inactivos y pendientes reciben el mensaje genérico `auth.failed`.
3. **Olvidé mi contraseña:** solo envía el link a usuarios activos con contraseña; la respuesta es siempre la misma.
4. Nadie puede desactivarse, eliminarse ni cambiar sus propios roles ni su propio email (policy → 403; roles y email propios → error de validación).
5. **Último administrador:** siempre debe quedar al menos un usuario activo con el rol `admin`. Se bloquea desactivar, eliminar o quitarle el rol al último (error de validación, calculado en transacción con `lockForUpdate`).
6. **Roles del sistema** (`is_system`): no se renombran, eliminan ni cambian sus permisos; se ven en solo lectura.
7. Un rol solo se elimina si no tiene usuarios asignados.
8. **Antiescalada:** un usuario solo puede asignar roles cuyos permisos sean subconjunto de los suyos, dar a un rol permisos que él tenga, y editar/desactivar/eliminar/enviar reset/reenviar invitación a usuarios cuyos permisos sean subconjunto de los suyos.
9. **Eliminar** (hard delete) solo usuarios **pendientes**. Los demás se desactivan.
10. Cambiar el email de un pendiente: borrar el token viejo antes del cambio y enviar una invitación nueva.
11. Los módulos futuros deben filtrar `active()` al listar usuarios asignables.
12. **Enviar link de restablecimiento** desde la administración: solo a usuarios activos con contraseña; reutiliza el broker de reset normal.
13. **Cambiar el email** (acción `UpdateUser`): requiere `users.change_email` además de `users.update` y la regla de subconjunto (`UserPolicy::changeEmail`; sin el permiso, cambiar el email → 403; cambiar solo el nombre sigue permitido). **Nadie puede cambiar su propio email**, ni siquiera un admin: `UpdateUserRequest` responde con error de validación en `email` ("No podés cambiar tu propio email: pedíselo a otro administrador"), aunque tenga el permiso, y la acción también lo rechaza. En el formulario de edición el email queda de solo lectura (con una ayuda que explica por qué) sin el permiso o al editarse a sí mismo; la prop `can.change_email` lo indica. El email del perfil propio sigue en solo lectura. Al cambiar el email de un **activo**: borra los tokens del email viejo, cierra **todas** sus sesiones, regenera `remember_token`, envía al email **anterior** el aviso `EmailChangedNotification` (sin links ni tokens; el email nuevo va enmascarado) y registra `email_changed` (antes → después). `php artisan admin:recover` no cambia.
14. **Cambiar la propia contraseña** (Ajustes, acción `UpdateOwnPassword`): regenera `remember_token`, cierra las **demás** sesiones del usuario y mantiene la actual (regenera su id y, si tenía "recordarme", renueva la cookie). Registra `password_changed`.

## 5. Rutas

Todas las internas con `auth` (+ `EnsureUserIsActive`). Autorización por Policies.

| Verbo | URI | Nombre | Permiso / regla |
|---|---|---|---|
| GET | `/users` | users.index | users.view. Filtros `search`, `status`, `role`, `sort` (lista blanca), `direction`; 15 por página |
| GET | `/users/create` | users.create | users.create |
| POST | `/users` | users.store | users.create; `roles[]` exige roles.assign |
| GET | `/users/{user}/edit` | users.edit | users.update + subconjunto |
| PUT | `/users/{user}` | users.update | users.update; `roles[]` exige roles.assign; cambiar el email exige users.change_email; ni roles ni email propios |
| POST | `/users/{user}/deactivate` | users.deactivate | users.deactivate; no a sí mismo; último admin |
| POST | `/users/{user}/activate` | users.activate | users.deactivate |
| POST | `/users/{user}/invitation` | users.invitation.resend | users.create; solo pendientes; `throttle:6,1` |
| POST | `/users/{user}/password-reset` | users.password-reset.send | users.update + subconjunto; solo activos; `throttle:6,1` |
| DELETE | `/users/{user}` | users.destroy | users.delete; solo pendientes |
| GET | `/roles` | roles.index | roles.view |
| GET/POST | `/roles/create`, `/roles` | roles.create / roles.store | roles.create |
| GET/PUT | `/roles/{role}/edit`, `/roles/{role}` | roles.edit / roles.update | roles.update; no `is_system` |
| DELETE | `/roles/{role}` | roles.destroy | roles.delete; no `is_system`; sin usuarios |
| GET | `/activity` | activity.index | activity.view. Filtros: `log` (`security`/`auth`), `causer`, `subject_type`, `event`, rango de fechas; paginado |
| GET | `/invitation/{token}?email=` | invitation.show | guest |
| POST | `/invitation` | invitation.accept | guest; `throttle:6,1` |

Cambios a rutas existentes: `forgot-password` POST con `throttle:6,1`; `/` redirige a dashboard (o login); se quita `verified` de dashboard; `settings/password` PUT y `confirm-password` POST con `throttle:password` (limitador propio en `AppServiceProvider`: 6 por minuto, por usuario y por formulario).

**Hosts confiables:** `bootstrap/app.php` registra `trustHosts()` solo con el host exacto de `APP_URL` (sin subdominios); Laravel no lo aplica en `local` ni en los tests. Un `Host` distinto responde 400. En producción, además, `SESSION_SECURE_COOKIE=true` (HTTPS).

## 6. Backend

- **Controladores:** `Security/UserController` (index, create, store, edit, update, destroy), `Security/UserStatusController` (deactivate, activate), `Security/UserInvitationController` (resend), `Security/UserPasswordResetController` (send), `Security/RoleController` (CRUD sin show), `Security/ActivityController` (index), `Auth/AcceptInvitationController` (show, store).
- **Form Requests:** `Settings/PasswordUpdateRequest`, `Security/StoreUserRequest`, `Security/UpdateUserRequest`, `Security/StoreRoleRequest`, `Security/UpdateRoleRequest`, `Security/DeactivateUserRequest`, `Security/DestroyRoleRequest`, `Auth/AcceptInvitationRequest`.
- **Policies:** `UserPolicy` (viewAny, create, update, deactivate, activate, resendInvitation, sendPasswordReset, delete, assignRoles), `RolePolicy` (viewAny, create, update, delete), `ActivityPolicy` (viewAny).
- `Password::defaults()` en `AppServiceProvider`: mínimo 8; en producción además mixedCase, numbers y `uncompromised`.
- `HandleInertiaRequests` comparte solo `auth.user` {id, name, email} y `auth.permissions` (lista de nombres; en el frontend solo para mostrar/ocultar).

## 7. Mails y notificaciones

- `App\Notifications\UserInvitationNotification`: `ShouldQueue`, `afterCommit()`, en español, con link, vencimiento y "si no esperabas este mail, ignoralo".
- `App\Notifications\ResetPasswordNotification`: extiende la de Laravel, encolada y en español.
- `App\Notifications\EmailChangedNotification`: aviso al email anterior cuando un administrador cambia el email de un activo (qué cambió, cuándo, que contacte a un administrador si no lo reconoce). Sin links.
- Las tres implementan `ShouldBeEncrypted`: el job en la tabla `jobs` va cifrado con `APP_KEY` (tokens y emails nunca en claro).
- Cola driver database, `tries=3` con `backoff`. En producción hace falta `queue:work` supervisado.

## 8. Registro de actividad

Paquete `spatie/laravel-activitylog`. Base para todos los módulos, que lo reutilizan para su historial de cambios.

- **Modelos con `LogsActivity`:** `User` (name, email, deactivated_at, is_technician; `logOnlyDirty`; **nunca** password ni remember_token) y `Role` (name).
- **Eventos explícitos** (log name según `ActivityEvent::log()`: `auth` para login/logout/login fallido, `security` para el resto):
  - usuario creado / invitación enviada / invitación reenviada / invitación aceptada;
  - usuario desactivado / activado / eliminado;
  - roles de un usuario cambiados (antes → después);
  - permisos de un rol cambiados (antes → después);
  - link de restablecimiento enviado por un administrador;
  - email de un usuario activo cambiado (`email_changed`) y contraseña propia cambiada (`password_changed`);
  - acceso de administrador recuperado desde la consola (`access_recovered`, sin causer, con `via: console`);
  - login exitoso, logout y login fallido (listener de eventos `Login`, `Logout`, `Failed`; en fallidos se guarda el email intentado e IP, sin revelar si existe).
- Propiedades: guardar IP y user agent en eventos de autenticación.
- `causer` = usuario autenticado; `subject` = entidad afectada.
- La tabla es solo de inserción: no se edita ni se borra desde la interfaz.
- **Log names:** `auth` para eventos de autenticación (login, logout, login fallido); `security` para cambios del módulo de Seguridad; cada módulo futuro usa el suyo.
- **Retención:** los eventos `auth` se borran a los **90 días** (configurable con `ACTIVITY_AUTH_RETENTION_DAYS`) con una tarea programada diaria (`activity:prune-auth`, comando propio que solo borra `log_name = auth`; no usar `activitylog:clean`, que puede borrar todos los logs). Los cambios de datos (`security` y los de módulos futuros) **no se borran nunca**; si la tabla crece demasiado se archiva, no se elimina.
- **Alcance de `activity.view`:** la pantalla muestra **todo** el log, de todos los módulos (con sus valores anteriores y nuevos), sin filtrar por los permisos de cada módulo. Es un permiso de auditoría: se da solo a quien deba auditar todo el sistema. Los módulos tienen además su propio permiso para ver el historial dentro de su pantalla.
- **Pantalla** `pages/activity/Index.vue`: listado paginado con filtros (registro `security`/`auth`, usuario que actuó, tipo de entidad, evento, fechas) y detalle de cambios antes/después.
- Textos de eventos en `lang/es/activity.php`.

## 9. Frontend

- Páginas: `users/Index|Create|Edit.vue` (con `components/users/UserForm.vue`), `roles/Index|Create|Edit.vue` (con `components/roles/PermissionMatrix.vue`), `activity/Index.vue`, `auth/AcceptInvitation.vue`.
- Listado de usuarios: columna "Último acceso" (`last_login_at`) y acción "Enviar link de restablecimiento".
- Componente reutilizable `components/Pagination.vue`.
- Sidebar: grupo "Administración" con Usuarios, Roles y Actividad, visible según permiso.
- **i18n:** `laravel-vue-i18n`, leyendo `lang/es/*.php` y `lang/es.json`. `php artisan lang:publish` y traducción de `auth`, `passwords`, `validation`, `pagination`. Archivos nuevos: `lang/es/users.php`, `roles.php`, `permissions.php`, `invitations.php`, `activity.php`. Todas las páginas que quedan del starter pasan al sistema de traducción.

## 10. Cambios al starter kit

- **Se elimina:** registro público (rutas, controlador, `Register.vue`, test y links), `Welcome.vue` y su ruta, autoborrado de cuenta (`profile.destroy`, `DeleteUser.vue`), verificación de email (rutas `verification.*`, controladores, `VerifyEmail.vue`, test, middleware `verified`), "Test User" del `DatabaseSeeder`.
- **Perfil propio:** el email pasa a solo lectura.
- **Se modifica:** `LoginRequest`, `PasswordResetLinkController`, `HandleInertiaRequests`, `bootstrap/app.php`, `config/auth.php` (broker `invitations` e `initial_admin`), `.env.example` (mysql, `APP_LOCALE=es`, `APP_FALLBACK_LOCALE=es`, `APP_FAKER_LOCALE=es_AR`, `INVITATION_EXPIRE_MINUTES`, `INITIAL_ADMIN_*`).
- **Usuario inicial:** `INITIAL_ADMIN_NAME`, `INITIAL_ADMIN_EMAIL`, `INITIAL_ADMIN_PASSWORD` (opcional), leídas vía `config/auth.php`. `AdminUserSeeder` idempotente: con contraseña la usa y verifica el email (local); sin contraseña envía invitación (producción); nunca pisa una contraseña existente; falla claro si falta el email.
- **Recuperación de acceso:** si nadie puede entrar como administrador (contraseña perdida, último admin desactivado por la base, etc.), desde la consola del servidor:

  ```bash
  php artisan admin:recover usuario@ejemplo.com          # pide confirmación
  php artisan admin:recover usuario@ejemplo.com --force  # sin confirmación
  ```

  Busca el usuario por email (normalizado; si no existe termina con error), lo reactiva si estaba desactivado, le asegura el rol `admin` (si faltan el catálogo de permisos o el rol, corre `PermissionSeeder`), le borra la contraseña (queda **pendiente**), cierra todas sus sesiones, borra sus tokens de invitación y restablecimiento, regenera `remember_token` y le envía una **invitación nueva** para elegir contraseña. Queda en el log `security` como `access_recovered`, sin causer y con `via: console`. Para crear el primer administrador se usa `AdminUserSeeder`; este comando es para usuarios que ya existen. La cola de mails tiene que estar corriendo para que llegue la invitación.

## 11. Plan de implementación

1. **backend:** instalar `spatie/laravel-permission`, `spatie/laravel-activitylog` y `pestphp/pest` + `pestphp/pest-plugin-laravel` (dev); publicar configs/migraciones y `lang:publish`; enum `PermissionName`, modelo `Role`, broker `invitations`, `.env.example`.
2. **base-de-datos:** migraciones (alter users, `user_invitation_tokens`, spatie permission, `is_system`, activity log); `UserFactory` con estados `pending()`, `inactive()`, `admin()`; `PermissionSeeder`, `AdminUserSeeder`, `DatabaseSeeder`.
3. **backend:** `HasAuditColumns`, `User`, `EnsureUserIsActive`, `LoginRequest`, `PasswordResetLinkController`, listeners de autenticación y actividad, Policies, Form Requests, controladores, rutas y throttles, notificaciones, `Password::defaults()`, `HandleInertiaRequests`; quitar registro, verificación y autoborrado.
4. **frontend-ux:** `laravel-vue-i18n` y `lang/es`; páginas de users, roles, activity y AcceptInvitation; Pagination; navegación por permisos; traducir páginas del starter y quitar las eliminadas.
5. **seguridad:** revisar escalada, último admin, invalidación de sesiones y remember, enumeración en login/forgot, tokens, throttles, props compartidas, mass assignment, que el log no guarde secretos, y que no se cheque ningún nombre de rol.
6. **qa:** migrar los tests del starter a Pest, escribir los tests de la sección 12 y verificar la definición de terminado (`php artisan test`, `vendor/bin/pint --test`, `npm run lint`, `npm run build`, `npx vue-tsc --noEmit`).

## 12. Tests (Pest, en `tests/Feature/Security/` y `tests/Feature/Auth/`)

- **Users:** index (paginación, búsqueda, filtros; 403 sin `users.view`); store crea pendiente con `created_by` y encola invitación; email duplicado (con otras mayúsculas) → 422; `roles` sin `roles.assign` → 403; update (`updated_by`, 403, roles propios, último admin); cambio de email de pendiente regenera invitación; cambio de email sin `users.change_email` → 403 (cambiar solo el nombre, OK); con el permiso cambia el de otro; nadie (ni admin) cambia el propio → error de validación; prop `can.change_email`; deactivate (sesiones y `remember_token` invalidados, 403 a sí mismo, último admin, 403 sin permiso); activate; destroy solo pendientes; resend solo pendientes con throttle; envío de link de reset solo a activos, con subconjunto y 403; antiescalada.
- **Roles:** CRUD con 403 por permiso; rol del sistema no se edita ni elimina; rol con usuarios no se elimina; sincroniza permisos; rechaza permisos inexistentes.
- **Invitación:** página con token válido; aceptar fija contraseña y `email_verified_at` y consume el token; token vencido o reutilizado falla; inactivo no acepta; throttle.
- **Auth:** login OK si activo y actualiza `last_login_at`; falla si pendiente o inactivo; desactivado con sesión abierta es expulsado; forgot-password no envía a pendientes ni inactivos y responde igual; `/register` → 404; no existe `profile.destroy`.
- **Actividad:** se registran los eventos de la sección 8 con causer y subject correctos; el log nunca contiene password ni tokens; `/activity` con filtros y 403 sin `activity.view`.
- **Seeders:** `PermissionSeeder` idempotente y admin con todos los permisos; `AdminUserSeeder` con y sin contraseña, sin pisar contraseñas existentes.
- **Notificaciones:** invitación y reset son `ShouldQueue` y llevan el link correcto.

## 13. Decisiones confirmadas

1. Baja = desactivación (`deactivated_at`); hard delete solo de pendientes; sin SoftDeletes en users.
2. Invitación vence a las 72 h (configurable).
3. Al aceptar la invitación se redirige al login.
4. Email del perfil propio en solo lectura; lo cambia un administrador. **Actualizado 2026-11-18:** cambiar emails requiere el permiso `users.change_email` (solo `admin`) y nadie puede cambiar su propio email, ni desde el perfil ni desde la administración de usuarios: se lo pide a otro administrador. Se eliminó la lógica que mantenía la sesión actual al cambiarse el propio email.
5. Regla antiescalada por subconjunto de permisos: sí.
6. Rol `admin` bloqueado; otros roles se crean desde la interfaz.
7. Último admin = al menos un usuario activo con rol `admin`.
8. Contraseñas: mínimo 8; en producción además mayúsculas/minúsculas, números y `uncompromised`.
9. i18n con `laravel-vue-i18n`.
10. Registro de actividad con `spatie/laravel-activitylog` **incluido en este módulo**.
11. Se incluyen `last_login_at` y el botón "enviar link de restablecimiento" desde la administración.
12. `/` redirige al dashboard o al login; se elimina Welcome.

13. Retención del registro de actividad: autenticación 90 días; cambios de datos no se borran (confirmado 2026-11-17).

En producción hace falta el scheduler (`php artisan schedule:run` cada minuto por cron) además del worker de colas.
