# API REFERENCE — ISPWatch

> Referencia completa de la API REST. Todas las rutas provienen de
> [`routes/api.php`](../routes/api.php); los parámetros de cuerpo provienen de las reglas de
> validación reales de cada `FormRequest` o `$request->validate()`.
> Cuando un endpoint no declara validación explícita se indica así en lugar de inventar campos.

**Última actualización:** 2026-11-26 (inventario: el técnico ve sólo lo suyo, `/inventory/mine`; tickets: permisos sin código de rol, `ticket_charge`; técnicos de instalación; descontar material) · Prefijo base: `/api`

---

## Índice

1. [Autenticación](#1-autenticación)
2. [Convenciones, errores y códigos](#2-convenciones-errores-y-códigos)
3. [Rutas públicas](#3-rutas-públicas)
4. [Sesión y panel](#4-sesión-y-panel)
5. [Clientes](#5-clientes)
6. [Prospectos e instalaciones](#6-prospectos-e-instalaciones)
7. [Documentos de cliente](#7-documentos-de-cliente)
8. [Routers y red](#8-routers-y-red)
9. [Falla masiva](#9-falla-masiva)
10. [Sectoriales y planta FTTH](#10-sectoriales-y-planta-ftth)
11. [Planes de servicio](#11-planes-de-servicio)
12. [Facturación](#12-facturación)
13. [Bitácoras de failover](#13-bitácoras-de-failover)
14. [Gastos](#14-gastos)
15. [Inventario](#15-inventario)
16. [Soporte](#16-soporte)
17. [Personal, roles y permisos](#17-personal-roles-y-permisos)
18. [Tenant y plantillas de documentos](#18-tenant-y-plantillas-de-documentos)
19. [Catálogos, ayuda y ajustes](#19-catálogos-ayuda-y-ajustes)
20. [Importación masiva](#20-importación-masiva)
21. [Mapa de permisos por endpoint](#21-mapa-de-permisos-por-endpoint)
22. [API pública de solo lectura (llaves de integración)](#22-api-pública-de-solo-lectura-llaves-de-integración)

---

## 1. Autenticación

**Esquema:** Laravel Sanctum en modo **SPA** (cookie de sesión, no bearer token).
`EnsureFrontendRequestsAreStateful` está anexado al grupo `api`.

Secuencia obligatoria desde un cliente web:

```bash
# 1) Obtener la cookie CSRF (fija XSRF-TOKEN)
curl -c cookies.txt https://ispwatch-crm.app/sanctum/csrf-cookie

# 2) Iniciar sesión
curl -b cookies.txt -c cookies.txt \
     -X POST https://ispwatch-crm.app/api/login \
     -H "Content-Type: application/json" \
     -H "X-XSRF-TOKEN: <valor de la cookie>" \
     -d '{"email_tenant":"juan.perez@mi-isp","password":"secreto"}'

# 3) Llamadas autenticadas
curl -b cookies.txt https://ispwatch-crm.app/api/dashboard/stats
```

**Puntos clave:**

- El identificador de acceso es **`email_tenant`**, no `email`.
- El dominio debe estar en `SANCTUM_STATEFUL_DOMAINS` y en `CORS_ALLOWED_ORIGINS`.
- El correo debe estar verificado (`email_verified_at`), o el login devuelve **403**.
- Límite de intentos: **5 por minuto** por combinación IP + email (`RateLimiter`).
- Existe la tabla `personal_access_tokens` y el trait `HasApiTokens`, pero **ninguna ruta
  emite tokens**: el modo token no está habilitado en la práctica.

### Autorización

Dos mecanismos encadenados:

| Middleware | Regla |
|---|---|
| `auth:sanctum` | Debe existir sesión válida |
| `permission:<nombre>` | El usuario debe tener `<nombre>` entre sus **permisos efectivos** (`role.permissions` ∪ `users.permissions`) o `*`. **`role_id == 1` recibe bypass total.** Admite varios permisos con semántica **OR**: `permission:a,b` |
| `throttle:<limitador>` | Límite de peticiones. Ver §2 |

---

## 2. Convenciones, errores y códigos

### Formato de respuesta

**No hay un envoltorio único.** Conviven dos formas y hay que contemplar ambas:

```jsonc
// Forma A — controladores de auth / dashboard / clientes
{ "success": true, "data": { ... } }

// Forma B — controladores de facturación, gastos, inventario…
{ "id": 12, "number": "0001", ... }
```

### Códigos de estado

| Código | Significado en este sistema |
|---|---|
| `200` | OK |
| `201` | Recurso creado |
| `400` | Entrada sospechosa detectada en el login (patrón de inyección) |
| `401` | Sin sesión o sesión expirada. **El frontend borra `userData` y redirige a `/`** |
| `403` | Sin permiso · correo no verificado · tenant no resoluble · límite de clientes alcanzado |
| `404` | Recurso inexistente o de otro tenant (no se distingue: evita enumeración) |
| `422` | Error de validación **o error de base de datos traducido** por `ErrorMessages` |
| `423` | **Panel suspendido**: Converza marcó al ISP por falta de pago (KAN-126). Toda ruta del panel, salvo `/api/auth/me` y `/api/saas/status`. Ver § 4 |
| `429` | Rate limit del login |
| `500` | Error interno (los detalles van al log, nunca a la respuesta) |

### Errores de validación

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "ip_user": ["La IP 10.0.0.5 ya está asignada a otro cliente en el mismo router/CORE. Puede repetirse solo en un router distinto."]
  }
}
```

### Error de permiso

```json
{
  "message": "Forbidden - You do not have permission to perform this action",
  "required_permission": "manage_routers",
  "permission_labels": { "manage_routers": "Gestionar Routers" },
  "role": { "id": 7, "name": "Técnico" }
}
```

`required_permission` es un string si la ruta pide un solo permiso, o un arreglo si acepta
cualquiera de varios (OR). Desde 2026-11-13 el 403 de `CheckPermission` añade
**`permission_labels`** (nombre de cada permiso tal como sale en la pantalla de Roles; objeto
vacío si no tiene etiqueta) y **`role`** (el rol con el que se evaluó la petición). Los 403 que no
vienen de ese middleware (reglas de negocio) no traen estos campos.

### Límites de peticiones

Desde 2026-07-30 toda la API tiene límite. Al superarlo se devuelve **429** con las cabeceras
`X-RateLimit-Limit`, `X-RateLimit-Remaining` y `Retry-After`.

| Limitador | Límite | Aplica a |
|---|---|---|
| `api` | 120/min | Toda la API, por usuario autenticado (o por IP si no hay sesión) |
| `router-ops` | 10/min | `provision`, `suspend`, `activate`, `apply-block-rules`, `verify-vpn`, `test-ssh-connection`, `test-core-connection` |
| `bulk-ops` | 5/min | `bulk-provision`, `bulk-provision-async` y todo `/api/import/*` |

El límite estricto de `router-ops` no es teórico: cada llamada abre una sesión SSH al CORE y
tarda 17-34 s, así que unas pocas peticiones concurrentes agotan el pool de conexiones del
CORE y tumban el aprovisionamiento y el corte para todos los tenants.

Aparte, `POST /api/login` mantiene su propio límite de **5 intentos por minuto** por
combinación IP + email.

### Parámetro `tenant` / `tenant_id`

**Ya no se envía.** El interceptor de axios que lo añadía a toda petición se eliminó: el
backend siempre lo ignoró (el tenant se deriva del usuario autenticado) y su presencia
sugería falsamente que el cliente puede elegir su propio tenant.

---

## 3. Rutas públicas

| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/api/login` | Inicia sesión |
| `POST` | `/api/register` | Registra un nuevo tenant + administrador |
| `POST` | `/api/register/send-code` | Envía código de verificación al correo |
| `GET` | `/api/verify-email/{id}/{hash}` | Verifica el correo (**URL firmada**) |
| `POST` | `/api/verify-email/resend` | Reenvía el correo de verificación |
| `GET` | `/health` | Chequeo de salud profundo (**sin prefijo `/api`**) |

### `GET /health`

Estado real del sistema, para que lo consulte un monitor **externo**. Sin prefijo `/api`
y **sin ningún middleware**: el grupo `web` abre sesión y el grupo `api` aplica throttle,
y ambos dependen de la base de datos, así que con cualquiera de los dos el chequeo se
caería junto con lo que debe diagnosticar.

No confundir con `GET /up`, que es el chequeo de Laravel: responde 200 mientras el proceso
PHP siga vivo y no toca ninguna dependencia. Durante la caída del 2026-08-20 devolvió 200
las quince horas que el sistema estuvo inutilizable. La división es deliberada — el
orquestador usa `/up` para decidir reinicios, y reiniciar un contenedor no arregla una
contraseña equivocada.

**Autenticación**

Ninguna por defecto: la respuesta no contiene secretos, sólo nombres de componente y
números. Si se define `HEALTH_CHECK_TOKEN`, hay que enviarlo en la cabecera
`X-Health-Token` o como `?token=`; sin él la respuesta es **404** (no 403: si el endpoint
está protegido, tampoco conviene confirmar que existe).

**200 OK** — todo operativo

```json
{
  "status": "ok",
  "version": "1.0.0",
  "timestamp": "2026-08-20T14:31:07-05:00",
  "failing": [],
  "alerts": [],
  "checks": {
    "database":   { "status": "ok", "latency_ms": 14 },
    "cache":      { "status": "ok", "store": "database", "latency_ms": 9 },
    "queue":      { "status": "ok", "pending": 0, "failed": 0, "latency_ms": 6 },
    "scheduler":  { "status": "ok", "last_run_seconds_ago": 23, "latency_ms": 3 },
    "migrations": { "status": "ok", "pending": 0, "latency_ms": 11 },
    "reconnections": { "status": "ok", "needs_manual": 0, "error": null, "latency_ms": 5 }
  }
}
```

**503 Service Unavailable** — algo está caído

```json
{
  "status": "degraded",
  "failing": ["scheduler"],
  "checks": {
    "scheduler": {
      "status": "fail",
      "error": "nunca ha latido: el componente scheduler no está desplegado, o no ha corrido desde el último despliegue"
    }
  }
}
```

**Estados por componente**

| Estado | Significado |
|---|---|
| `ok` | Verificado y operativo |
| `fail` | Caído. Pone el conjunto en `degraded` y la respuesta en 503 |
| `warn` | El sistema está bien, pero hay algo que una persona tiene que resolver. Sale en `alerts`; **no** cambia `status` ni el 200 |
| `skipped` | No aplica en este entorno (la cola no usa `database`, o la base ya está caída y el resto no diría nada útil) |

**Qué verifica cada uno**

| Chequeo | Cómo |
|---|---|
| `database` | `select 1`. No depende de que ninguna tabla exista |
| `cache` | Escribe una llave y la relee. Un `get` a secas no distingue «funciona» de «devuelve null para todo» |
| `queue` | Trabajos pendientes, **edad** del más viejo y fallidos. La edad importa más: mil trabajos moviéndose es carga, uno solo esperando quince minutos es un worker muerto |
| `scheduler` | Latido de `system:heartbeat`, escrito cada minuto. Alerta por **silencio** |
| `migrations` | Migraciones sin aplicar. Un despliegue con migraciones pendientes es código esperando columnas que no existen |
| `reconnections` | Clientes activos cuya reconexión agotó los reintentos (KAN-128). Con uno o más: `warn`. Sólo el número: el endpoint es público. No tumba a 503 porque el router apagado de **un** cliente no es una caída del sistema, y un 503 fijo taparía la de verdad |

**Configuración:** `config/health.php`. Umbrales por variable de entorno
(`HEALTH_SCHEDULER_MAX_SILENCE`, `HEALTH_QUEUE_MAX_PENDING`, `HEALTH_QUEUE_MAX_AGE`).

> **Para el centinela externo:** debe validar el **contenido**, no sólo el código HTTP.
> Configúralo para exigir `"status":"ok"` en el cuerpo — de lo contrario un cambio futuro
> que devuelva 200 con estado `degraded` pasaría desapercibido, que es exactamente el modo
> de fallo que este endpoint existe para eliminar.

### `POST /api/login`

**Cuerpo**

| Campo | Tipo | Reglas |
|---|---|---|
| `email_tenant` | string | requerido, máx. 100. **No distingue mayúsculas** |
| `password` | string | requerido, máx. 100 |

**Cómo se busca la cuenta (desde 1.6.1, bitácora § 146):** se compara
`LOWER(email_tenant)` con el texto en minúsculas, así que `Juan.Perez@Mi-ISP`
entra como `juan.perez@mi-isp`. La columna no es única y hay usuarios repetidos
(dos clientes «Juan Pérez» autogenerados). Si varias cuentas responden al mismo
usuario, entra **la única cuya contraseña coincide**. Si ninguna coincide, o
coinciden varias, la respuesta es `401` y el log registra «Login ambiguo». Antes
entraba la que saliera primero.

**200 OK**

```json
{
  "success": true,
  "data": {
    "id": 42,
    "user_name": "Juan",
    "user_lastname": "Pérez",
    "email_tenant": "juan.perez@mi-isp",
    "role_id": 1,
    "tenant_id": 3,
    "role_name": "Administrador",
    "role_code": "admin",
    "permissions": ["view_clients", "view_billing", "..."],
    "has_staff_profile": true,
    "is_superadmin": false
  }
}
```

**Errores**

| Código | Cuerpo | Causa |
|---|---|---|
| `429` | `{"success":false,"message":"Demasiados intentos. Espera 43 segundos.","retry_after":43}` | Más de 5 intentos/min |
| `400` | `{"success":false,"message":"Entrada no válida detectada."}` | Patrón de inyección SQL/XSS en el usuario |
| `403` | `{"success":false,"message":"Por favor verifica tu correo electrónico..."}` | Correo sin verificar |
| `401` | `{"success":false,"message":"Credenciales incorrectas."}` | Usuario inexistente o contraseña errónea |

---

## 4. Sesión y panel

### `GET /api/auth/me`

Devuelve el usuario autenticado con sus **permisos actualizados desde la base de datos**.
El frontend lo usa para refrescar permisos sin cerrar sesión (necesario tras cambiar un rol).
Misma estructura de `data` que el login.

`data.api_key_operator_issue` (desde KAN-38) es `null` salvo para un usuario
`is_superadmin` cuando `API_KEYS_OPERATOR_TENANT_ID` apunta a un tenant inexistente o no está
configurado. En ese caso trae el motivo legible y Configuración lo muestra como aviso. A los
demás usuarios nunca se les envía la configuración de la plataforma.

### `GET /api/dashboard/stats`

Estadísticas del tenant del usuario. Incluye: total de clientes, clientes activos,
sectoriales, routers, **routers con `falla_general`** (lista con `id`, `name`, `ip`),
tickets abiertos y urgentes, ingresos del mes (facturas `paid`) y pagos del mes.

**403** si el usuario no tiene `tenant_id`:
`{"success":false,"message":"No se pudo determinar el tenant del usuario autenticado."}`

### Panel suspendido por Converza — `423` (KAN-126)

Si Converza (Core Brain) suspendió al ISP por una factura vencida, **toda** ruta del grupo
autenticado del panel responde, antes de comprobar permisos o validar el cuerpo:

```json
HTTP/1.1 423 Locked

{
  "success": false,
  "code": "service_suspended",
  "message": "El servicio está suspendido por una factura vencida. Se reactiva solo al registrar el pago.",
  "data": {
    "suspended": true,
    "reason": "billing",
    "since": "2026-10-10T08:00:00-05:00",
    "message": "El servicio está suspendido por una factura vencida. Se reactiva solo al registrar el pago.",
    "payment_instructions": "Nequi 300 000 0000"
  }
}
```

- `reason`: `billing` (se levanta solo al registrar el pago), `manual` o `null`.
- `since` y `payment_instructions` pueden ser `null`. `message` siempre trae texto.
- El cliente reconoce el corte por `code`, no sólo por el `423`.

**No responden 423:** `GET /api/auth/me`, `GET /api/saas/status`, la API partner
(`/api/v1/partner/*`), el login y las rutas públicas. Tampoco los usuarios con rol `client` o
ficha de cliente, ni el superadministrador. Ver ARQUITECTURA § 17.

### `GET /api/saas/status`

¿El panel de quien pregunta está suspendido? Abierta durante la suspensión: es lo que usa la
SPA al montarse y el botón «Ya pagué» de la pantalla.

```json
{ "success": true, "data": { "suspended": false, "reason": null, "since": null, "message": null, "payment_instructions": null } }
```

Con el panel suspendido, `data` es el mismo objeto del `423` de arriba. La respuesta sale de la
misma caché que usa el middleware (5 min si está al día, 1 min si está suspendido): llamarla
seguido no consulta a Converza cada vez.

---

## 5. Clientes

Recurso base: `apiResource('customers', CustomerProfileController::class)`.

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/customers` | auth | Lista paginada |
| `POST` | `/api/customers` | auth | Crea cliente (+ aprovisionamiento opcional) |
| `GET` | `/api/customers/{id}` | auth | Detalle. Desde KAN-128, igual que el listado, trae `reconnection`: `null`, o la reconexión que el router no confirmó (`outcome`, `label`, `in_progress`, `message`, `action`, `attempts`, `needs_manual`, `since`, `log_id`) |
| `PUT/PATCH` | `/api/customers/{id}` | auth | Actualiza |
| `DELETE` | `/api/customers/{id}` | **`delete_customers`** | **Borrado completo**: filas, archivos de S3 y configuración del router. Exige motivo y confirmación (ver abajo) |
| `GET` | `/api/customers/statistics` | auth | Estadísticas de clientes |
| `GET` | `/api/customers/map` | `view_clients` | Datos georreferenciados para el mapa (ver abajo) |
| `GET` | `/api/customers/used-ips` | auth | IPs ya asignadas |
| `POST` | `/api/customers/first-invoice-preview` | auth | **Sólo calcula**, no escribe |
| `POST` | `/api/customers/{id}/provision` | `activate_deactivate_clients` | Aprovisiona en el router |
| `POST` | `/api/customers/bulk-provision` | `activate_deactivate_clients` | Masivo **síncrono** (legado) |
| `POST` | `/api/customers/bulk-provision-async` | `activate_deactivate_clients` | Masivo **asíncrono** (job en cola) |
| `GET` | `/api/customers/bulk-provision-status/{jobId}` | `activate_deactivate_clients` | Progreso del masivo |
| `POST` | `/api/customers/{id}/suspend` | `activate_deactivate_clients` | Suspende el servicio. En un router RADIUS no escribe en el equipo: el `message` lo dice (desde 1.7.2). Si el router falla: **200** con `success: false` y el motivo del router en `message` (ver abajo) |
| `POST` | `/api/customers/{id}/activate` | `activate_deactivate_clients` | Reactiva el servicio. Mismo contrato que `suspend` cuando el router falla |

### Suspender / activar cuando el router no aplica el cambio

El estado cambia en ISPWatch de todas formas (la base es el estado deseado; los reconciliadores
horarios reintentan). La respuesta es **200** con `success: false`:

```json
{
  "success": false,
  "message": "Quedó suspendido en ISPWatch, pero el router NO aplicó el corte: el cliente sigue navegando. ISPWatch lo reintentará solo. Motivo: No se pudo agregar la IP a la lista de suspendidos. No se pudo abrir SSH al router 172.16.16.248:22 desde el CORE. …"
}
```

Desde 1.8.1 el motivo es el **del intento que acaba de fallar** y trae lo que dijo el router. Antes
era un genérico en inglés y podía ser el de la acción contraria (bitácora § 152). Quien consuma la
respuesta debe mirar `success`, no el código HTTP. `PUT /api/customers/{id}` devuelve el mismo motivo
en `status_router.message` cuando el cambio de estado no llega al router.

### `GET /api/customers/map`

Devuelve **de una sola vez** todo lo que dibuja el Mapa de Clientes. No está paginado y no
admite parámetros de búsqueda: el filtrado por nodo/estado y el **buscador de clientes** se
resuelven en el navegador sobre esta respuesta (ver `BITACORA_TECNICA.md` § 35).

Sólo se devuelven clientes con `latitude` y `longitude` no nulas — un cliente sin
coordenadas no se puede situar en el mapa — y siempre acotados al tenant del usuario
autenticado.

**200 OK**

```json
{
  "customers": [
    {
      "user_id": 42,
      "name": "Juan",
      "last_name": "Gómez",
      "cedula": "1012345678",
      "ip_user": "10.20.30.40",
      "precinto": "PRE-001",
      "department": "Soporte",
      "position": null,
      "address": "Calle 3 #4-56",
      "city": "Tocaima",
      "state": "Cundinamarca",
      "country": "Colombia",
      "latitude": "4.458429",
      "longitude": "-74.636633",
      "sectorial_id": 7,
      "router_id": 3,
      "service_status": "activo",
      "email": "juan@example.com"
    }
  ],
  "routers":    [{ "id": 3, "name": "CORE_TOCAIMA", "latitude": 4.45, "longitude": -74.63 }],
  "sectorials": [{ "id": 7, "name": "AP Norte", "element_type": "sectorial", "type": "Access Point",
                   "ip": "10.0.0.7", "ssid": "ISP-NORTE", "antenna_type": "sector_120",
                   "latitude": 4.46, "longitude": -74.64, "coverage_radius_meters": 800,
                   "frequency": "5180", "node_tower": "Torre 1" }]
}
```

> ⚠️ **Este payload es el contrato del buscador del mapa.** `cedula`, `ip_user`, `precinto`,
> `address`, `city` y `email` no se dibujan: existen para que la búsqueda del cliente
> funcione por esos campos, igual que la búsqueda global del listado. Si alguno deja de
> enviarse, la búsqueda deja de encontrar por él **en silencio y sólo en producción**.
> Lo fija `tests/Feature/Customers/CustomerMapSearchDataTest.php`.

`routers[].coordinates` y `sectorials[].coordinates` se normalizan en el controlador: la
columna JSON guarda, según cómo se creó la fila, un objeto `{lat,lng}` o una cadena WKT
`POINT`. Los nodos sin coordenadas legibles se omiten del arreglo en vez de viajar con
`null`.

### `DELETE /api/customers/{id}`

Borrado **completo**, no sólo de la fila. Orquestado por `App\Services\CustomerDeletionService`
(ver `BITACORA_TECNICA.md` § 19 para el porqué del orden de las operaciones).

> **Requiere el permiso `delete_customers`** desde 2026-08-31. Antes bastaba
> `edit_internet_service`, que tienen 20 roles incluido `Tecnico`. El permiso se concedió sólo
> a los roles con `code = 'admin'`. Ver `BITACORA_TECNICA.md` §56.

**Cuerpo obligatorio** — validado en el servidor, no basta con que la interfaz lo pida:

```json
{
  "reason":  "Cliente duplicado creado por error en el alta.",
  "confirm": "ELIMINAR"
}
```

| Campo | Regla |
|---|---|
| `reason` | Requerido, 10–500 caracteres. Una cadena de espacios no pasa |
| `confirm` | Requerido, literalmente `"ELIMINAR"` |

Falta o incumplimiento → **422** con `errors.reason` / `errors.confirm`.

Antes de destruir nada se escribe un evento **`customer_deleted`** en `audit_logs` con el
actor, el tenant, el motivo, un `correlation_id` y el **conteo** de lo que se va a perder y de
lo que sobrevive. Si ese registro no se puede persistir, la operación **se aborta** con
**500** y `error: "audit_write_failed"`, y el cliente **no** se elimina.

Pasos que ejecuta:

1. Se limpia la configuración del cliente en su router — secret y sesión PPPoE, simple queue,
   usuario y sesión de HotSpot, lease DHCP, entradas de address-list, ARP estático y regla de
   amarre.
2. **Se salva el histórico contable**: facturas, pagos, arrastres, saldo a favor y servicios
   adicionales se **desvinculan** (`customer_id` → `NULL`) en vez de arrastrarse, con el nombre
   y el documento del titular congelados en la propia fila. Ver P-43 más abajo.
3. Se borran las filas: las que van en cascada por clave foránea (documentos, servicios,
   bitácoras) más las tres tablas que **no** tienen clave foránea y quedarían
   huérfanas (`customer_installations`, `bulk_provision_runs`, y el vínculo
   `prospects.converted_user_id`, que se pone a `NULL` porque el prospecto es un registro propio).
4. Se borran de S3 los contratos firmados, las fotos y las firmas de instalación.

**200 OK**

```json
{
  "message": "Cliente eliminado correctamente. ✅",
  "cleanup": {
    "router":  { "success": true, "statements": 11, "message": "Configuración del cliente eliminada del router." },
    "files":   { "deleted": 4, "failed": 0 },
    "records": { "instalaciones": 1, "documentos_instalacion": 3, "ejecuciones_alta": 2, "prospectos_desligados": 1, "enlaces_firma_revocados": 1,
                 "conservado_invoices": 14, "conservado_payments": 12, "conservado_invoice_carryovers": 0, "conservado_customer_credits": 1, "conservado_customer_additional_services": 2 }
  },
  "correlation_id": "9f1c2b7e-..."
}
```

`correlation_id` permite atar la respuesta con su fila de `audit_logs`.

> ✅ **Los tickets del cliente sobreviven** (notas, adjuntos e historial incluidos) desde el
> correctivo de H-6, **y sus facturas y pagos también** desde P-43 (2026-09-09). Las cinco
> claves foráneas de dinero —`invoices`, `payments`, `invoice_carryovers`, `customer_credits`
> y `customer_additional_services`— pasaron de `ON DELETE CASCADE` a **`ON DELETE SET NULL`**.
>
> Las filas conservan `tenant_id`, así que **siguen apareciendo en los listados e informes del
> ISP**, y llevan `customer_name` / `customer_document` congelados para que se les pueda seguir
> poniendo nombre. Lo que desaparece es la ficha del abonado, no el asiento contable.
>
> Consecuencia para el consumidor de esta API: **`customer` puede venir `null`** en cualquier
> factura o pago. Usar `customer_name` como respaldo para mostrar el titular.

> **Un fallo al limpiar el router NO revierte el borrado** — un router caído dejaría clientes
> imposibles de eliminar — pero la respuesta sigue siendo `200` con
> `cleanup.router.success = false` y un `message` que lo dice explícitamente. **El cliente
> quedará navegando hasta que alguien quite esa configuración a mano**, así que el frontend lo
> muestra como aviso y no como éxito. Es la única forma de fallo que el consumidor de esta API
> tiene que tratar de forma distinta.

### `POST /api/customers`

Validado por `App\Http\Requests\StoreCustomerRequest`.

**Cuerpo — acceso**

| Campo | Tipo | Reglas |
|---|---|---|
| `email` | string | **requerido**, email, único en `users.email`. Correo **personal** |
| `email_tenant` | string | opcional, máx. 100, único. Correo de **login**. Si se omite se genera `nombre.apellido@dominio` |
| `password` | string | **requerido**, mín. 6 |
| `tel` | string | opcional, máx. 20 |

**Cuerpo — perfil**

| Campo | Tipo | Reglas |
|---|---|---|
| `name` | string | **requerido**, máx. 255 |
| `last_name` | string | requerido **salvo** si `is_company = true` |
| `is_company` | bool | opcional |
| `cedula` | string | **requerido**, máx. 20 |
| `city`, `state` | string | opcional, máx. 255 |
| `address` | string | opcional, máx. 500 |
| `precinto` | string | opcional, máx. 100 |
| `installation_date` | date | opcional. **Base del prorrateo** |
| `estrato` | int | opcional, entre 1 y 6 |
| `exclude_from_billing` | bool | opcional. Saca al cliente de todo el ciclo automático |
| `notify_invoice` | bool | opcional, default `true`. Si es `false`, silencia el aviso de factura nueva y recordatorios de pago (email/WhatsApp); la factura se sigue generando y la mora/corte funcionan igual |
| `first_invoice_mode` | string | opcional: `none` \| `prorated` \| `full`. `null` = hereda |
| `first_invoice_free_months` | int | opcional, 0–24. `null` = hereda |
| `comments` | string | opcional, máx. 2000 |

**Cuerpo — servicio**

| Campo | Tipo | Reglas |
|---|---|---|
| `ip_user` | string | opcional, máx. 45. **Única por `router_id`** |
| `service_id` | int | existe en `service_plan` |
| `sectorial_id` | int | existe en `sectorial` |
| `is_fiber` | bool | opcional |
| `olt_id` | int | existe en `sectorial` |
| `nap_port` | string | opcional, máx. 20 |
| `router_id` | int | existe en `router` |
| `tenant_id` | int | opcional; si falta se toma del usuario |

**Cuerpo — credenciales según método de control**

| Campo | Reglas |
|---|---|
| `create_pppoe_secret` | bool |
| `pppoe_username` | máx. 255. **Único por `router_id`** cuando ambos se envían |
| `pppoe_password`, `pppoe_local_address` | máx. 255 / 45 |
| `hotspot_username`, `hotspot_password` | máx. 255 |
| `mac_address` | máx. 17, regex `^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$` |
| `push_to_router` | bool. `false` = guardar sólo en BD, **sin** tocar el router. Ausente ⇒ `true` |

**Ejemplo**

```bash
curl -b cookies.txt -X POST https://ispwatch-crm.app/api/customers \
  -H "Content-Type: application/json" -H "X-XSRF-TOKEN: ..." \
  -d '{
    "name": "María", "last_name": "Gómez", "cedula": "1098765432",
    "email": "maria.gomez@gmail.com", "password": "Clave123",
    "tel": "3001234567", "address": "Cra 5 #12-30", "city": "Tocaima",
    "estrato": 3, "installation_date": "2026-07-16",
    "service_id": 60, "router_id": 4, "sectorial_id": 22,
    "ip_user": "10.20.30.45",
    "first_invoice_mode": "prorated", "first_invoice_free_months": 1,
    "push_to_router": true
  }'
```

**Errores propios**

| Código | Cuerpo | Causa |
|---|---|---|
| `403` | `{"success":false,"message":"...","limit":30,"current":30,"upgrade_required":true}` | Se alcanzó `tenant.max_customers` |
| `422` | `errors.ip_user` | IP repetida en el mismo router |
| `422` | `errors.pppoe_username` | Usuario PPPoE repetido en el mismo router |

**Respuesta `201` — campos propios**

| Campo | Tipo | Significado |
|---|---|---|
| `provision_status` | string | `queued` \| `skipped` \| `failed_to_queue` |
| `job_id` | uuid\|null | presente sólo con `queued`; se consulta con `bulk-provision-status` |
| `email_tenant` | string | correo de **acceso** (login) generado o recibido |
| `first_invoice` | objeto\|null | **mensualidad del mes en curso emitida en el acto** (el prorrateo). `null` = no correspondía cobrar este mes |

```json
"first_invoice": { "id": 2601, "number": "00001571", "total": 25161, "period": "2026-08" }
```

> `first_invoice` es la misma factura que habría emitido la corrida mensual, adelantada al
> alta: mismo `invoice_type = monthly` y misma fórmula que
> `POST /api/customers/first-invoice-preview` mostró en el formulario. Llega `null` cuando
> el cliente está excluido de facturación, no tiene plan cobrable, el router factura en
> modo vencido, el alta es retroactiva o la política es `none`. **El alta nunca falla por
> esto**: si la emisión revienta, el cliente igual se crea y el error queda en el log.

### `POST /api/customers/first-invoice-preview`

Calcula qué se le cobraría al cliente en sus primeros meses **sin escribir nada**.
Lo usa el formulario de alta/edición para mostrar prorrateo y meses de cortesía antes de
guardar. Resuelve la cascada **cliente → plan → router** mediante
`App\Billing\FirstInvoicePolicy` y devuelve además el **origen** de cada eje
(`customer`, `plan`, `router`, `default`).

### `POST /api/customers/bulk-provision-async`

Encola un job por cliente y devuelve un `jobId` (UUID). El progreso se consulta con
`GET /api/customers/bulk-provision-status/{jobId}`, que lee `bulk_provision_runs`:
`status`, `total`, `processed`, `success_count`, `fail_count`, `pppoe_skipped_count`,
`results` y `finished_at`.

> Cada aprovisionamiento hace SSH al CORE y SSH anidado al router: **17–34 s por cliente**.
> Por eso el camino masivo real es el asíncrono; el síncrono provoca timeout del gateway.

---

## 6. Prospectos e instalaciones

### Prospectos

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/prospects` | Lista |
| `POST` | `/api/prospects` | Crea |
| `GET` | `/api/prospects/{id}` | Detalle |
| `PUT` | `/api/prospects/{id}` | Actualiza |
| `DELETE` | `/api/prospects/{id}` | Elimina |
| `POST` | `/api/prospects/{prospect}/mark-converted` | Marca como convertido |
| `POST` | `/api/prospects/{prospect}/installations` | Agenda instalación al prospecto |

**Cuerpo de creación/actualización**

| Campo | Reglas |
|---|---|
| `name` | requerido, máx. 120 |
| `last_name` | máx. 120 |
| `cedula` | máx. 40 |
| `email` | email, máx. 180 |
| `tel` | máx. 40 |
| `address` | máx. 255 |
| `city`, `state` | máx. 120 |
| `estrato` | entero 1–6 |
| `notes` | máx. 2000 |
| `status` | `interesado`\|`agendado`\|`instalado`\|`convertido`\|`rechazado` |

**`mark-converted`** — cuerpo `{ "user_id": 123 }`. Devuelve **422** si el usuario no
pertenece al tenant. En transacción, fija `status = convertido`, `converted_user_id` y
`converted_at`. Las instalaciones de ese prospecto que no tenían cliente reciben
`customer_id`, igual que sus documentos y, desde P-74, **los equipos con serial que el técnico dejó
instalados en esas órdenes** (`inventory_device.customer_id`, sólo los que siguen `installed` sin
cliente). El kardex no se reescribe: es append-only y nombra al cliente al leer.

### Instalaciones

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/installations` | auth | Todas las instalaciones |
| `POST` | `/api/installations` | auth | Crea instalación **junto con** su prospecto |
| `GET` | `/api/installations/technicians` | `view_support` | A quién se le puede asignar la orden: personal activo (no abonados) con código de rol `technician`, **o** con el permiso `ticket_intervene` («Tickets · registrar intervenciones técnicas»; los administradores lo tienen), **o** el superadministrador. Mismo criterio que el técnico de un ticket desde 2026-11-26 (antes, sólo el código `technician`). Trae `role_name`. El alta y la edición de la orden validan `technician_id` con la misma regla (**422** si no la cumple) |
| `GET` | `/api/installations/customers` | auth | Clientes elegibles |
| `GET` | `/api/installations/planning-catalog` | `view_support` | Productos del tenant para **planificar** la orden, con disponibilidad agregada (2026-09-30) |
| `GET` | `/api/installations/{installation}` | auth | Detalle |
| `PUT` | `/api/installations/{installation}/prospect` | auth | Actualiza el prospecto asociado |
| `PUT` | `/api/installations/{installation}/billing` | `edit_discount` | Costos, adicionales, descuento y **acuerdo de pago en cuotas**. **Escritura: sólo `edit_discount`** — `view_installation_cost` no alcanza |
| `PUT` | `/api/installations/{installation}/sheet` | auth | Guarda el acta (JSON) |
| `POST` | `/api/installations/{installation}/photos` | auth | Sube fotos |
| `POST` | `/api/installations/{installation}/sheet-preview` | auth | **PDF** de la hoja sin firmar (vista previa) |
| `POST` | `/api/installations/{installation}/sign` | auth | Firma del cliente y del técnico |
| `GET` | `/api/customers/{customer}/installations` | auth | Instalaciones del cliente |
| `POST` | `/api/customers/{customer}/installations` | auth | Agenda instalación |
| `PUT` | `/api/customers/installations/{installation}` | auth | Actualiza. **No cancela** una orden con consumo o firmada (`422` en `status`) |
| `DELETE` | `/api/customers/installations/{installation}` | auth | Elimina. **`409`** si la orden tiene líneas usadas, hoja firmada o factura |

> 📦 **Plan previsto (2026-09-30).** Los tres caminos de alta —`POST /api/installations`,
> `POST /api/customers/{customer}/installations`, `POST /api/prospects/{prospect}/installations`—
> y `PUT /api/customers/installations/{installation}` aceptan `planned_items` (máx. 50):
>
> ```json
> { "planned_items": [
>     { "stock_id": 101, "quantity": 30, "notes": "Poste a 25 m" },
>     { "id": 7, "quantity": 2 }
> ] }
> ```
>
> - Una línea **nueva** va por `stock_id` (producto del tenant; uno ajeno → `422` en
>   `planned_items.N.stock_id`). Una **existente** va por `id` y sólo cambia `quantity` y `notes`:
>   conserva su `label` y `unit` congeladas. Un `id` de otra orden → `422`.
> - La lista recibida **reemplaza** el plan: lo que no venga se quita. Sin la clave `planned_items`
>   el plan no se toca; con `[]` se vacía.
> - Un producto por serial se planifica en unidades enteras (`422` si no).
> - En una orden **firmada**, cambiar el plan responde `422` en `planned_items`; reenviar el mismo
>   plan sí vale.
> - **No mueve inventario** y admite cantidades mayores que las disponibles: la respuesta trae
>   `planning_warnings` (array de textos) con lo que supera la disponibilidad del tenant.
>
> Cada orden en las respuestas (detalle y listados) añade `planned_items` (`id`, `stock_id`,
> `label`, `unit`, `is_serialized`, `quantity`, `notes`; **sin precios**), `equipment_items_count`
> e `is_signed`. El texto libre `equipment` sigue existiendo.

#### `GET /api/installations/planning-catalog`

```json
{ "can_view_details": false,
  "products": [ { "id": 101, "label": "GENÉRICO CABLE UTP", "brand": "GENÉRICO", "model": "CABLE UTP",
                  "unit": "m", "is_serialized": false, "available": 120 } ] }
```

`available` es la suma del tenant: equipos en bodega o en poder de alguien (no instalados ni de
baja) o saldo positivo de consumibles. Con `view_inventory` (`can_view_details: true`) cada
producto añade `price` y `holders` (`type`, `id`, `label`, `quantity`). Sólo lectura: no reserva.

#### Bloqueos de borrado y cancelación

`DELETE /api/customers/installations/{installation}` responde:

```json
{ "message": "No se puede eliminar esta orden: tiene 2 línea(s) de equipos o materiales descargadas del inventario; …",
  "error": "installation_has_history",
  "blocked_by": ["equipment", "signed", "invoice"] }
```

con `409` si la orden descargó inventario (`equipment`), tiene hoja firmada (`signed`: `signed_at`
o un documento firmado) o factura (`invoice`). La comprobación es previa: la orden y sus firmas
quedan intactas. Pasar a `status: cancelada` una orden con líneas usadas o firmada responde `422`
en `status`. Ninguno de los dos mensajes sugiere deshacer las líneas: el consumo es real y su
conciliación es posterior (entrega B).

> 💰 **Los campos de cartera se filtran por permiso.** `installation_cost`,
> `additional_charges`, `additional_items`, `discount`, `discount_reason`,
> `payment_method`, `payment_received`, `payment_notes`, `payment_agreement`,
> `customer_retention`, `special_attention` y `promotion_notes` **no viajan** en la
> respuesta si el rol no puede verlos; se eliminan del JSON, no se envían en cero.
> Afecta al detalle y a los dos listados (`/api/installations` y
> `/api/customers/{customer}/installations`).
>
> Cada respuesta declara el reparto en dos banderas:
>
> | Campo | Qué significa | Quién lo pone en `true` |
> |---|---|---|
> | `can_view_billing` | Vienen los campos de cartera | `edit_discount` **o** `view_installation_cost` |
> | `can_edit_billing` | `PUT .../billing` va a aceptar | sólo `edit_discount` |
>
> `can_view_billing` existe desde 2026-09-11. Un cliente que sólo conozca
> `can_edit_billing` sigue funcionando: quien podía editar sigue pudiendo ver.

> 🎁 **Orden sin cobro** (2026-09-21). `no_charge` (boolean) y `no_charge_reason`
> (máx. 255) se aceptan al **crear** la orden por los tres caminos —`POST /api/installations`,
> `POST /api/customers/{customer}/installations` y `POST /api/prospects/{prospect}/installations`—
> y al actualizarla por `PUT /api/customers/installations/{installation}` o
> `PUT /api/installations/{installation}/billing`.
>
> **NO se filtran por permiso**: viajan siempre, incluso al rol que no ve cartera. Son la
> instrucción «no le cobres» para quien está en sitio, y no revelan ninguna cifra.
>
> | Situación | Respuesta |
> |---|---|
> | Guardar cartera con `no_charge` en true | **200** con `invoice: null` e `invoice_warning` explicando que no se generó factura |
> | Guardar cartera con `no_charge` y alguna cifra (`installation_cost`, adicionales, `discount`, `payment_received`) | **422** con el error en `no_charge`. No se ponen en cero en silencio |
> | Marcar `no_charge` en una orden que **ya tiene factura** | **422**: hay que anular la factura en Facturación primero |
> | **Cambiar** la marca en una orden existente sin `edit_discount` | **403**. Ponerla al crear no exige ese permiso |
>
> Reenviar el mismo valor no cuenta como cambio (`''` y `null` se normalizan), así que el
> formulario completo se puede guardar sin permisos de cartera mientras la marca no se mueva.

> 🧾 **Acuerdo de pago en cuotas** (2026-10-11). `PUT /api/installations/{installation}/billing`
> acepta, junto a `payment_agreement`:
>
> | Campo | Valores | Para qué |
> |---|---|---|
> | `installments_mode` | `monthly` \| `separate` | Dentro de la mensualidad (cada factura mensual cobra la siguiente cuota) o una factura aparte por cuota |
> | `installments_count` | entero 1–24 | En cuántas cuotas se divide lo que queda después de `payment_received` |
> | `installments_first_due_date` | fecha | Vencimiento de la 1.ª cuota en modo `separate` (las demás, mes a mes). Por defecto, dentro de un mes |
>
> Con `payment_agreement: false` los tres se guardan en `null`. La factura de instalación
> queda saldada (`balance_due = 0`, `carried_out` = lo financiado) y no cuenta para mora ni
> corte; las cuotas sí, cuando vencen. Reparto en pesos enteros: $100.000 en 3 → 33.333 +
> 33.333 + 33.334.
>
> | Situación | Respuesta |
> |---|---|
> | Acuerdo marcado, queda saldo y falta `installments_count` o `installments_mode` | **422** en `installments_count`. La orden **no** se guarda (todo va en una transacción) |
> | Acuerdo marcado y `payment_received` cubre el total | 200, sin plan: no hay nada que financiar |
> | Menos cuotas de las que ya se cobraron | **422** en `installments_count` |
> | Cambiar `installments_mode` con cuotas ya cobradas | **422** en `installments_mode` |
> | Un saldo por debajo de lo ya cobrado en cuotas | **422** (`installments_count` o `payment_agreement`) — se corrige en Facturación |
> | Modo `monthly` con un cliente «no facturar» | 200 con `invoice_warning`: esas cuotas no se cobran mientras tenga la marca |
> | La factura de instalación está **anulada** | 200 con `invoice_warning`; se guarda la cartera y la factura **no** se recalcula (antes se «resucitaba») |
>
> «Cobrada» quiere decir: en `monthly`, que ya viajó a una mensualidad; en `separate`, que su
> factura ya recibió algún pago, saldo a favor o abono. Lo cobrado queda fijo y lo que falta
> se reparte entre las cuotas que faltan; las facturas aparte intactas se **reescriben en su
> sitio** (mismo número) y las sobrantes se **anulan**.
>
> La respuesta (y `GET /api/installations/{installation}` para quien ve la cartera) trae
> `installment_plan`, o `null` si no hay plan:
>
> ```json
> { "installment_plan": {
>     "financed": 120000, "count": 3, "mode": "separate", "pending": 0,
>     "items": [
>       { "number": 1, "of": 3, "amount": 40000, "state": "billed",
>         "invoice_id": 812, "invoice_number": "00000812", "invoice_status": "issued",
>         "due_date": "2026-11-11", "paid": false, "locked": false } ] } }
> ```
>
> `state` es `pending` (espera la próxima mensualidad) o `billed` (ya está en una factura).
> Los tres campos `installments_*` se filtran por permiso igual que el resto de la cartera.

> ⚠️ **Límite operativo conocido:** subir varias fotos en una sola petición produce
> `413`/`504` sin JSON en el gateway. El frontend comprime en el navegador y envía
> **una foto por petición**.

#### `PUT /api/installations/{installation}/sheet`

Guarda la hoja como JSON (`sheet`): `signal_level` (≤ 40), `observations` (≤ 2000) y la
configuración de red de la orden: `sectorial_id`, `router_id`, `plan_id`, `client_ip`, `vlan`
y, en cores PPPoE, `pppoe_username` / `pppoe_password` / `pppoe_local_address` /
`local_address_manual`.

> **Campos retirados (2026-10-11).** `modem_brand`, `modem_model`, `modem_mac`, `onu_serial`,
> `antenna_model`, `materials` y `cable_meters` ya **no se escriben**: lo instalado sale de
> `installation_equipment` (`/api/installations/{installation}/equipment`). Si llegan se
> ignoran sin error, y el valor que una orden anterior tenga guardado **se conserva** aunque la
> petición no lo traiga. Como el guardado reemplaza la hoja entera, mándala completa.
>
> `GET /api/prospects/{prospect}` añade a cada orden `installed_device_mac`: la MAC del primer
> equipo con serial registrado en ella (o `null`). Es lo que usa el alta del cliente al
> convertir el prospecto, en lugar de la casilla `modem_mac`.

> `client_ip` se envía **siempre**, también en cores con PPPoE: es la IP que queda asignada
> al abonado y la que consume el alta de cliente al convertir el prospecto. El frontend lo
> descartaba en PPPoE, con lo que el dato se perdía sin ningún error
> (`BITACORA_TECNICA.md` § 20). `pppoe_local_address` es otra cosa —el local-address del
> secret, la punta del router— y sólo viaja si `local_address_manual` está activo.

#### `POST /api/installations/{installation}/sheet-preview`

Devuelve **el mismo PDF que genera `/sign`**, pero sin firmas, sin guardar
`customer_documents` y sin cerrar la orden. Existe para que el cliente —o el
prospecto, que todavía no es cliente— lea lo que va a firmar.

- **Body (opcional):** `sheet` con los mismos campos que `PUT .../sheet`. Se
  mezcla **en memoria** sobre la hoja guardada, así la vista previa refleja lo
  que el técnico tiene escrito aunque no haya pulsado "Guardar datos técnicos". Nunca se
  persiste. Los campos retirados se ignoran igual que al guardar.
- **Respuesta:** `application/pdf` en línea (`Content-Disposition: inline`).
  El frontend lo pide con `responseType: 'blob'`.
- Respeta el tenant: una orden de otro tenant devuelve `404`.

#### `409` al firmar por segunda vez

`POST /api/installations/{installation}/sign` y `POST /api/customers/{customer}/contract-sign`
devuelven **`409 Conflict`** —con `message` y `existing_document_id`— si ya existe el
documento firmado (la hoja de esa orden, o el contrato de ese cliente). No se acumulan
varios PDF del mismo documento: hay que **eliminar el anterior** y volver a firmar. El
contrato lo comprueba antes de reservar el consecutivo, así que un `409` no gasta número.

---

## 7. Documentos de cliente

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/customers/{customer}/documents` | Lista documentos |
| `POST` | `/api/customers/{customer}/documents` | Sube documento (`cedula`, `instalacion`, `contrato`, `otros`) |
| `DELETE` | `/api/customers/documents/{document}` | Elimina |
| `GET` | `/api/customers/{customer}/equipment` | Pestaña «Equipos» de la ficha (sólo lectura). Permiso `view_clients` ∪ `view_support` ∪ `view_inventory`. Ver abajo |
| `GET` | `/api/customers/{customer}/contract-data` | Datos para render del contrato |
| `POST` | `/api/customers/{customer}/contract-sign` | Firma **presencial** del contrato |
| `GET` | `/api/customers/{customer}/contract-links` | Historial de enlaces de firma remota |
| `POST` | `/api/customers/{customer}/contract-links` | Emite un enlace de firma remota |

**`GET /api/customers/{customer}/equipment`** — `404` si el cliente es de otro tenant.

```json
{
  "devices":   [{ "id": 285, "item": "MIKROTIK LDF 5", "serial": "HJ80A5E3779", "mac": null,
                  "unit_price": 150000, "since": "2026-11-25T22:06:32Z",
                  "origin": { "type": "installation", "id": 72, "label": "Orden #72" } }],
  "materials": [{ "stock_id": 9, "item": "GENÉRICO UTP CAT5E", "unit": "metro", "total": 42.5,
                  "lines": [{ "quantity": 12.5, "date": "…", "origin": { "type": "ticket", "id": 40, "label": "Ticket #40" } }] }],
  "retired":   [{ "id": 12, "item": "MIKROTIK LDF 5", "serial": "VIEJO-1", "mac": null, "date": "…",
                  "status": "retired", "origin": { "type": "ticket", "id": 40, "label": "Ticket #40" } }]
}
```

- `devices`: `inventory_device` con `status = installed` y `customer_id` del cliente. `since`/`origin` salen
  de su último movimiento `instalacion` (se busca por tipo, no por `to_id`: los que vinieron de una
  orden de prospecto lo tienen en null, P-74).
- `materials`: líneas sin serial de sus órdenes (`installation_equipment`) y de sus tickets
  (`ticket_equipment`, `direction = out`, sin revertir), agrupadas por producto.
- `retired`: equipos retirados en sus tickets (`direction = in`, sin revertir); `status` es el estado
  actual del equipo (`retired` = dado de baja).
| `DELETE` | `/api/customers/contract-links/{link}` | Anula un enlace |

Los archivos residen en **S3 privado**. Cada documento expone un atributo `url` que es una
**URL firmada válida 30 minutos** (`Storage::disk('s3')->temporaryUrl`).

### Consecutivo de contratos

`contract-sign` reserva un consecutivo por tenant **antes** de renderizar (el número va
impreso dentro del PDF) y lo devuelve en `document.contract_number`; el archivo se llama
`contrato_{numero}.pdf`. El prefijo sale de `tenant.contract_prefix` (`CTR` si está vacío)
y el formato es `PREFIJO-00001`.

```jsonc
// GET /api/customers/{customer}/contract-data → 200
{
  "customer": { "...": "..." },
  "plan": { "...": "..." },
  "company": { "...": "..." },
  "date": "04/08/2026",
  "next_contract_number": "CTR-00042"  // orientativo: NO reserva el número
}

// POST /api/customers/{customer}/contract-sign → 201
{
  "message": "Contrato CTR-00042 firmado y guardado correctamente.",
  "document": { "type": "contrato", "signed": true, "contract_number": "CTR-00042", "...": "..." }
}
```

`next_contract_number` en `contract-data` es sólo informativo: si otro usuario firma antes,
al contrato le tocará el siguiente. El número real se asigna al firmar, dentro de una
transacción con `lockForUpdate`, y está respaldado por la **UK** `(tenant_id, contract_number)`.

El prefijo se configura con `PUT /api/tenant/config` (`contract_prefix`, `manage_tenant`) y es
**texto libre** (máx. 20 caracteres): `CNO/`, `Contrato N° `, `FIBRA_2026.` son todos válidos.
Lo único que devuelve `422` son los caracteres de control (`\n`, `\t`…), que romperían el PDF.

Dos comportamientos que conviene conocer:

- **El separador `-` se añade sólo si el prefijo termina en letra o dígito.** `CTR` → `CTR-00001`;
  `CNO/` → `CNO/00001`. Quien escribe su propio separador no recibe uno duplicado.
- **El espacio final es significativo** y por eso `contract_prefix` está exceptuado del
  middleware `TrimStrings` (`bootstrap/app.php`): en `Contrato N° ` ese espacio es el separador
  que eligió el ISP.

El nombre del archivo **no** es el número: se deriva de él saneado a ASCII seguro
(`ContractNumberService::fileName()`), porque una `/` en la clave de S3 crearía una carpeta
fantasma. `CNO/00001` se guarda como `contrato_CNO-00001.pdf`.

### Firma remota por enlace

Emitir un enlace **revoca el que estuviera vivo** para ese cliente: dos enlaces válidos a
la vez sólo sirven para que el cliente firme por el que nadie está siguiendo.

```jsonc
// POST /api/customers/{customer}/contract-links → 201
// body: { "channel": "email" | "whatsapp" | "manual", "ttl_hours": 72 }
{
  "message": "Enlace generado y enviado por correo.",
  "url": "https://ispwatch-crm.app/firmar/<token>",   // ÚNICA vez que aparece el token
  "whatsapp_url": "https://wa.me/573001234567?text=...", // null si no hay teléfono
  "mail_sent": true,
  "mail_error": null,
  "link": { "id": 12, "status": "pending", "expires_at": "...", "opened_at": null }
}
```

`url` sólo se devuelve **aquí**: en la base de datos vive el SHA-256 del token, así que ni
el servidor puede reconstruirlo. Por eso **no existe** un endpoint de "reenviar": un
reenvío es siempre un enlace nuevo. `GET .../contract-links` nunca expone el token.

Un fallo de SMTP **no** invalida el enlace ni devuelve `500`: responde `201` con
`mail_sent: false` y `mail_error`, para que el operador copie la URL y la mande por otro
medio. Devuelve `409` si el cliente ya tiene un contrato firmado.

### Rutas públicas de firma (sin autenticación)

`throttle:public-contract` — 20/min y 120/hora por IP. El token del enlace **es** la
autorización: no hay usuario del que derivar el tenant, y el controlador parte siempre del
enlace para saber de qué cliente habla.

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/public/contract/{token}` | Portada: estado del enlace y datos mínimos |
| `POST` | `/api/public/contract/{token}/verify` | Confirma identidad y devuelve el contrato |
| `POST` | `/api/public/contract/{token}/sign` | Firma y genera el PDF |

```jsonc
// GET /api/public/contract/{token} → 200
{
  "status": "pending",            // pending | signed | expired | revoked | locked
  "company_name": "Fibra XYZ",
  "customer_first_name": "Juan",  // sólo el nombre de pila: ver nota
  "requires_verification": true,
  "expires_at": "2026-08-16T15:00:00-05:00"
  // si status = signed, además: contract_number, document_url, signed_at
}

// POST /api/public/contract/{token}/verify  { "document_last4": "7890" } → 200
{ "status": "verified", "customer": {...}, "plan": {...}, "contract_html": "<html>…" }

// POST /api/public/contract/{token}/sign
// { "signature": "data:image/png;base64,…", "document_last4": "7890", "accepted": true } → 201
{ "status": "signed", "contract_number": "CTR-00042", "document_url": "https://…" }
```

Cuatro decisiones que conviene conocer:

- **La portada no filtra datos personales.** Antes de verificar sólo salen el nombre de
  pila y el del ISP — nunca cédula, dirección ni plan. Quien reciba un enlace reenviado
  por error no puede cosechar datos del cliente.
- **`sign` vuelve a exigir `document_last4`.** No confía en que se haya pasado por
  `verify`: un `POST` directo se saltaría el único control de identidad del flujo. Un
  cliente **sin cédula registrada** queda exento (`requires_verification: false`), porque
  si no quedaría encerrado fuera de su propio contrato.
- **`409` ≠ `404`.** `404` es token inexistente; `409` es "el enlace es válido pero ya no
  sirve" (`signed`/`revoked`/`expired`/`locked`), que el front necesita distinguir para
  decir "ya firmaste" en vez de "enlace inválido". Un enlace ya firmado devuelve el PDF en
  vez de un error: es el cliente volviendo a buscar su copia.
- **`contract_html`, no un PDF embebido.** Safari iOS no renderiza un
  `data:application/pdf` dentro de un iframe y el visor de Chrome Android saca al cliente
  de la página. El HTML se muestra en un `<iframe srcdoc>` que lo aísla del CSS de la
  página y le da su propio scroll.

Cinco intentos fallidos de verificación (`ContractSignatureLink::MAX_FAILED_ATTEMPTS`)
queman el enlace de forma permanente, incluso ante los dígitos correctos.

---

## 8. Routers y red

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/routers` | auth | Lista |
| `POST` | `/api/routers` | auth | Crea |
| `GET` | `/api/routers/{id}` | auth | Detalle |
| `PUT` | `/api/routers/{id}` | auth | Actualiza |
| `DELETE` | `/api/routers/{id}` | auth | Elimina — **409 si tiene clientes** (ver abajo) |
| `GET` | `/api/routers/{router}/free-ips` | auth | IPs libres del rango |
| `GET` | `/api/routers/{router}/interfaces` | auth | Interfaces leídas del equipo |
| `GET` | `/api/routers/{router}/traffic` | auth | Historial de tráfico WAN |
| `GET` | `/api/routers/{router}/verify-block-rules` | auth | Verifica reglas de bloqueo |
| `GET` | `/api/routers/{router}/test-ssh-connection` | auth | Prueba SSH al router cliente |
| `GET` | `/api/routers/test-core-connection` | auth | Prueba SSH al CORE |
| `GET` | `/api/routers/{router}/test-queue-sync` | auth | Prueba de sincronía de colas |
| `GET` | `/api/routers/{router}/vpn-script` | `manage_routers` | Genera script L2TP/IPSec |
| `POST` | `/api/routers/{router}/verify-vpn` | `manage_routers` | Verifica el túnel |
| `POST` | `/api/routers/{router}/set-wan-interface` | `manage_routers` | Fija la interfaz WAN |
| `GET`/`POST` | `/api/routers/{router}/test-secret-sync` | `manage_routers` | Prueba de sincronía de secrets |
| `POST` | `/api/routers/{router}/apply-block-rules` | `activate_deactivate_clients` | Instala reglas de bloqueo |

> Nota de seguridad presente en el código: la variante `GET` de `test-secret-sync` exige
> **el mismo permiso** que la `POST`; de lo contrario sería un bypass de autorización por método.

### Transporte del túnel en `GET /api/routers/{router}` y `POST …/verify-vpn` (desde 1.8.0)

`GET /api/routers/{router}` trae, además de la columna `vpn_transport`, el campo
**`vpn_transport_effective`** (`l2tp` | `wireguard`): el túnel por el que ISPWatch gestiona el router
de verdad. Pueden diferir: con `MIKROTIK_WIREGUARD_TRANSPORT` apagado (por defecto) es siempre
`l2tp`. El listado `GET /api/routers` no lo incluye.

`POST /api/routers/{router}/verify-vpn` verifica el transporte **efectivo** y responde:

| Campo | Siempre | Descripción |
|---|---|---|
| `success`, `connected`, `message`, `assigned_ip` | sí | Como antes |
| `transport` | sí | `l2tp` o `wireguard`: qué túnel se verificó |
| `caller_id`, `uptime`, `duplicate_tunnels` | solo L2TP conectado | `duplicate_tunnels` lista solo sesiones **L2TP** desde la misma IP pública |
| `last_handshake` | solo WireGuard | Último saludo del peer en el CORE (`1m20s`), o `null` si nunca saludó |
| `leftover_l2tp` | solo WireGuard | `{address, caller_id}` si el router sigue discando también por L2TP; `null` si no |

En WireGuard la respuesta **no** modifica `router.ip`: la dirección del overlay es fija.

### `vpn_configured` en `GET /api/routers/{router}` (desde 1.11.0)

Booleano: **¿se generó alguna vez el script del túnel para este router?** Es `true` cuando
el router tiene la credencial que deja generar el script del transporte efectivo
(`vpn_username` en L2TP, `wg_public_key` en WireGuard). No dice si el túnel está arriba: eso
lo responde `POST …/verify-vpn`. *Editar router* lo usa para abrir la tarjeta *Conexión con
el central* como configurada y comprobar el túnel al cargar. El listado `GET /api/routers` no
lo incluye.

`GET /api/routers/{router}/vpn-script` no cambia de forma; el `script` que devuelve, sí
(§ 155): deja SSH y API en `puerto_ssh` / `puerto_api` y suma la red del túnel a *Available
From* de los dos servicios cuando estaba restringida.

### `POST`/`PUT /api/routers` — datos del equipo según el método de control

`ip`, `user_rb`, `password_rb` y `firmware_version` dependen del método en que **queda** el
router (tras normalizar los flags de modo):

| Caso | Regla |
|---|---|
| Alta con `radius = true` | Opcionales (`nullable`). Si viene `ip`, tiene que ser una IP válida |
| Alta con cualquier otro modo, o sin modo | Obligatorios, como siempre |
| Edición de un router que queda en RADIUS | Se pueden omitir **y vaciar** (`null` o `""`) |
| Edición que **saca** al router de RADIUS | Obligatorios en ese request los que el router no tenga guardados |
| Cualquier otra edición | `sometimes|required`, como siempre |

`name` y `status` siguen siendo obligatorios en todos los casos (KAN-102).

### `GET /api/routers` — campo calculado

Cada fila incluye `active_customers_count`: clientes con `service_status` en
`activo`/`gratis`/`suspendido` (o `NULL`, filas antiguas) apuntando a ese router. La lista
lo usa para bloquear el botón *Eliminar* antes de gastar el viaje al servidor.

### `DELETE /api/routers/{id}` — borrado protegido

La FK `customer_profile.router_id` es `ON DELETE SET NULL`: borrar el router **no** falla,
deja a los abonados sin router (fuera de facturación, cortes y falla masiva) y sin rastro de
a qué core pertenecían. Por eso el endpoint valida antes de borrar.

| Situación | Respuesta |
|---|---|
| Tiene clientes vivos (`activo`/`gratis`/`suspendido`/`NULL`) | `409` — no hay override posible |
| Solo lo referencian bajas (`retirado`/`cancelado`) | `409` con `requires_force: true`; se borra repitiendo con `?force=1` |
| Sin clientes | `200` |

Cuerpo del `409`:

```json
{
  "message": "No se puede eliminar el router \"CORE_TOCAIMA\": tiene 42 clientes asignados. Reasígnalos a otro router antes de eliminarlo.",
  "active_customers": 42,
  "inactive_customers": 3,
  "requires_force": true
}
```

`requires_force` solo aparece en el segundo caso. `?force=1` **nunca** habilita el borrado
de un router con clientes vivos: ahí el rechazo es incondicional.

### Credenciales del router en las respuestas

Desde KAN-45, **ninguna** respuesta de `/api/routers*` (listado, detalle, alta, edición) ni
de `POST /api/routers/{router}/verify-vpn` incluye `password_rb`, `vpn_password` ni
`wg_private_key`. En su lugar, cada router trae `has_password_rb` (bool). En `PUT`, omitir
`password_rb` conserva la guardada; enviarla la reemplaza.

### `POST /api/routers` — cuerpo (`StoreRouterRequest`)

| Campo | Reglas |
|---|---|
| `name` | **requerido**, máx. 255 |
| `ip` | **requerido**, formato IP |
| `ipv6`, `failover`, `external_id` | máx. 255 |
| `user_rb`, `password_rb` | **requeridos**, máx. 255 |
| `puerto_api`, `puerto_www`, `puerto_ssh` | entero 1–65535 |
| `lan_interface`, `wan_interface` | máx. 255 |
| `vpn_username`, `vpn_password` | máx. 255 |
| `rangos_ip`, `comments` | texto |
| `cut_type_id`, `billing_router_id` | entero |
| `firmware_version` | **requerido**, máx. 100 |
| `status` | **requerido**, máx. 50 (`active`\|`inactive`\|`maintenance`) |
| `coordinates` | libre |
| `agregar_cliente_mkt`, `historial_trafico` | bool |
| `simple_queue`, `control_pcq`, `hotspot`, `pppoe`, `dhcp_leases` | bool — **métodos de control, excluyentes entre sí** |
| `pppoe_limit_mode` | `dynamic` \| `queue` |
| `ip_bindings`, `amarre` | bool — aditivos |
| `falla_general` | bool |

---

## 9. Falla masiva

Registro **append-only** consumido en solo lectura por el sistema externo **Converza**,
que difunde el aviso por WhatsApp a los clientes del core.

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/routers/{router}/outage` | auth | Último evento del router |
| `POST` | `/api/routers/{router}/outage/notify` | `manage_routers` | Registra evento `outage` |
| `POST` | `/api/routers/{router}/outage/resolve` | `manage_routers` | Registra evento `restored` |

Cada acción crea una fila nueva en `router_outage_events` (nunca actualiza). Los índices
`(router_id, id)` y `(tenant_id, id)` soportan el consumo por **cursor de id**.

---

## 10. Sectoriales y planta FTTH

| Método | Ruta | Descripción |
|---|---|---|
| `GET/POST` | `/api/sectorials` | Lista / crea elemento de red |
| `GET/PUT/DELETE` | `/api/sectorials/{id}` | Detalle / actualiza / elimina |
| `GET/POST` | `/api/sectorials/{sectorial}/photos` | Fotos |
| `GET` | `/api/sectorials/{sectorial}/photos/{photo}` | Entrega la foto, autenticada (P-40): `view_sectorials` o `view_support`; sectorial de otro tenant o foto de otro sectorial → 404; en línea solo `image/jpeg/png/gif/webp`, el resto como descarga; `Cache-Control: private, no-store`. Es la `url` que devuelve el listado |
| `DELETE` | `/api/sectorials/{sectorial}/photos/{photo}` | Elimina foto (borra el archivo de `s3` y del disco `public` heredado) |
| `GET/POST` | `/api/sectorials/{sectorial}/notes` | Notas |
| `PUT/DELETE` | `/api/sectorials/{sectorial}/notes/{note}` | Edita / elimina nota |
| `GET` | `/api/sectorials/{sectorial}/history` | Bitácora de cambios |
| `GET` | `/api/sectorials/{sectorial}/tickets` | Tickets asociados al elemento |

**Credencial del elemento.** Desde el 2026-11-07 ninguna respuesta de `/api/sectorials*`
(listado, detalle, alta, edición, ni un elemento cargado como relación de otro recurso)
incluye `pass_rb`. En su lugar cada elemento trae `has_pass_rb` (bool). En `PUT`, omitir
`pass_rb` **o mandarlo vacío** conserva la guardada; un valor no vacío la reemplaza.

`element_type` admite: `sectorial`, `switch`, `nodo`, `olt`, `splitter`, `nap`, `mufa`.
Los cuatro últimos forman el **árbol de fibra** por `parent_id`. Los puertos usados
(`ports_used`) se **calculan** (hijos + clientes), no se almacenan.

---

## 11. Planes de servicio

| Método | Ruta | Descripción |
|---|---|---|
| `GET/POST` | `/api/plans` | Lista / crea |
| `GET/PUT/DELETE` | `/api/plans/{id}` | Detalle / actualiza / elimina |
| `POST` | `/api/plans/{plan}/sync-pppoe-profile` | Sincroniza el `/ppp profile` en el router |
| `POST` | `/api/plans/{plan}/sync-hotspot-profile` | Sincroniza el perfil HotSpot |
| `POST` | `/api/plans/{plan}/sync-pcq-engine` | Sincroniza el motor PCQ |

Las tres cargas reciben `{ "router_id": <id> }`. Si ese router usa **RADIUS (AAA)**, responden
**422** antes de mirar credenciales y sin abrir sesión contra el CORE, porque ISPWatch no escribe
en un router RADIUS (§ 148):

```json
{
  "success": false,
  "code": "router_managed_by_external_aaa",
  "message": "El router PILOTO-AAA usa RADIUS (AAA): ISPWatch no escribe en él, así que los planes no se cargan al equipo. La velocidad del plan la aplica tu servidor RADIUS."
}
```

En un router que **no** es RADIUS y no tiene IP, usuario o contraseña de gestión, el 422 no trae
`code` y el mensaje sigue siendo «El router no tiene credenciales completas: … Genera el script
VPN y conéctalo primero.».

### `POST /api/plans` — cuerpo (`StorePlanRequest`)

| Campo | Reglas |
|---|---|
| `name` | **requerido**, máx. 255 (único por tenant) |
| `speed_down`, `speed_up` | **requeridos** |
| `cost_product` | **requerido**, numérico |
| `type` | **requerido** |
| `type_plan_id` | **requerido**, existe en `type_plans` |
| `tenant_id` | **requerido**, entero |
| `commit` | texto |
| `priority` | entero 1–8 *(Queue)* |
| `burst_download`, `burst_upload` | texto *(Queue/PPPoE)* |
| `pppoe_pool`, `local_address` | texto *(PPPoE)* |
| `shared_users` | entero ≥ 1 *(HotSpot)* |
| `session_timeout`, `idle_timeout` | texto *(HotSpot)* |
| `pcq_rate`, `address_mask` | texto *(PCQ)* |
| `is_courtesy` | bool — el servicio del cliente queda en `gratis` y **nunca se factura** |
| `first_invoice_mode` | `none`\|`prorated`\|`full`. `null` = hereda del router |
| `first_invoice_free_months` | entero 0–24 |

> ⚠️ El plan llamado **"Gratis"** está bloqueado en la interfaz como solo-cortesía.

---

## 12. Facturación

Todo el bloque exige **`view_billing`**; algunos endpoints añaden permisos.

### Facturas

| Método | Ruta | Permiso extra | Descripción |
|---|---|---|---|
| `GET` | `/api/billing/stats?month=YYYY-MM` | — | Panel de Finanzas del mes (ver abajo) |
| `GET` | `/api/billing/invoices` | — | Lista con filtros |
| `GET` | `/api/billing/invoices/{id}` | — | Detalle |
| `POST` | `/api/billing/invoices` | — | Crea factura manual |
| `PUT` | `/api/billing/invoices/{id}` | — | Actualiza. **Ya no acepta `cancelled`**: anular tiene endpoint propio |
| `POST` | `/api/billing/invoices/{id}/mark-unpaid` | — | Revierte pagos y restaura el saldo |
| `POST` | `/api/billing/invoices/{id}/void` | **`invoice_void`** | **Anula** la factura conservándolo todo |
| `DELETE` | `/api/billing/invoices/{id}` | **`delete_invoice`** | Borra **sólo un borrador sin número y sin ticket**; cualquier otra da 422 |
| `POST` | `/api/billing/invoices/{id}/items` | — | Añade ítem |
| `GET` | `/api/billing/invoices/{id}/pdf` | — | Descarga el PDF |
| `GET` | `/api/billing/invoices/export` | — | **CSV** de todas las facturas del filtro |

**`GET /api/billing/stats`** — Panel de Finanzas. Acepta `month` en formato `YYYY-MM`
(sin él, el mes en curso). **No acepta `tenant`**: el tenant sale del usuario autenticado.

```json
{
  "period":  { "month": "2026-08", "label": "Agosto 2026", "start": "2026-08-01",
               "end": "2026-08-31", "is_current_month": true },
  "summary": {
    "total_invoiced":  4200000,   // facturado EN el mes, sin anuladas
    "total_paid":      3100000,   // recaudado EN el mes (pagos no anulados)
    "total_expenses":   850000,   // gastos activos del mes · null sin view_expenses
    "balance":         2250000,   // CAJA: recaudado − gastos · null sin view_expenses
    "total_pending":  10094749,   // cartera ACUMULADA, no del mes
    "collection_rate":     73.8,
    "can_view_expenses":  true
  },
  "recent_invoices": [], "recent_payments": [], "currency": "$"
}
```

Tres decisiones que conviene no revertir sin pensarlo:

1. **`total_pending` es acumulado a propósito.** Facturado, recaudado y gastos son *flujo* y
   sólo significan algo dentro de un periodo; la cartera es un *saldo*. Recortarla al mes
   escondería la mora vieja, que es justo la que hay que cobrar.
2. **`balance` es caja, no causación**: `total_paid − total_expenses`, no
   `total_invoiced − total_expenses`. Una factura emitida y no pagada no cubre la nómina.
3. **`collection_rate` se mide contra las facturas del propio mes**, vía `payment_allocations`,
   no como `total_paid / total_invoiced`. Cobrar mora vieja infla el recaudado del mes con dinero
   que pertenece a facturas anteriores y daría tasas por encima del 100% sin significado.

`total_expenses` y `balance` llegan en **`null`** —no en `0`— cuando el usuario no tiene
`view_expenses`, para que el panel oculte esas tarjetas en vez de mostrar un balance falso.

### Anular una factura (2026-09-19)

Una factura emitida **no se borra: se anula**. Anular conserva el número consecutivo, los
importes, el titular congelado, los ítems, las fechas y el vínculo con el ticket; lo único que
cambia es que deja de cobrarse.

**`POST /api/billing/invoices/{id}/void`** · permiso **`invoice_void`**

| Campo | Regla |
|---|---|
| `reason` | **obligatorio**, 10–500 caracteres. Queda en `audit_logs` con el actor |

```json
{
  "message": "Factura 00000016 anulada. Se conserva el número, los importes y el histórico. 🧾",
  "invoice": { "id": 16, "number": "00000016", "status": "void", "balance_due": "0.00",
               "total": "50000.00", "ticket_id": 25,
               "voided_at": "2026-09-19T14:02:11.000000Z", "void_reason": "Cobro duplicado.",
               "voider": { "id": 7, "user_name": "Ana", "user_lastname": "Ríos" } },
  "previous_status": "issued",
  "correlation_id": "0a9c…"
}
```

**422 · `invoice_already_void`** si ya estaba en `void` o `cancelled`.

**Qué deja de responder una factura anulada.** Es de **sólo lectura**:
`PUT /billing/invoices/{id}`, `POST .../items` y `POST .../mark-unpaid` devuelven **422** con
`error: invoice_is_void`.

**Qué pasa con el dinero.** Lo ya aplicado vuelve como **saldo a favor** del cliente y **el pago
se conserva** — el recaudo ocurrió. Es la diferencia con `mark-unpaid`, que borra el pago si
sólo financiaba esa factura.

**Anular no deja lápida de regeneración.** Una mensual anulada sigue ocupando su periodo, así
que la facturación automática no la vuelve a crear. Borrarla sí la necesitaba.

### El borrado de facturas quedó acotado

**`DELETE /api/billing/invoices/{id}`** responde **422** con `error: invoice_deletion_blocked`
salvo que la factura sea un **borrador sin número y sin ticket**. En la práctica ninguna lo es:
las siete rutas de creación asignan número y dejan la factura en `issued`.

No es un 403 —quien lo intenta **tiene** `delete_invoice`—, es que la operación no procede. El
mensaje nombra el motivo y dirige a la anulación. Se comprueba en el servidor, no sólo
ocultando el botón.

**`PUT /api/billing/invoices/{id}` ya no acepta `status: cancelled`.** Anular era un caso
particular de «editar el estado» detrás de `view_billing`, un permiso de **lectura**: bastaba
para sacar una factura de las cuentas sin motivo, sin confirmación y sin auditoría. Los estados
que acepta ahora son `issued`, `paid`, `partial` y `overdue` — `pending`, que la pantalla de
edición ofrecía, nunca fue válido y PostgreSQL lo rechazaba con un 23514.

**`GET /api/billing/invoices`** — listado paginado (20 por página por defecto,
orden `issue_date` descendente con desempate por `id`). Todos los parámetros son
opcionales y se combinan con `AND`:

| Parámetro | Reglas | Filtra |
|---|---|---|
| `search` | texto | Búsqueda general: número **o** cliente |
| `number` | texto | Número de factura (coincidencia parcial) |
| `customer` | texto | Nombre, apellido, **nombre completo**, cédula, usuario o correo |
| `customer_id` | entero | Un cliente exacto |
| `status` | texto | Estado exacto (`issued`, `pending`, `partial`, `paid`, `overdue`, `cancelled`, `void`) |
| `invoice_type` | texto | Slug del catálogo de tipos, incluidos los inactivos |
| `period` | `YYYY-MM` | Mes de `period_start` |
| `due_from`, `due_to` | fecha | Rango de `due_date`, inclusive |
| `total_min`, `total_max` | numérico | Rango de `total`, inclusive |
| `balance_min`, `balance_max` | numérico | Rango de `balance_due`, inclusive |
| `sort_by` | `issue_date`\|`due_date`\|`number`\|`total`\|`balance_due`\|`status`\|`invoice_type` | Columna de orden |
| `sort_dir` | `asc`\|`desc` | Sentido (por defecto `desc`) |
| `per_page` | entero 1–200 | Tamaño de página |
| `page` | entero | Página |

Las búsquedas de texto son insensibles a mayúsculas en PostgreSQL y en SQLite
(macros `whereLike`/`orWhereLike`, ver `SearchMacrosServiceProvider`).

> `sort_by` es lista blanca en la validación: entra directo en el `ORDER BY`, así
> que cualquier otro valor devuelve **422**, no una consulta con SQL ajeno.

> La vista de Facturación acepta `invoice_type`, `status`, `search` y `period`
> **también por la URL del frontend** (`/billing/invoices?invoice_type=…`). Es lo
> que usa "Ver cargos generados" en Servicios Adicionales para servir de historial
> sin mantener un listado paralelo. Al llegar con un filtro por URL sin `period`
> explícito, el mes se limpia: si no, el mes actual escondería los cargos
> anteriores y la pantalla parecería vacía.

Además del paginador, la respuesta trae una clave **`summary`** con los agregados
del **filtro completo** (no de la página):

```json
"summary": { "total": 250000, "balance_due": 50000, "count": 25 }
```

> **Las facturas `void` y `cancelled` quedan fuera de `summary`** aunque sí
> aparezcan en `data`: una factura anulada no es dinero facturado. Misma regla que
> los gastos anulados. `balance_due` es lo que falta por cobrar de las facturas
> que cumplen el filtro.

> El **tenant sale siempre del usuario autenticado**. `tenant`/`tenant_id` por
> query param se ignora.

> ⚠️ **`customer` puede venir `null`** en una factura o un pago, desde P-43 (2026-09-09):
> el histórico contable sobrevive al borrado de su titular. Cada fila trae
> **`customer_name`** y **`customer_document`**, congelados al emitirse, para poder
> mostrarla igualmente. Un consumidor que haga `invoice.customer.user_name` sin
> comprobar el nulo se rompe con esas filas.
>
> El filtro `customer` busca sobre el cliente vivo, así que **no encuentra** las
> facturas de clientes dados de baja; `customer_id` tampoco. Se llega a ellas por
> período, número o rango de fechas.

### Exportación a CSV

| Ruta | Permiso | Contenido |
|---|---|---|
| `GET /api/billing/invoices/export` | `view_billing` | Número, cliente, correo, tipo, estado, emisión, vencimiento, período, total, saldo. La columna **cliente** cae al titular congelado si el cliente ya no existe; **correo** queda vacío (no se guarda en el snapshot) |
| `GET /api/billing/payments/export` | `view_billing` | Fecha, cliente, monto, método, referencia, registrado por, facturas afectadas |
| `GET /api/expenses/export` | `view_expenses` | Fecha, categoría, descripción, a nombre de, monto, estado, observaciones |

Los tres aceptan **exactamente los mismos filtros que su listado** (comparten el
constructor de consulta, no una copia) e **ignoran la paginación**: el archivo
cubre todo el filtro, no la página visible. La respuesta es un
`StreamedResponse` — se escribe fila a fila y la consulta se recorre en lotes de
500, así que un filtro grande no carga el conjunto entero en memoria.

**Formato**, pensado para Excel con configuración regional en español:
separador `;`, BOM UTF-8 e importes con coma decimal (`50000,00`). Ver la
trampa 28 en `MANUAL_DESARROLLADOR.md` antes de cambiar cualquiera de los tres.

> El CSV de gastos **sí incluye los anulados**, con su estado en una columna: el
> archivo es el registro completo de lo que pasó, y esconderlos ocultaría
> justamente las correcciones. Para exportar sólo los vigentes se filtra por
> estado antes de exportar.

**`POST /api/billing/invoices`**

| Campo | Reglas |
|---|---|
| `customer_id` | **requerido**, y debe ser un cliente **del tenant de la sesión** (si no, 422) |
| `tenant_id` | **requerido** |
| `issue_date`, `due_date`, `period_start`, `period_end` | **requeridos**, fecha |
| `total` | numérico ≥ 0 |
| `notes` | texto |
| `invoice_type` | opcional, slug **activo** del catálogo del tenant (`GET /api/billing/invoice-types`). Por defecto `monthly` |
| `description` | opcional, máx. 255. Concepto de la línea de detalle; por defecto, el nombre del tipo (y el mes, si es mensual) |

El servidor fija `status = issued`, `subtotal = total = balance_due`, `currency = COP` y
genera `number` con `BillingService::generateInvoiceNumber()` (seguro ante concurrencia).

Además, **en la misma transacción**:

1. Crea **un `invoice_item`** con el concepto y el importe, salvo que `total` sea 0.
   Antes no lo hacía y el PDF salía con la tabla de detalle vacía y un total suelto al pie.
2. Aplica el **saldo a favor** del cliente (`applyCreditToManualInvoice`), igual que la
   generación automática. La respuesta puede por tanto llegar con `balance_due < total` y
   `status` en `partial` o `paid`.

> Esto último importa al reemplazar una factura: borrar una factura pagada devuelve el dinero
> como saldo a favor, y hasta ahora la factura de reemplazo nacía debiendo el total **con el
> saldo del cliente intacto al lado** — el cliente aparecía debiendo lo que ya había pagado.

Lo que el alta manual **sigue sin hacer** (y la automática sí): arrastre de abonos parciales,
servicios adicionales recurrentes y aviso al cliente.
**Responde `201`** con la factura.

> `invoice_type` se valida contra el catálogo: un slug inexistente, inactivo o de
> **otro tenant** devuelve `422` con el error en `errors.invoice_type`.

**`PUT /api/billing/invoices/{id}`** — campos `sometimes`: `status`
(`issued`\|`pending`\|`paid`\|`overdue`\|`cancelled`), `issue_date`, `due_date`,
`period_start`, `period_end`, `total`, `balance_due`, `notes`.

**`POST /api/billing/invoices/{id}/items`** — `description` y `amount` requeridos;
`type` (por defecto `adjustment`), `quantity`, `unit_price` opcionales. Recalcula los
totales de la factura.

> **`DELETE` deja una lápida.** Borrar una factura escribe una fila `suppressed` en
> `billing_action_logs` para ese par (cliente, periodo). La generación mensual
> **nunca la regenerará**; el mes siguiente se factura con normalidad.

### Pagos

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/billing/payments` | Lista de pagos |
| `POST` | `/api/billing/payments` | Registra un pago. Contesta en menos de 25 s aunque el router no responda |
| `GET` | `/api/billing/payments/{id}/reconnection` | ¿Cómo va la reconexión que disparó este pago? Sólo lectura |
| `PUT` | `/api/billing/payments/{id}` | Actualiza |
| `DELETE` | `/api/billing/payments/{id}` | Elimina (revierte asignaciones) |
| `GET` | `/api/billing/customers/{customerId}/balance` | Saldo del cliente |
| `PATCH` | `/api/billing/customers/{customerId}/credit` | Ajusta el saldo a favor |

**`GET /api/billing/payments`** — listado paginado (por defecto 15 por página,
orden `payment_date` descendente). Todos los parámetros son opcionales y se
combinan con `AND`:

| Parámetro | Reglas | Filtra |
|---|---|---|
| `search` | texto | Búsqueda general: referencia **o** cliente |
| `customer` | texto | Nombre, apellido, **nombre completo**, cédula, usuario o correo |
| `customer_id` | entero | Un cliente exacto |
| `reference` | texto | Referencia (coincidencia parcial) |
| `payment_method_id` | entero | Forma de pago del catálogo. **Es el filtro que usa la pantalla** (KAN-109): incluye los pagos registrados antes de renombrarla. Un id de otro tenant no devuelve nada |
| `method` | texto | Texto exacto con que se registró el pago. Se conserva por compatibilidad; tras un renombrado deja fuera los pagos con el nombre anterior |
| `registered_by` | texto | Quién lo registró. `sistema` \| `system` \| `automatico` = pagos sin `created_by` |
| `invoice` | texto | Número de alguna factura cubierta por el recaudo (`allocations.invoice.number`) |
| `date_from`, `date_to` | fecha | Rango de `payment_date`, inclusive |
| `amount_min`, `amount_max` | numérico | Rango de `amount`, inclusive |
| `sort_by` | `payment_date`\|`amount`\|`method`\|`reference`\|`created_at` | Columna de orden |
| `sort_dir` | `asc`\|`desc` | Sentido (por defecto `desc`) |
| `per_page` | entero 1–200 | Tamaño de página |
| `page` | entero | Página |

Las búsquedas de texto son insensibles a mayúsculas en PostgreSQL y en SQLite
(macros `whereLike`/`orWhereLike`, ver `SearchMacrosServiceProvider`).

Además del paginador, la respuesta trae una clave **`summary`** con los agregados
del **filtro completo** (no de la página):

```json
"summary": { "total": 25000, "count": 25 }
```

> A diferencia de facturas y gastos, aquí **no se excluye ningún estado**: un
> recaudo no se anula, se elimina — y al eliminarlo se revierten sus asignaciones.
> Lo que está en la tabla es dinero recibido.

> El **tenant sale siempre del usuario autenticado**. `tenant`/`tenant_id` por
> query param se ignora: antes permitía leer los recaudos de otro tenant.

**`POST /api/billing/payments`**

| Campo | Reglas |
|---|---|
| `customer_id` | **requerido**, existe en `users` |
| `amount` | **requerido**, numérico ≥ 0.01 |
| `payment_date` | **requerido**, fecha |
| `payment_method_id` | entero, debe ser una forma de pago **del tenant de la sesión** (si no, 422) |
| `method` | texto ≤ 255. **Requerido sólo si no viene `payment_method_id`** |
| `reference`, `notes` | opcionales |
| `client_request_id` | opcional, texto ≤ 64. Clave de idempotencia del formulario (KAN-128). Ver abajo |
| `confirm_duplicate` | opcional, booleano. Registra aunque haya un posible duplicado (KAN-128). Ver abajo |

`created_by` se sella desde la sesión, **nunca** desde el cuerpo.

**`tenant_id` también se sella desde la sesión (KAN-110, 2026-09-29).** Si el cuerpo trae un
`tenant_id`, se **ignora**: el pago se crea siempre en el operador de quien lo registra. No se
rechaza la petición, porque la pantalla de registro envía ese campo de forma legítima —lo toma
de la propia sesión, así que siempre coincide— y un 422 rompería el contrato. Cuando el valor
recibido difiere del de la sesión se escribe una advertencia en el log con la ruta, el usuario
y la IP.

Antes de este cambio el `tenant_id` del cuerpo llegaba tal cual hasta `Payment::create()`, y
combinado con un `customer_id` sin acotar permitía **registrar un pago entero en otro
operador**. El mensaje de rechazo del cliente ajeno es «El cliente no pertenece a este
operador.» en `errors.customer_id`.

**Forma de pago (KAN-109, 2026-09-26).** Con `payment_method_id`, el servidor guarda el id y
copia en `method` el nombre vigente del catálogo como constancia. Con sólo `method` (clientes
anteriores), el pago se enlaza si el texto coincide con **una única** forma de pago del tenant
(ignorando mayúsculas y espacios en los extremos); si no, se guarda el texto sin enlace, como
antes. `cash` no se traduce a «Efectivo»: se guarda tal cual. La respuesta incluye
`payment_method_id`.

**Idempotencia y aviso de pago repetido (KAN-128, 2026-11-30).** Registrar un pago sobre un
cliente cortado reconecta el router dentro de la misma petición. Si el equipo tarda, el gateway
puede devolver 504 **aunque el pago ya se guardó**. Este contrato evita que ese reintento cuente
el dinero dos veces.

El servidor evalúa en este orden:

1. **Repetición.** Si `client_request_id` ya existe en el tenant de la sesión (nunca en otro),
   responde **200** con ese pago y **no crea fila ni vuelve a reconectar**. Si la clave llega
   con otros datos (cliente, monto, fecha, referencia normalizada o forma de pago), no es una
   repetición: **422** `request_key_mismatch`.
2. **Posible duplicado.** Si no hay `confirm_duplicate: true` y existe un pago `completed` del
   mismo tenant, cliente, monto y `payment_date` que, además, tiene la **misma referencia no
   vacía** (sin espacios en los extremos y sin distinguir mayúsculas) o en el que **ninguno de
   los dos tiene referencia** y el anterior se creó hace menos de
   `BillingService::DUPLICATE_WINDOW_MINUTES` (10 min), responde **409** `possible_duplicate`.
   El pago con la misma clave no cuenta: un reintento nunca recibe un 409 sobre sí mismo.
3. **Escritura.** Si otra petición con la misma clave ganó la carrera entre 1 y 3, el índice
   único `payments_client_request_unique` rechaza ésta: se revierte entera y responde 200 con
   el pago ganador.

| Respuesta | Cuándo | Cuerpo |
|---|---|---|
| **201** | Pago nuevo | La forma de siempre (pago + `allocations`, `creator`, `reactivation`, `correlation_id`) **más** `replayed: false` y `client_request_id` |
| **200** | Misma clave, mismos datos | La misma forma, con el pago **existente**, `replayed: true` y `message`. `reactivation` es una **lectura** de cómo quedó la reconexión del pago original, sin red ni SSH (ver abajo), con `original_correlation_id`. `correlation_id` es el de **esta** petición |
| **409** | Posible duplicado | `{ code: "possible_duplicate", message, existing: { id, amount, payment_date, reference, created_at, creator: {id, name, user_name, user_lastname} \| null }, window_minutes, correlation_id }`. No crea nada |
| **422** | Clave reusada con otros datos | `{ code: "request_key_mismatch", message, existing: { id, amount, payment_date, reference }, correlation_id }`. Nunca devuelve el pago viejo como si fuera éste |

`reactivation` en el 200 tiene la misma forma que en el 201. Se arma así:
- Con la entrada `payment.reconnection` de **ese** pago en `audit_logs`: su `outcome`, y
  `original_correlation_id` = el `correlation_id` de la petición original.
- Si esa reconexión quedó pendiente, manda lo que pasó después: si un reintento ya la
  resolvió (`SuspensionActionLog::pendingReconnectionFor()` ya no la devuelve), el desenlace
  es `ya_reactivado`. Si lo que había quedado era `pendiente_en_curso`, es
  `reactivado_automaticamente`: se reconectó por este pago, no antes.
- Sin entrada de bitácora y con una reconexión corriendo (fila `UNSUSPEND` abierta o candado
  tomado): `pendiente_en_curso`.
- Sin entrada de bitácora y con el cliente todavía cortado (le quedan facturas vencidas o la
  reconexión original sigue corriendo), `was_suspended: true`, `pending: false` y un mensaje
  que lo dice, sin inventar un desenlace.
- `can_retry` sigue la misma regla que en el 201: `pending` **y** `execute_mass_actions`.

Con **`confirm_duplicate: true`** el pago se registra y, **en la misma transacción**, queda
en `audit_logs` la acción `payment.duplicate_confirmed`, con `user_id` (el autor) y
`new_values = { previous_payment_id, customer_id, amount, payment_date, reference,
correlation_id, client_request_id }`. Sin duplicado real, el flag no escribe nada. La entrada no
se puede fabricar desde el cuerpo: el pago anterior lo determina el servidor.

> **El aviso de duplicado NO es atómico, y es deliberado.** Dos pagos idénticos con **claves
> distintas** enviados al mismo tiempo pueden pasar los dos la consulta y entrar los dos. Es un
> aviso para el cajero, no una restricción del modelo: dos pagos iguales pueden ser legítimos
> (dos recibos del mismo valor el mismo día). La garantía dura contra el reenvío la da la
> **clave**, respaldada por el índice único. Si algún día se quisiera una restricción, tendría
> que ser un bloqueo por cliente durante el registro, no esta consulta.

Sin `client_request_id` (clientes anteriores de la API) el pago se registra como antes. Sólo
aplica el aviso de duplicado; no hay protección contra el reenvío.

**`PUT /api/billing/payments/{id}`** — `amount`, `payment_date`, `reference`, `notes`,
`payment_method_id` y `method`, todos opcionales. La forma de pago **sólo cambia si se pide
otra**: `payment_method_id` nulo/vacío, `method` vacío, el mismo id que ya tiene o el mismo
texto que ya tiene no modifican nada — ni siquiera reescriben el nombre de un pago cuya forma
de pago se renombró. Un id de otro tenant responde **422**. La respuesta incluye
`allocations` y `payment_method` (`id`, `name`, `is_active`, o `null` si el pago no está
enlazado).

**Efectos secundarios importantes:**
1. El pago se **asigna automáticamente** a las facturas pendientes (más antigua primero).
2. El excedente pasa a `customer_profile.credit_balance`.
3. **Un abono parcial cierra la factura**: si el pago no alcanza a cubrirla, la factura
   queda en `paid` con `balance_due = 0` y el faltante se registra en
   `invoice_carryovers` (`status = pending`) para cobrarse en la **siguiente factura
   mensual**. Ver "Arrastre de saldo" más abajo.
4. Si el cliente queda al día, `BillingService::reactivateIfCleared()` **intenta reconectarlo
   en el router**. Se levanta cualquier corte vigente (de facturación o manual); las bajas
   definitivas (`retirado`, `cancelado`) **no** se tocan. Como el punto 3 deja la factura sin
   saldo vencido, **un abono parcial también dispara la reconexión**.

> **Pago confirmado ≠ reconexión confirmada.** El pago es una operación financiera y se aplica
> siempre; la reconexión depende de un equipo que puede no existir, no estar asignado, no tener
> credenciales o no responder. **Un fallo de router NUNCA revierte el pago ni cambia el código
> de respuesta**: sigue siendo `201` y el problema viaja dentro del cuerpo. Devolver `500`
> haría creer al cajero que el pago no entró.

**201** con el pago, sus `allocations`, un `correlation_id` y la clave suelta **`reactivation`**:

```json
{
  "id": 1911, "amount": "60000.00", "allocations": [ ... ],
  "correlation_id": "4bcb0818-7db6-4bc7-9719-39460507c284",
  "reactivation": {
    "was_suspended": true,     // estaba cortado al llegar el pago
    "reactivated":   true,     // se levantó el corte EN LA BD
    "router_ok":     false,    // el EQUIPO no confirmó la reconexión
    "outcome":       "pendiente_router_no_asignado",
    "label":         "Sin router asignado",
    "pending":       true,     // ← la señal que decide si se alerta
    "message":       "El pago quedó registrado, pero la reactivación automática NO se pudo ejecutar: el cliente no tiene un router asignado en su ficha de servicio.",
    "action":        "Asigna un router al cliente en su ficha de servicio y luego reintenta la reconexión, o reconéctalo manualmente en el equipo.",
    "in_progress":   false,    // pendiente, pero se completa sola (KAN-128, parte B)
    "log_id":        4412,     // fila de suspension_action_logs; null si no hay nada pendiente
    "next_check_at": null,     // ISO: cuándo se reintenta. Sólo con in_progress
    "can_retry":     false     // ¿este usuario puede reintentar? (execute_mass_actions)
  }
}
```

`reactivation` **no es una columna**: la calcula el servicio y el controlador la agrega al
JSON (`Payment::$reactivation` es una propiedad PHP declarada, no un atributo Eloquent —
si entrara al array de atributos, el primer `save()` posterior intentaría escribirla).

**`outcome` es el campo autoritativo.** Vocabulario cerrado
(`App\Support\ReconnectionOutcome`); no leas el `message`, que es texto de cara al operador y
puede reescribirse:

| `outcome` | `pending` | Significado |
|---|---|---|
| `reactivado_automaticamente` | `false` | El equipo confirmó. **Único caso que puede pintarse como éxito.** |
| `ya_reactivado` | `false` | Ya estaba reconectado; no se tocó el equipo (idempotencia) |
| `no_aplica` | `false` | No estaba cortado, o sigue debiendo (`message` dice cuántas vencidas) |
| `pendiente_router_no_asignado` | `true` | El cliente no tiene router en su ficha |
| `pendiente_sin_router_configurado` | `true` | La ficha apunta a un equipo que no existe en esta sede |
| `pendiente_router_no_disponible` | `true` | Router `inactive`/`maintenance`, con `falla_general`, o sin dirección a la que discar |
| `pendiente_configuracion_incompleta` | `true` | Faltan credenciales del equipo o IP del cliente |
| `pendiente_error_mikrotik` | `true` | Se intentó y falló la comunicación |
| `pendiente_en_curso` | `true` | El router no contestó en 18 s, o ya hay otra reconexión de este cliente corriendo. Único con `in_progress: true`: **no pide hacer nada**, la termina `billing:reconcile-reconnections` |

Ojo con los dos booleanos heredados, que responden preguntas distintas: `reactivated` es
«se levantó el corte en la BD» y `router_ok` es «el equipo confirmó». **Pueden diverger**, y
cuando divergen el cliente pagó y sigue sin servicio. `router_ok` equivale a
`outcome === "reactivado_automaticamente"`.

La respuesta **nunca** incluye IP, usuario, contraseña ni el error crudo del MikroTik; el
detalle técnico se queda en el log del servidor.

**500** con `{"message":"No se pudo registrar el pago: ...", "correlation_id": "..."}` ante
fallo del servicio (el pago no se registró).

**`GET /api/billing/payments/{id}/reconnection`** — permiso `view_billing`, el mismo grupo que
registrar el pago (KAN-128, parte B)

Cómo va **ahora** la reconexión de ese pago, para preguntar sin recargar la página. La misma
forma que `reactivation`, con `original_correlation_id` y `can_retry`. Sólo lee la base: sin
red, sin SSH y sin escrituras, así que se puede consultar cada pocos segundos. Si quedó
`pendiente_en_curso` y el equipo ya confirmó, devuelve `reactivado_automaticamente`.
**404** si el pago es de otro tenant.

**`POST /api/billing/customers/{customerId}/retry-reconnection`** — permiso
**`execute_mass_actions`**

Reintenta la reconexión de UN cliente. Existe aparte del reintento por log
(`/billing/suspension-logs/{id}/retry`) porque el caso «sin router asignado» no tiene fila con
equipo que reintentar: el operador arregla la ficha y reintenta **por cliente**.

`register_payments` no alcanza: cobrar y escribir en un RouterBoard son atribuciones distintas.
El cliente se resuelve dentro del tenant de la sesión; uno de otra sede responde `404`.

**200**

```json
{
  "outcome": "reactivado_automaticamente",
  "label":   "Reactivado automáticamente",
  "pending": false,
  "message": "El cliente estaba suspendido y el servicio quedó reactivado automáticamente.",
  "action":  "",
  "reconnected": true,
  "correlation_id": "25766d17-5b89-4a35-a13a-cc3d10bbe2fa"
}
```

**409** `{"message":"Ya hay una reconexión en curso para este cliente. Espera a que termine."}`
— candado por cliente: lo tienen el pago, el reconciliador, Acciones masivas o la ficha, y hasta
60 s después de un intento cortado por tiempo. **403** sin permiso. **404** fuera del tenant.

**`GET /api/billing/customers/{customerId}/balance`**

```json
{
  "balance": 50000,            // suma de balance_due de sus facturas
  "credit_balance": 0,         // saldo A FAVOR del cliente (pagos de más)
  "net_balance": 50000,        // lo que debe hoy = balance − crédito
  "carryover_balance": 20000,  // deuda arrastrada: se cobra en la PRÓXIMA factura
  "suspension": {
    "is_suspended":   true,        // está cortado (BD o router)
    "service_status": "suspendido",
    "since":          "2026-07-22 21:03:25",  // null si no hay log de corte
    "source":         "db",        // "db" | "router": qué señal lo delató
    "reconnection":   null         // reconexión pendiente; null = nada abierto
  }
}
```

**`suspension.reconnection`** sostiene la alerta persistente de la ficha del cliente: el aviso
del momento del cobro se lo lleva el cajero al cerrar la pantalla, pero el cliente sigue sin
servicio. Es `null` mientras no haya nada pendiente — el caso normal, que debe dejar la pantalla
limpia. Cuando lo hay:

```json
"reconnection": {
  "outcome":  "pendiente_router_no_asignado",
  "label":    "Sin router asignado",
  "pending":  true,
  "message":  "El pago quedó registrado, pero la reactivación automática NO se pudo ejecutar: ...",
  "action":   "Asigna un router al cliente en su ficha de servicio y luego reintenta ...",
  "log_id":   4412,
  "since":    "2026-09-22 23:19:14",
  "attempts": 1
}
```

Es **independiente de `is_suspended`**: un cliente puede figurar ACTIVO en el sistema y tener la
reconexión pendiente en el equipo — de hecho es exactamente el caso que hay que ver. Se apaga
solo cuando el problema se resuelve. Sin IP, credenciales ni el error crudo del equipo.

`carryover_balance` **no** se suma a `net_balance`: hoy el cliente no lo debe y no
cuenta para la mora ni para el corte. Es informativo para el cajero.

`suspension` lo produce `BillingService::suspensionStatusFor()` con **las mismas dos
señales** que usa `reactivateIfCleared()`, para que el aviso previo y la acción posterior no
se contradigan: si aquí dice `is_suspended`, al registrar el pago se reconecta.

### Arrastre de saldo por abono parcial

Regla de operación: *el cliente abona menos del total → la factura queda pagada y el
faltante se suma a la próxima factura*.

| Momento | Qué pasa |
|---|---|
| Se registra el abono | La factura pasa a `paid`, `carried_out = faltante`, y nace una fila `pending` en `invoice_carryovers` |
| Corre la facturación mensual | La factura nueva suma un ítem `carryover` con todo lo pendiente, `carried_in = total arrastrado`, y las filas pasan a `applied` |
| Se borra / edita el pago, o `mark-unpaid` | Los arrastres **`pending`** vuelven a la factura original y se borran. Los **`applied`** se quedan donde están: ya los cobra otra factura |
| Se borra la factura que cobraba el arrastre | Las filas vuelven a `pending` para que la deuda no se pierda |

Excepciones: los **cargos adicionales** y las **facturas manuales** no absorben
arrastres, y un **mes de cortesía** (factura en cero) tampoco — el saldo espera a la
siguiente factura cobrable.

**Cuotas de instalación** (2026-10-11). Las filas con `installment_number` son cuotas de
un acuerdo de pago, no faltantes: la mensual absorbe **una por acuerdo** (la de número más
bajo), cada una en su propio ítem `installment` («Cuota 2 de 3 · instalación (factura
#…)»). El detalle de factura las trae en `carryovers_out` con `installment_number` e
`installment_count`.

`GET /api/billing/customers/{customerId}/balance` separa las dos cosas:

| Campo | Qué es |
|---|---|
| `carryover_balance` | Faltantes de abonos parciales pendientes: se suman **enteros** a la próxima factura |
| `installments_balance` | Cuotas de instalación que esperan la mensualidad |
| `installments_pending` | Cuántas son (se cobra una por mensualidad) |

Hasta el 2026-10-11 `carryover_balance` sumaba cualquier arrastre pendiente; las cuotas
ya no entran ahí.

### Operaciones del ciclo

| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/api/billing/run-monthly` | Dispara la generación mensual manualmente. Responde `{ message, errors }`: `errors` es el **número** de clientes o routers que fallaron (el detalle no se devuelve porque la corrida recorre todos los tenants; está en el log y en `billing_action_logs`) |
| `POST` | `/api/billing/run-overdue` | Procesa morosos |
| `POST` | `/api/billing/run-auto-cut` | Dispara el corte automático |
| `GET` | `/api/billing/configs` | Configuraciones de facturación **del tenant de la sesión** (KAN-121) |
| `PUT` | `/api/billing/configs/{id}` | Actualiza una configuración del propio tenant; si es de otro, responde 404 |

> **Aislamiento (KAN-121).** `Billing` no tiene scope global. El controlador acepta dos casos: `tenant_id` igual al de la sesión, o `tenant_id` NULL en filas antiguas ligadas a un router del propio tenant. Antes de este cambio, el listado devolvía las configuraciones de todos los ISP y el `PUT` permitía modificar la de otro.
| `POST` | `/api/billing/additional-charges` | Cargo adicional sin ticket |

**`PUT /api/billing/configs/{id}`** — todos los campos son opcionales; sólo se actualiza lo
que llega. Además de los días/horas del ciclo acepta `overdue_invoices` (≥1, umbral de corte)
y `stop_invoicing_extra` (0–60, margen del **tope de facturación**; `null` = sin tope, se
factura indefinidamente).

**`POST /api/billing/additional-charges`** — `customer_id` e `items[]`
(`description`, `quantity`, `unit_price`; opcionales `unit`, `type`) requeridos;
`due_date`, `notes` e `invoice_type` opcionales. `invoice_type` acepta cualquier slug
activo del catálogo (`equipos`, `tv`…); por defecto `additional`.

### Recordatorios y formas de pago

| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/api/billing/invoices/{id}/send-reminder` | Recordatorio individual |
| `POST` | `/api/billing/invoices/bulk-reminders` | Recordatorios masivos |
| `GET` | `/api/billing/whatsapp-status` | Estado de la integración WhatsApp |
| `GET/POST` | `/api/billing/payment-methods` | Lista / crea forma de pago |
| `PUT/DELETE` | `/api/billing/payment-methods/{id}` | Actualiza / elimina |

> **Renombrar ya no afecta a los pagos** (KAN-109): se referencian por id. Borrar una forma de
> pago deja sus pagos sin enlace (`payment_method_id = null`) y con el texto con que se
> registraron; para retirarla conservando el enlace, desactívala (`is_active: false`).

> **`send-reminder` responde 404 si la factura ya no tiene titular** — el cliente se dio de
> baja y la factura se conserva por su valor contable (P-43). No hay a quién enviarle nada.
> El bloque que devuelve ese 404 existía desde antes, pero leía el perfil del cliente **antes**
> de comprobar el nulo: con `customer_id` nulo devolvía **500**. Se corrigió el 2026-09-09, a
> la vez que se volvía alcanzable.

**Las dos rutas NO tratan igual las preferencias del cliente**, y la diferencia es deliberada:

| Ruta | ¿Respeta `notify_invoice` / `exclude_from_billing`? | Por qué |
|---|---|---|
| `send-reminder` (individual) | **No** | Un agente abre UNA factura y decide sobre ESE caso: es una acción humana puntual, no el envío automático que la preferencia silencia |
| `bulk-reminders` (masivo) | **Sí** | El operador marca casillas en el listado, o «seleccionar todo». No hay decisión por cliente, así que manda la preferencia |

**`POST /api/billing/invoices/bulk-reminders`** — cuerpo: `{"invoice_ids": [1, 2, 3]}`.

Las preferencias se consultan **justo antes de cada envío**, sobre el estado actual del
cliente: entre que el operador marcó la casilla y pulsó el botón, alguien pudo silenciarlo.

**200**

```json
{
  "success": true,
  "message": "Recordatorios enviados: 1 exitosos, 1 omitidos por preferencia del cliente, 0 fallidos",
  "summary": { "total": 2, "success": 1, "skipped": 1, "failed": 0 },
  "results": {
    "41": { "success": true,  "notification_type": "email", "results": { "email": { "success": true } } },
    "42": {
      "success": false,
      "skipped": true,
      "reason":  "notify_invoice_disabled",
      "message": "Omitido: el cliente pidió no recibir notificaciones de factura."
    }
  }
}
```

`reason` es `notify_invoice_disabled` o `excluded_from_billing`. Un omitido **no** cuenta como
`failed`: no es una avería que haya que investigar, es la preferencia del cliente aplicada. Por
eso `success` es `true` cuando nada falló, aunque el lote entero se haya omitido.

Una factura omitida **no** actualiza `last_reminder_sent`: no se envió nada, y marcarla
consumiría el ciclo de recordatorio de ese periodo. El omitido se registra en el log del
servidor con el id de la factura y el motivo, **sin** correo ni teléfono.

### Tipos de factura (catálogo)

Mismo permiso que las formas de pago: **`view_billing`**.

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/billing/invoice-types` | Tipos del sistema + los del tenant, ordenados |
| `POST` | `/api/billing/invoice-types` | Crea un tipo propio |
| `PUT` | `/api/billing/invoice-types/{id}` | Actualiza uno propio |
| `DELETE` | `/api/billing/invoice-types/{id}` | Elimina uno propio |

**`POST`** — `name` requerido (≤100); `color` opcional (`blue`, `emerald`, `purple`,
`amber`, `rose`, `cyan`, `indigo`, `orange`, `teal`, `slate`); `description`,
`is_active` opcionales. El `slug` se **deriva del nombre** ("Factura de Equipos" →
`factura_de_equipos`) y no se puede renombrar después: es lo que queda grabado en las
facturas emitidas.

**`PUT`** cambia sólo la etiqueta (`name`, `color`, `description`, `is_active`).

Errores propios:

| Código | Cuándo |
|---|---|
| `403` | El tipo es del sistema (`monthly`, `installation`, `additional`, `service_charge`) o de otro tenant |
| `422` | El nombre choca con un tipo existente, o se intenta borrar un tipo **ya usado en facturas** (hay que desactivarlo) |

### Servicios adicionales (catálogo recurrente)

Mismo permiso: **`view_billing`**. No confundir con `POST /api/billing/additional-charges`,
que emite un **cargo puntual** en su propia factura. Esto es la **plantilla reutilizable**
que se asigna a varios clientes y se cobra **dentro de la mensualidad** de cada uno.

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/billing/additional-services/unbilled` | **Servicios activos que no se cobraron este mes** (ver abajo) |
| `GET` | `/api/billing/additional-services` | Catálogo del tenant, con `active_assignments_count` |
| `POST` | `/api/billing/additional-services` | Crea un servicio |
| `PUT` | `/api/billing/additional-services/{id}` | Actualiza (parcial: sólo lo que llega) |
| `DELETE` | `/api/billing/additional-services/{id}` | Elimina, si no tiene asignaciones |

**`POST`** — `name` (≤120) y `price` (≥0) requeridos. Opcionales:

| Campo | Valores | Por defecto |
|---|---|---|
| `description` | ≤255 | `null` |
| `proration_mode` | `none` \| `prorated` \| `full` — **el mismo vocabulario** que la política de primera factura de los planes | `full` |
| `charge_on_courtesy_month` | bool — si se cobra durante un mes de cortesía por instalación | `true` |
| `is_active` | bool | `true` |
| `sort_order` | ≥0 | `0` |

**`PUT`** valida con `sometimes`: un payload parcial no reescribe lo que no viaja en él.

**`GET /unbilled`** — detector de fuga silenciosa. Devuelve `{count, total, items[]}` con las
asignaciones **activas y en ventana** que este mes no aparecen en ninguna factura, cada una
con `customer_name`, `service_name` y `amount`.

Reutiliza el **mismo filtro que el cobro** (`BillingService::chargeableAdditionalServices`),
así que no puede reportar como pendiente algo que el cobro no iba a cobrar igualmente. Calla
mientras el cliente no tenga factura vigente del periodo: eso significa que el ciclo de su
router no ha corrido, que no es lo mismo que haberse saltado el cobro.

> La ruta va declarada **antes** de las que llevan `{id}`, por la misma razón que las tres
> `/export` de Finanzas (trampa #27 del manual del desarrollador).

Errores propios:

| Código | Cuándo |
|---|---|
| `404` | El id no existe **o es de otro tenant** (el scope global no lo distingue, a propósito) |
| `422` | Nombre repetido en el tenant (sin distinguir mayúsculas), `proration_mode` inválido, o borrado de un servicio **con asignaciones** — incluidas las dadas de baja, porque ya cobraron en meses anteriores |

### Asignación de servicios adicionales a un cliente

Mismo permiso: **`view_billing`**. Las cuatro rutas van **anidadas bajo el cliente**,
también `PUT` y `DELETE`: sin eso, un id de asignación válido serviría para editar la de
cualquier otro cliente de la misma empresa (el scope de tenant no lo impediría, porque
ambos son del mismo tenant).

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/billing/customers/{customer}/additional-services` | Asignaciones del cliente, vigentes primero |
| `POST` | `/api/billing/customers/{customer}/additional-services` | Asigna un servicio del catálogo |
| `PUT` | `/api/billing/customers/{customer}/additional-services/{id}` | Actualiza precio, cantidad, fechas, estado o notas |
| `DELETE` | `/api/billing/customers/{customer}/additional-services/{id}` | Elimina, **sólo si nunca facturó** |

**`POST`** — `additional_service_id` y `starts_at` requeridos. Opcionales: `price`
(**`null` = usa el del catálogo y sigue sus cambios**; con valor queda congelado),
`quantity` (≥1, por defecto 1), `ends_at` (≥ `starts_at`), `notes`.

`assigned_at` y `assigned_by` los pone el servidor. **Reactivar** (`PUT` con
`is_active: true` sobre una dada de baja) los refresca: es una nueva alta a efectos de
historial.

**`PUT`** no admite cambiar `additional_service_id` — sería otra asignación distinta con
el historial de cobro de la anterior colgando de ella.

Cada asignación incluye `effective_price` (el precio que realmente se le cobra, ya
resuelta la cascada asignación → catálogo), `service`, `assigner` y **`pending_billing`**
(`true` cuando el cliente ya recibió su factura del mes y este servicio no está en ella).

> El campo de quien asignó viaja como **`assigner`** (objeto) y **`assigned_by`** (id).
> La relación se llama `assigner` justamente para que no colisionen — ver trampa #30 del
> manual del desarrollador.

Errores propios:

| Código | Cuándo |
|---|---|
| `404` | El cliente es de otro tenant, o la asignación no pertenece a ese cliente |
| `422` | El servicio no existe / es de otro tenant, está desactivado, el cliente **ya lo tiene activo** (hay que subir la cantidad), `ends_at` anterior a `starts_at`, o borrado de una asignación **ya cobrada** |

---

## 13. Bitácoras de failover

Todo el bloque exige **`execute_mass_actions`**.

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/billing/action-logs` | Facturas fallidas (`failed`/`exhausted`) |
| `GET` | `/api/billing/action-logs/stats` | Conteos por estado |
| `POST` | `/api/billing/action-logs/{id}/retry` | Reintenta una |
| `POST` | `/api/billing/action-logs/retry-all` | Reintenta todas las elegibles |
| `GET` | `/api/billing/suspension-logs` | Cortes/reconexiones fallidos |
| `GET` | `/api/billing/suspension-logs/stats` | Conteos por estado. `reconnections_manual` = clientes activos cuya reconexión agotó los reintentos |
| `POST` | `/api/billing/suspension-logs/{id}/retry` | Reintenta un corte. Si falla, `message` trae el motivo (p. ej. «ya hay una reconexión en curso…») |
| `POST` | `/api/billing/suspension-logs/reconcile` | **Reconcilia DB ⇄ RouterBoard** |

`reconcile` recorre los clientes suspendidos en la base cuyo corte no quedó confirmado en el
router y vuelve a aplicarlo. Es el mismo motor que ejecuta `billing:reconcile-suspensions`
cada hora.

### Bitácora de auditoría

Solo lectura: una bitácora que se puede editar o borrar desde la aplicación no sirve como
bitácora. La retención se maneja por fuera.

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/audit-logs` | `view_audit_log` | Cambios que mueven plata, más recientes primero |
| `GET` | `/api/audit-logs/filters` | `view_audit_log` | Catálogo para poblar los filtros |
| `GET` | `/api/billing/customers/{id}/credit-movements` | `view_audit_log` ∪ `view_billing` ∪ `register_payments` | Extracto del saldo a favor |

**Filtros de `/api/audit-logs`** (todos opcionales, combinables):
`model_type` (nombre corto: `Plan`, `CustomerProfile`, `Payment`, `Invoice`, `Billing`),
`model_id`, `action` (`plan.updated`, `payment.created`…), `source`
(`web`/`api`/`console`/`import`/`scheduler`), `user_id`, `from`, `to`, `search`, `per_page`.

Siempre acotado al tenant del usuario autenticado. Los registros anteriores a la columna
`tenant_id` no se muestran: es preferible ocultarlos a arriesgar una fuga entre sedes.

**Respuesta de `credit-movements`:**

```json
{
  "movements":      { "data": [ /* paginado */ ] },
  "ledger_balance": 34000,
  "cached_balance": 34000,
  "discrepancy":    0
}
```

`discrepancy` distinto de cero significa que el libro de movimientos y el escalar
`customer_profile.credit_balance` divergieron — es decir, hay un bug. El extracto lo expone en
pantalla a propósito, para que se detecte ahí y no en el mostrador.

---

## 14. Gastos

| Método | Ruta | Permiso |
|---|---|---|
| `GET` | `/api/expenses` | `view_expenses` |
| `GET` | `/api/expense-categories` | `view_expenses` |
| `POST` | `/api/expenses` | `add_expense` |
| `POST` | `/api/expense-categories` | `add_expense` |
| `PUT` | `/api/expenses/{expense}` | `edit_expense` |
| `PUT` | `/api/expense-categories/{expenseCategory}` | `edit_expense` |
| `DELETE` | `/api/expense-categories/{expenseCategory}` | `edit_expense` |

**Filtros de `GET /api/expenses`** (todos combinables entre sí, en AND)

| Parámetro | Efecto |
|---|---|
| `search` | Texto libre sobre `description`, `notes` y el nombre del beneficiario. Insensible a mayúsculas en los dos motores (macros `whereLike`/`orWhereLike`) |
| `date_from` / `date_to` | Rango sobre `expense_date` |
| `expense_category_id` | Categoría exacta |
| `status` | `activo` \| `anulado` |
| `page` / `per_page` | Paginación. `per_page` por defecto 15, acotado a 200 (no rechaza: recorta) |

**Respuesta.** Paginador estándar de Laravel (`data`, `current_page`, `last_page`,
`total`, `from`, `to`…) **más** una clave `summary` con los agregados del filtro:

```json
{
  "data": [ … ],
  "current_page": 1, "last_page": 3, "total": 25,
  "summary": {
    "total": 25000,
    "count": 25,
    "by_category": [ { "name": "Arriendo", "total": 900000 }, { "name": "Sin categoría", "total": 7000 } ]
  }
}
```

> **`summary` cubre el filtro completo, no la página.** Va en la misma respuesta
> —y no en un endpoint aparte— justamente para que sea imposible que el total
> corresponda a un filtro distinto del que produjo la lista.
>
> **Los gastos anulados quedan fuera de `summary`** aunque sí aparezcan en `data`:
> el total representa dinero realmente gastado. Si se filtra `status=anulado`, el
> resumen da 0.

**Cuerpo de gasto**

| Campo | Reglas |
|---|---|
| `expense_category_id` | existe en `expense_categories` |
| `user_id` | existe en `users` (beneficiario; puede ser nulo: arriendo, servicios…). El formulario lo llena desde `GET /api/catalogs/users?staff=1`, que excluye a los clientes |
| `expense_date` | **requerido**, fecha |
| `amount` | **requerido**, numérico ≥ 0 |
| `description` | máx. 255 |
| `notes` | texto |

> **No existe borrado de gastos.** Se anulan poniendo `status = 'anulado'` vía `PUT`.
> `created_by` se sella desde la sesión.

---

## 15. Inventario

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/inventory` | `view_inventory` | **Todos** los equipos (con serial y MAC). Cada fila trae `holder_label` y, si está instalado, `installed_for` (ver abajo). Hasta 2026-11-26 se abría también con `view_support`: cualquiera de soporte, un técnico incluido, podía pedir el inventario entero (§ 138) |
| `GET` | `/api/inventory/mine` | `view_own_inventory` ∪ `view_inventory` | **«Mis equipos»**: lo que tiene asignado el usuario de la sesión (`devices` con serial/MAC y `materials` con saldo). No acepta custodio: siempre es quien pregunta. **Sin `price`** salvo para quien administra inventario |
| `POST` | `/api/inventory` | `view_inventory` | Alta de equipo |
| `GET` | `/api/inventory/{id}` | `view_inventory` | Detalle (antes también `view_support`) |
| `PUT/PATCH` | `/api/inventory/{id}` | `view_inventory` | Actualiza |
| `DELETE` | `/api/inventory/{id}` | **`delete_inventory`** | Elimina el equipo |
| `GET` | `/api/inventory-stock` | `view_inventory` ∪ `view_support` | Modelos / stock |
| `POST`, `PUT` | `/api/inventory-stock[/{id}]` | `view_inventory` | |
| `DELETE` | `/api/inventory-stock/{id}` | **`delete_inventory`** | |
| `GET` | `/api/inventory-units` | `view_inventory` ∪ `view_support` | Unidades de medida: básicas (`built_in: true`, `id: null`) + las de la empresa, con `decimals` y `products_count` (2026-11-13) |
| `POST`, `PUT` | `/api/inventory-units[/{id}]` | `view_inventory` | `{ name (≤20), decimals (0–2) }`. `422` si el nombre es básico o ya existe (sin distinguir mayúsculas). `PUT` renombra también la unidad de los productos que la usan y responde `{ unit, products_renamed }` |
| `DELETE` | `/api/inventory-units/{id}` | **`delete_inventory`** | `409 { message, products_count }` si algún producto la usa |
| `GET` | `/api/inventory-providers` | `view_inventory` ∪ `view_support` | Proveedores |
| `POST`, `PUT` | `/api/inventory-providers[/{id}]` | `view_inventory` | |
| `DELETE` | `/api/inventory-providers/{id}` | **`delete_inventory`** | |
| `GET` | `/api/inventory-branches` | `view_inventory` ∪ `view_support` | Sucursales |
| `POST`, `PUT` | `/api/inventory-branches[/{id}]` | `view_inventory` | |
| `DELETE` | `/api/inventory-branches/{id}` | **`delete_inventory`** | |

Todos con alcance de tenant vía `BelongsToTenant`. Sustituyeron al acceso directo a Supabase.
`tenant_id` **no es asignable en masa**: se establece desde el usuario autenticado.

**Contrato de `/api/inventory` (alta y edición del equipo)** — `stock_id`, `provider_id`,
`user_id` y `branch_id` opcionales y comprobados contra su tabla; `serial` y `mac` opcionales,
máx. 255 y **únicos dentro del tenant**, no en toda la base. Desde 2026-09-10 el `unique` lleva
`where tenant_id`: antes era global y el serial de OTRA empresa devolvía un 422 diciendo "ya está
en uso" sobre un equipo que el cliente no tenía ni podía ver. Es el mismo criterio que ya usaba
la carga masiva (`InventoryImport`). Los mensajes de choque van en español y nombran el campo.

Desde 1.6.0 (§ 145 de la bitácora) el mensaje dice además **qué equipo tiene ya ese valor y dónde
está**: modelo, estado con su custodio y fecha de ingreso en hora de Bogotá, y un consejo final:

```json
{
  "message": "Ya tienes otro equipo registrado con este serial: …",
  "errors": {
    "serial": ["Ya tienes otro equipo registrado con este serial: MIKROTIK LDF · en bodega (Bodega Norte) · ingresado el 11/11/2026. Ya está en el inventario: no hace falta cargarlo otra vez."]
  }
}
```

| Estado del equipo existente | Tramo de «dónde está» | Consejo final |
|---|---|---|
| `stock` | `en bodega` o `en bodega (<sucursal>)` | `Ya está en el inventario: no hace falta cargarlo otra vez.` |
| `assigned` | `asignado a <nombre>` | igual |
| `installed` | `instalado · Cliente: <nombre>` o `instalado · Prospecto: <nombre> (orden #N)` | igual |
| `retired` | `dado de baja` | `Un equipo de baja conserva su serial para no perder su historial.` |

El modelo sale como `sin modelo` cuando se borró (`stock_id` NULL, P-138). Con la MAC funciona
igual, con el prefijo `Ya tienes otro equipo registrado con esta MAC`. **Ojo:** quien
comparaba el texto exacto `"Ya tienes otro equipo registrado con este serial."` debe pasar a
comprobar el prefijo, o simplemente la presencia de `errors.serial` o `errors.mac`. Solo se
describe un equipo del mismo tenant: la regla filtra por `tenant_id` antes de buscar.

> **Los cuatro `DELETE` exigen `delete_inventory` desde 2026-09-11 (KAN-99).** Antes bastaba
> `view_inventory` —un permiso de lectura— para borrar equipos, stock, proveedores y sucursales.
> `view_inventory` conserva ver, crear, editar, entregar y dar de baja: lo único que se le retira
> es el borrado. El permiso nuevo se concede sólo a roles con `code = 'admin'`, y una migración
> de relleno lo aplica a los ya existentes. Un integrador con `view_inventory` que antes borraba
> ahora recibe **403**. Ver § 63 de `BITACORA_TECNICA.md`.

**`DELETE /api/inventory/{id}` puede responder 422.** Un equipo `installed`, o que figure en una
línea de `installation_equipment`, no se borra: la FK es `SET NULL`, así que el borrado no
fallaría — dejaría la instalación del cliente sin equipo y sin forma de saber qué router quedó
puesto. La respuesta trae el motivo en `errors.device`. Para sacarlo del inventario está la baja
(`POST /api/inventory/{id}/retire`), que sí queda escrita en el kardex.

**Contrato de `/api/inventory-branches`** — `name` (requerido, máx. 255), `dir` (opcional, máx.
255) y `numero` (opcional, **cadena** de máx. 30). Desde 2026-09-09 `numero` viaja como texto,
no como número: antes era `nullable|integer` sobre una columna `int4` y cualquier celular
colombiano la desbordaba con un 500. Un valor de más de 30 caracteres ahora responde **422**
con el error en `numero`, no un 500.

> **Gasto automático al ingresar inventario (opcional, apagado por defecto).** Si la empresa
> activa `tenant.inventory_entry_creates_expense`, toda ENTRADA —alta de un equipo, entrada de
> material sin origen y carga masiva— crea un `expense` por `stock.price × cantidad`, enlazado al
> movimiento en `expenses.inventory_movement_id`. Esa columna es **única**: es lo que hace que
> reintentar una entrada no cobre dos veces.
>
> El interruptor se cambia por `PUT|PATCH /api/tenant/config`, que pide `manage_tenant` **y
> además `view_expenses`** para estos dos campos: encenderlo hace que el inventario mueva el
> balance financiero, y esa decisión es de quien responde por el balance. El resto de la
> configuración sigue pidiendo sólo `manage_tenant`.
>
> Si el modelo no tiene precio de catálogo **no se crea gasto** y se devuelve un aviso — ni un
> gasto en 0 (que se lee como "salió gratis") ni silencio (que descuadra el balance sin que nadie
> se entere). En la carga masiva esos avisos llegan en `warnings`, que **no** afecta a `success`:
> el equipo entró bien, lo que faltó fue el gasto.

> **Cambiar `is_serialized` con existencias devuelve 422.** Ese campo decide de dónde salen las
> cantidades: de las filas de `inventory_device` (una por aparato) o de los saldos por custodio en
> `inventory_balances`. Cambiarlo deja de mirar lo registrado bajo la forma anterior — no lo borra,
> lo vuelve invisible, que en contabilidad es peor. `PUT /api/inventory-stock/{id}` lo rechaza con
> un error en `is_serialized` que dice cuántas existencias estorban y cómo dejarlas en cero. La
> pantalla ya lo desactivaba, pero una interfaz no es una restricción.

### 15.1 Custodia, entregas y kardex

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/inventory/holdings?holder_type=&holder_id=` | `view_inventory` | Qué tiene encima una sucursal o una persona: equipos con serial + saldos de material |
| `GET` | `/api/inventory/holders-summary` | `view_inventory` | Cuántos equipos y cuántos materiales con saldo tiene cada bodega o persona. Sólo los custodios con algo (ver 15.1.1) |
| `POST` | `/api/inventory/transfers` | `view_inventory` | Entrega/traspaso. Sin `source_type` en un material, el movimiento se registra como **entrada** desde el proveedor |
| `POST` | `/api/inventory/write-offs` | `view_inventory` | **Descontar material** de una bodega o persona: corrección de un ingreso digitado de más (`ajuste`) o baja de lo dañado, perdido o devuelto (`baja`). Ver 15.1.2 |
| `GET` | `/api/inventory/movements` | `view_inventory` | Kardex paginado. Filtros: `device_id`, `stock_id`, `holder_type`+`holder_id`, `type` (`entrada`, `traspaso`, `instalacion`, `devolucion`, `baja`, `ajuste`), `from`, `to` |
| `GET` | `/api/inventory/orphan-balances` | `view_inventory` | Material cuyo custodio fue eliminado: saldos con `quantity > 0` cuya sucursal o usuario ya no existe |
| `POST` | `/api/inventory/{id}/retire` | `view_inventory` | Baja de un equipo (dañado, perdido, devuelto). `422` si está **instalado** (se retira del cliente desde un ticket) o ya dado de baja (no duplica la línea del kardex) |

> **`installed_for` y el «→ Cliente» de un prospecto (P-74).** En una orden de **prospecto** el
> equipo queda `installed` con `customer_id = null`. `GET /api/inventory` devuelve entonces
> `installed_for = { type: "prospect", id, name, installation_id }` y `holder_label =
> "Instalado · Prospecto: Nombre (orden #N)"`; con cliente, `type: "customer"` y
> `"Instalado · Cliente: Nombre"`; sin ninguno de los dos, `type: "unknown"`. `installed_for` es
> `null` si el equipo no está instalado. En el kardex, un extremo `customer` sin id con
> `installation_id` se muestra con el cliente de la orden (si ya se convirtió) o como
> `"Prospecto: Nombre (orden #N)"`.

> **Orden de rutas:** las rutas literales (`/movements`, `/holdings`, `/holders-summary`,
> `/transfers`, `/write-offs`, `/orphan-balances`) se registran **antes** de
> `/api/inventory/{inventory}`; al revés, el parámetro las capturaría y `movements` llegaría como
> si fuera un id.

#### 15.1.1 `GET /api/inventory/holders-summary`

Lo usa *Entregas y traspasos* para abrir en un origen que tenga algo y para poner los conteos en
el desplegable. Antes la pantalla abría siempre en «Bodega (sin sucursal)», que **nunca** tiene
materiales (un saldo siempre es de una bodega o de una persona), y la sección de materiales no
aparecía.

```json
[
  { "type": "branch", "id": null, "devices": 2,  "materials": 0 },
  { "type": "branch", "id": 1,    "devices": 42, "materials": 2 },
  { "type": "user",   "id": 12,   "devices": 3,  "materials": 1 }
]
```

Cuenta exactamente lo que `GET /holdings` listaría al elegir ese custodio: equipos `stock` por
`branch_id` (`null` = sin sucursal), equipos `assigned` por `user_id`, y materiales con
`quantity > 0`. Los instalados y los dados de baja no cuentan. Dos consultas agrupadas, con el
tenant explícito además del scope global.

#### 15.1.2 `POST /api/inventory/write-offs` — descontar material

```json
{
  "stock_id": 3,
  "holder_type": "branch",          // branch | user
  "holder_id": 1,
  "quantity": 450,
  "reason": "ingreso_de_mas",       // ingreso_de_mas | danado | perdido | devuelto
  "notes": "se digitó 500 en vez de 50"   // opcional, máx. 200
}
```

Respuesta `201`:

```json
{
  "message": "Corrección registrada.",
  "movement_id": 88,
  "type": "ajuste",                 // ajuste (ingreso_de_mas) | baja (el resto)
  "remaining": 50,                  // saldo que le queda a ese custodio
  "warnings": []
}
```

- **Nada se borra.** El saldo baja y queda una línea en el kardex desde el custodio hacia
  `scrap`, con quien lo hizo y la nota `"<motivo> · <nota>"`. La entrada original sigue intacta.
- **`ajuste` no es `baja`:** los metros que se digitaron de más nunca existieron; contarlos como
  material perdido falsearía cualquier informe de mermas. En el kardex el destino de un ajuste se
  lee **«Corrección de inventario»**, no «Baja».
- `422` si la cantidad supera el saldo del custodio (`errors.quantity`, con el disponible), si no
  respeta la precisión del producto, si el producto es **por serial** (`errors.stock_id`: esos se
  dan de baja equipo por equipo con `/retire`) o si falta el motivo (`errors.reason`). `404` si el
  producto es de otra empresa. Un custodio ya borrado sí se puede descontar mientras tenga saldo,
  igual que en el traspaso (P-19).
- **No toca el gasto automático de la entrada** (KAN-91): no sabe cuál de las entradas fue la
  equivocada. Si la empresa tiene ese gasto activo, un `ajuste` devuelve en `warnings` el aviso
  de corregirlo a mano en Gastos (P-125).

> **Nombre del parámetro:** el comodín `{inventory}` y el argumento del controlador
> (`InventoryDevice $inventory`) tienen que llamarse **igual**. El nombre no se ve en la URL, pero
> es lo que usa el route-model binding para atar el modelo: si no coinciden, Laravel no ata nada y
> el controlador recibe un modelo vacío, sin lanzar ningún error. Ver
> [MANUAL_DESARROLLADOR.md](MANUAL_DESARROLLADOR.md) § "El nombre del parámetro de ruta no es
> cosmético".

Cuerpo de `POST /api/inventory/transfers`:

```json
{
  "to_type": "user",            // user | branch
  "to_id": 12,
  "device_ids": [4, 7],          // equipos con serial
  "materials": [                 // consumibles por cantidad
    { "stock_id": 3, "quantity": 50, "source_type": "branch", "source_id": 1 }
  ],
  "notes": "Entrega semanal"
}
```

**Todo o nada (desde 2026-11-23).** La llamada entera va en una transacción: si cualquier línea
falla (precisión del producto, saldo insuficiente del origen, equipo instalado, producto por serial
mandado como material), responde `422` y **no se graba ninguna** —ni saldos, ni movimientos, ni el
gasto automático de las entradas—. Antes cada línea se confirmaba por su cuenta y un `422` en la
tercera dejaba grabadas las dos primeras; el cliente reintentaba y las duplicaba. *Ingresar al
inventario* manda así las varias líneas de una compra (todas sin `source_*`, es decir, entradas).

Del mismo modo, `POST /api/inventory` (alta de un equipo con serial) crea el equipo y su primer
movimiento de kardex (`entrada`) en la misma transacción. La pantalla de ingreso por lotes llama a
este endpoint **una vez por unidad**: cada unidad es atómica, el lote no (ver P-117 en
MEJORAS_RECOMENDADAS).

Filtrar el kardex por custodio devuelve **las dos direcciones**: lo que entró y lo que salió de
esa persona o bodega. Es lo que hace que "todo lo de Juan" signifique algo.

#### El origen de un traspaso puede ya no existir

Borrar una sucursal o un usuario **no** borra sus saldos: hacer desaparecer existencias en
silencio sería peor que dejarlas sin dueño. `GET /api/inventory/orphan-balances` es donde se ven,
y devuelve además un `holder_label` legible (*"Sucursal eliminada (#7)"*), porque el nombre del
custodio ya no está en ningún lado.

Listarlos no bastaba: `POST /api/inventory/transfers` validaba que el custodio de **origen**
existiera, así que un saldo huérfano quedaba visible y atrapado. Ahora el origen se acepta si hay
una fila de saldo real suya con ese material, exista o no el custodio.

> No es un agujero. Sólo se puede sacar de un origen que **de verdad tiene** ese saldo: no se
> puede inventar un `source_id` para crear existencias de la nada. El **destino** sí sigue
> teniendo que existir — mandar material a un custodio inventado lo haría desaparecer otra vez.

#### Bodegas y personas siempre del mismo tenant (P-67)

Toda bodega o persona con id que actúe como custodio tiene que pertenecer al tenant de la
sesión. Si no, **422**, sin mover nada:

| Endpoint | Campo | Cuándo |
|---|---|---|
| `POST /api/inventory/transfers` | `to_id` | Destino (bodega o persona) de otra empresa |
| `POST /api/support/{id}/equipment` | `destination` | Retiro (`direction: in`) hacia bodega o persona de otra empresa. La baja (`scrap`) no tiene custodio y no se comprueba |
| `POST /api/support/{id}/equipment` | `source` | Consumo de material desde bodega o persona de otra empresa (antes respondía `quantity`) |
| `POST /api/installations/{id}/equipment` | `source` | Ídem, en la hoja de instalación |
| `POST /api/inventory` y `PUT/PATCH /api/inventory/{id}` | `stock_id`, `provider_id`, `branch_id`, `user_id` | Referencia a un registro de otra empresa |

La bodega «sin sucursal» (`source_id` ausente o null) sigue siendo un destino válido para
**equipos**. Una persona sin id no lo es, y el ledger sólo acepta como custodio interno los tipos
`branch` y `user`: cualquier otro se rechaza aunque llegue sin pasar por la validación del request.

#### Una sola carga de inventario por empresa a la vez

`POST /api/import/inventory` responde **409** si ya hay una importación en curso para el mismo
tenant. No es una limitación de capacidad: dos cargas simultáneas de la misma empresa se corrompen
entre sí de dos formas independientes —los seriales ya usados se precargan en memoria al empezar,
y el kardex reconoce las filas nuevas por rango de `id`— y el candado cierra las dos. Ver
[MEJORAS_RECOMENDADAS.md](MEJORAS_RECOMENDADAS.md) § P-19.

### 15.2 Equipos de una orden de instalación

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/installations/{id}/equipment` | `view_support,view_clients` | Líneas ya descargadas en la orden |
| `GET` | `/api/installations/{id}/equipment/available` | `view_support` | Qué puede tomar **este** usuario en **esta** orden: lo suyo; lo del técnico asignado y las bodegas **sólo** si administra inventario (`view_inventory`). Un técnico ve únicamente «Mis equipos» (§ 138) |
| `POST` | `/api/installations/{id}/equipment` | `view_support` | Descarga un equipo (`device_id`) o un material (`stock_id` + `quantity` + `source_*`) |
| `DELETE` | `/api/installations/{id}/equipment/{item}` | `view_support` | Quita una línea **capturada por error** y devuelve la existencia a quien la aportó. No es la devolución de material gastado |

**Orden firmada: registrar lo que faltó (2026-11-13).** `POST …/equipment` sobre una orden firmada
ya no se rechaza siempre: si quien llama administra inventario (`role_id = 1` o `view_inventory`) y
manda **`late_reason`** (≥ 5 caracteres, ≤ 255), la línea se registra con las reglas de siempre del
ledger y queda con `after_signature: true` y su motivo; la nota del kardex empieza por
«Registrado después de la firma: …». Sin ese permiso, o sin motivo, sigue siendo `422` en
`installation`. `DELETE` sobre una orden firmada sólo acepta líneas con `after_signature: true` y
sólo de quien administra inventario; lo que el cliente firmó sigue en `422`. Una orden cancelada no
admite líneas de ninguna forma.

`locked` de `available` añade **`late_allowed`** (bool): la orden está firmada y este usuario puede
registrar lo que faltó. Cada línea (`index`, `store`, `destroy`) trae además `after_signature`,
`late_reason` y `registered_at` (ISO 8601).

`available` responde `{ sources, devices, materials, materials_status, locked }`, ya filtrado por
custodia: lo del propio usuario, lo del técnico asignado a la orden, y las bodegas sólo si tiene
`view_inventory`. Cada equipo trae `source_type`/`source_id`/`source_label` para que la UI agrupe
por custodio.

| Campo (2026-09-30) | Qué dice |
|---|---|
| `materials_status.code` | `ok`, `no_consumable_products` (no hay productos «por cantidad»), `no_stock` (ninguno tiene saldo) o `not_accessible` (hay saldo, pero en custodios de los que este usuario no puede tomar) |
| `materials_status.message` | Explicación para mostrar. Nunca dice dónde está ni cuánto hay |
| `materials_status.inaccessible_products` | Cuántos productos tienen saldo inaccesible |
| `locked` | `{ is_locked, reason, message }`; `reason` es `signed`, `cancelled` o `null` |

`POST` y `DELETE` responden `422` (error en `installation`) si la orden está **firmada**; `POST`
también si está **cancelada**.

Todas las escrituras pasan por `InventoryLedger`, así que **no existe forma de mover existencias
sin dejar la línea de kardex**: el saldo y el historial se escriben en la misma transacción.

### 15.3 Consumo por cantidad: precisión, reenvío y cable (2026-10-10)

Vale igual para `POST /api/installations/{id}/equipment` y `POST /api/support/{id}/equipment`.

**Precisión del producto.** `inventory_stock.quantity_decimals` (0, 1 o 2) decide cuántos
decimales admite la cantidad. El ledger la exige en entradas y entregas
(`POST /api/inventory/transfers`) y en el consumo de órdenes y tickets: `quantity` con más
decimales responde `422` en `quantity` («se registra en cantidades enteras» / «admite hasta N
decimal(es)»). `quantity <= 0` y `quantity` mayor que el saldo del custodio también son `422`,
sin mover nada.

**Clave de reenvío** (opcional, recomendada):

```json
{ "stock_id": 12, "quantity": 120, "source_type": "user", "source_id": 7,
  "client_request_id": "1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed" }
```

| Respuesta | Cuándo |
|---|---|
| `201` + `replayed: false` | Primera vez con esa clave (o sin clave): se descontó y se creó la línea |
| `200` + `replayed: true` | La clave ya existe **en esta misma orden o ticket**: devuelve la línea guardada, no descuenta ni registra historial otra vez |
| `422` en `client_request_id` | La clave ya se usó en **otra** orden o ticket |

Máximo 64 caracteres, única por tenant (índice `*_client_request_unique`). Dos peticiones
simultáneas con la misma clave: una inserta y la otra revierte su transacción y responde como
reenvío. El retiro (`direction: in`) no la usa: el estado del equipo ya impide repetirlo.

**Campos nuevos en las respuestas:**

| Endpoint | Campo | Qué es |
|---|---|---|
| `…/equipment/available` → `materials[]` | `decimals` | Precisión del producto (para el `step` del input) |
| `…/equipment` (líneas) | `decimals` | Ídem, en cada línea |
| `GET /api/inventory-stock` | `quantity_decimals` | Precisión configurada |
| `GET /api/inventory-stock` | `available` | Existencia total del producto (equipos disponibles o suma de saldos). **Sólo** para quien administra inventario (`role_id = 1` o `view_inventory`); a quien sólo ve soporte no se le envía |
| `GET /api/inventory/movements` | `support_ticket_id` | Ticket del movimiento, junto a `installation_id` |
| `GET /api/inventory/holdings` | `materials[].decimals` | Precisión, para la entrega |

`POST`/`PUT /api/inventory-stock`: la `unit` de un producto «por cantidad» debe existir en
`/api/inventory-units` (`422` en `unit` si no). Un producto que ya tenía una unidad fuera del
catálogo la conserva mientras el `PUT` no la cambie (2026-11-13, P-92).

`POST`/`PUT /api/inventory-stock` aceptan `quantity_decimals` (`0`–`2`). Bajarla con saldos que
tienen más decimales responde `422` en `quantity_decimals`.

**Hoja técnica sin «Cable utilizado».** `PUT /api/installations/{id}/sheet` y `…/sheet-preview`
**ignoran** `sheet.cable_meters`: el cable usado es la suma de las líneas de material en metros.
Si la orden ya tenía un valor guardado, se conserva tal cual (histórico); no se borra ni se
reescribe. El campo sigue aceptándose en la validación para no romper clientes viejos.

### 15.4 Equipos con serial sólo de modelos «por serial» (2026-10-11)

- `POST /api/inventory` con un `stock_id` de un modelo `is_serialized = false` responde `422` en
  `stock_id`: «es un material por cantidad: no lleva serial ni MAC…». `PUT /api/inventory/{id}`
  responde igual si **cambia** el modelo a uno de material; si el modelo no cambia (fila antigua
  creada así antes de la regla), se puede editar.
- La carga masiva (`POST /api/import/inventory`) rechaza la fila cuyo marca+modelo es un material
  por cantidad, con error en el campo `modelo`; las demás filas se importan.
- `GET /api/inventory-stock` agrega, para quien administra inventario, `serial_rows`: filas de
  `inventory_device` colgadas de un material. **No** se suman a `available` (antes sí: un material
  con 100 m y una fila con serial mostraba 101).
- `GET …/equipment/available` (orden y ticket) ya no ofrece en `devices` filas de modelos por
  cantidad.

El alta correcta de un material son dos llamadas: `POST /api/inventory-stock` con
`is_serialized: false`, `unit` y `quantity_decimals`, y `POST /api/inventory/transfers` sin
`source_*` (entrada). `price` es el precio de catálogo **por unidad de medida** (ver
MANUAL_USUARIO §15.1 para sus dos usos).

---

## 16. Soporte

Recurso base `apiResource('support', SupportTicketController::class)` bajo `auth:sanctum`.
Cada ruta la gobierna **su permiso y nada más**: desde 2026-11-26 ya no existe `staff_profile`, que exigía además el código de rol `admin`/`staff` y no se podía configurar en Roles (P-45). Un técnico con «Tickets · cerrar» marcado cierra; sin él, no — sea cual sea su código de rol.

| Método | Ruta | Requisito | Descripción |
|---|---|---|---|
| `GET` | `/api/support` | `ticket_view` | Lista. Con `page` o `tab`: **cola paginada** con pestañas y contadores (ver «Cola de tickets» abajo); sin ellos, el arreglo de siempre |
| `POST` | `/api/support` | `ticket_create` | Crea ticket. `user_id`, `staff_id` y `sectorial_id` tienen que ser **del mismo ISP**; si no, **422** con «… no pertenece a este operador» (P-121). `priority` opcional (§ 133): distinta de `medium` exige `ticket_set_priority` (**403** si falta). Con `staff_id`, en el flujo formal el ticket queda **`asignado`** (dos transiciones reales en el historial) |
| `GET` | `/api/support/{id}` | `ticket_view` | Detalle |
| `PUT` | `/api/support/{id}` | `ticket_view` + **por campo** | Actualiza (ver abajo). **Ya no mueve el estado**. `staff_id` y `sectorial_id` se acotan al ISP del ticket (**422** si son de otro); el valor que el ticket **ya tiene** pasa siempre, para que reenviar el formulario sin tocarlo no falle |
| `DELETE` | `/api/support/{id}` | — | **Siempre 403**: los tickets no se eliminan |
| `GET` | `/api/support/statistics` | `ticket_export` | Tablero: conteos, **mediana/P90/P95** y opciones de filtro (ver §16.2) |
| `GET` | `/api/support/export` | `ticket_export` | **CSV** de todos los tickets del filtro (ver §16.2) |
| `POST` | `/api/support/{id}/message` | `ticket_note` | Añade mensaje |
| `PUT` | `/api/support/messages/{id}` | `ticket_note` | Edita mensaje |
| `DELETE` | `/api/support/messages/{id}` | `ticket_note` | Elimina mensaje |
| `PATCH` | `/api/support/{id}/status` | `ticket_transition` | **Transición**: valida estado origen contra la matriz |
| `GET` | `/api/support/{ticket}/transitions` | `ticket_view` | Qué puede hacer AHORA quien pide. Desde § 133 también `workflow_mode`, `status_group`, `next_step`, `checklist` y `requires_final_test` |
| `GET` | `/api/support/open-for` | `ticket_view` | Abiertos del cliente e incidentes masivos activos en su red (ver §16.3) |
| `GET` | `/api/support/network-elements` | `ticket_view` | Elementos de red del ISP, para radicar un masivo (ver §16.3) |
| `GET` | `/api/support/{ticket}/links` | `ticket_view` | Incidente padre, duplicados, asociados, **reincidencia** y **afectación** (ver §16.3) |
| `GET` | `/api/support/customer-options` | `ticket_create` **o** `ticket_edit` | Clientes del ISP para el buscador del alta (§ 133). No exige `view_clients` |
| `GET` | `/api/support/customer-context/{user}` | `ticket_view` | Ficha del cliente para el ticket: datos técnicos, tickets abiertos y, con `view_billing`/`view_invoices`, saldo (§ 133). **404** si es de otro ISP |
| `POST` | `/api/support/{id}/propose-closure` | `ticket_transition` | **Propone** el cierre. NO cierra |
| `POST` | `/api/support/{id}/close` | `ticket_close` | **Cierra**, con los requisitos del §15 |
| `POST` | `/api/support/{id}/close-exception` | `ticket_close_override` | **Cierre especial**: autoriza sin un requisito |
| `POST` | `/api/support/{id}/reopen` | `ticket_reopen` | **Reabre** un ticket cerrado |
| `POST` | `/api/support/{id}/charge` | `ticket_charge` | Genera cargo (factura `service_charge`). Opcional en cuotas: `installments_count`, `installments_mode`, `installments_first_due_date` (todo o nada: un plan inválido no deja el cargo) |
| `GET` | `/api/support/{id}/charges` | `ticket_charge` | Cargos del ticket; cada uno trae `installments` (plan de cuotas o `null`) |
| `PUT` | `/api/support/{id}/charges/{invoice}/installments` | `ticket_charge` | Cambia el acuerdo de pago del cargo: `installments_count` (0 = quitar, máx. 24), `installments_mode` (`monthly` o `separate`), `installments_first_due_date`. 422 si toca lo ya cobrado |
| `GET` | `/api/support/{id}/equipment` | `ticket_equipment` | Equipos movidos en la visita, **incluidas las líneas revertidas** (ver §16.1) |
| `GET` | `/api/support/{id}/equipment/available` | `ticket_equipment` | Qué se puede entregar o retirar. Para entregar: lo suyo; lo del técnico del ticket y las bodegas **sólo** con `view_inventory` (§ 138) |
| `POST` | `/api/support/{id}/equipment` | `ticket_equipment` | Entrega o **retira** un equipo del cliente |
| `DELETE` | `/api/support/{id}/equipment/{item}` | `ticket_equipment` | **Revierte** la línea (no la borra). Exige `reason` en el cuerpo |

> **Un solo permiso, y a propósito.** `CheckPermission` tiene semántica **OR**:
> `permission:view_support,ticket_edit` deja pasar a quien tenga cualquiera de los dos, y
> `view_support` lo tiene todo el módulo de soporte. Gobernar así una escritura significaba que
> un permiso de **lectura** autorizaba descontar existencias y cambiar la custodia de un bien.
> Las cuatro rutas exigen `ticket_equipment` a secas, en lectura y en escritura.
>
> `ticket_equipment` se reparte por backfill a todo rol que ya tenga `ticket_intervene`
> (`2026_09_24_000001`). No es lo mismo que `ticket_intervene` —relatar la visita y sacar un
> aparato de la bodega son capacidades distintas— pero sí es, hoy, el mismo conjunto de gente.

**`DELETE` no borra: revierte.** El cuerpo es obligatorio:

```json
{ "reason": "El router que se dejo fue el de la caja de al lado." }
```

`reason` va de 10 a 500 caracteres. Sin él responde `422`. El inventario vuelve a su sitio —la
entrega al custodio que la aportó, el retiro a casa del cliente— y la línea **se queda en la
hoja**, marcada. Revertir dos veces la misma línea responde `422`.

Cada fila de la respuesta añade cuatro campos:

| Campo | Qué dice |
|---|---|
| `is_reversed` | `true` si el movimiento se deshizo. La línea **sigue apareciendo** |
| `reversed_at` | Cuándo, ISO-8601 |
| `reversed_by_name` | Quién, congelado al revertir |
| `reversal_reason` | Por qué |

Las revertidas **no suman** al total de la visita ni aparecen como cobrables.

**Ticket cerrado (2026-09-30).** En un estado terminal (`cerrado`, `duplicado` y los legacy
`closed`/`resolved`), `POST` y `DELETE` responden `422` con `error: ticket_already_closed` (y el
mensaje también en `errors.ticket`): no se entrega, consume, retira ni revierte. Hay que reabrir
el ticket (`POST /api/support/{id}/reopen`, con `ticket_reopen` y motivo). `GET .../available`
añade `materials_status` (mismo contrato que en la instalación, con «esta visita») y
`locked: { is_locked, reason, message }` (`reason` es `closed`, `archived` o `null`). **El cobro no se bloquea**:
`POST /api/support/{id}/charge` sigue con sus reglas (`ticket_charge` desde 2026-11-26, `no_charge`).

**Historial.** Cada movimiento deja un evento propio en `support_ticket_history`:
`equipment_delivered`, `equipment_returned`, `equipment_scrapped` y `equipment_reversed` —este
último con `of_event` y `reason` en `metadata`.

**El contrato de socios no cambia.** `/v1/partner` no expone equipos, ni seriales, ni la hoja de
la visita.
| `GET` | `/api/support/{ticket}/attachments/{attachment}` | `ticket_view_evidence` | Vista previa del adjunto (`inline`) |
| `GET` | `/api/support/{ticket}/attachments/{attachment}/download` | `ticket_view_evidence` | Descarga del adjunto (`attachment`) |
| `GET` | `/api/support/{ticket}/history` | `ticket_view_history` | **Historial inalterable** del ticket, paginado y descendente |
| `GET` | `/api/support/archived` | `ticket_archive` **o** `ticket_restore` | **Expedientes archivados**, paginado y filtrable |
| `GET` | `/api/support/subjects` | `ticket_view` | **Asuntos frecuentes** del ISP, retirados incluidos, con `usage` (tickets que lo usan). `?active=1` sólo los vigentes |
| `POST` | `/api/support/subjects` | `ticket_manage_catalogs` | Crea un asunto (`name` ≤ 120, `sort_order?`, `is_active?`). Duplicado sin importar mayúsculas → **422** |
| `PUT` | `/api/support/subjects/{subject}` | `ticket_manage_catalogs` | Renombra, reordena o activa/desactiva. Renombrar **no** reescribe el texto de los tickets viejos |
| `DELETE` | `/api/support/subjects/{subject}` | `ticket_manage_catalogs` | Borra sólo si ningún ticket (ni archivado) lo usa; si no, **409** `subject_in_use` |
| `GET` | `/api/support/staff-options` | `ticket_view` | **Personal para los desplegables de soporte** (asignado a, filtro por técnico, técnico y acompañante de la intervención). `{data: [{id, name, user_name, user_lastname, role_name, can_intervene}]}`: personal **activo** del tenant, **sin abonados**. `can_intervene` = puede registrar intervenciones (`ticket_intervene` efectivo, o superadmin) y es lo que define «técnico». **No** trae correo, teléfono ni permisos. Sustituye a `/staff` en soporte: ese exige `view_staff`, que un técnico no tiene |
| `POST` | `/api/support/{ticket}/archive` | `ticket_archive` | **Archiva** el expediente (reversible y auditado) |
| `POST` | `/api/support/{ticket}/restore` | `ticket_restore` | **Restaura** un expediente archivado |

> **Permisos separados desde 2026-09-11 (PR B).** `view_support` ya no autoriza la operación
> del ticket: cada acción tiene su capacidad `ticket_*`. `view_support` sigue existiendo y
> sigue gobernando instalaciones, sectoriales e inventario.
>
> **`PUT /api/support/{id}` autoriza POR CAMPO.** La ruta exige `ticket_view`; cada campo que
> **cambie** exige el suyo:
>
> | Campo | Permiso |
> |---|---|
> | `subject`, `subject_id`, `description`, `sectorial_id` | `ticket_edit` |
> | `staff_id` | `ticket_assign` |
> | `priority` | `ticket_set_priority` |
> | `category` | `ticket_set_category` |
> | `symptom`, `suspected_cause`, `solution`, `result` | `ticket_diagnose` |
> | `confirmed_cause` | `ticket_confirm_cause` |
> | `status` | `ticket_transition` (+ `ticket_close` si el destino es `closed`) |
> | adjuntos | `ticket_attach` |
>
> Un campo que llega con el mismo valor que ya tiene **no** exige permiso: la pantalla de
> edición reenvía el formulario entero en cada guardado.
>
> El rechazo es **403** y dice cuál falta:
>
> ```json
> { "message": "No tienes permiso para realizar esa acción sobre el ticket.",
>   "required_permission": "ticket_confirm_cause" }
> ```

Dominios: `status` ∈ {`open`,`in_progress`,`resolved`,`closed`};
`priority` ∈ {`low`,`medium`,`high`,`urgent`};
`category` ∈ {`technical`,`billing`,`services`,`general`}.

**Diagnóstico** (PR #251). `POST /api/support` y `PUT /api/support/{id}` aceptan `symptom`,
`suspected_cause`, `confirmed_cause`, `solution` y `result` como **código** del Anexo A;
`null` borra el campo. El detalle y el listado devuelven `diagnosis` con `code` y `label` por
campo, o `null` si no hay diagnóstico.

**Sin cobro al cliente** (2026-09-21). `POST /api/support` y `PUT /api/support/{id}` aceptan
`no_charge` (boolean) y `no_charge_reason` (máx. 255); el detalle y el listado los devuelven
siempre.

| Situación | Respuesta |
|---|---|
| `POST /api/support/{id}/charge` con el ticket marcado | **422**, error en `no_charge`. El ticket no admite cargos |
| Cambiar `no_charge` sin `ticket_edit` | **403** con `required_permission: ticket_edit` |
| Cambiar `no_charge` con permiso | 200, y evento `no_charge_changed` en el historial (`old_value`/`new_value` legibles, motivo en `metadata.reason`) |

Marcarlo al **crear** el ticket no exige permiso aparte: va dentro de `ticket_create`.

**Asunto del catálogo** (2026-10-11). `POST /api/support` y `PUT /api/support/{id}` aceptan
`subject_id` (asunto de `ticket_subjects` del **mismo** ISP; de otro → **422**):

| Envío | Resultado |
|---|---|
| `subject_id` | El servidor copia el nombre del asunto a `subject`; lo que venga en `subject` se ignora |
| `subject_id: null` + `subject` | «Otro…»: texto libre, como siempre. Sin texto → **422** en `subject` |
| Sólo `subject` (cliente que no conoce el catálogo) | Igual que antes al crear. Al editar, si el texto **cambia** sobre un ticket con asunto de catálogo, el ticket pasa a «Otro» (`subject_id = null`) |
| Elegir un asunto **desactivado** | **422** en `subject_id`. Reenviar el que el ticket ya tiene sí vale |
| `subject_id` igual al actual | No toca el texto: el ticket conserva lo que se radicó aunque el asunto se haya renombrado |

`POST` exige uno de los dos (`subject_id` o `subject`). El listado `GET /api/support` y el de
archivados filtran con `?subject_id=<id>`; `?subject_id=other` devuelve los que **no** tienen
asunto de catálogo (escritos a mano y anteriores al catálogo). Cambiar el asunto deja el
evento `subject_changed` en el historial (textos viejo y nuevo en `old_value`/`new_value`,
`metadata.from_catalog`).

`GET /api/catalogs/ticket` añade `subjects`: `[{ "id": 3, "name": "Sin internet" }]`, sólo los
vigentes del ISP de la sesión y en su orden. Es aditivo: las demás claves no cambian. La API
de socios (`/v1/partner`) **no** cambia: sigue exponiendo sólo `subject` (el texto).

### Pruebas técnicas del ticket (PR F2 · 2026-09-25)

Fuente: Solicitud Maestra § 12 (mediciones), § 13 (comparación inicial/final) y § 15.5 (regla
de cierre). Todas bajo `auth:sanctum` + `deny_api_clients` + `permission:ticket_view`; las de
escritura exigen además **`ticket_intervene`**.

| Método | Ruta | Permiso | Qué hace |
|---|---|---|---|
| `GET` | `/api/support/{ticket}/measurements` | `ticket_view` | Mediciones, comparación y estado de la regla 5 |
| `POST` | `/api/support/{ticket}/measurements` | `+ ticket_intervene` | Registra una medición |
| `PUT` | `/api/support/{ticket}/measurements/{id}` | `+ ticket_intervene` | Corrige una, mientras el ticket siga abierto |

**No existe `DELETE`** (devuelve 405). Una medición es la constancia de lo que se leyó, y el
§ 15.5 la convierte en requisito de cierre: poder esconderla equivaldría a poder saltarse el
requisito sin que constara.

**Mismo permiso que las intervenciones**, sin uno nuevo: el § 18 le da al Técnico de campo
«visita, evidencias, materiales, equipos, **pruebas finales**» en una sola frase, así que
partirlo en dos permisos separaría una capacidad que el documento describe como una.

#### Cuerpo del alta

```json
{
  "test_type": "RSSI",
  "value": "-76",
  "unit": "dBm",
  "measured_at": "2026-09-25T08:00:00",
  "source": "CPE",
  "phase": "inicial",
  "intervention_id": 12
}
```

Las seis del § 12 son obligatorias salvo `unit` («conectado» no tiene unidad).
`intervention_id` es opcional y debe pertenecer al mismo ticket — si no, **422**
`intervention_not_in_ticket`, y en la base lo impide además una clave foránea compuesta.

`phase` sólo admite `inicial`, `seguimiento` o `final`. `test_type` es **texto libre**: el
§ 12 enumera las mediciones en prosa sin asignarles código (criterio **D-06**).

#### Respuesta de la lectura

```json
{
  "data": [ /* mediciones, con su intervención */ ],
  "comparison": [
    { "test_type": "RSSI", "initial": "-76 dBm", "follow_up": null,
      "final": "-64 dBm", "complete": true }
  ],
  "final_test": {
    "present": true,
    "waiver": null
  }
}
```

`comparison` arma el «antes y después» del § 13 en el servidor, no en el navegador, para que
la regla de emparejamiento sea una sola y esté probada. Toma la **última** medición de cada
fase por tipo: si se volvió a medir, la buena es la de después.

#### La regla 5 del § 15 en propuesta y cierre

> «Exigir prueba final o justificación de por qué no fue posible.»

Es la única regla del § 15 con una **O**. Se aplica en `POST /support/{id}/propose-closure` y
en `POST /support/{id}/close`, y aparece en `closure_requirements.missing` del endpoint
`GET /support/{id}/transitions` para que la pantalla lo diga **antes** de abrir el modal.

Se cumple de dos maneras:

1. Existe al menos una medición con `phase = final`.
2. O se envían, en el mismo POST del cierre:

```json
{
  "reason": "…",
  "final_test_waiver_reason": "cliente_no_permitio",
  "final_test_waiver_note": "El abonado se retiró antes de terminar."
}
```

`final_test_waiver_reason` es de **lista cerrada** —el § 13 dice «seleccionar»— y la nota es
obligatoria en cuanto llega una razón (`required_with`), con 10 a 500 caracteres. Media
justificación no explica nada.

Los cinco códigos admitidos se publican en `GET /api/catalogs/ticket`:

| Código | Etiqueta | Origen en el documento |
|---|---|---|
| `cliente_no_permitio` | El cliente no permitió continuar | A.4 R14 · A.2 NF |
| `no_fue_posible_contactar` | No fue posible contactar al cliente | A.4 R15 · § 7 · A.2 NF |
| `equipo_sin_energia` | Equipo apagado o sin energía | A.1 S09 |
| `pendiente_tercero` | Pendiente de un tercero | § 7 · A.4 R11 |
| `otro` | Otro (explicar en la justificación) | § 15.8 |

El **cierre excepcional** (`/close-exception`) sigue pudiendo saltársela como cualquier otro
requisito, y entonces «Medición final o justificación…» aparece en
`metadata.requisitos_incumplidos` del evento.

#### Ampliación de `GET /api/catalogs/ticket`

**Aditiva**: las claves anteriores no cambian de forma. Se añaden

- `measurement_phases` — las tres fases con etiqueta.
- `final_test_waiver_reasons` — la lista **cerrada** de arriba.
- `measurement_suggestions` — sugerencias de `test_type` agrupadas por tecnología
  (Común / Radio / FTTH), transcritas del § 12. **No son códigos.**

#### Eventos que deja en el historial

`measurement_recorded` (con el tipo en `field` y el valor legible en `new_value`) ·
`measurement_updated` (con valor anterior y nuevo) · `final_test_waived` (con la razón en
`new_value` y la justificación en `metadata.note`).

#### Lo que no cambia

Un ticket **cerrado** no admite mediciones nuevas ni correcciones (**422**
`ticket_already_closed`); el camino es reabrirlo, que ya existe y deja evento. Un ticket
**archivado** responde **404**.

**`/v1/partner` no cambia.** Las mediciones, como el diagnóstico, las intervenciones, las
notas y los adjuntos, viven sólo en la API del panel (decisión **D-07**), con test de que no
se filtran.

### Intervenciones técnicas del ticket (PR F1 · 2026-09-23)

Fuente: Solicitud Maestra § 14. Todas bajo `auth:sanctum` + `deny_api_clients` +
`permission:ticket_view`; las de escritura exigen además **`ticket_intervene`**.

| Método | Ruta | Permiso | Qué hace |
|---|---|---|---|
| `GET` | `/api/support/{ticket}/interventions` | `ticket_view` | Lista las visitas con su evidencia enlazada |
| `POST` | `/api/support/{ticket}/interventions` | `+ ticket_intervene` | Registra una intervención |
| `PUT` | `/api/support/{ticket}/interventions/{id}` | `+ ticket_intervene` | Edita una **en curso** |
| `POST` | `/api/support/{ticket}/interventions/{id}/reopen` | `+ ticket_intervene` | Reabre una finalizada, con motivo |
| `POST` | `/api/support/{ticket}/interventions/{id}/evidence` | `+ ticket_intervene` | Enlaza un adjunto ya subido a la visita |

**No existe `DELETE`.** Una intervención no se borra: si está mal se reabre con motivo y se
corrige, y la corrección queda en el historial (§ 15.10). La ruta devuelve **405**.

#### Cuerpo del alta

```json
{
  "kind": "presencial",
  "technician_id": 34,
  "assistant_id": 41,
  "started_at": "2026-09-23T08:00:00",
  "finished_at": null,
  "finding": "Cable deteriorado entre PoE y CPE.",
  "action_taken": "Cambio de cable y realineación.",
  "outcome": "Servicio restablecido en sitio.",
  "next_step": "Vigilar 24 horas."
}
```

`kind`, `technician_id` y `started_at` son obligatorios. `kind` sólo admite `remoto` o
`presencial`. En la edición todos son opcionales.

`technician_id` y `assistant_id` se validan **contra el tenant de quien pide**, no contra
`users` entero: un id de otro ISP devuelve 422. El número de la intervención (`sequence`) lo
calcula el servidor, correlativo por ticket.

#### Respuestas de error

| Situación | Código | Cuerpo |
|---|---|---|
| Ticket archivado | **404** | Está fuera de la operación; hay que restaurarlo primero |
| Ticket o intervención de otro ISP | **404** | No se confirma que exista |
| Editar una finalizada | **422** | `error: intervention_finished` |
| Reabrir una en curso | **422** | `error: intervention_not_finished` |
| Reabrir sin motivo o con menos de 10 caracteres | **422** | `errors.reason` |
| Sin `ticket_intervene` | **403** | — |

#### Enlazar evidencia

```json
{ "attachment_id": 12, "evidence_type": "foto_sitio", "description": "Cable dañado antes del cambio." }
```

**No sube nada**: el archivo entra por el camino de siempre (`PUT /api/support/{id}` con
`attachments[]`), que ya lo deja en el bucket privado. Aquí sólo se dice de qué visita salió.
El adjunto debe pertenecer al mismo ticket — si no, **404**, y en PostgreSQL además lo impide
una clave foránea compuesta.

#### Lo que la respuesta NO trae

`file_path` dejó de serializarse en los adjuntos. Es la ruta interna del bucket; el archivo se
pide por `url` (vista previa, `inline`) o `download_url` (descarga, `attachment`), que pasan
por el endpoint autenticado.

**`/v1/partner` no cambia.** Las intervenciones, como el diagnóstico, las notas y los
adjuntos, viven sólo en la API del panel. Exponerlas al integrador es la decisión **D-07**,
todavía sin tomar, y hay un test que impide que se filtren por descuido.

#### Eventos que deja en el historial

`intervention_started` · `intervention_finished` · `intervention_edited` ·
`intervention_reopened` (con `field: finished_at`, el sello anterior en `old_value` y el motivo
en `metadata.reason`).

### Tickets simplificados (§ 133 · 2026-11-25)

#### Cola de tickets — `GET /api/support?page=1&tab=…`

Con `page` **o** `tab` la respuesta cambia de forma. Sin ninguno de los dos, `GET /api/support`
sigue devolviendo **el arreglo de siempre** (la ficha del cliente y los integradores lo usan así).

| Parámetro | Valores | Notas |
|---|---|---|
| `tab` | `open` (defecto), `mine`, `unassigned`, `new`, `in_progress`, `waiting`, `to_close`, `closed`, `all` | Por **grupo** de estado (`TicketWorkflow::GRUPOS`). `mine` = abiertos con `staff_id` de quien pide |
| `page`, `per_page` | `per_page` 5–100, defecto 25 | Paginación en el servidor |
| `search` | texto | `#123` = ese número. Una cifra suelta: número, teléfono o cédula. Si no: asunto, descripción, nombre y apellido del cliente, teléfono, dirección, cédula, IP. Insensible a mayúsculas (`ilike`), **no** a tildes |
| `priority` | código | |
| `staff_id` | id o `unassigned` | |
| `subject_id` | id o `other` | `other` = escritos a mano |
| `sort` | `urgency` (defecto) o `recent` | `urgency`: prioridad desc. y, a igual prioridad, el más viejo primero. `closed` ordena siempre por `closed_at` desc. |

```json
{
  "data": [{
    "id": 12, "subject": "Sin internet", "subject_id": 3,
    "status": "asignado", "status_label": "Asignado", "status_group": "en_curso",
    "priority": "urgent", "priority_label": "Urgente",
    "staff_id": 7, "staff": { "id": 7, "user_name": "Ana", "user_lastname": "Ruiz" },
    "user_id": 40, "user": { "id": 40, "user_name": "Luis", "user_lastname": "Pardo", "tel": "3001112233" },
    "customer_address": "Cra 5 # 10-20", "customer_city": "Chaguaní", "service_status": "suspendido",
    "no_charge": false, "no_charge_reason": null,
    "created_at": "…", "updated_at": "…", "closed_at": null
  }],
  "current_page": 1, "last_page": 3, "per_page": 25, "total": 61, "tab": "open",
  "counts": { "open": 61, "mine": 9, "unassigned": 4, "new": 12, "in_progress": 30,
              "waiting": 11, "to_close": 8, "closed": 540, "all": 601 },
  "workflow_mode": "formal"
}
```

Los `counts` respetan los filtros (`search`, `priority`, `staff_id`, `subject_id`) pero no la
pestaña, y salen de **una sola** consulta agrupada. La fila es liviana: sin notas ni adjuntos.
En el flujo simple, `status_label` es el nombre corto («En proceso»).

#### `GET /api/support/customer-options`

`{ data: [{ user_id, name, last_name, cedula, tel, address, city, ip_user, plan_name,
service_status, open_tickets }] }`. Sólo clientes del ISP de quien pide. **Nunca** credenciales
PPPoE/HotSpot. Exige `ticket_create` o `ticket_edit` (OR); `ticket_view` solo → **403**.

#### `GET /api/support/customer-context/{user}?exclude={ticket}`

```json
{
  "customer": { "user_id": 40, "name": "Luis", "last_name": "Pardo", "cedula": "79888777",
    "email": "…", "tel": "3001112233", "address": "Cra 5 # 10-20", "city": "Chaguaní",
    "latitude": null, "longitude": null, "ip_user": "10.20.0.31", "service_status": "suspendido",
    "is_fiber": true, "plan_name": "Fibra 50", "router_name": "CORE-1",
    "sectorial_name": "NAP-07", "sectorial_type": "nap", "olt_name": "OLT Centro",
    "nap_port": 3, "installation_date": "2025-04-02" },
  "open_tickets": [{ "id": 9, "subject": "…", "status": "radicado", "status_label": "Radicado",
    "status_group": "nuevo", "created_at": "…" }],
  "billing": { "pending_invoices": 1, "overdue_invoices": 1, "balance_due": 65000, "credit_balance": 0 }
}
```

`billing` es `null` si quien pide no tiene `view_billing` ni `view_invoices` — `null` significa
«no puedes verlo», no «sin deuda». `exclude` deja fuera de `open_tickets` el ticket desde el que se
mira (máximo 10). Cliente de otro ISP → **404**.

#### Ampliación de `GET /api/support/{ticket}/transitions`

Claves **aditivas**; las anteriores no cambian.

| Clave | Qué es |
|---|---|
| `workflow_mode` | `formal` o `simple` (columna `tenant.ticket_workflow_mode`) |
| `status_group` | `nuevo` · `en_curso` · `en_espera` · `para_cerrar` · `cerrado` |
| `next_step` | `{ kind: "transition", code, label }` (el paso normal, sólo si quien pide puede mover el estado), `{ kind: "close", code: "cerrado", label }` o `null` |
| `checklist` | `[{ key, label, ok }]` con `key` ∈ `status`, `confirmed_cause`, `solution`, `result`, `prueba_final`. En el simple sólo `solution` |
| `requires_final_test` | `false` en el simple |
| `transitions[].group`, `transitions[].primary` | Grupo del destino y si es el paso principal |

En el **flujo simple** cambian también los valores: `transitions` ofrece `en_intervencion`, las
cinco esperas y `duplicado` desde cualquier estado vivo; `actions.close` es `true` desde
cualquier estado vivo; `close_path` es `[]`; las etiquetas son las cortas («Abierto»).

#### El modo y los endpoints del ciclo de vida

| Endpoint | Formal (de siempre) | Simple |
|---|---|---|
| `PATCH /status` | Matriz `TRANSICIONES` | Matriz simple: `en_intervencion`, esperas, `duplicado` desde cualquier estado vivo |
| `POST /close` | Desde `PUEDE_CERRAR_DESDE`; exige `confirmed_cause`, `solution`, `result` y prueba final; `solucion_temporal` → 422 (cierre especial) | Desde cualquier estado vivo; exige sólo `solution` |
| `POST /propose-closure` | Desde `PUEDE_PROPONER_DESDE`; exige `solution`, `result` y prueba final | Desde cualquier estado vivo; exige sólo `solution` |
| `PUT /support/{id}` con el primer `staff_id` | Si el ticket estaba en `radicado`/`en_clasificacion`/`open`/`reabierto`, pasa a `asignado` | No mueve el estado |

Los permisos **no cambian** con el modo.

#### Ampliación de `GET /api/catalogs/ticket`

`statuses` **no cambia** (ni forma ni etiquetas). Se añaden:

- `workflow_mode`: `formal` | `simple`.
- `status_display`: `{ "<code>": { "label": "…", "group": "…" } }` — el nombre que se le muestra al
  usuario (el corto, en el simple) y el grupo de cada estado.
- `status_groups`: `[{ code, label }]` de los cinco grupos.

#### `PUT|PATCH /api/tenant/config` — `ticket_workflow_mode`

`formal` | `simple` (`manage_tenant`). Otro valor → **422**. Ver §18.

### Workflow formal del ticket (2026-09-19)

Fuente: Solicitud Maestra §7 (ciclo de vida), §15 (reglas de cierre) y §18 (roles). CNO
confirmó estados y transiciones por chat el 11/09/2026.

**El estado salió del `PUT`.** `PUT /api/support/{id}` **ignora** `status` si llega — se ignora
en vez de dar 422 porque la pantalla de edición reenvía el formulario entero. Mover el estado es
una transición, y valida de dónde viene el ticket.

**`PATCH /api/support/{id}/status`** — transición ordinaria.

| Campo | Regla |
|---|---|
| `status` | **obligatorio**, código vigente del catálogo |
| `reason` | opcional, máx. 500. Si llega, queda como evento `transition_note` |
| `duplicate_of_id` | **obligatorio si `status = duplicado`** (§16.3) |
| `parent_ticket_id` | **obligatorio si `status = asociado_incidente_masivo`** (§16.3) |

| Error | Cuándo |
|---|---|
| `ticket_transition_not_allowed` (422) | La matriz no admite ese salto. La respuesta trae `allowed` con los destinos válidos |
| `ticket_same_status` (422) | El ticket ya está ahí. **No genera evento** |
| `ticket_close_requires_endpoint` (422) | El destino es `cerrado`: usa el endpoint de cierre |

**`GET /api/support/{ticket}/transitions`** — lo que la interfaz lee para no mantener su propia
copia de la matriz:

```json
{ "status": "servicio_restablecido", "is_archived": false,
  "transitions": [ { "code": "en_observacion", "label": "En observación" } ],
  "actions": { "propose_closure": true, "close": true, "close_exception": true, "reopen": false },
  "closure_requirements": { "missing": [], "complete": true } }
```

**`POST /api/support/{id}/propose-closure`** — §18 se la da al Técnico de campo. **No cierra**:
deja el ticket en `en_observacion`, el estado que el documento coloca justo antes de CERRADO.
Exige `reason` (10–500) y que el expediente tenga **acción y resultado** (reglas 2 y 3 del §15);
**no** exige causa confirmada, que es potestad del Supervisor. Evento `closure_proposed`.

**`POST /api/support/{id}/close`** — exige las tres reglas del §15 que el modelo puede sostener:
`confirmed_cause`, `solution` y `result`. `reason` es opcional. Sólo desde un estado en que el
servicio ya volvió. Sella `closed_at` **sin tocar** `resolved_at`. Evento `ticket_closed`.

| Error | Cuándo |
|---|---|
| `ticket_closure_requirements_missing` (422) | Falta alguno. La respuesta trae `missing` y `details` |
| `ticket_cannot_close_from_status` (422) | El servicio todavía no está restablecido |
| `ticket_already_closed` (422) | Ya es terminal |

**`POST /api/support/{id}/close-exception`** — §15.1 («salvo excepción autorizada y
justificada») y §18 («cierre especial»). `reason` **obligatorio** (10–500). Registra en
`metadata.requisitos_incumplidos` **qué faltó**, y deja evento propio `ticket_closed_exception`
— no un `ticket_closed`. Si no falta nada responde **422 `ticket_no_exception_needed`**: usarlo
sin que falte un requisito ensuciaría la auditoría.

**`POST /api/support/{id}/reopen`** — `reason` obligatorio (10–500). Deja el ticket en
`reabierto` (§7 lo lista como auxiliar). **No borra `closed_at`**: §19.5 pide que los timestamps
se conserven sin sobrescritura. Evento `ticket_reopened` con `from`, `to` y el `closed_at`
anterior en `metadata`.

Se reabre desde los cuatro estados terminales —`cerrado`, `duplicado` y los legacy `closed` y
`resolved`—, declarados en `TicketWorkflow::REAPERTURA`. Desde cualquier otro responde **422
`ticket_not_closed`**, y lo mismo si ya está reabierto.

**No se puede reabrir por la transición genérica.** `PATCH .../status` con destino `reabierto`
responde **422 `ticket_reopen_requires_endpoint`**, aunque quien lo pida tenga `ticket_reopen`:
la puerta es el endpoint, porque es el único que exige el motivo. Por eso la pareja
`cerrado → reabierto` vive en `REAPERTURA` y **no** en la matriz general — si estuviera ahí,
cualquiera con `ticket_transition` reabriría sin permiso y sin motivo.

**`GET /api/support/{ticket}/transitions` dice POR QUÉ no se puede reabrir**, no sólo si se
puede. Campos añadidos:

| Campo | Valores |
|---|---|
| `is_terminal` | El estado actual no admite transiciones ordinarias |
| `status_label` | Etiqueta del estado, para no recalcularla en el cliente |
| `reopen_blocked_by` | `archived` · `not_closed` · `permission` · `null` si sí se puede |
| `reopen_permission` | El permiso que haría falta (`ticket_reopen`) |

Existe porque sin ello la interfaz no podía distinguir «me falta un permiso» de «la pantalla
está rota»: es exactamente lo que ocurrió cuando `ticket_reopen` no se había repartido.

**Y lo mismo para cerrar (2026-11-25).** El botón de cierre sólo cabe en cinco estados; fuera de
ellos el operador no sabía por qué no aparecía («no me deja cerrar»):

| Campo | Valores |
|---|---|
| `close_blocked_by` | `archived` · `terminal` · `status` (el estado aún no admite cierre) · `permission` (falta `ticket_close`) · `null` |
| `close_permission` | `ticket_close` |
| `close_path` | `[{code, label}]`: los estados que faltan hasta «Servicio restablecido», por el recorrido normal (`TicketWorkflow::caminoAlCierre`; nunca por incidente masivo, solución temporal, pausas ni diagnóstico remoto). `[]` si ya se puede cerrar o si es terminal |
| `can_walk_close_path` | Quien pide tiene `ticket_transition` y hay camino. La pantalla recorre el camino con un `PATCH .../status` por paso: no hay endpoint de «salto», cada paso es una transición normal con su evento |

**Un ticket archivado está fuera del workflow.** Las cinco operaciones devuelven **404**: hay que
restaurarlo primero (PR C).

**El contrato de socios no cambia.** `/v1/partner/tickets` sigue devolviendo `open`,
`in_progress`, `resolved` y `closed` — la equivalencia la declara `ticket_status.legacy_code` —
y el filtro `?status=open` sigue trayendo también los `radicado` y `en_clasificacion`.

**Archivado** (PR C · 2026-09-13). Sustituye definitivamente al borrado de tickets, que sigue
respondiendo 403. Concedido por migración sólo a los roles con `code = 'admin'`.

`POST /api/support/{ticket}/archive`

| Campo | Regla | Cuándo |
|---|---|---|
| `reason` | **obligatorio**, 10–500 caracteres | siempre |
| `confirm_ticket_id` | **obligatorio**, debe ser igual al id del ticket | siempre — es la doble confirmación, y se valida en el servidor |
| `reason_code` | `duplicate` \| `registration_error` | **obligatorio** si el ticket está `open` o `in_progress` |
| `acknowledge_active` | debe ser verdadero | **obligatorio** si el ticket está `open` o `in_progress` |

Rechaza con **422** y `error: ticket_has_active_charge` si el ticket tiene una factura en
`draft`, `issued`, `paid`, `partial` u `overdue` — es decir, cualquier cargo sin anular. Con
`void` o `cancelled` sí archiva.

Rechaza con **422** y `error: ticket_confirmation_mismatch` si el número escrito no coincide.
Archivar un ticket ya archivado es **404**, no una operación idempotente.

`POST /api/support/{ticket}/restore` exige sólo `reason` (10–500). Restaurar un ticket que no
está archivado es **404**.

Los dos registran un evento append-only en el historial: `ticket_archived` y `ticket_restored`,
con el motivo en `metadata` y el actor resuelto del servidor.

**El ticket archivado en el JSON.** El contrato **no** expone `deleted_at`. Expone:

```json
{ "id": 25, "is_archived": true, "archived_at": "2026-09-13T14:02:11.000000Z",
  "archived_reason": "Duplicado del ticket #24.",
  "archiver": { "id": 7, "user_name": "Ana", "user_lastname": "Ríos" } }
```

**Qué deja de responder un archivado.** `PUT /api/support/{id}`, `POST .../message` y
`PATCH .../status` devuelven **404**: está fuera de la operación. Siguen respondiendo el
detalle, el historial, los cargos y los adjuntos, **sólo** para quien tiene `ticket_archive` o
`ticket_restore`; para todos los demás también son 404, no 403, para no revelar que existe.

**No sale por `/v1/partner`.** El contrato del integrador excluye los archivados siempre, con
un `whereNull` explícito además del scope, y hay un test que lo fija.

**Historial** (PR #3). `GET /api/support/{ticket}/history` devuelve la paginación estándar de
Laravel con los eventos más recientes primero. Acepta `per_page` (máx. 100).

```json
{
  "data": [
    {
      "id": 412,
      "support_ticket_id": 25,
      "actor_user_id": 47,
      "actor": { "id": 47, "user_name": "Juan", "user_lastname": "Restrepo" },
      "event_type": "confirmed_cause_changed",
      "field": "confirmed_cause",
      "old_value": null,
      "new_value": "RF",
      "metadata": { "new_label": "Radiofrecuencia" },
      "source": "web",
      "created_at": "2026-08-25T14:02:11.000000Z"
    }
  ],
  "current_page": 1
}
```

> **Sólo lectura.** No existen `POST`, `PUT` ni `DELETE` sobre el historial, y el modelo lanza
> si algún código intenta modificar o borrar un evento: el requerimiento exige que la
> auditoría no sea editable desde la operación ordinaria.
>
> `old_value`/`new_value` llevan el **código estable**, no ids internos. La etiqueta que se
> muestra viaja congelada en `metadata`, porque las etiquetas del catálogo son editables y el
> historial debe seguir diciendo lo que el operador vio ese día.

> **Nada de esto está en `/v1/partner`.** Catálogos, diagnóstico e historial viven sólo en la
> API del panel; exponerlos al integrador es una decisión abierta (D-07).

---

### 16.1 Equipos de una visita de soporte (2026-09-23)

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/support/{id}/equipment` | `view_support` **o** `ticket_view` | Líneas movidas en el ticket (entregas y retiros) |
| `GET` | `/api/support/{id}/equipment/available` | `view_support` **o** `ticket_view` | Qué puede mover **este** usuario en **este** ticket |
| `POST` | `/api/support/{id}/equipment` | `view_support` **o** `ticket_edit` | Entrega un equipo o material, o **retira** uno del cliente |
| `DELETE` | `/api/support/{id}/equipment/{item}` | `view_support` **o** `ticket_edit` | Deshace la línea y deja el inventario como estaba |

> **Estas cuatro rutas nunca exigieron `staff_profile`** (retirado de todo `/api/support/*` el 2026-11-26, P-45).
> Ese middleware sólo deja pasar los códigos de rol `admin` y `staff`, y quien carga el equipo en
> la visita es el **técnico de campo**. Metidas en ese grupo, la sección existiría para todos
> menos para quien tiene que usarla — que es el mismo motivo por el que las de instalación
> tampoco están dentro. Los permisos son los **ya existentes**: uno nuevo nace apagado en todos
> los roles ya sembrados y dejaría a los administradores actuales sin la sección hasta que
> alguien corriera un backfill (ver §69 de `BITACORA_TECNICA.md`).

**El ticket mueve inventario en dos sentidos**, que es lo que lo distingue de la orden de
instalación. `direction` lo decide:

| `direction` | Campos | Qué hace |
|---|---|---|
| `out` (por defecto) | `device_id` | Entrega un equipo con serial: queda `installed` a nombre del cliente del ticket |
| `out` | `stock_id`, `quantity`, `source_type`, `source_id` | Gasta material del custodio indicado |
| `in` | `device_id`, `source_type`, `source_id` | **Retira** del cliente un equipo que ya tenía y lo devuelve al inventario |
| `in` | `device_id`, `source_type: 'scrap'` | **Retira y da de baja**: el equipo volvió inservible y no vuelve a circular |

En `direction: 'in'`, `source_type`/`source_id` es **el destino** —a dónde va el equipo—, no el
origen. `source_type: 'branch'` admite `source_id: null` («bodega sin sucursal»);
`source_type: 'user'` lo exige; `source_type: 'scrap'` no lleva id.

> **`scrap` no es un custodio, es la baja.** El equipo pasa a `status = retired`, sin
> `customer_id` ni `user_id`, y el kardex escribe `baja` en vez de `devolucion`. Se distingue
> del retiro normal porque **un aparato muerto devuelto a bodega cuenta como disponible**, y
> alguien lo va a prometer en la siguiente instalación. Como origen de una entrega responde
> **422**: de la chatarra no sale nada. Deshacer la línea revierte también la baja y el equipo
> vuelve a figurar en casa del cliente.

`available` responde `{ sources, devices, materials, installed, return_targets }`, ya filtrado
por custodia: lo del propio usuario, lo del **técnico asignado al ticket** (`staff_id`) y las
bodegas sólo si tiene `view_inventory`. `installed` es lo que el cliente tiene encima hoy —la
lista de lo retirable— y sale de `inventory_device`, no de las hojas de instalación: lo que
importa es dónde está el equipo ahora, no por qué papel llegó ahí, así que también aparece un
aparato que entró por carga masiva. `return_targets` son los destinos válidos de un retiro:
`sources` **más** la baja, que va aparte porque de ella no se puede tomar nada.

Respuestas de error que conviene esperar (todas **422**, con el motivo en `errors`):

| Caso | Clave |
|---|---|
| El equipo ya está instalado en otro cliente | `device_id` |
| Se intenta retirar un equipo instalado en **otro** cliente | `device_id` |
| Se intenta retirar algo que no está instalado en nadie | `device_id` |
| El equipo lo tiene otro técnico en custodia | `source` |
| Se devuelve a bodega sin `view_inventory` | `destination` |
| El ticket está **archivado** o no tiene cliente | `ticket` |

Un ticket archivado **sí** se puede consultar (`GET` responde 200): los equipos que se movieron
son parte del expediente. Lo que no admite es escritura.

Cada alta y cada baja deja además un evento en el historial del ticket
(`equipment_added` / `equipment_removed`, con `metadata.direction`, `metadata.label` y
`metadata.scrapped`) y una
línea de kardex con `inventory_movements.support_ticket_id` apuntando al ticket. Todas las
escrituras pasan por `InventoryLedger`: **no existe forma de mover existencias sin dejar el
rastro**, porque el saldo y el historial se escriben en la misma transacción.

**Cargar un equipo NO lo cobra.** La respuesta trae `item.unit_price` con el precio congelado del
catálogo para que la interfaz lo precargue en el formulario de cargo, pero facturar sigue siendo
`POST /api/support/{id}/charge`, con su propia decisión y su propio bloqueo por `no_charge`. Las
líneas `in` llegan con `unit_price: null`: un retiro no se cobra.

### 16.2 Tablero y exportación (PR #7 · 2026-11-03; portado en KAN-129 desde 704cb65)

`GET /api/support/statistics` y `GET /api/support/export` exigen `ticket_export` —la capacidad
del Auditor / gerencia en el § 18— y aceptan **los mismos filtros** por query string, validados
en `App\Support\TicketReportFilters`. Lo que se ve en el tablero y lo que se descarga salen del
mismo conjunto.

| Parámetro | Valor | Efecto |
|---|---|---|
| `status`, `priority`, `category` | código del catálogo (o `all`) | Un código inexistente no devuelve nada; no se ignora |
| `status_group` | `nuevo`, `en_curso`, `en_espera`, `para_cerrar`, `cerrado` | Grupo de estado (`TicketWorkflow::GRUPOS`), igual en el flujo simple y el formal. Otro valor → 422. KAN-129 |
| `subject_id` | id, `other` o `all` | `other` = asunto escrito a mano |
| `staff_id` | id, `unassigned` o `all` | Técnico asignado |
| `router_id` | id | Router de la **ficha del cliente** (infraestructura) |
| `sectorial_id` | id | Sectorial del **ticket** (infraestructura) |
| `created_from`, `created_to` | `YYYY-MM-DD` | Día calendario **de Bogotá**: se convierte a un rango UTC. `created_to` < `created_from` → 422 |
| `search` | texto (≤ 200) | Asunto o descripción (`whereLike`) |

Los tickets **archivados** no entran en ninguno de los dos.

**Tablero.** Conserva todas las claves anteriores y añade:

```json
{
  "resolution_time": { "count": 10, "avg_hours": 5.5, "median_hours": 5.5, "p90_hours": 9.1, "p95_hours": 9.55, "excluded": 0, "from_closure": 2 },
  "closure_time":    { "count": 8,  "avg_hours": 30.2, "median_hours": 24.0, "p90_hours": 60.4, "p95_hours": 71.0, "excluded": 0 },
  "workflow_mode": "formal",
  "timezone": "America/Bogota",
  "filters": { "router_id": "3" },
  "filter_options": { "routers": [{ "id": 3, "name": "Torre Norte" }], "sectorials": [{ "id": 7, "name": "Nodo Centro" }] }
}
```

- Tiempos de **calendario** desde `created_at`, en **horas** con dos decimales; las esperas
  (`pendiente_*`, `no_fue_posible_contactar`) cuentan. Percentiles por interpolación lineal, el
  método `PERCENTILE.INC` de Excel, para que el cliente obtenga la misma cifra al recalcular sobre
  la exportación. Definiciones sobre el flujo de `main` (KAN-129, ARQUITECTURA § 15.9):
  - `resolution_time` (**solución**): hasta `resolved_at` (primer «Servicio restablecido») o, si
    no lo hay, hasta `closed_at` de un ticket hoy en `cerrado`/`closed` — el caso del flujo
    simple. `from_closure` cuenta cuántos se midieron así.
  - `closure_time` (**cierre**): hasta `closed_at`, sólo tickets **hoy** cerrados. Un reabierto vivo
    no entra; uno reabierto y vuelto a cerrar se mide hasta el último cierre.
  - `resolved_this_month`: tickets cuyo momento de solución cae en el mes de Bogotá, estén donde
    estén hoy.
  - `by_status`: en un ISP **simple**, con las etiquetas cortas («Abierto», «En proceso»…) y las
    filas del mismo nombre sumadas. `workflow_mode` dice cuál aplica.
- **Tenant.** Siempre el de la sesión. Un usuario **sin** `tenant_id` recibe **403**
  (`error: tenant_required`), salvo en `statistics` el superadministrador de plataforma
  (`users.is_superadmin`), que conserva el tablero de todos los ISP. `export` exige ISP siempre.
- Sin tickets en la distribución, los valores son `null`, no `0`.
- `excluded`: duraciones negativas (resolución anterior al radicado, por datos importados) que se
  descartan para no mover la mediana en silencio.
- `avg_resolution_time` (días, un decimal) se mantiene por compatibilidad y ahora sale de la misma
  distribución.
- `resolved_this_month` y `monthly_trend` cortan por el mes **de Bogotá**.
- `filter_options` trae id y nombre de routers y sectoriales del ISP, para que el Auditor filtre sin
  necesitar `manage_routers` ni `view_sectorials`.

**Exportación.** `text/csv; charset=UTF-8`, separador `;`, BOM y coma decimal (el formato de los
exports de Finanzas, `ExportsCsv`). Nombre `tickets-YYYY-MM-DD.csv`. Columnas: ticket, creado,
estado (etiqueta y código), prioridad, categoría, asunto, descripción, cliente, cédula, router,
sectorial, técnico, los cinco campos del diagnóstico **con etiqueta y código por separado** (la
etiqueta es editable; el código no), resuelto, cerrado, horas hasta solución y **con qué se midió**
(`restablecimiento` o `cierre`), horas hasta cierre (vacío si hoy no está cerrado), **horas en
espera** (reconstruidas del historial; informativas, no se restan), **reaperturas**, número de
intervenciones, sin cobro y su motivo. En un ISP simple, «Estado» lleva la etiqueta corta y
«Código estado» el código. Las fechas van en **America/Bogota** y la zona va en la cabecera de la
columna; «Cerrado» es el último cierre registrado (en un reabierto, el anterior).

- **Streaming, sin tope de filas.** `ExportsCsv::streamCsv()` recorre la consulta con
  `lazy(500)` (lotes de 500, con los `with()` aplicados por lote) y escribe a la salida a medida
  que lee: la memoria no crece con el ISP y no hay un máximo de filas.
- **Inyección de fórmulas.** Todo texto libre pasa por `csvText()`: una celda que empieza por `=`,
  `+`, `-`, `@`, tabulador o retorno sale con un apóstrofo delante, que Excel muestra como texto.
  Los importes y las fechas no se tocan.
- **Sin columnas sensibles**: ni contraseñas ni tokens. La cédula va completa, como en la ficha
  del ticket (`customer-context`), que tampoco la enmascara.

**Incidentes y reincidencia (KAN-129 R2b · 2026-12-10).** El tablero trae dos claves más:

```json
{
  "incidents":  { "mass_incidents": 2, "associated_tickets": 31, "duplicates": 4,
                  "affected_services": 158, "affected_confirmed": 118, "affected_estimated": 40,
                  "customer_minutes": 15420, "ongoing": 1, "without_affected": 0 },
  "recurrence": { "base": 120, "windows": { "7": { "count": 6, "rate": 5.0 }, "30": { "count": 15, "rate": 12.5 }, "90": { "count": 27, "rate": 22.5 } } }
}
```

- `customer_minutes` suma **sólo los masivos ya restablecidos**. `ongoing` son los que siguen
  abiertos y `without_affected` los que no tienen cifra.
- `recurrence`: de los tickets del filtro **con cliente y que no son duplicados** (`base`), cuántos
  tuvieron otro del mismo cliente en los N días anteriores, aunque caiga fuera del filtro de fechas.
  `rate` es porcentaje, o `null` si `base` es 0.
- **Un duplicado, o un ticket con `parent_ticket_id`, no entra** en `resolution_time`,
  `closure_time` ni `resolved_this_month`. Sí en `total_tickets` y `by_status`.

El CSV termina con siete columnas más: **Modalidad**, **Incidente padre**, **Duplicado de**,
**Servicios afectados**, **Cifra de afectados**, **Contactos asociados** y **Minutos-cliente** (las
cuatro últimas, sólo en los masivos). En un duplicado o un asociado, las horas y «Solución medida
por» van **en blanco**.

### 16.3 Incidentes masivos, duplicados y afectación (KAN-129 R2b · 2026-12-10)

**Alta.** `POST /api/support` acepta:

| Campo | Regla |
|---|---|
| `modality` | `individual` (por defecto) o `masivo` |
| `sectorial_id` | **obligatorio en un masivo**: el elemento de red que falló |
| `user_id` | obligatorio en un individual, **prohibido en un masivo** (422) |
| `affected_services` | entero 0–1.000.000, opcional, **sólo en un masivo** |
| `affected_services_basis` | `estimado` o `confirmado`; obligatorio si hay cifra |

`PUT /api/support/{id}` corrige las dos últimas con `ticket_edit`; `affected_services: null` borra
ambas. Evento `affected_services_changed` (`"120 (estimado)"` → `"118 (confirmado)"`). Un masivo no
puede quedarse sin `sectorial_id` (422), y `POST .../charge` responde **422** en `user_id`: no hay a
quién cobrarle.

**Vincular es una transición.** `PATCH /api/support/{id}/status`:

| Destino | Exige | 422 en ese campo si el objetivo… |
|---|---|---|
| `duplicado` | `duplicate_of_id` | no existe o es de otro ISP; es el mismo ticket; ya es un duplicado; alguno de los dos es masivo; es de **otro cliente** |
| `asociado_incidente_masivo` | `parent_ticket_id` | no existe o es de otro ISP; es el mismo ticket; **no es masivo**; ya está cerrado; o el propio ticket es masivo |

Vínculo y estado van en la misma transacción, con evento `duplicate_linked` o `incident_linked`.
`GET .../transitions` marca cada destino con `requires_link` (`duplicate_of_id`, `parent_ticket_id`
o `null`) y a un masivo no le ofrece ninguno de los dos. Sirve igual en el flujo simple y el formal.

- **Arrastre.** Cuando un masivo pasa a `servicio_restablecido`, `en_observacion` o `cerrado` —por
  `status`, `propose-closure`, `close` o `close-exception`—, los que **siguen** en
  `asociado_incidente_masivo` pasan a `servicio_restablecido` con evento `restored_by_incident`. La
  respuesta trae `restored_children`. No se cierran y no se les envía correo (P-151).
- **Soltarse.** Un asociado que pasa a trabajo, espera o duplicado pierde `parent_ticket_id` (evento
  `incident_unlinked`). Reabrir un duplicado suelta `duplicate_of_id`.

**`GET /api/support/open-for?user_id=&sectorial_id=&exclude=`** — hasta 20 de cada:

```json
{ "open_tickets":     [ { "id": 41, "subject": "Sin internet", "status": "asignado", "status_label": "Asignado", "status_group": "en_curso", "is_terminal": false, "modality": "individual", "created_at": "…", "is_archived": false } ],
  "active_incidents": [ { "id": 39, "subject": "Caída Nodo Centro", "…": "…", "sectorial": { "id": 7, "name": "Nodo Centro", "element_type": "nodo" }, "children_count": 12 } ] }
```

`active_incidents`: masivos abiertos sobre el `sectorial_id` u `olt_id` de la ficha del cliente, el
`sectorial_id` pedido, o un **ancestro** de cualquiera. Sin `user_id` ni `sectorial_id`, todos los
del ISP. Un superadministrador de plataforma recibe los del ISP de aquello por lo que pregunta.

**`GET /api/support/network-elements`** — `{ "data": [ { "id", "name", "element_type", "parent_name" } ] }`.
Existe porque `GET /sectorials` pide permisos de otros módulos. Sin IP ni credenciales.

**`GET /api/support/{ticket}/links`** — `modality`, `sectorial`, `parent`, `duplicate_of`,
`incident_children` (con `customer`), `duplicates`, y además:

```json
{ "recurrence": {
    "windows": { "7":  { "service": 1, "symptom": 1, "cause": 0, "infrastructure": 1 }, "30": { "…": 0 }, "90": { "…": 0 } },
    "previous": [ { "id": 30, "subject": "…", "status": "cerrado", "status_label": "Cerrado", "created_at": "…" } ] },
  "impact": { "affected_services": 120, "basis": "confirmado", "contacts": 2,
              "duration_minutes": 90, "customer_minutes": 10800, "ongoing": false } }
```

- `recurrence`: tickets radicados **antes** de éste, sin duplicados ni archivados. `service`,
  `symptom` y `cause` son del mismo cliente; `infrastructure`, del mismo elemento de red.
- `impact` es `null` si no es masivo. `contacts` son sus asociados. La duración va del radicado al
  restablecimiento (o al cierre, si no pasó por él); en curso corre hasta ahora con `ongoing: true`.

**La cola** (`GET /api/support?tab=`) acepta `modality` (`individual`, `masivo`) y cada fila trae
`modality`, `sectorial` (en un masivo), `children_count`, `parent_ticket_id` y `duplicate_of_id`.

---

## 17. Personal, roles y permisos

| Método | Ruta | Permiso |
|---|---|---|
| `GET/POST` | `/api/staff` | `view_staff` |
| `GET/PUT/DELETE` | `/api/staff/{id}` | `view_staff` |
| `GET` | `/api/roles` | **solo autenticación** |

**`email_tenant` en `POST /api/staff` y `PUT /api/staff/{id}` (desde 1.6.1, § 146):**

- Se guarda en **minúsculas y ASCII**, con `User::sanitizeEmail`, igual que el
  de los clientes.
- `422` en `email_tenant` si no tiene la forma `usuario@dominio` con **una
  sola @**, por ejemplo `@dominio` o el dominio repetido
  `x@dominio@dominio`.
- `422` en `email_tenant` si lo usa otra cuenta **activa**, aunque cambien las
  mayúsculas. Se busca en **todas** las empresas, porque el login no mira el
  tenant.
- Si lo tiene una cuenta **desactivada**, se le libera renombrando su usuario
  a `…_deleted_<timestamp>`, como ya se hacía con su `email`.
- En `PUT`, no mandarlo o mandarlo vacío **conserva** el usuario actual.
  La pantalla «Editar usuario» solo lo envía si el operador lo cambió o si el
  guardado está mal formado.
| `POST/PUT/DELETE` | `/api/roles[/{id}]` | `manage_roles` |
| `GET` | `/api/roles/permissions` | `manage_roles` |

> `GET /api/roles` quedó abierto a cualquier usuario autenticado a propósito: los desplegables
> de personal lo necesitan. La creación/modificación sigue protegida.

`GET /api/roles/permissions` devuelve el catálogo agrupado de
`App\Constants\Permissions::getAllPermissions()`:

```
Clientes · Facturas · Contabilidad · Infraestructura · Inventario · Soporte · Facturación · Sistema
```

---

## 18. Tenant y plantillas de documentos

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/api/tenant/maps-config` | auth | Config de mapas (para que un no-admin vea el mapa) |
| `GET` | `/api/tenants/{id}` | `manage_tenant` | Datos del tenant |
| `PUT` | `/api/tenants/{id}` | `manage_tenant` | Actualiza |
| `PUT/PATCH` | `/api/tenant/config` | `manage_tenant` | Configuración. Incluye `ticket_workflow_mode` (`formal` o `simple`, § 133; ver §16 «Tickets simplificados») |
| `POST` | `/api/tenant/logo` | `manage_tenant` | Sube el logo |
| `GET` | `/api/document-templates` | `manage_document_templates` | Lista plantillas |
| `GET` | `/api/document-templates/{type}` | `manage_document_templates` | Obtiene una |
| `PUT` | `/api/document-templates/{type}` | `manage_document_templates` | Actualiza el HTML |
| `POST` | `/api/document-templates/{type}/reset` | `manage_document_templates` | Restaura la plantilla por defecto |
| `POST` | `/api/document-templates/{type}/preview` | `manage_document_templates` | Vista previa renderizada |

`{type}` ∈ {`invoice`, `contract`, `installation`}. **No hay restricción `->where()` en la
ruta a propósito**: un valor inválido debe llegar al controlador para que
`assertValidType()` devuelva un `404` JSON limpio en vez de caer en el catch-all de la SPA.

**`GET /api/document-templates/{type}`** — además de `body_html`/`is_active`/`has_draft`,
devuelve:
- `is_advanced_mode` (bool) — si la plantilla usa el shell fijo o el documento HTML completo.
- `page_size` / `page_orientation` (string) — tamaño y orientación del PDF. Nunca vienen vacíos: si la fila no existe o los tiene en `NULL`, la respuesta trae los defaults (`"a4"` / `"portrait"`).
- `page_sizes` / `page_orientations` — valores aceptados, para poblar los selectores del editor sin duplicar la lista en el frontend.
- `starters` — plantillas base con las que el tenant puede empezar, **sin el cuerpo**: `[{slug, name, description, advanced, page_size, page_orientation}]`. Los cuerpos pesan varios KB cada uno y esto se pide en cada carga del editor.
- `placeholders` — whitelist de placeholders **escalares** para el tipo (`config/document_placeholders.php`), `{token: etiqueta}`.
- `block_placeholders` — whitelist de placeholders **de bloque** para el tipo (`config/document_placeholder_blocks.php`), mismo formato. Los 3 tipos incluyen `empresa.logo` (auditoría 2026-08-03) — `contract` ya no está vacío. `contract` también incluye `contrato.firma_cliente` (auditoría 2026-08-04) — necesario en modo avanzado, donde no hay shell fijo que la imprima por su cuenta (ver `docs/ARQUITECTURA.md`).
- `page_metrics` (2026-08-06) — geometría **real** de dompdf para las 6 combinaciones de tamaño × orientación, indexada por `"{tamaño}:{orientación}"`. El editor visual dibuja la hoja y los cortes de página con estos números y **no calcula ninguno**: cuando los calculaba por su cuenta (constantes copiadas a ojo, 1,27 cm de margen en vez de los 1,2 cm reales) prometía que un diseño cabía y en el PDF se desbordaba.
- `editor_base_css` (2026-08-06) — CSS con el que el navegador del editor imita los defaults de dompdf (margen del `body`, familia, `font-size`, `line-height`). Se inyecta **antes** del `<style>` del tenant, así que él sigue ganando en todo lo suyo.
- `editor_fragment_css` (2026-08-06) — tipografía del shell fijo, para el **modo seguro**: ahí el fragmento va dentro de `.custom-block` del shell y hereda su letra, no la del documento completo.
- `logo_url` (2026-08-06) — URL pública del logo del tenant, o `null` si no ha subido ninguno. Es el mismo archivo que el servidor inserta en el PDF por `{{empresa.logo}}`; el editor lo usa para dibujar ese marcador como imagen en vez de como texto.

```json
{
  "page_metrics": {
    "a4:portrait": {
      "page_size": "a4", "page_orientation": "portrait",
      "margin_px": 45,
      "paper_width_px": 794, "paper_height_px": 1123,
      "printable_width_px": 703, "printable_height_px": 1032
    },
    "a4:landscape": { "…": "…" }
  },
  "editor_base_css": "html{margin:0;padding:0}\nbody{…line-height:1.2}",
  "editor_fragment_css": "body{…font-family:\"DejaVu Sans\", sans-serif;font-size:12px…}",
  "logo_url": "https://…/storage/tenant_logos/7/logo.png"
}
```

> Todos salen de `App\Services\Templates\PdfPageGeometry`, que es la única definición de estos
> números. `PdfPageGeometryTest` los contrasta contra el dompdf instalado (su hoja de estilos,
> `CPDF::$PAPER_SIZES`, `Css\Style::$default_line_height`) y contra el Blade de cada shell, y
> falla si se separan.

**`GET /api/document-templates/{type}/starters/{slug}`** — cuerpo de una plantilla base, para
cargarla en el editor. **No persiste nada**: el tenant la recibe como borrador y decide si la
guarda. `404` si el slug no está en `config/document_template_starters.php` para ese tipo.

```json
{
  "data": {
    "slug": "crc-colombia",
    "name": "Contrato único CRC (Colombia)",
    "description": "Formato regulado a dos columnas de la CRC/MinTIC…",
    "advanced": true,
    "page_size": "a4",
    "page_orientation": "landscape",
    "body_html": "<!DOCTYPE html>…"
  }
}
```

`advanced`, `page_size` y `page_orientation` son los que la plantilla **necesita**, no
sugerencias: el formato CRC es a dos columnas y en A4 vertical sale descuadrado, y en modo
seguro el sanitizer le quitaría las tablas al guardar. El frontend los aplica al cargarla.

> El `slug` llega por URL y es entrada del usuario: `DocumentStarterLibrary` sólo lo convierte
> en ruta de disco **después** de encontrarlo en el catálogo. Concatenarlo directamente sería
> un salto de directorio (`../../../.env`), y hay una prueba dedicada a ello.

**`PUT /api/document-templates/{type}`** y **`POST .../preview`** — cuerpo:

```json
{
  "body_html": "<p>…</p>",
  "is_advanced_mode": false,
  "page_size": "a4",
  "page_orientation": "portrait"
}
```

`is_advanced_mode` es `sometimes|boolean` (default `false`). Determina **qué sanitizer** se
usa para sanear `body_html` — `TemplateSanitizer` (acotado) o `AdvancedTemplateSanitizer`
(amplio, documento completo). En `preview`, refleja el modo que el tenant tiene seleccionado
*en ese momento* en el editor, no necesariamente lo persistido (puede estar probando antes de
guardar).

`page_size` (`a4`|`letter`|`legal`) y `page_orientation` (`portrait`|`landscape`) son
`sometimes|nullable|in:…` — omitirlos o mandarlos `null` significa "usa el default", que es
el comportamiento previo a que existieran (a4 vertical). Igual que `is_advanced_mode`, en
`preview` reflejan lo seleccionado *en ese momento* en el editor y no lo guardado: si la
vista previa usara la fila persistida, cambiar a horizontal y previsualizar seguiría
mostrando el diseño roto en vertical. Un valor fuera de la whitelist se rechaza con `422`;
una fila ya guardada con basura cae al default en `TemplateRenderer::applyPaper()` en vez de
llegar a dompdf.

> **Cuándo hace falta horizontal:** un contrato a dos columnas (formato CRC colombiano, el
> que exportan sistemas como WispHub) necesita ~950 px de ancho. A4 vertical da 703 px
> útiles a 96 dpi y dompdf aprieta el diseño; A4 horizontal da 1032 px y cabe intacto.
> (Cifras corregidas el 2026-08-06: antes se documentaban 698/1027, calculados con un margen
> de 1,27 cm que dompdf nunca usó — el suyo es 1,2 cm. Ver `page_metrics` más arriba.)

`POST .../preview` es además el motor del panel **"PDF real"** del editor, que lo llama con
*debounce* de 1,2 s mientras se escribe. No persiste nada y usa datos de muestra, así que es
seguro llamarlo tan seguido; el frontend descarta por id las respuestas que llegan
desordenadas.

**Header `X-Template-Warnings`** (sólo en la respuesta de `preview`, sólo si aplica) — JSON
array de `{kind, token, label, message}` con todo lo que la plantilla tiene mal sin que llegue
a romper el PDF. Informativo: el documento se genera igual. Ausente si no hay nada que avisar —
el frontend sólo lo lee si el header existe.

```json
[
  {
    "kind": "foreign_placeholder",
    "token": "plan_internet.precio",
    "label": "Marcador de otro sistema",
    "message": "No se reconoce y sale en blanco. Aquí el equivalente es {{plan.valor_mensual}}."
  }
]
```

`kind` (`App\Services\Templates\TemplateDiagnostics`):

| `kind` | Qué pasó |
|---|---|
| `needs_advanced_mode` | El borrador es un documento completo pero se va a renderizar en **modo seguro**: el shell fijo lo desarma y el PDF no se parecerá al editor |
| `long_table_cell` | Una celda `<td>`/`<th>` tiene más de `TemplateDiagnostics::LONG_TABLE_CELL_CHARS` (2.500) caracteres de texto visible. dompdf no parte celdas entre páginas y **recorta en silencio** lo que no cabe (P-8). `token` es el inicio del texto de la celda, no un marcador. Se reportan como máximo 2, la más larga primero |
| `malformed_placeholder` | Llaves desparejadas (`{{token}`) o basura dentro (`{{ token&nbsp;}}`): no se reconoce, así que **se imprime literal** en vez de blanquearse |
| `foreign_marker` | Marcador de otro sistema **sin llaves** (`NUMERO_CONTRATO_TAG`): aquí es texto y se imprime tal cual |
| `foreign_placeholder` | `{{token}}` con el nombre de otro sistema; hay equivalente conocido (`config/document_placeholder_aliases.php`) |
| `wrong_type` | El token existe, pero en el catálogo de **otro** tipo de documento |
| `unknown_placeholder` | No se reconoce; si algo se le parece, el mensaje sugiere el más cercano |
| `orphaned_block` | Placeholder de bloque que no se pudo insertar en esa posición (ej. dentro de un atributo) |
| `remote_image` | `<img>` apuntando a internet: dompdf corre con `enable_remote = false` y sale rota |
| `unsupported_font` | `font-family` que dompdf no tiene (sólo conoce las 14 base del PDF y las DejaVu que trae). En el editor se ve bien; en el PDF cae a Times, más angosta, y los saltos de página se mueven. No se avisa si la pila **termina** en una familia conocida (`Calibri, Arial, sans-serif` sí funciona) |

`message` viene armado del servidor y es el texto que el editor muestra tal cual — así se
verifica en las pruebas de PHP junto a la detección que lo origina, y el frontend no tiene que
duplicar el catálogo de equivalencias. La lista viene **ordenada por severidad** (primero lo
que deja datos en blanco, al final lo cosmético) y **topada en 12 hallazgos**: los avisos
viajan en una cabecera HTTP y una plantilla migrada entera puede tener decenas de marcadores
ajenos, lo que pasaría del límite de cabeceras del proxy y dejaría al navegador sin el PDF.
Por la misma razón el JSON va **sin** `JSON_UNESCAPED_UNICODE`: el escapado `\uXXXX` deja la
cabecera en ASCII puro, que es lo único que una cabecera HTTP garantiza transportar.

Al ser un header no estándar, va declarado en `exposed_headers` de `config/cors.php`: sin eso
el navegador lo oculta a JavaScript en cualquier llamada cross-origin (el servidor de Vite en
`:5173` contra la API en `:8000`), y el aviso nunca se dispararía en desarrollo. En producción
front y API comparten origen, donde la restricción no aplica.

**`PUT /api/document-templates/{type}`** devuelve los mismos hallazgos en la clave `warnings`
del JSON (array vacío si no hay ninguno) — no en una cabecera, porque ahí no hay límite de
tamaño. Va también en el guardado y no sólo en la vista previa porque guardar **activa** la
plantilla de inmediato: quien pega el HTML y le da directo a "Guardar y activar" es
exactamente quien más necesita el aviso.

> Sigue vigente la regla de siempre: un token no reconocido se blanquea a `''` y **nunca**
> rompe el render. Lo que cambió el 2026-08-06 es que ahora, además, se avisa por qué.

> **Por qué `manage_document_templates` es un permiso aparte de `manage_tenant`:**
> `manage_tenant` sólo cubre campos de identidad de empresa con validación estricta. El cuerpo
> de una plantilla es texto legal/fiscal libre. Como el sistema admite roles personalizados,
> un rol creado para "actualizar el teléfono" no debe poder reescribir cláusulas de contrato.
> **Nota:** el permiso se añadió después, así que los roles admin existentes necesitaron una
> migración de backfill (`2026_07_27_120000`).

---

## 19. Catálogos, ayuda y ajustes

### Catálogos (datos globales, solo lectura)

| Método | Ruta |
|---|---|
| `GET` | `/api/catalogs/cut-types` |
| `GET` | `/api/catalogs/script-versions` |
| `GET` | `/api/catalogs/type-billings` |
| `GET` | `/api/catalogs/users` |
| `GET` | `/api/catalogs/ticket` |

Reemplazan las lecturas directas del frontend a Supabase.

**`GET /api/catalogs/ticket`** devuelve los tres catálogos del ticket de soporte en un
solo viaje (la pantalla de soporte los necesita a la vez, y son doce filas):

```json
{
  "statuses":   [{ "code": "open", "label": "Abierto" }, "…"],
  "priorities": [{ "code": "low",  "label": "Baja" },    "…"],
  "categories": [{ "code": "technical", "label": "Técnica" }, "…"],
  "versions":   { "status": 1, "priority": 1, "category": 1 }
}
```

Sólo salen las filas **vigentes** (`valid_from` alcanzado y sin `valid_until`), ordenadas
por `weight`: es el listado de lo que se puede elegir. Un ticket antiguo cuyo estado ya se
retiró se sigue mostrando bien, porque su etiqueta viaja en el propio ticket
(`status_label`, `priority_label`, `category_label`).

`versions` permite a un consumidor saber si su copia cacheada sigue vigente sin volver a
descargar el catálogo entero.

> **Código y etiqueta cumplen papeles distintos.** El `code` es estable e inmutable: es
> lo que se compara y con lo que se decide el color. El `label` es texto visible y puede
> cambiar sin desplegar. Nunca compares contra el `label`.

Desde la R2 (2026-08-14) los tickets del panel incluyen `status_label`, `priority_label`
y `category_label` junto a sus códigos, y `GET /api/support/statistics` devuelve `code`
además de la etiqueta en `by_status`, `by_priority` y `by_category`.

**`GET /api/catalogs/users`** devuelve `id` + `name` de los usuarios del tenant.
Con **`?staff=1`** excluye a los clientes y deja sólo al personal del ISP — es lo
que usa el campo "A nombre de quién" de un gasto.

> El filtro es *ausencia de `customer_profile`*, **no** presencia de
> `staff_profile`: esa tabla está vacía en producción, así que filtrar por ella
> devolvería una lista vacía. Sin el parámetro, la respuesta sigue incluyendo a
> todos (el catálogo de inventario depende de ese comportamiento).

### Centro de ayuda

| Método | Ruta |
|---|---|
| `GET` | `/api/help-center` |
| `POST/PUT/DELETE` | `/api/help-center/categories[/{id}]` |
| `POST/PUT/DELETE` | `/api/help-center/articles[/{id}]` |

> La **lectura** queda abierta a cualquier usuario autenticado (es el manual del producto).
> La **escritura** exige `permission:view_settings` en la ruta **y**, además,
> `users.is_superadmin` por una comprobación dentro de `HelpCenterController`. Tener
> `view_settings` no basta.

### Ajustes

| Método | Ruta | Permiso |
|---|---|---|
| `POST` | `/api/settings/cache/clear` | `view_settings` |
| `GET` | `/api/system/version` | — (cualquier usuario autenticado) |
| `GET` | `/api/system/status` | — (cualquier usuario autenticado) |

`/api/system/status` (KAN-68) alimenta el recuadro «Estado del Sistema». Lee el latido del
planificador con **la misma clave y el mismo umbral** que `/health`
(`config/health.php`, 300 s por defecto):

```json
{ "scheduler": { "status": "ok", "last_run_seconds_ago": 42, "max_silence_seconds": 300 } }
```

`status` puede ser:

- `ok`: latió dentro del umbral;
- `stale`: pasó el umbral;
- `never`: no ha latido desde el despliegue;
- `not_expected`: entorno con `HEALTH_SCHEDULER_EXPECTED=false`.

No expone nada más.

`/api/system/version` devuelve la versión del despliegue que atiende:

```json
{ "version": "1.1.1", "released_at": "2026-08-21", "build": "9f2a41c0d8b3" }
```

**Sin permiso a propósito.** Es lo primero que pregunta soporte —«¿qué versión te
aparece?»— y exigir `view_settings` se lo negaría justamente a quien está llamando
a pedir ayuda. Sale del servidor y no del bundle del navegador, que puede venir
cacheado de un despliegue anterior. Fuente única: `config/version.php`.

**`build`** (2026-09-21, KAN-101) es la huella del manifiesto de Vite: los primeros
12 caracteres del SHA-1 de `public/build/manifest.json`. Identifica el **bundle**
que sirve este despliegue, no la versión publicada — `version` sólo se mueve al
publicar y la mayoría de los despliegues corrigen algo sin tocarlo. El frontend
guarda el primer `build` que ve al cargar y avisa al usuario cuando cambia. Vale
`null` en desarrollo, donde no hay manifiesto porque manda el dev server de Vite.

---

## 20. Importación masiva

Todo el bloque exige **`execute_mass_actions`** y va bajo el prefijo `/api/import`.

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/import/template` | Descarga la plantilla unificada (clientes + planes + routers + sectoriales) |
| `POST` | `/api/import/upload` | Sube y procesa la plantilla unificada |
| `GET` | `/api/import/docs` | Documentación de campos |
| `POST` | `/api/import/errors-excel` | Exporta a Excel los errores de una importación |
| `GET` | `/api/import/customers-update-template` | Plantilla de **actualización** masiva de clientes |
| `POST` | `/api/import/customers-update` | Procesa la actualización masiva |
| `GET` | `/api/import/customers-update-docs` | Documentación de campos |
| `GET` | `/api/import/inventory-template` | Plantilla de inventario |
| `POST` | `/api/import/inventory` | Carga masiva de equipos |
| `GET` | `/api/import/inventory-docs` | Documentación de campos |

> **Regla de rendimiento establecida:** los importadores **no deben ejecutar consultas por
> fila**. Con 200 filas eso producía `504` del gateway. Los modelos se precargan en bloque.

---

## 21. Mapa de permisos por endpoint

| Permiso | Endpoints que lo exigen |
|---|---|
| `view_clients` | Lista y detalle de clientes, estadísticas, mapa, documentos, datos de contrato |
| `add_clients` | `POST /api/customers`; **además abre por OR** la lectura de planes, sectoriales, routers, IPs libres y la vista previa de primera factura |
| `edit_internet_service` | `PUT/PATCH` y `DELETE` de cliente, borrado de documentos, firma de contrato |
| `activate_deactivate_clients` | `customers/{id}/provision`, `bulk-provision*`, `suspend`, `activate`, `routers/{router}/apply-block-rules`, `verify-block-rules` |
| `manage_routers` | CRUD de routers, `vpn-script`, `verify-vpn`, `set-wan-interface`, `interfaces`, `traffic`, `test-*`, `outage/notify`, `outage/resolve`, sincronización de perfiles de plan |
| `view_client_traffic` | `routers/{router}/traffic` (por OR con `manage_routers`) |
| `view_plans` | Escritura de planes y sincronización al router; lectura por OR |
| `view_sectorials` | Escritura de sectoriales, fotos y notas; lectura por OR |
| `view_inventory` | Alta y edición de inventario, stock, proveedores y sucursales; **entregas, kardex, holdings y bajas**; lectura por OR con `view_support`. También es lo que habilita tomar equipos de una **bodega** al llenar una hoja de instalación. **Ya no autoriza borrar** |
| `delete_inventory` | `DELETE` de equipos, stock, proveedores y sucursales. Permiso propio desde KAN-99 porque `view_inventory` —de lectura— los abría los cuatro. Se concede sólo a roles con `code = 'admin'` |
| `view_support` | Tickets (CRUD), instalaciones, prospectos, **equipos de la orden**; lectura de fotos/notas/historial de sectorial |
| `delete_installations` | `DELETE /api/customers/installations/{installation}` (por OR con `view_support`) |
| `edit_discount` | `installations/{installation}/billing`. Es además lo que **abre en modo editable** el bloque de cartera de la orden |
| `view_installation_cost` | Ninguna ruta propia: es un permiso de **lectura de campos**. Hace que el detalle y los listados de instalación devuelvan los campos de cartera, en modo consulta. **No autoriza a guardarlos** |
| `view_billing` | Todo `/api/billing/*` (facturas, pagos, configs, recordatorios, formas de pago, **tipos de factura**) |
| `delete_invoice` | `DELETE /api/billing/invoices/{id}` |
| `execute_mass_actions` | `/api/billing/action-logs*`, `/api/billing/suspension-logs*`, `/api/import/*` |
| `view_staff` | `/api/staff*` |
| `manage_roles` | `POST/PUT/DELETE /api/roles`, `/api/roles/permissions` |
| `manage_tenant` | `/api/tenants/{id}`, `/api/tenant/config`, `/api/tenant/logo` |
| `manage_document_templates` | `/api/document-templates*` |
| `view_audit_log` | `/api/audit-logs*`; extracto de saldo por OR con `view_billing` / `register_payments` |
| `view_settings` | `/api/settings/cache/clear`, escritura del centro de ayuda (+ `is_superadmin`) |
| `view_expenses` / `add_expense` / `edit_expense` | Lectura / alta / edición de gastos y categorías |
| `ticket_export` / `ticket_note` / `ticket_transition` / `ticket_close` / `ticket_reopen` / `ticket_charge` | Estadísticas y exportación CSV (`/api/support/statistics`, `/api/support/export`), notas, cambios de estado, cierre, reapertura y cobros de ticket. Hasta 2026-11-26 exigían además el código de rol `admin`/`staff` (`staff_profile`, P-45) |
| *(sólo autenticación)* | `GET /api/roles`, `/api/auth/me`, `/api/dashboard/stats`, `/api/catalogs/*`, `GET /api/help-center`, `/api/tenant/maps-config` |

> **Cobertura completa desde 2026-07-30.** Todos los `apiResource` y sub-recursos llevan ya
> su permiso. Los de **lectura** declaran varios permisos con semántica OR porque son datos
> de referencia que otras pantallas necesitan: el formulario de alta de cliente carga planes,
> sectoriales y routers, y el rol Técnico tiene `add_clients` pero no `view_plans`,
> `view_sectorials` ni `manage_routers`. La **escritura** exige el permiso dueño a secas.
> Contrato fijado por 42 tests en `tests/Feature/Auth/ApiAuthorizationTest.php`.

---

## 22. API pública de solo lectura (llaves de integración)

**Prefijo:** `/api/v1/partner` · **Autenticación:** `Authorization: Bearer <llave>`

API separada del panel, pensada para que un ISP consuma **sus propios datos** desde
un CRM, un tablero o un proceso de conciliación. Es de **solo lectura**: no expone
ningún verbo de escritura ni ningún endpoint que hable con el router.

### 22.1 Por qué es un grupo aparte

No reutiliza los controladores del panel. Los del panel devuelven el modelo completo,
y ahí viajan `pppoe_password`, `hotspot_password`, `mac_address` y credenciales de
router. Aquí cada endpoint declara un `select()` con columnas explícitas: **lo que no
se nombra, no sale**, y agregar mañana una columna sensible a una tabla no la publica
sola.

Además es un contrato con un tercero: versionarlo (`v1`) permite refactorizar el panel
sin romper la integración del cliente.

### 22.2 Cadena de controles

| Capa | Qué exige |
|---|---|
| `auth:api_key` | Guard propio (`config/auth.php`) cuyo provider es `ApiClient`. Un token de un usuario del panel **no** autentica aquí, y un token de integración **no** autentica en `auth:sanctum`. La separación es estructural, no un middleware que haya que recordar |
| `api_key` | Solo `GET`/`HEAD`; HTTPS en producción; llave no revocada ni vencida; cliente activo; **allowlist de IPs**; escribe la bitácora |
| `throttle:api-key` | 60 peticiones/minuto **y** 5.000/hora, por token |
| `ability:*` | Permiso de lectura del área, declarado ruta por ruta |

### 22.3 Permisos de lectura (abilities)

Catálogo en `config/api_keys.php`. No existe comodín `*` a propósito.

| Ability | Da acceso a |
|---|---|
| `read:customers` | `/customers`, `/customers/{id}` |
| `read:services` | `/services`, `/services/{id}`, `/routers`, `/routers/{id}` |
| `read:events` | `/events` |
| `read:billing` | `/invoices`, `/payments` |
| `read:support` | `/tickets`, `/installations` |

`read:services` es ability propia y no parte de `read:customers`: un integrador de
cartera necesita clientes y facturas, pero no tiene por qué ver la configuración de
red de cada punto.

### 22.4 Endpoints

| Método | Ruta | Ability | Filtros |
|---|---|---|---|
| `GET` | `/api/v1/partner/ping` | — | — |
| `GET` | `/api/v1/partner/openapi.yaml` | — | — (devuelve el contrato OpenAPI, ver § 22.8-bis) |
| `GET` | `/api/v1/partner/customers` | `read:customers` | `service_status`, `router_id`, `document`, `updated_since`, `page` **o** `after_id`, `per_page` |
| `GET` | `/api/v1/partner/customers/{id}` | `read:customers` | — |
| `GET` | `/api/v1/partner/services` | `read:services` | `customer_id`, `router_id`, `status`, `service_status`, `updated_since`, `page` **o** `after_id`, `per_page` |
| `GET` | `/api/v1/partner/services/{id}` | `read:services` | — |
| `GET` | `/api/v1/partner/routers` | `read:services` | `managed_by_external_aaa` (`true`/`false`; también `1`/`0` — hasta 1.7.2 sólo `1`/`0`, y `true` daba 422), `page` **o** `after_id`, `per_page` |
| `GET` | `/api/v1/partner/routers/{id}` | `read:services` | — |
| `GET` | `/api/v1/partner/events` | `read:events` | `since`, `limit` (máx. 500), `event_type`, `customer_id` |
| `GET` | `/api/v1/partner/invoices` | `read:billing` | `status`, `customer_id`, `from`, `to`, `updated_since`, `page`, `per_page` |
| `GET` | `/api/v1/partner/payments` | `read:billing` | `customer_id`, `status`, `from`, `to`, `page`, `per_page` |
| `GET` | `/api/v1/partner/tickets` | `read:support` | `status`, `priority`, `customer_id`, `from`, `to`, `updated_since` |
<!-- R2 (2026-08-14): `status`, `priority` y `category` se resuelven ahora por LEFT JOIN
     contra los catálogos, no leyendo las columnas enum. El JSON es idéntico: siguen
     siendo el CÓDIGO en texto ("open", "high"). Fijado por PartnerTicketContractTest. -->
| `GET` | `/api/v1/partner/installations` | `read:support` | `status`, `customer_id`, `from`, `to`, `updated_since` |

`from`/`to` filtran por fecha de emisión (facturas), de pago (pagos), de creación
(tickets) o programada (instalaciones). `per_page` tiene tope de **100**.

`/payments` incluye `payment_method_id` y `payment_method_name` desde 2026-09-26 (KAN-109):
la forma de pago del catálogo y su nombre **vigente**, o `null` en pagos no enlazados. Son
campos **añadidos**: `method` sigue siendo el texto con que se registró el pago y no cambia
aunque el ISP renombre la forma de pago.

`/installations` incluye `no_charge` (boolean) desde 2026-09-21. Es un campo **añadido**,
no un cambio de contrato: sin él, una visita de garantía viaja como una orden de $0 y el
integrador no puede distinguirla de una a la que todavía no le han puesto precio.

El filtro `document` es de **coincidencia exacta**, no parcial: una búsqueda por
prefijo convertiría esa ruta en un enumerador de la base de clientes del ISP.

#### Barrido completo: `after_id` (desde 2026-09-30, KAN-115)

`/customers` y `/services` aceptan `after_id` como alternativa a `page`: devuelven
las filas con id estrictamente mayor, en orden ascendente, y `meta` pasa a ser
`{per_page, after_id, next_after_id, has_more}`. Mezclar `after_id` con `page`
responde `422`.

Es el modo para **recorrer una colección completa**. Con `page` (OFFSET), si se
elimina una fila anterior a la página actual durante el recorrido, todo se corre
un lugar y una fila que no cambió se salta sin ningún error — y como no cambió,
tampoco la recupera el feed. Con `id > after_id` un borrado anterior no mueve nada
de lo que falta por leer. `page` sigue funcionando igual para quien ya lo usa.

`updated_since` **no** sirve como incremental para decidir acceso: en `/customers`
compara `users.updated_at`, que no se mueve al cortar o reactivar, y en `/services`
`user_services.updated_at`, que no se mueve cuando cambia `service_status`.

#### Feed de cambios (`/events`)

Es el único endpoint que **no** pagina por página, y es a propósito: el feed crece
mientras se recorre, así que "la página 2" ya no contiene las mismas filas y se
saltan eventos sin ningún error visible. Se recorre por cursor:

```
GET /api/v1/partner/events?since=0&limit=100
→ { "data": [...], "meta": { "next_since": 18494, "count": 100, "has_more": true } }
```

El consumidor guarda `next_since` y lo manda en la llamada siguiente. Si no hay
eventos nuevos, `next_since` devuelve el mismo valor recibido — nunca cero, o el
integrador reprocesaría todo desde el principio en cada ciclo vacío.

**El cursor es `partner_events.seq`, no `id` (desde 2026-09-30, KAN-112).** El
`id` se toma al insertar, dentro de la transacción del cambio, y las transacciones
confirman en cualquier orden: un cursor sobre `id` podía saltarse para siempre un
evento que confirmaba después de otro con id mayor (la importación masiva de
actualización corre en una sola transacción de minutos). `seq` lo asigna
`PartnerEventSequencer` después del commit y en serie; hacia afuera se llama
`event_id` y es también `revision`. Los eventos anteriores al cambio quedaron con
`seq = id`, así que ningún cursor ni revisión guardados cambió de sentido. Ver
[ARQUITECTURA.md](ARQUITECTURA.md) y la bitácora.

Tipos de evento (contrato público; se agregan valores, no se renombran):

| Tipo | Cuándo | `changes` |
|---|---|---|
| `SERVICE_CREATED` | Alta de un servicio: panel **y carga masiva** (esta última, desde KAN-111) | `{plan_id, status}` |
| `SERVICE_ACTIVATED` | `service_status` → `activo`/`gratis` desde algo que no era `suspendido` | `{service_status: {from, to}}` |
| `SERVICE_SUSPENDED` | `service_status` → `suspendido` | `{service_status: {from, to}}` |
| `SERVICE_REACTIVATED` | `suspendido` → `activo`/`gratis` | `{service_status: {from, to}}` |
| `SERVICE_CANCELLED` | → `retirado` o `cancelado` | `{service_status: {from, to}}` |
| `PLAN_CHANGED` | Cambio de plan (puede llegar dos veces, ver `PartnerEventObserver`) | `{plan_id: {from, to}}` |
| `CUSTOMER_UPDATED` | Identidad (`name`, `last_name`, `cedula`, `address`, `city`, `state`, `is_company`), o `is_enabled` cuando cambia sin `service_status` | `{fields: [...]}` |
| `ROUTER_CHANGED` | Cambio de `router_id`, o se activó/desactivó RADIUS en su router (`from` = `to`) — KAN-114 | `{router_id: {from, to}, managed_by_external_aaa: {from, to}}` |
| `NETWORK_CHANGED` | Cambio de IP o de usuario PPPoE — KAN-114 | `{fields: ["ip", "pppoe_username"]}`, **sin valores** |
| `CUSTOMER_DELETED` | Baja **física** (`CustomerDeletionService`) — KAN-113 | `{service_ids, router_id, managed_by_external_aaa}` |

El evento es **delgado**: dice qué cambió y de quién, no transporta el recurso. El
consumidor re-consulta `/customers/{id}` o `/services/{id}` para el estado
definitivo. Así el feed no puede quedar desactualizado y un evento duplicado —que
puede ocurrir, ver `PartnerEventObserver`— sólo cuesta una petición.

La excepción es `CUSTOMER_DELETED`: el recurso ya no existe (404), así que el
evento es la **lápida** y trae lo necesario para revocar sin consultar nada — qué
servicios y en qué router. `partner_events` no tiene FK a propósito y sobrevive
al borrado.

#### Esquema exacto de `CUSTOMER_DELETED` y `ROUTER_CHANGED` (OpenAPI 1.2.1)

Las claves **siempre están presentes**; lo que varía es el valor. Un consumidor
fail-closed debe tratar una clave ausente o de otro tipo como evento inválido
(re-sincronizar contra `/customers` y `/services`), no como «nada que hacer». En ambos
tipos el campo `service_id` del sobre es `null` y `changes` no es `null`.

`CUSTOMER_DELETED` → `changes`:

| Campo | Tipo | Notas |
|---|---|---|
| `service_ids` | `integer[]` | Todos los `user_services.id` del cliente (también cancelados), ascendente. **Puede ser `[]`, nunca `null`.** |
| `router_id` | `integer \| null` | Router del cliente al borrarlo. `null` = no tenía. Es **uno por cliente**: aplica a todos los `service_ids`. |
| `managed_by_external_aaa` | `boolean` | Nunca `null`. `true` = ese router era AAA externo: revocar es del integrador. `false` también cubre «sin router». |

`ROUTER_CHANGED` → `changes`:

| Campo | Tipo | Notas |
|---|---|---|
| `router_id` | `{from: integer \| null, to: integer \| null}` | `from: null` = primera asignación; `to: null` = se le quitó el router. |
| `managed_by_external_aaa` | `{from: boolean, to: boolean}` | Nunca `null`: un lado sin router (o inexistente) vale `false`. |

Dos orígenes, misma forma: cambio de router (`from` ≠ `to`) y activación/desactivación de
RADIUS en el router (`from` = `to`, un evento por cliente del router). Ejemplos saneados:

```json
{ "event_type": "CUSTOMER_DELETED", "customer_id": 5120, "service_id": null,
  "changes": { "service_ids": [8841, 9102], "router_id": 17, "managed_by_external_aaa": true } }

{ "event_type": "CUSTOMER_DELETED", "customer_id": 5121, "service_id": null,
  "changes": { "service_ids": [], "router_id": null, "managed_by_external_aaa": false } }

{ "event_type": "ROUTER_CHANGED", "customer_id": 5120, "service_id": null,
  "changes": { "router_id": { "from": 12, "to": 17 },
               "managed_by_external_aaa": { "from": false, "to": true } } }

{ "event_type": "ROUTER_CHANGED", "customer_id": 5120, "service_id": null,
  "changes": { "router_id": { "from": 17, "to": null },
               "managed_by_external_aaa": { "from": true, "to": false } } }
```

**Retención:** hoy los eventos no se podan. Compromiso con los integradores: si se
introduce retención, se avisa antes y un cursor más viejo que lo conservado recibe
un error explícito, nunca un lote silenciosamente incompleto.

#### ISPWatch decide, el AAA ejecuta (OpenAPI 1.3.0, 2026-11-17)

Principio del contrato: **la decisión de quién tiene servicio la toma ISPWatch** y viaja
ya tomada; el AAA externo (p. ej. el FreeRADIUS de CNO) la aplica, no la recalcula.

- **`access`** en `/customers` y `/services`: `{granted: boolean, reason: string}`. Lo
  calcula `App\Support\PartnerAccessDecision`, la misma clase para los dos endpoints.
  Concede sólo con `service_status` ∈ {`activo`, `gratis`} **y** `is_enabled = true`;
  cualquier otro caso niega (fail-closed), incluido un estado nulo o desconocido.
  `reason` ∈ `active`, `courtesy`, `suspended`, `cancelled`, `retired`, `disabled`,
  `unknown_status`. Se decide por `granted`; `reason` es para diagnóstico.
- **`managed_by_external_aaa` no transfiere autoridad.** Sólo dice que ISPWatch no escribe
  en ese equipo. Un abonado suspendido en un router RADIUS sale con `granted: false`.
- **Si el AAA no puede consultar**, aplica la última decisión conocida dentro de su edad
  máxima; nunca concede a quien ISPWatch le negó.

**`/routers`** (`read:services`): `router_id`, `name`, `status`, `managed_by_external_aaa`,
`customers_count`. Incluye routers **sin** abonados (un piloto recién creado), que no
aparecen en ningún barrido. **No** expone IP, puerto, usuario, contraseña ni interfaz:
la tabla `router` guarda credenciales y la lista blanca de columnas es el control.

**`meta.head`** en `/events`: último `event_id` publicado del tenant al responder, sin
los filtros `event_type`/`customer_id`. Es el cursor de arranque: leído **antes** del
barrido, se reproduce `/events?since=<head>` después, sin recorrer el historial desde 0.
Cualquier `next_since` leído antes del barrido sirve igual; un número inventado no.

**Límites (cabeceras):** cada respuesta trae `X-RateLimit-Limit`/`X-RateLimit-Remaining`
del límite **más cercano a agotarse** (normalmente el de 60/min; el de 5.000/h sólo
aparece cuando su saldo es menor). Las ventanas empiezan con la primera petición tras
vencer la anterior, no con el reloj. El cupo es **por llave**: dos integraciones con la
misma llave no se pueden distinguir; se separan emitiendo una llave para cada una.

#### `revision`

`/customers` y `/services` devuelven `revision`: el `event_id` del último evento
publicado de ese recurso (`MAX(seq)`). Sirve para detectar cambios y para
reconciliar sin depender del reloj — dos escrituras en el mismo segundo son
indistinguibles por `updated_at`, por `revision` no.

En `/services` es la revisión del **cliente** dueño: los atributos de red viven en
`customer_profile`, así que un cambio de router, IP o estado del cliente es un
cambio de su servicio.

`revision: null` significa que ese recurso no ha cambiado desde que existe el feed.
No es un error.

#### Decisión de acceso (integraciones AAA)

`service_status` es la autoridad: `activo`/`gratis` = hay servicio;
`suspendido`, `cancelado`, `retirado` = no. Una integración fail-closed debe
exigir además `is_enabled = true` (sólo en `/customers`): el corte y la reconexión
los mueven juntos, pero hay datos anteriores a `service_status` donde pueden no
coincidir (KAN-117). El procedimiento de sincronización recomendado está en la
descripción del contrato OpenAPI («Sincronización completa y confiable»).

#### Identidad del grupo y política de aviso (en `/customers`)

| Campo | Para qué |
|---|---|
| `router_id` | Identificador **estable** del router/grupo lógico. `router` sigue devolviendo el nombre, que es editable y no sirve como llave |
| `router_managed_by_external_aaa` | `true` = ISPWatch ya **no escribe** en ese equipo (columna `router.radius`). Le dice al integrador si la frontera técnica de ese grupo está establecida |
| `notify_invoice` | Si ISPWatch avisa la factura a ese cliente |

**`notify_invoice` es por cliente, no por router.** Es una confusión frecuente: lo
que se configura a nivel de router (`billing.notification_type`) es el **canal**
—email, WhatsApp o ambos—, no el si. El interruptor de "avisar o no" vive en
`customer_profile.notify_invoice`, y `exclude_from_billing` lo precede sacando al
cliente del ciclo automático completo. Hoy **no existe** una política de
"no enviar factura" a nivel de grupo.

Un integrador que emita el documento electrónico por su cuenta necesita
`notify_invoice` para no duplicarle el aviso al abonado.

### 22.5 Envoltura de respuesta

```json
{
  "data": [ { "id": 42, "name": "Ana", "...": "..." } ],
  "meta": { "page": 1, "per_page": 50, "total": 137, "last_page": 3 }
}
```

Con `after_id` (sólo `/customers` y `/services`):

```json
{
  "data": [ { "id": 42, "...": "..." } ],
  "meta": { "per_page": 100, "after_id": 0, "next_after_id": 42, "has_more": true }
}
```

Los endpoints de detalle devuelven `{"data": {...}}` sin `meta`.

### 22.6 Errores

Todo rechazo trae un `error` estable, legible por máquina, para que el integrador
distinga «me cambió la IP» de «me revocaron la llave» sin llamar por teléfono.

| HTTP | `error` | Significado |
|---|---|---|
| 401 | *(sin cuerpo propio)* | Token inexistente, vencido o de un dueño que no es `ApiClient` |
| 401 | `invalid_credentials` | Autenticó pero no con una llave de API (p. ej. sesión del panel) |
| 401 | `key_revoked` / `key_expired` | Llave revocada o vencida |
| 403 | `ip_not_allowed` | La IP de origen no está en la allowlist de la llave. El cuerpo trae además `your_ip`, la IP con la que llegó la petición (desde OpenAPI 1.2.0, KAN-39). Es el único rechazo que la incluye |
| 403 | `client_disabled` | El cliente de API está desactivado |
| 403 | `tenant_missing` | La llave no tiene tenant asignado (falla cerrado) |
| 403 | `https_required` | Petición por HTTP plano en producción |
| 403 | *(Sanctum)* | Falta el ability del área |
| 404 | `not_found` | Recurso inexistente **o de otro tenant** — no se distinguen a propósito |
| 405 | `method_not_allowed` | Se intentó algo que no es `GET` |
| 429 | *(throttle)* | Se superó 60/min o 5.000/hora |

### 22.7 Aislamiento entre tenants

Una llave sólo ve el tenant al que fue emitida. El filtro es **explícito en cada
consulta**, no delegado al global scope: `customer_profile` no tiene `tenant_id`
propio y su frontera es el join con `users`, así que un endpoint que lo olvidara
devolvería la base de clientes completa de la plataforma sin dar ningún error.
Fijado por `tests/Feature/ApiKeys/PartnerApiIsolationTest.php`, que puebla dos
tenants y afirma que sólo sale el propio.

### 22.8 Ejemplo

El token que devuelve la emisión tiene la forma `<id>|<secreto>` (formato de
Sanctum) y se envía completo:

```bash
curl -H "Authorization: Bearer 42|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx" \
     -H "Accept: application/json" \
     "https://ispwatch-crm.app/api/v1/partner/invoices?status=issued&from=2026-08-01&per_page=100"
```

`Accept: application/json` sigue siendo buena práctica, pero desde el
2026-09-21 (KAN-41) **ya no cambia el resultado**: toda respuesta de error bajo
`api/*` es JSON, la pida el cliente o no. Antes, sin esa cabecera, una petición
sin llave válida se iba por el redirect de invitados (`redirectGuestsTo`) y
devolvía **302 a `/`**; quien siguiera el redirect terminaba leyendo el HTML del
panel con un 200 y creyendo que su llave servía.

Los códigos que devuelve la API pública cuando la petición no llega a su
controlador:

| Situación | Código | Cuerpo |
|---|---|---|
| Sin llave, llave revocada o vencida | `401` | `{"error": "invalid_credentials", "message": "…"}` |
| La URL no existe | `404` | `{"error": "not_found", "message": "…"}` |
| La URL existe pero el verbo no (la API es de **solo lectura**) | `405` + cabecera `Allow` | `{"error": "method_not_allowed", "message": "…"}` |
| Límite de peticiones | `429` + cabecera `Retry-After` | `{"error": "http_error", "message": "…"}` |

La API del panel (`/api/...`, sesión de Sanctum) usa el otro sobre de la casa,
`{"success": false, "message": "…"}`, con los mismos códigos.

### 22.8-bis Contrato OpenAPI

`docs/openapi/ispwatch-partner-v1.yaml` es el **entregable oficial** para el
integrador: OpenAPI 3.0.3 con los diez endpoints, sus filtros, el esquema de
cada respuesta y los códigos de error.

Se sirve además desde la propia API, sin ability (como `ping`):

```
GET /api/v1/partner/openapi.yaml   → application/yaml
```

Servirlo y no sólo enviarlo por correo resuelve un problema concreto: el archivo
que tiene el integrador y el código que está corriendo se separan en cuanto
alguien reenvía una versión vieja. Pidiéndolo a la API, lo que recibe es por
definición el del despliegue que le responde.

**3.0.3 y no 3.1** por compatibilidad de generadores de clientes, no por
antigüedad.

`tests/Feature/ApiKeys/PartnerOpenApiContractTest.php` falla si se agrega, se
quita o se le cambia el ability a una ruta del grupo sin tocar el YAML. La
correspondencia se verifica por la extensión `x-ability` de cada operación.

Detalles del contrato que un integrador infiere mal si no se los dicen, y que
por eso están escritos en el propio YAML:

| Cosa | Realidad |
|---|---|
| Importes (`total`, `amount`, `credit_balance`…) | **Cadenas** (`"85000.00"`), no números. PostgreSQL entrega `numeric` como texto y no se convierte: un float binario introduce redondeo en cartera |
| `plan.speed_down` / `speed_up` | **Texto** (`"10M"`), no un número de bits: es lo que se aplica literal en el equipo |
| `plan.price` | Entero |
| Fechas | ISO-8601 UTC… salvo `installation_date` (`2026-08-18`) y `created_at`/`updated_at` **de `/customers`**, que salen como `2026-07-03 18:29:20` (sin `T` ni `Z`) porque provienen de una tabla sin casts de fecha |
| `is_enabled` | Se mueve junto con `service_status` (el corte lo pone en `false`, la reconexión en `true`). Hasta 2026-09-30 el contrato decía que el corte lo dejaba en `true`; eso dejó de ser cierto cuando el auto-corte empezó a registrar la intención en la ficha |

### 22.9 Administración de llaves (panel)

Reservado al **tenant operador** (`config/api_keys.php`), permiso `manage_api_keys`.
El permiso por sí solo no basta: lo tiene el rol Administrador de todos los tenants,
así que `ApiClientController` vuelve a comprobar el tenant.

| Método | Ruta | Notas |
|---|---|---|
| `GET` | `/api/api-clients` | Clientes con sus llaves (nunca el texto plano) y catálogo de abilities |
| `GET` | `/api/api-clients/tenants` | Tenants para el desplegable de alta |
| `POST` | `/api/api-clients` | `tenant_id`, `name`, `contact_email?`, `description?` |
| `PUT` | `/api/api-clients/{apiClient}` | `name?`, `contact_email?`, `description?`, `is_active?`. **`tenant_id` se ignora a propósito** |
| `POST` | `/api/api-clients/{apiClient}/keys` | `name`, `abilities[]`, `allowed_ips[]` (obligatorio), `expires_at?`. Devuelve `plain_text_token` **una sola vez** |
| `DELETE` | `/api/api-clients/{apiClient}/keys/{tokenId}` | Revoca: marca `revoked_at` y rompe el hash. La fila se conserva para la auditoría |
| `GET` | `/api/api-clients/{apiClient}/logs` | Últimas peticiones (`limit` ≤ 200) |

### 22.10 Auto-servicio de llaves (panel del ISP)

Camino paralelo al anterior: el ISP emite las llaves de **su propia empresa** sin pasar
por el operador. Permiso `manage_own_api_keys` (distinto de `manage_api_keys`) más el
interruptor `api_keys.self_service.enabled`; si está apagado, todo responde `403`.

Rutas separadas y no las mismas con un condicional dentro: los dos caminos tienen
modelos de autorización incompatibles —"cualquier tenant" contra "sólo el mío"— y
mezclarlos en un controlador con ramas es donde se cuela el caso que nadie contempló.

**El `tenant_id` no viaja en ninguna petición de este grupo.** Sale de la sesión. No hay
campo que lo transporte, así que no hay nada que manipular.

| Método | Ruta | Notas |
|---|---|---|
| `GET` | `/api/my-api-keys` | Integraciones propias, sus llaves, el catálogo de abilities **permitidas en auto-servicio** y `limits` con los topes vigentes y lo consumido |
| `POST` | `/api/my-api-keys/clients` | `name`, `contact_email?`, `description?`. El tenant se toma de la sesión |
| `POST` | `/api/my-api-keys/clients/{client}/keys` | `name`, `abilities[]`, `allowed_ips[]`, `expires_at` (**obligatorio**). Devuelve `plain_text_token` una sola vez |
| `DELETE` | `/api/my-api-keys/clients/{client}/keys/{tokenId}` | Revoca igual que el camino del operador |
| `GET` | `/api/my-api-keys/clients/{client}/logs` | Bitácora de peticiones de esa integración (`limit` ≤ 200) |

Un `{client}` que no sea del tenant de quien llama devuelve **404**, nunca 403: un id
ajeno tiene que ser indistinguible de uno inexistente, o la propia diferencia de códigos
permite enumerar las integraciones de la competencia. Por eso estas rutas **no** usan
vinculación implícita de modelo — con ella Laravel resolvería el `ApiClient` de cualquier
tenant antes de correr la comprobación.

#### Diferencias con el camino del operador

| | Operador (`manage_api_keys`) | Auto-servicio (`manage_own_api_keys`) |
|---|---|---|
| Alcance | Cualquier tenant | Sólo el propio |
| Abilities | Catálogo completo | Subconjunto de `self_service.abilities` (sin `read:billing` por defecto) |
| Vencimiento | Opcional, sin techo | **Obligatorio**, máximo `max_expiration_days` (90 por defecto) |
| Allowlist de IP | Obligatoria, cualquier amplitud | Obligatoria y **acotada**: rangos hasta `/24` (IPv4) y `/64` (IPv6) |
| Nº de llaves | Sin tope | `max_active_keys` (5 por defecto), contando sólo las vigentes |
| Nº de integraciones | Sin tope | `max_clients` (3 por defecto) |
| Throttle | `api` (120/min) | `self-service-keys` (10/min, 30/hora) |
| Aviso | — | Correo al operador en cada emisión (`self_service.notify_email`) |

El límite de amplitud de la allowlist es el guardarraíl que más trabaja: sin él, el camino
de menor resistencia para alguien peleando con un `403` es escribir `0.0.0.0/0`, y eso
desarma la única defensa que hace que una llave filtrada no sirva desde fuera.

Errores de validación de este grupo (`422`) llegan en el `errors` estándar de Laravel, con
mensajes escritos para quien no administra la plataforma — el de la allowlist explica el
límite en número de direcciones, no en bits de máscara.
