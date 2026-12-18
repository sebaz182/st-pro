# Órdenes de trabajo: núcleo (Paso 4)

**Estado: PROPUESTA del `arquitecto`, pendiente de aprobación del usuario** (2026-12-18).

Detalla las secciones 7, 14 (parcial), 15 y 15.1 de `docs/proyecto.md` para el Paso 4. Ese documento manda: acá solo se concreta y se marca lo que quedaba abierto (sección 12, "Decisiones pendientes"). Se ubica en `docs/modulos/` porque es la convención de `docs/proyecto.md` §19 para el diseño detallado de un paso.

## Índice

1. Alcance del Paso 4
2. Modelo de datos
3. Relaciones Eloquent
4. Estados, transiciones y reglas
5. Permisos
6. Actions, Form Requests, Policies, controladores y rutas
7. Pantallas
8. Comprobante A4, etiqueta térmica y QR
9. PWA
10. Seguridad
11. Plan de implementación y tests
12. Decisiones

---

## 1. Alcance del Paso 4

Según `docs/proyecto.md` §19 (Paso 4) y las secciones citadas.

**Entra**

- Tablas `sequences`, `work_orders`, `work_order_status_changes`, `work_order_notes` y `documents`.
- **Ingreso** (`work-orders/Create`): cliente con búsqueda y alta rápida (`QuickClientDialog`), equipo existente o nuevo (`DeviceFields` y aviso de serie conocida), falla con botones de fallas frecuentes, checklist de ingreso del tipo, accesorios del tipo, estado físico, contraseña o patrón, respaldo autorizado, quién trae el equipo, monto de diagnóstico (copiado de configuración, con nota si cambia) y "Avisar al cliente" (se guarda; el aviso lo manda el Paso 7).
- **Estados**: el enum completo con todas las transiciones de §7.2 (probadas en unitarios), y las acciones que no dependen de presupuestos, cobros ni entrega: tomar (diagnóstico), guardar diagnóstico y fecha tentativa, marcar lista (todos los resultados), pausar y reanudar, retiro sin reparar y anular.
- **Asignación** de técnico, **notas internas**, **contraseña** con "Ver" auditado, **historial**.
- **Comprobante de ingreso** guardado en `documents` (PDF A4 con dos copias, con los dos QR); **etiqueta térmica** para pegar en el equipo, al vuelo (HTML y PDF), una sola por impresión, con el QR interno; regenerar comprobante. No hay ticket térmico del comprobante (decisión D3).
- **Ruta `/ot/{number}`** del QR interno.
- **Token del link público** (se crea con la OT) y una **página pública mínima de solo lectura** (decisión pendiente D1), porque el QR del comprobante apunta ahí desde el primer día.
- **Configuración → Taller** solo con los parámetros que usa este paso (decisión D2).
- **PWA** mínima (§15.1).
- Completar lo que los pasos 2 y 3 dejaron "pendiente": pestaña OT en la ficha del cliente y del equipo, `Client::openWorkOrdersCount()` real, ítem de menú.
- Eventos `WorkOrderReceived` y `WorkOrderReady` (se disparan después del commit; todavía nadie los escucha).

**No entra** (paso donde va)

| Qué | Paso |
|---|---|
| Presupuestos, `SendQuote`, `AcceptQuote`, `RejectQuote`, `SyncWorkOrderWithQuote`, filtro "Presupuesto vencido", permiso `work_orders.quote` | 5 |
| Cobros (incluido "cobrar el diagnóstico ahora" en el ingreso), saldo, filtro "Con saldo", entrega, `DeliverWorkOrder`, garantía y reingreso, pestaña "Garantías", `StartRepair` de garantía, comprobante de entrega y certificado; permisos `collect`, `void_payments`, `deliver`, `warranty_override` | 6 |
| Bandeja `outbound_messages`, mails y `wa.me`, decisión de presupuesto desde el link público, textos por estado editables, comando `workshop:daily` (recordatorio y abandono) | 7 |
| `appointment_id` y "Recibir equipo" | 8 |
| Tarjetas de Inicio e informes | 9 |

**Consecuencia práctica**: en el Paso 4 una OT no llega a `in_repair` desde la interfaz (solo se llega aceptando un presupuesto o con garantía). Pausar, reanudar y marcar lista desde `in_repair` se construyen y se prueban con estados de factory, y se habilitan solos cuando llegue el Paso 5. Una OT en `ready_for_pickup` queda ahí hasta el Paso 6.

---

## 2. Modelo de datos

Regla: cada migración crea **solo las columnas que usa este paso**. Los pasos siguientes agregan las suyas con migraciones aditivas (entrega, garantía, recordatorios, turno). Así no quedan columnas muertas ni hay que adivinar su forma.

### 2.1 `sequences` (numeración correlativa sin huecos)

Portada de SAC (`NextSequenceValue`).

| Columna | Tipo | Notas |
|---|---|---|
| `name` | varchar(50) PK | `work_orders`; el Paso 5 suma `quotes` |
| `last_value` | bigint unsigned, default 0 | |
| `created_at`, `updated_at` | timestamps | |

**Cómo se numera** (`App\Actions\Support\NextSequenceValue::handle('work_orders')`):

1. `insertOrIgnore` de la fila con `last_value = numbering.work_order_start - 1` si no existe.
2. `SELECT ... FOR UPDATE` sobre la fila, `+1`, `UPDATE`.
3. Se llama **dentro de la transacción de `CreateWorkOrder`**: la fila queda bloqueada hasta el commit, así dos ingresos simultáneos se serializan, y si el ingreso falla el rollback devuelve el número. No hay huecos ni duplicados; `unique(number)` es la última red.
4. Una OT anulada conserva su número (no se reutiliza).
5. Cambiar el número inicial desde Configuración → Taller (`UpdateWorkshopSettings`) toma el mismo lock y solo acepta un valor mayor al último usado (`proyecto.md` §4.4).

### 2.2 `work_orders` (SoftDeletes sin ruta de borrado, `HasAuditColumns`, log `workshop`)

| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| `id` | bigint PK | | |
| `number` | int unsigned | no | **Único**. Route key. Accessor `code`: prefijo `numbering.work_order_prefix` + número con 6 dígitos (`OT-000123`). La búsqueda acepta `OT-000123`, `ot123` y `123` |
| `client_id` | FK `clients`, `restrictOnDelete` | no | Inmutable después del ingreso |
| `device_id` | FK `devices`, `restrictOnDelete` | no | Del mismo cliente (validado en el request y de nuevo bajo lock) |
| `technician_id` | FK `users`, `nullOnDelete` | sí | Debe ser `assignableTechnicians()` al asignar |
| `status` | varchar(20), default `received` | no | Enum `WorkOrderStatus`. **No fillable** |
| `outcome` | varchar(20) | sí | Enum `WorkOrderOutcome`. **No fillable** |
| `status_changed_at` | timestamp | no | "Días en el estado" y fecha del último cambio en el link público |
| `received_at` | timestamp | no | Momento del ingreso. Quién recibió = `created_by` |
| `brought_by_name` | varchar(150) | sí | Quién trae el equipo, si no es el titular |
| `brought_by_phone` | varchar(30) | sí | |
| `problem_description` | text | no | Falla declarada. Máx. 2000 |
| `reported_faults` | json | sí | **Snapshot** de las fallas frecuentes elegidas: `[{"id": 3, "name": "No carga"}]`. Alimenta el informe de fallas del Paso 9 aunque se edite el texto |
| `intake_checklist` | json | sí | **Snapshot** del checklist: `[{"key": "screen", "label": "Pantalla", "result": "works", "note": null}]`. `result`: `works`, `fails`, `untested` o `null` (sin marcar). El `label` se copia: cambiar la lista del tipo no altera OT viejas |
| `accessories` | json | sí | Textos elegidos de `device_types.accessory_options`, copiados |
| `accessories_other` | varchar(255) | sí | |
| `physical_condition` | text | sí | Máx. 1000 |
| `data_backup_authorized` | boolean, default false | no | |
| `device_password` | text | sí | Cast `encrypted`, en `$hidden`, fuera del log, del snapshot y de los props |
| `device_password_type` | varchar(10) | sí | Enum `DevicePasswordType`: `pin`, `password`, `pattern`. El patrón se guarda como secuencia de puntos `1-5-9-6` (grilla 3×3, puntos 1 a 9 sin repetir, 4 a 9 puntos) |
| `device_password_erased_at` | timestamp | sí | Se borra al anular (Paso 4), entregar (6) y abandonar (7) |
| `diagnosis_fee` | decimal(12,2), default 0 | no | Copiado de `workshop.diagnosis_fee`. **No fillable**: lo fija la acción |
| `diagnosis_fee_note` | varchar(255) | sí | Obligatoria si el monto difiere del configurado |
| `diagnosis` | text | sí | Máx. 5000. Va al cliente (presupuesto y comprobante de entrega) |
| `diagnosed_at`, `diagnosed_by` | timestamp / FK `users` `nullOnDelete` | sí | Último guardado del diagnóstico |
| `estimated_delivery_on` | date | sí | Fecha tentativa de entrega. Cada cambio queda en el log con valor anterior y nuevo |
| `work_performed` | text | sí | Trabajo realizado, o motivo si no se pudo reparar desde `in_repair`. Máx. 5000 |
| `ready_at` | timestamp | sí | Al pasar a `ready_for_pickup` |
| `cancelled_at`, `cancelled_by`, `cancel_reason` | timestamp / FK `nullOnDelete` / varchar(500) | sí | |
| `notify_client` | boolean, default true | no | Lo usa el Paso 7 |
| `pickup_code` | text | sí | Cast `encrypted`, en `$hidden`. 6 caracteres sin `0/O/1/I`, se genera al ingresar si `workshop.pickup_code_enabled`. Solo se imprime en la copia del cliente; lo verifica el Paso 6 |
| `public_token_hash` | char(64) | no | **Único**. SHA-256 del token |
| `public_token` | text | no | El token con cast `encrypted`, en `$hidden`: permite reimprimir el QR y reenviar el link |
| `public_token_created_at` | timestamp | no | |
| `deleted_at` | timestamp | sí | Sin ruta de borrado: una OT con error se **anula** |
| `created_by`, `updated_by` | FK `users` `nullOnDelete` | sí | |
| `created_at`, `updated_at` | timestamps | | |

Índices: `unique(number)`, `unique(public_token_hash)`, `(status, received_at)`, `(technician_id, status)`, `(client_id, received_at)`, `(device_id, received_at)`, `(status, ready_at)`, `(status, estimated_delivery_on)`. Los de `warranty_of_id` y `delivered_at` llegan con el Paso 6.

**Columnas que agregan los pasos siguientes** (que nadie las cree antes): Paso 6, `delivered_*`, `picked_up_by_*`, `pickup_identification`, `delivered_with_balance_note`, `warranty_*`, `warranty_of_id`, `warranty_claim_*`; Paso 7, `pickup_reminder_sent_at`, `abandon_warning_sent_at`, `abandoned_at`; Paso 8, `appointment_id` (único).

### 2.3 `work_order_status_changes` (historial de estados)

El log `workshop` sigue siendo la auditoría (§7.2). Esta tabla chica es la **línea de tiempo consultable**: la muestra la ficha, guarda el motivo de pausas, retiros y anulaciones, y deja listo el informe "tiempo de ingreso a lista" del Paso 9 sin parsear el JSON del log.

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigint PK | |
| `work_order_id` | FK `work_orders`, `cascadeOnDelete` | Las OT solo tienen soft delete |
| `from_status` | varchar(20) null | null en el alta |
| `to_status` | varchar(20) | |
| `outcome` | varchar(20) null | Cuando la transición lo fija |
| `reason` | varchar(500) null | Motivo de pausa, retiro o anulación |
| `changed_by` | FK `users` `nullOnDelete`, null | null = sistema (comando del Paso 7) |
| `created_at` | timestamp | Sin `updated_at`: inmutable |

