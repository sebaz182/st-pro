# Presupuestos de reparación (Paso 5)

**Estado: PROPUESTA del `arquitecto`, pendiente de aprobación del usuario** (2026-12-18).

Detalla la sección 8 de `docs/proyecto.md` (y lo que tocan de §4.3, §7.2, §14 y §15) para el Paso 5. Ese documento manda; acá se concreta sobre lo que ya construyó el Paso 4 (`docs/modulos/ordenes-de-trabajo.md`) y se marca lo que quedaba abierto (sección 13, "Decisiones pendientes").

## Índice

1. Alcance del Paso 5
2. Modelo de datos
3. Relaciones Eloquent
4. Cálculo, IVA y redondeo
5. Estados del presupuesto e integración con la OT
6. Decisión del cliente desde el link público
7. Permisos
8. Actions, Form Requests, Policies, controladores y rutas
9. Pantallas
10. PDF del presupuesto
11. Seguridad y riesgos
12. Plan de implementación y tests
13. Decisiones

---

## 1. Alcance del Paso 5

Según `docs/proyecto.md` §19 (Paso 5: "Presupuestos, con PDF, IVA configurable, revisiones, ampliaciones y vencimiento") y §8.

**Entra**

- Tablas `quotes` y `quote_lines`; secuencia `quotes` en `sequences`; `DocumentKind::Quote`.
- **Armado** del presupuesto desde la OT (borrador con líneas de mano de obra, repuesto u otro), vista previa en PDF y **enviar** (congela, numera, genera el PDF A4 en `documents` y mueve la OT a `awaiting_approval`).
- **IVA configurable** (`included` o `itemized`, alícuota 10,5, 21 o 27), congelado en cada presupuesto. Cálculo en el servidor con `brick/math` (ya instalado, 0.14.8).
- **Deducción del diagnóstico** en el presupuesto inicial si `workshop.diagnosis_fee_deductible`.
- **Revisiones** (copia en borrador con `revision + 1`; al enviarla, la anterior pasa a `superseded`) y **ampliaciones** (`extension`) con la OT en `in_repair`.
- **Decisión en el mostrador** (`AcceptQuote` / `RejectQuote`, permiso `decide`, canal `counter`, `phone`, `whatsapp` o `email`), incluida la **aceptación fuera de término** de un presupuesto vencido.
- **Vencimiento** diario (`ExpireQuotes`) y marca "Presupuesto vencido" en la ficha y en el listado (filtro).
- **Decisión del cliente desde el link público** (`/r/{token}`), apagable con `workshop.public_quote_decision` (decisión pendiente **P1**: §19 la ubica en el Paso 7).
- **Configuración → Taller**: prefijo de presupuestos, diagnóstico deducible, validez, modo y alícuota de IVA, texto de precios y decisión pública.
- Ajustes a acciones del Paso 4: `WithdrawWorkOrder`, `CancelWorkOrder` y `MarkWorkOrderReady` cierran los presupuestos abiertos de la OT (5.5); `availableActions()` suma las acciones de presupuesto.
- **Pendiente del Paso 4 (R6)**: con el Paso 5 una OT llega a `in_repair` desde la interfaz, así que pausar, reanudar y marcar lista desde `in_repair` se recorren en el navegador.

**No entra** (paso donde va)

| Qué | Paso |
|---|---|
| Aviso `quote_sent` por mail con el PDF y el link, reenvío, bandeja `outbound_messages`, botón `wa.me` | 7 |
| Recordatorio y abandono de `workshop:daily` (el Paso 5 crea el comando solo con el vencimiento, decisión **P2**) | 7 |
| `WorkOrder::charges()`, saldo, cobros (incluida la seña), "Con saldo", presupuestos aceptados en el comprobante de entrega | 6 |
| `StartRepair` de garantía cubierta (única entrada a `in_repair` sin presupuesto) | 6 |
| Vigencia del link público después del cierre | 6/7 |
| Tarjeta "Presupuestos respondidos" en Inicio | 9 |
| Repuestos desde Stock en las líneas | Módulo Stock (futuro): agrega una FK nullable en `quote_lines`, sin cambiar el resto |

Mientras no esté el Paso 7, "Enviar" **emite** el presupuesto (PDF, número y estado) y el personal lo hace llegar con "Ver PDF", "Copiar link para el cliente" o impreso. El diálogo de envío lo explica.

---

## 2. Modelo de datos

Regla del Paso 4: cada migración crea solo lo que usa este paso; todo aditivo.

### 2.1 `quotes` (`HasAuditColumns`, log `workshop` con eventos explícitos, sin SoftDeletes)

| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| `id` | bigint PK | | Route key interno (rutas anidadas bajo la OT con `scopeBindings`) |
| `work_order_id` | FK `work_orders`, `restrictOnDelete` | no | Las OT solo tienen soft delete |
| `number` | int unsigned | sí | **Se asigna al enviar la revisión 1** (secuencia `quotes`); las revisiones lo copian. Null en un borrador que nunca salió. Accessor `code`: `numbering.quote_prefix` + 6 dígitos y, desde la revisión 2, `/2`, `/3` (`P-000045/2`). Decisión **P3** |
| `revision` | smallint unsigned, default 1 | no | |
| `previous_quote_id` | FK `quotes`, `restrictOnDelete` | sí | Revisión de la que sale |
| `kind` | varchar(20) | no | Enum `QuoteKind`: `initial`, `extension` |
| `status` | varchar(20), default `draft` | no | Enum `QuoteStatus`. **No fillable** |
| `vat_mode` | varchar(10) | no | Enum `VatMode`: `included`, `itemized`. Copiado de configuración al crear; editable en `draft` |
| `vat_rate` | decimal(5,2) | sí | Solo en `itemized` (10.50, 21.00, 27.00); null en `included` |
| `subtotal` | decimal(12,2), default 0 | no | Σ `line_total` |
| `vat_amount` | decimal(12,2), default 0 | no | 0 en `included` |
| `total` | decimal(12,2), default 0 | no | `subtotal + vat_amount` |
| `deduction_amount` | decimal(12,2), default 0 | no | Diagnóstico a descontar: solo `initial` y si `diagnosis_fee_deductible`; sale de `work_orders.diagnosis_fee` |
| `amount_due` | decimal(12,2), default 0 | no | `max(0, total − deduction_amount)` |
| `valid_until` | date | sí | Se fija al enviar: hoy del negocio + `quote_validity_days` (editable en el diálogo). Vale hasta el final de ese día |
| `estimated_delivery_on` | date | sí | Copiada de la OT al enviar |
| `notes_for_client` | text | sí | Máx. 2000. Va al PDF y al link público |
| `sent_at`, `sent_by` | timestamp / FK `users` `nullOnDelete` | sí | |
| `decided_at` | timestamp | sí | |
| `decided_by` | FK `users` `nullOnDelete` | sí | Null si decidió el cliente |
| `decision_channel` | varchar(20) | sí | Enum `QuoteDecisionChannel`: `counter`, `phone`, `whatsapp`, `email`, `public_link` |
| `decision_ip` | varchar(45) | sí | Solo con `public_link` (cabe IPv6) |
| `accepted_late` | boolean, default false | no | Aceptado fuera de término por el personal |
| `rejection_reason` | varchar(500) | sí | Opcional |
| `snapshot` | json | sí | Lo que se envió (4.4). Null en `draft` |
| `created_by`, `updated_by` | FK `users` `nullOnDelete` | sí | |
| `created_at`, `updated_at` | timestamps | | |

Índices: `unique(number, revision)` (MySQL admite varios null), `(work_order_id, id)`, `(status, valid_until)` (vencimiento diario) y los de las FK.

**Invariantes** (las sostienen las acciones bajo el lock de la OT, con tests):

- Como máximo **un `draft`** por OT.
- Como máximo **un presupuesto pendiente** (`sent` o `expired`) por OT, y existe si y solo si la OT está en `awaiting_approval`.
- `number` no cambia después de asignado; un presupuesto no `draft` no cambia, salvo los campos de decisión y el paso a `expired` o `superseded`.

### 2.2 `quote_lines` (sin log ni auditoría propios: son parte del presupuesto)

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigint PK | |
| `quote_id` | FK `quotes`, `cascadeOnDelete` | Solo se borra un `draft` |
| `kind` | varchar(10) | Enum `QuoteLineKind`: `labor`, `part`, `other` |
| `description` | varchar(255) | Obligatoria |
| `quantity` | decimal(10,2) | > 0, máx. 9999,99 |
| `unit_price` | decimal(12,2) | ≥ 0, máx. 99.999.999,99 |
| `line_total` | decimal(12,2) | Calculado en el servidor |
| `sort_order` | smallint unsigned | |
| `created_at`, `updated_at` | timestamps | |

Índice `(quote_id, sort_order)`. Máximo 50 líneas por presupuesto.

### 2.3 Otros cambios

- `sequences`: fila `quotes` (la crea `NextSequenceValue` la primera vez, desde 1). Sin número inicial configurable (§4.3 solo prevé el prefijo).
- `DocumentKind::Quote` (`quote`); el morph map suma `quote`; `documents` no cambia de esquema. Ruta en disco `documents/quotes/{quote_id}/{uuid}.pdf`.
- `config/stpro.php` ya tiene todas las claves (`quote_prefix`, `diagnosis_fee_deductible`, `quote_validity_days`, `vat_mode`, `vat_rate`, `prices_text`, `public_quote_decision`).
- Migración de permisos `grant_work_orders_quote_permission_to_default_roles` (sección 7).

---

## 3. Relaciones Eloquent

- `Quote`: `belongsTo workOrder()` (withTrashed), `previous()`, `sentBy()`, `decidedBy()`; `hasMany lines()` (por `sort_order`); `morphMany documents()`; `latestDocument()`. Scopes `pending()` (`sent`, `expired`) y `drafts()`. Helpers `isDraft()`, `isPending()`, `isEffectivelyExpired(today)` (`expired`, o `sent` con `valid_until` anterior a hoy del negocio) y accessor `code`.
- `QuoteLine`: `belongsTo quote()`.
- `WorkOrder`: `hasMany quotes()` (por `id`), `pendingQuote()` y `draftQuote()` (`hasOne` con scope), `acceptedQuotes()`.
- `ActivityController::SUBJECT_TYPES` suma `quote`; `WorkOrderHistoryController` suma los eventos con `subject_type = quote` de los presupuestos de la OT (igual que hoy con las notas).

---

## 4. Cálculo, IVA y redondeo

### 4.1 `App\Support\QuoteCalculator` (puro, sin base ni floats)

Portado y simplificado de SAC (`App\Support\Quotes\QuoteCalculator`): una sola alícuota por presupuesto, sin descuentos por línea ni general. Entrada y salida en strings decimales; `BigDecimal`, `RoundingMode::HalfUp`, escala 2.

1. `line_total = round(quantity × unit_price, 2)`.
2. `subtotal = Σ line_total`.
3. **`included`**: los precios son finales. `vat_amount = 0` y `total = subtotal`. El PDF y el link muestran `workshop.prices_text`. No se calcula el IVA contenido (§8).
4. **`itemized`**: los precios son netos. `vat_amount = round(subtotal × vat_rate / 100, 2)`, una sola vez sobre el subtotal (no por línea, para que el total cierre con lo que se ve) y `total = subtotal + vat_amount`.
5. `deduction_amount`: en `initial` con `diagnosis_fee_deductible`, igual a `work_orders.diagnosis_fee` (monto final, tal como se cobra); si no, 0.
6. `amount_due = max(0, total − deduction_amount)`.
7. Si `total` no entra en decimal(12,2) → 422.

