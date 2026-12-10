# BASE DE DATOS — ISPWatch

> Diccionario de datos, diagrama entidad-relación y explicación funcional.
> **El contenido de este documento fue extraído por introspección directa del esquema real**
> (`information_schema`, `pg_indexes`, `pg_constraint`) del esquema `public` en Supabase,
> no de las migraciones. Donde el esquema real y las migraciones difieren, manda el esquema real
> y se indica la diferencia.

**Última actualización:** 2026-11-26 (backfills `view_own_inventory` y `ticket_charge`; `role.code` ya no autoriza; `inventory_movements.type = 'ajuste'`) · Motor: PostgreSQL (Supabase) + PostGIS

---

## Índice

1. [Convenciones y arquitectura de datos](#1-convenciones-y-arquitectura-de-datos)
2. [Inventario de tablas](#2-inventario-de-tablas)
3. [Diagrama entidad-relación](#3-diagrama-entidad-relación)
4. [Diccionario de datos](#4-diccionario-de-datos)
5. [Llaves foráneas completas](#5-llaves-foráneas-completas)
6. [Índices](#6-índices)
7. [Restricciones CHECK](#7-restricciones-check)
8. [Deuda técnica del esquema](#8-deuda-técnica-del-esquema)

---

## 1. Convenciones y arquitectura de datos

### Separación dev / producción por esquema

La misma base de datos Supabase aloja **dos esquemas**:

| Esquema | Uso | Variable |
|---|---|---|
| `public` | **Producción** | `DB_SCHEMA=public` |
| `ispwatch_dev` | Desarrollo | `DB_SCHEMA=ispwatch_dev` |

Desde local las migraciones se aplican **sólo en `ispwatch_dev`** (`php artisan migrate` con
`DB_SCHEMA=ispwatch_dev`); `public` las recibe en el despliegue, con el job `migrate` de App
Platform (`php artisan migrate --force`). `migrate:both` aplica en ambos esquemas y por eso se
niega a correr contra Supabase (MANUAL_DESARROLLADOR § 5). PostGIS vive en `public`, lo que
obliga a un *fallback* en el `search_path` para el esquema de desarrollo.

**`DB_SCHEMA` no tiene valor por defecto** desde el 2026-09-21 (KAN-95 · P-39). Antes
`config/database.php` resolvía a `public` cuando la variable faltaba, de modo que el olvido de
una línea en el `.env` apuntaba la terminal de desarrollo a **producción**; el 2026-08-21 una
migración sin revisar entró por ahí. Ahora, fuera de producción, la aplicación no arranca sin
esa variable y lo dice. Además, `App\Support\ProductionDatabaseGuard` frena todo comando de
consola cuya conexión resuelta apunte al esquema `public` de Supabase mientras `APP_ENV` no sea
`production`: con terminal pide teclear el nombre del esquema, sin terminal se detiene. La
escotilla, para scripts que sepan lo que hacen, es `ISPWATCH_ALLOW_PRODUCTION_DB=true`.

### Convenciones de nombres

- Tablas del dominio original **en singular** (`router`, `sectorial`, `role`, `billing`,
  `customer_profile`, `service_plan`, `support_ticket`, `inventory_*`, `type_billing`).
- Tablas añadidas después **en plural** (`invoices`, `payments`, `expenses`, `prospects`,
  `customer_installations`, `document_templates`, `traffic_samples`…).
- Esta inconsistencia es histórica y está consolidada; los modelos la resuelven con `$table`.

### Multi-tenancy

Casi toda tabla de negocio lleva `tenant_id`. El aislamiento **no** se apoya en la base de
datos sino en el trait `BelongsToTenant` (global scope de Eloquent). En `public` está
además activado **RLS** para bloquear el acceso del rol `anon` de Supabase.

### Identidad del cliente

Un cliente es **dos filas**: `users` (identidad y acceso) + `customer_profile` (datos del
servicio). `customer_profile.user_id` es a la vez PK y FK — relación 1:1 estricta.

### Los dos correos del usuario

| Columna | Significado |
|---|---|
| `users.email` | Correo **personal / de contacto** del cliente. Único. |
| `users.email_tenant` | Correo de **acceso (login)**. Autogenerado como `nombre.apellido@dominio-del-tenant` si no se indica. |

`User::sanitizeEmail()` normaliza a ASCII: `José Muñoz` → `jose.munoz@...`.
Las columnas de **nombre sí conservan** tildes y ñ.

---

## 2. Inventario de tablas

Volumetría medida en producción con **`COUNT(*)` real** (2026-07-30).

> ⚠️ Una versión anterior de este documento usaba `pg_stat_user_tables.n_live_tup`, que es
> una **estimación** actualizada por `autovacuum`/`ANALYZE`: en tablas pequeñas o nunca
> analizadas informa `0` aunque tengan filas. Eso llevó a dar por muertas a `cut_type`,
> `type_billing` y `script_version`, que sí tienen datos. Para decidir si una tabla está en
> uso, cuenta de verdad.

### Núcleo de identidad y tenant

| Tabla | Filas | Función |
|---|---:|---|
| `tenant` | 5 | Empresa/ISP. Identidad fiscal colombiana, marca, numeración de facturas |
| `users` | 1 003 | Identidad y acceso (clientes, staff, técnicos, admins) |
| `role` | 30 | Roles con permisos en JSON; `tenant_id NULL` = rol global |
| `customer_profile` | 988 | Perfil de servicio del cliente (1:1 con `users`) |
| `staff_profile` | 0 | Perfil de personal interno (1:1 con `users`) |

### Servicio y red

| Tabla | Filas | Función |
|---|---:|---|
| `service_plan` | 55 | Planes de internet (velocidad, precio, parámetros por tecnología) |
| `type_plans` | 4 | Catálogo de tipos de plan (Queue/PPPoE/Hotspot/PCQ) |
| `user_services` | 987 | **Contrato de servicio**: qué plan tiene cada cliente y en qué estado |
| `router` | 6 | RouterBoards MikroTik: credenciales, método de control, VPN |
| `sectorial` | 150 | Elementos de red: sectoriales, nodos, switches, OLT, splitter, NAP, mufa |
| `sectorial_history` | 157 | Bitácora de cambios sobre un elemento |
| `sectorial_note` / `sectorial_photo` | 0 / 0 | Notas y fotos del elemento |
| ~~`ip_range` / `router_ip_range` / `ip_assignment`~~ | 0 | **Eliminadas** por la migración `2026_07_31_000005` (0 filas, sin referencias) |
| `traffic_samples` | 1 252 | Muestras de contadores WAN cada 5 min |
| `traffic_daily` | 57 | Agregado diario de tráfico |
| `router_outage_events` | 0 | Falla masiva (append-only), consumido por Converza |
| `script_version` | 2 | Catálogo de versiones de script |
| `partner_events` | — | Cambios comerciales (append-only) para integradores externos. `seq` (nullable, único) es el cursor y la revisión que se publican; lo asigna `PartnerEventSequencer` después del commit. El `id` es interno y no sale de la API (desde 2026-09-30, migración `2026_09_30_120000`) |
> **No hay tablas `radius_*`, y es a propósito.** Cuando un router tiene
> `radius = true`, las sesiones, la contabilidad y las órdenes de desconexión viven
> en el sistema AAA externo, no aquí. Una versión anterior de este trabajo las
> creaba (ISPWatch como cerebro del RADIUS); ese diseño quedó archivado en la rama
> `spike/radius-rlm-rest` por poner a ISPWatch en el camino crítico de cada
> autenticación. Ver [`RADIUS_FREERADIUS.md`](RADIUS_FREERADIUS.md).

### Facturación

| Tabla | Filas | Función |
|---|---:|---|
| `billing` | 11 | **Configuración de facturación por router** (días, horas, modo, políticas) |
| `type_billing` | 3 | Catálogo de tipos de facturación |
| `cut_type` | 3 | Catálogo: `Corte Automático`, `Corte Manual`, `Sin Corte` |
| `invoices` | 1 168 | Facturas |
| `invoice_items` | 1 166 | Ítems de factura |
| `invoice_types` | 4 + propios | **Catálogo de tipos de factura** (4 del sistema + los del tenant) |
| `invoice_carryovers` | 0 | **Arrastre de saldo** por abono parcial (factura vieja → factura nueva) y **cuotas** de un acuerdo de pago de instalación (`installment_number`) |
| `customer_credits` | 0 | **Libro del saldo a favor** (espejo positivo del anterior). La verdad del saldo; `customer_profile.credit_balance` es su caché |
| `payments` | 1 086 | Pagos recibidos |
| `payment_allocations` | 1 061 | Asignación pago → factura (N:M con importe) |
| `payment_methods` | 16 | Formas de pago por tenant |
| `additional_services` | 0 | **Catálogo de servicios adicionales** reutilizables (alquiler de router, soporte…) |
| `customer_additional_services` | 0 | **Asignación** servicio adicional → cliente (desde cuándo, a qué precio) |
| `billing_action_logs` | 0 | Failover de generación + lápidas `suppressed` |
| `suspension_action_logs` | 31 | Failover de cortes/reconexiones |
| `expenses` / `expense_categories` | 4 / 15 | Gastos operativos |

### Comercial y operación

| Tabla | Filas | Función |
|---|---:|---|
| `prospects` | 9 | Clientes potenciales antes de convertirse en cliente |
| `customer_installations` | 7 | Órdenes de instalación con acta firmada y cobro |
| `customer_documents` | 14 | Documentos en S3 (cédula, contrato, acta) |
| `contract_signature_links` | 19 | Enlaces de firma remota del contrato (token hasheado) |
| `document_templates` | 0 | Plantillas HTML de factura/contrato/acta por tenant |
| `support_ticket` | 6 | Tickets de soporte |
| `support_ticket_message` / `_attachment` | 0 / 0 | Conversación y adjuntos |
| `ticket_status` / `_priority` / `_category` | 4 / 4 / 4 | **Catálogos versionados** que sustituyen a los enums del ticket (Fase 1 R1) |
| `ticket_symptom` / `_cause` / `_solution` / `_result` | 16 / 7 / 20 / 15 | Vocabulario de diagnóstico del **Anexo A** del cliente. Las 48 subcausas no tienen código y viajan como texto en `description` (D-06) |
| `ticket_catalog_version` | 7 | Versión de cada catálogo, para que un integrador sepa si su copia sigue vigente |
| `ticket_subjects` | 0 | **Asuntos frecuentes** del ticket, propios de cada ISP. Alimentan el desplegable de Asunto y el filtro del listado (§ 4.15b) |
| `inventory_stock` / `_device` / `_provider` / `_branch` | 0 / 0 / 2 / 0 | Inventario de equipos |
| `help_categories` / `help_articles` | 9 / 30 | Centro de ayuda embebido |
| `bulk_provision_runs` | 50 | Progreso de aprovisionamiento masivo asíncrono |
| `audit_logs` | 28 | **Bitácora de lo que mueve plata.** Alimentada por `MoneyAuditObserver`; lleva `tenant_id` y `source` (`web`/`api`/`console`/`import`/`scheduler`) |
| ~~`activity_log`~~ | 0 | **Eliminada** por la migración `2026_07_31_000005` |

### Infraestructura Laravel

`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`,
`password_reset_tokens`, `personal_access_tokens`, `migrations`.

### API pública de solo lectura (2026-08-07)

| Tabla | Filas | Función |
|---|---:|---|
| `api_clients` | 0 | Consumidor externo de la API. **No es un usuario**: sin contraseña, sin rol, sin login |
| `api_key_request_logs` | 0 | Bitácora append-only: una fila por petición atendida o rechazada |

**`api_clients`**

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigserial | PK |
| `tenant_id` | bigint | FK → `tenant` (`CASCADE`). **La frontera de datos de todas sus llaves** |
| `name` | varchar | Nombre del integrador |
| `contact_email` | varchar? | A quién avisar si hay que revocar |
| `description` | text? | |
| `is_active` | boolean | Interruptor de emergencia: apaga **todas** sus llaves de golpe |
| `created_by` | bigint? | FK → `users` (`SET NULL`). Admin del tenant operador que lo dio de alta |

**Columnas añadidas a `personal_access_tokens`** (todas nullable, no afectan a otros tokens):

| Columna | Tipo | Notas |
|---|---|---|
| `allowed_ips` | json? | Allowlist de IPs/CIDR. **Obligatoria a nivel de aplicación**, no de esquema: `EnsureApiKeyRequest` rechaza la llave si viene vacía |
| `revoked_at` | timestamp? | Revocación manual, distinta de la caducidad |
| `last_used_ip` | varchar(45)? | Detectar uso desde un origen inesperado aun dentro de la allowlist |
| `created_by` | bigint? | Quién emitió la llave |
| `expiry_notified_at` | timestamp? | Cuándo `api-keys:expiring` avisó que vence. Un aviso por llave (KAN-43, migración `2026_10_05_110000`) |

**`api_key_request_logs`**: `api_client_id`, `token_id`, `tenant_id` (los tres nullable —
un token inexistente no resuelve cliente y ese intento es justo el que interesa auditar),
`method`, `path`, `ip`, `status_code`, `duration_ms`, `denied_reason`, `created_at`.
Sin `updated_at`. Índices en `(api_client_id, created_at)` y `created_at`. La purga la
hace `api-keys:prune-logs` (90 días por defecto).

### PostGIS

`spatial_ref_sys` (tabla) y las vistas `geometry_columns` / `geography_columns`.
Usadas por el tipo geográfico de `sectorial.coordinates`.

---

## 3. Diagrama entidad-relación

### 3.1 Núcleo: cliente, servicio y red

```mermaid
erDiagram
    tenant ||--o{ users : "tiene"
    tenant ||--o{ role : "define"
    tenant ||--o{ router : "posee"
    tenant ||--o{ service_plan : "ofrece"
    tenant ||--o{ sectorial : "opera"

    role ||--o{ users : "asigna permisos"

    users ||--o| customer_profile : "1:1 perfil cliente"
    users ||--o| staff_profile : "1:1 perfil staff"
    users ||--o{ user_services : "contrata"

    service_plan ||--o{ user_services : "es contratado en"

    router ||--o{ customer_profile : "conecta"
    sectorial ||--o{ customer_profile : "sirve"
    sectorial ||--o{ sectorial : "parent_id (árbol FTTH)"
    sectorial ||--o{ customer_profile : "olt_id"

    router }o--o| billing : "billing_router_id"
    router }o--o| cut_type : "cut_type_id"

    users {
        bigint id PK
        varchar email UK "personal"
        varchar email_tenant "login"
        bigint role_id FK
        bigint tenant_id FK
        boolean status
        boolean is_superadmin
        json permissions
    }
    customer_profile {
        bigint user_id PK_FK
        varchar ip_user
        bigint service_id FK
        bigint router_id FK
        bigint sectorial_id FK
        bigint olt_id FK
        boolean status "true=activo"
        varchar service_status
        boolean is_fiber
        boolean exclude_from_billing
        boolean notify_invoice
        varchar first_invoice_mode
        numeric credit_balance
        date installation_date
    }
    router {
        bigint id PK
        varchar name
        varchar ip "overlay; fija en WireGuard, deriva en L2TP"
        varchar vpn_transport "wireguard | l2tp"
        varchar wg_address
        integer puerto_ssh
        boolean simple_queue
        boolean control_pcq
        boolean hotspot
        boolean pppoe
        boolean dhcp_leases
        boolean falla_general
        bigint billing_router_id FK
    }
```

### 3.2 Facturación

```mermaid
erDiagram
    billing ||--o{ router : "configura"
    users ||--o{ invoices : "customer_id"
    users ||--o{ payments : "customer_id"
    invoices ||--o{ invoice_items : "detalla"
    invoices ||--o{ payment_allocations : "recibe"
    payments ||--o{ payment_allocations : "se reparte en"
    support_ticket ||--o{ invoices : "ticket_id (cargo)"
    customer_installations ||--o| invoices : "installation_id"
    service_plan ||--o{ invoices : "service_id"
    tenant ||--o{ invoices : ""
    tenant ||--o{ payment_methods : ""
    payment_methods ||--o{ payments : "payment_method_id (KAN-109)"
    customer_installations ||--o| payments : "installation_id (KAN-124)"
    tenant ||--o{ invoice_types : "NULL = del sistema"
    invoices ||--o{ billing_action_logs : "invoice_id"
    invoices ||--o{ invoice_carryovers : "from_invoice_id (dejó saldo)"
    invoices ||--o{ invoice_carryovers : "to_invoice_id (lo cobra)"
    payments ||--o{ invoice_carryovers : "payment_id (abono parcial)"

    billing {
        bigint id PK
        date create_invoice "día de emisión"
        time create_invoice_time
        date payment_day "día de vencimiento"
        date payment_reminder
        time payment_reminder_time
        date cut_day
        time cut_time
        integer overdue_invoices "facturas para cortar"
        smallint stop_invoicing_extra "margen del tope de facturación"
        varchar billing_mode "anticipado|vencido"
        varchar first_invoice_policy "none|prorated|full"
        varchar notification_type "email|whatsapp|both|none"
    }
    invoices {
        bigint id PK
        varchar number "por tenant"
        varchar invoice_type "slug de invoice_types"
        date period_start
        date period_end
        date due_date
        numeric total
        numeric balance_due
        numeric carried_in "saldo viejo que cobra"
        numeric carried_out "saldo que trasladó"
        varchar status "draft|issued|paid|partial|void|overdue|cancelled"
        timestamp last_reminder_sent
    }
    payment_allocations {
        bigint payment_id FK
        bigint invoice_id FK
        numeric amount
    }
    invoice_types {
        bigint id PK
        bigint tenant_id FK "NULL = del sistema"
        varchar slug "UK con tenant_id"
        varchar name
        varchar color
        boolean is_system
        boolean is_active
    }
    invoice_carryovers {
        bigint id PK
        bigint from_invoice_id FK
        bigint to_invoice_id FK "NULL mientras pending"
        bigint payment_id FK "NULL en las cuotas"
        numeric amount
        varchar status "pending|applied"
        smallint installment_number "cuota k (NULL = abono parcial)"
        smallint installment_count "de N"
    }
    customer_credits {
        bigint id PK
        bigint customer_id FK
        varchar type "earned|applied|adjusted|reversed"
        bigint from_payment_id FK "pago que dejó el excedente"
        bigint to_invoice_id FK "factura que lo consumió"
        numeric amount "+ suma, - consume"
        numeric balance_after "saldo tras el movimiento"
        numeric consumed "cuánto del earned ya se gastó"
        varchar source "web|api|console|import|scheduler"
    }
```

**Invariante de `customer_credits`:**
`SUM(amount)` de un cliente **debe** ser igual a `customer_profile.credit_balance`. Si no lo es,
hay un bug: el extracto del cliente lo delata en pantalla y `audit:backfill-money` lo reporta.

`consumed` existe para poder anular un pago sin destruir saldo ajeno. Al revertir un pago solo se
devuelve la parte de sus `earned` que ninguna factura consumió todavía; lo ya gastado se queda
donde está —misma doctrina que `invoice_carryovers`— porque devolverlo cobraría dos veces.

### 3.3 Comercial, soporte e inventario

```mermaid
erDiagram
    prospects ||--o{ customer_installations : "prospect_id"
    prospects }o--o| users : "converted_user_id"
    users ||--o{ customer_installations : "customer_id"
    customer_installations ||--o{ customer_documents : "installation_id"
    users ||--o{ customer_documents : "customer_id"

    users ||--o{ support_ticket : "user_id (cliente)"
    users ||--o{ support_ticket : "staff_id (asignado)"
    sectorial ||--o{ support_ticket : "sectorial_id"
    support_ticket ||--o{ support_ticket : "parent_ticket_id / duplicate_of_id"
    support_ticket ||--o{ support_ticket_message : ""
    support_ticket ||--o{ support_ticket_attachment : ""

    inventory_stock ||--o{ inventory_device : "modelo"
    inventory_provider ||--o{ inventory_device : "proveedor"
    inventory_branch ||--o{ inventory_device : "sucursal"
    users ||--o{ inventory_device : "custodio / cliente"
    inventory_stock ||--o{ inventory_balances : "saldo por custodio"
    inventory_stock ||--o{ inventory_movements : "kardex"
    inventory_device ||--o{ inventory_movements : "kardex"
    customer_installations ||--o{ installation_equipment : "equipos usados"
    customer_installations ||--o{ installation_planned_items : "plan previsto"
    inventory_stock ||--o{ installation_planned_items : "producto planificado"
    inventory_device ||--o{ installation_equipment : "instalado en"
    support_ticket ||--o{ ticket_equipment : "equipos de la visita"
    inventory_device ||--o{ ticket_equipment : "entregado / retirado"
    support_ticket ||--o{ inventory_movements : "kardex"

    inventory_movements ||--o| expenses : "gasto automático"
    expense_categories ||--o{ expenses : ""
    users ||--o{ expenses : "beneficiario / creador"
```

---

## 4. Diccionario de datos

Leyenda: **PK** clave primaria · **FK** clave foránea · **UK** único · `NN` no nulo.

### 4.1 `tenant` — Empresa / ISP

Cada fila es un ISP cliente de la plataforma. Contiene la identidad fiscal colombiana
usada en los documentos, la marca y el contador de numeración de facturas.

| Columna | Tipo | Nulo | Default | Descripción |
|---|---|---|---|---|
| `id` | bigint | NN | serial | **PK** |
| `uuid` | uuid | NN | — | **UK**. Identificador público, generado en `Tenant::booted()` |
| `name` | varchar(255) | NN | — | Nombre visible |
| `domain` | varchar(255) | NN | — | Slug; base del `email_tenant` de los usuarios |
| `status` | varchar(255) | NN | `trial` | Estado comercial de la cuenta |
| `max_customers` | integer | NN | `30` | Límite de clientes; se valida al crear cliente |
| `next_invoice_number` | integer | NN | `1` | Contador secuencial de facturación |
| `contract_prefix` | varchar(20) | | | Prefijo del consecutivo de contratos (`CTR` si está vacío) |
| `next_contract_number` | integer | NN | `1` | Contador secuencial de contratos firmados |
| `inventory_entry_creates_expense` | boolean | NN | `false` | Si la entrada de inventario genera un gasto automático. **Nace apagado a propósito**: el ISP que ya registra la factura del proveedor contaría la compra dos veces |
| `inventory_expense_category_id` | bigint | | | Categoría en la que caen esos gastos. FK a `expense_categories`, `nullOnDelete` |
| `ticket_workflow_mode` | varchar(10) | NN | `formal` | Flujo de los tickets: `formal` (Solicitud Maestra: 9 estados del recorrido, causa/acción/resultado y medición final para cerrar) o `simple` (Abierto → En proceso → En espera → Cerrado; para cerrar basta `solution`). **Nace `formal` para todos**: desplegar no cambia nada; lo enciende cada ISP en *Configuración → Sistema*. Lo leen `TicketWorkflow::modoDelTenant()`; un valor desconocido cuenta como `formal`. Migración `2026_11_25_000001` (bitácora § 133) |
| `logo` | varchar(255) | | | Ruta del logo |
| `brand_color` | varchar(7) | | | Color de marca en HEX |
| `document_footer_text` | text | | | Pie de página de los documentos |
| `legal_name` | varchar(255) | | | Razón social |
| `trade_name` | varchar(255) | | | Nombre comercial |
| `nit` | varchar(50) | | | NIT |
| `nit_verification_digit` | varchar(5) | | | Dígito de verificación |
| `tax_regime` | varchar(100) | | | Régimen tributario |
| `economic_activity` | varchar(255) | | | Actividad económica |
| `billing_email` | varchar(255) | | | Correo de facturación |
| `billing_phone` | varchar(50) | | | Teléfono de facturación |
| `billing_address` | varchar(255) | | | Dirección de facturación |
| `city` / `department` | varchar(100) | | | Ubicación |
| `country` | varchar(2) | | `CO` | ISO 3166-1 alfa-2 |
| `timezone` | varchar(255) | | | Zona horaria del ISP |
| `currency` | varchar(255) | NN | `COP` | Moneda |
| `google_maps_api_key` | text | | | **Cifrada en reposo** (cast `encrypted`) y en `$hidden` |
| `tel_tenant`, `email_tenant`, `address_tenant`, `zone_tenant`, `currency_tenant` | varchar | | | Campos heredados de contacto |
| `created_at` / `updated_at` | timestamp | | | |

### 4.2 `users` — Identidad y acceso

Contiene **todos** los actores: clientes, técnicos, staff y administradores. El rol
(`role_id`) determina la naturaleza. Los clientes tienen además `customer_profile`.

| Columna | Tipo | Nulo | Default | Descripción |
|---|---|---|---|---|
| `id` | bigint | NN | serial | **PK** |
| `name` | varchar(255) | NN | — | Derivado automáticamente de `user_name + user_lastname` en `User::booted()` |
| `user_name` / `user_lastname` | varchar(255) | | | Nombre y apellido |
| `email` | varchar(255) | NN | — | **UK**. Correo personal |
| `email_tenant` | varchar(255) | | | Correo de **login** (ASCII, sin tildes ni ñ) |
| `email_verified_at` | timestamp | | | Login bloqueado hasta verificar |
| `email_verification_token` | varchar(64) | | | Token de verificación |
| `password` | varchar(255) | NN | — | Bcrypt |
| `remember_token` | varchar(100) | | | |
| `tel` | varchar(255) | | | Teléfono |
| `role_id` | bigint | | | **FK** → `role.id` (SET NULL) |
| `tenant_id` | bigint | | | **FK** → `tenant.id` (SET NULL) |
| `service_id` | bigint | | | **FK** → `service_plan.id` (SET NULL) |
| `sectorial_id` | bigint | | | **FK** → `sectorial.id` (SET NULL) |
| `status` | boolean | NN | `true` | Activo/inactivo |
| `is_superadmin` | boolean | NN | `false` | Bandera de superadministrador de plataforma. Migración `2026_12_11_000001` (idempotente: producción ya la tenía). Fuera de `$fillable` |
| `permissions` | json | | | Permisos individuales *(el sistema efectivo lee `role.permissions`)* |
| `last_access` | timestamp | | | Último login |

### 4.3 `customer_profile` — Perfil de servicio del cliente

**PK = `user_id`** (también FK con `ON DELETE CASCADE`). Sin `timestamps`.

| Columna | Tipo | Nulo | Default | Descripción |
|---|---|---|---|---|
| `user_id` | bigint | NN | — | **PK/FK** → `users.id` |
| `name` / `last_name` | varchar(255) | NN | — | Nombre. Para empresas `last_name` va vacío |
| `is_company` | boolean | NN | `false` | Persona jurídica |
| `cedula` | varchar(20) | | | Documento de identidad |
| `document_type` / `document_number` | varchar | | | Campos heredados |
| `address`, `city`, `state`, `postal_code` | varchar | | | Dirección |
| `country` | varchar(100) | | `Colombia` | |
| `latitude` | numeric(10,8) | | | Georreferenciación |
| `longitude` | numeric(11,8) | | | |
| `estrato` | smallint | | | Estrato socioeconómico (1–6) |
| `precinto` | varchar(100) | | | Precinto de seguridad del equipo |
| `installation_date` | date | | | **Base del prorrateo y de los meses de cortesía** |
| `ip_user` | varchar(45) | | | IP asignada. **Única por router** (no por tenant) |
| `last_ip` | varchar(45) | | | Última IP observada |
| `service_id` | bigint | | | **FK** → `service_plan.id` (SET NULL) |
| `router_id` | bigint | | | **FK** → `router.id` (SET NULL) |
| `sectorial_id` | bigint | | | **FK** → `sectorial.id` (SET NULL) |
| `olt_id` | bigint | | | **FK** → `sectorial.id` (SET NULL). OLT/NAP de fibra |
| `nap_port` | varchar(20) | | | Puerto en el NAP |
| `is_fiber` | boolean | NN | `false` | Cliente FTTH |
| `status` | **boolean** | NN | `true` | ⚠️ **Booleano, no cadena.** `true` = activo |
| `service_status` | varchar(20) | NN | `activo` | Estado del servicio |
| `pppoe_username` | varchar(100) | | | **UK parcial** con `router_id` |
| `pppoe_password` | varchar(100) | | | En claro |
| `pppoe_local_address` | varchar(45) | | | |
| `hotspot_username` / `hotspot_password` | varchar(255) | | | Credenciales HotSpot |
| `mac_address` | varchar(17) | | | Para DHCP lease / amarre IP-MAC |
| `credit_balance` | numeric(12,2) | NN | `0` | Saldo a favor |
| `exclude_from_billing` | boolean | NN | `false` | **Excluye de TODO el ciclo automático** |
| `notify_invoice` | boolean | NN | `true` | Si es `false`, silencia el aviso de factura/recordatorio (email/WhatsApp); **no afecta** generación de factura ni mora/corte |
| `first_invoice_mode` | varchar(16) | | | `none`\|`prorated`\|`full`. `NULL` = hereda del plan/router |
| `retired_at` / `retired_reason` | timestamp / varchar(500) | | | Retiro del cliente |
| `comments` | text | | | Observaciones |

> **Pendiente de migrar a producción:** `first_invoice_free_months` (rama
> `feat/first-invoice-free-months`, migración `2026_07_30_000000`).

### 4.4 `service_plan` — Planes de internet

| Columna | Tipo | Nulo | Descripción |
|---|---|---|---|
| `id` | bigint | NN | **PK** |
| `name` | varchar(255) | NN | **UK** junto con `tenant_id` |
| `tenant_id` | bigint | NN | **FK** → `tenant.id` |
| `speed_down` / `speed_up` | varchar(255) | NN | Velocidades |
| `cost_product` | integer | | Precio mensual |
| `is_courtesy` | boolean | NN | Plan de cortesía → nunca se factura |
| `type_plan_id` | bigint | | **FK** → `type_plans.id` |
| `type` / `commit` | varchar(255) | | Clasificación |
| `priority`, `burst_download`, `burst_upload` | | | Parámetros **Queue** |
| `pppoe_pool`, `local_address` | varchar(255) | | Parámetros **PPPoE** |
| `shared_users`, `session_timeout`, `idle_timeout` | | | Parámetros **HotSpot** |
| `pcq_rate`, `address_mask` | varchar(255) | | Parámetros **PCQ** |
| `deleted_at` | timestamp | | Borrado lógico |

> **Pendiente de migrar:** `first_invoice_mode` y `first_invoice_free_months`
> (promoción vendida a nivel de producto).

### 4.5 `user_services` — Contrato de servicio

**Es la tabla que gobierna la facturación**: el job mensual factura las filas con
`status = 'active'`; ignora `gratis`.

| Columna | Tipo | Nulo | Default | Descripción |
|---|---|---|---|---|
| `id` | bigint | NN | serial | **PK** |
| `user_id` | bigint | NN | | **FK** → `users.id` (CASCADE) |
| `service_plan_id` | bigint | NN | | **FK** → `service_plan.id` (CASCADE) |
| `start_date` / `end_date` | timestamp | | | Vigencia |
| `status` | varchar(255) | NN | `active` | CHECK: `active`, `suspended`, `cancelled`, `expired`, `gratis` |
| `notes` | text | | | |

### 4.6 `router` — RouterBoard MikroTik

| Columna | Tipo | Nulo | Default | Descripción |
|---|---|---|---|---|
| `id` | bigint | NN | serial | **PK** |
| `name` | varchar(255) | NN | | **UK** junto con `tenant_id` |
| `tenant_id` | bigint | | | **FK** → `tenant.id` |
| `ip` | varchar(255) | | | IP en el overlay L2TP. **Puede quedar obsoleta**; `RouterEndpointResolver` la reescribe |
| `ipv6` | varchar(255) | | | |
| `puerto_api` | integer | NN | `8728` | Puerto API |
| `puerto_www` | integer | NN | `80` | Puerto web |
| `puerto_ssh` | integer | | | Puerto SSH (`NULL` ⇒ 22). Desde 1.11.0 el script del túnel deja el router en este puerto (antes lo devolvía a 22) |
| `vpn_transport` | varchar(16) | NN | `'l2tp'` | Transporte del túnel: `wireguard` (RouterOS ≥ 7.1) o `l2tp`. ⚠️ Desde el 2026-12-07 se **ignora** mientras `MIKROTIK_WIREGUARD_TRANSPORT` esté apagado (por defecto): todo router se gestiona por L2TP. El transporte efectivo lo da `Router::vpnTransport()`, nunca la columna (ver bitácora § 150) |
| `wg_private_key` | text | | | Clave privada X25519 del router, **cifrada** por cast |
| `wg_public_key` | varchar(64) | | | Clave pública X25519. **Sin cifrar** a propósito: se compara contra los peers del CORE |
| `wg_address` | varchar(45) | | | IP del router en el overlay WireGuard (`172.18.<tenant>.<n>`). Fija por diseño |
| `wg_listen_port` | integer | | | Puerto local WireGuard del cliente. Se busca libre al provisionar (13231 suele estar ocupado por Back To Home) |
| `user_rb` / `password_rb` | varchar(255) | | | Credenciales de gestión (**texto plano**) |
| `user_rb_encrypted` / `password_rb_encrypted` | text | | | ⚠️ Contienen **texto plano** pese al nombre — ver §8 |
| `vpn_username` / `vpn_password` | varchar(255) | | | Credenciales L2TP |
| `vpn_username_encrypted` / `vpn_password_encrypted` | text | | | Igual advertencia |
| `lan_interface` / `wan_interface` | varchar(255) | | | Interfaces |
| `rangos_ip` | text | | | Rangos IP del router |
| `coordinates` | json | | | Ubicación |
| `cut_type_id` | bigint | | | **FK** → `cut_type.id`. "Corte Automático" / "Corte Manual" |
| `billing_router_id` | bigint | | | **FK** → `billing.id`. **Configuración de facturación** |
| `status` | varchar(255) | NN | `active` | CHECK: `active`, `inactive`, `maintenance` |
| `firmware_version` | varchar(255) | | | |
| `agregar_cliente_mkt` | boolean | NN | `false` | Alta automática en MikroTik |
| `historial_trafico` | boolean | NN | `false` | Habilita `traffic:collect` |
| `simple_queue` | boolean | NN | `false` | **Método de control** (excluyente) |
| `control_pcq` | boolean | NN | `false` | **Método de control** |
| `hotspot` | boolean | NN | `false` | **Método de control** |
| `pppoe` | boolean | NN | `false` | **Método de control** |
| `dhcp_leases` | boolean | NN | `false` | **Método de control** |
| `radius` | boolean | NN | `false` | **Método de control**: el AAA externo gestiona este router e ISPWatch no le escribe. Gana el desempate por ser el único que no toca el RouterBoard |
| `pppoe_limit_mode` | varchar(20) | NN | `dynamic` | Modo de límite PPPoE |
| `ip_bindings` | boolean | NN | `false` | Aditivo: ARP estático |
| `amarre` | boolean | NN | `false` | Aditivo: drop por par IP/MAC |
| `falla_general` | boolean | NN | `false` | Falla masiva activa (alerta en el panel) |
| `failover` / `external_id` | varchar(255) | | | |

### 4.7 `billing` — Configuración de facturación por router

Una fila de `billing` es un **perfil de facturación**; los routers la referencian por
`router.billing_router_id`. Las columnas de tipo `date` se usan **sólo por su día del mes**
(`Billing::dayOf()`), recortado al último día real del mes (`clampDayToMonth`).

| Columna | Tipo | Nulo | Default | Descripción |
|---|---|---|---|---|
| `id` | bigint | NN | serial | **PK** |
| `id_type` | bigint | | | **FK** → `type_billing.id` |
| `tenant_id` | bigint | | | **FK** → `tenant.id` |
| `create_invoice` | date | | | **Día del mes** en que se emiten las facturas |
| `create_invoice_time` | time | NN | `00:00:00` | **Hora** de emisión |
| `payment_day` | date | | | **Día del mes** de vencimiento |
| `payment_reminder` | date | | | **Día** del recordatorio |
| `payment_reminder_time` | time | NN | `00:00:00` | **Hora** del recordatorio |
| `payment_reminder_enabled` | boolean | NN | `true` | Activa/desactiva recordatorios |
| `cut_day` | date | | | **Día** del corte |
| `cut_time` | time | NN | `00:00:00` | **Hora** del corte |
| `overdue_invoices` | integer | NN | `0` | Nº de facturas vencidas que disparan el corte |
| `stop_invoicing_extra` | smallint | | `2` | **Tope de facturación**: margen sobre `overdue_invoices`. Al llegar a `overdue_invoices + stop_invoicing_extra` facturas **pendientes** el cliente deja de recibir mensualidades. `NULL` = sin tope |
| `billing_mode` | varchar(255) | NN | `anticipado` | `anticipado` (mes en curso) \| `vencido` (mes anterior) |
| `first_invoice_policy` | varchar(16) | NN | `none` | Política por defecto del router |
| `notificar_wpp` | boolean | NN | `false` | |
| `notification_type` | varchar(255) | NN | `email` | CHECK: `email`, `whatsapp`, `both`, `none` |
| `status` | varchar(255) | NN | `pending` | CHECK: `pending`, `paid`, `overdue`, `cancelled` |
| `amount` | numeric(10,2) | | | |
| `comments` | text | | | |

> **Pendiente de migrar:** `first_invoice_free_months`.

### 4.8 `invoices` — Facturas

| Columna | Tipo | Nulo | Default | Descripción |
|---|---|---|---|---|
| `id` | bigint | NN | serial | **PK** |
| `tenant_id` | bigint | | | **FK** → `tenant.id` (NO ACTION) |
| `customer_id` | bigint | | | **FK** → `users.id` (**SET NULL** desde 2026-09-09, P-43). Nulo = el cliente se dio de baja y la factura se conserva |
| `customer_name` | varchar(160) | | | Titular **congelado al emitir**. Lo único que atribuye la factura cuando `customer_id` es nulo |
| `customer_document` | varchar(40) | | | Documento del titular, congelado igual. 40 y no 10: caben NIT con dígito de verificación, pasaporte y cédula de extranjería |
| `service_id` | bigint | | | **FK** → `service_plan.id` (SET NULL) |
| `ticket_id` | bigint | | | **FK** → `support_ticket.id` (SET NULL). Cargo por servicio |
| `installation_id` | bigint | | | **FK** → `customer_installations.id` (SET NULL) |
| `number` | varchar(255) | | | **UK** con `tenant_id` |
| `invoice_type` | varchar(255) | NN | `monthly` | Slug de `invoice_types`: los 4 del sistema (`monthly`, `service_charge`, `additional`, `installation`) o uno propio del tenant (`equipos`, `tv`…). Se guarda el texto, no una FK |
| `issue_date` / `due_date` | date | NN | | Emisión y vencimiento |
| `period_start` / `period_end` | date | NN | | Periodo cubierto (el prorrateo mueve `period_start`) |
| `currency` | varchar(255) | NN | `COP` | |
| `subtotal` / `tax` / `total` / `balance_due` | numeric(15,2) | NN | `0` | Importes |
| `carried_in` | numeric(12,2) | NN | `0` | Saldo de facturas anteriores que ESTA factura está cobrando (ver `invoice_carryovers`) |
| `carried_out` | numeric(12,2) | NN | `0` | Saldo que esta factura trasladó a la siguiente al cerrarse con un abono parcial |
| `status` | varchar(255) | NN | `draft` | CHECK: `draft`, `issued`, `paid`, `partial`, `void`, `overdue`, `cancelled` |
| `voided_at` | timestamp | | | **Anulación** (2026-09-19). Cuándo se anuló |
| `voided_by` | bigint | | | **FK** → `users.id` (**SET NULL**). Quién la anuló |
| `void_reason` | varchar(500) | | | Por qué. Obligatorio al anular (10–500) |
| `last_reminder_sent` | timestamp | | | Idempotencia del recordatorio |
| `notes` | text | | | |

> ⚠️ **`draft` es el default de la columna y NADA lo escribe.** Las siete rutas de creación
> llaman a `generateInvoiceNumber()` y dejan la factura en `issued` (o en `paid` si el total
> es 0). En la práctica no existe ninguna factura en borrador; el estado sobrevive como valor
> por defecto y como la única puerta que aún permite el borrado físico.

#### Anulación (2026-09-19)

Una factura emitida **no se borra: se anula**. `DELETE /billing/invoices/{id}` sólo alcanza un
borrador sin número y sin ticket — es decir, ninguna de las que el sistema genera.

| Aspecto | Decisión |
|---|---|
| Estado destino | **`void`**. Es el que el sistema ya escribía (`VoidCourtesyInvoices`) y el que `SupportTicketController` consulta para decidir si un ticket con cargos puede archivarse |
| `cancelled` | Equivalente histórico. Nada lo escribe desde que el `PUT` genérico dejó de aceptarlo; se sigue **leyendo** como anulada en todos los `whereNotIn` del módulo |
| Qué se conserva | Número, subtotal, impuesto, total, titular congelado, ítems, fechas y `ticket_id` |
| Qué cambia | `status` → `void`, `balance_due` → 0, `carried_out` → 0, y el trío de anulación |
| Por qué `balance_due` a 0 | Es el saldo lo que miran recordatorios, cortes y cálculo de mora. Es lo que saca la factura de la cobranza |
| Dinero ya aplicado | Vuelve como **saldo a favor** del cliente. **El pago NO se borra** — el recaudo ocurrió — a diferencia de `markInvoiceUnpaid()`, que sí lo borra si sólo financiaba esa factura |
| Arrastres | Los que esta factura cobraba vuelven a `pending`; los que ella generó y nadie cobró se eliminan. Igual que al borrar |
| Lápida `suppressed` | **No se pone.** `monthlyInvoiceExists()` no filtra por estado, así que una mensual anulada sigue ocupando su periodo y la facturación automática no la regenera. Borrarla sí la necesitaba, porque la fila desaparecía |
| Auditoría | Evento `invoice.voided` en `audit_logs` con actor, factura, ticket, estado anterior/nuevo, motivo y `correlation_id` |

`voided_by` va en **SET NULL** por lo mismo que `customer_id` (P-43) y que `archived_by` en
`support_ticket`: dar de baja al operador que anuló no puede llevarse la factura por delante.

> `carried_in` / `carried_out` son **denormalización para los listados**: la verdad
> contable vive en `invoice_carryovers`. Un abono parcial ya no deja la factura en
> `partial`: la cierra en `paid` con `carried_out > 0`.

> ⚠️ **`customer_name` / `customer_document` no son denormalización, son un snapshot.**
> No se refrescan nunca. Si el cliente corrige su apellido, las facturas ya emitidas
> siguen diciendo lo que se imprimió y se envió — que es lo correcto para un documento
> contable. Para mostrar el nombre de HOY en un listado está `Invoice::customerDisplayName()`,
> que prefiere el cliente vivo y sólo cae al congelado cuando ya no existe.
>
> Lo rellena un hook `creating` del trait `FreezesCustomerSnapshot`, no cada controlador,
> para cubrir las siete rutas de creación de factura. Mismo criterio que `author_name` en
> las notas de ticket, con una diferencia deliberada: allí se congela **sólo el nombre**
> porque el expediente necesita saber quién escribió; aquí va también el documento porque
> la contabilidad necesita saber a quién se le facturó.

### 4.8.1 `invoice_types` — Catálogo de tipos de factura

| Columna | Tipo | Nulo | Default | Descripción |
|---|---|---|---|---|
| `id` | bigint | NN | serial | **PK** |
| `tenant_id` | bigint | | | **FK** → `tenant.id` (CASCADE). **NULL = tipo del sistema**, compartido por todos los tenants |
| `slug` | varchar(50) | NN | | Lo que se guarda en `invoices.invoice_type`. **UK** con `tenant_id`. No se renombra nunca |
| `name` | varchar(100) | NN | | Etiqueta visible ("Factura de Equipos") |
| `color` | varchar(30) | NN | `slate` | Clave de paleta (`blue`, `emerald`, `purple`, `amber`, `rose`, `cyan`, `indigo`, `orange`, `teal`, `slate`). El front la traduce a clases |
| `description` | varchar(255) | | | |
| `is_system` | boolean | NN | `false` | Los del sistema son solo-lectura para el tenant |
| `is_active` | boolean | NN | `true` | Inactivo = no se puede emitir con él, pero las facturas viejas conservan la etiqueta |
| `sort_order` | integer | NN | `0` | Orden en los selectores |

Siembra (tenant_id NULL, is_system): `monthly`, `installation`, `additional`,
`service_charge`. La facturación automática, la instalación y los cargos de ticket
dependen de esos slugs, por eso la API rechaza editarlos o borrarlos (403).

### 4.8.2 `invoice_carryovers` — Arrastre de saldo por abono parcial

Movimientos de deuda que pasan de una factura a la siguiente. Es el espejo negativo
de `customer_profile.credit_balance` (que guarda el excedente de un pago de más).

| Columna | Tipo | Nulo | Descripción |
|---|---|---|---|
| `id` | bigint | NN | **PK** |
| `tenant_id` | bigint | NN | **FK** → `tenant.id` (CASCADE) |
| `customer_id` | bigint | | **FK** → `users.id` (**SET NULL** desde P-43). Nulo = el titular se dio de baja y el arrastre queda como constancia de lo que no se cobró |
| `from_invoice_id` | bigint | | **FK** → `invoices.id` (SET NULL). Factura que se cerró dejando el faltante |
| `to_invoice_id` | bigint | | **FK** → `invoices.id` (SET NULL). Factura que finalmente lo cobró. NULL mientras esté pendiente |
| `payment_id` | bigint | | **FK** → `payments.id` (SET NULL). Abono que lo originó |
| `amount` | numeric(12,2) | NN | Monto arrastrado |
| `status` | varchar(20) | NN | `pending` \| `applied` |
| `applied_at` | timestamp | | Cuándo lo absorbió `to_invoice_id` |
| `installment_number` | smallint | | **Cuota k** de un acuerdo de pago de instalación. NULL = faltante de abono parcial (migración `2026_10_11_000003`) |
| `installment_count` | smallint | | **De N** cuotas. Se actualiza en todas las filas del plan si el plan cambia |

Ciclo de vida:

1. **`pending`** — el abono parcial cerró la factura; nadie ha cobrado el faltante.
   Revertir el pago (borrarlo, cambiarle el monto o "marcar como no pagada")
   devuelve el monto a `from_invoice_id` y **borra la fila**.
2. **`applied`** — la siguiente factura mensual lo cobró como un ítem `carryover`.
   A partir de aquí revertir el pago original **no** lo devuelve: cobrarlo dos veces
   sería peor. Si se borra `to_invoice_id`, la fila **vuelve a `pending`** para que
   la deuda no se pierda.

> Sólo la generación **mensual** absorbe arrastres. Un cargo adicional o una factura
> manual no cargan deuda ajena encima. Un mes de cortesía (factura en cero) tampoco:
> el saldo espera a la siguiente factura cobrable.

**Cuotas de un acuerdo de pago** (desde 2026-10-11). Una fila con `installment_number` es
una cuota: `from_invoice_id` es la factura de instalación, que sacó lo financiado por
`carried_out` y quedó saldada; `payment_id` es NULL porque ningún pago la originó.

| Modo (`customer_installations.installments_mode`) | Estado de la fila | Quién la cobra |
|---|---|---|
| `monthly` | `pending` hasta que la cobra una mensualidad | Cada factura mensual absorbe **una** cuota por plan (la de número más bajo pendiente), como ítem `installment` |
| `separate` | `applied` desde que se crea | Su propia factura (`invoice_type = installation`, sin `installation_id`, `carried_in = amount`), con vencimiento mes a mes |

Las reglas de anulación, borrado y «marcar como no pagada» son las del arrastre, sin
excepción: anular la mensual que cobró una cuota la devuelve a `pending` (se corre un mes);
anular la factura de instalación borra las cuotas que nadie cobró. Ver
`InstallationInstallmentPlanner` y la bitácora § 113.

### 4.9 `invoice_items`, `payments`, `payment_allocations`, `payment_methods`

**`invoice_items`** — `invoice_id` (FK CASCADE), `type` (`plan` por defecto;
`carryover` para la línea de saldo arrastrado, `additional_service` para un servicio
adicional recurrente, `service`, `adjustment`…), `description`, `quantity` numeric(10,2),
`unit` varchar(30), `unit_price` y `amount` numeric(15,2), y
`customer_additional_service_id` (FK SET NULL, nullable — ver 4.9.1).

> `type` es **sólo una etiqueta**: se muestra tal cual en la vista de detalle y en el
> PDF, y ninguna lógica ramifica sobre su valor. Agregar tipos nuevos es seguro.

**`payments`** — `tenant_id`, `customer_id` (**FK SET NULL** desde P-43), `customer_name`
varchar(160) y `customer_document` varchar(40) — el titular congelado al registrar el pago,
igual que en `invoices` —, `amount` numeric(15,2),
`payment_date` date, `method` (default `cash`), `payment_method_id` (FK → `payment_methods.id`,
**SET NULL**, nullable — KAN-109), `reference`, `notes`,
`status` CHECK `completed`\|`void`, `created_by` (FK → `users.id`, quién registró el pago),
`installation_id` (FK → `customer_installations.id`, **SET NULL**, nullable — KAN-124),
`client_request_id` varchar(64), nullable — KAN-128, **UK** `(tenant_id, client_request_id)`.

> **`client_request_id`: clave de idempotencia del recaudo (KAN-128, 2026-11-30, migración
> `2026_11_30_000001`).** La genera *Registrar Recaudo* al abrir el formulario y la reenvía igual
> en cada reintento. Si la clave ya existe en el tenant, `POST /billing/payments` devuelve ese pago
> (`replayed`) en vez de crear otro: un 504 durante la reconexión ya no se convierte en dinero
> contado dos veces. La garantía ante dos peticiones simultáneas es el índice único
> `payments_client_request_unique`, no una consulta previa: la petición que pierde revierte su
> transacción entera (también las asignaciones) y responde con el pago ganador. Es el mismo diseño
> que `installation_equipment` y `ticket_equipment` (migración `2026_10_10_000002`).
> `varchar(64)` y no `uuid`: fuera de un contexto seguro (http en la LAN) el navegador no tiene
> `crypto.randomUUID`, y la clave de respaldo no es un UUID válido. Nulable: los pagos anteriores
> y los clientes de la API que no la mandan quedan en `NULL`, y varios `NULL` no chocan en el
> índice único. La migración es sólo aditiva; `down()` quita índice y columna.
>
> SQL en PostgreSQL:
> ```sql
> alter table "payments" add column "client_request_id" varchar(64) null;
> alter table "payments" add constraint "payments_client_request_unique" unique ("tenant_id", "client_request_id");
> ```

> **`installation_id`: el pago de la cartera (KAN-124, 2026-10-16).** Marca el pago que creó la
> cartera de una orden de instalación. `InstallationBillingService::syncPayment()` sólo crea,
> edita o borra ése. Las demás asignaciones de la factura de instalación son abonos de
> Facturación (sin marca) y la cartera no las toca. La migración
> `2026_10_16_000001` rellenó la marca de los pagos anteriores: por cada orden con valor
> recibido > 0, el pago asignado a su factura que vale exactamente ese valor o, si ninguno
> coincide, el de la primera asignación.

> **Forma de pago: dos columnas con papeles distintos (KAN-109, 2026-09-26).**
> `payment_method_id` es la referencia estable: la que usan el filtro de Recaudos, el CSV y
> el dashboard, y la que sobrevive a que la forma de pago se renombre en el catálogo.
> `method` es el **nombre con que se registró el pago**, copiado del catálogo en ese momento,
> y **nadie lo reescribe**: ni un renombrado, ni el relleno, ni editar el monto del pago.
> Sólo cambia cuando alguien elige explícitamente otra forma de pago.
>
> `payment_method_id` queda en NULL cuando el texto no corresponde a ninguna forma de pago
> del catálogo del tenant ("método histórico": típicamente un nombre que se renombró antes
> de esta migración, o el `cash` por defecto de la API), cuando corresponde a **más de una**
> (el catálogo admite duplicados, ver MEJORAS P-61) o cuando la forma de pago se borró.
> En esos casos se muestra `method`. El emparejamiento vive sólo en
> `App\Services\PaymentMethodLinker`: mismo tenant, `trim` + minúsculas Unicode, y
> coincidencia única.
>
> La migración `2026_09_26_000001` rellenó la columna con ese criterio; `php artisan
> payments:link-methods` reporta por tenant lo que quedó sin enlazar (sin `--apply` no
> escribe). Revertirla sólo quita la columna: el texto de los pagos nunca se tocó.

**`payment_allocations`** — tabla pivote N:M con importe: `payment_id`, `invoice_id`
(ambos FK CASCADE) y `amount` numeric(15,2). Permite que un pago cubra varias facturas y
que una factura reciba varios pagos.

**`payment_methods`** — formas de pago por tenant (`name`, `description`, `is_active`).
Semilla: Efectivo, Tarjeta, Corresponsal, Transacción. Renombrar una forma de pago ya no
deja fuera los pagos anteriores: los pagos la referencian por `payment_method_id`. Borrarla
deja esos pagos con `payment_method_id = NULL` y su texto original; para retirarla sin
perder el enlace, se desactiva (`is_active = false`).

### 4.9.1 `additional_services` y `customer_additional_services` — Servicios adicionales recurrentes

Antes, un "servicio adicional" no era una entidad: la pantalla de Finanzas emitía una
factura suelta con ítems escritos a mano, así que el mismo concepto cobrado a veinte
clientes eran veinte textos sin relación entre sí. Estas dos tablas lo convierten en un
**catálogo reutilizable** que se **asigna** a varios clientes y se cobra **dentro de la
mensualidad de cada uno**, no en factura aparte.

**`additional_services`** (catálogo, uno por tenant)

| Columna | Tipo | Nota |
|---|---|---|
| `tenant_id` | FK CASCADE | |
| `name`, `description` | varchar(120) / varchar(255) | |
| `price` | numeric(15,2) | Precio de lista. **15,2 como `invoices`**, no 10,2 como `expenses`: estos montos terminan siendo ítems de factura |
| `charge_on_courtesy_month` | bool, **default `true`** | Si se cobra igual durante un mes de cortesía por instalación. Por defecto sí: la promoción vendida fue "internet gratis", no "equipos gratis" |
| `proration_mode` | varchar(20), **default `full`** | `none` \| `prorated` \| `full` — **el mismo vocabulario** que la política de primera factura de los planes. Default `full` (los planes usan `none`) porque un adicional suele ser algo ya entregado |
| `is_active`, `sort_order` | bool / int | Retirar sin borrar |

**`customer_additional_services`** (asignación — no es un pivote puro: tiene atributos e historia)

| Columna | Tipo | Nota |
|---|---|---|
| `tenant_id`, `additional_service_id` | FK CASCADE | |
| `customer_id` | **FK SET NULL** (P-43) | → **`users.id`**, la misma llave que `invoices.customer_id`. Al dar de baja al cliente la asignación se conserva **y se desactiva**: sin eso, `unbilledAdditionalServices()` la recogería con `customer_id` nulo y la cobraría al «cliente 0» |
| `price` | numeric(15,2) **nullable** | `null` = sigue el catálogo (y sus cambios); con valor = **congelado** para este cliente |
| `quantity` | int, default 1 | "Dos routers extra" sin duplicar la asignación |
| `starts_at` / `ends_at` | date / date null | Ventana de vigencia; `ends_at` programa la baja sin borrar |
| `is_active` | bool, default true | Interruptor inmediato |
| `assigned_at` | timestamp | **Fecha y hora en que se activó.** Aparte de `created_at`: al dar de baja y reactivar, `created_at` deja de decir la verdad |
| `assigned_by` | FK SET NULL | Quién lo activó |

Las asignaciones **no se borran** al darlas de baja: las facturas emitidas apuntan aquí y
el historial de cobro tiene que poder explicarse.

**`invoice_items.customer_additional_service_id`** cierra el círculo: da trazabilidad
("¿en qué facturas se cobró este servicio?"), el reporte de ingresos por servicio y —lo
más importante— **la idempotencia del cobro mensual**, que se *deriva* de estos ítems en
vez de guardarse como un "último periodo cobrado" en la asignación. Con un contador, si un
administrador borrara la factura del mes, quedaría adelantado y ese periodo no se cobraría
nunca; derivándolo, borrar la factura libera el periodo solo.

> **SQLite:** la FK de `invoice_items` sólo se crea en PostgreSQL — SQLite no admite
> agregar una `FOREIGN KEY` a una tabla existente. La columna sí existe en ambos, que es
> lo que el código y los tests necesitan.

### 4.10 `billing_action_logs` — Failover de facturación

Registra el resultado por **(tenant, cliente, periodo, acción)** — hay un índice único
`bal_unique_per_period`.

| Columna | Tipo | Descripción |
|---|---|---|
| `tenant_id` / `router_id` / `customer_id` / `invoice_id` | bigint | Contexto |
| `action` | varchar(64) | `generate_monthly_invoice` \| `generate_additional_only_invoice` (factura sólo de servicios adicionales, cliente sin plan cobrable) |
| `period_start` / `period_end` | date | Periodo |
| `status` | varchar(16) | `success` \| `failed` \| `exhausted` \| **`suppressed`** |
| `attempts` | smallint | Nº de intentos (máx. 3) |
| `last_error` | text | Mensaje del error |
| `next_retry_at` | timestamp | Backoff 2h / 6h / 24h |

> **Las dos acciones se reintentan distinto.** `billing:retry-failed` sólo toma
> `generate_monthly_invoice`. Las filas `generate_additional_only_invoice` las resuelve la
> corrida horaria, que vuelve a evaluar al cliente cada hora y marca `success` cuando la
> emite. La corrida escribe aquí **cualquier** fallo de un cliente, no sólo los de la
> creación de la factura (bitácora § 140). Un fallo de un router entero **no** deja fila
> (`customer_id` es obligatorio): queda en el log y lo detecta `billing:verify-monthly`.

> **`suppressed` es una lápida**: cuando un administrador borra una factura, se marca ese
> par (cliente, periodo) para que la generación mensual **nunca la resucite**. Sólo afecta
> a ese mes; el siguiente se factura con normalidad.

### 4.11 `suspension_action_logs` — Failover de cortes

| Columna | Tipo | Descripción |
|---|---|---|
| `router_id` / `customer_id` / `ip` | | Contexto. **`router_id` es nullable**: el caso «cliente sin router asignado» no tiene equipo que anotar y es justo el que hay que ver |
| `action` | varchar(255) | CHECK: `SUSPEND`, `UNSUSPEND`, `INSTALL_POLICY` |
| `reason` | varchar(40) | Qué **originó** la acción: `manual`, `auto_cut_overdue`, `reconcile`, `auto_reconnect_paid` |
| `outcome` | varchar(40) | Cómo **terminó**, normalizado (`App\Support\ReconnectionOutcome`). Nullable e indexada |
| `status` | varchar(255) | CHECK: `success`, `failed`, `pending` |
| `attempts` | smallint | Máx. 4 |
| `next_retry_at` | timestamp | Backoff 30 min / 2h / 6h / 24h |
| `error_message` | text | Qué se intentó + lo que dijo el router o el CORE (desde 1.8.1; antes un genérico, § 152). Lo ven el panel de failover y quien corta o reconecta a mano. **No sale en el flujo de cobro** (§ 72) |

Backoff más agresivo que en facturación por diseño: *un corte sin aplicar es fuga de ingreso*.

**`outcome` vs `reason`: responden preguntas distintas** y por eso son dos columnas. `reason`
dice qué disparó la acción; `outcome` dice cómo acabó, en vocabulario cerrado:
`reactivado_automaticamente`, `ya_reactivado`, `no_aplica`, `pendiente_router_no_asignado`,
`pendiente_sin_router_configurado`, `pendiente_router_no_disponible`,
`pendiente_configuracion_incompleta`, `pendiente_error_mikrotik` y, desde KAN-128 (sin
migración), `pendiente_en_curso`.

Se añadió (migración `2026_09_22_000001`) para poder **contar y filtrar** los motivos por los que
una reconexión queda pendiente. `error_message` no sirve para eso: es texto libre del RouterOS,
no se agrupa, y arrastra IPs y detalles del equipo que no pueden salir a pantalla. Las filas
anteriores quedan en `NULL` — adivinarles el motivo sería inventar datos en una bitácora.

Una fila con `outcome` pendiente **y** `status` distinto de `success` es lo que mantiene
encendida la alerta de reconexión en la ficha del cliente
(`SuspensionActionLog::pendingReconnectionFor()`). Ver § 72 de `BITACORA_TECNICA.md`.

### 4.12 `sectorial` — Elementos de red

Modela **tanto la red inalámbrica como la planta externa de fibra**, en un árbol vía
`parent_id`.

| Columna | Tipo | Descripción |
|---|---|---|
| `name` | varchar(255) | **UK** con `tenant_id` |
| `element_type` | varchar(20) | `sectorial`, `switch`, `nodo`, `olt`, `splitter`, `nap`, `mufa` |
| `parent_id` | bigint | **FK autorreferencial** (SET NULL). Árbol FTTH: OLT → splitter → NAP |
| `split_ratio` | varchar(10) | Relación de división del splitter |
| `ports_total` | smallint | Puertos totales (los usados se **calculan**, no se almacenan) |
| `pon_port` | varchar(50) | Puerto PON de la OLT |
| `vlan` | integer | VLAN |
| `ip`, `user_rb`, `pass_rb` | varchar(255) | Acceso al equipo |
| `ssid`, `frequency`, `antenna_type`, `node_tower` | | Parámetros radio |
| `coordinates` | **USER-DEFINED** (PostGIS) | Geometría/geografía |
| `coverage_radius_meters` | integer | Radio de cobertura para el mapa |
| `zona_id` | integer | Zona |

### 4.13 `prospects` y `customer_installations`

**`prospects`** — cliente potencial: `name`, `last_name`, `cedula`, `email`, `tel`,
`address`, `city`, `state`, `estrato`, `notes`,
`status` (`interesado`\|`agendado`\|`instalado`\|`convertido`\|`rechazado`),
`converted_user_id` (FK → `users.id`), `converted_at`, `created_by`.

**`customer_installations`** — orden de instalación:

| Grupo | Columnas |
|---|---|
| Vínculo | `customer_id` (**nullable**: la orden puede colgar sólo de un prospecto), `prospect_id`, `created_by`, `technician_id`, `technician` |
| Agenda | `scheduled_date`, `status` (CHECK `pendiente`\|`completada`\|`cancelada`), `completed_at` |
| Contenido | `address`, `equipment`, `notes`, `sheet` (json: red de la orden + `signal_level` y `observations`; ver nota) |
| Firma | `customer_signature_path`, `technician_signature_path`, `signed_at` |
| Cobro | `payment_agreement`, `installation_cost`, `additional_charges`, `additional_items` (json), `discount`, `discount_reason`, `payment_method`, `payment_received`, `payment_notes` |
| Comercial | `customer_retention`, `special_attention`, `promotion_notes` |
| Sin cobro | `no_charge` (boolean NOT NULL, default `false`), `no_charge_reason` (varchar(255) null) |
| Acuerdo de pago | `installments_mode` (varchar(20) null: `monthly`\|`separate`), `installments_count` (smallint null, 1–24), `installments_first_due_date` (date null, sólo `separate`) |

**`no_charge`** (migración `2026_09_21_000001`) es la orden que **no se le factura al
cliente**: mantenimiento o garantía. Con ella puesta, guardar la cartera NO emite factura
—`InstallationBillingService` ni se llama— y la orden no admite cifras (`installation_cost`,
adicionales, descuento ni `payment_received`); el equipo cargado en la hoja sale igual del
inventario y lo asume la empresa.

No es un «tipo de orden»: hay mantenimientos que sí se cobran y traslados regalados por
retención, así que atar el cobro a un catálogo de tipos obligaría a desdoblarlo en cuanto
apareciera la primera excepción. El motivo es opcional a propósito — un campo obligatorio
acaba lleno de «.», que informa menos que un vacío porque además miente.

**`sheet` sin datos de equipo** (2026-10-11, bitácora § 114). Las claves `modem_brand`,
`modem_model`, `modem_mac`, `onu_serial`, `antenna_model`, `materials` y `cable_meters` ya no se
escriben: lo instalado es `installation_equipment`. Siguen existiendo en órdenes anteriores
—no hay migración que las borre, a propósito: son lo que el cliente firmó— y el controlador las
conserva en cada guardado. Sin cambio de esquema: `sheet` es JSON.

**Acuerdo de pago** (migración `2026_10_11_000003`). `payment_agreement` existía desde el
2026-06-01 y no hacía nada. Ahora, con la casilla marcada, lo que la orden queda debiendo
después de `payment_received` se reparte en `installments_count` cuotas (pesos enteros; la
última lleva el resto) que viven en `invoice_carryovers` (§ 4.8.2). Sin la casilla, el
controlador deja los tres campos en NULL. Validarlos juntos es del planificador, no de la
base: si todo se pagó, la casilla no exige número de cuotas.

### 4.14 `customer_documents` y `document_templates`

**`customer_documents`** — metadatos de archivos en S3 (`file_path`, `file_name`,
`file_size`, `mime_type`), `type` ∈ {`cedula`, `instalacion`, `contrato`, `otros`},
`signed` boolean, `customer_id` (nullable: puede pertenecer sólo a una instalación),
`installation_id`, `uploaded_by`. El accessor `url` genera una **URL firmada de 30 minutos**
— el bucket es privado.

`contract_number` (varchar(40), nullable) guarda el **consecutivo del contrato**, con
**UK** `(tenant_id, contract_number)`. Sólo lo llevan los contratos generados y firmados
por el sistema; en todo lo demás es `NULL` (en PostgreSQL y SQLite los `NULL` no chocan
entre sí dentro de un índice único). El contador vive en `tenant.next_contract_number` y
se reserva con `lockForUpdate`, igual que el de facturas — migraciones
`2026_08_04_120000` (esquema) y `2026_08_04_120100` (numeración retroactiva de los
contratos ya firmados, por orden cronológico y por tenant).

`content_sha256` (varchar(64), nullable — migración `2026_08_13_150000`) es la **huella
del PDF tal como quedó almacenado**. Se calcula sobre los mismos bytes que se suben a S3,
nunca releyendo el objeto: un hash tomado de la relectura documentaría una corrupción de
escritura como si fuera lo que el cliente firmó. Es lo que permite demostrar años después
que el archivo exhibido es byte a byte el firmado, y por eso **no** va impreso dentro del
propio PDF (sería una referencia circular). Lo llenan los dos caminos de firma.

### 4.14.1 `contract_signature_links` — Firma remota del contrato

Un cliente firma su contrato desde un enlace, sin cuenta ni sesión (§ *Firma remota de
contratos* en `ARQUITECTURA.md`).

| Columna | Tipo | Notas |
|---|---|---|
| `tenant_id`, `customer_id` | bigint | Índice `(tenant_id, customer_id)` |
| `token_hash` | varchar(64) **UK** | **SHA-256** del token; el token en claro NUNCA se persiste |
| `expires_at` | timestamp | 72 h por defecto (`ContractSignatureLink::DEFAULT_TTL_HOURS`) |
| `created_by` | bigint null | Empleado que lo emitió |
| `sent_channel` / `sent_to` / `sent_at` | varchar(20) / varchar(190) / timestamp | `email`, `whatsapp`, `manual`. `sent_at` sólo se marca cuando **el servidor** envió algo (correo); un `wa.me` lo dispara el operador desde su teléfono |
| `reminder_sent_at` | timestamp null | Un único recordatorio por enlace |
| `opened_at` | timestamp null | **Primera** apertura, no la última |
| `verified_at` | timestamp null | Superó la verificación de cédula |
| `failed_attempts` | smallint | A los 5 (`MAX_FAILED_ATTEMPTS`) el enlace queda quemado |
| `signed_at`, `signer_ip`, `signer_user_agent` | timestamp / varchar(45) / varchar(512) | Constancia de firma electrónica |
| `document_id` | bigint null | `customer_documents` generado |
| `revoked_at` | timestamp null | Anulado a mano o al emitir uno nuevo |

Índice `(signed_at, expires_at)` para el barrido de `contracts:remind-unsigned`.

**Por qué una tabla y no un signed URL de Laravel** (como el de verificación de correo):
un contrato es un documento legal y lo que le da valor probatorio es el rastro — quién lo
abrió, desde qué IP y cuándo, más que fuera de un solo uso y revocable. Un signed URL
lleva la firma dentro de la propia URL: no se puede revocar sin rotar `APP_KEY` (que
invalidaría también los correos de verificación) y no deja dónde anotar un intento
fallido.

**`document_templates`** — plantilla HTML por tenant y tipo (**UK** `(tenant_id, type)`),
`type` ∈ {`invoice`, `contract`, `installation`}, `body_html`, `is_active`,
`is_advanced_mode` (boolean, default `false` — `false` = fragmento insertado en el shell
Blade fijo con allowlist acotado; `true` = documento HTML completo del tenant, saneado por
`AdvancedTemplateSanitizer` y renderizado con `Pdf::loadHTML()` directo, sin shell —
migración `2026_08_01_120000`), `page_size` / `page_orientation` (`varchar(10)`, defaults
`'a4'` / `'portrait'` — migración `2026_08_05_120000`), `updated_by`. Ver
`docs/ARQUITECTURA.md` § Plantillas de documentos para el pipeline completo de saneado y
sustitución de placeholders.

`page_size` ∈ {`a4`, `letter`, `legal`} y `page_orientation` ∈ {`portrait`, `landscape`}
son **columnas de texto, no enums**, a propósito: agregar un tamaño nuevo no debe requerir
una migración de tipo, y un enum de PostgreSQL no existe en el SQLite donde corre la suite
de tests. La whitelist real vive en `DocumentTemplate::PAGE_SIZES` / `PAGE_ORIENTATIONS`,
se valida en `UpdateDocumentTemplateRequest` y se vuelve a comprobar en
`TemplateRenderer::applyPaper()` antes de llegar a dompdf (una fila con basura cae al
default en vez de producir un canvas silenciosamente raro). Los defaults reproducen
exactamente el comportamiento previo a la migración, así que las plantillas ya guardadas
siguen saliendo idénticas.

### 4.15 `support_ticket` y derivadas

`support_ticket`: `user_id` (cliente), `staff_id` (asignado), `sectorial_id` (elemento
afectado), `subject`, `description`, `resolved_at`, `closed_at`, y desde el PR C
`deleted_at`, `archived_by` y `archived_reason`.

#### Sin cobro al cliente (2026-09-21)

| Columna | Tipo | Para qué |
|---|---|---|
| `no_charge` | `boolean NOT NULL` default `false` | La visita no se le cobra al cliente (mantenimiento, garantía) |
| `no_charge_reason` | `varchar(255) NULL` | Motivo, opcional |

Con `no_charge` en true, `POST /support/{id}/charge` responde **422**: el ticket no admite
cargos. Es una prohibición, no un valor por defecto — el interruptor «Cargo Asociado» del
alta ya venía apagado y eso no impedía facturar la visita un mes después. Quitar la marca
exige `ticket_edit` y escribe un evento `no_charge_changed` en `support_ticket_history`.

Mismos nombres y misma forma que en `customer_installations` (§4.13) a propósito: es la
misma decisión de negocio vista desde los dos módulos por los que entra una visita.

#### Incidentes masivos y duplicados (KAN-129 R2b · 2026-12-10)

Migración `2026_11_04_000001_add_incident_links_to_support_ticket`. Conserva la fecha con la que
nació en `develop`: `ispwatch_dev` ya la tenía corrida y con otro nombre se repetiría.

| Columna | Tipo | Regla | Para qué |
|---|---|---|---|
| `modality` | `varchar(20) NOT NULL` default `'individual'` | CHECK (pgsql) `individual`, `masivo` | Lo único que se **elige** al radicar. Un `masivo` es el incidente padre: sin `user_id` y con `sectorial_id` (el elemento afectado) |
| `parent_ticket_id` | `bigint NULL` | **FK** → `support_ticket.id` **ON DELETE SET NULL**, índice | El masivo al que se asoció. Lo escribe la transición a `asociado_incidente_masivo` |
| `duplicate_of_id` | `bigint NULL` | **FK** → `support_ticket.id` **ON DELETE SET NULL**, índice | El original. Lo escribe la transición a `duplicado` |

CHECK `support_ticket_links_not_self_check` (pgsql): ningún vínculo apunta al propio ticket. Mismo
cliente, mismo ISP, padre masivo y no terminal lo exige `TicketIncidentService`, no la base.

**Cuándo se sueltan.** `duplicate_of_id`, al reabrir. `parent_ticket_id`, al sacar el ticket de
`asociado_incidente_masivo` hacia trabajo, espera o duplicado («no era la misma falla»); si sale
porque **volvió el servicio** o porque se cierra, se conserva. El id anterior queda en el historial.

> **No es un adorno: mueve las métricas.** Un ticket con `parent_ticket_id` no cuenta como resuelto
> ni en los tiempos (ARQUITECTURA § 15.10).

#### Servicios afectados del incidente masivo (KAN-129 R2b · 2026-12-10)

Migraciones `2026_11_07_000001_add_affected_services_to_support_ticket` y
`2026_12_10_000001_tighten_affected_services_check_on_support_ticket`.

| Columna | Tipo | Regla | Para qué |
|---|---|---|---|
| `affected_services` | `integer NULL` | `>= 0` | Cuántos servicios dejó sin servicio la falla, llamaran o no. **No** es el número de tickets asociados |
| `affected_services_basis` | `varchar(20) NULL` | `estimado`, `confirmado` | De dónde sale la cifra |

CHECK `support_ticket_affected_services_check` (pgsql): las dos nulas o las dos con valor, y sólo en
un `masivo`. La versión de noviembre **no lo exigía**: con una de las dos en `NULL` la condición
daba `NULL`, y PostgreSQL acepta un CHECK que no da falso. La de diciembre lo recrea y, antes,
pone a `NULL` esas dos columnas donde no cuadren —ninguna otra— y anota cuántas filas tocó en el
registro. En producción las columnas se crean en el mismo despliegue: no habrá filas que tocar.

Los **minutos-cliente no se guardan**: se calculan al leer, para que corregir la cifra o reabrir no
dejen un valor viejo.

#### Archivado (PR C · 2026-09-13)

| Columna | Tipo | Regla | Para qué |
|---|---|---|---|
| `deleted_at` | `timestamp NULL` | índice `support_ticket_deleted_at_index` | Marca de **archivado**. El modelo usa `SoftDeletes` |
| `archived_by` | `bigint NULL` | **FK** → `users.id` **ON DELETE SET NULL** | Quién archivó |
| `archived_reason` | `varchar(500) NULL` | obligatoria al archivar (10–500), validada en el controlador | Por qué |

> **`deleted_at` NO significa «eliminado».** Significa archivado, y es la única forma de
> retirar un ticket de la operación: el borrado físico sigue prohibido por la ruta (403), por
> el guardia del modelo (`forceDelete()` lanza) y por la clave foránea `RESTRICT` del
> historial. El modelo **oculta `deleted_at` en el JSON** y expone `archived_at` e
> `is_archived` en su lugar, para que la palabra «eliminado» no entre en el contrato de la API.
>
> **No se añadió `archived_at` como columna:** sería `deleted_at` con otro nombre, y dos
> columnas que deben decir lo mismo acaban diciendo cosas distintas.
>
> `archived_by` va en **SET NULL** por la misma razón que las notas y los adjuntos (H-6): dar
> de baja al administrador que archivó un ticket no puede desarchivarlo ni tocar el
> expediente. Quién fue queda además en `support_ticket_history`, que es inalterable.
>
> **Se restaura poniendo las tres en NULL**, y el evento `ticket_restored` del historial
> conserva el motivo del archivado anterior.
>
> **Efecto en todas las lecturas:** el *global scope* de `SoftDeletes` añade
> `deleted_at is null` a cada consulta del modelo, así que los archivados desaparecen a la vez
> de listados, estadísticas y `/v1/partner`. Los cuatro puntos que **sí** deben verlos —
> detalle, historial, cargos y adjuntos— lo hacen con `withTrashed()` y **sólo** para quien
> tiene `ticket_archive` o `ticket_restore`.

> ⚠️ **Las columnas `status`, `priority` y `category` ya no existen.** La R3 (2026-08-15)
> las eliminó junto con sus `CHECK` {`open`,`in_progress`,`resolved`,`closed`},
> {`low`,`medium`,`high`,`urgent`} y {`technical`,`billing`,`services`,`general`}, que se
> dejan anotados como referencia histórica del esquema anterior a la Fase 1.
>
> Los tres siguen apareciendo en las respuestas de la API como **cadena con el código
> estable**, pero son atributos calculados desde `status_id`, `priority_id` y
> `category_id` y declarados en `$appends` del modelo.

`support_ticket_message`: `ticket_id`, `user_id`, `author_name`, `message`, `is_internal`.
`support_ticket_attachment`: `ticket_id`, `user_id`, `author_name`, `file_name`, `file_path`, `file_size`, `mime_type`.

> **`user_id` es nullable y `ON DELETE SET NULL` en ambas** desde 2026-08-29 (H-6). Antes era
> `NOT NULL` con `ON DELETE CASCADE`, y como `CustomerDeletionService` termina con
> `$user->delete()`, **dar de baja a un cliente borraba las notas y los adjuntos de todos sus
> tickets**. El ticket sobrevivía —su `user_id` ya era `SET NULL`— pero quedaba vaciado por
> dentro, y el historial del PR #3 señalaba filas inexistentes.
>
> `author_name` (`varchar(120)`, nullable) guarda el **nombre visible congelado al escribir**,
> para que la bitácora siga siendo legible cuando el autor ya no exista. Sólo el nombre: ni
> correo, ni teléfono, ni documento. Lo rellena un hook `creating` del modelo, no el
> controlador, para cubrir todos los caminos de escritura.
>
> Los modelos exponen `author_label`, que prefiere el usuario vivo, cae al nombre congelado y
> sólo entonces dice «Usuario eliminado».
>
> **Los archivos del bucket no se tocan:** `collectFilePaths()` nunca recogió adjuntos de
> ticket, así que antes desaparecía la fila y el objeto quedaba huérfano en S3.

Un ticket puede generar facturas de tipo `service_charge` mediante `invoices.ticket_id`.

**Desde la Fase 1** el ticket lleva las claves foráneas a los catálogos y `closed_at`.
La clave foránea es la **única** representación de estado, prioridad y categoría.

La transición se hizo en cuatro releases —R1 aditiva, R2 invierte la lectura, R2.5 deja de
escribir la copia, R3 elimina las columnas—, y el desdoblamiento no fue burocracia: el
despliegue arranca el contenedor nuevo mientras el viejo sigue sirviendo contra la misma
base. Ver [`RUNBOOK_DESPLIEGUE_R3_TICKETS.md`](RUNBOOK_DESPLIEGUE_R3_TICKETS.md).

> **Las cuatro están desplegadas en producción** desde el 2026-08-20, y el vocabulario del
> Anexo A (58 códigos) desde el PR #250. Verificado sobre `public` el 2026-08-23.

| Columna | Apunta a | Nota |
|---|---|---|
| `status_id`, `priority_id`, `category_id` | `ticket_status`, `ticket_priority`, `ticket_category` | Rellenadas por la migración y mantenidas al día por un hook `saving` del modelo |
| `symptom_id` | `ticket_symptom` | Nullable. Se captura en el alta y la edición desde el PR #251 |
| `suspected_cause_id`, `confirmed_cause_id` | **ambas** a `ticket_cause` | Comparten catálogo para poder medir si el diagnóstico sugerido acertó |
| `solution_id`, `result_id` | `ticket_solution`, `ticket_result` | Nullable |
| `closed_at` | — | Nace vacía incluso en tickets ya cerrados: no existe registro de cuándo se cerraron y rellenarla con `updated_at` sería inventar el dato |

Todas las FK son **`ON DELETE RESTRICT`**: perder una fila de catálogo dejaría un ticket
histórico sin poder decir en qué estado quedó.

#### Workflow de estados (2026-09-19)

`ticket_status` gana dos columnas y pasa de 4 filas a 22.

| Columna | Tipo | Para qué |
|---|---|---|
| `flow_category` | `varchar(20)` NN, default `legacy` | `main` (los 9 del flujo) · `auxiliary` (los 9 auxiliares) · `legacy` (los 4 de antes) |
| `legacy_code` | `varchar(30)` NULL | A cuál de los 4 viejos equivale. **No es una FK**: es un código estable |

**Los 18 estados salen literales de la Solicitud Maestra §7**, «Ciclo de vida requerido».
El documento no asigna código técnico a ninguno —igual que no se lo asignó a las subcausas del
Anexo A—, así que los códigos se derivan del nombre en snake_case sin tildes.

| Flujo (§7, diagrama) | code | peso | equivale a |
|---|---|---|---|
| RADICADO | `radicado` | 100 | `open` · **estado inicial** |
| EN CLASIFICACIÓN | `en_clasificacion` | 110 | `open` |
| EN DIAGNÓSTICO REMOTO | `en_diagnostico_remoto` | 120 | `in_progress` |
| ASIGNADO | `asignado` | 130 | `in_progress` |
| VISITA PROGRAMADA *(cuando aplique)* | `visita_programada` | 140 | `in_progress` |
| EN INTERVENCIÓN | `en_intervencion` | 150 | `in_progress` |
| SERVICIO RESTABLECIDO | `servicio_restablecido` | 160 | `resolved` · sella `resolved_at` |
| EN OBSERVACIÓN *(opcional)* | `en_observacion` | 170 | `resolved` |
| CERRADO | `cerrado` | 180 | `closed` · terminal, sella `closed_at` |

| Auxiliares (§7) | code | peso | equivale a |
|---|---|---|---|
| Pendiente del cliente | `pendiente_cliente` | 200 | `in_progress` |
| Pendiente de material | `pendiente_material` | 210 | `in_progress` |
| Pendiente de tercero | `pendiente_tercero` | 220 | `in_progress` |
| Pendiente de infraestructura | `pendiente_infraestructura` | 230 | `in_progress` |
| Asociado a incidente masivo | `asociado_incidente_masivo` | 240 | `in_progress` |
| Duplicado | `duplicado` | 250 | `closed` · terminal |
| No fue posible contactar | `no_fue_posible_contactar` | 260 | `in_progress` |
| Solución temporal | `solucion_temporal` | 270 | `resolved` |
| Reabierto | `reabierto` | 280 | `in_progress` |

> ⚠️ **RESTABLECIDO NO ES CERRADO.** El documento le dedica un recuadro: «Servicio
> restablecido registra el momento en que vuelve la conectividad; Cerrado significa que la
> causa, la acción, las pruebas finales, el resultado y la validación quedaron documentados.
> Deben existir timestamps separados». Por eso `servicio_restablecido` **no** es terminal y
> sella sólo `resolved_at`.

> **Los cuatro viejos no se renombran ni se borran.** `open`, `in_progress`, `resolved` y
> `closed` se quedan marcados como `legacy`, porque los tickets ya existentes apuntan a ellos
> por clave foránea y porque el **contrato del integrador está congelado** desde la R2: compara
> contra `open`. `/v1/partner` devuelve `COALESCE(legacy_code, code)`, así que sigue diciendo
> `open` mientras el panel dice «En clasificación».
>
> Las **estadísticas** cuentan por la misma equivalencia. Sin eso, el tablero habría quedado en
> cero el día del despliegue.

> **Las transiciones NO están en base de datos**, sino en `App\Support\TicketWorkflow`. Los
> catálogos viven en tablas porque son vocabulario que el ISP puede reetiquetar; una transición
> es una regla de negocio, no hay pantalla para administrarla, y **D-13** —quién administra los
> catálogos— sigue delegada sin resolver. Una tabla que nadie puede editar aparenta ser
> configurable sin serlo. Se expone por `GET /support/{id}/transitions`.

### 4.15a `support_ticket_history` — auditoría inalterable

Añadida por el PR #3 para el requisito **F1-17**, cuyo criterio es literal: «cada cambio debe
conservar fecha/hora, usuario o aplicación, estado anterior/nuevo, campo modificado y valores
anteriores/nuevos. La auditoría no debe ser editable desde la operación ordinaria».

| Columna | Nota |
|---|---|
| `tenant_id` | Estampado desde el ticket, no desde la sesión. Permite filtrar sin join |
| `support_ticket_id` | FK **RESTRICT** (PR A, 2026-08-27). La base **rechaza** borrar un ticket que tenga historial. Antes era `CASCADE`, y con el endpoint de borrado vivo eso destruía la auditoría junto con el ticket |
| `actor_user_id` | FK **SET NULL**. `NULL` = lo hizo el sistema. Dar de baja a un empleado no puede borrar la auditoría de lo que hizo |
| `event_type` | `ticket_created`, `status_changed`, …, `note_added`, `attachment_added`, `charge_created`. Desde KAN-129 R2b: `duplicate_linked`, `incident_linked`, `incident_unlinked`, `restored_by_incident`, `affected_services_changed` |
| `field` | Campo afectado; `NULL` en eventos que no son cambio de campo |
| `old_value` / `new_value` | **Código estable** (`open`, `S02`, `AC07`), nunca id interno. Para `staff_id` va el id, que sí es la identidad |
| `metadata` | JSON. Etiqueta del momento, nombre del archivo, id de la nota. **Nunca** rutas de almacenamiento, credenciales ni datos personales de más |
| `source` | `web`, `api`, `import`… o `system` cuando no hubo actor humano |

**Es append-only, y se hace cumplir en el modelo:** `SupportTicketHistory` lanza en
`updating` y `deleting`, y no existen rutas de edición ni de borrado. No se usó un trigger de
PostgreSQL porque la suite corre también sobre SQLite y una garantía que sólo existe en un
motor da falsa cobertura — el mismo razonamiento que llevó a sincronizar catálogos en el
modelo y no con trigger en la R2.

`updated_at` existe por convención de la tabla pero por construcción nunca difiere de
`created_at`: si difirieran, alguien habría editado el histórico.

**El ticket tampoco se puede borrar, y eso se hace cumplir en dos sitios** (PR A):

| Capa | Qué hace |
|---|---|
| Aplicación | `DELETE /api/support/{id}` responde **403** sin tocar la base, y `SupportTicket` lanza en `deleting`, lo que cubre cualquier camino de Eloquent —controlador, comandos, jobs, acciones masivas futuras— |
| Base de datos | `ON DELETE RESTRICT` sobre `support_ticket_id`, que es lo único que cubre un `where(...)->delete()` sin Eloquent |

La razón es conservar el **expediente y su auditoría**. El requerimiento del cliente trata el
ticket como un expediente que se revisa «sin alterar», cuyos «estados y timestamps se conservan
sin sobrescritura», y del que ISPwash es «el único expediente y consecutivo oficial». Un
borrado en cascada del historial contradecía de frente el «historial inalterable» que esta
misma tabla entrega.

Consecuencia aceptada a conciencia: una supresión legítima —por ejemplo por ley de datos
personales— exigirá borrar primero el historial, de forma explícita y autorizada. Eso es la
finalidad, no un obstáculo.

**`tenant_id` conserva `ON DELETE CASCADE`**: dar de baja a un ISP se lleva su auditoría.
Probablemente sea lo correcto para una baja, pero es una decisión **distinta y pendiente**, y
el PR A la documentó sin tomarla. Ver
[`cliente/CNO/DISENO_PERMISOS_Y_ARCHIVADO.md`](cliente/CNO/DISENO_PERMISOS_Y_ARCHIVADO.md).

**`actor_user_id` conserva `ON DELETE SET NULL`**: si se elimina un usuario, el evento
sobrevive y sólo pierde el vínculo con la persona. El **hecho histórico se mantiene** — dar de
baja a un empleado no puede borrar la auditoría de lo que hizo. El nombre legible del momento
queda además congelado en `metadata`, así que el evento sigue siendo legible sin el usuario.

**Por qué no `audit_logs`:** aquélla guarda el modelo entero como JSON —consultar por campo
obliga a recorrerlo, y los operadores JSON de PostgreSQL no existen en SQLite—, vive tras el
permiso `view_audit_log` de administración cuando el historial lo tiene que ver quien atiende
el ticket con `view_support`, y su clave es `model_type`+`model_id` sin FK al ticket. Se
sigue el patrón de `sectorial_history`.

### 4.15c `ticket_intervention` — visitas y atenciones remotas

Añadida por el **PR F1** para el requisito **F1-08**. La § 14 de la Solicitud Maestra lo pide
literal: «Un ticket puede tener múltiples intervenciones. Cada una debe registrar fecha/hora,
tipo remoto o presencial, técnico, diagnóstico encontrado, acción, materiales, equipos
retirados/instalados, evidencia, resultado y siguiente paso.»

Materiales y equipos **no** están aquí: son el PR F3, y dependen de la decisión **D-14** sobre
si mover o no el kardex de inventario.

| Columna | Nota |
|---|---|
| `tenant_id` | Estampado desde el ticket, como en `support_ticket_history`. Permite filtrar sin join |
| `support_ticket_id` | FK **RESTRICT**. El ticket no se borra (PR A); si alguien lo intentara, la base debe negarse antes que llevarse el expediente |
| `sequence` | El «Número» de la § 14, correlativo **por ticket**. Único junto a `support_ticket_id` |
| `kind` | `remoto` \| `presencial`. Los dos únicos que nombra el documento (decisión **S-2**) |
| `technician_id`, `assistant_id` | FK **SET NULL**. Un acompañante por intervención (decisión **S-3**) |
| `technician_name`, `assistant_name` | Nombre **congelado** al registrar, patrón `author_name` de H-6. Dar de baja al técnico no deja la visita sin autor |
| `started_at`, `finished_at` | `finished_at` `NULL` = en curso. Es además el **cerrojo de edición** |
| `finding`, `action_taken`, `outcome`, `next_step` | Hallazgo, acción, resultado y próximo paso, en texto |
| `created_by` | FK **SET NULL** |

**Índices:** `UNIQUE(support_ticket_id, sequence)` · `UNIQUE(id, support_ticket_id)` ·
`INDEX(tenant_id, support_ticket_id)`.

El segundo único no es redundante: existe para que `support_ticket_attachment` pueda declarar
una **clave foránea compuesta** contra él. Ver 4.15d.

#### No tiene `deleted_at`, y no es un olvido

El ticket sí usa `SoftDeletes`, porque archivar un expediente entero es una operación de
negocio reversible y auditada (PR C). Una intervención es otra cosa: el registro de que
alguien fue, miró y actuó. Un borrado blando aquí sería una puerta trasera — bastaría marcar
la fila para que la visita desapareciera del expediente sin que el histórico lo contara, y el
§ 15.10 lo prohíbe: «El cierre no debe borrar la causa sospechada, **las intervenciones** ni
los estados anteriores».

Tampoco hay borrado físico: no existe endpoint, y el modelo bloquea `deleting`.

La corrección va por otro camino:

| `finished_at` | Estado | Qué se puede hacer |
|---|---|---|
| `NULL` | En curso | Editar directamente |
| Lleno | Finalizada | **No se edita.** Hay que reabrirla con motivo de 10–500 caracteres, lo que deja `intervention_reopened` en el historial |

### 4.15d Evidencia enlazada a la intervención

El PR F1 añade tres columnas **nullable** a `support_ticket_attachment`, y no una tabla de
evidencias aparte: el archivo ya vive en el bucket privado y ya se sirve por un endpoint que
comprueba tenant y ticket. Duplicarlo daría dos copias del mismo byte y dos sitios donde
comprobar permisos.

| Columna | Nota |
|---|---|
| `intervention_id` | La «intervención relacionada» de la § 14. `NULL` es válido: la evidencia que manda el cliente al abrir el ticket no pertenece a ninguna visita |
| `evidence_type` | El «Tipo». Texto libre: la § 14 los enumera en prosa sin asignarles código, igual que las subcausas del Anexo A.2 — criterio ya cerrado por el cliente en **D-06** |
| `description` | La «descripción» |

**Clave foránea COMPUESTA** `(intervention_id, ticket_id)` → `ticket_intervention (id,
support_ticket_id)`, con `ON DELETE RESTRICT`.

Con una foránea simple, nada impediría colgar una evidencia del ticket 10 de una intervención
del ticket 77, y el aislamiento dependería de que ningún `where` se olvide. Esta tabla es
justo donde eso más duele: **no tiene `tenant_id`** —lo deriva del ticket— así que un enlace
cruzado no sólo mezclaría expedientes, podría cruzar ISPs.

**Diferencia por motor:** la foránea se crea **sólo en PostgreSQL**. SQLite no admite añadir
una foránea a una tabla existente con `ALTER TABLE`; allí la garantía la aportan el índice
único y la validación del servicio, y el test correspondiente se salta con un mensaje
explícito. Verificado contra PostgreSQL 18.3: el enlace cruzado se rechaza.

`file_path` pasó además a `$hidden` en el modelo. Es la ruta interna del bucket, no le sirve a
nadie del otro lado —el archivo se pide por `url` / `download_url`, que pasan por el endpoint
autenticado— y publicarla describe la organización del almacenamiento a quien no tiene por qué
conocerla.

### 4.15e `ticket_measurement` — mediciones técnicas estructuradas

Añadida por el **PR F2** para el requisito **F1-09**. El § 12 de la Solicitud Maestra pide,
literal: «Cada medición debe guardar **tipo de prueba, resultado, unidad, fecha/hora, origen y
fase**. Los resultados no deben quedar únicamente en observaciones.»

Las seis están aquí una a una.

| Columna | Nota |
|---|---|
| `tenant_id` | Estampado desde el ticket, como en `support_ticket_history` y `ticket_intervention` |
| `support_ticket_id` | FK **RESTRICT**: el ticket no se borra, y si alguien lo intentara la base debe negarse antes que llevarse las mediciones |
| `intervention_id` | De qué visita salió, si salió de una. **NULL es normal**: el diagnóstico remoto inicial se toma antes de que exista ninguna intervención |
| `test_type` | **Texto libre.** Ver abajo |
| `value` | **Texto, no número.** Ver abajo |
| `unit` | Nullable: «conectado» no tiene unidad |
| `measured_at` | Cuándo se tomó, que no es cuándo se registró |
| `source` | El «origen» del § 12: CPE, OLT, RADIUS, manual… |
| `phase` | `inicial` \| `seguimiento` \| `final` |
| `recorded_by`, `recorded_by_name` | Quién la tomó, con el nombre **congelado** (patrón H-6) |

**Índices:** `(tenant_id, support_ticket_id)` · `(support_ticket_id, phase)`.

El segundo sostiene la regla de cierre: «¿tiene este ticket alguna medición final?» se
consulta en cada propuesta, en cada cierre y en cada carga del detalle.

#### `test_type` es texto libre, y es deliberado

El § 12 enumera las mediciones en prosa y por tecnología —«RSSI; SNR; CCQ; ruido; Tx/Rx…»—
**sin asignarles código**, exactamente como el Anexo A.2 hace con las subcausas. El cliente
cerró ese criterio el 11/09/2026 (**D-06**): mantenerlas como referencia y no crear códigos
individuales.

Las listas del documento viajan como **sugerencias** en `App\Support\TicketMeasurements` y
alimentan un `<datalist>`; no son valores seleccionables ni códigos de catálogo.

#### `value` es texto, no decimal

Los ejemplos del § 13 mezclan los dos tipos en la misma frase: «PPPoE conectado; RSSI –76 dBm;
CCQ 54 %; latencia 104 ms». Forzar `decimal` obligaría a partir la medición en dos tablas o a
perder «PPPoE conectado», que es una medición tan válida como las otras. El requerimiento pide
«resultado», no «valor numérico».

#### Clave foránea compuesta, esta vez en los dos motores

`(intervention_id, support_ticket_id)` → `ticket_intervention (id, support_ticket_id)`, con
`ON DELETE RESTRICT`. Impide que una medición del ticket 10 cuelgue de una intervención del
ticket 77.

A diferencia de la del PR F1 sobre `support_ticket_attachment` —que sólo existe en PostgreSQL
porque allí hubo que añadirla con `ALTER TABLE` a una tabla ya creada, cosa que SQLite no
admite— **ésta funciona en ambos motores**: la tabla nace con ella.

#### Sin `deleted_at`

Por lo mismo que `ticket_intervention`, y con un motivo adicional: el § 15.5 convierte la
medición final en **requisito de cierre**. Poder esconderla —aun blandamente— equivaldría a
poder saltarse el requisito sin que constara. No hay endpoint de borrado y el modelo bloquea
`deleting`.

Corregir sí se puede, mientras el ticket no esté cerrado, y cada corrección deja
`measurement_updated` en el historial con el valor anterior y el nuevo.

### 4.15f La justificación de la medición final ausente

Dos columnas nullable sobre `support_ticket`, añadidas por el PR F2:

| Columna | Nota |
|---|---|
| `final_test_waiver_reason` | Código de la lista **cerrada** de `TicketMeasurements::razonesSinPruebaFinal()` |
| `final_test_waiver_note` | La justificación en texto, obligatoria junto a la razón |

El § 15.5 exige «prueba final **o** justificación de por qué no fue posible», y el § 13
precisa cómo: «el usuario deberá **seleccionar una razón y escribir la justificación**».
Nótese la conjunción — son dos campos, no uno.

**Viven en `support_ticket` y no en `ticket_measurement`** porque describen la **ausencia** de
una medición. Una fila en la tabla de mediciones que dijera «aquí no hay medición» sería una
contradicción, y rompería la consulta que sostiene la regla: «¿existe alguna fila con
`phase = final`?» pasaría a tener que distinguir filas reales de filas-marcador. Es el mismo
criterio por el que `no_charge_reason` vive en el ticket.

Nullable las dos: lo normal es cerrar **con** medición final. La regla que las exige vive en
el controlador de cierre, no en un `NOT NULL` que habría roto todos los tickets ya cerrados.

**La lista de razones la define el equipo, no el documento.** El § 13 pide «seleccionar» —es
decir, lista cerrada— pero en ninguna sección la enumera. Se compuso con vocabulario que el
documento ya usa (R14, R15, S09, § 7 y la familia NF del Anexo A.2), más `otro`, que el § 15.8
exige que siempre pida explicación. Queda registrada como **D-16** para que el cliente la
confirme.

### 4.15b Catálogos del ticket

Siete tablas con un núcleo común: `code` (estable e **inmutable**), `label` (visible y
editable), `description`, `weight`, `valid_from`, `valid_until`, `revision`.

No hay columna `is_active`: vigente se define una sola vez como
`valid_from <= now() AND (valid_until IS NULL OR valid_until > now())`.

| Tabla | Alcance | Columnas propias |
|---|---|---|
| `ticket_status` | Global estricto | `is_initial`, `is_terminal`, `stamps_resolved_at`, `stamps_closed_at` |
| `ticket_priority` | Global estricto | `sla_response_hours`, `sla_resolution_hours` (nullable, inertes hasta la fase de SLA) |
| `ticket_category` | Global estricto | `is_integration_visible` — sólo `technical` viaja al integrador |
| `ticket_result` | Global estricto | — |
| `ticket_symptom` | Base global + tenant | `category_id` → `ticket_category` |
| `ticket_cause` | Base global + tenant | `group_code` (red, abonado, energia, externo) |
| `ticket_solution` | Base global + tenant | — |

En los tres extensibles, `tenant_id NULL` = fila de plataforma (visible para todos);
un valor = vocabulario propio de ese ISP. La unicidad **no** se puede expresar con un
`UNIQUE(tenant_id, code)`, porque en SQL `NULL` nunca es igual a `NULL` y dos filas
globales podrían compartir código. Se resuelve con dos índices parciales disjuntos:
`(code) WHERE tenant_id IS NULL` y `(tenant_id, code) WHERE tenant_id IS NOT NULL`.

`ticket_status` lleva además un índice parcial único sobre `is_initial` que garantiza que
exista **exactamente un** estado inicial.

`ticket_catalog_version`: una fila por catálogo (`catalog` PK, `version`, `updated_at`).
Sube en cada alta, retiro o reetiquetado.

**`ticket_subjects` — asuntos frecuentes** (migración `2026_10_11_000001`). No sigue el
modelo de los siete de arriba, a propósito: es vocabulario **propio de cada ISP** (no hay
filas de plataforma), sin código estable que un integrador pueda conocer, y lo administra el
ISP desde la pantalla de Soporte con `ticket_manage_catalogs`.

| Columna | Tipo | Nulo | Descripción |
|---|---|---|---|
| `id` | bigint | NN | **PK** |
| `tenant_id` | bigint | NN | **FK** → `tenant.id` (CASCADE) |
| `name` | varchar(120) | NN | Nombre visible. **UNIQUE(`tenant_id`, `name`)**; el controlador además rechaza duplicados que sólo cambian mayúsculas |
| `sort_order` | integer | NN | Orden del desplegable (default 0; los nuevos van al final) |
| `is_active` | boolean | NN | `false` = retirado: deja de ofrecerse pero sus tickets siguen agrupados bajo él |

`support_ticket.subject_id` (bigint null, **FK** → `ticket_subjects.id` **SET NULL**, con
índice) dice qué asunto del catálogo se eligió. NULL = asunto escrito a mano («Otro…») o
ticket anterior al catálogo. `support_ticket.subject` (el texto) **se conserva**: al elegir
del catálogo se le copia el nombre, y renombrar después el asunto no reescribe los tickets
viejos. El filtro va por `subject_id`, así que siguen agrupados. Un asunto que usan tickets
—archivados incluidos— no se puede borrar (409): se desactiva.

### 4.16 Inventario

| Tabla | Columnas |
|---|---|
| `inventory_stock` | `brand`, `model`, `desc` ⚠️(**tipo `date`**, ver §8), `price` numeric(10,2), `is_serialized`, `unit`, **`quantity_decimals`** tinyint (0–2, default 2), `tenant_id` |
| `inventory_provider` | `name`, `email`, `phone`, `addr`, `city`, `identification`, `advisor_*` |
| `inventory_branch` | `name`, `dir`, `numero` varchar(30) — **texto, no entero** (ver nota abajo) |
| `inventory_device` | `stock_id`, `provider_id`, `branch_id`, `user_id`, `customer_id`, `status`, `serial`, `mac` |
| `inventory_balances` | `stock_id`, `holder_type`, `holder_id`, `quantity` numeric(12,2) |
| `inventory_movements` | `stock_id`, `device_id`, `device_serial`, `type` varchar(20) (`entrada`, `traspaso`, `instalacion`, `devolucion`, `baja`, **`ajuste`** desde 2026-11-26), `quantity`, `from_type`/`from_id`, `to_type`/`to_id`, `installation_id`, `support_ticket_id`, `customer_id`, `notes`, `created_by`, `created_at` |
| `installation_equipment` | `installation_id`, `stock_id`, `device_id`, `quantity`, `unit_price`, `source_type`/`source_id`, `notes`, `created_by`, **`client_request_id`** varchar(64) nulable, **`after_signature`** bool default false (2026-11-13), **`late_reason`** varchar(255) nulable (2026-11-13) |
| `inventory_units` (2026-11-13) | `tenant_id` (FK `tenant`, CASCADE), **`name`** varchar(20), **`decimals`** tinyint default 0 · `unique(tenant_id, name)` |
| `installation_planned_items` (2026-09-30) | `installation_id`, `stock_id` (nullable), **`label`** varchar(255), **`unit`** varchar(20), **`is_serialized`** bool, `quantity` numeric(12,2), `notes` varchar(255), `created_by`, `tenant_id` |
| `ticket_equipment` | `ticket_id`, `stock_id`, `device_id`, **`direction`** (`out`/`in`), `quantity`, `unit_price`, `source_type`/`source_id`, `notes`, `created_by`, **`reversed_at`**, `reversed_by`, `reversed_by_name`, `reversal_reason`, **`client_request_id`** varchar(64) nulable |

> **`inventory_movements.type = 'ajuste'`** (2026-11-26, **sin migración**: la columna es un
> `varchar(20)` sin restricción de valores). Es la corrección de una entrada de material digitada
> de más: sale del saldo del custodio hacia `to_type = 'scrap'`, igual que una `baja`, pero no es
> una pérdida. Separarlas evita que un error de digitación cuente como material dañado o perdido.
> La lista de tipos vive en `InventoryMovement::TYPES`; una prueba exige que la pantalla de
> Movimientos ofrezca y rotule todos.
>
> **`installation_equipment.after_signature`** (migración `2026_11_13_000001`) marca la línea
> registrada con la orden ya firmada —lo que el técnico no alcanzó a cargar—, y `late_reason` dice
> por qué. Sólo las escribe `InstallationEquipmentController` (no están en `$fillable`). Todas las
> filas anteriores quedan en `false`: hasta esa fecha no había forma de registrar después de firmar.
>
> **`inventory_units`** (migración `2026_11_13_000002`, P-92) es la lista de unidades **propias**
> de cada empresa. Las básicas (`unidad`, `metro`, `rollo`, `caja`, `paquete`) no se guardan: las
> agrega `InventoryUnit::catalog()`. `inventory_stock.unit` sigue guardando el **nombre** de la
> unidad (no hay FK): el catálogo es la lista de nombres válidos. El backfill copió a cada empresa
> las unidades no básicas que ya usaban sus productos «por cantidad» (una fila por nombre sin
> distinguir mayúsculas, con el mayor `quantity_decimals` de quienes la usaban).

> **`installation_planned_items` es el PLAN, no el consumo** (migración
> `2026_09_30_000001`). No pasa por el ledger, no descuenta ni reserva, y admite cantidades
> mayores que el saldo. `label`, `unit` e `is_serialized` se copian del producto al crear la línea
> y no se vuelven a tocar: renombrar o borrar el producto (`stock_id` → NULL) no cambia lo
> planificado. Borrar la orden borra su plan (CASCADE), pero una orden con líneas en
> `installation_equipment`, firmada o facturada ya no se puede borrar (P-69, bloqueo en
> `CustomerInstallationController::destroy` y en el `deleting` del modelo). Las órdenes
> anteriores conservan su texto libre en `customer_installations.equipment`; no se migraron al
> plan porque ese texto no identifica productos con fiabilidad.

> **`ticket_equipment` no es una copia de `installation_equipment`.** Existe aparte porque la
> visita de soporte mueve inventario en **dos sentidos** y la instalación sólo en uno:
>
> - `direction = 'out'` → salió del inventario y quedó en casa del cliente.
> - `direction = 'in'` → volvió de casa del cliente al inventario (el router viejo del cambio).
>
> `source_type`/`source_id` es el custodio interno del **otro extremo**: de dónde salió cuando
> es `out`, a dónde volvió cuando es `in`. Sin eso, deshacer una línea no sabría a quién
> devolverle la existencia. En un retiro admite además **`scrap`**, que no es un custodio sino
> la baja: el equipo volvió quemado y no vuelve a circular (`inventory_device.status` pasa a
> `retired` y el kardex escribe `baja`). Distinguirlo no es un matiz — un aparato muerto
> devuelto a bodega cuenta como disponible.
>
> `unit_price` congela el precio del catálogo al momento de la visita —para que el ticket de
> ayer no cambie de costo si mañana sube el router— y va **NULL en las líneas `in`**: un retiro
> no se cobra, y dejar ahí un precio invitaría a arrastrarlo al cargo del ticket.
>
> **No lleva `unique` sobre `device_id`,** a diferencia de `installation_equipment`: un mismo
> equipo entra y sale varias veces a lo largo de su vida y cada paso es una fila. El invariante
> real —un equipo físico no está en dos casas a la vez— lo sostiene `inventory_device.status`,
> que es una sola fila por aparato, y lo aplica `InventoryLedger`.

> **Una línea de `ticket_equipment` no se borra nunca.** Deshacer un movimiento no lo borra: lo
> **revierte**. `reversed_at` marca la línea, `reversed_by` + `reversed_by_name` congelan quién
> y `reversal_reason` guarda el motivo, que es obligatorio. La fila **se queda y se sigue
> mostrando** en la hoja del ticket, tachada.
>
> **No hay `deleted_at`, y no es un olvido.** `SoftDeletes` ocultaría la línea de toda consulta
> por omisión, que es justo lo contrario de lo que se busca: un aparato que cambió de manos
> tiene que constar en el expediente aunque el movimiento se deshiciera. Misma decisión que
> `ticket_intervention` (§ 77). El modelo bloquea `deleting` con una excepción.
>
> `reversed_by` es **`SET NULL`**: dar de baja a un empleado no puede borrar el rastro de lo que
> hizo, y por eso el nombre va congelado al lado.

> **El invariante «un equipo no está en dos casas a la vez» NO vive en un `unique`.** Vive en
> `inventory_device.status` + `customer_id`, que es **una fila por aparato**, y lo comprueban las
> cuatro rutas del ledger que pueden dejar un equipo en un cliente: `transferDevice`,
> `assignDeviceToInstallation`, `assignDeviceToTicket` y `reverseTicketLine`. El
> `unique(device_id)` de `installation_equipment` decía algo más fuerte —«un equipo no aparece
> en dos hojas **nunca**»— y se relajó a índice normal (`2026_09_23_000003`), porque la hoja
> vieja se conserva como historia cuando el equipo se retira por un ticket. Ver P-55, resuelto.

> **`installation_equipment.device_id` dejó de ser único el 2026-09-23.** La restricción decía
> «un equipo no puede estar instalado en dos casas a la vez» pero la implementaba como «un
> equipo no puede aparecer en dos hojas nunca». Mientras la única forma de devolver algo fue
> borrar la línea de la hoja, las dos frases coincidían; con el retiro desde un ticket ya no.
> El equipo se retira —y la hoja vieja se queda como historia, que es lo correcto— y al
> reinstalarlo en otro cliente el INSERT chocaba contra el unique, dejando el aparato inservible
> para el resto de su vida útil. Hoy es un índice normal (migración `2026_09_23_000003`).

> **`inventory_branch.numero` es texto a propósito.** Nació como `integer` (int4, tope
> 2.147.483.647) y **todo celular colombiano lo desborda**: 3001234567 es 3.001.234.567. La
> interfaz llama al campo «Número» sin más, así que la gente escribía ahí el teléfono de la
> sucursal y guardar reventaba con `SQLSTATE[22003]` — un 500 que en pantalla sólo decía «No se
> pudo guardar». Corregido a `varchar(30)` el 2026-09-09 (migración
> `2026_09_09_000001`). Como texto conserva indicativo, separadores y ceros a la izquierda.
> **No volver a declararlo numérico**: un teléfono no es una cantidad, y nada en el código lo
> ordena ni lo compara.

**Cómo se cuenta cada cosa.** `inventory_stock.is_serialized` divide el catálogo en dos
mundos que no se mezclan:

- **Serializado** (LDF, router, ONU): una fila de `inventory_device` por aparato. Dónde está lo
  dice `status` — `stock` (en `branch_id`), `assigned` (lo tiene `user_id`), `installed` (en casa
  de `customer_id`), `retired` (baja). Antes de esta columna, un equipo con `user_id` y
  `branch_id` llenos era ambiguo y no existía forma de decir "ya está instalado".
- **Por cantidad** (RJ45, cable, platos): sin filas por unidad; un saldo por custodio en
  `inventory_balances`. El custodio es polimórfico (`holder_type` + `holder_id`, NOT NULL, sin FK)
  porque el índice único `(tenant_id, stock_id, holder_type, holder_id)` es lo que impide saldos
  duplicados — con columnas nulables PostgreSQL considera distintos dos NULL y el índice no
  serviría.

`inventory_movements` es el **kardex append-only**: nunca se actualiza ni se borra una fila; un
movimiento equivocado se corrige con el contrario. `device_serial` duplica el serial a propósito
para que la traza sobreviva al borrado del equipo. Todo lo escribe `InventoryLedger` y sólo él.

> **Precisión y reenvío (2026-10-10, `2026_10_10_000001` y `_000002`).**
> `inventory_stock.quantity_decimals` dice cuántos decimales admite la cantidad de un producto
> por cantidad (0 = piezas enteras, 2 = metros con centímetros; nunca más de 2 porque saldos y
> kardex son `decimal(12,2)`). La migración deja **2** por default —lo que se aceptaba antes— y
> sólo pasa a **0** los no serializados cuya unidad es vacía o de pieza (`unidad`, `und`, `pieza`…)
> **y** que no tienen ninguna cantidad fraccionaria en `inventory_balances` ni en
> `inventory_movements`. La exige `InventoryLedger` en entradas, traspasos y consumos.
>
> `client_request_id` en `installation_equipment` y `ticket_equipment` es la clave de
> idempotencia del registro, con `unique(tenant_id, client_request_id)`
> (`installation_equipment_client_request_unique`, `ticket_equipment_client_request_unique`).
> NULL en las líneas anteriores y en clientes que no la mandan; PostgreSQL y SQLite admiten
> varios NULL en un índice único.
>
> `customer_installations.sheet.cable_meters` deja de escribirse: el valor que ya estaba se
> conserva como histórico; el cable actual se calcula de `installation_equipment`.

### 4.17 Tráfico y falla masiva

`traffic_samples`: `router_id`, `rx_bytes`, `tx_bytes`, `rx_counter`, `tx_counter`,
`sampled_at`. Muestreo cada 5 min; se poda a 30 días.

`traffic_daily`: `router_id`, `day`, `rx_bytes`, `tx_bytes`. **UK** `(router_id, day)`.
Agregado permanente.

`router_outage_events`: **append-only** (`timestamps = false`, sólo `created_at`).
`type` ∈ {`outage`, `restored`}, `affected_count`, `created_by`. Índices por
`(router_id, id)` y `(tenant_id, id)` para el consumo por **cursor de id** desde Converza.

### 4.18 Otras

| Tabla | Descripción |
|---|---|
| `expenses` | `expense_category_id`, `user_id` (beneficiario), `created_by`, `inventory_movement_id` (**UK**, nullable — el movimiento que lo originó si lo creó el inventario), `expense_date`, `amount`, `description`, `notes`, `status` (`activo`\|`anulado` — **no hay borrado físico**) |
| `expense_categories` | `name` por tenant |
| `bulk_provision_runs` | **PK uuid**. `status`, `total`, `processed`, `success_count`, `fail_count`, `pppoe_skipped_count`, `results` (json), `finished_at` |
| `audit_logs` | `user_id`, `action`, `model_type`, `model_id`, `old_values`/`new_values` (json), `ip_address`, `user_agent` |
| `help_categories` / `help_articles` | Centro de ayuda: `title`, `content`, `tips`, `is_published`, `display_order`. **Globales, sin `tenant_id`**: el contenido es del producto, lo ven todos los ISP. Se pueblan por dos caminos: `HelpCenterSeeder` (borra y re-siembra, sólo `ispwatch_dev`) y migraciones de contenido idempotentes por título, que son las que llegan a producción — ver migración `2026_08_19_100000` |
| `role` | `name`, `code`, `permissions` (json array), `tenant_id` (`NULL` = rol global) |

> **`role.code` ya no autoriza nada (2026-11-26).** Hasta esa fecha el middleware `staff_profile`
> dejaba pasar las operaciones de ticket por `code ∈ {admin, staff}`; se eliminó (P-45) y sólo
> cuenta `role.permissions`. El `code` lo siguen leyendo los backfills de permisos y
> `permissions:sync` para saber a qué rol canónico corresponde cada fila. La migración de datos
> `2026_11_26_000001_grant_ticket_charge_to_staff_roles` (sin cambio de esquema) añadió
> `ticket_charge` a los roles `admin`/`staff` sin comodín, que eran quienes cobraban; es
> idempotente y su `down()` lo retira de todos. **Correrla antes de desplegar el código.**
>
> `2026_11_26_000002_grant_view_own_inventory_to_technician_roles` (también sólo datos) añadió
> `view_own_inventory` («Ver sólo mis equipos», § 138) a los roles `technician` sin comodín. No le
> quita a nadie `view_inventory`: que un técnico vea sólo lo suyo exige que su rol NO lo tenga, y
> eso lo decide cada ISP en Roles.

---

> ### Qué se borra al eliminar un cliente
>
> Las claves foráneas en cascada **no bastan**: no alcanzan a los objetos de S3 (la cascada
> ocurre dentro de PostgreSQL y nunca pasa por PHP), ni a la configuración del router, ni a las
> tres tablas que tienen columna de cliente pero no clave foránea. Por eso el borrado se
> orquesta en `App\Services\CustomerDeletionService` y no se delega al motor.
> Ver `BITACORA_TECNICA.md` § 19.

## 5. Llaves foráneas completas

| Tabla.columna | → Referencia | ON DELETE |
|---|---|---|
| `activity_log.tenant_id` | `tenant.id` | SET NULL |
| `activity_log.user_id` | `users.id` | SET NULL |
| `additional_services.tenant_id` | `tenant.id` | CASCADE |
| `audit_logs.user_id` | `users.id` | SET NULL |
| `billing.id_type` | `type_billing.id` | SET NULL |
| `billing.tenant_id` | `tenant.id` | SET NULL |
| `billing_action_logs.customer_id` | `users.id` | CASCADE |
| `billing_action_logs.invoice_id` | `invoices.id` | SET NULL |
| `billing_action_logs.router_id` | `router.id` | SET NULL |
| `billing_action_logs.tenant_id` | `tenant.id` | CASCADE |
| `customer_additional_services.additional_service_id` | `additional_services.id` | CASCADE |
| `customer_additional_services.assigned_by` | `users.id` | SET NULL |
| `customer_additional_services.customer_id` | `users.id` | **SET NULL** (P-43) |
| `customer_additional_services.tenant_id` | `tenant.id` | CASCADE |
| `customer_credits.created_by` | `users.id` | SET NULL |
| `customer_credits.customer_id` | `users.id` | **SET NULL** (P-43) |
| `customer_credits.from_payment_id` | `payments.id` | SET NULL |
| `customer_credits.tenant_id` | `tenant.id` | CASCADE |
| `customer_credits.to_invoice_id` | `invoices.id` | SET NULL |
| `customer_documents.customer_id` | `users.id` | CASCADE |
| `customer_profile.olt_id` | `sectorial.id` | SET NULL |
| `customer_profile.router_id` | `router.id` | **RESTRICT** en PostgreSQL desde `2026_10_05_120000` (KAN-55); SET NULL en SQLite. Para borrar un router con solo bajas, `RouterController::destroy(force)` las suelta antes en la misma transacción |
| `customer_profile.sectorial_id` | `sectorial.id` | SET NULL |
| `customer_profile.service_id` | `service_plan.id` | SET NULL |
| `customer_profile.user_id` | `users.id` | CASCADE |
| `document_templates.tenant_id` | `tenant.id` | CASCADE |
| `document_templates.updated_by` | `users.id` | SET NULL |
| `expense_categories.tenant_id` | `tenant.id` | CASCADE |
| `expenses.created_by` | `users.id` | SET NULL |
| `expenses.expense_category_id` | `expense_categories.id` | SET NULL |
| `expenses.tenant_id` | `tenant.id` | CASCADE |
| `expenses.user_id` | `users.id` | SET NULL |
| `help_articles.category_id` | `help_categories.id` | CASCADE |
| `inventory_branch.tenant_id` | `tenant.id` | SET NULL |
| `inventory_device.branch_id` | `inventory_branch.id` | SET NULL |
| `inventory_device.provider_id` | `inventory_provider.id` | SET NULL |
| `inventory_device.stock_id` | `inventory_stock.id` | SET NULL |
| `inventory_device.tenant_id` | `tenant.id` | SET NULL |
| `inventory_device.user_id` | `users.id` | SET NULL |
| `inventory_device.customer_id` | `users.id` | SET NULL |
| `inventory_balances.stock_id` | `inventory_stock.id` | CASCADE |
| `inventory_balances.tenant_id` | `tenant.id` | CASCADE |
| `inventory_movements.device_id` | `inventory_device.id` | SET NULL |
| `inventory_movements.stock_id` | `inventory_stock.id` | SET NULL |
| `inventory_movements.installation_id` | `customer_installations.id` | SET NULL |
| `inventory_movements.support_ticket_id` | `support_ticket.id` | SET NULL |
| `inventory_movements.customer_id` / `created_by` | `users.id` | SET NULL |
| `installation_equipment.installation_id` | `customer_installations.id` | CASCADE |
| `installation_equipment.device_id` | `inventory_device.id` | SET NULL (índice **no** único desde 2026-09-23) |
| `installation_equipment.stock_id` | `inventory_stock.id` | SET NULL |
| `installation_planned_items.installation_id` | `customer_installations.id` | CASCADE (el plan no mueve inventario) |
| `installation_planned_items.stock_id` | `inventory_stock.id` | SET NULL (etiqueta y unidad congeladas) |
| `installation_planned_items.tenant_id` | `tenant.id` | CASCADE |
| `installation_planned_items.created_by` | `users.id` | SET NULL |
| `ticket_equipment.ticket_id` | `support_ticket.id` | CASCADE |
| `ticket_equipment.device_id` | `inventory_device.id` | SET NULL |
| `ticket_equipment.stock_id` | `inventory_stock.id` | SET NULL |
| `ticket_equipment.tenant_id` | `tenant.id` | CASCADE |
| `ticket_equipment.created_by` | `users.id` | SET NULL |
| `ticket_subjects.tenant_id` | `tenant.id` | CASCADE |
| `inventory_provider.tenant_id` | `tenant.id` | SET NULL |
| `inventory_stock.tenant_id` | `tenant.id` | SET NULL |
| `invoice_carryovers.customer_id` | `users.id` | **SET NULL** (P-43) |
| `invoice_carryovers.from_invoice_id` | `invoices.id` | SET NULL |
| `invoice_carryovers.payment_id` | `payments.id` | SET NULL |
| `invoice_carryovers.tenant_id` | `tenant.id` | CASCADE |
| `invoice_carryovers.to_invoice_id` | `invoices.id` | SET NULL |
| `invoice_items.customer_additional_service_id` | `customer_additional_services.id` | SET NULL *(sólo en PostgreSQL)* |
| `invoice_items.invoice_id` | `invoices.id` | CASCADE |
| `invoice_types.tenant_id` | `tenant.id` | CASCADE |
| `invoices.customer_id` | `users.id` | **SET NULL** (P-43) |
| `invoices.installation_id` | `customer_installations.id` | SET NULL |
| `invoices.service_id` | `service_plan.id` | SET NULL |
| `invoices.tenant_id` | `tenant.id` | NO ACTION |
| `invoices.ticket_id` | `support_ticket.id` | SET NULL |
| `invoices.voided_by` | `users.id` | SET NULL |
| `ip_assignment.id_range` | `ip_range.id` | SET NULL |
| `ip_assignment.router_id` | `router.id` | SET NULL |
| `ip_range.tenant_id` | `tenant.id` | SET NULL |
| `payment_allocations.invoice_id` | `invoices.id` | CASCADE |
| `payment_allocations.payment_id` | `payments.id` | CASCADE |
| `payment_methods.tenant_id` | `tenant.id` | CASCADE |
| `payments.customer_id` | `users.id` | **SET NULL** (P-43) |
| `payments.installation_id` | `customer_installations.id` | **SET NULL** (KAN-124) |
| `payments.payment_method_id` | `payment_methods.id` | **SET NULL** (KAN-109) |
| `payments.tenant_id` | `tenant.id` | NO ACTION |
| `role.tenant_id` | `tenant.id` | CASCADE |
| `router.billing_router_id` | `billing.id` | SET NULL |
| `router.cut_type_id` | `cut_type.id` | SET NULL |
| `router.tenant_id` | `tenant.id` | NO ACTION |
| `router_ip_range.range_id` | `ip_range.id` | CASCADE |
| `router_ip_range.router_id` | `router.id` | CASCADE |
| `router_outage_events.created_by` | `users.id` | SET NULL |
| `router_outage_events.router_id` | `router.id` | CASCADE |
| `router_outage_events.tenant_id` | `tenant.id` | CASCADE |
| `sectorial.parent_id` | `sectorial.id` | SET NULL |
| `sectorial.tenant_id` | `tenant.id` | SET NULL |
| `sectorial_history.sectorial_id` | `sectorial.id` | CASCADE |
| `sectorial_history.tenant_id` | `tenant.id` | CASCADE |
| `sectorial_history.user_id` | `users.id` | SET NULL |
| `sectorial_note.sectorial_id` | `sectorial.id` | CASCADE |
| `sectorial_note.tenant_id` | `tenant.id` | CASCADE |
| `sectorial_note.user_id` | `users.id` | SET NULL |
| `sectorial_photo.sectorial_id` | `sectorial.id` | CASCADE |
| `sectorial_photo.tenant_id` | `tenant.id` | CASCADE |
| `sectorial_photo.user_id` | `users.id` | SET NULL |
| `service_plan.tenant_id` | `tenant.id` | SET NULL / NO ACTION *(duplicada)* |
| `service_plan.type_plan_id` | `type_plans.id` | SET NULL |
| `sessions.user_id` | `users.id` | NO ACTION |
| `staff_profile.user_id` | `users.id` | CASCADE |
| `support_ticket.sectorial_id` | `sectorial.id` | SET NULL |
| `support_ticket.staff_id` | `users.id` | SET NULL |
| `support_ticket.subject_id` | `ticket_subjects.id` | **SET NULL** — el texto del asunto vive en el propio ticket; borrar el asunto (sólo si nadie lo usa) no lo deja sin asunto |
| `support_ticket.archived_by` | `users.id` | SET NULL |
| `support_ticket.tenant_id` | `tenant.id` | SET NULL |
| `support_ticket.user_id` | `users.id` | SET NULL |
| `support_ticket_attachment.ticket_id` | `support_ticket.id` | CASCADE |
| `support_ticket_attachment.user_id` | `users.id` | **SET NULL** — la evidencia sobrevive a la baja del usuario; el nombre queda en `author_name` (H-6) |
| `support_ticket_history.tenant_id` | `tenant.id` | CASCADE — decisión documentada **pendiente**: dar de baja a un ISP se lleva su auditoría |
| `support_ticket_history.support_ticket_id` | `support_ticket.id` | **RESTRICT** — el borrado físico del ticket está bloqueado por aplicación y por base de datos (PR A) |
| `support_ticket_history.actor_user_id` | `users.id` | **SET NULL** — borrar al empleado no borra su auditoría |
| `support_ticket_message.ticket_id` | `support_ticket.id` | CASCADE |
| `support_ticket_message.user_id` | `users.id` | **SET NULL** — la nota sobrevive a la baja del usuario; el nombre queda en `author_name` (H-6) |
| `suspension_action_logs.customer_id` | `users.id` | CASCADE |
| `suspension_action_logs.router_id` | `router.id` | SET NULL |
| `traffic_daily.router_id` | `router.id` | CASCADE |
| `traffic_samples.router_id` | `router.id` | CASCADE |
| `user_services.service_plan_id` | `service_plan.id` | CASCADE |
| `user_services.user_id` | `users.id` | CASCADE |
| `users.role_id` | `role.id` | SET NULL |
| `users.sectorial_id` | `sectorial.id` | SET NULL |
| `users.service_id` | `service_plan.id` | SET NULL |
| `users.tenant_id` | `tenant.id` | SET NULL |

> ⚠️ `customer_documents.installation_id`, `customer_installations.*` y
> `prospects.converted_user_id` **no tienen FK declarada** en el esquema real, aunque sí
> índices. La integridad se mantiene sólo en la aplicación.

---

## 6. Índices

### Índices únicos de negocio (más allá de las PK)

| Índice | Tabla | Definición | Motivo |
|---|---|---|---|
| `unique_tenant_invoice_number` | `invoices` | `(tenant_id, number)` | Numeración segura ante concurrencia |
| `bal_unique_per_period` | `billing_action_logs` | `(tenant_id, customer_id, period_start, action)` | Un solo registro de resultado por cliente/periodo |
| `customer_profile_pppoe_username_router_unique` | `customer_profile` | **parcial**: `(router_id, pppoe_username)` `WHERE pppoe_username IS NOT NULL AND <> '' AND router_id IS NOT NULL` | Evita que RouterOS **sobrescriba en silencio** el secret de otro cliente |
| `customer_profile_ip_user_router_unique` | `customer_profile` | **parcial**: `(router_id, ip_user)` `WHERE ip_user IS NOT NULL AND <> '' AND router_id IS NOT NULL` | Dos clientes del mismo router no comparten IP (KAN-118). Antes sólo lo validaba la aplicación; una carrera entre dos guardados podía duplicarla. La misma IP sí puede repetirse en otro router. La migración aborta listando los duplicados si los hay |
| `inventory_device_tenant_serial_ci_unique` | `inventory_device` | **parcial y funcional**: `(tenant_id, LOWER(serial))` `WHERE serial IS NOT NULL AND <> ''` | `SN-001` y `sn-001` son el mismo equipo (KAN-100 · P-44). Funcional porque `=` distingue mayúsculas en PostgreSQL; parcial porque un rollo de cable no tiene serial |
| `inventory_device_tenant_mac_ci_unique` | `inventory_device` | **parcial y funcional**: `(tenant_id, LOWER(mac))` `WHERE mac IS NOT NULL AND <> ''` | Igual que el anterior, para la MAC |
| `payments_client_request_unique` | `payments` | `(tenant_id, client_request_id)` | Un reenvío del mismo formulario de recaudo (504, doble clic) no crea un segundo pago (KAN-128). Es la garantía ante dos peticiones simultáneas: la que pierde revierte y responde con el pago ganador. Admite varios `NULL` (pagos sin clave) |
| `router_name_tenant_id_unique` | `router` | `(name, tenant_id)` | |
| `sectorial_name_tenant_id_unique` | `sectorial` | `(name, tenant_id)` | |
| `service_plan_name_tenant_id_unique` | `service_plan` | `(name, tenant_id)` | |
| `document_templates_tenant_id_type_unique` | `document_templates` | `(tenant_id, type)` | Una plantilla por tipo y tenant |
| `ticket_subjects_tenant_id_name_unique` | `ticket_subjects` | `(tenant_id, name)` | Un asunto por nombre en cada ISP. Distingue mayúsculas en PostgreSQL; el duplicado «SIN INTERNET» / «Sin internet» lo frena `TicketSubjectController` |
| `traffic_daily_router_id_day_unique` | `traffic_daily` | `(router_id, day)` | Upsert diario |
| `tenant_uuid_unique` | `tenant` | `(uuid)` | |
| `type_plans_code_unique` | `type_plans` | `(code)` | |
| `users_email_unique` | `users` | `(email)` | |

> La unicidad de **IP por router** (`customer_profile.ip_user`) se valida **sólo en la
> aplicación** (`CustomerProfileController`), no hay índice que la respalde.

> **La migración de esos dos índices aborta si ya hay duplicados** (2026_09_21_000001). Es
> deliberado: son equipos reales y decidir cuál fila se queda con el valor es una decisión de
> inventario. Para verlos antes de migrar: `php artisan inventory:duplicate-identifiers`.


### Índices de rendimiento

| Tabla | Índice |
|---|---|
| `audit_logs` | `action`, `created_at`, `model_type` |
| `billing_action_logs` | `action`, `status`, `next_retry_at`, `(tenant_id, status, period_start)` |
| `bulk_provision_runs` | `tenant_id`, `(customer_id, status)` |
| `customer_documents` | `(customer_id, type)`, `installation_id`, `tenant_id`, **UK** `(tenant_id, contract_number)` |
| `customer_installations` | `prospect_id`, `(tenant_id, customer_id)` |
| `customer_profile` | `olt_id` |
| `expenses` | `expense_date`, `status`, `tenant_id`, `(tenant_id, expense_date)` |
| `invoices` | `(customer_id, status)`, `(tenant_id, period_start)`, `(tenant_id, issue_date)`, **parcial** `due_date WHERE balance_due > 0` |
| `payment_allocations` | `payment_id`, `invoice_id` |
| `payments` | `created_by`, `(customer_id, payment_date)`, `(tenant_id, payment_date)`, `payment_method_id`, `installation_id`, **UK** `(tenant_id, client_request_id)` |
| `user_services` | `(user_id, status)` |
| `invoice_carryovers` | `(customer_id, status)`, `(tenant_id, status)`, `from_invoice_id`, `to_invoice_id` |
| `invoice_types` | `tenant_id` |
| `additional_services` | `(tenant_id, is_active)` |
| `customer_additional_services` | `(customer_id, is_active)` *(la consulta del ciclo mensual)*, `tenant_id` |
| `invoice_items` | `customer_additional_service_id` |
| `prospects` | `converted_user_id`, `(tenant_id, status)` |
| `router` | `tenant_id` |
| `router_outage_events` | `(router_id, id)`, `(tenant_id, id)` |
| `sectorial` | `parent_id` |
| `sectorial_history/note/photo` | `(sectorial_id, created_at)` |
| `support_ticket` | `sectorial_id` |
| `suspension_action_logs` | `action`, `outcome`, `next_retry_at`, `(customer_id, created_at)`, `(router_id, action)` |
| `traffic_samples` | `(router_id, sampled_at)`, `sampled_at` |

---

## 7. Restricciones CHECK

| Tabla | Restricción | Valores permitidos |
|---|---|---|
| `billing` | `notification_type` | `email`, `whatsapp`, `both`, `none` |
| `billing` | `status` | `pending`, `paid`, `overdue`, `cancelled` |
| `customer_installations` | `status` | `pendiente`, `completada`, `cancelada` |
| `invoices` | `status` | `draft`, `issued`, `paid`, `partial`, `void`, `overdue`, `cancelled` |
| `invoice_carryovers` | `status` | `pending`, `applied` *(sólo en PHP, sin CHECK)* |
| `ip_assignment` | `ip_asig` | `static`, `dynamic`, `reserved` |
| `ip_assignment` | `status` | `available`, `assigned`, `blocked` |
| `payments` | `status` | `completed`, `void` |
| `router` | `status` | `active`, `inactive`, `maintenance` |
| `support_ticket` | `status` | `open`, `in_progress`, `resolved`, `closed` |
| `support_ticket` | `priority` | `low`, `medium`, `high`, `urgent` |
| `support_ticket` | `category` | `technical`, `billing`, `services`, `general` |
| `suspension_action_logs` | `action` | `SUSPEND`, `UNSUSPEND`, `INSTALL_POLICY` |
| `suspension_action_logs` | `status` | `success`, `failed`, `pending` |
| `user_services` | `status` | `active`, `suspended`, `cancelled`, `expired`, `gratis` |

> No hay CHECK sobre `billing.billing_mode`, `billing.first_invoice_policy`,
> `customer_profile.first_invoice_mode`, `invoices.invoice_type`,
> `sectorial.element_type`, `prospects.status` ni `expenses.status`: esos dominios se
> validan sólo en PHP.

---

## 8. Deuda técnica del esquema

Hallazgos verificados y su estado tras la remediación del 2026-07-30. El detalle con
prioridad e impacto está en [`MEJORAS_RECOMENDADAS.md`](MEJORAS_RECOMENDADAS.md).

| # | Hallazgo | Evidencia | Estado |
|---|---|---|---|
| 1 | **Columnas `*_encrypted` de `router` contienen texto plano.** La migración `2026_05_14_000001` copió el valor con SQL crudo asumiendo que el cast cifraría. El propio modelo documenta que el cast `encrypted` está deshabilitado a propósito porque lanzaba `DecryptException` en toda lectura. | `app/Models/Router.php`, comentario en `$casts` | ✅ Resuelto: migración `2026_07_31_000002` cifra en la misma columna y elimina las duplicadas |
| 2 | **`inventory_stock.desc` es de tipo `date`** cuando funcionalmente es una descripción de texto. Hubo una migración de corrección (`2026_02_13_160000_fix_inventory_stock_brand_type`) que no cubrió esta columna. | `information_schema` | ✅ Resuelto: migración `2026_07_31_000003` |
| 3 | **FK duplicada en `service_plan.tenant_id`**: dos restricciones sobre la misma columna con reglas distintas (`SET NULL` y `NO ACTION`). | `information_schema` | ✅ Resuelto: migración `2026_07_31_000003` |
| 4 | **`invoices.tenant_id`, `payments.tenant_id` y `router.tenant_id` usan `NO ACTION`** mientras el resto del esquema usa `SET NULL`/`CASCADE`: borrar un tenant fallará con error de FK. | `information_schema` | ✅ Resuelto: homogeneizadas a `CASCADE` |
| 5 | **Tablas muertas**: `ip_range`, `router_ip_range`, `ip_assignment`, `activity_log` (0 filas reales, sin referencias en código). | `COUNT(*)` + búsqueda en `app/`, `routes/`, `resources/js/` | ✅ Eliminadas: migración `2026_07_31_000005`. **`cut_type`, `type_billing` y `script_version` NO estaban muertas** (3/3/2 filas): el análisis previo se basó en una estimación |
| 6 | **`customer_profile.status` es booleano** pero se parece a un campo de estado textual. Consultarlo como `'active'` lanza `SQLSTATE 22P02` en PostgreSQL y coincide con cero filas en SQLite (los tests no lo detectan). | `BillingService.php`, comentario explícito | ℹ️ Por diseño; documentado |
| 7 | **Contraseñas de servicio en texto plano**: `customer_profile.pppoe_password`, `hotspot_password`, `sectorial.pass_rb`, `router.password_rb`. | `information_schema` | ✅ Resuelto: cast `encrypted` en los tres modelos |
| 8 | ~~Migración pendiente en producción~~ | `migrate:status` | ❌ Falso positivo: `2026_07_30_000000` figura aplicada (batch 68) |
| 9 | `customer_documents.installation_id` y `prospects.converted_user_id` sin FK declarada. | `information_schema` | 📋 Pendiente |
| 10 | **`customer_installations.customer_id` y `bulk_provision_runs.customer_id` tampoco tienen FK**, sólo un índice. Al borrar un cliente la cascada de PostgreSQL no las toca y quedan apuntando a un `users.id` inexistente. | `information_schema` (2026-08-06) | ✅ Mitigado en código: `CustomerDeletionService` las borra explícitamente antes del cliente. La FK sigue sin declararse |
| 11 | **`customer_documents.customer_id` era nullable en producción pero `NOT NULL` en SQLite.** La migración `2026_05_27_223002` sólo escribió las ramas de pgsql y mysql, así que la suite no podía reproducir el caso real de una foto de instalación que cuelga de un prospecto. | `migrate` en sqlite vs `information_schema` | ✅ Resuelto: migración `2026_08_06_120000`, limitada a sqlite |
| 12 | **Un tenant puede crear una fila de catálogo con un código que ya existe como global.** Los dos índices parciales garantizan unicidad *dentro* de cada ámbito, pero ningún índice puede cruzarlos: `(NULL, 'sin_senal')` y `(7, 'sin_senal')` son ambos válidos. Un integrador que reciba `sin_senal` no sabría cuál de los dos es. | Diseño de `2026_08_14_000001` | 📋 Pendiente: validación en aplicación al exponer la administración de catálogos (Fase 3) |
| 13 | **`support_ticket` tiene los enums y las FK de catálogo a la vez.** Es el estado intencional de la R1 (expandir), no un descuido: permite revertir sin pérdida. Deja de ser deuda cuando la R3 elimine los enums. | `2026_08_14_000003` | ⏳ Por diseño hasta la R3 |
| 14 | **`customer_profile` no tenía `tenant_id`.** Era la única tabla central sin la columna: su aislamiento se apoyaba (y se sigue apoyando) en `users`. No había fuga —cada lectura del perfil va precedida de `User::where('tenant_id', …)->findOrFail($id)`— pero sin la columna una política de RLS tendría que resolverse con una subconsulta contra `users` por cada fila leída. | Revisión de aislamiento 2026-08-15 | ✅ Resuelto: migración `2026_08_15_100000` (columna nullable + backfill desde `users` + índice `(tenant_id, user_id)`). El modelo la rellena al crear desde el usuario, no desde la sesión, para que importaciones y comandos de consola también la dejen correcta |
| 15 | **`billing.tenant_id` quedó en `NULL` en las filas antiguas.** La columna existe desde `2026_01_20_232000`, pero `RouterController` sólo empezó a poblarla después. No hay fuga: a una configuración de cobro sólo se llega por `router.billing_router_id` y `Router` sí lleva el scope de tenant. | Revisión de aislamiento 2026-08-15 | ⚠️ Backfill aplicado en `2026_08_15_100100`. **El modelo `Billing` sigue sin el global scope a propósito**: activarlo antes de verificar que no quedan filas en NULL escondería toda la configuración de facturación. Ver `MEJORAS_RECOMENDADAS.md` |