Índices: `(work_order_id, id)`, `(to_status, created_at)`. Sin log propio (la transición ya va al log `workshop`).

### 2.4 `work_order_notes` (SoftDeletes, auditoría, log `workshop`)

`id`, `work_order_id` (FK `cascadeOnDelete`), `body` text (máx. 5000), `created_by`, `updated_by`, timestamps, `deleted_at`. Índice `(work_order_id, created_at)`. **Nunca van al cliente.** Cada uno edita y borra las propias; las de otros, con `work_orders.notes_all`.

### 2.5 `documents` (inmutables, sin log propio)

Genérica, como define §15 (la usan OT y, desde el Paso 5, presupuestos).

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigint PK | |
| `documentable_type`, `documentable_id` | morph (alias `work_order`; `quote` en el Paso 5) | Índice `(documentable_type, documentable_id, type, id)` |
| `type` | varchar(30) | Enum `DocumentKind` (no `DocumentType`, que ya existe para DNI y CUIT): `intake_receipt`; luego `quote`, `delivery_receipt`, `warranty_certificate` |
| `path` | varchar(255) | Disco privado `local`: `documents/work-orders/{id}/{uuid}.pdf`. Nunca se sobrescribe |
| `sha256` | char(64) | Se verifica al servir |
| `size` | int unsigned | |
| `snapshot` | json | Datos con los que se generó (negocio, OT, cliente, equipo, checklist, accesorios, textos). **Nunca** la contraseña ni el código de retiro |
| `created_by` | FK `users` `nullOnDelete`, null | |
| `created_at` | timestamp | |

`updating` y `deleting` lanzan `LogicException`. "Regenerar" crea una fila nueva; vale la última de cada tipo. Los PDF entran en el respaldo de `storage/app` (Paso 10).

### 2.6 Configuración (`settings`, sin migración)

Se agrega a `config/stpro.php` `workshop.intake_checklist_required` (default `false`). El resto de las claves ya existe.

### 2.7 Permisos

Migración `grant_work_orders_step4_permissions_to_default_roles` con la lista escrita a mano (sección 5), igual que `2026_12_20_100006_grant_work_orders_core_permissions_to_default_roles.php`.

---

## 3. Relaciones Eloquent

- `WorkOrder`: `belongsTo client()` (withTrashed), `device()`, `technician()`, `diagnosedBy()`, `cancelledBy()`; `hasMany statusChanges()`, `notes()`; `morphMany documents()`; `latestDocument(DocumentKind)`. Scopes `open()`, `search(string)`, `overdue()`, `forTechnician(User)`. Helpers `isOpen()`, `isFinal()`, `canBeEdited()`, accessor `code`.
- `Client`: `hasMany workOrders()`; `openWorkOrdersCount()` pasa a contar las abiertas (hoy devuelve 0).
- `Device`: `hasMany workOrders()` (por `received_at` desc).
- `User`: `hasMany assignedWorkOrders()` (`technician_id`).
- `WorkOrderStatusChange`, `WorkOrderNote`: `belongsTo workOrder()` y usuario.
- `Document`: `morphTo documentable()`.
- Morph map (ya con `enforceMorphMap`): suma `work_order`, `work_order_note` y `document`. `ActivityController::SUBJECT_TYPES` suma `work_order` y `work_order_note`.

---

## 4. Estados, transiciones y reglas

### 4.1 Enums

- `WorkOrderStatus`: `received`, `in_diagnosis`, `awaiting_approval`, `in_repair`, `waiting_parts`, `ready_for_pickup`, `delivered`, `abandoned`, `cancelled`. Métodos `label()`, `clientText()` (de `lang/es/work_orders.php`; editable desde el Paso 7), `isOpen()` (todo menos `delivered` y `cancelled`), `isFinal()` (`delivered` y `cancelled`) y `canTransitionTo(self)` con la tabla completa de §7.2.
- `WorkOrderOutcome`: `repaired`, `not_repairable`, `no_fault_found`, `quote_rejected`, `withdrawn`.
- `DevicePasswordType`: `pin`, `password`, `pattern`.
- `ChecklistResult`: `works`, `fails`, `untested`.
- `DocumentKind`: `intake_receipt` (los pasos 5 y 6 suman los suyos).

### 4.2 Transiciones que implementa el Paso 4

| Desde | Hacia | Acción | Permiso | Condiciones |
|---|---|---|---|---|
| (alta) | `received` | `CreateWorkOrder` | `create` | Cliente no eliminado; equipo del cliente; checklist completo si `intake_checklist_required` |
| `received` | `in_diagnosis` | `StartDiagnosis` | `diagnose` | Sin técnico, se asigna a quien la toma si es `is_technician` (si no, queda sin técnico) |
| `in_diagnosis` | `ready_for_pickup` | `MarkWorkOrderReady` (`not_repairable`, `no_fault_found`) | `diagnose` | Diagnóstico cargado |
| `in_repair`, `waiting_parts` | `ready_for_pickup` | `MarkWorkOrderReady` (`repaired`, `not_repairable`) | `diagnose` | `work_performed` obligatorio (trabajo o motivo). La confirmación de garantía se suma en el Paso 6 |
| `in_repair` ↔ `waiting_parts` | | `PauseWorkOrder` / `ResumeWorkOrder` | `diagnose` | Motivo obligatorio al pausar |
| `received`, `in_diagnosis`, `awaiting_approval` | `ready_for_pickup` (`withdrawn`) | `WithdrawWorkOrder` | `decide` | Motivo opcional |
| `received`, `in_diagnosis` | `cancelled` | `CancelWorkOrder` | `cancel` | Motivo obligatorio. Borra la contraseña. "Sin cobros vigentes" se suma en el Paso 6 |

Las demás filas de §7.2 (presupuesto, garantía, entrega, abandono) quedan en el enum y en sus tests unitarios; las implementan sus pasos.

### 4.3 Acciones sin cambio de estado