Ejemplos que van como test unitario: `itemized` 21 % con 1 × 10.000,00 + 2 × 1.234,56 → subtotal 12.469,12, IVA 2.618,52 (2.618,5152 redondeado), total 15.087,64; `included` con deducción 5.000 y total 3.000 → saldo 0; 1,5 × 333,33 = 499,995 → 500,00.

### 4.2 En el navegador

El editor muestra los totales mientras se tipea con `useQuoteTotals` (mismas reglas, en centavos con `BigInt`, sin floats). Es solo una vista previa: al guardar valen los del servidor, que vuelven en los props.

### 4.3 Congelado

`vat_mode`, `vat_rate` y la deducción se copian al **crear** el borrador; modo y alícuota se pueden cambiar en el borrador; todo se recalcula en el servidor al guardar y **al enviar** (la deducción se relee de la OT). Cambiar la configuración no altera presupuestos enviados ni borradores existentes.

### 4.4 Snapshot (`BuildQuoteSnapshot`)

Se arma al enviar y es la única fuente del PDF y del link público: negocio (`BusinessDetails`, logo), OT (código y fecha de ingreso), cliente (nombre, documento, celular), equipo (tipo, marca, modelo, variante, serie o IMEI), **diagnóstico** (el de la OT al enviar), código y revisión, tipo (inicial o ampliación), fecha de emisión, líneas, montos, modo y alícuota de IVA, `prices_text` (solo en `included`), deducción con su leyenda, validez, fecha tentativa y `notes_for_client`. **Nunca** contraseña, código de retiro, token ni notas internas. Se guarda en `quotes.snapshot` y en `documents.snapshot`.

---

## 5. Estados del presupuesto e integración con la OT

### 5.1 Enum `QuoteStatus`

`draft`, `sent`, `accepted`, `rejected`, `expired`, `superseded`, con `label()`, `isPending()` (`sent`, `expired`) e `isFinal()` (`accepted`, `rejected`, `superseded`).

| Desde | Hacia | Acción | Quién |
|---|---|---|---|
| (alta) | `draft` | `CreateQuote` / `ReviseQuote` | `quote` |
| `draft` | (se borra) | `DiscardQuoteDraft` | `quote`. Borrado físico con evento `quote_discarded` en el log |
| `draft` | `sent` | `SendQuote` | `quote` |
| `sent` | `accepted` | `AcceptQuote` | `decide`, o el cliente por el link (solo dentro de la validez) |
| `expired` | `accepted` | `AcceptQuote` con `accept_late` | `decide` (nunca desde el link). `accepted_late = true` y evento `quote_accepted_late` |
| `sent`, `expired` | `rejected` | `RejectQuote` | `decide`, o el cliente por el link (solo `sent` vigente) |
| `sent` | `expired` | `ExpireQuotes` (diario) | Sistema |
| `sent`, `expired` | `superseded` | Al enviar una revisión | `quote` |

Un `rejected` **no** pasa a `superseded` cuando sale su revisión: conserva la decisión del cliente.

### 5.2 Cuándo se crea cada presupuesto

| Estado de la OT | Qué se puede crear | Tipo |
|---|---|---|
| `in_diagnosis`, sin presupuestos enviados | Presupuesto (borrador) | `initial` |
| `awaiting_approval` | Revisión del pendiente (`sent` o `expired`) | El del original |
| `ready_for_pickup` con `outcome = quote_rejected` | Revisión del último rechazado ("el cliente cambió de opinión") | `initial` |
| `in_repair` | Ampliación | `extension`, sin deducción |

`waiting_parts` no admite ampliaciones: primero se reanuda (decisión **P7**; coincide con §7.2, que solo tiene `in_repair → awaiting_approval`). En cualquier otro estado, crear, editar o enviar da 409 (pantalla vieja).

### 5.3 Transiciones de la OT (todas por `WorkOrderTransition`)

Una clase interna `SyncWorkOrderWithQuote` (como en SAC) concentra los movimientos; la llaman `SendQuote`, `AcceptQuote` y `RejectQuote` **dentro de su transacción**. Orden de locks siempre: **OT primero, después el presupuesto** (evita deadlocks entre el mostrador y el link).

| Acción | OT desde | OT hacia | Detalle |
|---|---|---|---|
| `SendQuote` (inicial) | `in_diagnosis` | `awaiting_approval` | Exige diagnóstico y fecha tentativa ≥ hoy (el diálogo de envío permite corregirla; el cambio va al log como `estimated_delivery_changed`) |
| `SendQuote` (revisión de un rechazado) | `ready_for_pickup` (`quote_rejected`) | `awaiting_approval` | Limpia `outcome` y `ready_at` |
| `SendQuote` (ampliación) | `in_repair` | `awaiting_approval` | |
| `SendQuote` (revisión del pendiente) | `awaiting_approval` | (sin cambio) | El anterior pasa a `superseded`; evento `quote_sent` |
| `AcceptQuote` | `awaiting_approval` | `in_repair` | Inicial o ampliación |
| `RejectQuote` de `initial` | `awaiting_approval` | `ready_for_pickup` (`quote_rejected`) | `ready_at = now` y dispara `WorkOrderReady`. El diagnóstico queda cobrado (lo calcula el Paso 6) |
| `RejectQuote` de `extension` | `awaiting_approval` | `in_repair` | Se sigue con lo ya aceptado |

### 5.4 Diagnóstico cobrado y deducible

- `diagnosis_fee` de la OT no se edita después del ingreso (ya es así en el Paso 4), así que la deducción es estable.
- La deducción va solo en el **inicial** y sus revisiones, nunca en ampliaciones (§8).
- El Paso 6 calcula lo que debe el cliente con la fórmula de §9, que coincide: `max(diagnóstico, Σ total aceptado)` si es deducible.

