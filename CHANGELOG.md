# Cambios

Todos los cambios importantes de ST Pro. El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y las versiones, [SemVer](https://semver.org/lang/es/). La versión vive en el archivo `VERSION` (única fuente; `config/app.php` la lee).

## [0.5.0] - 2026-12-18

Órdenes de trabajo (paso 4).

### Agregado

- Órdenes de trabajo: ingreso del equipo con cliente y equipo existentes o nuevos, checklist del tipo, fallas, accesorios, estado físico, respaldo autorizado y contraseña cifrada (PIN, contraseña o patrón), con numeración correlativa sin huecos.
- Estados y acciones: tomar, diagnosticar, fecha tentativa, pausar y reanudar, marcar lista (con resultado), retiro sin reparar, anular y asignar técnico. Cada cambio queda en la línea de tiempo y en el historial; un estado que cambió en el medio da 409.
- Comprobante de ingreso en A4 con dos copias (cliente y taller), guardado con su SHA-256 e inmutable, con QR al link público y código de retiro solo en la copia del cliente. No hay ticket térmico del comprobante.
- Etiqueta térmica única con QR interno (`/ot/{número}`) para pegar en el equipo, en HTML o PDF, con el tamaño configurable.
- Página pública mínima `/r/{token}` con el estado del equipo, sin datos del cliente ni del trabajo, y link regenerable.
- Notas internas, listado con pestañas y filtros, pestañas OT en las fichas de cliente y de equipo.
- Configuración > Taller (numeración, monto del diagnóstico, checklist obligatorio, etiqueta, código de retiro y condiciones) y PWA instalable (manifest, íconos, service worker y página sin conexión).

## [0.4.1] - 2026-12-17

### Cambiado

- El buscador de Equipos también busca por nombre del cliente, sin importar acentos ni mayúsculas.

## [0.4.0] - 2026-12-17

Equipos y catálogo (paso 3).

### Agregado

- Catálogo de equipos configurable (Configuración → Equipos): tipos con su checklist de ingreso, marcas, modelos y fallas frecuentes, por tipo o generales. Lo que está en uso no se borra, se desactiva.
- Catálogo inicial (10 tipos, 21 marcas, 84 modelos y 43 fallas) cargado por una migración que corre una sola vez y no pisa lo editado por el negocio.
- Equipos de clientes: tipo, marca, modelo, serie, IMEI (validado con Luhn y obligatorio en los tipos que lo piden, salvo con "no disponible"), color y notas. Ficha, listado con filtros, edición y baja.
- Alta al vuelo de marcas y modelos desde el formulario, deduplicando por nombre normalizado y reactivando los desactivados.
- Aviso de serie o IMEI ya conocidos con "Cargar igual". No bloquea, y no muestra el nombre del otro cliente a quien no tiene permiso para ver clientes.
- Formulario de equipo reutilizable (`DeviceFields`) para el ingreso de la OT.
- Permisos `work_orders.view`, `work_orders.create` y `work_orders.update` para los roles por defecto. El Técnico ve del cliente solo el nombre y el celular.
- Menú lateral con submenús plegables, que recuerdan su estado y se abren solos en la página actual.
- Protección de la base de desarrollo: `migrate:fresh`, `refresh`, `reset`, `rollback` y `db:wipe` se bloquean en producción y sobre las bases de `DB_PROTECTED_DATABASES`.

## [0.3.0] - 2026-12-17

Clientes (paso 2).

### Agregado

- Clientes: particular o empresa, documento (DNI, CUIT, CUIL, pasaporte u otro) con CUIT validado, condición de IVA (por defecto Consumidor final), celular, teléfono, mail, domicilio y notas internas. Exige nombre y al menos celular o mail.
- Búsqueda por nombre sin importar acentos, por celular en cualquier formato (se guarda también en E.164, listo para WhatsApp), por documento y por mail; filtro por tipo y orden.
- Aviso de posibles duplicados por celular, documento o mail, con "Cargar igual". No bloquea.
- Alta rápida en un diálogo reutilizable (`QuickClientDialog`), para el ingreso de equipos y la Agenda.
- Ficha con WhatsApp y Llamar, pestañas de equipos, órdenes de trabajo y turnos, baja (soft delete) e historial de cambios.
- Permisos `clients.view`, `clients.create`, `clients.update` (Administrador y Recepción), `clients.delete` y `clients.history` (Administrador). Una migración se los agrega a los roles por defecto de las instalaciones existentes.
- Condición de IVA "Consumidor final" (solo para clientes; no se ofrece para el negocio).

### Corregido

- Los colores del negocio (color de marca y tema de la empresa) no se aplicaban: los pisaban los colores por defecto de `app.css`, que se cargan después con los mismos selectores.

## [0.2.0] - 2026-12-17

Configuración del negocio y base modular (paso 1).

### Agregado

- Datos del negocio (`business_profile`): identidad, domicilio, contacto, datos fiscales con CUIT validado, redes, horario, zona horaria y moneda. `UpdateBusinessProfile` toma la fila con `lockForUpdate` y la crea la primera vez.
- Logo: PNG y JPG se recodifican con GD; el SVG se sanea con `enshrined/svg-sanitize` 1.1.1 y admite una versión PNG para mails y favicon. Se guarda en el disco privado y se sirve por `/brand/logo/{archivo}` con caché inmutable.
- Parámetros (`settings`) con defaults en `config/stpro.php` y `AppSettings` (cacheado por request, con log `settings`).
- Sistema modular: enum `Module` (`agenda`, `stock`, `whatsapp`, `online_booking`), middleware `module:<clave>` (404 si está apagado), acción `ToggleModule` con control de dependencias y pantalla Módulos (`/settings/modules`). Apagar no borra datos. La matriz de permisos de los roles oculta los permisos de los módulos apagados y los roles los conservan.
- Color de marca y tema de la empresa (`BrandColor`, `ThemePalette`): variables de `app.css` calculadas con contraste mínimo 4,5:1 en textos y 3:1 en controles, paletas sugeridas y advertencias de contraste.
- Tema por usuario (`users.theme`: claro, oscuro, según el sistema o de la empresa) con cookie `theme` para pintar sin parpadeo, y tema por defecto configurable.
- `BusinessDetails` ("lo que no está cargado no se imprime") y `BusinessClock` (el "hoy" del negocio). Los respaldos se programan en la zona horaria del negocio.
- Mails: el remitente y las notificaciones de Seguridad usan el nombre del negocio, con su logo, su contacto y su color de marca en el botón.
- Permisos `settings.business`, `settings.workshop`, `settings.agenda` y `settings.modules` (solo Administrador).
- Props compartidas `brand`, `modules` y `theme`.
- CI con GitHub Actions: tests con MySQL 8.4, Pint, ESLint, Prettier, `vue-tsc`, build, `composer audit` y `npm audit --audit-level=high`.

## [0.1.0] - 2026-12-17

Arranque del repositorio con Seguridad (paso 0).

### Agregado

- Laravel 12 nuevo con dependencias en versión exacta, bases `st_pro` y `st_pro_test`.
- Seguridad: usuarios, roles y permisos con roles por defecto (Administrador, Recepción, Técnico), invitaciones, registro de actividad, login, restablecimiento de contraseña y recuperación de acceso del administrador.
- Técnico como atributo del usuario (`is_technician`).
- Protección de mails fuera de producción (solo Mailpit), `TrustHosts` y respaldos con `spatie/laravel-backup`.