| Acción | Permiso | Cuándo |
|---|---|---|
| `UpdateWorkOrderIntake` | `update` | OT abierta y cliente no eliminado. Cambia datos de ingreso y equipo (del mismo cliente), nunca el cliente. No regenera el comprobante solo: la ficha ofrece "Regenerar comprobante" |
| `AssignWorkOrder` | `assign` | OT abierta; técnico de `assignableTechnicians()` o ninguno |
| `SaveDiagnosis` | `diagnose` | En `in_diagnosis`, `in_repair` o `waiting_parts`. Texto y fecha tentativa obligatorios (hoy o posterior, en la zona del negocio). En `awaiting_approval` no: el presupuesto ya salió con ese diagnóstico |
| `UpdateEstimatedDelivery` | `diagnose` | OT abierta y no lista. Log `estimated_delivery_changed` con anterior y nuevo |
| `RevealDevicePassword` | `view_password` | Mientras exista. Log `password_viewed` sin valor |
| `SaveWorkOrderNote` / `DeleteWorkOrderNote` | `update` (propias) o `notes_all` | Siempre, también en OT finales |
| `RegenerateIntakeReceipt` | `update` | OT no anulada |
| `RegeneratePublicLink` | `update` | OT no anulada. Invalida el anterior; log sin el token |

### 4.4 Reglas generales

- **Toda transición** pasa por `WorkOrderTransition` (una clase interna, no una capa nueva): transacción, `lockForUpdate` de la OT, verificación de que el estado actual está entre los permitidos (si no, `StaleWorkOrderException`), cambio de `status`, `outcome` y `status_changed_at`, fila en `work_order_status_changes` y evento en el log `workshop` con `from` y `to`.
- `StaleWorkOrderException`: en pedidos JSON responde **409**; en Inertia vuelve atrás con el mensaje "La OT cambió, recargá" y la ficha se recarga con datos frescos.
- **OT de cliente eliminado**: solo lectura (salvo la entrega, Paso 6). Lo controlan las acciones (422 con mensaje), no las Policies.
- **Checklist después del ingreso**: editable mientras la OT está abierta, con registro en el log (decisión D6). El comprobante impreso no cambia hasta que se regenere.
- **"Atrasada"**: `estimated_delivery_on` anterior a `BusinessClock::today()` y estado `received`, `in_diagnosis`, `awaiting_approval`, `in_repair` o `waiting_parts`.
- **Un técnico puede trabajar una OT asignada a otro** (decisión D4): no se reasigna sola y el log registra quién hizo cada cosa.

---

## 5. Permisos

Se agregan a `PermissionName` con `defaultRoles()` (todos del núcleo, `module() = null`):

| Permiso | A | R | T | Uso en el Paso 4 |
|---|---|---|---|---|
| `work_orders.assign` | ✓ | ✓ | | Asignar o reasignar técnico |
| `work_orders.diagnose` | ✓ | | ✓ | Tomar, diagnosticar, fecha tentativa, pausar, reanudar, marcar lista |
| `work_orders.decide` | ✓ | ✓ | ✓ | Retiro sin reparar (el Paso 5 lo usa para aceptar y rechazar) |
| `work_orders.cancel` | ✓ | ✓ | | Anular |
| `work_orders.view_password` | ✓ | | ✓ | Ver la contraseña o el patrón |
| `work_orders.history` | ✓ | | ✓ | Historial de cambios |
| `work_orders.notes_all` | ✓ | | | Editar y borrar notas de otros |

Ya existen `work_orders.view` (A, R, T), `create` (A, R) y `update` (A, R, T). Quedan para su paso `quote` (5), `collect`, `void_payments`, `deliver` y `warranty_override` (6). Los roles coinciden con `proyecto.md` §2.2.

`work_orders.view` es requisito de todos los demás: cada método de `WorkOrderPolicy` exige `view` **y** el suyo.

---

## 6. Actions, Form Requests, Policies, controladores y rutas

### 6.1 Actions (`app/Actions/WorkOrders/`)

Todas reciben `User $actor` y datos validados; nada de `request()`, `session()` ni `Inertia::`. La API móvil futura las usa tal cual.

`CreateWorkOrder` (usa `CreateDevice` si el equipo es nuevo, `NextSequenceValue` y `GenerateIntakeReceipt`), `UpdateWorkOrderIntake`, `AssignWorkOrder`, `StartDiagnosis`, `SaveDiagnosis`, `UpdateEstimatedDelivery`, `MarkWorkOrderReady`, `PauseWorkOrder`, `ResumeWorkOrder`, `WithdrawWorkOrder`, `CancelWorkOrder`, `WorkOrderTransition` (interna), `RevealDevicePassword`, `SaveWorkOrderNote`, `DeleteWorkOrderNote`, `BuildIntakeReceiptSnapshot`, `GenerateIntakeReceipt`, `RegenerateIntakeReceipt`, `RegeneratePublicLink`, `FilterWorkOrders` (consulta del listado) y `Settings\UpdateWorkshopSettings`.

Soporte: `App\Actions\Support\NextSequenceValue`, `App\Support\QrCode` (envoltorio de `chillerlan/php-qrcode`, ya instalado en 5.0.5: SVG para HTML y PNG en data URI para dompdf), `App\Support\PublicToken` (32 bytes base64url y su SHA-256) y `App\Support\WorkOrderPublicStatus` (presentador del link público; lo reusan el Paso 7 y el bot futuro).

**`CreateWorkOrder`, en una transacción**: valida de nuevo que el equipo sea del cliente (`sharedLock`), crea el equipo si es nuevo, toma el número, copia checklist y accesorios desde el tipo, fija `diagnosis_fee`, genera `pickup_code` y token, inserta la OT y su primer cambio de estado, genera el PDF y la fila de `documents` (si falla, borra el archivo en el `catch` y la transacción vuelve atrás, número incluido) y, después del commit, dispara `WorkOrderReceived`.

### 6.2 Form Requests (`app/Http/Requests/WorkOrders/`)

`StoreWorkOrderRequest`, `UpdateWorkOrderIntakeRequest`, `AssignWorkOrderRequest`, `SaveDiagnosisRequest`, `UpdateEstimatedDeliveryRequest`, `MarkWorkOrderReadyRequest`, `PauseWorkOrderRequest`, `WithdrawWorkOrderRequest`, `CancelWorkOrderRequest`, `SaveWorkOrderNoteRequest` y `Settings\UpdateWorkshopSettingsRequest`.