### 5.5 Efectos en acciones del Paso 4

- **`WithdrawWorkOrder`** desde `awaiting_approval`: el pendiente pasa a `rejected` (canal `counter`, `decided_by` = quien registra, motivo "Retiro sin reparar" más el motivo cargado). Si la OT ya tiene un presupuesto **aceptado** (espera una ampliación), el retiro da 422: se rechaza la ampliación (vuelve a `in_repair`) y se marca lista. Decisión **P5**.
- **`CancelWorkOrder`**, **`MarkWorkOrderReady`** y **`WithdrawWorkOrder`** borran el borrador abierto de la OT, si hay, en la misma transacción (evento `quote_discarded`).
- **`SaveDiagnosis`** sigue sin usarse en `awaiting_approval`. Con un borrador abierto en `in_diagnosis` sí: el snapshot toma el diagnóstico vigente al enviar.

### 5.6 Vencimiento

- **`ExpireQuotes`** pasa a `expired` los `sent` con `valid_until` anterior a `BusinessClock::today()`, uno por uno con lock y evento `quote_expired` (sistema). La OT sigue en `awaiting_approval`.
- **Comando `workshop:daily`** a las 00:15 en la zona del negocio, `withoutOverlapping()` y `onOneServer()`. En el Paso 5 solo vence presupuestos; el Paso 7 le suma recordatorios y abandono (decisión **P2**).
- Por si el comando no corrió, toda decisión usa `isEffectivelyExpired()`: un `sent` con la fecha pasada se trata como vencido (el link no lo deja aceptar; el mostrador pide "aceptar fuera de término").
- **"Presupuesto vencido"**: insignia en la ficha y filtro `quote_expired=1` en el listado (OT en `awaiting_approval` con el pendiente vencido, efectivo).

---

## 6. Decisión del cliente desde el link público

### 6.1 Qué muestra `/r/{token}`

`WorkOrderPublicStatus` suma una clave `quote` (lista cerrada, leída del **snapshot**, nunca de la OT viva):

- Con un pendiente: código, tipo ("Presupuesto" o "Ampliación"), fecha de emisión, líneas (descripción, cantidad, precio, importe), subtotal e IVA (en `itemized`) o el texto de precios (en `included`), total, "Menos ingreso de diagnóstico", **saldo a abonar**, validez, fecha tentativa y `notes_for_client`.
  - Vigente y `public_quote_decision` activo: formularios **Aceptar** y **Rechazar**.
  - Vigente con la decisión pública apagada: "Para aceptarlo comunicate con nosotros" y los datos de contacto del negocio.
  - Vencido: "Este presupuesto venció el dd/mm/aaaa. Comunicate con nosotros".
- Sin pendiente, si el último se decidió: "Aceptaste el presupuesto el dd/mm" o "Rechazaste…", sin montos.

**No muestra**: nombre, documento ni teléfono del cliente, serie o IMEI, diagnóstico (va en el PDF), notas internas, técnico, borradores, presupuestos `superseded`, IP ni quién registró la decisión. No ofrece descargar el PDF (lleva datos personales).

### 6.2 Rutas y controles

`POST /r/{token}/quote/{number}/accept` y `.../reject` (§14), en el grupo `web` (sesión y CSRF de invitado), fuera de `auth`, con `whereNumber('number')` y el mismo formato de token que el GET.

1. **Token**: mismo camino que `PublicStatusController::show`; inválido, OT anulada o eliminada → la misma 404 de siempre.
2. **CSRF**: `@csrf` en el formulario (Blade sin JS). Token CSRF vencido (419) → página propia que invita a recargar.
3. **Throttle** `public-quote-decision`: 5 por minuto por IP y 20 por hora por token.
4. **Confirmación sin JS**: aceptar exige marcar "Leí el presupuesto y lo acepto"; rechazar, un botón con motivo opcional (máx. 500, texto plano).
5. **Campo oculto `revision`**: si el pendiente de ese número tiene otra revisión, ya no está `sent`, venció, o la OT no está en `awaiting_approval`, no se decide nada y se vuelve a `/r/{token}` con "El presupuesto cambió, revisalo" o "venció". Un número que no es de esa OT → 404.
6. **Idempotencia**: si ya está decidido en el mismo sentido (doble clic, reenvío del formulario) → vuelve a `/r/{token}` con el mismo mensaje de éxito, sin segundo registro. En el sentido contrario → "Ya registramos tu respuesta del dd/mm". El lock de la OT serializa contra una decisión simultánea en el mostrador.
7. **Registro**: `decided_at`, `decided_by = null`, `decision_channel = public_link`, `decision_ip = $request->ip()` (con los proxies de confianza ya configurados) y evento en el log `workshop` sin causante, con la IP.
8. **POST → redirect → GET** con el mensaje en flash. Nunca se decide por GET (los previsualizadores de links de WhatsApp hacen GET).
9. **Cabeceras**: las de la página pública más `X-Frame-Options: DENY` y `Content-Security-Policy: frame-ancestors 'none'` (contra clickjacking del botón Aceptar), también en el GET.
10. `workshop.public_quote_decision` apagado → los POST devuelven 404 y los formularios no se muestran.

La lógica vive en `AcceptQuote` / `RejectQuote` con `?User $actor`, `QuoteDecisionChannel $channel` e `?string $ip`; el controlador público solo resuelve token, revisión y mensajes. Así lo reusan el bot y la API futuros.

---

## 7. Permisos

| Permiso | A | R | T | Uso |
|---|---|---|---|---|
| `work_orders.quote` (**nuevo**) | ✓ | | ✓ | Crear, editar, descartar, previsualizar, enviar y revisar presupuestos y ampliaciones |
| `work_orders.decide` (existe) | ✓ | ✓ | ✓ | Registrar aceptación (también fuera de término) o rechazo |
| `work_orders.view` (existe) | ✓ | ✓ | ✓ | Ver presupuestos y su PDF |
| `settings.workshop` (existe) | ✓ | | | Parámetros nuevos de la pestaña Taller |

