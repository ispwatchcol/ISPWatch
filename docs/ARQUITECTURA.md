# ARQUITECTURA — ISPWatch

> Documento de arquitectura técnica. Todo lo aquí descrito está verificado contra el código
> del repositorio y contra el esquema real de la base de datos (`public` en Supabase).
> Cuando algo **no** puede inferirse del código se marca explícitamente como
> `⚠️ No inferible del código`.

**Última actualización:** 2026-11-26 (el técnico ve sólo lo suyo; autorización sólo por permiso; ajuste vs. baja) · Rama: `feat/tecnico-solo-sus-equipos`

---

## Índice

1. [Visión general](#1-visión-general)
2. [Stack tecnológico](#2-stack-tecnológico)
3. [Arquitectura general](#3-arquitectura-general)
4. [Frontend](#4-frontend)
5. [Backend](#5-backend)
6. [Base de datos](#6-base-de-datos)
7. [Servicios externos](#7-servicios-externos)
8. [Integración MikroTik (el núcleo diferencial)](#8-integración-mikrotik-el-núcleo-diferencial)
9. [Multi-tenancy](#9-multi-tenancy)
10. [Automatización y planificador](#10-automatización-y-planificador)
11. [Flujo de datos extremo a extremo](#11-flujo-de-datos-extremo-a-extremo)
12. [Dependencias críticas](#12-dependencias-críticas)
13. [Despliegue](#13-despliegue)
14. [API pública de solo lectura](#14-api-pública-de-solo-lectura)
15. [Trazabilidad del flujo de caja](#15-trazabilidad-del-flujo-de-caja)
15. [Catálogos versionados del ticket de soporte](#15-catálogos-versionados-del-ticket-de-soporte)
16. [Observabilidad y dominios de fallo](#16-observabilidad-y-dominios-de-fallo)
17. [Corte del panel por falta de pago del SaaS (Converza)](#17-corte-del-panel-por-falta-de-pago-del-saas-converza)

---

## 1. Visión general

ISPWatch es una plataforma **multi-tenant** de gestión operativa para Proveedores de
Servicios de Internet (ISP). Combina en un solo sistema:

- **CRM/ERP de clientes** (altas, prospectos, instalaciones, documentos, inventario).
- **Facturación automática** dirigida por la configuración de cada router.
- **Aprovisionamiento y control de red** sobre routers MikroTik RouterOS.
- **Corte y reconexión automática** de clientes morosos.
- **Soporte técnico** (tickets, cargos por servicio, estadísticas).

La particularidad arquitectónica del producto es que **la facturación y el corte están
acoplados a la infraestructura de red**: cada router MikroTik lleva su propia configuración
de facturación (`billing`), y el sistema ejecuta acciones reales sobre el equipo
(colas, secrets PPPoE, reglas de firewall) como consecuencia del estado financiero del cliente.

---

## 2. Stack tecnológico

### Backend

| Componente | Versión | Rol |
|---|---|---|
| PHP | `^8.2` | Runtime |
| Laravel Framework | `^12.0` | Framework HTTP, ORM, cola, scheduler |
| Laravel Sanctum | `^4.2` | Autenticación SPA por cookie de sesión |
| Livewire + Volt | `^3.6` / `^1.7` | Dependencia heredada de Breeze. **Sin uso**: `routes/auth.php` se eliminó y no hay componentes Volt |
| barryvdh/laravel-dompdf | `^3.1` | Generación de PDF (facturas, contratos, actas) |
| maatwebsite/excel | `^3.1` | Importación/exportación masiva Excel |
| phpseclib/phpseclib | `^3.0` | SSH hacia el CORE MikroTik |
| league/flysystem-aws-s3-v3 | `^3.0` | Almacenamiento privado S3 de documentos |
| ezyang/htmlpurifier | `^4.17` | Saneado de HTML en plantillas de documentos |
| doctrine/dbal | `^4.4` | Cambios de esquema en migraciones |
| guzzlehttp/guzzle | `^7.9` | Cliente HTTP (WhatsApp Cloud API) |

### Frontend

| Componente | Versión | Rol |
|---|---|---|
| Vue | `^3.5` | SPA |
| Vue Router | `^4.6` | Enrutado con guardas de permisos |
| Pinia | `^3.0` | Estado de sesión (`stores/auth.js`) |
| Vite | `^6.4` | Bundler / dev server |
| TailwindCSS | `^3.4` | Estilos |
| Leaflet | `^1.9` | Mapa de clientes y topología |
| axios | `^1.16` | Cliente HTTP con interceptores |
| xlsx (SheetJS) | `^0.18` | Lectura de plantillas Excel en navegador |
| @vueup/vue-quill | `^1.2` | Editor de plantillas de documentos |
| oh-vue-icons / unplugin-icons | — | Iconografía |

### Datos e infraestructura

| Componente | Rol |
|---|---|
| PostgreSQL (Supabase, pooler) | Base de datos principal |
| PostGIS | Tipo geográfico en `sectorial.coordinates` |
| Driver `database` | Cache, cola y sesión en producción |
| DigitalOcean App Platform | Hosting (web + worker de cola + scheduler) |
| Amazon S3 | Documentos de cliente (bucket privado, URLs firmadas a 30 min) |
| Brevo SMTP | Correo transaccional |

---

## 3. Arquitectura general

Aplicación **monolítica Laravel** que sirve una **SPA Vue 3** desde el mismo dominio.
No hay separación de despliegue frontend/backend: `resources/js` se compila con Vite a
`public/build` y se entrega desde la vista Blade `resources/views/app.blade.php`.

```mermaid
flowchart TB
    subgraph Navegador
        SPA["Vue 3 SPA<br/>Pinia + Vue Router"]
    end

    subgraph "DigitalOcean App Platform"
        WEB["Servicio web<br/>Apache + PHP 8.2<br/>Laravel 12"]
        WORKER["Worker<br/>queue:work"]
        SCHED["Scheduler<br/>schedule:work"]
    end

    subgraph Datos
        PG[("PostgreSQL / Supabase<br/>esquema public")]
        S3[("Amazon S3<br/>documentos privados")]
    end

    subgraph "Red del ISP"
        CORE["Router CORE MikroTik<br/>concentrador L2TP/IPSec"]
        RB1["RouterBoard cliente 1"]
        RB2["RouterBoard cliente N"]
    end

    SPA -->|"HTTPS /api/*<br/>cookie Sanctum"| WEB
    WEB --> PG
    WEB --> S3
    WEB -->|SSH phpseclib| CORE
    WORKER --> PG
    WORKER -->|SSH phpseclib| CORE
    SCHED --> PG
    SCHED -->|SSH phpseclib| CORE
    CORE -->|"/system ssh-exec"| RB1
    CORE -->|"/system ssh-exec"| RB2
    WEB -->|SMTP Brevo| MAIL["Correo"]
    WEB -->|Graph API| WA["WhatsApp Cloud API"]
```

### Capas del backend

```mermaid
flowchart LR
    R["routes/api.php<br/>rutas + middleware"] --> C["Http/Controllers<br/>validación y respuesta"]
    C --> S["Services<br/>lógica de negocio"]
    C --> M["Models (Eloquent)"]
    S --> M
    S --> MK["Services/MikroTik<br/>managers por recurso RouterOS"]
    M --> DB[("PostgreSQL")]
    MK --> CORE["CORE MikroTik"]
    SCH["routes/console.php<br/>Scheduler"] --> CMD["Console/Commands"]
    CMD --> S
    JOB["Jobs/ProvisionCustomerJob"] --> S
```

**Regla de diseño observada:** los controladores validan y traducen HTTP; la lógica de
negocio vive en `app/Services`; el acceso a RouterOS está encapsulado en
`app/Services/MikroTik/*` con un *manager* por recurso (colas, secrets, hotspot, firewall…).

---

## 4. Frontend

### Estructura

```
resources/js/
├── main.js / app.js        # bootstrap de la SPA
├── router/index.js         # 40+ rutas, todas lazy-loaded
├── stores/auth.js          # Pinia: sesión, permisos, refresh
├── services/
│   ├── api.js              # instancia axios + manejador global de 401
│   ├── billing.js
│   └── api/                # 19 módulos: customers, routers, plans, …
├── composables/            # useNotification, usePermissions,
│                           # useProvisionPolling, useTableControls,
│                           # useVersionWatcher (avisa de despliegue nuevo)
├── layouts/DefaultLayout.vue
├── components/             # Sidebar, BillingPanel, DatePicker, …
├── pages/                  # 44 páginas + subcarpeta Billing/
└── utils/                  # customerName.js, image.js
```

### Sesión y permisos en el cliente

- El login (`POST /api/login`) devuelve el objeto de usuario con `permissions` (array
  proveniente de `role.permissions` en BD) y `role_code`.
- `stores/auth.js` lo guarda en `localStorage` (con "recordarme") o `sessionStorage`.
- La guarda de `vue-router` (`router.beforeEach`) bloquea la navegación si
  `to.meta.permission` no está en el array de permisos.
- `hasPermission()` del store es el **espejo exacto** de `CheckPermission` en el backend,
  bypass de superadministrador (`role_id == 1`) incluido. Si cambias uno, cambia el otro.
- El tenant **no** se envía en las peticiones: el backend lo deriva siempre del usuario
  autenticado.
- Un `401` en cualquier respuesta borra `userData` y redirige a `/`.

```mermaid
sequenceDiagram
    participant U as Usuario
    participant SPA as Vue SPA
    participant API as Laravel API
    participant DB as PostgreSQL

    U->>SPA: email_tenant + contraseña
    SPA->>API: GET /sanctum/csrf-cookie
    SPA->>API: POST /api/login
    API->>API: RateLimiter (5/min por IP+email)
    API->>DB: users where LOWER(email_tenant) = minúsculas (§ 146)
    API->>API: varias cuentas → la única con esa contraseña
    API->>API: hasVerifiedEmail() + Hash::check()
    API->>API: auth()->login() + session()->regenerate()
    API-->>SPA: {id, role_id, tenant_id, permissions[], role_code}
    SPA->>SPA: Pinia setUser() + storage
    SPA->>U: redirige a /dashboard
```

---

## 5. Backend

### Middleware registrado (`bootstrap/app.php`)

| Alias | Clase | Función |
|---|---|---|
| `permission` / `can_do` | `CheckPermission` | Exige uno o varios permisos con **semántica OR** (`permission:a,b`); **bypass si `role_id == 1`** |
| `throttle:<limitador>` | Laravel | Límite de peticiones: `api` (120/min), `router-ops` (10/min), `bulk-ops` (5/min) |
| *(global)* | `SecurityHeaders` | CSP, HSTS, X-Frame-Options, COOP, `object-src 'none'`, `base-uri`, `form-action`, `frame-src 'self' blob:`, y **`Cache-Control: no-store` en toda respuesta HTML** (KAN-101: el documento del SPA con URL estable hacía que el navegador siguiera pidiendo los chunks viejos; `/build/assets` no pasa por PHP y conserva su caché) (los PDF generados en el navegador se muestran en un `<iframe>`; **sin `data:`**). **Sin `unsafe-eval` ni `unsafe-inline` en `script-src`**. Fijada por `SecurityHeadersTest`: una regresión de CSP no falla en el servidor, falla en el navegador y sin dejar logs |
| *(api, prepend)* | `EnsureFrontendRequestsAreStateful` | Sanctum SPA |

> **La autorización es sólo por permiso (2026-11-26, P-45).** Existió un alias `staff_profile` (`CheckStaffProfile`) que dejaba pasar por **código de rol** (`admin`/`staff`), no por permiso, sobre las operaciones de ticket. El panel de Roles no podía configurarlo: un técnico con «Tickets · cerrar» marcado recibía 403. Se eliminó; cada ruta exige su `permission:`, y `TicketGranularPermissionsTest::ninguna_ruta_autoriza_por_codigo_de_rol` impide reintroducirlo. Si una regla parece depender del rol, conviértela en un permiso con su backfill.

`trustProxies(at: '*')` está activo (necesario tras el balanceador de DigitalOcean).
Las `QueryException` se traducen a JSON 422 con mensaje amigable vía `App\Helpers\ErrorMessages`.

**Contrato de error bajo `api/*` (KAN-41 / KAN-97).** Dos renderizadores más en
`withExceptions`: `AuthenticationException` devuelve **401 JSON** —antes se iba por
`redirectGuestsTo('/')` y contestaba 302 al panel, que el cliente HTTP sigue hasta un 200 con
HTML— y el resto de `HttpException` (403, 404, 405, 429) se serializa conservando sus
cabeceras. El catch-all del SPA excluye `api`, igual que ya excluía `health`, y
`routes/api.php` cierra con un fallback propio que distingue **404** (la URL no existe) de
**405 + `Allow`** (existe, pero la API pública es de solo lectura). La API partner conserva su
sobre `{error, message}`; la del panel usa `{success, message}`.

**Salvaguarda de base de datos (KAN-95).** `DatabaseSafetyServiceProvider` y
`App\Support\ProductionDatabaseGuard`: `DB_SCHEMA` ya no tiene valor por defecto —fuera de
producción, sin ella la aplicación no arranca— y ningún comando de consola escribe en el
esquema `public` de Supabase desde un entorno que no sea `production` sin confirmación
tecleada. La decisión se toma sobre la configuración **resuelta**, nunca sobre `env()`.

### Servicios de dominio (`app/Services`)

| Servicio | Líneas | Responsabilidad |
|---|---|---|
| `BillingService` | 1883 | Generación mensual, numeración, pagos, asignación, anulación, notificación, **servicios adicionales recurrentes** |
| `OverdueSuspensionService` | 412 | Corte automático por mora según config del router |
| `CustomerProvisioningService` | 338 | Aprovisionar un cliente según el **método de control** del router |
| `RouterProvisioningService` | 218 | Suspender/reactivar en el router |
| `ReconnectionPreflight` | 103 | ¿Se **puede** operar el equipo de este cliente? Se responde antes de abrir nada contra él |
| `RouterPolicyInstallerService` | 151 | Instalar reglas de bloqueo en el router |
| `InstallationBillingService` | 253 | Facturar la instalación (costo + adicionales − descuento). **No se llama** si la orden está marcada `no_charge` |
| `PaymentMethodLinker` | 202 | Único criterio para enlazar un pago con su forma de pago del catálogo (`payment_method_id`): mismo tenant, nombre normalizado, coincidencia **única**. Lo usan el alta de pagos, la facturación de instalaciones, la migración y `payments:link-methods` (KAN-109) |
| `PaymentReminderService` | 209 | Recordatorios de pago (email/WhatsApp): **un mensaje por cliente** con todas sus facturas pendientes |
| `TrafficHistoryService` | 164 | Muestreo y agregación de tráfico WAN |
| `VpnService` | 945 | Generación y verificación de scripts de túnel (WireGuard v7 · L2TP/IPSec v6) |
| `RouterApiService` | 912 | Protocolo API nativo MikroTik (puerto 8728) |
| `MikroTikSshService` | 603 | SSH directo/vía CORE |
| `WhatsAppService` | 162 | WhatsApp Cloud API (Meta Graph v18) |
| `ContractNumberService` | 62 | Reserva el consecutivo de contratos por tenant (`lockForUpdate`) |
| `Inventory/InventoryLedger` | 420 | **Único** punto que mueve existencias: custodia, saldos, kardex |
| `Templates/*` | — | Render, saneado y resolución de placeholders de documentos |

### Custodia de inventario y kardex (`app/Services/Inventory`)

El inventario dejó de ser una lista de equipos para pasar a responder dos preguntas: **quién
tiene qué** y **cómo llegó ahí**. El diseño se apoya en tres reglas.

**1. El catálogo declara cómo se cuenta.** `inventory_stock.is_serialized` separa los equipos
con serial (una fila por aparato en `inventory_device`) de los consumibles (un saldo por
custodio en `inventory_balances`). Sin esa división, un RJ45 obligaría a crear 500 filas y por
eso los materiales acababan escritos a mano en un campo de texto, fuera de todo control.

**2. Existencia y kardex se escriben juntos o no se escriben.** `InventoryLedger` es el único
que toca `inventory_device.status`, `inventory_balances` e `inventory_movements`, siempre dentro
de una transacción. Si eso se hiciera desde los controladores, tarde o temprano alguno movería
existencias sin registrar el movimiento y el historial dejaría de explicar el saldo. Los saldos
se leen con `lockForUpdate()` (salvo en SQLite, donde corre la suite y no hay concurrencia real)
para que dos técnicos descargando material a la vez no lo dejen en negativo.

Una **petición** con varias líneas también es una unidad: `POST /inventory/transfers` envuelve
todo su ciclo en una transacción exterior (las del ledger quedan como puntos de guardado), así
que un `422` en cualquier línea no deja grabadas las anteriores; y `POST /inventory` crea el
equipo y su entrada de kardex juntos. Hasta 2026-11-23 sólo cada línea era atómica (§ 128 de la
bitácora).

**3. Cada quien descarga lo suyo.** `canTakeFrom()` decide qué puede tomar un usuario:

| Origen | Quién puede tomarlo |
|---|---|
| Sus propios equipos | Siempre |
| Los del **técnico asignado a la orden o al ticket** | Sólo con `view_inventory` (la captura en oficina) |
| Una bodega / sucursal | Sólo con `view_inventory` |
| La mochila de otro técnico | Nadie — hay que traspasar primero |

La excepción del técnico asignado no es un agujero: es lo que permite que la secretaria capture
en oficina una visita que hizo Juan sin tener que mentir en el kardex traspasándose antes los
equipos a su nombre. **Desde 2026-11-26 es sólo para quien administra inventario** (§ 138 de la
bitácora): un técnico que abría la orden o el ticket de OTRO técnico veía y podía descargar los
equipos de ese otro, y el ISP pidió que cada técnico vea únicamente lo suyo.

**Lo que se toma es lo que se ve.** Las listas de «disponible» de la orden y del ticket
(`allowedSources()` en los dos controladores de equipos) se arman con los mismos custodios que
autoriza `canTakeFrom()`: un técnico ve sólo «Mis equipos». Su vista de inventario es
`GET /inventory/mine` (permiso `view_own_inventory`, sin precios); la lista de **todos** los
equipos (`GET /inventory`, `/inventory/{id}`) exige `view_inventory` — antes también se abría con
`view_support`, así que cualquiera de soporte podía pedirla por la API.

Las pantallas de **Entregas y traspasos** (`/inventory/transfers`) sí pueden mover equipos de
cualquier custodio —recoger lo que un técnico no usó es su función— porque exigen
`view_inventory` y el movimiento queda escrito. Lo que nunca se permite es *consumir* existencias
ajenas en silencio.

**Toda salida de un material tiene un tipo que dice por qué (2026-11-26).** Hasta entonces un
saldo sólo bajaba entregándolo o gastándolo en una orden o ticket: un ingreso digitado de más
inflaba la existencia para siempre. `writeOffQuantity()` lo descuenta hacia `scrap` con uno de
dos tipos que **no se mezclan**: `ajuste` (la entrada se digitó de más: esos metros nunca
existieron) y `baja` (dañado, perdido, devuelto al proveedor). Un informe de mermas que sumara
los dos contaría los errores de digitación como pérdidas. El descuento **no** toca el gasto
automático de la entrada: no sabe cuál entrada fue la equivocada, y mover dinero adivinando no
se hace (P-125). Los equipos con serial siguen con su propia baja (`retireDevice()`), una
unidad por vez.

**Precisión, reenvío y concurrencia (2026-10-10).** El ledger es también quien valida la
**cantidad**: `assertQuantityFor()` exige la precisión del producto
(`inventory_stock.quantity_decimals`: enteros para piezas, hasta 2 decimales para metros) en
`transferQuantity()` y en los dos `assignMaterialTo*()`. Contra el **doble descuento**:

| Riesgo | Defensa |
|---|---|
| Dos consumos simultáneos del mismo saldo | `lockForUpdate()` sobre la fila de `inventory_balances` (ya existía) |
| El mismo `POST` reenviado (doble clic, red caída) | `client_request_id` + `unique(tenant_id, client_request_id)`; `InventoryLedger::once()` devuelve la línea existente y, si la carrera la gana otro, revierte su transacción entera |
| Dos registros simultáneos del mismo serial | `assertDeviceStillAt()` relee el equipo **bloqueado** dentro de la transacción y aborta si ya cambió de custodio |
| Dos «Quitar» simultáneos de la misma línea de orden | `releaseFromInstallation()` relee la línea bloqueada; el segundo no la encuentra y no devuelve nada |

**Catálogo y existencia son dos pasos.** Crear un producto en `inventory_stock` no le da
existencia. Un material la obtiene sólo por una entrada del ledger (saldo en
`inventory_balances`), y un equipo con serial, sólo como fila de `inventory_device` de un modelo
**por serial**: desde 2026-10-11 el alta de equipos y la carga masiva rechazan un modelo por
cantidad, y la disponibilidad ignora las filas antiguas que lo hicieron. En pantalla los dos pasos
viven juntos desde 2026-11-23: *Ingresar al inventario* (`InventoryIntake.vue`) crea el producto si
hace falta y registra la entrada, sin endpoint propio (usa los de catálogo, alta y entrada).

**Sin fuentes paralelas.** El consumo de material sólo existe como línea de
`installation_equipment`/`ticket_equipment`. El antiguo «Cable utilizado (metros)» de la hoja
(`sheet.cable_meters`) ya no se escribe —el servidor ignora lo que llegue y conserva el valor
histórico—; la pantalla muestra un resumen calculado de las líneas en metros. «Materiales
adicionales» queda como nota para lo que no se lleva en inventario y lo dice en pantalla.

**4. Por dónde sale el inventario: la visita.** Hay dos puertas, y hasta el 2026-09-23 sólo
estaba construida una.

| Puerta | Tabla de líneas | Sentidos | Método del ledger |
|---|---|---|---|
| Orden de instalación | `installation_equipment` | sólo entrega | `assignDeviceToInstallation()` / `assignMaterialToInstallation()` |
| **Ticket de soporte** | `ticket_equipment` | entrega **y retiro** | `assignDeviceToTicket()` / `assignMaterialToTicket()` / `returnDeviceFromTicket()` |

La instalación sólo entrega: el cliente empieza sin nada. **La visita de soporte casi siempre
cambia un equipo por otro**, y ése es el motivo de que `ticket_equipment` sea una tabla propia y
no una columna más: lleva `direction` (`out` = se le dejó al cliente, `in` = se le retiró). Un
cambio de router son dos líneas del mismo ticket.

Antes de esto, el retiro no existía en **ninguna** parte del sistema. Un equipo que llegaba a
`status = installed` sólo salía de ahí borrando la línea de la instalación, que es una corrección
de captura y no un retiro: borraba la historia de la visita en la que se entregó. Y como en la
práctica la mitad de los equipos se entregan en un ticket, lo que ocurría era que el técnico
cobraba el router escribiendo la descripción a mano en «Cargo Asociado» y el aparato seguía
figurando disponible en bodega para siempre.

`canTakeFrom()` pasó a aceptar `CustomerInstallation|SupportTicket`: el «técnico asignado a la
visita» es `technician_id` en una y `staff_id` en el otro, y la regla de custodia es la misma.
`assertCanHandOverTo()` es su espejo para el sentido contrario —quien **recibe** el equipo
retirado responde por él, así que nadie se lo mete en la mochila a otro técnico—.

**El retiro tiene tres destinos, y el tercero no es un custodio.** Un equipo puede volver a la
mochila del técnico, a una bodega, o **de baja** (`scrap`): volvió quemado y no vuelve a
circular. La distinción no es cosmética — un aparato muerto devuelto a bodega cuenta como
disponible y alguien lo va a prometer en la siguiente instalación. La baja no comprueba custodia
(no hay nadie que responda por la chatarra) y escribe `baja` en el kardex en vez de `devolucion`.

**Cargar un equipo no es cobrarlo.** La línea guarda `unit_price` congelado del catálogo y la
interfaz ofrece «Cobrar equipo del ticket», que lo **precarga editable** en el formulario de
cargo; facturar sigue siendo una decisión aparte, con su propio bloqueo por `no_charge`. Las
líneas `in` nacen sin precio: un retiro no se cobra, y dejar ahí una cifra invitaría a
arrastrarla al cargo por descuido.

Efecto colateral que hubo que corregir para que el retiro sirviera de algo:
`installation_equipment.device_id` era **único**, así que un equipo devuelto no se podía instalar
nunca más en otro cliente. Hoy es un índice normal; el invariante real —un equipo no está en dos
casas a la vez— lo sostiene `inventory_device.status`, que es una fila por aparato.

**5. Planificar, usar y cobrar son tres actos distintos (2026-09-30, selector de inventario A).**

| Acto | Dónde vive | ¿Mueve inventario? |
|---|---|---|
| **Planificar** al agendar/editar la orden | `installation_planned_items` (`InstallationPlanService`) | **No.** No descuenta, no reserva, no escribe kardex |
| **Usar** en la visita | `installation_equipment` / `ticket_equipment` (`InventoryLedger`) | **Sí, una sola vez** |
| **Cobrar** lo usado | adicionales de la cartera / cargo del ticket | **No.** Copia descripción y precio congelado |

El plan referencia productos del catálogo del tenant (`stock_id`) y **congela** `label`, `unit` e
`is_serialized` al crearse: renombrar o borrar el producto no reescribe lo planificado. La
sincronización conserva las líneas por `id` (una línea reenviada sólo cambia cantidad y notas);
borrar y recrear en cada guardado habría vuelto a copiar el nombre del catálogo de hoy. Se puede
planificar más de lo que hay: el servidor lo acepta y devuelve `planning_warnings`, porque el
saldo que manda es el del momento de usar, y ése lo vuelve a validar el ledger con permiso,
origen y cantidad. El texto libre `customer_installations.equipment` se conserva para las
órdenes anteriores y para lo que no está en el inventario.

El catálogo de planificación (`GET /installations/planning-catalog`) muestra la disponibilidad
**agregada del tenant**. Sin `view_inventory` no lleva precios ni el desglose por bodega o
persona; la regla es `InventoryLedger::managesInventory()`, la misma que abre las bodegas.

**Plan por modelo, uso por unidad.** Un producto serializado se planifica como modelo y cantidad;
al usarlo se elige **una unidad concreta** (`device_id`) y la línea y el kardex guardan esa
unidad y su serial. Nunca sale como «una cualquiera» del modelo ni como cantidad genérica: el
servidor rechaza un `stock_id` serializado por la vía de materiales. Las pantallas distinguen
dos cifras que no son la misma: **«en la empresa, para planificar»** (catálogo agregado) y
**«a tu alcance, para registrar»** (lo que `/equipment/available` devuelve para ese usuario y esa
orden o ticket, ya filtrado por las fuentes que puede tomar). El selector de unidades
(`SerialDevicePicker.vue`) registra sólo con su botón; elegir en la lista o pulsar «Elegir serial»
en el plan no mueve nada.

**6. Un vacío se explica, no se esconde.** `InventoryAvailability::materialsStatus()` dice por
qué la lista de consumibles de una orden o un ticket sale vacía: no hay productos «por
cantidad», ninguno tiene saldo, o el saldo está en custodios de los que ese usuario no puede
tomar (sólo el recuento, nunca dónde ni cuánto). Es un diagnóstico **general**: no identifica
la causa de un producto concreto.

**7. Lo que ya consumió inventario no se borra ni se cancela (P-69, bloqueo preventivo).**

| Operación | Se rechaza si… | Respuesta |
|---|---|---|
| Borrar la orden | tiene líneas usadas, hoja firmada o factura | `409 installation_has_history` + `blocked_by` |
| Cancelar la orden | tiene líneas usadas o está firmada | `422` en `status` |
| Cargar o quitar líneas | la orden está firmada (y cargar, si está cancelada). **Excepción** (2026-11-13): quien administra inventario registra lo que faltó con `late_reason`, y quita sólo esas líneas tardías | `422` en `installation` |
| Entregar, consumir, retirar o revertir en un ticket | el ticket está en un estado terminal | `422 ticket_already_closed` |

Además `CustomerInstallation` lanza en `deleting` si tiene líneas, igual que `TicketEquipment`:
cubre un borrado por consola o por código. La cancelación **no** sugiere deshacer las líneas: el
consumo es real, y «Quitar» (`releaseFromInstallation`) es la corrección de una captura
equivocada antes de firmar, no una devolución. La conciliación y las correcciones auditadas
después de la firma son la entrega B. El cobro de lo ya usado no depende del estado del ticket.

**Registro posterior a la firma (2026-11-13).** Es la parte de la entrega B que no podía esperar:
órdenes firmadas sin los amarres o el router registrados. Sólo **agrega** líneas —nunca corrige
ni quita lo firmado—, lo hace quien administra inventario, exige motivo, pasa por el mismo ledger
(descuento, kardex, idempotencia por `client_request_id`) y marca la línea `after_signature`. El
acta firmada es el PDF guardado al firmar y no se regenera, así que no incluye esas líneas; la
pantalla las muestra como «registrado después de la firma». Los marcadores de plantilla de
documentos posteriores (`instalacion.equipos`) sí las incluyen, porque describen lo instalado.

### Composición de la factura mensual

Todo lo que entra en la mensualidad de un cliente se arma en un único método,
`BillingService::createMonthlyInvoiceFor()`, por el que pasan **tanto la corrida mensual
como los reintentos del failover** (`retryFailedInvoice`). El orden no es casual:

| # | Paso | Por qué va ahí |
|---|---|---|
| 1 | `Invoice::create` con el cargo del plan | `balance_due` sale del total, **sin atajos**: un mes de cortesía nace en cero porque su subtotal *es* cero |
| 2 | Ítem del plan (`type = plan`) | Prorrateo y cortesía ya resueltos por `FirstInvoicePolicy` |
| 3 | `applyPendingCarryoversTo()` — arrastre de abonos parciales y **una cuota por acuerdo de pago** de instalación | Se salta en meses de cortesía, a propósito: espera a la siguiente factura cobrable. Qué entra lo decide `chargeablePendingCarryovers()`, que también usa la vista previa de facturas faltantes |
| 4 | **`applyAdditionalServicesTo()`** — servicios adicionales recurrentes | Después del arrastre y **antes** del crédito |
| 5 | `applyCreditToInvoice()` — saldo a favor | Aplicarlo antes del paso 4 lo calcularía contra un total incompleto y dejaría `balance_due` mal |
| 6 | Notificación | Decide por `balance_due > 0`, no por el motivo: una cortesía con adicionales **sí** se avisa |

**Servicios adicionales.** Un servicio del catálogo (`additional_services`) asignado a un
cliente (`customer_additional_services`) **no emite factura propia**: entra como un ítem
más (`type = additional_service`) con FK a la asignación. Cuatro filtros, en orden:
ventana de vigencia → cortesía (`charge_on_courtesy_month`) → idempotencia → prorrateo
(`proration_mode`, el mismo vocabulario que `FirstInvoicePolicy`).

Dos detalles que el código señala y conviene no perder:

- **La idempotencia se deriva de los ítems existentes**, no de un contador en la
  asignación: borrar la factura del mes se lleva sus ítems (FK en cascada) y libera el
  periodo. Un contador habría quedado adelantado y ese mes no se cobraría nunca.
- **El `$periodStart` que recibe el método puede no ser el 1º**: en una primera factura
  prorrateada es el día de instalación. Los adicionales razonan sobre el mes natural, que
  se deriva de `$periodEnd->startOfMonth()`.

**Factura de excepción.** La corrida mensual salta a un cliente por siete motivos. En
**dos** de ellos —sin `user_services` activo y plan de cortesía permanente— el cliente
sigue vigente y sencillamente no hay *plan* que cobrarle: si tiene adicionales,
`issueAdditionalOnlyInvoice()` emite una factura sólo con ellos, con
`invoice_type = additional` y el `due_date` del ciclo del router.

En los otros cinco —`exclude_from_billing`, retirado/cancelado, **tope de facturación**,
mes suprimido por borrado manual, política de primera factura— no se emite nada: alguien,
el operador o el propio sistema, ya decidió que a ese cliente no se le cobra.

> El tope de facturación es el que más importa respetar: existe para dejar de acumular
> deuda incobrable en un moroso, así que la factura de adicionales también se frena ahí.

**Fuga silenciosa.** Como en esos cinco casos el servicio sigue "activo" en la ficha pero no
se factura, `pendingAdditionalServiceIds()` lo detecta y lo expone en el catálogo y en la
ficha del cliente. Usa **el mismo filtro que el cobro**, así que no puede señalar como
pendiente algo que el cobro no iba a cobrar igualmente — un indicador que grita en falso se
acaba ignorando.

**Una sola puerta.** `createMonthlyInvoiceFor()` no es la única ruta que crea mensualidades:
el comando one-off `billing:generate-tenant` tiene la suya. Para que no facture de menos,
llama a `BillingService::addRecurringExtrasTo()`, la única API pública de los adicionales.
Esa duplicación es deuda conocida — ver **P-11** en `MEJORAS_RECOMENDADAS.md`.

#### La primera factura se emite al dar de alta al cliente

`BillingService::issueFirstInvoiceOnSignup()` emite, **en el mismo request del alta**, la
mensualidad del mes en curso (el prorrateo). No es una segunda forma de facturar: es la
misma factura que habría emitido la corrida mensual —mismo `invoice_type`, mismo periodo,
misma fórmula (`FirstInvoicePolicy`)— sólo que adelantada al momento en que el cliente
entra al sistema.

**Por qué.** La corrida mensual sólo dispara el día `create_invoice` de cada router, y un
router **sin ese día configurado se salta entero**: sus clientes no reciben mensualidad
nunca. La factura de instalación, en cambio, la emite el módulo de instalaciones en el
acto (`InstallationBillingService`). El resultado era una cuenta a medias — instalación
cobrada, servicio no — y un prorrateo que el formulario le había mostrado al operador en
la vista previa pero que no llegaba a existir.

**Idempotencia.** La corrida mensual comprueba el solape de periodos
(`monthlyInvoiceExists`) antes de crear nada, así que al llegar su día ve el mes ya
facturado y lo salta. Esa comprobación **no basta sola** cuando dos caminos llegan a la vez;
ver «Una mensualidad por cliente y mes» más abajo.

#### Una mensualidad por cliente y mes (2026-10-01)

La puerta es `BillingService::withMonthlyInvoiceLock()`. Abre una transacción, bloquea la fila
de `customer_profile` del cliente (que es también donde vive `credit_balance`) y vuelve a
buscar la mensualidad del mes **dentro** del bloqueo. Si la encuentra, lanza
`App\Billing\MonthlyInvoiceAlreadyExists` sin escribir nada. `createMonthlyInvoiceFor()` la
usa siempre; `billing:generate-tenant` también, aunque arma la factura con sus propias reglas.

| Camino | Pasa por la puerta | Qué hace con `MonthlyInvoiceAlreadyExists` |
|---|---|---|
| Corrida mensual (scheduler, `POST /billing/run-monthly`) | Sí | La da por hecha: no la marca para reintento |
| `retryFailedInvoice` | Sí | Cierra el log como éxito con la factura existente |
| `issueFirstInvoiceOnSignup` | Sí | Omite la primera factura |
| `applyMissingInvoicePlan` (reparación) | Sí | Bajo el bloqueo del lote no puede ocurrir; si el plan cambió, aborta antes |
| `billing:generate-tenant` | Sí | La cuenta como «Already had the month» |
| Factura manual / cargo con tipo `monthly` | **No** | — (P-86) |

**La unicidad no es global**: no cubre una mensualidad creada a mano (P-86).

El aviso al cliente sale con `DB::afterCommit`: después del commit de la transacción más
externa. Un fallo de correo no deshace la factura, y un lote que se deshace no avisa.

**Diagnóstico y reparación de faltantes.** `explainMonthlyInvoice()` recorre las mismas
puertas que la corrida, en el mismo orden, sin escribir, y devuelve `missing`, `present`
(puede estar anulada) o `not_applicable` con su motivo. `billing:missing-invoices` simula por
defecto e imprime la huella del plan (`App\Billing\MissingInvoicePlan`).

`applyMissingInvoicePlan()` sólo aplica un plan aprobado:

- bloquea a todos los clientes del lote;
- los re-evalúa bajo el bloqueo;
- si la huella cambió en cualquier dato financiero o de fecha, lanza
  `MissingInvoicePlanChanged` y no escribe nada.

Una prueba fija que diagnóstico y corrida coincidan cliente por cliente, y otra
(`MonthlyInvoiceConcurrencyPostgresTest`) prueba la exclusión con dos procesos reales sobre
PostgreSQL.

### La visita que no se le cobra al cliente (2026-09-21)

Un mantenimiento o una garantía —se quema el router, el técnico lo cambia— consume
inventario pero no genera ingreso. El equipo sale de la bodega y lo asume la empresa; el
cliente no paga nada.

`customer_installations.no_charge` y `support_ticket.no_charge` son la misma marca en los
dos módulos por los que entra una visita, y cada uno la aplica donde emite dinero:

| Módulo | Qué hace la marca |
|---|---|
| Orden de instalación | `CustomerInstallationController::updateBilling()` **salta** `InstallationBillingService`: se guarda la cartera (acuerdo, notas, retención) y no se emite ni se recalcula factura. La orden además no admite cifras |
| Ticket de soporte | `POST /support/{id}/charge` responde 422. El cambio de la marca queda en `support_ticket_history` (`no_charge_changed`) |

**Por qué una marca y no un catálogo de tipos de orden.** «Qué se fue a hacer» y «si se
cobra» son dos preguntas distintas: hay mantenimientos que sí se cobran —el cliente rompió
el equipo— y traslados regalados por retención. Atar el cobro al tipo obliga a desdoblar el
catálogo en cuanto aparece la primera excepción, que aparece siempre. Un tipo de orden, si
se pide, será una columna aparte que no entra en conflicto con ésta.

**Por qué no se ponen las cifras en cero solas.** Borrar dinero en silencio es como se
pierde la pista de un abono que el cliente sí entregó. Una orden con valores puestos se
rechaza con un mensaje, y quien la marca decide qué hace con ellos. Es el mismo criterio
que impide borrar facturas (§ *Anulación de facturas*): el dinero se anula, no se destruye.

**El gasto del equipo regalado ya estaba contabilizado** —si el ISP encendió
`inventory_entry_creates_expense`, al entrar el equipo al inventario— así que esta marca no
crea ningún gasto nuevo: crearlo duplicaría el de la compra. La pantalla de la orden sí
muestra el **costo interno** de la visita, sumando `installation_equipment.unit_price`.

**Cuándo NO factura** (devuelve `null`, sin error, y deja el motivo en el log):

| Motivo | Quién decide |
|---|---|
| `exclude_from_billing`, estado de servicio no facturable | el operador |
| sin router, sin config de facturación, sin plan activo, plan de cortesía | los datos del cliente |
| **cobro vencido** (`billing_mode = vencido`) | el router: ahí la primera factura sale cuando el mes ya se consumió; emitirla al alta sería cobrar por adelantado justo a quien eligió no hacerlo |
| **alta retroactiva** (servicio iniciado en un mes anterior) | eso no es "primera factura" sino la mensualidad de siempre: la emite la corrida, con su día y su hora |
| mes ya facturado, factura borrada a propósito, tope de morosidad | el ciclo de cobro |
| política de primera factura `none` | el operador (es el valor por defecto) |

**Nunca tumba el alta.** El cliente ya está commiteado cuando se intenta facturar; un fallo
se registra y el cliente queda creado. `billing:first-invoice {customer}` reintenta a mano
(misma vía, idempotente) y es lo que se usa para los clientes creados antes de esto.
#### Consecutivo de contratos

Todo contrato firmado desde la plataforma lleva un número irrepetible dentro del tenant, con
el formato `PREFIJO` + consecutivo de 5 dígitos. El prefijo lo configura cada ISP
(`tenant.contract_prefix`, pestaña **Plantillas de documentos**) y es **texto libre**: `CNO/`,
`Contrato N° `, `FIBRA_2026.` son todos válidos; vacío equivale a `CTR`. El separador `-` se
añade sólo cuando el prefijo termina en letra o dígito, para no duplicar el que ya puso el ISP.

**El número que se imprime y el nombre del archivo son dos cosas distintas**, y esa separación
es el punto de todo el diseño:

| | Quién lo decide | Función |
|---|---|---|
| Número impreso en el PDF y guardado en `contract_number` | El ISP, tal cual lo escribió | `ContractNumberService::format()` |
| Nombre del archivo en S3 | El sistema, saneado a ASCII seguro | `ContractNumberService::fileName()` |

`fileName()` usa `Str::ascii()` (mapa propio de Laravel, sin depender de `intl` ni de `iconv`,
así el resultado es idéntico en Windows y en el contenedor Linux), reemplaza lo que no sea
`[A-Za-z0-9._-]` por `-` y cae a `contrato` si no queda nada. La parte numérica siempre
sobrevive, así que dos contratos del mismo cliente nunca colisionan aunque sus prefijos se
saneen al mismo texto: `CNO/00001` → `contrato_CNO-00001.pdf`.

Como el espacio final del prefijo es significativo (`Contrato N° `), el campo está exceptuado
del middleware `TrimStrings` en `bootstrap/app.php`.

El mecanismo es el mismo que el de facturas (`BillingService::generateInvoiceNumber`): el
contador vive en la fila del tenant (`tenant.next_contract_number`) y se reserva dentro de
una transacción con `lockForUpdate`, de modo que dos firmas simultáneas no puedan obtener
el mismo número. La **UK** `(tenant_id, contract_number)` en `customer_documents` es la red
de seguridad si alguna vez se saltara esa ruta.

Dos consecuencias de diseño que conviene tener presentes:

1. **El número se reserva antes de renderizar**, porque va impreso en el encabezado del PDF
   (`Contrato No. …`) — no se puede asignar después de generar el archivo. Si el render
   falla, ese número queda quemado: es preferible un hueco en la secuencia a dos contratos
   con el mismo número.
2. **La vista previa no consume secuencia.** Tanto `contract-data` como el preview de
   plantillas muestran `ContractNumberService::format()` sobre el contador actual sin
   incrementarlo; es orientativo, no una reserva.

Los PDF que el ISP sube a mano (`type = contrato`, `signed = false`) **no** reciben número:
no se puede sellar por dentro un archivo ajeno, y un consecutivo que no aparece en el papel
prometería una trazabilidad que el documento no tiene.

### Acuerdo de pago de la instalación en cuotas (2026-10-11)

La casilla «Acuerdo de pago» de la cartera existía desde junio y no hacía nada: la factura de
instalación nacía vencida el mismo día por todo el saldo y, con `overdue_invoices = 1`, al
cliente que había pactado pagar en cuotas se le cortaba al día siguiente.

**El modelo.** Las cuotas no son un concepto contable nuevo: son **arrastres** numerados.

```
Factura de instalación (madre)       total 150.000 · abono 30.000
  carried_out = 120.000  ─────────►  invoice_carryovers  (installment 1/3, 2/3, 3/3 · 40.000 c/u)
  balance_due = 0 (paid)                 │ monthly  → pending; cada mensualidad absorbe UNA
                                         │ separate → applied a su propia factura (vence mes a mes)
```

Es el mismo camino por el que ya salía el faltante de un abono parcial, así que la ecuación
de la factura (C1 de `billing:audit-books`), la coherencia del arrastre (C13), anular, borrar
y «marcar como no pagada» funcionan sin una regla nueva. La única regla nueva está en
`BillingService::chargeablePendingCarryovers()`: de cada acuerdo, sólo la cuota de número más
bajo que siga pendiente.

**Dos modos, a elección del asesor** (`customer_installations.installments_mode`):

| | `monthly` | `separate` |
|---|---|---|
| Facturas que recibe el cliente | Una al mes (la mensualidad trae la cuota) | La mensualidad + una por cuota |
| Cuándo cuenta para mora/corte | Si no paga la mensualidad | Cuando vence cada cuota |
| Tope de facturación | No le afecta | Las cuotas que **no han vencido** no cuentan (`pendingInvoiceCount`) |
| Cliente «no facturar» | Las cuotas no se cobran (aviso al guardar) | Se cobran igual |

**Quién la arma:** `InstallationInstallmentPlanner::sync()`, llamado desde
`InstallationBillingService::syncPayment()` dentro de la misma transacción que la factura.
Calcula lo que la madre debe *antes* de financiar (total − asignado − saldo a favor −
faltantes ya arrastrados), deja fijo lo ya **cobrado** y reparte lo que falta. «Cobrada» es,
en `monthly`, la cuota que ya viajó a una mensualidad; en `separate`, la que su factura ya
recibió dinero. Lo que no cuadra (menos cuotas que las cobradas, cambiar de modo con cuotas
cobradas, un saldo por debajo de lo cobrado) se rechaza con 422 y, como el controlador
envuelve orden + factura en una transacción, la orden tampoco queda a medias. Las facturas
aparte intactas se reescriben **en su sitio**; las sobrantes se **anulan**, nunca se borran.

**Lo que no hace, a propósito:** no cobra intereses (es un diferimiento, no un crédito), no
tiene calendario propio en modo `monthly` (la cuota sigue al ciclo de facturación del router:
si una mensualidad se anula, la cuota se corre un mes) y no emite avisos propios.

**También para cargos de ticket (2026-11-25).** El planificador ya no recibe la orden sino un
`AppSupportInstallmentPlan` (modo, número de cuotas, primer vencimiento y el *concepto* con
que se nombra el origen: «instalación» o «ticket #N»). `TicketChargeInstallments` lo usa sobre la
factura `service_charge` del cargo, con la misma cuenta de lo debido. Las cuotas aparte son del
mismo tipo que la madre (eso las reconoce como «factura propia») y **no** llevan `ticket_id`, para
que la lista de cargos del ticket no las sume dos veces. Para el tope de facturación, una factura
futura que es vehículo de una cuota no cuenta, sea del tipo que sea (antes sólo miraba
`installation`). No hay columnas nuevas: el plan de un cargo se lee de sus filas de cuota.

**Dos arreglos que salieron del camino.** `syncPayment()` recalculaba el saldo ignorando los
faltantes de abonos parciales ya arrastrados (re-guardar la cartera los volvía a deber), y
volver a guardar la cartera de una factura **anulada** la resucitaba. Ver bitácora § 113.

**Qué pago es de la cartera (KAN-124).** `syncPayment()` sólo gestiona el pago marcado con
`payments.installation_id` de la orden. Los abonos que entran por Facturación sobre la misma
factura no llevan esa marca: la cartera no los edita ni los borra, aunque cuentan para el
saldo. Antes tomaba la primera asignación de la factura y podía borrar un abono ajeno. Ver
bitácora § 116.

**Cuánto cubre la cartera (P-103).** El pago de la cartera se asigna como máximo por lo que la
factura todavía debe: total − otros pagos − saldo a favor aplicado − faltantes arrastrados.
Lo que sobra se vuelve saldo a favor (un cobro de más del instalador), **salvo** que haya abonos
de Facturación. En ese caso el exceso casi siempre es el mismo dinero anotado dos veces, y se
rechaza con 422 (`ValidationException` en `payment_received`). Como el controlador envuelve
orden + factura en una transacción, la orden tampoco se guarda. Ver bitácora § 141.

### Plantillas de documentos (`app/Services/Templates`)

Cada tenant puede personalizar el cuerpo de 3 documentos (factura, contrato, hoja de
instalación), almacenado en `document_templates.body_html` (una fila por
`tenant_id` + `type`). Sin fila, o con `is_active = false`, se usa la vista Blade legacy
(`billing/invoice_pdf`, `documents/contract_pdf`, `documents/installation_sheet_pdf`) —
zero-regression: personalizar es opt-in.

**`TemplateRenderer`** es el único punto de entrada (`renderInvoice`, `renderContract`,
`renderInstallationSheet` + sus `preview*`). Con fila activa, decide entre dos modos según
`is_advanced_mode`:

| | Modo seguro (`is_advanced_mode = false`) | Modo avanzado (`true`) |
|---|---|---|
| Qué edita el tenant | Un fragmento de body, insertado en un shell Blade fijo (`documents/shells/*_shell.blade.php`) | El documento HTML completo (`<html><head><style>…</style></head><body>…</body></html>`) |
| Sanitizer | `TemplateSanitizer` — allowlist acotado (`p`,`ul`,`table`,`span[style]`…), sin `<div>` ni `<img>` | `AdvancedTemplateSanitizer` — allowlist amplio (`div`,`table`,`img[src]`,`h1-h6`,`class`…), `id`/`style` en todos los tags (`Attr.EnableID=true`, auditoría 2026-08-03) + CSS vía `Filter.ExtractStyleBlocks`/CSSTidy |
| Render | `Pdf::loadView('documents.shells.*_shell', ['body' => $html, …])` | `Pdf::loadHTML($html)` directo, sin shell |

**Tamaño y orientación de página** (2026-08-05) — cada plantilla lleva su propio
`page_size` / `page_orientation` y `TemplateRenderer::applyPaper()` los aplica con
`setPaper()` en los 6 caminos (3 `render*` + 3 `preview*`), en ambos modos. La ruta legacy
(sin fila en `document_templates`) **no** se toca: sigue con el default de
`config/dompdf.php`, que es lo que hacían todas antes.

El motivo es concreto y no cosmético: un contrato a dos columnas — el formato CRC estándar
en Colombia, y el que exportan sistemas como WispHub — necesita ~950 px de ancho. A4
vertical da ~698 px útiles a 96 dpi, así que dompdf aprieta el diseño y descuadra la
maquetación entera; A4 horizontal da ~1027 px y cabe intacto. Sin esta opción, la única
salida era rediseñar el contrato, que es un formato regulado.

`applyPaper()` **revalida** contra `DocumentTemplate::PAGE_SIZES`/`PAGE_ORIENTATIONS`
aunque `UpdateDocumentTemplateRequest` ya validó en la entrada: `setPaper()` con un tamaño
desconocido no lanza excepción, se queda en silencio con un canvas raro, y eso es peor que
ignorar el valor. Una fila con basura (escritura directa a la BD, migración desde otro
sistema) cae al default.

**`PdfPageGeometry`: una sola definición de la geometría** (2026-08-06) — el editor visual
tenía sus propias constantes de papel y margen, copiadas a ojo (1,27 cm en vez de los 1,2 cm
reales de `@page` en `dompdf/lib/res/html.css`). Dos copias del mismo número en dos lenguajes
distintos, y nada fallaba cuando se separaban: sólo el PDF salía distinto a lo que el tenant
veía en pantalla. Ahora el frontend **no calcula ningún milímetro** — pide los números a
`GET /document-templates/{type}` (`page_metrics`, `editor_base_css`, `editor_fragment_css`).

| Qué expone | Para qué |
|---|---|
| `metrics()` / `allMetrics()` | Hoja e área imprimible en px a 96 dpi para las 6 combinaciones de tamaño × orientación (A4 vertical = **703 × 1032 px**, no los 698 × 1027 que el editor asumía) |
| `documentBaseCss()` | Se inyecta en el PDF de modo avanzado **antes** del `<style>` del tenant. Declara lo que dompdf ya hacía por defecto (`@page{margin:1.2cm}`, `body{margin:0}`), así que no mueve ni un píxel de los documentos existentes: su valor es fijar el contrato para que el editor no tenga que adivinarlo |
| `editorBaseCss()` | Apaga las diferencias entre los defaults del navegador y los de dompdf: margen del `body` (8 px vs 0), familia (`serif` → Times-Roman), `font-size: medium` (12 pt) y `line-height: normal` (**1.2** en dompdf, ~1.15 en el navegador — un 4 % de deriva vertical, casi una línea por página) |
| `editorFragmentCss($type)` | Tipografía del shell fijo, para el **modo seguro**: ahí el fragmento no es el documento, va dentro de `.custom-block` del shell y hereda su letra (DejaVu Sans a 9/11/12 px según el tipo) |

`PdfPageGeometryTest` no comprueba que la clase "haga bien la cuenta": lee los valores del
dompdf instalado (su hoja de estilos, `CPDF::$PAPER_SIZES`, `Css\Style::$default_line_height`)
y del Blade de cada shell, y falla si se separan. Es la red que faltaba la primera vez.

**Dos vistas previas distintas, ninguna con su propio renderizador:**

| | Qué previsualiza | Punto de entrada |
|---|---|---|
| **De plantilla** (Configuración → Plantillas) | Un `body_html` en borrador, con datos de muestra | `TemplateRenderer::preview*` |
| **De documento real** (detalle de instalación) | La hoja **de esa orden**, sin firmas, para que el cliente o el prospecto lea lo que va a firmar | `CustomerInstallationController::buildSheetPdf()`, el mismo que usa `/sign` antes de guardar el `CustomerDocument` |

La segunda no persiste nada (ni documento, ni firma, ni cambio de estado) y acepta la hoja
en borrador para reflejar lo que el técnico tiene en pantalla sin haberla guardado. Que
comparta `buildSheetPdf()` con la firma es el punto: lo que el cliente lee y lo que se
archiva no pueden divergir.

**Un documento firmado por tipo** (2026-08-05): `sign()` y `signContract()` devuelven `409`
si ya existe la hoja de esa orden / el contrato de ese cliente, en vez de acumular PDF casi
idénticos sin saber cuál vale. El contrato se comprueba **antes** de `ContractNumberService::allocate()`
para no gastar un consecutivo en un documento que no se genera. El bloqueo mira los
`customer_documents` con `signed = true` (las fotos van con `signed = false`), así que borrar
el anterior habilita volver a firmar.

**Las fotos de la instalación no van dentro del PDF** (2026-08-05): se retiró la galería de
la vista legacy, del shell y el bloque `{{instalacion.fotos}}`. Se consultan en los documentos
del cliente; dentro del PDF nunca llegaron a verse porque se resolvían con `public_path()`
mientras se almacenan en S3. Reponerlas exigiría incrustarlas como data URI leyéndolas de S3.

**Placeholders** — dos tipos, mismo motor de sustitución (`PlaceholderResolver::apply()`,
`BlockMarkerInjector`), reutilizado sin cambios entre ambos modos:

- **Escalares** (`{{cliente.nombre}}`, `{{factura.total}}`…) — texto plano, `htmlspecialchars()`
  al sustituir. Un token desconocido (typo, o de otro tipo de documento — ej. `{{factura.*}}`
  dentro de un contrato) se blanquea a `''`; es una decisión consciente, no un bug: un typo
  nunca debe romper el render. Desde el 2026-08-06 ya **no** es silencioso —
  `TemplateDiagnostics` lo reporta por `X-Template-Warnings` (ver más abajo).
- **De bloque** (`{{factura.tabla_items}}`, `{{instalacion.firma_cliente}}`,
  `{{instalacion.firma_tecnico}}`, `{{empresa.logo}}`) — HTML de confianza pre-renderizado por el
  servidor (tabla de ítems, galería de fotos, imagen de firma/logo), **nunca** sanitizado (necesita
  `<img>`/`colspan`, prohibidos en el allowlist del tenant). Se insertan vía `BlockMarkerInjector`:
  cada token se reemplaza primero por un marcador opaco de alta entropía (`Str::random()`), el HTML
  se sanitiza/procesa, y sólo entonces se localiza el marcador en el árbol DOM (`DOMDocument`) y se
  reemplaza por el fragmento real — nunca con un `str_replace` directo, porque el tenant podría
  haber puesto el token dentro de un atributo HTML y corromper la estructura. Un marcador que no
  se pudo insertar (posición inalcanzable) se blanquea igual, se loguea, y se reporta vía el
  header `X-Template-Warnings` en el endpoint de vista previa.
  `{{empresa.logo}}` (auditoría 2026-08-03) resuelve a una ruta LOCAL en disco
  (`public_path('storage/'.$tenant->logo)`, mismo patrón que `invoice_shell.blade.php`), nunca una
  URL — inmune a `enable_remote=false` porque dompdf no hace ningún fetch de red. Es el primer
  bloque presente en **contrato**, rompiendo deliberadamente la invariante previa de "contrato sin
  bloques" (`config/document_placeholder_blocks.php`). `BlockPlaceholderResolver::resolveLogo()`
  normaliza backslashes a `/` en la ruta antes de renderizar el fragmento — el serializador de
  libxml usado por `BlockMarkerInjector` percent-codifica `\` en atributos URI, lo que rompería la
  ruta en un entorno de desarrollo Windows (en producción, Linux, la ruta ya usa `/` y nunca ocurre).
  `{{contrato.firma_cliente}}` (auditoría 2026-08-04) es el segundo bloque de contrato — en modo
  seguro la firma la sigue imprimiendo el shell fijo (`contract_shell.blade.php`, fuera de
  `body_html`), pero en **modo avanzado no hay shell**: sin este bloque, la firma real que
  `CustomerDocumentController::signContract()` captura y pasa a `TemplateRenderer::renderContract()`
  no tenía NINGÚN lugar donde insertarse — se perdía en silencio en cualquier contrato de modo
  avanzado. Descubierto al preparar un HTML real de prueba para validar contra producción, no en
  el diseño original del modo avanzado (2026-08-01).

**Plantillas base** (`DocumentStarterLibrary`, auditoría 2026-08-06) — el editor abría en
blanco. El sistema siempre tuvo un formato base (`resources/views/documents/*.blade.php`, el
que usa cuando no hay plantilla personalizada), pero vivía en Blade con acceso a objetos
(`$invoice->total`), así que no era ni editable ni mostrable en el editor: el tenant tenía que
escribir un documento entero desde cero o pegar el de otro sistema — que es justamente de
donde venían los reportes de plantillas migradas. Los cuerpos viven en
`resources/document-starters/{tipo}/{slug}.html` como **HTML plano, no vistas Blade**: Blade
interpretaría `{{marcador}}` como una expresión PHP y reventaría al compilar. El catálogo
(`config/document_template_starters.php`) fija además el modo y el papel con los que cada
plantilla tiene sentido — el contrato CRC es a dos columnas y sólo cabe en horizontal; el
contrato mexicano se abre en Carta y no en A4. Hay 9: factura y acta de instalación genéricas,
y 7 contratos (genérico + los formatos regulados de Colombia, México, Argentina, Perú, Chile y
Bolivia). El
`slug` llega por URL: sólo se convierte en ruta de disco después de existir en el catálogo,
nunca por concatenación. Dos pruebas cierran el ciclo: ninguna plantilla base puede usar un
marcador que el sistema no resuelva, y todas tienen que producir un PDF real sin avisos.

**El editor visual es un iframe, no un editor de texto enriquecido** (auditoría 2026-08-06).
Hasta esa fecha el modo seguro usaba Quill, que normaliza cualquier HTML a su propio modelo
interno: tablas, `<div>`, `<style>` y documentos completos no existen para él. Como el
interruptor de modo avanzado sólo cambiaba qué componente se monta sobre el mismo `draftHtml`,
salir de modo avanzado hacía que Quill parseara el documento del tenant, se quedara con lo que
entendía —casi nada— y **reescribiera el resultado vacío en el modelo**. No era que "no
renderizara": borraba. `HtmlDocumentEditor.vue` edita dentro de un `<iframe>` con el body en
`contentEditable`, lo que resuelve las dos cosas a la vez: preserva el HTML tal cual (el
navegador no lo normaliza a ningún modelo) y aísla el `<style>` del tenant, que en la misma
página se aplicaría al panel de configuración entero. El componente recuerda si el valor que
recibió era un documento completo o un fragmento, para devolver lo mismo que le dieron — el
modo seguro guarda un fragmento que va dentro del shell fijo, el avanzado un documento entero,
y confundirlos rompe el render.

**El editor edita dentro de la hoja real, no dentro de la pantalla** (auditoría 2026-08-06,
segunda pasada). El iframe fija el ancho del body al **área imprimible de verdad**, que desde
la tercera pasada llega calculada del backend (`PdfPageGeometry`, ver arriba) en vez de
recalcularse aquí: 703 px en A4 vertical, 1032 px en horizontal. Sin esa restricción el editor
era tan ancho como el panel, así que un diseño de 950 px se veía perfecto ahí y en el PDF se
salía de su columna y se montaba sobre la de al lado. Encima se dibujan los cortes de página
con `html::before` — un pseudo-elemento, que no existe en el DOM y por tanto es imposible que
acabe dentro del HTML guardado. La misma hoja de estilos marca las `<img>` remotas en rojo
translúcido: el navegador las descarga y dompdf no (`enable_remote = false`), así que sin
marcarlas el editor prometía una imagen que el PDF nunca iba a mostrar. La caja de la hoja
fuerza sólo **ancho y centrado**, con `box-sizing: border-box`: el `padding` y los márgenes
verticales del `body` se dejan al tenant porque dompdf **sí** se los aplica, y forzarlos a cero
era otra forma de mostrar un documento que el PDF no iba a reproducir. Todo eso vive en un
`<style>` con id conocido que `readValue()` quita de una copia del documento antes de
serializar, junto con el `contenteditable` del body.

`HtmlDocumentEditor` emite además una medición (`@fit`) con el ancho que pide el contenido
frente al que deja la hoja, y la pantalla la convierte en un aviso accionable con el número
exacto y un botón para girar la hoja. Es la causa nº 1 de los PDF con los textos montados.

**Vista previa del PDF real, al lado del editor** (auditoría 2026-08-06, tercera pasada) —
el editor es un navegador imitando a dompdf y esa imitación tiene un techo. `Configuración →
Plantillas` muestra ahora el **PDF de verdad** en un panel junto al editor: mismo endpoint
`POST /document-templates/{type}/preview`, mismo `TemplateRenderer`, mismo dompdf que los
documentos reales, en un `<iframe>` sobre un blob. Se regenera con *debounce* de 1,2 s tras
dejar de escribir, o al cambiar de modo/tamaño/orientación; las respuestas que llegan
desordenadas se descartan por id de petición, y mientras se regenera **se sigue viendo el PDF
anterior** (poder comparar antes/después de un cambio es la mitad del valor). Con el editor
vacío no se pide nada: `body_html` es obligatorio en el endpoint. Los avisos de
`X-Template-Warnings` se refrescan con cada render, así que el panel de diagnóstico deja de
depender de que alguien pulse "vista previa".

**`{{empresa.logo}}` se dibuja como imagen dentro del editor** — el marcador se sustituye por
la `<img>` real (misma URL de `storage/`, mismas medidas que `documents/blocks/logo.blade.php`)
sólo para mostrarlo, y `readValue()` lo devuelve a texto sobre la copia que serializa, así que
la URL **nunca** se guarda: el día que el tenant cambie de logo, los documentos salen con el
nuevo. La sustitución se hace únicamente en posiciones de texto — el HTML se parte en etiquetas
y contenido y las etiquetas se devuelven intactas — por el mismo motivo que `BlockMarkerInjector`
no inserta bloques dentro de atributos.

> **Límite conocido:** el editor sigue siendo un navegador y el PDF lo genera dompdf, que
> implementa un subconjunto pobre de CSS. El ancho de hoja, los cortes de página, la tipografía
> base, las imágenes y las fuentes no soportadas ya están cubiertos o avisados, pero `float`,
> `position` y flexbox seguirán comportándose distinto — para eso está el panel del PDF real.
> La paridad exacta en el propio editor exige cambiar el motor por un navegador headless — ver
> `MEJORAS_RECOMENDADAS.md`.

**Diagnóstico de la plantilla** (`TemplateDiagnostics`, auditoría 2026-08-06) — capa aparte
del render, que **no** cambia lo que se sustituye: inspecciona el `body_html` **crudo** (antes
de sanear, que es lo que el tenant ve en el editor) y devuelve hallazgos con un mensaje ya
armado. Existe porque "token desconocido → blanco" y "el sistema no funciona" son
indistinguibles desde la interfaz: el usuario ve su HTML correcto y los datos vacíos, sin
ninguna pista. Detecta seis cosas: marcador de otro sistema con llaves (`{{plan_internet.precio}}`)
y sin llaves (`NUMERO_CONTRATO_TAG`, que aquí es texto y se imprime literal), token válido pero
de **otro tipo** de documento, typo genuino (sugerencia por distancia de Levenshtein, con
umbral corto a propósito: una sugerencia equivocada manda a cambiar el marcador que sí estaba
bien), `<img>` remota (dompdf con `enable_remote = false` nunca la descarga), **fuente que
dompdf no tiene** (2026-08-06: sólo conoce las 14 base del PDF y las DejaVu que trae; una
plantilla de Word con `font-family: Calibri` se ve bien en el editor y en el PDF cae a Times,
que es más angosta, así que el texto ocupa distinto y los saltos de página se mueven — no se
avisa si la pila **termina** en una familia conocida, porque entonces sí funciona) y los bloques
huérfanos que ya reportaba `BlockMarkerInjector`. Las equivalencias viven en
`config/document_placeholder_aliases.php` — catálogo **de diagnóstico**, no de resolución: la
traducción no es automática porque una equivalencia puede no aplicar al caso concreto
(`fecha_instalacion` es la fecha de firma en un contrato y la de la orden en una hoja de
instalación) y porque traducir en silencio dejaría la plantilla guardada diciendo una cosa y
el PDF imprimiendo otra. Se expone por `X-Template-Warnings` en la vista previa y por la clave
`warnings` al guardar (guardar **activa** la plantilla: es el momento en que más importa).

**Reglas de seguridad no negociables** (ambos sanitizers, verificadas con test dedicado —
`TemplateSanitizerTest`, `AdvancedTemplateSanitizerTest`): `<script>` y atributos `on-*` siempre
bloqueados (nunca se activa `HTML.Trusted`); `url()`, `@import`, `expression()`, `behavior` en
CSS siempre bloqueados (ninguna propiedad que sólo tenga sentido con `url()` está en el
allowlist); `position`/`top`/`left`/`right`/`bottom`/`z-index` nunca disponibles (requieren
`CSS.Trusted`, que tampoco se activa — evita overlays que oculten/falsifiquen contenido en un
documento fiscal/legal); `config/dompdf.php` fuerza `enable_remote = false` explícito (no
depende del default del paquete).

**Correcciones de paginación para dompdf** (`AdvancedTemplateSanitizer::fixDompdfPaginationQuirks()`,
auditoría 2026-08-04) — una sola pasada de DOM sobre el body ya saneado, motivada por plantillas
reales exportadas del editor WYSIWYG de WispHub que producían PDFs con páginas en blanco:
(a) `page-break-before` en el **primer** elemento del documento se retira (dompdf inserta una página
vacía porque no hay página anterior de la que romper; un navegador lo ignora) — el resto de saltos
se respeta tal cual; (b) las **alturas fijas** (`height`, atributo o CSS) se retiran de toda la
familia `<table>`, no de `<img>`/`<div>` donde son legítimas. Medido sobre un contrato real: sólo
quitando las alturas, el PDF pasa de 8 páginas con 3 en blanco a 7 con 1. `width` **sí** se conserva
como atributo en `table`/`td`/`th` — es como esas plantillas arman su layout de columnas, y sin él
dompdf cae en auto-layout y rompe la maquetación.

**Selectores `html`/`body` del tenant** (`AdvancedTemplateSanitizer`, auditoría 2026-08-06) —
`Filter.ExtractStyleBlocks` valida cada selector contra los elementos de `HTML.Allowed` y tira
la regla entera si no lo reconoce. `body` y `html` no son elementos que HTMLPurifier sepa
modelar (declararlos en `HTML.Allowed` lanza *"Element 'body' is not supported"*), así que
**toda** regla `body { … }` desaparecía en silencio — y ahí es exactamente donde una plantilla
exportada de Word o de otro panel pone su tipografía base: `font-family`, `font-size`,
márgenes, ancho. El PDF salía con los defaults de dompdf mientras el editor mostraba la letra
del tenant: el mismo documento, distinto en cada lado, sin que nada fallara. La solución es un
enmascarado de ida y vuelta — antes de purificar, los selectores `html`/`body` de cada
`<style>` se reescriben como clases y después se devuelven a su nombre. Sólo se toca la parte
de **selector** de cada regla (el CSS se recorre carácter a carácter para distinguir selector
de declaraciones, incluidas las reglas anidadas dentro de un `@media`), y `.body-note`, `#body`
o un valor de declaración que contenga esa palabra quedan intactos. Las **declaraciones** pasan
por el mismo allowlist de CSS que cualquier otra regla: rescatar el selector no abre ningún
agujero, y hay test dedicado que lo verifica.

> Las plantillas guardadas **antes** de este arreglo ya perdieron sus reglas `body`/`html` en
> disco (se descartaron al guardar). Volver a pegar el HTML original las recupera; no hay
> migración posible porque el original no se conservó.

**Imágenes embebidas (`data:`)** (2026-08-06) — `URI.AllowedSchemes` acepta ahora `data`
además de `http`/`https`. Es el único esquema que produce una imagen que de verdad sale en el
PDF: las `http(s)` no se descargan nunca (`enable_remote = false`), así que una imagen pegada
en la plantilla quedaba rota sin alternativa. No es un pase libre — el manejador de
HTMLPurifier sólo acepta `image/jpeg`, `image/gif` y `image/png`, comprueba el tipo **real de
los bytes** (`exif_imagetype`/`getimagesize`, no el mime que declara la URI) y reescribe la URI
a partir de eso; SVG queda fuera precisamente porque puede llevar script. dompdf ya tenía
`data://` en `allowed_protocols`.

> **Limitación conocida, no corregida en el sanitizer:** dompdf no parte una celda de tabla entre
> páginas — si un `<td>` excede el alto de la hoja, lo empuja entero (dejando la anterior en blanco)
> y **recorta el excedente sin avisar**. La solución es del lado de la plantilla (usar `<div>` para
> contenido largo, no una celda). No se automatiza porque saber si el contenido desbordará exige
> renderizar, y convertir tablas a divs a ciegas alteraría el diseño del tenant. Ver
> `docs/MEJORAS_RECOMENDADAS.md` P-8.

`AdvancedTemplateSanitizer` habilita `id` (`Attr.EnableID=true`, auditoría 2026-08-03) — necesario
porque plantillas reales de clientes exportadas de WispHub usan selectores CSS por id
(`#clausulas{...}`), que antes se perdían en silencio (`id` se descarta siempre si no está este
flag, aunque esté declarado en `HTML.Allowed`, verificado empíricamente). HTMLPurifier valida el
valor (rechaza ids con sintaxis inválida, ej. `javascript:alert(1)`) y fuerza unicidad en todo el
documento (un `id` duplicado se descarta en la 2ª aparición) — no es un bypass. El riesgo típico
de este flag (colisión de id con la página que aloja el contenido) no aplica aquí: la salida es
siempre un PDF standalone vía `Pdf::loadHTML()`, nunca se embebe en otra página. Una plantilla ya
guardada **antes** de este fix perdió su `id` de forma permanente en `body_html` (la sanitización
corre una sola vez, al guardar) — requiere volver a pegar/guardar el HTML para recuperarlo.

### Firma remota de contratos (`ContractSigningService` + `PublicContractController`)

El cliente firma su contrato desde un enlace en el celular, sin cuenta ni sesión. Es el
**único punto del sistema donde una petición sin autenticar escribe un documento legal**,
así que casi todo el diseño gira alrededor de esa frase.

**Un solo servicio para los dos caminos.** Existen dos entradas a la misma operación —
firma presencial (`CustomerDocumentController::signContract`, con un empleado autenticado)
y firma remota (`PublicContractController::sign`, autorizada por el token) — y todo lo
delicado es común: el candado de un solo contrato vigente por cliente, la reserva del
consecutivo con `lockForUpdate` y el orden entre reservar, renderizar y guardar.
`ContractSigningService::sign()` es ese punto único; duplicarlo en dos controladores
significaba, tarde o temprano, dos huecos distintos en la numeración del ISP.

**El token no se guarda.** `contract_signature_links.token_hash` es el SHA-256 del token,
igual que `personal_access_tokens`. El token en claro sólo existe en la respuesta que lo
genera. Consecuencia directa y deliberada: **no hay "reenviar el mismo enlace"** — ni el
servidor puede reconstruirlo. Un reenvío es siempre un enlace nuevo, y emitirlo revoca el
anterior dentro de la misma transacción.

**Tres pasos, no uno.** `show` (portada con lo mínimo: nombre de pila y del ISP) → `verify`
(últimos 4 de la cédula; recién ahí sale el contrato completo) → `sign` (que **vuelve** a
exigir esos 4 dígitos, porque un `POST` directo se saltaría `verify` sin despeinarse). Un
cliente sin cédula registrada queda exento de la verificación: lo contrario lo dejaría
encerrado fuera de su propio contrato.

**Defensas por capa.** Por enlace: expiración (72 h), un solo uso, revocable y 5 intentos
de verificación antes de quemarse. Por IP: `throttle:public-contract` (20/min, 120/h), que
es lo único que se puede contar cuando no hay usuario.

**Constancia de firma electrónica.** El PDF remoto lleva impresa la fecha, la hora, la IP y
el dispositivo (`documents/blocks/signature_audit.blade.php`), y el SHA-256 del archivo
queda en `customer_documents.content_sha256`. El hash **no** va dentro del PDF: se calcula
sobre el archivo ya renderizado, así que incluirlo lo cambiaría. La firma **presencial no
lleva constancia** — la presencia un empleado, y sus contratos siguen saliendo byte a byte
como antes de que existiera este flujo.

Esto es **firma electrónica simple** en el sentido de la Ley 527 de 1999: válida por
trazabilidad y consentimiento (la casilla de aceptación es explícita y obligatoria), no
firma digital certificada.

**El contrato se lee en HTML, no en PDF.** `TemplateRenderer::renderContractHtml()` produce
el mismo documento que `renderContract()` pero como cadena, y la página lo muestra en un
`<iframe srcdoc>`. Un PDF embebido era justo lo que no servía: Safari iOS no renderiza un
`data:application/pdf` en un iframe y el visor de Chrome Android abre el documento fuera de
la página, sacando al cliente del flujo a mitad de camino. El iframe además aísla el CSS
del documento, que trae selectores globales (`* { … }`) capaces de repintar la página
entera.

**Envío.** Correo (Brevo SMTP, automático) o enlace `wa.me` con el mensaje ya escrito, que
dispara el operador desde su propio teléfono. No se usa la API de WhatsApp de Meta a
propósito: sólo deja iniciar conversaciones con plantillas aprobadas una a una, mientras
que `wa.me` funciona siempre y sin trámite previo. `sent_at` se marca **sólo** cuando el
servidor envió algo de verdad; afirmar lo contrario ensuciaría la constancia del contrato.

### Managers MikroTik (`app/Services/MikroTik`)

| Manager | Recurso RouterOS |
|---|---|
| `QueueManager` | `/queue simple` |
| `PcqManager` | `/queue type` + `/ip firewall address-list` |
| `HotspotManager` | `/ip hotspot user` + `user profile` |
| `PppProfileManager` / `PppSecretManager` | `/ppp profile`, `/ppp secret` |
| `DhcpLeaseManager` | `/ip dhcp-server lease` |
| `IpMacBindingManager` | ARP estático + filtro por par IP/MAC |
| `FirewallRulesManager` | `/ip firewall filter` + `address-list` de suspendidos |
| `SuspensionManager` | Alta/baja en la address-list de morosos |
| `InterfaceReader` | Lectura robusta de interfaces WAN (multi-variante) |
| `RouterEndpointResolver` | Resuelve la IP real del router en el overlay (en WireGuard es fija; en L2TP corrige la deriva del pool) |
| `OverlayReachabilityProbe` | Verifica desde el CORE que el router **responda él mismo** en su dirección del overlay (`/ping ttl=1`) antes de intentar nada contra él |
| `SshTunnel` / `SshTunnelManager` | Túnel SSH hacia el CORE |
| `MikroTikApiProtocol` / `MikroTikConnectionManager` | Protocolo binario API |

### Comandos Artisan (`app/Console/Commands`)

| Comando | Propósito |
|---|---|
| `billing:generate-monthly {period?}` | Genera facturas del periodo (idempotente) |
| `billing:retry-failed` | Reintenta facturas fallidas con backoff 2h/6h/24h |
| `billing:verify-monthly` | Auditoría de *no-show*: detecta routers que no facturaron |
| `billing:auto-cut` | Corte automático por mora |
| `billing:reconcile-suspensions` | Reconcilia DB ⇄ RouterBoard (re-corta lo no confirmado) |
| `billing:reconcile-reconnections` | Reconcilia en el sentido inverso (reabre lo que la BD da por activo y el equipo no confirmó) |
| `billing:verify-cuts` | Auditoría de *no-show* de cortes |
| `billing:verify-orphan-payments` | Auditoría de caja: dinero recibido que ya no respalda factura ni saldo |
| `billing:audit-books` | **Cierre de libros**: las catorce invariantes contables. Lector puro |
| `billing:statement` | Extracto conciliable de un mes bajo todos los criterios, con el precio de cada diferencia |
| `billing:repair-paid-suspended {--tenant=} {--apply}` | Reconecta a los que ya pagaron pero quedaron marcados suspendidos (arranca en dry-run) |
| `vpn:verify-tunnels` | Alerta los routers sin túnel vivo contra el CORE |
| `vpn:wireguard-residue {--apply} {--stale=60}` | Lista lo que ISPWatch dejó de WireGuard en el CORE (interfaz `ISPWatch-WG`, direcciones, peers). Con `--apply` retira lo suyo sin uso; nunca lo que no lleva su marca. Se niega si WireGuard está encendido |
| `billing:send-reminders` | Recordatorios de pago |
| `billing:process-overdue` | Procesamiento manual de morosos |
| `billing:simulate` | Simulador del ciclo completo |
| `billing:void-courtesy {period?}` | Anula facturas de planes de cortesía |
| `billing:generate-tenant {tenant} {period} {--dry-run}` | Facturación puntual por tenant |
| `contracts:remind-unsigned {--after=24} {--dry-run}` | **Un** recordatorio por enlace de firma sin usar (emite uno nuevo: el viejo no se puede reenviar) |
| `traffic:collect` | Muestreo de contadores WAN |
| `traffic:prune {--days=30}` | Poda de muestras finas |
| `migrate:both` | **Aplica migraciones a `ispwatch_dev` y `public` a la vez.** No se usa desde local para una migración nueva: `public` migra en el despliegue (job `migrate`, *PRE_DEPLOY*) |
| `db:sync-dev` | Copia `public` → `ispwatch_dev` |
| `db:fix-sequences` | Repara secuencias de PostgreSQL desincronizadas |
| `documents:migrate-to-s3 {--dry-run}` | Migra documentos locales a S3 |
| `documents:audit-storage {--tenant=} {--show=50}` | **Solo lectura.** Lista los documentos de cliente sin archivo en S3, separa los anteriores al 2026-07-29 y no cuenta como perdido un error de consulta (P-9) |
| `router:diagnose-wan` | Diagnóstico de interfaz WAN |
| `router:probe-overlay {id?} {--tenant=}` | Sondea la flota: ¿qué routers responden de verdad en su dirección del overlay? |

---

## 6. Base de datos

- **Motor:** PostgreSQL sobre Supabase (pooler `aws-0-us-east-1.pooler.supabase.com:5432`).
- **Separación dev/prod por esquema:** la variable `DB_SCHEMA` selecciona `public`
  (producción) o `ispwatch_dev` (desarrollo) **dentro de la misma base de datos**.
  Desde local se migra sólo `ispwatch_dev`; `public` migra en el despliegue (job `migrate`
  de App Platform). `migrate:both` existe para igualar ambos, pero no se usa desde local.
- **55 tablas de aplicación** + tablas de infraestructura Laravel (`cache`, `jobs`,
  `sessions`, `migrations`, `personal_access_tokens`) + tablas PostGIS
  (`spatial_ref_sys`, vistas `geometry_columns`/`geography_columns`).
- **RLS activado** en el esquema `public` (rol `anon` recibe 401): el frontend ya no
  accede directamente a Supabase, todo el acceso a datos pasa por la API Laravel.

Detalle completo en [`BASE_DATOS.md`](BASE_DATOS.md).

---

## 7. Servicios externos

| Servicio | Uso | Configuración |
|---|---|---|
| **Supabase (PostgreSQL)** | Base de datos | `DB_*` |
| **Amazon S3** | Documentos de cliente (cédulas, contratos firmados) — bucket privado, URL temporal de 30 min | `AWS_*`, `FILESYSTEM_DISK` |
| **Brevo (SMTP)** | Correo transaccional: verificación, factura creada, recordatorio, tickets | `MAIL_*` |
| **WhatsApp Cloud API (Meta Graph v18)** | Plantillas de recordatorio de pago | `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_BUSINESS_ACCOUNT_ID` |
| **Google Maps JS API** | Mapa de clientes (clave **por tenant**, cifrada en BD) | `tenant.google_maps_api_key` |
| **MikroTik CORE** | Punto de entrada SSH/API a toda la red de routers | `MIKROTIK_CORE_*` |
| **Converza** | Sistema externo que lee `router_outage_events` en **solo lectura** y difunde por WhatsApp la falla masiva | Contrato de datos, no HTTP |
| **Converza (Core Brain)** | Le cobra el SaaS a cada ISP. ISPWatch le pregunta por HTTP si el ISP está suspendido y, si lo está, le cierra el panel (§ 17) | `CONVERZA_URL`, `CONVERZA_SAAS_STATUS_TOKEN` |

> ⚠️ El lado Converza de la integración de falla masiva **no está en este repositorio**;
> ISPWatch únicamente registra los eventos append-only.

---

## 8. Integración MikroTik (el núcleo diferencial)

### Topología de conexión

Los RouterBoards de los clientes **no son accesibles directamente desde Internet**.
Se conectan por túnel contra un router **CORE** central. ISPWatch alcanza cada
router en dos saltos.

### Transporte del túnel: WireGuard o L2TP, por router

> **Desde el 2026-12-07 WireGuard está APAGADO en ISPWatch** (bitácora § 150). En
> el CORE, el WireGuard es de **otro aplicativo (Olterra)**; el transporte de
> ISPWatch es **L2TP**. El interruptor es `services.mikrotik.wireguard_transport`
> (`MIKROTIK_WIREGUARD_TRANSPORT`, por defecto `false`). Mientras esté apagado,
> `Router::vpnTransport()` devuelve `l2tp` para **todos** los routers aunque la
> columna diga `wireguard`. Ese método es el **transporte efectivo**, y por él
> pasa todo lo que decide a qué dirección marcar: `RouterEndpointResolver`,
> `VpnService::generateScript()` y `vpn:verify-tunnels`. No se usa la columna
> a pelo.
>
> Por qué: CORE_TOCAIMA (#45) quedó marcado como WireGuard en julio y ISPWatch
> marcaba a `172.18.16.2`, que no era suyo, mientras su túnel L2TP estaba vivo y
> sin usar. Las altas no se cargaban al router y los clientes que pagaban seguían
> cortados. El código WireGuard se conserva probado.
>
> **Desde el § 151, todo lo que mira el túnel usa el transporte efectivo.** *Verificar VPN*
> (`VpnService::verifyConnection`) lee en WireGuard el `last-handshake` del peer, no toca
> `router.ip` y avisa si el router sigue discando también por L2TP. La ficha
> (`GET /api/routers/{id}`) trae `vpn_transport_effective` junto a la columna, y la pantalla
> avisa cuando no coinciden. `vpn:wireguard-residue` retira del CORE lo que ISPWatch dejó y
> ya no usa. La lectura de duraciones de RouterOS vive en `App\Support\RouterOsDuration`,
> compartida por la verificación y `vpn:verify-tunnels`.
>
> **Desde el § 155 (1.11.0) la ficha también dice si el script se generó** (`vpn_configured`:
> `vpn_username` en L2TP, `wg_public_key` en WireGuard), y *Editar router* comprueba el túnel al
> abrir en vez de esperar un interruptor. Los dos scripts comparten
> `VpnService::managementServicesBlock()`: SSH y API encendidos **en los puertos de la ficha**
> (`puerto_ssh` / `puerto_api`, antes fijos a 22 y 8728) y la red del túnel sumada a
> *Available From* de los dos servicios cuando el ISP la tenía restringida. El firewall
> (`ISPWatch-CORE-MGMT`) y *Available From* son dos puertas distintas: el script ya abría la
> primera y desde aquí abre las dos.

La columna `router.vpn_transport` decide el transporte de cada equipo **cuando el
interruptor está encendido**. **No es una migración en curso, es un estado
permanente**: WireGuard existe desde RouterOS 7.1 y en v6 no lo hay. No hay
selección automática por versión: solo usa WireGuard un router marcado así en la
base.

**Cómo se lee la versión (`App\Support\RouterOsVersion`).** `router.firmware_version`
guarda tres formatos, los tres legítimos y los tres en producción: la versión cruda
(`7.23.1 (stable)`), la etiqueta de familia que escribe el formulario de routers (`v6`,
`v7` — el texto de la fila de `script_version`) y el id viejo de esa misma tabla (`2`=v7,
`3`=v6). `RouterOsVersion` los normaliza en un solo sitio para que el pipeline de cortes y
el del transporte no puedan discrepar: interpretar sólo el primero hacía que un equipo
marcado **v7 + WireGuard** recibiera en silencio el script L2TP.

| | WireGuard (v7) | L2TP/IPsec (v6) |
|---|---|---|
| Flujos | uno solo (UDP) | IKE udp/500 **+** datos udp/1701 |
| Identidad del peer | clave pública | IP + PSK + usuario PPP |
| IP de overlay | fija (`allowed-address`) | del pool, **deriva** al reconectar |
| Señal de salud | `last-handshake` del peer | presencia en `/ppp active` |
| Rango | `172.18.<tenant>.0/24` | `172.16.<tenant>.0/24` |

**Por qué se agregó WireGuard.** L2TP parte el túnel en dos flujos. Si el router
cliente tiene multi-WAN, balanceo o un src-nat que reescribe el origen, cada flujo
puede salir por una IP pública distinta: el CORE levanta la SA de IPsec contra la
primera, el paquete L2TP llega de la segunda sin política que lo cubra y —con
`use-ipsec=required`— lo rechaza (`no IPsec encryption while it was required`).
Eso dejó `CORE_TOCAIMA` 8 días caído en julio de 2026, con 212 clientes sin
gestión, reintentando cada 12 segundos.

WireGuard no puede fallar así: al ser un único flujo autenticado por clave
pública, el CORE aprende el endpoint venga de la IP que venga. Que la pública del
cliente cambie es irrelevante — lo que rompía era tener **dos a la vez**.

**Para la flota v6, que no puede migrar**, el script de provisión inyecta
obligatoriamente las defensas equivalentes, acotadas a la IP del CORE:
`ISPWatch-CORE-no-mark` (mangle output), `ISPWatch-CORE-no-nat` (srcnat) y
`ISPWatch-CORE-pin` (ruta /32 por el gateway activo, para el caso ECMP).

**El túnel L2TP lleva perfil PPP propio, y no es opcional.** WireGuard **fija** la
dirección del overlay (`/ip address add`); L2TP la **negocia** por IPCP, y ahí el perfil
del cliente puede pisarla. En un router que además es servidor PPPoE —o sea, casi todos
los CORE de cliente— el perfil `default` trae `local-address`: la IP con la que atiende a
sus abonados. Un `l2tp-client` que use ese perfil se queda con **esa** dirección e ignora
la del overlay, así que el túnel figura conectado en las dos puntas mientras el router
descarta todo lo que le mandamos. Por eso el script crea `ISPWatch-VPN` —un perfil sin
direcciones— y lo recrea en cada aplicación, **después** de quitar el `l2tp-client` (con la
interfaz puesta, el perfil está en uso y RouterOS rechaza el `remove`). Ver § 41 de la
bitácora: es el origen real del "la v7 funciona y la v6 no".

**Dos túneles desde una misma pública es la misma falla, en su forma peor.** No
hace falta multi-WAN: basta con que **dos secrets distintos disquen desde la misma
IP pública** —típicamente un equipo reaprovisionado cuyo `l2tp-client` viejo nunca
se quitó, o dos equipos de la misma sede tras un solo NAT—. Se reciclan
mutuamente y el router queda con dos direcciones de overlay, así que **todo lo
que el CORE inicia hacia él muere a mitad de camino** mientras el túnel *figura
activo*.

Medido en producción el 2026-08-13 sobre `CORE_SAN_ISIDRO`:

| Sesión | Overlay | `caller-id` | Uptime T1 | Uptime T2 (+67 s) |
|---|---|---|---:|---:|
| `6hRZFLsOnM` (CORE_SAN_ISIDRO) | 172.16.17.248 | 190.14.255.100 | 1m16s | 2m22s |
| `SV5YANDeKg` (huérfano VEN_CORE_VEGA) | 172.16.17.249 | 190.14.255.100 | 2m20s | **45s** ← recicló |
| `mL6b8SjaHa` (CORE_TOCAIMA) | 172.16.16.254 | 190.14.255.110 | 1h43m | 1h44m |

La sesión que no compartía pública llevaba casi dos horas intacta. Por eso el
`caller-id` **es** la señal: `PppSecretManager::sessionsSharingCallerId()` cruza la
tabla y lo reportan `vpn:verify-tunnels` (estado `DUPLICADO`, distinto de `DOWN`
porque el túnel no está caído), el botón *Verificar VPN* y la lectura de
interfaces WAN. Antes nada lo miraba: se decía "✅ VPN ACTIVA" y la gestión
fallaba a continuación sin que nada relacionara ambas cosas.

**Solo dos L2TP se pisan** (2026-12-07, bitácora § 150). El CORE arma la política
IPsec por IP pública y puerto 1701, y eso es lo que se disputan dos clientes
detrás del mismo NAT. Una sesión de otro tipo (SSTP, OVPN…) desde la misma
pública convive sin problema. Como el CORE es compartido con otro aplicativo,
`sessionsSharingCallerId()` ahora descarta las sesiones cuyo `service` se sabe
que no es `l2tp`. Sin `service` la sesión se trata como L2TP: callar un choque
real cuesta más que un aviso de más.

**Las claves las acuña ISPWatch** con phpseclib (X25519), no el router. Si
esperáramos a que el equipo nos entregara su clave pública haría falta un túnel
previo para leerla, y un router recién instalado no tiene ninguno.

**Trampa conocida:** el `listen-port` del cliente no se puede fijar a ciegas.
13231 es el default de RouterOS y lo ocupa el *Back To Home VPN* de MikroTik; si
choca, la interfaz queda deshabilitada con `Listen port already used`. Como el
cliente es quien disca, ese puerto es indiferente —el único que debe coincidir es
el `endpoint-port`, que es el del CORE—, así que el script busca uno libre.

### Los dos saltos

```mermaid
sequenceDiagram
    participant APP as Laravel (App Platform)
    participant CORE as Router CORE
    participant RB as RouterBoard cliente

    APP->>CORE: SSH (phpseclib) con clave ed25519
    Note over CORE: /system ssh-exec address=<ip overlay><br/>port=<puerto_ssh> user=… password=…<br/>command="…"
    CORE->>RB: SSH anidado
    RB-->>CORE: salida + exit-code
    CORE-->>APP: salida con marcas ISP_BEGIN / ISP_FAIL / ISP_END
```

**Dos problemas resueltos explícitamente en el código** (`BuildsCoreSshExec`):

1. **Puerto SSH del cliente.** RouterOS asume 22; despliegues reales lo mueven.
   Sin `port=` el operador veía `<connection failed> <ip>:22` y creía que el
   cliente bloqueaba. → columna `router.puerto_ssh`.
   Desde 1.11.0 (§ 155) el script del túnel deja el SSH del router en ese mismo
   puerto (`Router::sshPort()`); hasta entonces lo devolvía a 22 y pisaba la
   columna al volver a pegarlo.
2. **Deriva de IP en el overlay.** El secret PPP no tiene `remote-address` fijo, así que
   el CORE reasigna del pool `pool-vpn-<tenant>` en cada reconexión y `router.ip`
   queda obsoleto. → `RouterEndpointResolver` lee `/ppp active` del CORE, empareja por
   `vpn_username` y **reescribe la IP en BD**.

3. **Nadie tiene esa dirección.** Un túnel puede estar arriba —sesión en `/ppp active`,
   contadores subiendo— y aun así el equipo del otro lado **no haberse quedado con la
   dirección** que el CORE le asignó: entonces reenvía nuestros paquetes a su propio
   gateway en vez de contestarlos. Como el síntoma es silencio, cada camino lo reporta a
   su manera (tiempo de espera, login sin respuesta, `<connection failed>`) y ninguno
   nombra la causa. → `OverlayReachabilityProbe`.

#### `OverlayReachabilityProbe`: quién contesta, no si contesta

Un solo viaje al CORE resuelve la pregunta previa a todo lo demás:

```
:put ("ISP_ROUTE:" . [:len [/ip route find dst-address="<ip>/32"]]);
:put ("ISP_PPP:"   . [:len [/ppp active find address=<ip>]]);
/ping <ip> count=2 ttl=1
```

El `ttl=1` es lo que lo hace concluyente. Un paquete **entregado localmente** no decrementa
TTL, así que el dueño de la dirección contesta normal; uno **reenviado** sí lo decrementa, y
quien lo reenvía se delata con un `TTL exceeded` desde su propia dirección:

| Respuesta | Estado | Lectura |
|---|---|---|
| contesta la IP consultada | `alive` | el router está vivo y es él |
| contesta **otra** dirección | `foreign_hop` | nadie tiene esa IP; el paquete se fue por otro lado |
| no contesta nadie | `silent` | **ambiguo** — puede ser ICMP filtrado |
| el CORE no responde | `unknown` | sin veredicto |

Sólo `foreign_hop` **con** evidencia de que la dirección pertenece al overlay (ruta `/32` o
sesión PPP) corta el flujo: eso demuestra que no hay nada que reintentar. `silent` nunca
corta, y es deliberado — el propio script de provisión abre TCP 22/8291/8728 desde la red de
gestión pero **no** abre ICMP, así que un cliente bien configurado con *drop* por defecto en
el chain `input` no contesta ping y se administra sin problema.

### Antes de marcar: ¿este router se puede gestionar? (2026-09-23)

`Router::manageabilityIssue()` responde con una consulta a la base y sin tocar la red. Es la
primera compuerta de `RouterProvisioningService::suspendCustomer()` y `unsuspendCustomer()`,
justo detrás de la de RADIUS.

| Estado del router | Qué pasa |
|---|---|
| `radius = true` | Gestionable por delegación: no hay nada que escribirle |
| Con credenciales **y** (IP **o** usuario de VPN) | Gestionable: sigue el camino normal |
| Sin credenciales, o sin IP y sin VPN | **Se rechaza aquí**, con la razón escrita, y queda un log `failed` en `suspension_action_logs` |

**Por qué importa dónde vive esta comprobación.** La reconexión automática al pagar
(`BillingService::reactivateIfCleared()`) corre **dentro** de la petición HTTP que registra el
pago. Contra un equipo sin configurar, esa llamada encadena dos sesiones SSH —la del
resolver y la del `ssh-exec`— y espera los dos tiempos de espera completos; el gateway corta
con un **504** y el cajero ve un error por un pago que **sí** se guardó, porque la transacción
confirma antes. De ahí salían los cobros dobles: vuelve a cobrar «porque falló».

`reactivateIfCleared()` comprueba lo mismo antes de llamar al servicio y, si el equipo no es
gestionable, **no da al cliente por reactivado**: nadie le levantó el corte, así que sigue
suspendido y la respuesta del pago lo dice. La salida es una decisión humana —el botón
«Activar igualmente» del recaudo, que llama al endpoint de activación manual de siempre y
queda en `audit_logs` con su autor— y no un automatismo que mienta sobre el estado del
servicio.

**Escapado de comandos:** el comando interno usa comillas planas `"` (no `\"`), y una
única capa de `addslashes()` la aplica `coreSshExecCommand()`. Todo *statement* va
envuelto en `:do {} on-error={}` y delimitado con centinelas `ISP_BEGIN`/`ISP_FAIL`/`ISP_END`
para poder distinguir un fallo real de una salida vacía.

**La contraseña se escapa aparte, y con tres caracteres** (2026-09-22). Viaja dentro de una
cadena entrecomillada de RouterOS, donde `\` escapa, `$` interpola una variable y `"` cierra
la cadena. Hasta este cambio sólo se neutralizaban las comillas, así que una clave con `\` o
con `$` llegaba deformada al cliente y volvía como `authentication failure` — idéntica a una
credencial equivocada, y por eso irresoluble desde el panel. Lo hace un único `strtr()`:
encadenar `str_replace()` volvería a escapar las barras que introdujo el reemplazo anterior.

#### Los tres desenlaces de un `ssh-exec`, y por qué se distinguen

`DetectsSshExecFailures` clasifica la salida antes de que ningún manager la interprete. Los
tres casos terminan en «no se cargó al router», pero mandan a sitios distintos:

| Salida del CORE | Qué pasó | Dónde está el remedio |
|---|---|---|
| `<connection failed>`, `action timed out`, `connection refused` | La sesión SSH **no se abrió**. En el cliente no corrió nada | Timeout: primero el firewall de entrada del cliente (regla `ISPWatch-CORE-MGMT` con la red del túnel en uso, § 152), luego la IP overlay y el servicio SSH. `<connection failed>`: la IP, el puerto, el `available from` |
| `authentication failure` | La sesión se abrió y el cliente **rechazó la clave**. Tampoco corrió nada | Credenciales del router en ISPWatch, `address=` del usuario de RouterOS, o la IP ahora es de otro equipo |
| `bad parameter`, `no such item`, `exit-code ≠ 0` | El cliente ejecutó y **rechazó el comando** | El plan/perfil, el nombre de la cola, la sintaxis |

Desde 1.8.1 el corte y la reconexión (`SuspensionManager`) usan la misma clasificación; antes
devolvían el texto crudo del CORE y `RouterProvisioningService` lo cambiaba por un genérico.

El del medio es el que se añadió el 2026-09-22, y hasta entonces caía en el tercer cajón:
la palabra «failure» hace match con el vocabulario de error genérico, así que un rechazo de
credenciales se reportaba como «no se pudo crear/actualizar la queue» y mandaba al operador a
revisar una cola que nunca se llegó a intentar.

**La trampa del segundo caso** —y la razón de que el mensaje la nombre explícitamente— es que
la sesión la abre **el CORE desde su IP overlay**, no ISPWatch. Un usuario de RouterOS
restringido con `address=` a la IP vieja rechaza la contraseña **correcta**, mientras esa
misma contraseña entra sin problema desde el portátil del operador.

**El tiempo de espera es parte del contrato, no un detalle.** El primer salto
(APP→CORE) es rápido; el segundo (CORE→RB) incluye un *handshake* SSH completo
contra un equipo pequeño al otro lado del overlay y tarda con frecuencia más de
15 s antes de escribir el primer byte. Y `phpseclib` **no lanza excepción** al
agotarse el tiempo: devuelve los bytes que alcanzaron a llegar y marca
`isTimeout()`. Sin mirar esa marca, media respuesta —el `ISP_BEGIN` de un script
todavía bloqueado dentro del `ssh-exec`— llegaba como `success: true` y el
llamador la interpretaba como "el router contestó algo raro" cuando el router no
había contestado nada.

Por eso:

- `executeSsh()` acepta un tiempo de espera por comando y devuelve
  `timed_out: true` con `success: false` cuando la salida vino cortada.
- `InterfaceReader` pide `MIKROTIK_CORE_SSH_EXEC_TIMEOUT` segundos (25 por
  defecto, acotado a 10-50 para no rebasar el límite del *gateway*) y **una
  variante que expira termina el intento**: las otras dos se colgarían igual
  contra el mismo cliente mudo y agotarían el presupuesto de la petición.
- `ISP_BEGIN` sin `ISP_END` es su propio estado (`truncated`), no una salida
  legado sin centinelas: el script sí arrancó, sólo que dejamos de escuchar.

**El túnel local miente si se le pregunta mal.** Para hablar API con un cliente,
`SshTunnelManager` levanta un `ssh -L`. Ese proceso **acepta la conexión local de
inmediato** y sólo después pide al CORE que abra el canal remoto; si el CORE no
puede, ssh cierra el socket local. Un `fsockopen()` a secas, por tanto, daba
"alcanzable" aunque al otro lado no hubiera nadie —y el fallo reaparecía más
tarde disfrazado de credenciales rechazadas—. `tryDirectClientConnection()`
espera 400 ms tras conectar: un *timeout* de lectura es la señal **buena** (la
API MikroTik nunca habla primero) y un EOF inmediato significa que el canal se
cayó. El motivo, traducido del stderr de ssh, queda en `lastProbeError()`
—`administratively prohibited` es el CORE sin `/ip ssh set forwarding-enabled=both`,
no un problema del cliente—.

### Métodos de control (excluyentes)

Un router usa **uno y sólo uno** de estos modos, resuelto por
`CustomerProvisioningService::resolveControlMode()` en este orden de prioridad:

```mermaid
flowchart TD
    R{{"Router"}} --> RA{radius?}
    RA -- sí --> RAM["RADIUS (AAA)<br/>el router pregunta, ISPWatch responde"]
    RA -- no --> Q{simple_queue?}
    Q -- sí --> QM["Simple Queue<br/>/queue simple"]
    Q -- no --> P{control_pcq?}
    P -- sí --> PM["PCQ + address-list"]
    P -- no --> H{hotspot?}
    H -- sí --> HM["HotSpot user"]
    H -- no --> PP{pppoe?}
    PP -- sí --> PPM["PPP secret + profile"]
    PP -- no --> D{dhcp_leases?}
    D -- sí --> DM["DHCP lease"]
    D -- no --> N["Sin método de control"]
```

Sobre el modo elegido se pueden aplicar **aditivos**: `ip_bindings` (ARP estático) y
`amarre` (drop por par IP/MAC), gestionados por `IpMacBindingManager`.

**RADIUS es el único modo que invierte el flujo.** Los otros cinco *empujan*:
ISPWatch abre SSH y escribe la queue, el secret o el lease en el RouterBoard.
Con RADIUS el router *pregunta* en cada conexión y la respuesta sale de la BD,
así que el aprovisionamiento por-cliente **no escribe nada en el equipo**.

Consecuencias prácticas:

| | Cinco modos clásicos | RADIUS |
|---|---|---|
| Alta de cliente | Sesión SSH al router (~17-34 s) | Escritura en Postgres |
| Carga masiva | N sesiones SSH → 504 del gateway | N filas → sin red |
| Credenciales de gestión del router | Obligatorias | No hacen falta |
| Config en el equipo | Por cliente | Una vez por router |
| Corte por mora | Regla de firewall + reconciliar contra el RB | Lo aplica el AAA externo; ISPWatch lo ordena y lo concilia |

Por eso `provisionByControlMode()` resuelve RADIUS y **retorna antes** de
llamar a `RouterEndpointResolver`: resolver el endpoint abre SSH contra el CORE
para preguntar qué IP tiene realmente el router, y en este modo ese dato no se
usa para nada.

### Dónde termina la responsabilidad de ISPWatch

`radius = true` es **una sola bandera, y es a propósito**. ISPWatch no guarda el
secreto del NAS, ni el puerto de CoA, ni los perfiles; tampoco sesiones ni
contabilidad. Todo eso vive en el servidor AAA, que lo opera quien lo tiene.

La razón es de producto. Que ISPWatch respondiera cada `Access-Request` lo
pondría en el **camino crítico de la autenticación**: un despliegue dejaría sin
internet a los abonados de ese ISP, no sin panel. Para un SaaS multi-inquilino
ese canje no cierra — obliga a sostener un SLA de red con un producto de gestión.

El diseño completo —`rlm_rest`, cola de CoA y espejo de sesiones— quedó archivado
en la rama `spike/radius-rlm-rest`. Sigue siendo válido para un ISP **sin**
orquestador propio y se retoma si aparece uno que lo pida.

**Contrapartida que hay que cubrir:** si el corte por mora lo ejecuta un tercero,
ISPWatch necesita confirmación técnica de vuelta y reconciliación — o el cobro
depende de que alguien más ejecute sin que podamos verificarlo. Ver el § 33 de
[`BITACORA_TECNICA.md`](BITACORA_TECNICA.md).

El detalle de versión y empaquetado del servidor FreeRADIUS está en
[`RADIUS_FREERADIUS.md`](RADIUS_FREERADIUS.md).

### Bloqueo de morosos

`RouterPolicyInstallerService` + `FirewallRulesManager` instalan en el router cliente
(documentado en [`BLOQUEO_MOROSOS_MANUAL.md`](BLOQUEO_MOROSOS_MANUAL.md)):

- `address-list ISPWATCH_SUSPENDIDOS` (con un ancla `0.0.0.0`).
- En `chain=forward`, **al tope de la cadena**: `accept` hacia el portal de pago
  (`PORTAL_IP`) y `drop` incondicional para la lista.
- Al suspender se hace además **flush de conntrack** del cliente, porque sin ello las
  conexiones ya establecidas seguían pasando.

### Reconexión al pagar: por qué se miran dos señales y no una

`BillingService::reactivateIfCleared()` corre después del commit de cada pago. Para decidir
si el cliente "está cortado" mira **dos** fuentes, y le basta con que una diga que sí:

| Señal | Cómo se lee | Qué representa |
|---|---|---|
| **BD** | `customer_profile.status = false` **o** `service_status = 'suspendido'` | Lo que ve el operador en el panel, y lo que barre `billing:reconcile-suspensions` |
| **Router** | último `suspension_action_logs` del par cliente+router es un `SUSPEND` — en **cualquier** estado, incluidos `failed` y `pending` | Lo que se le alcanzó a ordenar al equipo |

Antes sólo contaba la segunda, y sólo en `SUSPEND/success`. Eso abría un agujero cerrado:
un corte que quedaba en `failed` (el router no respondió, pero la BD **sí** quedaba en
`suspendido`) dejaba al cliente atrapado — pagaba, seguía marcado suspendido, y el
reconciliador, que barre por `status = false`, **lo volvía a cortar en la RB**. La única
salida era que alguien lo reactivara a mano.

Se incluyen `failed`/`pending` a propósito: si el corte quedó a medias, el estado real del
equipo es incierto, y sacar la IP de `ISPWATCH_SUSPENDIDOS` es idempotente — sobra
intentarlo, falta no intentarlo.

**Los estados terminales no se levantan con un pago.** `retirado` y `cancelado` son bajas
deliberadas, no cortes de cobranza; se filtran con el mismo
`CustomerProfile::BILLABLE_SERVICE_STATUSES` que usa el ciclo de facturación.

**Si el router no confirma, la BD se corrige igual.** Es la decisión menos mala: dejar
`status = false` en un cliente que ya pagó garantiza que el reconciliador lo re-corte, que
es un daño activo; mostrar `activo` con el equipo aún bloqueado es un daño pasivo que
además queda registrado (`UNSUSPEND/failed`, reintentable desde Acciones masivas) y se le
devuelve al cajero en la respuesta del pago (`reactivation.router_ok = false`).

El aviso **previo** al cobro lo sirve `suspensionStatusFor()`, que evalúa exactamente las
mismas dos señales para que el aviso y la acción no puedan contradecirse.

### El desenlace de la reconexión: por qué es un código y no un booleano

Corolario del apartado anterior. Si la BD se corrige aunque el equipo no confirme, entonces
**«el cliente quedó activo» y «el servicio está arriba» son dos afirmaciones distintas**, y el
sistema las estaba devolviendo como una sola: tres booleanos y un texto libre. Esa forma no
permite decir *por qué* no se reconectó — y en el caso de un cliente sin router asignado
devolvía, literalmente, éxito (§ 72 de `BITACORA_TECNICA.md`).

```
registerPayment()                    ← transacción: pago + asignación a facturas
        │ commit
        ▼
reactivateIfCleared()                ← nunca lanza; el pago ya está guardado
        │
        ├── ¿cortado? ¿sin vencidas?  → si no: no_aplica / ya_reactivado
        │
        ├── BD: cliente activo        ← ANTES de hablar con el equipo (KAN-128)
        ▼
attemptReconnection()                ← TODO dentro de un plazo: 18 s (90 s en segundo plano)
        │
        ├── ReconnectionLock         ← una reconexión por cliente a la vez; si está
        │                              tomado no espera → pendiente_en_curso
        ├── ReconnectionPreflight    ← ¿se PUEDE operar este equipo?
        │     router asignado · configurado en la sede · activo y sin falla
        │     general · con credenciales · IP del cliente · dirección a la que discar
        │        └── si algo falta → pendiente_* SIN tocar el equipo
        │
        ├── RouterProvisioningService::unsuspendCustomer()
        │             true                   → reactivado_automaticamente
        │             false                  → pendiente_error_mikrotik
        │             false y venció el plazo → pendiente_en_curso
        ▼
recordReconnectionOutcome()          ← estampa el motivo en suspension_action_logs
        ▼
billing:reconcile-reconnections      ← cada 5 min, termina lo que quedó en curso
```

**Tres piezas nuevas**, ninguna con tabla propia:

| Pieza | Responsabilidad |
|---|---|
| `App\Support\ReconnectionOutcome` | El vocabulario cerrado: 9 códigos, cada uno con su motivo legible y su acción recomendada. Sin IPs ni credenciales: se pinta en pantalla |
| `App\Services\ReconnectionPreflight` | Decide si el equipo es operable **antes** de abrir nada contra él |
| `suspension_action_logs.outcome` | Dónde persiste el motivo. Columna nueva en la tabla que ya llevaba el ciclo de cortes |

**Por qué el preflight va antes y no después.** «Sin router asignado» y «el router respondió con
error» tienen responsables y soluciones distintas, y después del hecho son indistinguibles:
lanzar un SSH contra una dirección vacía vuelve como un timeout genérico, que el operador lee
como «el equipo está caído» y se va a auditar un router que está perfectamente.

**Por qué no hay tabla nueva.** El ciclo corte/reconexión ya vive entero en
`suspension_action_logs` (acción, estado, intentos, backoff, error). Lo que faltaba era el
*motivo* en un vocabulario que se pueda contar y filtrar; `reason` responde otra pregunta y
`error_message` es texto libre del RouterOS. Su `router_id` ya era nullable, así que el caso que
no dejaba ningún rastro —cliente sin equipo asignado— por fin queda escrito.

#### El plazo: por qué el pago no espera al router (KAN-128, parte B)

Reconectar son hasta ocho esperas en serie (API del CORE, SSH del CORE, túnel, API del cliente,
`ssh-exec`), cada una con su timeout. Sumaban 45–80 s con un router mudo y más de 120 s con el
CORE mudo; el gateway corta a los 60 s con un 504.

`App\Support\TimeBudget` fija **un solo plazo** arriba y las capas que esperan en un socket
(`MikroTikApiProtocol`, `MikroTikConnectionManager`, `SshTunnelManager`) preguntan cuánto queda.
Al vencer se **lanza** `TimeBudgetExceeded`; no se devuelve vacío, porque el protocolo de
RouterOS lee el silencio como «sin error» y un router mudo pasaría por reconectado. **Sin un
plazo activo la clase no hace nada**: cortes, altas y acciones masivas de corte no cambian.

| Decisión | Alternativa descartada |
|---|---|
| Plazo en el mismo proceso | Cola con espera: sin worker vivo, cada pago esperaría el plazo entero y **nunca** lo intentaría |
| Un plazo compartido | Un timeout por comando: son ocho en serie; o suman más de 25 s, o quedan tan cortos que fallan routers sanos |
| El candado no se suelta al cortar por tiempo (60 s de gracia) | Soltarlo: el `ssh-exec` puede seguir vivo dentro del CORE y el siguiente intento abriría otra sesión en paralelo |
| La corrida del reconciliador tiene su propio tope (200 s) y sólo empieza un intento si caben 90 s | Sin tope: pasaría del candado de 4 min y arrancaría otra en paralelo |

Como la BD se pone en activo aunque el router no conteste, **«Activo» puede ser media verdad**.
`SuspensionActionLog::scopeOpenReconnections()` es la única definición de «el último movimiento
del cliente es una reconexión sin confirmar», y la usan la ficha, el listado, el panel de
failover y `/health`.

#### La misma pregunta, en las seis puertas (2026-09-23)

El preflight protege el camino del **pago**. Pero a empujar algo al router se entra por seis
puertas —el panel (activar y suspender), el reintento manual de un log fallido, el corte
automático por mora, el reconciliador y la reactivación al pagar— y las otras cinco seguían
marcando a ciegas: contra un equipo sin credenciales, la sesión SSH no falla, **espera**, y se
lleva el tiempo de espera completo.

Por eso `RouterProvisioningService::suspendCustomer()` y `unsuspendCustomer()` —el punto por el
que pasan las seis— hacen la comprobación justo detrás de la de RADIUS, y devuelven `false` con
la razón escrita en `suspension_action_logs` sin abrir nada.

**Qué necesita un router para ser operable lo define `Router::manageabilityIssue()`, y lo define
una sola vez.** `ReconnectionPreflight` delega ahí esa parte en vez de repetir la lista de
campos: dos definiciones de lo mismo empiezan iguales y terminan distintas, y la que se queda
corta es siempre la que nadie recuerda actualizar. Lo que el preflight **no** delega es el
motivo que viaja al navegador, que sigue siendo el código cerrado de `ReconnectionOutcome` y
nunca el texto que nombra qué campo falta.

**Dos candados contra reconexiones simultáneas** del mismo servicio: uno en el endpoint de
reintento (`409` si ya hay una corriendo) y otro dentro del intento. Dos procesos escribiendo la
misma lista del RouterBoard es la carrera que produce falsos positivos.

La alerta **persiste** mientras el problema siga abierto: `pendingReconnectionFor()` la sirve
desde el log y la pinta la ficha del cliente, no sólo la pantalla del cobro. Se apaga sola
cuando un reintento cierra el caso.

---

## 9. Multi-tenancy

**Modelo:** *shared database, shared schema* con columna `tenant_id`.

- El trait `App\Traits\BelongsToTenant` añade un **global scope** que filtra por
  `tenant_id` y rellena la columna al crear.
- **El `tenant_id` se deriva SIEMPRE del usuario autenticado**, nunca del request
  (mitigación OWASP A01/A04). Sólo en contexto de consola se acepta un `tenant` por
  query param como respaldo para jobs.
- Modelos con el trait: `Router`, `Plan`, `Sectorial`, `Invoice`, `SupportTicket`,
  `Expense`, `ExpenseCategory`, `CustomerInstallation`, `InventoryStock/Device/Provider/Branch`,
  `RouterOutageEvent`, `SectorialHistory/Note/Photo`, `Payment`, `PaymentMethod`,
  `InvoiceCarryover`, `CustomerDocument`, `ContractSignatureLink`, `DocumentTemplate`,
  `Prospect`, `AuditLog`, `BillingActionLog`, `ApiKeyRequestLog`.
- `Role` usa un scope propio que incluye roles del tenant **y** roles globales
  (`tenant_id IS NULL`).

**Excepciones deliberadas** (modelos con `tenant_id` y sin scope automático). Cada una
está declarada con su motivo en `TenantScopeCoverageTest::EXCEPCIONES_JUSTIFICADAS`, y
el test falla si alguna deja de ser cierta:

| Modelo | Por qué no lleva el scope |
|---|---|
| `User` | El login busca por `email_tenant` **antes** de saber de qué tenant es quien entra. Con el scope puesto nadie podría autenticarse. El aislamiento se hace explícito en cada controlador. |
| `Role` | Los roles globales viven con `tenant_id NULL` y deben verse desde todos los tenants. |
| `CustomerProfile` | Su frontera la pone el `User`: toda lectura del perfil va precedida de `User::where('tenant_id', …)->findOrFail($id)`. Su columna `tenant_id` existe como insumo de RLS, no como filtro de aplicación. |
| `BulkProvisionRun` | Los jobs en cola leen y escriben la corrida sin sesión; el filtrado se hace explícito en el controlador. |
| `Billing` | Sólo se llega por `router.billing_router_id`, y `Router` sí lleva scope. Sus filas antiguas tienen `tenant_id NULL`, así que activarlo escondería la configuración de cobro. Deuda anotada. |

### El otro lado del mismo problema: la ESCRITURA (KAN-110, 2026-09-29)

El *global scope* protege las **lecturas** y los `findOrFail`. No protege una escritura que
trae el `tenant_id` puesto: el hook `creating` de `BelongsToTenant` sólo rellena la columna
**cuando viene vacía**, así que un `tenant_id` del cuerpo se respeta sin más.

Eso es lo que pasó en `POST /billing/payments`: el controlador armaba el payload con
`$request->all()`, el `tenant_id` del cuerpo sobrevivía hasta `Payment::create()`, y la regla
`customer_id => exists:users,id` —sin acotar por tenant— dejaba pasar además un cliente ajeno.
Con dos campos del cuerpo se creaba un pago completo en otro operador. `Payment` **sí** tiene
el scope; no sirvió de nada, porque el scope filtra lo que se lee, no lo que se escribe.

Dos reglas que salen de ahí, aplicables a cualquier endpoint de alta:

1. **El `tenant_id` se sobrescribe desde la sesión después de leer el cuerpo**, no se valida.
   Validar que coincida obliga a decidir qué hacer cuando no coincide; sobrescribirlo hace que
   la pregunta no exista. Cuando el valor recibido difiere, se registra una advertencia — un
   cliente legítimo manda el suyo y siempre coincide, así que una diferencia es señal.
2. **Toda clave foránea a una entidad con dueño se valida acotada al tenant.** `exists:tabla,id`
   a secas es una comprobación de existencia, no de pertenencia. El patrón del proyecto es
   `Rule::exists('tabla', 'id')->where('tenant_id', $request->user()?->tenant_id)`, que acota
   en la misma consulta y no se puede olvidar en un segundo paso.

La segunda regla importa especialmente con `User` y `CustomerProfile`, que están en la tabla
de excepciones de arriba: al no tener scope automático, **cada** referencia a un cliente desde
otro módulo tiene que acotarse a mano.

### Por qué la frontera no puede quedarse en esta capa

El aislamiento es hoy **100 % de aplicación**: si una consulta olvida el filtro, la base
lo obedece sin protestar. La falla es silenciosa —no rompe nada visible y en desarrollo,
con un solo tenant, funciona igual— y por eso `Payment` llegó a producción alimentando el
listado y la exportación de recaudos sin filtro alguno.

Dos guardias contra la reincidencia:

1. `TenantScopeCoverageTest` recorre `app/Models`, y cualquier modelo cuya tabla tenga
   `tenant_id` sin trait ni excepción declarada **rompe CI**.
2. La capa que falta es **Row Level Security en PostgreSQL** (`USING` + `WITH CHECK` sobre
   `current_setting('app.tenant_id')`, con `FORCE ROW LEVEL SECURITY` y un rol de
   aplicación sin `BYPASSRLS`). Con ella, una consulta sin filtro devuelve cero filas en
   vez de la base entera. Está pendiente y detallada en `MEJORAS_RECOMENDADAS.md`.

> **Descartado: un schema por cliente.** Multiplica cada migración por el número de ISPs
> (un fallo parcial deja tenants en versiones distintas del esquema), colisiona con el uso
> actual del schema como separador dev/prod (`DB_SCHEMA`), y con pooling en modo
> transacción el `search_path` se filtra entre conexiones — la misma fuga que se quería
> evitar, pero invisible. Además no ataca la causa real: sustituye "olvidé el `WHERE`" por
> "olvidé el `search_path`", y sin una sola consulta capaz de auditarlo.

> ⚠️ **Trampa conocida:** si el `tenant_id` del usuario no coincide con el de su rol,
> el scope anula el rol y se produce un falso `403 "No role assigned"`. Por eso tanto
> `AuthController@login` como `CheckPermission` cargan el rol con
> `withoutGlobalScope('tenant')`.

---

## 10. Automatización y planificador

Definido en `routes/console.php`. Requiere `schedule:run` cada minuto en el servidor.

| Frecuencia | Comando | Notas |
|---|---|---|
| Cada hora | `billing:generate-monthly` | `withoutOverlapping(55)`; el gate de día **y hora** está dentro del servicio |
| Cada hora | `billing:retry-failed` | Sólo procesa filas con `next_retry_at` vencido |
| Cada hora | `billing:auto-cut` | Gate por `cut_day` + `cut_time` de cada router |
| Cada hora | `billing:reconcile-suspensions` | Failover DB ⇄ RouterBoard |
| Cada 5 min | `billing:reconcile-reconnections` | Failover de reconexiones (P-29) y de lo que un pago no alcanzó (KAN-128). `withoutOverlapping(4)`; la corrida se corta sola a los 200 s. Va la última del archivo porque las tareas de un mismo minuto corren en serie |
| Cada hora | `billing:send-reminders` | `withoutOverlapping(55)`; idempotente por ciclo |
| Diario 06:00 | `billing:verify-monthly` | Auditoría *no-show* de facturación |
| Diario 07:00 | `billing:verify-cuts` | Auditoría *no-show* de cortes |
| Diario 08:00 | `billing:verify-orphan-payments` | Auditoría de caja: `pagos == aplicado + ganado` (ver § libros) |
| Diario 08:30 | `billing:audit-books --mail --warnings-ok` | Cierre de libros. Sólo los **críticos** mandan correo: un aviso diario acabaría silenciando el comando entero |
| Diario 09:00 | `contracts:remind-unsigned` | **Un solo** aviso por enlace de firma, a las 24 h. Insistir a diario acabaría marcando como spam el dominio del ISP, y con él las facturas y los avisos de corte |
| Cada 30 min | `vpn:verify-tunnels` | `withoutOverlapping(25)`. Salud del túnel por router (`last-handshake` WireGuard / `/ppp active` L2TP) |
| Cada 5 min | `traffic:collect` | `withoutOverlapping(4)`. Sólo routers con `historial_trafico = true` |
| Diario | `traffic:prune --days=30` | Conserva los agregados diarios |

**Candados de solapamiento: siempre con vencimiento menor que el intervalo.** El candado de
`withoutOverlapping` vive en `cache_locks` y sólo se suelta cuando la tarea termina. Si el proceso
muere a mitad —el `worker` que aloja al planificador se recicla cada hora y en cada despliegue—, el
candado se queda. Con el valor por defecto de Laravel (1440 min), la tarea no volvía a correr hasta
el día siguiente, y así salió tarde la facturación de octubre (BITACORA § 89). Con un vencimiento
menor que el intervalo, una corrida muerta cuesta como mucho un tick. `ScheduledTaskLockExpiryTest`
lo exige a toda tarea agendada.

**Diseño de idempotencia y recuperación:** los comandos horarios no dependen de
ejecutarse en el minuto exacto. `generate-monthly` comprueba `today->day >= create_day`,
de modo que si el sistema estuvo caído el día de facturación, recupera al arrancar.

```mermaid
flowchart LR
    A["Scheduler horario"] --> B["billing:generate-monthly"]
    B -->|excepción por cliente| C[("billing_action_logs<br/>status=failed")]
    C --> D["billing:retry-failed<br/>backoff 2h/6h/24h"]
    D -->|3 intentos| E[("status=exhausted")]
    B -.->|"router saltado:<br/>NO deja rastro"| F["billing:verify-monthly<br/>compara esperado vs real"]
    F -->|no_show / partial| G["Log + email de alerta"]
```

> El *failover* (`billing_action_logs`) sólo ve fallos **por cliente**. Un router entero
> saltado o un cron que nunca corrió no dejan rastro: ese punto ciego lo cubre
> `billing:verify-monthly`, que reconstruye el mismo *gating* y compara esperado vs. real.

---

## 11. Flujo de datos extremo a extremo

Ver el recorrido completo módulo a módulo en [`BITACORA_TECNICA.md`](BITACORA_TECNICA.md#10-flujo-completo-del-sistema).
Resumen del camino más representativo — **alta de cliente con aprovisionamiento**:

```mermaid
sequenceDiagram
    autonumber
    participant U as Operador
    participant SPA as Vue SPA
    participant API as CustomerProfileController
    participant FIP as FirstInvoicePolicy
    participant DB as PostgreSQL
    participant PS as CustomerProvisioningService
    participant CORE as CORE MikroTik
    participant RB as RouterBoard

    U->>SPA: Formulario "Nuevo Cliente"
    SPA->>API: POST /api/customers/first-invoice-preview
    API->>FIP: resolve(cliente→plan→router)
    FIP-->>SPA: {modo, meses gratis, monto estimado}
    U->>SPA: Guardar
    SPA->>API: POST /api/customers (StoreCustomerRequest)
    API->>API: Límite de clientes del tenant
    API->>API: Normaliza email_tenant a ASCII
    API->>API: Valida IP única por router
    API->>DB: BEGIN
    API->>DB: INSERT users
    API->>DB: INSERT customer_profile
    API->>DB: UserService::syncForCustomer()
    API->>DB: COMMIT
    alt push_to_router = true
        API->>PS: provisionOne(customerId, tenantId)
        PS->>CORE: SSH
        CORE->>RB: ssh-exec según método de control
        RB-->>PS: resultado
    end
    API-->>SPA: 201 + estado de aprovisionamiento
```

---

## 12. Dependencias críticas

Componentes cuyo fallo **detiene una función de negocio completa**:

| Dependencia | Qué rompe si falla | Mitigación existente en el código |
|---|---|---|
| **Router CORE MikroTik** | Todo aprovisionamiento, corte y reconexión | `suspension_action_logs` con reintentos + `billing:reconcile-suspensions` |
| **Componente `scheduler`** | No se factura, no se corta, no se avisa | `billing:verify-monthly` / `verify-cuts` alertan el *no-show* |
| **PostgreSQL / Supabase** | Todo | — |
| **Worker de cola** | Aprovisionamiento masivo asíncrono queda "processing" | Endpoint de estado por `jobId`; el camino síncrono sigue disponible |
| **S3** | Subida y descarga de documentos y firmas | — |
| **SMTP Brevo** | Verificación de correo (bloquea el login de nuevos usuarios), facturas y recordatorios | Envío por WhatsApp como canal alterno en recordatorios |
| **Clave SSH del CORE** | Idéntico a fallo del CORE | Se materializa en `storage/keys/` en el arranque del contenedor |

---

## 13. Despliegue

**Plataforma:** DigitalOcean App Platform, buildpack `php` sobre Ubuntu 22,
región `atl`, egress con **IP dedicada** (necesario para que el CORE la incluya en su
lista blanca).

Dos componentes definidos en `.do/deploy.template.yaml`:

| Componente | Comando | Instancia |
|---|---|---|
| `ispwatch` (servicio web) | materializa la clave SSH → `php artisan migrate --force` → `heroku-php-apache2 public/` | `apps-s-1vcpu-0.5gb` |
| `worker` | materializa la clave SSH → `php artisan queue:work --tries=1 --timeout=120 --max-time=3600` | `apps-s-1vcpu-0.5gb` |
| `scheduler` | materializa la clave SSH → `php artisan schedule:work` | `apps-s-1vcpu-0.5gb` |

Despliegue automático por push a `main` del repositorio `ispwatchcol/ISPWatch`.
La clave privada SSH del CORE viaja como secreto base64 (`MIKROTIK_CORE_SSH_KEY_B64`) y se
escribe a `storage/keys/mikrotik_core_id_ed25519` con permisos `600` en cada arranque.

El componente **`scheduler`** se añadió el 2026-07-30: hasta entonces la especificación no
tenía ninguno, y sin él **nada del ciclo automático ocurría** — ni facturación, ni
recordatorios, ni cortes. Coincide con el incidente histórico que motivó crear
`billing:verify-monthly`.

> 🔧 **Falta aplicar la especificación en DigitalOcean.** Verificar después con
> `php artisan billing:verify-monthly` (debe reportar `ok`, nunca `no_show`).

La plantilla `.do/deploy.template.yaml` **ya no contiene secretos**: todo valor sensible es un
marcador `<<<CAMBIAR:...>>>` declarado como `type: SECRET`. La especificación real vive en
`.do/deploy.yaml`, que está en `.gitignore`. Ver
[`RUNBOOK_ROTACION_SECRETOS.md`](RUNBOOK_ROTACION_SECRETOS.md).

---

## 14. API pública de solo lectura

**Añadida:** 2026-08-07 · Prefijo `/api/v1/partner` · Referencia completa en
[`API_REFERENCE.md` § 22](API_REFERENCE.md#22-api-pública-de-solo-lectura-llaves-de-integración)

Permite que un ISP consuma **sus propios datos** (clientes, facturación, soporte)
desde un sistema externo mediante una llave, sin darle acceso al panel.

### 14.1 Identidad: `ApiClient`, no un usuario

Un consumidor externo es una fila en `api_clients`, no en `users`. Es un modelo
`Authenticatable` con `HasApiTokens` pero **sin contraseña y sin rol**.

La alternativa evidente —un «usuario-máquina» en `users`— se descartó por tres
razones concretas: heredaría el camino de login, aparecería en los listados de
Personal, y si alguien le asignara por error el rol Administrador (`role_id = 1`),
el bypass de `CheckPermission` le abriría la aplicación entera. Con una tabla
aparte ese error es imposible de cometer: un `ApiClient` no tiene rol que asignar.

Lo que **sí** se reutiliza es el aislamiento: `api_clients.tenant_id` hace que el
global scope de `BelongsToTenant` (que lee `auth()->user()->tenant_id`) funcione
igual que con un usuario humano. No hay una segunda resolución «llave → tenant»
que pueda divergir de la del panel.

### 14.2 Separación estructural entre panel e integraciones

El punto de diseño más importante. Un token de Sanctum autentica en **cualquier**
ruta protegida por su guard, no sólo en aquella para la que se emitió. En vez de
resolverlo con un middleware que hay que acordarse de poner, se resuelve en la
configuración:

```php
// config/auth.php
'sanctum' => ['driver' => 'sanctum', 'provider' => 'users'],       // panel
'api_key' => ['driver' => 'sanctum', 'provider' => 'api_clients'], // API pública
```

Sanctum comprueba que el dueño del token sea del modelo del provider del guard.
Resultado: un token de `ApiClient` devuelve **401** contra `/api/customers`, y un
token de un usuario del panel devuelve 401 contra `/api/v1/partner/*`. Ninguna de
las dos direcciones depende de que nadie recuerde nada al agregar rutas nuevas.

`App\Http\Middleware\DenyApiClients` (en el grupo `auth:sanctum` del panel) queda
como segunda capa: hoy no llega a dispararse, y existe para que una regresión en
`config/auth.php` no se convierta en una fuga silenciosa.

### 14.3 Pipeline de una petición

```
auth:api_key ──► api_key ──────────► throttle:api-key ──► ability:read:* ──► controlador
   guard         EnsureApiKeyRequest    60/min                 Sanctum         select() explícito
   (ApiClient)   · solo GET             5.000/hora
                 · HTTPS en producción
                 · llave viva
                 · allowlist de IPs
                 · bitácora
```

`EnsureApiKeyRequest` falla cerrado en todos sus caminos: si el cliente no tiene
tenant, si la allowlist está vacía o si el token no es un `PersonalAccessToken`
real, rechaza. En particular rechaza el `TransientToken` que Sanctum inyecta en
las sesiones con cookie, porque ese devuelve `true` a cualquier `tokenCan()` y
admitirlo anularía por completo el control de abilities.

### 14.4 Forma de la respuesta

Los controladores viven en `app/Http/Controllers/Api/Partner/` y **no** reutilizan
los del panel. Cada endpoint declara su `select()` con columnas explícitas: lo que
no se nombra no sale. Fuera de la respuesta, a propósito: `pppoe_password`,
`hotspot_password`, `mac_address`, las firmas digitalizadas y el `sheet` del acta
de instalación.

`PartnerController` centraliza el tope de página (100), la envoltura
`{data, meta}` y la validación de filtros comunes.

### 14.5 Auditoría y capacidad

- Cada petición —atendida o rechazada— escribe una fila en `api_key_request_logs`
  (llave, tenant, ruta, IP, código, milisegundos, motivo del rechazo). El logging
  nunca lanza: un fallo de auditoría no puede tumbar la petición del cliente.
- `api-keys:prune-logs` corre a diario (03:30) y conserva 90 días.
- `api-keys:expiring` corre a diario (08:30). Avisa por correo, **una vez por llave**
  (`expiry_notified_at`), de las llaves vivas que vencen en 7 días. Los destinatarios son
  `api_clients.contact_email` y `api_keys.self_service.notify_email`. Omite las integraciones
  que ya rotaron a una llave que dura más (P-KEYS-1, KAN-43).
- El cubo de rate limit es **propio del token**, no compartido con el limitador
  general de la API: el consumo del integrador no puede comerse la capacidad que
  el personal del ISP necesita para cobrar y reconectar.
- El limitador general `api` pasó a llavear por `Clase:id` en vez de por `id` a
  secas, porque el usuario 7 y el `ApiClient` 7 compartían cubo.

### 14.6 Emisión de llaves: dos caminos

Hay dos formas de emitir una llave, con permisos, controladores y rutas separados.

**Camino del operador** — `ApiClientController`, permiso `manage_api_keys`,
rutas `/api/api-clients/*`. Alcanza a cualquier tenant y no tiene topes. El
permiso no basta por sí solo —lo tiene el rol Administrador de todos los
tenants—, así que el controlador comprueba además el tenant en cada acción.

**Camino de auto-servicio** — `TenantApiKeyController`, permiso
`manage_own_api_keys`, rutas `/api/my-api-keys/*`. El ISP emite las llaves de su
propia empresa. El `tenant_id` sale de la sesión y no existe ningún campo que lo
transporte en la petición.

Son clases distintas y no una con condicionales, porque los dos modelos de
autorización son incompatibles: allí el permiso significa "administrar las
llaves de CUALQUIER tenant" y aquí "las de ESTE y ninguno más". Unificarlos
convertiría cada método en una pregunta sobre quién llama — justo el código donde
se cuela el caso que nadie contempló.

Guardarraíles del auto-servicio, todos en `config/api_keys.php → self_service`:

| Guardarraíl | Por defecto | Qué evita |
|---|---|---|
| Subconjunto de abilities | sin `read:billing` | Que el alcance más sensible se conceda sin que nadie lo piense |
| Vencimiento obligatorio | máx. 90 días | La llave eterna que nadie rota |
| Prefijo mínimo de la allowlist | `/24` IPv4, `/64` IPv6 | El `0.0.0.0/0` que desarma la allowlist entera |
| Tope de llaves vigentes | 5 | Que una llave olvidada pase inadvertida |
| Tope de integraciones | 3 | Alta sin límite |
| Throttle propio | 10/min, 30/h | Tantear combinaciones contra el validador |
| Aviso al operador | correo por emisión | Que cambie qué datos salen sin que el operador se entere |

El de la allowlist es el que más trabaja: cuando alguien pelea con un `403`, el
camino de menor resistencia es ensanchar el rango hasta que funcione, y eso anula
la única defensa que hace que una llave filtrada no sirva desde fuera.

Un `{client}` ajeno responde **404**, nunca 403, y por eso esas rutas no usan
vinculación implícita de modelo: con ella Laravel resolvería el `ApiClient` de
cualquier tenant antes de la comprobación, y la diferencia entre 403 y 404
permitiría enumerar las integraciones de otros ISP.

En ambos caminos el texto plano se muestra **una sola vez**; en la base sólo
queda el hash de Sanctum. Revocar marca `revoked_at` **y** rompe el hash, pero
conserva la fila: un registro de auditoría que apunta a una llave borrada no
sirve de nada.

### 14.7 El contrato OpenAPI

**Añadido:** 2026-08-19 · `docs/openapi/ispwatch-partner-v1.yaml`

Es el entregable para el integrador y la respuesta a "mándenme la documentación
de la API": OpenAPI 3.0.3 con los diez endpoints, sus filtros, el esquema de cada
respuesta y los códigos de error.

```
docs/openapi/ispwatch-partner-v1.yaml      ← el contrato (fuente única)
        │
        ├── GET /api/v1/partner/openapi.yaml       PartnerMetaController::spec()
        │        (mismo grupo, sin ability, como /ping)
        │
        └── PartnerOpenApiContractTest             rutas ↔ x-ability, en los dos sentidos
```

Tres decisiones y su motivo:

| Decisión | Por qué |
|---|---|
| Vive en `docs/`, no en `public/` | Es documentación del proyecto: se revisa en el mismo PR que el código. Servirla desde ahí evita una segunda copia que se desincroniza |
| Se sirve por la API, no sólo por correo | El archivo del integrador y el código que corre se separan en cuanto alguien reenvía una versión vieja. Pedirlo a la API garantiza que corresponde al despliegue que responde |
| 3.0.3 y no 3.1 | Compatibilidad de generadores de clientes. El precio es `nullable: true` en vez de `type: [string, "null"]` |

Los tipos del esquema se verificaron **contra la base de producción**, no contra
los modelos: los importes son cadenas (`"85000.00"`, PostgreSQL entrega `numeric`
como texto), `plan.speed_down` es texto (`"10M"`) y `plan.price` es entero. Un
esquema escrito leyendo los controladores habría sido verosímil y equivocado.

### 14.8 El feed de cambios: cobertura y publicación en serie

**Añadido:** 2026-09-30 (KAN-111 a KAN-115) · Contrato 1.1.0

El feed (`partner_events`) es una **bandeja de salida transaccional**: el evento se
inserta dentro de la misma transacción que el cambio que lo origina, así que no
puede existir un evento de un cambio revertido ni un cambio confirmado sin su
evento. Lo que se publica hacia afuera no es el `id` sino `seq`:

```
cambio de negocio ─┬─ UPDATE customer_profile ...
   (transacción)   └─ INSERT partner_events (seq = NULL)      ← PartnerEventObserver
                           │   / recordMany()
                        COMMIT
                           │
lector partner ──► PartnerEventSequencer::publishPending()
   (/events,           │  lock consultivo (pgsql) · sólo filas confirmadas
    /customers,        │  UPDATE ... SET seq = id + desplazamiento
    /services)         ▼  (una sentencia, por encima del máximo publicado)
                    SELECT ... WHERE seq > :since ORDER BY seq
```

| Decisión | Por qué |
|---|---|
| Cursor sobre `seq` y no sobre `id` | El `id` se toma al insertar y las transacciones confirman en cualquier orden. Con la carga masiva de actualización (una sola transacción de minutos) un cursor sobre `id` se saltaba para siempre los eventos que confirmaban tarde |
| El insert sigue dentro de la transacción de negocio | Escribir el evento en `afterCommit` resolvía el orden pero perdía atomicidad: una caída entre el commit y el insert es un evento perdido, y el contrato es "al menos una vez" |
| No se filtra por `xid`/`pg_snapshot_xmin` | Sólo existe en PostgreSQL (la suite corre en SQLite) y obligaba a cambiar el formato del cursor del contrato |
| Se publica **al leer**, no con un proceso aparte | Lo no publicado es invisible y quien lee lo publica, así que el feed es correcto sin depender del planificador ni de una cola. Sin pendientes cuesta una consulta por índice |
| `seq = id + desplazamiento` en un solo UPDATE | Numera cualquier cantidad de filas con una sentencia, portable a los dos motores. Deja huecos, que el contrato ya admitía |
| El rango se acota por abajo con el `id` mínimo pendiente | Una fila de id menor que confirme entre el SELECT y el UPDATE recibiría un `seq` por debajo del ya publicado. Queda para la siguiente corrida |
| Backfill `seq = id` en la migración | Los cursores y revisiones que ya tenían los integradores siguen significando lo mismo |

**Quién emite qué.** `PartnerEventObserver` cubre todo lo que pasa por Eloquent
(`CustomerProfile`, `UserService` y, desde KAN-114, `Router`). Lo que no pasa por
Eloquent emite a mano con `PartnerEvent::recordMany()`, en inserciones por bloque:
la carga masiva de clientes (`CustomersSheetImport`) y el cambio de modo RADIUS de
un router, que afecta a todos sus clientes sin tocar sus filas.

**Listados por cursor.** `PartnerController::listing()` pagina por `id > after_id`
cuando el integrador manda `after_id`, y por página si no. Con borrado físico de
clientes, OFFSET corre la paginación y salta filas sin error; el cursor no.

---

## 15. Trazabilidad del flujo de caja

Dos piezas separadas que resuelven dos problemas distintos: **dónde está el saldo del cliente** y
**quién cambió qué**.

### 15.1 El libro del saldo a favor (`customer_credits`)

Hasta 2026-08-11 el saldo a favor vivía solo como el escalar `customer_profile.credit_balance`: se
sumaba al recibir un pago en exceso y se restaba al aplicarlo a una factura, **sin asiento de
ninguna de las dos operaciones**. Eso producía facturas en estado `paid` sin una sola fila en
`payment_allocations` (66 pagos por $4.6M en producción) y hacía imposible explicar en el mostrador
por qué una factura de $60.000 se cobraba en $36.000.

`customer_credits` es el espejo positivo de `invoice_carryovers`, que ya resolvía lo mismo para los
faltantes y con el mismo argumento: **para poder revertir hay que guardar movimientos, no un
acumulado**. `credit_balance` queda como caché denormalizada, igual que `carried_in`/`carried_out`
en `invoices`.

Toda escritura pasa por `CustomerCredit`; escribir `credit_balance` a pelo rompe el libro:

| Método | Cuándo |
|---|---|
| `earn()` | Un pago dejó excedente (`allocatePayment`) |
| `applyToInvoice()` | El saldo pagó una factura (`applyCreditToInvoice`, paso 5 de la mensual) |
| `adjust()` | Un operador corrigió el saldo a mano (`BillingController::updateCreditBalance`) |
| `reverseForPayment()` | Se anuló o corrigió un pago (`reversePaymentAllocations`) |

El campo `consumed` de cada `earned` es lo que hace correcta la reversión. Antes se restaba el
excedente completo sin mirar si ya se había gastado, y el `max(0, ...)` tapaba la pérdida: anular
un pago viejo borraba saldo que venía de otros pagos.

### 15.2 La bitácora (`audit_logs` + `MoneyAuditObserver`)

**Por qué observers y no instrumentación de controladores.** Los cambios entran por cuatro puertas
—panel, API, carga masiva y consola— y solo el observer las cubre todas. El caso real que lo
motivó: un precio se cambió desde `PlanController`, pero los planes equivocados de la otra sede se
reasignaron desde `CustomersUpdateImport`, que no pasa por ningún controlador de planes.

Lista blanca por modelo, deliberadamente corta —auditarlo todo haría la bitácora ilegible:

| Modelo | Se vigila |
|---|---|
| `Plan` | `cost_product`, `name`, `is_courtesy`, primera factura |
| `CustomerProfile` | `service_id`, `exclude_from_billing`, `service_status` |
| `Payment` | `amount`, `payment_date`, `status`, `method` |
| `Invoice` | `total` (no `balance_due`: cambia en cada pago y ya deja asiento) |
| `Billing` | días y horas de facturación, corte y recordatorio; topes; política de primera factura |

`credit_balance` queda **fuera** a propósito: lo cubre `customer_credits` con más detalle.

`AuditContext` resuelve autor y origen. El `source` (`web`/`api`/`console`/`import`/`scheduler`) es
lo que distingue "lo cambió un operador" de "lo cambió un Excel"; `AuditContext::as()` permite a un
proceso marcar sus escrituras sin propagar el origen por toda la pila de llamadas.

### 15.3 Reconstrucción del histórico

`audit:backfill-money` replica cronológicamente los excedentes de pago y los créditos aplicados.
**No mueve plata:** si el saldo reconstruido no coincide con el real, deja el real intacto y
escribe un movimiento de descuadre explícito. Un libro que dice "aquí faltan $X sin explicar" vale
más que uno que cuadra porque le cambió el saldo a alguien.

Lee los tres conjuntos completos en **tres consultas**, arma el replay en memoria e inserta por
lotes de 500 en transacciones cortas. La primera versión reutilizaba los métodos del modelo cliente
por cliente —más elegante— pero eran 4-5 viajes a la base por movimiento: contra Supabase tardaba
más de 10 minutos con la conexión `idle in transaction`, que sobre un pooler termina en conexión
cortada a medio camino. La lógica FIFO de `consumed` está replicada a mano en el comando y los
tests de `tests/Feature/Audit/` la fijan por ambos lados.

Es **idempotente**: salta a los clientes que ya tienen libro. Para rehacer un intervalo —por
ejemplo el que va entre correrlo y desplegar el código— hace falta `--force`.

---

## 15. Catálogos versionados del ticket de soporte

Introducidos en la Fase 1 R1 (2026-08-14) para sustituir los tres enums de
`support_ticket` y dar cabida al vocabulario de diagnóstico que la integración con un
tercero exige. Ver `BITACORA_TECNICA.md` § 26 para el registro de la decisión y
`BASE_DATOS.md` § 4.15b para el detalle de columnas.

### 15.1 La regla que sostiene el diseño

**El código es identidad; la etiqueta es presentación.** Es la distinción que evita romper
el histórico, y conviene tenerla clara antes de tocar cualquier catálogo:

- **`code` es inmutable, para siempre.** Renombrar `high` a `alta_prioridad` no es un
  renombrado: es una **fila nueva** con código nuevo más el retiro suave de la vieja
  (`valid_until = now()`). Los tickets antiguos siguen apuntando por clave foránea a la
  fila `high`, que nunca se borra ni se muta, y siguen diciendo `high` en la API pública.
- **`label` sí cambia, y aplica retroactivamente.** Corregir un texto visible debe verse
  también en los tickets viejos, porque es presentación y no significado.

La pregunta que decide cuál de los dos casos aplica:

> ¿Cambió lo que la fila **significa**, o sólo cómo se **escribe**?
> Significado → fila nueva. Redacción → mismo código, `label` nuevo, `revision` + 1.

De ahí se sigue que **`DELETE` sobre un catálogo está prohibido**. No es una convención:
las claves foráneas del ticket son `ON DELETE RESTRICT`, así que lo impide el motor.

También se sigue que **no hace falta copiar el código dentro del ticket**. Mientras los
códigos sean inmutables y las filas no se borren, la clave foránea basta; duplicar el
valor crearía una segunda verdad que acabaría divergiendo.

### 15.2 Alcance: qué es global y qué es de cada ISP

| Catálogo | Alcance | Razón |
|---|---|---|
| `ticket_status` | Global estricto | La máquina de estados (Fase 2) se define sobre él. Estados por tenant serían una máquina de estados por tenant |
| `ticket_priority` | Global estricto | Va atada a SLA; por tenant haría incomparables los tiempos de respuesta |
| `ticket_category` | Global estricto | Es el filtro de alcance del contrato con el integrador |
| `ticket_result` | Global estricto | Desenlace del ticket: métrica comparable entre ISPs |
| `ticket_symptom`, `ticket_cause`, `ticket_solution` | Base global + extensión por tenant | El vocabulario técnico de un ISP de fibra no es el de uno inalámbrico |

En los extensibles, `tenant_id NULL` es la fila de plataforma y un valor es la fila propia
del ISP. La unicidad se garantiza con dos índices parciales disjuntos, no con un
`UNIQUE(tenant_id, code)`: en SQL `NULL` nunca es igual a `NULL`, así que ese índice
dejaría pasar dos filas globales con el mismo código.

### 15.3 Causa sospechada y causa confirmada comparten catálogo

`suspected_cause_id` y `confirmed_cause_id` apuntan ambas a `ticket_cause`. No es un
atajo: el vocabulario diagnóstico es el mismo y lo que cambia es quién lo afirma —el
sistema externo sugiere, el personal del ISP confirma—. Compartir catálogo es lo que
permite responder la pregunta que justifica la integración entera:

```sql
WHERE suspected_cause_id IS DISTINCT FROM confirmed_cause_id
```

Con dos catálogos separados haría falta una tabla de equivalencias mantenida a mano, que
se desincronizaría.

### 15.4 Estado de la migración

**R1, R2 y R2.5 listas en la rama. Falta la R3.**

- **R1 (aditiva)** — se crearon los catálogos y las columnas de clave foránea, y se
  rellenaron hacia atrás (migración) y hacia adelante (hook del modelo).
- **R2 (invertir la lectura)** — la clave foránea pasó a ser la fuente de verdad y el
  enum quedó como copia sincronizada. Ningún lector depende ya de las columnas enum.
- **R2.5 (dejar de escribir la copia)** — sólo código. Las columnas enum quedan
  **congeladas**: siguen existiendo pero ya nadie las escribe.
- **R3 (contraer)** — se eliminan los enums y sus `CHECK`. El catálogo queda como única
  representación. Listo en rama, **sin aplicar en ningún schema**.

Tras la R3, `status`, `priority` y `category` **ya no son columnas**: son atributos
calculados desde `status_id`, `priority_id` y `category_id`, declarados en `$appends` del
modelo. Esa declaración es lo único que los mantiene en el JSON — sin ella desaparecerían
de las respuestas sin dar ningún error.

**Por qué existe la R2.5, que no estaba en el diseño original.** Este proyecto despliega
con `deploy_on_push: true` y ejecuta `php artisan migrate --force` dentro del
`run_command` del contenedor **nuevo**, que sólo después levanta Apache. Durante ese
intervalo el contenedor **viejo** sigue atendiendo tráfico contra una base ya migrada, y
el maintenance mode de Laravel no puede cubrirlo porque escribe en un filesystem efímero
y no compartido.

Si el código que deja de escribir el espejo entrara en el mismo despliegue que la
migración que elimina las columnas, durante esa ventana el contenedor viejo escribiría
columnas ya inexistentes y toda escritura de ticket fallaría. Separarlo en tres
despliegues es lo que hace inocua la ventana.

La secuencia, el gate de despliegue y el rollback manual están en
[`RUNBOOK_DESPLIEGUE_R3_TICKETS.md`](RUNBOOK_DESPLIEGUE_R3_TICKETS.md).

> Desde la R2.5 **el espejo miente por diseño**. Cualquier restauración debe reconstruir
> las columnas desde el catálogo, nunca desde su último valor guardado.

### 15.5 Cómo se lee un estado, después de la R2

`$ticket->status` sigue devolviendo el **código en texto** (`'open'`) para todos sus
consumidores —controladores, plantillas de correo, API pública—, pero ya no sale de la
columna enum sino del catálogo, a través de un accessor. Cambió de dónde viene el dato,
no lo que el resto de la aplicación ve, y por eso la R2 no rompió ningún contrato.

`App\Support\TicketCatalogs` resuelve código ⇄ id. Es **singleton del contenedor**: una
consulta por catálogo y por petición, y resolución en memoria a partir de ahí. No es una
estática porque una estática sobreviviría a `RefreshDatabase` entre tests y resolvería
ids de una base que ya no existe.

Consecuencia a tener presente: dentro de una misma petición, editar un catálogo no se ve
hasta llamar a `flush()`. En producción es irrelevante —cada petición recarga—, pero la
pantalla de administración de catálogos de la Fase 3 tendrá que hacerlo tras guardar.

### 15.6 Etiqueta y color no son lo mismo

Distinción que atraviesa backend y frontend:

| | Qué es | Dónde vive | Puede cambiar sin desplegar |
|---|---|---|---|
| **Etiqueta** | Dato de negocio | Columna `label` del catálogo | Sí |
| **Color** | Presentación | Mapas de clases en los componentes Vue, indexados por **código** | No, ni hace falta |

Por eso el frontend recibe siempre `code` **y** `label`: colorea por el primero, que es
estable, y muestra el segundo, que no lo es. La SPA los obtiene de
`GET /api/catalogs/ticket` mediante el composable `useTicketCatalogs()`, que sustituyó a
los mapas de etiquetas que estaban duplicados en cinco componentes.

> **Desde § 133 el color va por GRUPO, no por código.** Los mapas por código sólo conocían los
> cuatro estados viejos y los 18 del flujo nuevo caían todos al azul por defecto. Ahora el color
> sale de `status_group` (servidor, `TicketWorkflow::GRUPOS`) y vive en un solo sitio,
> `resources/js/utils/ticketStyles.js`. La etiqueta que se MUESTRA sale de `statusLabel()`, que
> prefiere `status_display` del catálogo: en el flujo simple, el nombre corto.

### 15.7 Asuntos frecuentes: un catálogo del ISP, no de plataforma (2026-10-11)

El asunto era texto libre y por eso no servía para filtrar. `ticket_subjects` es la lista de
asuntos de **cada ISP**, que administra quien tiene `ticket_manage_catalogs` (D-13, concedido
a `admin`) desde Soporte → *Asuntos*.

No sigue el modelo de los siete catálogos de arriba: no hay filas de plataforma, no hay
`code` estable ni vigencia por fechas (basta `is_active`), y no se versiona para el
integrador. Es vocabulario operativo —lo que un ISP llama «Caída de nodo» otro lo llama
«Masivo»— y meterlo en `ticket_category` ataría el contrato de socios al gusto de cada
cliente.

Tres decisiones:

- **El texto se conserva.** `support_ticket.subject` sigue siendo la verdad que leen la API
  de socios, la búsqueda y los tickets viejos; al elegir del catálogo el servidor copia el
  nombre y guarda `subject_id`. El filtro va por id, así que renombrar un asunto no rompe la
  agrupación ni reescribe expedientes.
- **«Otro…» existe.** El asunto raro de una vez no justifica una fila. Al filtrar, esos tickets
  (y los anteriores al catálogo) se agrupan en `subject_id=other`.
- **Se corrige al cerrar.** El modal de proponer cierre / cerrar / cierre especial muestra el
  asunto y el diagnóstico editables y los guarda con el `PUT` de siempre **antes** de la
  acción, porque los requisitos de cierre se evalúan sobre lo guardado. Los permisos son los
  de siempre, campo por campo; lo que el rol no puede cambiar se muestra bloqueado.

### 15.8 Flujo formal o simple por ISP, y la cola de trabajo (§ 133, 2026-11-25)

**El problema.** El flujo de `TicketWorkflow` —22 códigos, 4 transiciones obligatorias antes de
poder cerrar, causa confirmada + acción + resultado + medición final— salió de la *Solicitud
Maestra* de CNO y se aplicaba a todos los ISP. Para uno pequeño era burocracia: los tickets se
quedaban abiertos.

**La decisión: un modo por ISP, sin estados nuevos.** `tenant.ticket_workflow_mode` (`formal`
por defecto, el de siempre; `simple` opcional). El simple **reutiliza los mismos códigos del
catálogo** —no hay `ticket_status` nuevos, ni migración de datos— y cambia tres cosas, todas en
`App\Support\TicketWorkflow`:

| | Formal | Simple |
|---|---|---|
| Matriz | `TRANSICIONES` | `destinosSimples()`: desde cualquier estado vivo → `en_intervencion`, las 5 esperas, `duplicado`, `asociado_incidente_masivo` (§ 15.10) |
| Se cierra desde | `PUEDE_CERRAR_DESDE` | cualquier estado vivo (`puedeCerrarDesde()`) |
| Requisitos | `REQUISITOS_DE_CIERRE` + prueba final + regla 9 | sólo `solution` (`requisitosDeCierre()`) |
| Etiquetas | las del catálogo | `ETIQUETAS_SIMPLES` («Abierto», «En proceso»…) |

Los métodos llevan el modo como argumento (`destinosSegunModo`, `permiteSegunModo`,
`caminoAlCierreSegunModo`…); el controlador lo resuelve una vez por petición con
`modoDelTenant($ticket->tenant_id)`, que ante cualquier duda devuelve **formal** (el estricto
es el seguro). Los **permisos no dependen del modo**: el modo dice qué es posible; el rol, quién
puede hacerlo.

**Grupos de estado.** `TicketWorkflow::GRUPOS` reparte los 22 códigos en cinco grupos
(`nuevo`, `en_curso`, `en_espera`, `para_cerrar`, `cerrado`). Son presentación y filtro, no
regla: los usan la cola (pestañas y contadores), los colores (`resources/js/utils/ticketStyles.js`)
y la ficha del cliente. Un test (`todo_codigo_de_la_matriz_tiene_grupo_y_nombre_simple`) obliga a
clasificar cualquier código nuevo.

**La cola: `App\Support\TicketBoard`.** `GET /support` con `page` o `tab` pagina en el servidor,
filtra por pestaña y cuenta las nueve pestañas en **una** consulta agrupada por
`(status_id, quién lo tiene)` — nueve `count()` serían nueve viajes a Supabase. El id de quien
pide va escrito en la expresión `CASE` (es un entero de la sesión) porque PostgreSQL no reconoce
como iguales dos expresiones con parámetros distintos y el `GROUP BY` fallaría. Sin `page` ni
`tab`, la respuesta de siempre (arreglo completo), que consumen la ficha del cliente y los socios.

**El cliente visto desde soporte: `SupportCustomerController`.** `customer-options` (buscador
del alta, sin exigir `view_clients`) y `customer-context/{user}` (ficha técnica + tickets
abiertos). El **dinero** sólo sale con `view_billing`/`view_invoices`; las credenciales PPPoE
nunca. Lo consume un solo componente, `components/support/TicketCustomerCard.vue`, en el alta y
en el detalle.

**El detalle: el servidor propone, la pantalla presenta.** `transitions` añade `next_step`
(el paso principal) y `checklist` (requisitos estructurados). La pantalla pinta un botón
principal, «Resolver y cerrar» y «Más acciones», sin copia de la matriz. «Resolver y cerrar»
orquesta endpoints que ya existían —`PUT` de la revisión, `PATCH /status` por cada paso,
`POST /measurements` con `phase: final`, `POST /close` o `/propose-closure`—: **no es atómico a
propósito**; cada paso es válido solo y deja su evento en el historial, y si uno falla la
ventana queda abierta con lo avanzado ya guardado.

**Asignar es clasificar.** En el formal, un ticket que recibe su primer técnico mientras está en
`radicado`/`en_clasificacion`/`open`/`reabierto` pasa a `asignado` con transiciones reales
(`pasosAlAsignar()`), al crear o al editar. Es consecuencia de asignar (`ticket_assign` o el
alta), no una transición libre: no exige `ticket_transition`.

### 15.9 Tablero y exportación de tickets (PR #7 · 2026-11-03; portado en KAN-129 desde 704cb65)

Tres piezas, separadas del controlador del ticket (que ya pasa de 2.000 líneas):

| Pieza | Qué hace |
|---|---|
| `App\Support\TicketMetrics` | Pura. Percentil por interpolación lineal (`PERCENTILE.INC` de Excel) y resumen de una distribución en horas. Declara la zona de presentación `America/Bogota` |
| `App\Support\TicketReportFilters` | Valida y aplica los filtros (catálogo, asunto, técnico, router del cliente, sectorial del ticket, rango de radicado en días de Bogotá, búsqueda) |
| `SupportReportController` | `statistics()` y `export()`. Los dos parten de la misma consulta filtrada |

Decisiones:

- **Un solo juego de filtros.** Si el tablero y el CSV filtraran distinto, el P90 en pantalla no
  coincidiría con el recalculado sobre el archivo. Lo fija una prueba que compara los dos.
- **La zona solo cambia los cortes y la presentación.** La base sigue en UTC. Lo que se convierte es
  dónde empiezan «este mes» y «el 30 de septiembre», y las fechas del archivo.
- **Solo los tiempos que el modelo registra.** Radicado → resuelto y radicado → cerrado. El § 17
  pide además primera atención, diagnóstico, asignación y llegada, que no tienen timestamp propio;
  derivarlos del historial sería inventar una definición que el cliente no ha dado.
- **Los percentiles se calculan en PHP**, no en SQL: `percentile_cont` existe en PostgreSQL pero no
  en SQLite, donde corren las pruebas. Se cargan solo tres columnas por ticket.

**Remapeo al flujo de `main` (KAN-129 · 2026-11-30).** El PR #7 se escribió sobre `develop`; en
`main` los tickets tienen modo simple/formal, reapertura que conserva `closed_at` y esperas como
estados. Lo que mide cada tiempo, sobre ESE modelo:

| Tiempo | Desde → hasta | Qué tickets |
|---|---|---|
| **Solución** (`resolution_time`) | radicado → `resolved_at`; si no hay, → `closed_at` | Con `resolved_at`, o hoy en `cerrado`/`closed`. `from_closure` cuenta los medidos con el cierre |
| **Cierre** (`closure_time`) | radicado → `closed_at` | Sólo los HOY en `cerrado`/`closed` (no `duplicado`) |
| `resolved_this_month` | momento de solución en el mes de Bogotá | Esté hoy donde esté el ticket |

- **Calendario: las esperas cuentan.** `pendiente_*` y `no_fue_posible_contactar` no se descuentan.
  El tiempo neto exige decidir qué esperas son imputables al cliente, y eso no lo ha dicho nadie
  (MEJORAS P-136). La exportación trae «Horas en espera», reconstruidas del historial
  (`TicketMetrics::minutosEnEspera`, eventos `status_changed`), para ver cuánto pesaron.
- **Por qué cae al cierre.** El modo simple cierra desde «En proceso» sin pasar por
  `servicio_restablecido`, así que nunca estampa `resolved_at`; en el formal pasa lo mismo al cerrar
  desde `solucion_temporal`. Sin la caída, un ISP simple tendría el tablero de tiempos vacío.
- **Por qué el cierre exige estar cerrado hoy.** La reapertura no borra `closed_at` (§ 19.5): un
  reabierto vivo conserva la fecha del cierre anterior, que ya no es su cierre.
- **Asimetría aceptada con la reapertura.** `resolved_at` se estampa una sola vez y `closed_at` se
  reescribe en cada cierre. Un ticket **formal** reabierto y vuelto a cerrar mide la solución hasta
  el **primer** restablecimiento y el cierre hasta el **último**; uno **simple**, que mide la
  solución con el cierre, la mide hasta el **último** cierre. Lo fija `TicketReportsMainModelTest`
  y lo explica la nota «Cómo se mide» de la pantalla.
- **`by_status` en el modo simple** usa las etiquetas cortas (`ETIQUETAS_SIMPLES`) y suma las filas
  que comparten nombre. El filtro de estado de la pantalla es por **grupo** (`status_group`).
- **Tenant.** Sin `tenant_id`, `statistics` sólo responde al superadministrador de plataforma
  (`users.is_superadmin`), como antes; cualquier otro, 403. `export` exige siempre un ISP.
- **Sólo lectura.** El controlador no mueve estados ni escribe historial. `TicketWorkflow::esPausa()`
  y `SupportTicket::historyEvents()` son lecturas añadidas para esto.
- **Duplicados y asociados no tienen tiempo propio** (§ 15.10): no entran en ninguna de las tres
  filas de la tabla de arriba.

### 15.10 Incidentes masivos, duplicados y afectación (KAN-129 R2b · 2026-12-10)

| Pieza | Qué hace |
|---|---|
| `support_ticket.modality` / `parent_ticket_id` / `duplicate_of_id` | El modelo (BASE_DATOS § 4.15) |
| `TicketWorkflow::VINCULO_REQUERIDO` | Qué destino exige qué vínculo |
| `App\Services\TicketIncidentService` | Las reglas: quién puede ser duplicado o asociarse, abiertos del cliente, incidentes activos en su red, reincidencia y afectación |
| `TicketLinkController` | Sólo lectura: `open-for`, `network-elements` y `links` |
| `SupportTicketController::updateStatus()` | Escribe vínculo y estado juntos |
| `SupportTicketController::arrastrarAsociados()` | El masivo que vuelve se lleva a sus asociados |
| `components/support/Ticket{LinkPicker,RelationsCard,ImpactCard}.vue` | Elegir el vínculo, ver relaciones y ver o corregir la afectación |

Decisiones:

- **Un masivo es un ticket, no una tabla nueva.** Hereda estados, historial, intervenciones y
  cierre. Lo distinguen `modality` y que **no tiene cliente**: `$ticket->user->…` revienta con él.
  Por eso no se cobra (422) ni puede quedarse sin elemento de red.
- **Vincular es transicionar.** El vínculo viaja en `PATCH .../status`, en la misma transacción.
  No puede quedar un duplicado sin original. El permiso es el de siempre, `ticket_transition`.
- **El objetivo se busca por el ISP del TICKET**, no por el scope: a un superadministrador el scope
  no lo acota. Se bloquean las dos filas, en orden de id.
- **El padre arrastra el restablecimiento, no el cierre.** Que el nodo vuelva no confirma la causa
  de cada cliente.
- **Servicio = cliente** mientras siga D-01. **Infraestructura = elemento de red** (`sectorial`) con
  sus ancestros por `parent_id`: la caída de un nodo afecta a los AP que cuelgan de él.

**Los dos modos.** El simple nunca pasa por `servicio_restablecido`: va de «En proceso» a cerrado.
Arrastrar sólo en ese estado dejaría colgados a los asociados de un ISP simple, así que el arrastre
se dispara en `RESTABLECE_ASOCIADOS` (`servicio_restablecido`, `en_observacion` y `cerrado`, venga
el cierre de donde venga). Los asociados quedan en `servicio_restablecido`, que el simple muestra
como «Resuelto» y desde el que su botón principal es **Cerrar ticket**.

**Las métricas.** Un masivo con 40 asociados es **una** falla resuelta, no 41:

| Ticket | Resueltos y tiempos (mediana, P90, P95) | Total y por estado |
|---|---|---|
| Masivo | Cuenta una vez | Sí |
| Asociado (`parent_ticket_id`), también ya cerrado | **No** | Sí |
| Duplicado, aunque traiga un `resolved_at` de antes | **No** | Sí |

El CSV trae esas filas con las horas **en blanco**, para que el P90 recalculado en Excel cuadre con
el tablero. Si un asociado resulta ser otra falla y vuelve a trabajo, se **suelta** del masivo
(`incident_unlinked`) y vuelve a contar.

**Afectación.** Servicios afectados ≠ contactos: un nodo con 120 clientes puede generar 15 llamadas.
Los minutos-cliente se calculan al leer, con `TicketMetrics::momentoDeSolucion()` —el mismo criterio
de los tiempos—, y el tablero sólo suma los de incidentes ya restablecidos.

**Entre dos tickets, la página se monta de nuevo.** «Relaciones» enlaza de `/support/5` a
`/support/7`: es la misma ruta y Vue reutilizaba el componente, con la dirección nueva y el ticket
viejo en pantalla. La ruta lleva `meta.remountOnChange` y `DefaultLayout.vue` le pone clave.

---

## 16. Observabilidad y dominios de fallo

Añadido tras la caída del 2026-08-20 (§ 48 de la bitácora), donde el sistema estuvo quince
horas inutilizable sin que ninguna alarma se disparara.

### 16.1 El principio

**Una alarma no puede compartir infraestructura con lo que vigila.**

Suena obvio y sin embargo era exactamente lo que pasaba. ISPWatch tenía —y conserva— cinco
comandos `Verify*` que auditan invariantes de negocio: que la facturación mensual ocurrió,
que los cortes se ejecutaron, que no hay pagos huérfanos, que los túneles VPN responden. Es
buena arquitectura y detecta cosas que ningún monitor externo puede ver.

Pero todos viven dentro del radio de la falla:

| Pieza | De qué depende |
|---|---|
| Comandos `Verify*` | Consultan la base para decidir si alertar |
| El planificador que los dispara | Usa la base para sus bloqueos (`withoutOverlapping`) |
| El correo de alerta | `QUEUE_CONNECTION=database` |
| Converza por WhatsApp | Lee `router_outage_events` de la misma base |
| El panel donde se vería | Sesión en base, caché en base |

Cuando Postgres dejó de responder, el aparato entero de detección murió con lo que debía
detectar. El silencio resultante es indistinguible de que todo esté bien.

### 16.2 Las dos preguntas del chequeo de salud

Hay dos endpoints y la división es deliberada:

| Endpoint | Pregunta | Quién lo consulta |
|---|---|---|
| `GET /up` | ¿Está vivo el proceso PHP? | El orquestador, para decidir reinicios |
| `GET /health` | ¿Funciona el sistema? | Humanos y el centinela externo |

**`/up` se queda superficial a propósito.** La tentación es hacerlo verificar la base de
datos, y sería un error: App Platform reinicia el contenedor cuando el chequeo falla, y
reiniciar no arregla una contraseña equivocada. Se obtendría un ciclo de reinicios en vez
de un servicio degradado que al menos puede explicar qué le pasa.

`/health` informa; no dispara reinicios. Devuelve 503 y el detalle por componente para
que un humano sepa dónde mirar sin entrar al panel. Lo que necesita a una persona pero no es
una caída (hoy, las reconexiones agotadas) va en `alerts` y no cambia el 200.

### 16.3 Por qué el chequeo profundo va sin middleware

`routes/health.php` se registra desde el callback `then` de `bootstrap/app.php` con
`Route::middleware([])`. Sin sesión, sin CSRF, sin throttle.

No es descuido, es el punto entero: el grupo `web` arranca la sesión (`SESSION_DRIVER=database`)
y el grupo `api` aplica `throttleApi()` (limitador sobre `CACHE_STORE=database`). Cualquiera
de los dos revienta **antes** de llegar al controlador cuando Postgres no responde — es decir,
justo en el único momento en que el endpoint tiene algo que decir.

El precio es que no hay limitador de peticiones. Se acepta a conciencia: la respuesta no
contiene secretos, los chequeos son baratos y se puede exigir `HEALTH_CHECK_TOKEN`.

**Trampa relacionada:** el catch-all del SPA en `routes/web.php` se registra antes que el
callback `then`, y Laravel resuelve por orden. Sin excluir el prefijo `health/`, el catch-all
atiende `/health` y devuelve el HTML del panel con un **200** — la respuesta que haría
inútil al chequeo.

### 16.4 Alertar por silencio

Hay una clase de fallo que ningún verificador interno puede detectar: **que el sistema no
haya corrido**. Un comando que audita la facturación no puede reportar que el planificador
jamás lo ejecutó, porque para reportarlo tendría que estar corriendo.

Ya ocurrió dos veces: el componente `scheduler` no existía en producción y no se generó
ninguna factura del mes (§ 26), y volvió a ocurrir en el § 48.

La solución invierte la lógica. `system:heartbeat` escribe una marca de tiempo cada minuto y
`HealthController::checkScheduler()` alerta cuando **deja de llegar**. Es un *dead man's
switch*: el fallo se manifiesta como ausencia, no como error.

### 16.5 Fallo de infraestructura contra error de datos

`app/Support/DatabaseFailure.php` clasifica cada `QueryException` en dos categorías con
respuestas opuestas:

| | Error de datos | Fallo de infraestructura |
|---|---|---|
| Ejemplo | Clave duplicada, columna obligatoria | Sin conexión, contraseña inválida, sin conexiones libres |
| SQLSTATE | Clase 23, 42 | Clase 08, 28, 53, 57 |
| De quién es el problema | De la petición | Del servidor |
| Respuesta | 422 y `redirect()->back()` | **503** y vista estática |
| ¿Se puede redirigir? | Sí, la sesión existe | **Nunca** |

La última fila es la que produjo el incidente. Sin base de datos no hay sesión, y
`redirect()->back()` sin sesión ni `Referer` cae a `UrlGenerator::previous()`, que devuelve
la raíz del sitio. Cada intento reproducía el error y volvía a redirigir: bucle infinito.

La clase 42 (tabla o columna inexistente) queda deliberadamente del lado de «error de datos»:
una migración que falta es un despliegue incompleto, no una caída, y responder 503 lo
escondería detrás de «vuelve más tarde» en lugar de delatarlo.

### 16.6 Las cuatro capas

De afuera hacia adentro. Las dos primeras son las que faltaban por completo:

| Capa | Qué es | Estado |
|---|---|---|
| 0a · Centinela externo | UptimeRobot, monitor *Keyword* sobre `/health` cada 5 min | Activo |
| 0b · Alerta por silencio | Healthchecks.io, `system:heartbeat` avisa cada minuto | Código listo; falta la cuenta |
| 1 · Chequeo profundo | `GET /health` | Implementado |
| 2 · Alertas de plataforma | `DEPLOYMENT_FAILED`, `DOMAIN_FAILED`; faltan `RESTART_COUNT` y memoria | Parcial |
| 3 · Invariantes de negocio | Los cinco comandos `Verify*` | Implementado |

La capa 0 es la única que sobrevive a una caída de la base de datos, y por eso es la única
que puede detectarla. Sin ella, las otras tres son diagnóstico, no detección.

Va partida en dos a propósito, y con **proveedores distintos**. UptimeRobot pregunta desde
fuera: cubre «la aplicación no responde». Healthchecks espera a que le avisen: cubre «el
planificador dejó de correr» y, sobre todo, cubre el hueco que ningún monitor tapa por sí
solo — **que el propio monitor deje de funcionar**. Un servicio no avisa de su propio
silencio. Dos servicios independientes, con la señal viajando en sentidos opuestos, sí.

### 16.7 Un secreto, un sitio

La estructura de las variables de entorno es parte de la fiabilidad, no de la comodidad.

Hasta el 2026-08-20 cada componente llevaba su copia de las compartidas: 37 claves
duplicadas, 13 de ellas secretos. Rotar `DB_PASSWORD` exigía tres ediciones coordinadas y
nada impedía hacer una sola — y hacer una sola fue exactamente lo que convirtió una
contraseña desactualizada en quince horas de caída.

El runbook ya decía «actualizar en los tres componentes». El paso estaba escrito y no se
siguió. La conclusión no es escribirlo más grande: **un procedimiento que depende de la
disciplina para no romper producción está mal diseñado**. Si el sistema permite quedarse a
medias, alguien se quedará a medias.

Ahora lo compartido vive en el bloque `envs` a nivel de app y los componentes heredan.
Sólo baja al componente lo que es genuinamente suyo: la sesión y el CORS son del servicio
web, `LOG_LEVEL=info` y la URL de Healthchecks son del planificador.

**Precedencia:** una variable declarada en un componente gana sobre la de nivel de app. Es
útil para la excepción deliberada del `LOG_LEVEL`, y es una trampa para todo lo demás —
una copia vieja olvidada dentro de un componente sombrea silenciosamente al valor bueno.

---

## 17. Corte del panel por falta de pago del SaaS (Converza)

Añadido con KAN-126 (§ 115 de la bitácora).

### 17.1 Quién corta a quién

Converza (Core Brain) le cobra a cada ISP su suscripción. Si una factura vence sin pagar,
Converza corta **su** panel y marca la cuenta como suspendida. El de ISPWatch no lo puede
cortar él: lee la base de ISPWatch en solo lectura (principio no negociable del Brain). Por
eso publica el estado y **ISPWatch decide**:

```
GET {CONVERZA_URL}/saas/estado/{tenant_id}
Authorization: Bearer {CONVERZA_SAAS_STATUS_TOKEN}

200 {"suspended": true, "known": true, "reason": "billing", "since": "…",
     "message": "…", "payment_instructions": "…"}
```

El contrato del lado Converza es `docs/core-brain.md` § 8 de su repositorio
(`SaasStatusController`). `reason` es `billing` (se levanta solo al registrar el pago) o
`manual`; un ISP que no es cuenta de Converza responde `known: false, suspended: false`.

### 17.2 Las piezas

```
SPA ── petición del panel ──► auth:sanctum ─► deny_api_clients ─► saas_active ─► permission:… ─► controlador
                                                                        │
                                                                        ▼
                                                     ConverzaServiceStatus::forUser()
                                                        caché local (store `file`)
                                                        └─ si falta: GET a Converza (timeout 3 s)
                                                                        │
                                                         suspendido ─► 423 {code: service_suspended}
```

| Pieza | Archivo | Papel |
|---|---|---|
| Cliente HTTP + caché | `app/Services/Saas/ConverzaServiceStatus.php` | Pregunta, interpreta y recuerda |
| Middleware `saas_active` | `app/Http/Middleware/EnsureSaasServiceActive.php` | 423 a toda ruta del panel |
| `GET /api/saas/status` | `app/Http/Controllers/SaasStatusController.php` | La SPA pregunta si está cortada |
| Estado en la SPA | `resources/js/composables/useServiceSuspension.js` | Lo escriben el interceptor y la pantalla |
| Interceptor | `resources/js/services/api.js` | Reconoce el 423 `service_suspended` |
| Pantalla | `resources/js/components/ServiceSuspendedScreen.vue` | Reemplaza al panel en `DefaultLayout` |

El middleware va en el **grupo** `auth:sanctum` de `routes/api.php`, junto a
`deny_api_clients`, por la misma razón que aquel: un endpoint nuevo del panel no puede
quedarse sin él por olvido. Una prueba recorre todas las rutas y lo fija. Las dos
excepciones se declaran en la ruta con `withoutMiddleware('saas_active')`:
`GET /api/auth/me` (la sesión sigue identificada) y `GET /api/saas/status` (la pantalla
necesita saber cuándo volver). Cerrar sesión no necesita excepción: es del navegador.

### 17.3 Qué NO se corta

El corte es del **panel**, no del servicio del ISP a sus clientes:

| Sigue igual | Por qué no le alcanza |
|---|---|
| Facturación, recordatorios, cortes y reconexiones automáticas | Corren en el planificador, no en HTTP |
| API partner (`/api/v1/partner`) | Grupo de rutas propio, sin `saas_active` |
| Firma remota del contrato, login, `/health` | Fuera del grupo autenticado |
| El cliente final que entra con su usuario | Rol `client` o ficha de cliente ⇒ no ve la suspensión |
| El superadministrador de la plataforma | `users.is_superadmin` ⇒ no se consulta |

Lo del cliente final es deliberado: enseñarle la pantalla sería contarle que su proveedor
nos debe.

### 17.4 Falla abierto

Sólo un `"suspended": true` literal corta. Todo lo demás deja pasar:

| Situación | Resultado | Se recuerda |
|---|---|---|
| `CONVERZA_URL` o el token vacíos | No se consulta nada | — |
| Converza al día / `known: false` | Pasa | 5 min |
| Suspendido | 423 | **1 min** |
| Timeout, conexión rechazada, 401, 404, 429, 5xx, JSON sin `suspended` | Pasa (y queda en el log) | 1 min |
| La caché no responde | Pasa (log de error) | — |

Los tiempos son decisiones, no detalles:

- **Suspendido, 1 min y no 5.** Converza levanta el corte en el acto al registrar el pago;
  el ISP no debería esperar cinco minutos para volver a entrar. Los suspendidos son pocos.
- **Error, 1 min.** Sin recordarlo, con Converza caído cada petición del panel esperaría el
  timeout entero. Medido contra un servidor que tarda 10 s: la primera petición tarda 3,0 s
  y las siguientes, 4 ms.
- **Caché propia y local.** `CACHE_STORE=database` en producción: leer el estado de ahí
  sumaría un viaje a Postgres a cada petición. El store es `file` (configurable con
  `CONVERZA_SAAS_STATUS_CACHE_STORE`); cada instancia recuerda por su cuenta, que con una
  sola instancia da igual y con varias sólo multiplica las consultas por el número de ellas.

### 17.5 La SPA

1. `DefaultLayout` pregunta `GET /api/saas/status` al montarse, sin bloquear el render, con
   un suelo de 60 s entre consultas (cada sección monta su propio layout).
2. Si la respuesta —o cualquier 423 `service_suspended` de cualquier llamada del panel— dice
   suspendido, el estado queda anotado y `DefaultLayout` pinta `ServiceSuspendedScreen` en
   vez del sidebar y la página. Las páginas se desmontan y dejan de pedir datos.
3. `App.vue` oculta `NotificationHost` mientras tanto, para que los 423 de las páginas que
   alcanzaron a montarse no apilen avisos de error encima de la pantalla.
4. «Ya pagué» vuelve a preguntar; si el corte se levantó, recarga la página entera.

Los textos de Converza (`message`, `payment_instructions`) se pintan escapados, nunca con
`v-html`, y el backend los recorta a 2000 caracteres.