Puntos clave: `device_id` existe y es del `client_id`, o bloque `device` nuevo con las mismas reglas que `devices.store`; `intake_checklist.*.key` existe en el checklist del tipo; `accessories.*` máx. 100 caracteres; `device_password` requerido si viene `device_password_type`, con regex para el patrón; `diagnosis_fee` ≥ 0 y `diagnosis_fee_note` requerida si difiere de la configuración; `estimated_delivery_on` ≥ hoy del negocio; `technician_id` en `assignableTechnicians()`; `outcome` válido para el estado actual.

### 6.3 Policies

- `WorkOrderPolicy`: `viewAny`, `view`, `create`, `update`, `assign`, `diagnose`, `decide`, `cancel`, `viewPassword`, `history`. Solo permisos, más el requisito `view`.
- `WorkOrderNotePolicy`: `update` y `delete` = (`work_orders.update` y autor) o `work_orders.notes_all`.
- `DocumentPolicy::view` delega en la Policy del `documentable`.
- `WorkshopSettingsPolicy`: `settings.workshop`.
- La ficha recibe `can` = permiso **y** estado (por ejemplo, `start_diagnosis` solo en `received`), calculado en `WorkOrder::availableActions(User)`. El servidor vuelve a verificar todo.

### 6.4 Rutas (`routes/work_orders.php`, núcleo sin `module:`, middleware `auth`, route key `number`, `scopeBindings`)

Permiso abreviado: `view` = `work_orders.view`, y así.

| Verbo | URI | Nombre | Permiso |
|---|---|---|---|
| GET | `work-orders` | `work-orders.index` | `view` |
| GET | `work-orders/create?client=&device=` | `work-orders.create` | `create` |
| POST | `work-orders` | `work-orders.store` | `create` |
| GET | `work-orders/{workOrder}` | `work-orders.show` | `view` |
| GET | `work-orders/{workOrder}/edit` | `work-orders.edit` | `update` |
| PUT | `work-orders/{workOrder}` | `work-orders.update` | `update` |
| GET | `work-orders/{workOrder}/history` | `work-orders.history` | `history` |
| POST | `work-orders/{workOrder}/assign` | `work-orders.assign` | `assign` |
| POST | `work-orders/{workOrder}/start-diagnosis` | `work-orders.start-diagnosis` | `diagnose` |
| PUT | `work-orders/{workOrder}/diagnosis` | `work-orders.diagnosis` | `diagnose` |
| PUT | `work-orders/{workOrder}/estimated-delivery` | `work-orders.estimated-delivery` | `diagnose` |
| POST | `work-orders/{workOrder}/pause` | `work-orders.pause` | `diagnose` |
| POST | `work-orders/{workOrder}/resume` | `work-orders.resume` | `diagnose` |
| POST | `work-orders/{workOrder}/ready` | `work-orders.ready` | `diagnose` |
| POST | `work-orders/{workOrder}/withdraw` | `work-orders.withdraw` | `decide` |
| POST | `work-orders/{workOrder}/cancel` | `work-orders.cancel` | `cancel` |
| POST | `work-orders/{workOrder}/password/reveal` | `work-orders.password.reveal` | `view_password` (JSON, throttle 10/min) |
| POST | `work-orders/{workOrder}/notes` | `work-orders.notes.store` | `update` |
| PUT, DELETE | `work-orders/{workOrder}/notes/{note}` | `work-orders.notes.update` / `destroy` | autor con `update`, o `notes_all` |
| GET | `work-orders/{workOrder}/documents/{document}` | `work-orders.documents.show` | `view` (inline; `?download=1` como adjunto; throttle 30/min) |
| POST | `work-orders/{workOrder}/intake-receipt/regenerate` | `work-orders.intake-receipt.regenerate` | `update` |
| GET | `work-orders/{workOrder}/label?format=pdf` | `work-orders.label` | `view` (HTML o PDF; throttle 30/min) |
| POST | `work-orders/{workOrder}/public-link/regenerate` | `work-orders.public-link.regenerate` | `update` |
| GET | `work-orders/lookup/clients?q=` | `work-orders.lookup.clients` | `create` (JSON, 10 resultados, throttle 60/min) |
| GET | `work-orders/lookup/devices?client=` | `work-orders.lookup.devices` | `create` (equipos del cliente, JSON) |
| GET | `ot/{number}` | `work-orders.short` | `auth`; sin `view` → 403 exista o no; inexistente → 404; si no, redirige a la ficha |
| GET | `r/{token}` | `public-status.show` | **Público**, `where` `[A-Za-z0-9_-]{43}`, throttle 30/min por IP |
| GET, PUT | `settings/workshop` | `workshop-settings.edit` / `update` | `settings.workshop` |
| GET | `manifest.webmanifest` | `pwa.manifest` | Público |
| GET | `pwa/icon-{size}.png` | `pwa.icon` | Público; `size` 192 o 512 |

Reusos: el alta rápida de cliente es `clients.quick-store` (pide `clients.create`; sin ese permiso el botón no aparece); los selectores del catálogo, `catalog.options` y las altas rápidas de marca y modelo; el aviso de serie conocida, `FindDevicesWithSerial`.

### 6.5 Controladores (`app/Http/Controllers/WorkOrders/`)

`WorkOrderController` (index, create, store, show, edit, update), `WorkOrderStatusController` (start-diagnosis, ready, pause, resume, withdraw, cancel), `WorkOrderAssignmentController`, `WorkOrderDiagnosisController` (diagnosis, estimated-delivery), `WorkOrderNoteController`, `WorkOrderPasswordController`, `WorkOrderDocumentController` (show, regenerate), `WorkOrderPrintController` (label), `WorkOrderPublicLinkController`, `WorkOrderHistoryController`, `WorkOrderLookupController`, `WorkOrderShortLinkController`, `PublicStatusController` (Blade), `Settings\WorkshopSettingsController` y `PwaController`.