- `PermissionName::WorkOrdersQuote` con `defaultRoles()` = Administrador y Técnico (§2.2), `module() = null`.
- Migración `grant_work_orders_quote_permission_to_default_roles`, igual a la del Paso 4 (lista escrita a mano, roles por `key`, corre una vez, `down()` vacío).
- `WorkOrderPolicy` suma `quote` (exige `view` y `quote`). `QuotePolicy::view` delega en `WorkOrderPolicy::view` de su OT (la usa `DocumentPolicy`). Nunca se chequean roles.

---

## 8. Actions, Form Requests, Policies, controladores y rutas

### 8.1 Actions (`app/Actions/Quotes/`)

Todas reciben `?User $actor` y datos validados; nada de `request()`, `session()` ni `Inertia::`.

| Action | Qué hace |
|---|---|
| `CreateQuote` | Lock de la OT; verifica el estado (5.2) y que no haya borrador; crea el `draft` con IVA y deducción copiados y sin líneas |
| `ReviseQuote` | Lock de la OT; desde un `sent`, `expired` o el último `rejected` (5.2) crea el borrador con `revision + 1`, mismo `number` y `kind`, `previous_quote_id` y copia de líneas, IVA y nota |
| `SaveQuoteDraft` | Lock de la OT y del presupuesto (`draft`); reemplaza líneas (borra e inserta, máx. 50), `vat_mode`, `vat_rate` y `notes_for_client`; recalcula con `QuoteCalculator` |
| `DiscardQuoteDraft` | Borra el `draft` (las líneas en cascada) y registra `quote_discarded` |
| `SendQuote` | Transacción: lock de la OT y del `draft`; al menos una línea; diagnóstico y fecha tentativa válidos; recalcula; asigna número (`NextSequenceValue('quotes')`) si es revisión 1; fija `valid_until`, `estimated_delivery_on`, `sent_*` y `snapshot`; pasa el anterior a `superseded`; `SyncWorkOrderWithQuote::afterSend`; genera el PDF (`GenerateQuoteDocument`; si falla, borra el archivo y todo vuelve atrás, número incluido). Después del commit dispara `QuoteSent` (lo escucha el Paso 7) |
| `AcceptQuote` | Lock de la OT (`awaiting_approval`) y del pendiente; si está vencido (efectivo) exige actor y `accept_late`; registra la decisión; `afterAccept`. Después del commit, `QuoteDecided` |
| `RejectQuote` | Igual, con motivo opcional; `afterReject` (inicial → lista con `quote_rejected`; ampliación → `in_repair`) |
| `ExpireQuotes` | 5.6 |
| `SyncWorkOrderWithQuote` (interna) | 5.3, sobre `WorkOrderTransition` |
| `BuildQuoteSnapshot`, `GenerateQuoteDocument`, `RenderQuotePreview` | Sección 10 |

Cambios en código existente: `WithdrawWorkOrder`, `CancelWorkOrder` y `MarkWorkOrderReady` (5.5); `FilterWorkOrders` (filtro `quote_expired`); `WorkOrder::availableActions()` (suma `create_quote`, `create_extension`, `edit_quote`, `revise_quote` y `decide_quote`); `WorkshopSettings::values()` y `Settings\UpdateWorkshopSettings` (claves nuevas); `ActivityEvent` (eventos de 11.6).

Comando `app/Console/Commands/WorkshopDaily.php` (`workshop:daily`) y su línea en `routes/console.php`.

### 8.2 Form Requests (`app/Http/Requests/Quotes/`)

- `SaveQuoteDraftRequest`: `lines` array de 1 a 50; `lines.*.kind` enum; `description` requerida, máx. 255; `quantity` decimal > 0, máx. 9999.99, hasta 2 decimales; `unit_price` decimal ≥ 0, máx. 99999999.99, hasta 2 decimales; `vat_mode` enum; `vat_rate` requerido en `itemized`, `in:10.5,21,27`; `notes_for_client` máx. 2000. Los montos llegan como string con punto decimal (regex `^\d+(\.\d{1,2})?$`), nunca como float.
- `SendQuoteRequest`: `valid_until` fecha ≥ hoy del negocio y ≤ hoy + 90; `estimated_delivery_on` fecha ≥ hoy.
- `AcceptQuoteRequest`: `channel` en `counter`, `phone`, `whatsapp`, `email` (nunca `public_link`); `accept_late` boolean.
- `RejectQuoteRequest`: `channel` igual; `reason` opcional, máx. 500.
- `PublicQuoteDecisionRequest`: `revision` entero; `confirmed` con la regla `accepted` (solo al aceptar); `reason` opcional, máx. 500.
- `UpdateWorkshopSettingsRequest` suma `quote_prefix` (máx. 10, `[A-Za-z0-9-]`), `diagnosis_fee_deductible` bool, `quote_validity_days` de 1 a 90, `vat_mode` enum, `vat_rate` `in:10.5,21,27`, `prices_text` máx. 200 y `public_quote_decision` bool.

### 8.3 Rutas (`routes/work_orders.php`, middleware `auth`, núcleo sin `module:`)

Dentro del grupo `work-orders/{workOrder}` con `scopeBindings()`: `{quote}` por `id`, resuelto desde `WorkOrder::quotes()` (de otra OT → 404). Permiso abreviado como en el Paso 4.

| Verbo | URI | Nombre | Permiso |
|---|---|---|---|
| POST | `work-orders/{workOrder}/quotes` | `work-orders.quotes.store` | `quote` (inicial o ampliación según el estado) |
| GET | `.../quotes/{quote}` | `work-orders.quotes.show` | `view` (un `draft`, con `quote`, redirige a `edit`) |
| GET | `.../quotes/{quote}/edit` | `work-orders.quotes.edit` | `quote` (solo `draft`; si no, redirige a `show`) |
| PUT | `.../quotes/{quote}` | `work-orders.quotes.update` | `quote` |
| DELETE | `.../quotes/{quote}` | `work-orders.quotes.destroy` | `quote` (solo `draft`) |
| GET | `.../quotes/{quote}/preview` | `work-orders.quotes.preview` | `quote` (PDF al vuelo con "BORRADOR"; throttle `work-order-documents`) |
| POST | `.../quotes/{quote}/send` | `work-orders.quotes.send` | `quote` |
| POST | `.../quotes/{quote}/revise` | `work-orders.quotes.revise` | `quote` |
| POST | `.../quotes/{quote}/accept` | `work-orders.quotes.accept` | `decide` |
| POST | `.../quotes/{quote}/reject` | `work-orders.quotes.reject` | `decide` |
| GET | `.../quotes/{quote}/pdf` | `work-orders.quotes.pdf` | `view` (último documento `quote`, SHA-256 verificado, `inline` o `?download=1`; throttle `work-order-documents`) |
| POST | `r/{token}/quote/{number}/accept` | `public-quote.accept` | Público, throttle `public-quote-decision` |
| POST | `r/{token}/quote/{number}/reject` | `public-quote.reject` | Público, ídem |

`GET` y `PUT settings/workshop` ya existen; suman los campos.

### 8.4 Controladores

En `app/Http/Controllers/WorkOrders/`: `WorkOrderQuoteController` (store, show, edit, update, destroy), `WorkOrderQuoteActionController` (send, revise, accept, reject), `WorkOrderQuoteDocumentController` (preview, pdf) y `PublicQuoteDecisionController` (accept, reject). Se reusa `StaleWorkOrderException`: 409 en JSON y "La OT cambió, recargá" en Inertia.

---

## 9. Pantallas (Vue; textos en `lang/es/quotes.php` y `lang/es/work_orders.php`)

### 9.1 Ficha de la OT (`work-orders/Show.vue`, móvil primero)

- **`ActionBar`** suma, según `can`:
  - `in_diagnosis` con diagnóstico: **"Presupuestar"** (principal; crea el borrador y abre el editor), o **"Seguir presupuesto"** si ya hay borrador.
  - `awaiting_approval`: **"Registrar respuesta"** (principal, `decide`) y "Nueva revisión" (`quote`).
  - `in_repair`: "Ampliación" (secundaria), junto a pausar y marcar lista, que ya existen.
  - `ready_for_pickup` con `quote_rejected`: "Nueva revisión".
- **Card "Presupuestos"** (entre Diagnóstico y Línea de tiempo): una fila por presupuesto (el más nuevo arriba, los `superseded` plegados) con código y revisión, "Ampliación", `QuoteStatusBadge`, total y saldo a abonar, validez (o "Vencido"), decisión (canal, fecha, quién o "el cliente desde el link", "fuera de término") y acciones: Ver, PDF, Copiar link para el cliente (si está pendiente), Editar o Descartar (borrador).
- Insignia **"Presupuesto vencido"** junto al estado.
- **`QuoteDecisionDialog`**: primero "Aceptó" o "Rechazó"; canal (Mostrador por defecto, Teléfono, WhatsApp, Mail); si está vencido, aviso y casilla obligatoria "Aceptar fuera de término"; motivo opcional al rechazar; muestra total y saldo para confirmar.

### 9.2 Editor (`work-orders/quotes/Edit.vue`, decisión **P4**)

Página propia bajo la OT (migas OT → Presupuesto), cómoda en el celular:

- Encabezado compacto: OT, cliente, equipo y diagnóstico (solo lectura, con "Editar diagnóstico", que vuelve a la ficha).
- **Líneas** (`QuoteLinesEditor`): en celular, una tarjeta por línea con tipo (Mano de obra, Repuesto, Otro como botones), descripción, cantidad (1 por defecto, teclado decimal), precio, importe calculado, subir, bajar y quitar; "Agregar línea" siempre a mano. En pantallas anchas, tabla.
- **IVA**: modo y alícuota precargados, con aviso si difieren de la configuración actual.
- **Nota para el cliente**.
- **Totales** fijos abajo en celular (`QuoteTotals`): subtotal, IVA, total, deducción y saldo a abonar.
- Botones: Guardar, Vista previa (PDF en pestaña nueva), **Enviar** (`SendQuoteDialog`: validez precargada, fecha tentativa editable, resumen y el aviso "El mail al cliente llega en una próxima versión: compartí el PDF o el link") y Descartar (con confirmación). Aviso de cambios sin guardar al salir; enviar guarda antes.

### 9.3 Presupuesto enviado (`work-orders/quotes/Show.vue`)

Solo lectura desde el snapshot: líneas, totales, validez, fecha tentativa, nota, estado y decisión, PDF y las acciones que correspondan (Registrar respuesta, Nueva revisión, Copiar link).

### 9.4 Listado

`work-orders/Index` suma el filtro "Presupuesto vencido" (§7.3).

### 9.5 Vista pública (`public/status.blade.php` + `public/partials/quote.blade.php`)

Blade sin JS (6.1). Formularios nativos: casilla de confirmación con `required` para aceptar y un `<details>` "Rechazar el presupuesto" con motivo opcional. Mensajes flash arriba. Vista propia para el 419.

### 9.6 Configuración → Taller (`settings/Workshop.vue`)

Bloque nuevo **"Presupuestos"**: prefijo, validez en días, modo de precios (Precios finales o IVA discriminado), alícuota (solo en IVA discriminado), texto de precios (solo en precios finales) y "El cliente puede aceptar o rechazar desde el link". "El diagnóstico se descuenta de la reparación" va en el bloque Diagnóstico. Ayuda: "Los cambios no afectan los presupuestos ya enviados".