---

## 7. Pantallas (Vue; textos en `lang/es/work_orders.php`)

- **Menú**: "Órdenes de trabajo" (`work_orders.view`) primero en Operación, y un acceso "Nuevo ingreso" (`work_orders.create`).
- **`work-orders/Index`**: pestañas rápidas Abiertas (default), Para diagnosticar, Esperando aprobación, En reparación (incluye esperando repuesto), Listas, Abandonadas y Todas. Filtros por query string: búsqueda (número, cliente, celular, serie o IMEI, marca o modelo; un número exacto va primero), técnico, "Mis OT", "Atrasadas", desde y hasta (ingreso). Columnas: OT, cliente, equipo, técnico, estado, ingreso, fecha tentativa (con "Atrasada") y días en el estado. 15 por página, orden por número o ingreso. En celular, tarjetas en lugar de tabla. "Con saldo", "Presupuesto vencido" y "Garantías" llegan con sus pasos.
- **`work-orders/Create`** (mostrador, un formulario en bloques):
  1. Cliente: buscador (`lookup.clients`) con "Cliente nuevo" (`QuickClientDialog`, precargado con lo tipeado).
  2. Equipo: equipos del cliente o "Equipo nuevo" con `DeviceFields` y `DeviceDuplicatesAlert`.
  3. Falla: botones de fallas frecuentes del tipo (agregan el texto y quedan marcados) y texto libre.
  4. Checklist del tipo: por ítem, Funciona, No funciona o No se pudo probar, y observación; atajo "No enciende: marcar todo como no probado".
  5. Accesorios del tipo (casillas) y "Otros".
  6. Estado físico, respaldo autorizado y contraseña (`DevicePasswordInput`: PIN, contraseña o patrón con `PatternGrid` 3×3).
  7. Quién trae el equipo (plegado), diagnóstico (monto precargado; nota si cambia) y "Avisar al cliente".
  Al guardar va a la ficha con `?print=intake`, que abre `PrintDialog`. Se precarga con `?client=` y `?device=` desde las fichas de cliente y equipo.
- **`work-orders/Show`** (móvil primero): encabezado con código, estado, "Atrasada" y técnico, y la **barra de acciones** según `can` (fija abajo en celular): Tomar, Diagnóstico, Fecha tentativa, Pausar o Reanudar, Marcar lista, Retiro sin reparar, Asignar, Anular, Imprimir y Editar. Bloques: cliente (nombre y celular con `tel:` y `wa.me`; link a la ficha solo con `clients.view`), equipo con link y "OT anteriores de este equipo", ingreso (falla, checklist, accesorios, estado físico, respaldo, quién trajo), contraseña ("Ver" con `view_password`; si no, "Informada"), diagnóstico y trabajo realizado, línea de tiempo de estados, comprobantes (ver y regenerar), link público (copiar, abrir y regenerar), notas internas e historial (`history`). Diálogos: `AssignDialog`, `DiagnosisDialog`, `EstimatedDeliveryDialog`, `MarkReadyDialog` (resultados según el estado), `PauseDialog`, `WithdrawDialog`, `CancelDialog` y `PrintDialog`.
- **`work-orders/Edit`**: los bloques 2 a 7 del ingreso con el cliente fijo; la contraseña muestra "Cargada: reemplazar o quitar", nunca el valor.
- **`work-orders/History`**: reusa el componente de `clients/History`.
- **`settings/Workshop`** (pestaña Taller, decisión D2): numeración (prefijo y próximo número), diagnóstico (monto), checklist obligatorio, etiqueta (ancho y alto), código de retiro y condiciones de ingreso. Los demás `workshop.*` los suman sus pasos.
- **Fichas existentes**: `clients/Show` y `devices/Show` llenan su pestaña OT (paginada, con estado) y suman "Nuevo ingreso".
- Componentes nuevos en `resources/js/components/work-orders/`: `ClientPicker`, `DevicePicker`, `FaultChips`, `IntakeChecklist`, `AccessoriesPicker`, `DevicePasswordInput`, `PatternGrid`, `StatusBadge`, `ActionBar`, `StatusTimeline`, `NotesPanel` y los diálogos.

---

## 8. Comprobante A4, etiqueta térmica y QR

### 8.1 Una sola fuente: el snapshot

`BuildIntakeReceiptSnapshot` arma un array con: negocio (`BusinessDetails` y logo PNG), OT, fecha, quién recibió, cliente (nombre, documento y celular), equipo (tipo, marca, modelo, variante y serie), falla, checklist, accesorios, estado físico, respaldo, "contraseña informada: sí o no", diagnóstico (monto, "a abonar"; "abonado" llega con el Paso 6), condiciones (`workshop.intake_terms`) y la URL pública. **Nunca** el valor de la contraseña ni el código de retiro.

- **A4 (PDF, guardado)**: `resources/views/documents/intake-receipt.blade.php` con dompdf, dos copias (cliente y taller) con línea de corte. La del cliente lleva el **código de retiro** (leído de la columna cifrada al renderizar) y el **QR público**; la del taller, la firma del cliente y el **QR interno**. Se guarda en `documents` con su SHA-256 y se sirve `inline` para que el navegador lo imprima.
- **Sin ticket térmico del comprobante** (decisión D3): el comprobante de ingreso sale solo en A4. La impresora térmica se usa únicamente para la etiqueta del equipo.
- **Qué se imprime al guardar el ingreso**: `PrintDialog` ofrece el comprobante A4 y la etiqueta del equipo.
- **Etiqueta térmica del equipo**: al vuelo, sin guardar, **una sola etiqueta** por impresión, para pegar en el equipo. Número de OT grande, cliente (recortado), celular, fecha, equipo y QR interno, que abre la OT desde el celular. Blanco y negro, HTML con `@page` del tamaño configurado (default) y `?format=pdf` con dompdf (mm × 72 / 25,4) para drivers que lo prefieran.
- **dompdf**: `isRemoteEnabled = false`, `isPhpEnabled = false`, `isJavascriptEnabled = false` y `chroot` a `resource_path('views')`; logo y QR van como data URI. Todo con escape Blade `{{ }}`.