Componentes nuevos en `resources/js/components/quotes/`: `QuoteLinesEditor`, `QuoteTotals`, `QuoteStatusBadge`, `QuoteList`, `SendQuoteDialog` y `QuoteDecisionDialog`; composable `useQuoteTotals`. Reusan `FormDialog`, `ConfirmDialog` y `ActionBar`.

---

## 10. PDF del presupuesto

- `resources/views/documents/quote.blade.php` con `PdfRenderer` (dompdf sin remoto, PHP ni JS, `chroot`, logo y QR como data URI, escape `{{ }}`), A4, reusando los parciales de encabezado del comprobante de ingreso.
- **Contenido (§15)**: negocio; "Presupuesto P-000045/2" (o "Ampliación"); fecha; OT; cliente (nombre, documento, celular); equipo con serie o IMEI; diagnóstico; tabla de líneas (descripción, cantidad, precio unitario, importe); subtotal, IVA x % y total (en `itemized`) o total con `prices_text` (en `included`); "Menos ingreso de diagnóstico"; **saldo a abonar**; "Válido hasta"; fecha tentativa de entrega; nota para el cliente; QR al link público con "Escaneá para ver este presupuesto" (y "y responderlo" si `public_quote_decision`); firma "Acepto el presupuesto" para la aceptación en papel.
- **`GenerateQuoteDocument`**: igual a `GenerateIntakeReceipt` (archivo nuevo en el disco privado, SHA-256, `snapshot`, borra el archivo si falla). Se genera **una sola vez, al enviar**; no hay "Regenerar" porque el presupuesto es inmutable. Conviene extraer de `GenerateIntakeReceipt` un helper común `StoreDocument` (guardar, hashear y crear la fila) para no duplicarlo.
- **Vista previa** del borrador: la misma plantilla con marca de agua "BORRADOR, sin validez", sin número ("Presupuesto en preparación") y sin QR; al vuelo, sin guardar.

---

## 11. Seguridad y riesgos

1. **Montos**: siempre recalculados en el servidor; los totales que mande el navegador se ignoran. `status`, `number`, `revision`, montos, `snapshot` y los campos de envío y decisión quedan fuera de `$fillable`.
2. **IDOR**: `{quote}` por `scopeBindings` desde `WorkOrder::quotes()`; el documento se busca desde el presupuesto. En el link, el número se busca solo entre los presupuestos de la OT del token.
3. **Link público**: 404 uniforme, POST con CSRF y throttle doble, nunca decide por GET, revisión obligatoria (no se acepta un presupuesto distinto del que se vio), solo `sent` vigente, idempotente, anti-clickjacking, sin datos personales ni diagnóstico, motivo escapado y con largo máximo.
4. **Concurrencia**: lock OT → presupuesto en todas las acciones; invariantes de 2.1; doble clic en el mostrador → 409.
5. **Inmutabilidad**: un presupuesto no `draft` no se edita (test por cada ruta de edición); el PDF es un `document` inmutable con SHA-256.
6. **Log** (`workshop`): eventos `quote_created`, `quote_sent`, `quote_accepted`, `quote_accepted_late`, `quote_rejected`, `quote_expired`, `quote_superseded` y `quote_discarded`, con código, montos y canal; la IP solo en las decisiones públicas; nunca el token. Los guardados de borrador no llenan el log (solo crear, descartar y enviar).
7. **Datos personales**: `decision_ip` es un dato personal; se guarda solo con `public_link`, como constancia de la aceptación.

**Riesgos**

- **R1. Aceptación por un tercero** que tenga el comprobante o un link reenviado: queda la IP; la ficha dice "Aceptado por el cliente desde el link" antes de reparar y el personal puede llamar. Mitigación posible más adelante: pedir los últimos 3 dígitos del celular del cliente antes de aceptar (ver **P1**).
- **R2. Sin mail hasta el Paso 7**: el cliente se entera por teléfono, papel o el link copiado. El diálogo de envío lo explica.
- **R3. Scheduler detenido**: cubierto por `isEffectivelyExpired()` en cada decisión.
- **R4. Redondeo navegador/servidor**: la vista previa usa centavos con `BigInt`; vale lo del servidor.
- **R5. El cliente se arrepiente después de aceptar** y antes de la reparación: v1 no tiene "deshacer aceptación"; se resuelve marcando lista como `not_repairable` con motivo. Se evalúa con el uso.

---

## 12. Plan de implementación y tests

Versión al cerrar: **0.6.0**. Rama `feature/presupuestos`. Tests en `tests/Feature/Quotes/` y `tests/Unit/Quotes/`. §19 lista "backend → frontend-ux → qa"; como hay tablas nuevas y un link público que decide, se suman `base-de-datos` y `seguridad`.