### 8.2 Los dos QR

| QR | Codifica | Abre | Para quién |
|---|---|---|---|
| **Público** | `APP_URL/r/{token}` | Página pública de solo lectura (`proyecto.md` §14) | Quien tenga el papel: el cliente |
| **Interno** | `APP_URL/ot/{number}` | Login si hace falta y la ficha de la OT | Usuarios con `work_orders.view` |

- Los QR se generan en el servidor con `chillerlan/php-qrcode`, sin servicios externos. URL absoluta con `AppUrl`.
- **Token público**: 32 bytes de `random_bytes` en base64url (43 caracteres). Se busca por SHA-256 (`public_token_hash`); el valor cifrado solo sirve para reimprimir o reenviar. Nunca va en props, log ni snapshot: la ficha recibe solo la URL armada.
- **Página pública mínima del Paso 4** (decisión D1): Blade sin Inertia ni JS; cabeceras `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer` y `Cache-Control: no-store`. Muestra logo y datos del negocio, número de OT, equipo (tipo, marca y modelo), fecha de ingreso, estado en texto para el cliente con la fecha del último cambio, fecha tentativa y, si está lista, `workshop.pickup_info`. No muestra nombre ni teléfono del cliente, serie, falla, diagnóstico, técnico, notas, montos ni contraseña. Token inválido, OT anulada o eliminada: la misma 404. La vigencia después del cierre y la decisión de presupuesto llegan con los pasos 6 y 7.
- **Regenerar el link** invalida el QR público ya impreso; la ficha lo advierte antes de confirmar.
- **QR interno**: solo lleva el número. Sin sesión no muestra nada; con sesión respeta permisos.

---

## 9. PWA (alcance mínimo)

- **Manifest dinámico** `GET /manifest.webmanifest` (público: el navegador lo pide sin cookies): nombre y nombre corto del negocio, `theme_color` = color de marca (o el neutro), `background_color` blanco, `display: standalone`, `start_url: /dashboard`, `scope: /` e íconos de 192 y 512. Caché corta.
- **Íconos** `GET /pwa/icon-{192|512}.png`: se generan con GD desde `logo_raster_path`, centrado sobre fondo blanco, y se guardan en disco (se invalidan al cambiar el logo). Sin logo, un ícono neutro del repo. Solo exponen el logo, que ya es público.
- **Service worker** estático `public/sw.js`, sin dependencias nuevas:
  - `cache-first` solo para `/build/assets/*` (con hash, inmutables), íconos y fuentes;
  - todo lo demás va a la red sin guardarse: nunca páginas, respuestas de Inertia, JSON, PDF ni la página pública;
  - si una navegación falla por falta de red, muestra `public/offline.html` (precacheada);
  - al activar una versión nueva borra las cachés viejas.
- **Registro** en `app.ts` solo en el build de producción y en HTTPS o `localhost`. En `http://st-pro.test` no se registra (riesgo R5).
- **Instalar**: `usePwaInstall` captura `beforeinstallprompt` y muestra "Instalar en este equipo" en el menú del usuario; en iPhone, un diálogo con los pasos (Compartir → Agregar a inicio).
- `<link rel="manifest">`, `theme-color` y `apple-touch-icon` en `app.blade.php`.

---

## 10. Seguridad

1. **Contraseña del equipo**: cast `encrypted`, `$hidden`, fuera de `logOnly`, del snapshot, del PDF y de los props (la ficha recibe `has_password` y `password_type`). Solo se lee por `password.reveal` (JSON, throttle, log `password_viewed`). Recepción la carga y la reemplaza sin verla. Tests de ausencia en Index, Show, Edit, log, snapshot y PDF.
2. **Código de retiro y token público**: cifrados, `$hidden`, fuera del log y de los props. El código solo se imprime; el token solo viaja como URL armada.
3. **IDOR**: `scopeBindings` en notas y documentos (de otra OT → 404); el equipo debe ser del cliente (request y transacción); el técnico, asignable.
4. **Asignación masiva**: `status`, `outcome`, `number`, `diagnosis_fee`, campos de cierre, token y código fuera de `$fillable`.
5. **Link público**: 404 uniforme, throttle por IP, formato del token restringido en la ruta, cabeceras, sin Inertia (no hay props compartidas de una sesión abierta en ese navegador).
6. **`/ot/{number}`**: primero el permiso (403 exista o no), después 404; no revela datos.
7. **PDF y etiquetas**: escape Blade, dompdf sin remoto, PHP ni JS, archivos en disco privado con SHA-256 verificado, `X-Content-Type-Options: nosniff` y `Cache-Control: no-store`.
8. **Service worker**: no guarda nada privado; al cerrar sesión no queda contenido en caché.
9. **Concurrencia**: lock de la secuencia y de la OT; `unique(number)` de respaldo.
10. **Log**: `WorkOrder::getActivitylogOptions` con lista explícita de columnas y un test que verifica que ninguna sensible entra.
11. **Datos personales** (Ley 25.326): la contraseña se borra al cerrar la OT; conviene que las condiciones de ingreso lo digan (texto editable).

### Riesgos

- **R1. Ingresos serializados**: el PDF se genera dentro de la transacción que bloquea la secuencia (unos cientos de ms). Para un mostrador es aceptable; si molestara, el PDF pasa a generarse después del commit con reintento.
- **R2. Impresoras térmicas y de etiquetas**: márgenes y escalado varían por driver. Mitigación: HTML con `@page`, PDF como alternativa y prueba con la impresora real de cada cliente antes de producción.
- **R3. Fuga de la contraseña** por un `toArray()` o un `logOnly` mal puesto. Mitigación: `$hidden`, cast, tests de ausencia y revisión de `seguridad`.
- **R4. QR público reenviado**: muestra datos mínimos y se puede regenerar.
- **R5. PWA en local**: el service worker no corre en `http://st-pro.test`; se prueba con el build en `localhost` o activando SSL en Laragon. "Abrir la OT dentro de la app" al escanear depende del sistema: Android con la PWA instalada suele abrirla ahí; iPhone abre Safari. En los dos casos se llega a la ficha.
- **R6. Estados sin camino en la interfaz** (`in_repair`, `waiting_parts`) hasta el Paso 5: se prueban con factories; el `qa` del Paso 5 debe recorrerlos en el navegador.

---

## 11. Plan de implementación y tests

Versión al cerrar: **0.5.0**. Rama `feature/ordenes-de-trabajo`. Tests en `tests/Feature/WorkOrders/` y `tests/Unit/WorkOrders/`.

| # | Agente | Qué hace | Tests clave |
|---|---|---|---|
| 4.1 | `base-de-datos` | Migraciones de §2 (`sequences`, `work_orders`, `work_order_status_changes`, `work_order_notes`, `documents` y permisos), `config/stpro.php` (`intake_checklist_required`), modelos con casts, `$hidden`, `$fillable`, relaciones y morph map; `WorkOrderFactory` con un estado por cada estado de la OT; `DemoSeeder` con algunas OT. El `down()` se prueba con `DB_DATABASE=st_pro_test` | La migración de permisos otorga a los roles por `key` y no repone lo quitado; `down()` limpio; factory por estado |
| 4.2 | `backend` | Enums, `NextSequenceValue`, `PublicToken`, Policies, Form Requests, acciones de §6.1 (sin impresión), controladores y rutas, `lang/es/work_orders.php`, `PermissionName` con `defaultRoles()`, `openWorkOrdersCount()`, datos de las pestañas OT de cliente y equipo, `ActivityController::SUBJECT_TYPES` | Numeración correlativa, número inicial configurado y rollback sin hueco; equipo de otro cliente → 422; equipo nuevo en el ingreso; checklist obligatorio; el snapshot no cambia al editar el tipo; monto distinto sin nota → 422; matriz del enum (unitario); cada transición permitida y prohibida; 409 por estado cambiado; anular borra la contraseña; técnico no asignable → 422; notas propias y ajenas; **cada ruta sin su permiso → 403 y sin `work_orders.view` → 403**; cliente eliminado → solo lectura; listado: búsqueda por número, celular y serie, "Atrasadas", "Mis OT", pestañas |
| 4.3 | `backend` | `QrCode`, snapshot, PDF A4, etiqueta, `documents` y su descarga, regenerar comprobante y link, `/ot/{number}`, página pública mínima, Configuración → Taller y PWA (manifest, íconos, `sw.js`, `offline.html`) | Documento guardado con SHA-256 e inmutable; SHA alterado → no se sirve; PDF y etiqueta sin contraseña; código de retiro solo en la copia del cliente; QR con la URL correcta; etiqueta HTML con `@page` y PDF con el tamaño; `/ot/{n}` 302, 403 y 404; `/r/{token}` muestra solo lo permitido (aserciones de ausencia), 404 uniforme, cabeceras y throttle; regenerar invalida el anterior; manifest con nombre y color del negocio; la numeración no baja |
| 4.4 | `frontend-ux` | Pantallas y componentes de §7, menú, diálogo de impresión, `usePwaInstall`, registro del service worker, pestañas en las fichas de cliente y equipo, `settings/Workshop` | `vue-tsc`, lint, format y build. Revisión a 375 px de la ficha y su barra de acciones |
| 4.5 | `seguridad` | Revisión de §10: contraseña, token, código, IDOR, asignación masiva, link público, PDF, service worker y log | Los tests que falten de ausencia de datos sensibles y de enumeración |
| 4.6 | `qa` | Suite del módulo, suite completa una vez, `pint --test`, lint, format, `vue-tsc` y build. Smoke de navegador (lo corre el agente principal): ingreso completo con cliente y equipo nuevos, impresión A4 y etiqueta, tomar, diagnosticar, marcar lista sin reparación, QR interno y página pública | Los de los pasos anteriores |

Estimación: 3 sesiones, como dice `proyecto.md` §19.

---

## 12. Decisiones (resueltas por el usuario el 2026-12-18)

El usuario aprobó el diseño con las recomendaciones, salvo D3, que resolvió distinto.

| # | Pregunta | Resolución |
|---|---|---|
| D1 | El link público figura en el Paso 7, pero el QR del comprobante apunta a él desde el Paso 4. ¿Adelantamos una página pública mínima de solo lectura? | **Sí**: estado, equipo, fecha de ingreso y fecha tentativa, sin presupuesto. La decisión de presupuesto y la vigencia siguen en sus pasos. Si no, los comprobantes impresos llevarían un QR que da 404 |
| D2 | ¿Hacemos ahora la pestaña Configuración → Taller? | **Sí, solo con lo que usa este paso**: numeración, diagnóstico, checklist obligatorio, formato del comprobante, etiqueta, código de retiro y condiciones. Sin ella, el negocio no puede fijar el número inicial ni el monto de diagnóstico |
| D3 | Ticket térmico: ¿una sola tira o dos? | **Resuelta por el usuario: no hay ticket térmico del comprobante.** El comprobante de ingreso sale solo en A4 (ya tiene dos copias). La impresora térmica imprime **una sola etiqueta** para pegar en el equipo, con el QR interno |
| D4 | ¿Un técnico puede tomar o trabajar una OT asignada a otro técnico? | **Sí**, sin bloqueo (taller chico): no se reasigna sola y el log dice quién hizo cada cosa. Reasignar sigue pidiendo `work_orders.assign` |
| D5 | "Cobrar el diagnóstico ahora" en el ingreso necesita la tabla de cobros del Paso 6. ¿Lo dejamos para entonces? | **Sí**: en el Paso 4 se guarda el monto y el comprobante dice "Diagnóstico: $X (a abonar)". El Paso 6 agrega el cobro en el ingreso |
| D6 | ¿Se puede editar el checklist de ingreso después de imprimir el comprobante? | **Sí, mientras la OT esté abierta**, con registro en el historial; el papel firmado no cambia hasta "Regenerar". Alternativa más estricta: solo en `received` |