| # | Agente | Qué hace | Tests clave |
|---|---|---|---|
| 5.1 | `base-de-datos` | Migraciones `quotes`, `quote_lines` y permiso; modelos `Quote` y `QuoteLine` (decimales como string, `$fillable` mínimo, relaciones y scopes), morph map, `QuoteFactory` con un estado por estado y tipo; `DemoSeeder` con un presupuesto enviado y uno aceptado. `down()` probado con `DB_DATABASE=st_pro_test` | La migración de permisos otorga por `key` y no repone lo quitado; `unique(number, revision)`; factories |
| 5.2 | `backend` | Enums, `QuoteCalculator`, actions de 8.1 (sin PDF), Form Requests, `QuotePolicy` y `WorkOrderPolicy::quote`, controladores y rutas internas, `availableActions`, cambios en retiro, anulación y marcar lista, `FilterWorkOrders`, `ExpireQuotes` y `workshop:daily`, `lang/es/quotes.php`, `PermissionName` | Unitarios del calculador (ejemplos de 4.1, los dos modos, deducción mayor al total, límites); matriz de `QuoteStatus`; crear solo en los estados de 5.2; un solo borrador y un solo pendiente; editar un no `draft` → 409; enviar sin diagnóstico o con fecha pasada → 422; número asignado al enviar, revisiones con el mismo número, sin huecos al descartar; revisión → anterior `superseded` y un `rejected` sigue `rejected`; aceptar → `in_repair`; rechazar inicial → `ready_for_pickup` con `quote_rejected`; rechazar ampliación → `in_repair`; revisión desde `quote_rejected` limpia `outcome`; vencido exige `accept_late` y queda en el log; `ExpireQuotes` y vencimiento efectivo sin comando; retiro con pendiente lo rechaza y con aceptado → 422; anular y marcar lista borran el borrador; cambiar la configuración no altera los enviados; 409 por estado cambiado; **cada ruta sin su permiso → 403 y sin `work_orders.view` → 403**; presupuesto de otra OT → 404 |
| 5.3 | `backend` | Snapshot, PDF y vista previa, helper `StoreDocument`, descarga, link público (presentador, Blade, POST, throttle, cabeceras) y Configuración → Taller | PDF guardado con SHA-256 una sola vez, sin contraseña ni código de retiro; vista previa con "BORRADOR" y sin guardar; SHA alterado → no se sirve; `/r/{token}` muestra el pendiente desde el snapshot y nada de lo prohibido (aserciones de ausencia); aceptar y rechazar públicos con canal, IP y `decided_by` null; revisión vieja, vencido, ya decidido o decisión pública apagada → sin cambios; idempotencia; sin CSRF → 419; throttle; token inválido → la misma 404; `X-Frame-Options`; parámetros nuevos validados y guardados |
| 5.4 | `frontend-ux` | Pantallas y componentes de la sección 9, `useQuoteTotals`, card en la ficha, diálogos, filtro del listado y bloque de Configuración | `vue-tsc`, lint, format y build; revisión a 375 px del editor y de la ficha con la barra de acciones |
| 5.5 | `seguridad` | Revisión de la sección 11, foco en el link público y la inmutabilidad | Los tests que falten (asignación masiva de montos, manipulación de `revision`, decisiones cruzadas mostrador/link) |
| 5.6 | `qa` | Suite del módulo, suite completa una vez, `pint --test`, lint, format, `vue-tsc` y build; CHANGELOG y versión 0.6.0 | Smoke de abajo |

**Smoke de navegador** (lo corre el agente principal con `qa@local.test`):

1. OT en `received`: tomar y diagnosticar con fecha tentativa.
2. Presupuestar: tres líneas (mano de obra, repuesto con cantidad 2, otro), cambiar a IVA discriminado 21 %, guardar, vista previa, enviar; ver el PDF y copiar el link.
3. Abrir el link público en una ventana privada: ver el presupuesto y aceptarlo con la casilla; reenviar el formulario (idempotente).
4. En la ficha: OT en `in_repair` con "aceptado por el cliente desde el link". **Pausar** con motivo, **reanudar**, crear una **ampliación**, enviarla y **rechazarla en el mostrador** → vuelve a `in_repair`.
5. **Marcar lista** como `repaired` desde `in_repair` (pendiente del Paso 4).
6. Otra OT: rechazar el presupuesto en el mostrador → lista con `quote_rejected` → "Nueva revisión" → enviar → aceptar en el mostrador por teléfono.
7. Un presupuesto vencido (preparado con factory en el seeder de demo): aceptarlo fuera de término.
8. Configuración → Taller: cambiar el modo y la validez; el presupuesto ya enviado no cambia.
9. Capturas: editor a 375 px, ficha con la card de presupuestos y página pública con el presupuesto.

Estimación: 1,5 a 2 sesiones (§19 dice 1,5; adelantar la decisión pública suma un poco).

---

## 13. Decisiones (resueltas por el usuario el 2026-12-18)

El usuario aprobó el diseño con todas las recomendaciones.

| # | Pregunta | Resolución |
|---|---|---|
| P1 | §19 deja la decisión desde el link público para el Paso 7, pero la página ya existe (D1) y el cliente debe poder aceptar también desde el link. ¿La adelantamos al Paso 5? | **Sí**, con todo lo de la sección 6. Hasta que el Paso 7 mande el mail, el personal comparte el link copiándolo. Sin verificación extra del celular en v1 (queda la IP; se evalúa después) |
| P2 | El vencimiento necesita una tarea diaria y `workshop:daily` es del Paso 7. | **Crear `workshop:daily` en el Paso 5 solo con el vencimiento**; el Paso 7 le agrega recordatorios y abandono. Además, cada decisión revisa la fecha por si el comando no corrió |
| P3 | Numeración: §8 dice `number` único. ¿Cada revisión lleva número propio o comparte el del original? | **Comparte el número con sufijo de revisión** (`P-000045/2`), con `unique(number, revision)`; el número se asigna **al enviar**, así descartar borradores no deja huecos |
| P4 | ¿El armado del presupuesto va en un diálogo dentro de la ficha o en una página propia? | **Página propia**, a la que se entra desde la ficha: con varias líneas, un diálogo en el celular queda incómodo. La ficha muestra la lista, la decisión y las acciones |
| P5 | Retiro sin reparar con un presupuesto pendiente. | **El pendiente queda `rejected`** con motivo "Retiro sin reparar". Si ya hay un presupuesto aceptado (se espera una ampliación), el retiro no se permite: se rechaza la ampliación y se marca lista |
| P6 | ¿Se permite un presupuesto con total 0 (arreglo sin cargo, pregunta 4 de §20)? | **Sí**, con al menos una línea (precio 0 permitido): deja constancia del trabajo sin cargo, como pide la pregunta 4 |
| P7 | ¿Ampliaciones con la OT en `waiting_parts`? | **No**: primero se reanuda, como dice §7.2 (solo `in_repair → awaiting_approval`) |
