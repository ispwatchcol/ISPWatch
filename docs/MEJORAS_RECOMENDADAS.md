# BITÁCORA DE MEJORAS — ISPWatch

> Hallazgos de auditoría de código, esquema y configuración, con su estado de resolución.
> Todos están verificados contra el repositorio o contra el esquema real de producción.

**Auditoría inicial:** 2026-07-30 · **Remediación aplicada:** 2026-07-30 · Rama: `feat/first-invoice-free-months`

---

## Índice

1. [Estado actual](#1-estado-actual)
2. [Correcciones a la auditoría inicial](#2-correcciones-a-la-auditoría-inicial)
3. [Resueltos — prioridad crítica](#3-resueltos--prioridad-crítica)
4. [Resueltos — prioridad alta](#4-resueltos--prioridad-alta)
5. [Resueltos — prioridad media](#5-resueltos--prioridad-media)
6. [Resueltos — prioridad baja](#6-resueltos--prioridad-baja)
7. [Pendientes](#7-pendientes)
8. [Tabla consolidada](#8-tabla-consolidada)
9. [Qué hay que ejecutar para cerrar el ciclo](#9-qué-hay-que-ejecutar-para-cerrar-el-ciclo)
10. [Lo que ya estaba bien resuelto](#10-lo-que-ya-estaba-bien-resuelto)

---

## 1. Estado actual

| Estado | Cantidad | Detalle |
|---|---:|---|
| ✅ **Resuelto en código** | 25 | Aplicado y verificado con tests |
| 🔧 **Requiere ejecución** | 4 | El código está listo; falta correr migraciones o rotar credenciales |
| ❌ **Falso positivo** | 2 | Corregidos en §2 |
| 📋 **Pendiente** | 11 | Decisión de producto, infraestructura, o hallazgos posteriores (P-10 a P-12 del repaso del manual del 2026-08-03; P-14 del 2026-08-05; **P-15 del 2026-08-06**). P-3, P-4, P-13 y P-16 se cerraron el 2026-08-06 |

### Resultado medible

| Métrica | Antes | Después |
|---|---:|---:|
| Tests pasando | 180 | **458** |
| Tests fallando | 34 | **0** |
| Endpoints de la API sin control de permisos | ~60 | **0** |
| Límite de peticiones en la API | ninguno | 120/min + 10/min y 5/min en operaciones caras |
| Secretos de producción versionados | 10 | **0** |
| Directivas peligrosas en la CSP | 3 | **0** |

---

## 2. Correcciones a la auditoría inicial

Dos hallazgos de la primera pasada resultaron **incorrectos**. La causa fue usar
`pg_stat_user_tables.n_live_tup` para medir el volumen de las tablas: es una **estimación**
que actualizan `autovacuum`/`ANALYZE`, y en tablas pequeñas o nunca analizadas informa `0`
aunque tengan filas. Se repitió la medición con `COUNT(*)` real.

### ❌ C-3 «La tabla `cut_type` está vacía» — FALSO

`cut_type` tiene **3 filas reales** (`Corte Automático`, `Corte Manual`, `Sin Corte`) y los
**6 routers** tienen un `cut_type_id` válido: 3 en automático y 3 en manual. El corte
automático **sí** estaba operativo. Lo mismo ocurría con `type_billing` (3 filas) y
`script_version` (2), que la primera pasada dio por muertas.

**Lo que sí era cierto** y se ha corregido: la comparación por **nombre literal**
(`$cutType->name === 'Corte Automático'`) es frágil. Un nombre sin tilde, con espacios de
más o en otra caja hace que el router caiga en la rama «sin acción» y deje de cortar **sin
ningún error visible**. Reclasificado de 🔴 crítico a 🟡 medio y resuelto — ver **M-10**.

### ❌ C-4 «Migración pendiente en producción» — YA RESUELTO

`2026_07_30_000000_add_first_invoice_free_months_and_plan_policy` figura **aplicada**
(batch 68) y las cuatro columnas existen en `public`. Estaba pendiente al inicio de la
auditoría y se aplicó durante la misma.

### ⚠️ Precisión sobre A-1 (centro de ayuda)

Se afirmó que la escritura del centro de ayuda estaba «sin ninguna protección». En realidad
`HelpCenterController` ya llamaba a `requireSuperadmin()`, que exige `users.is_superadmin`.
El hueco era la **ausencia de middleware en la ruta**, no la ausencia total de control.
Se añadió `permission:view_settings` como segunda capa; el control del controlador manda.

### ⚠️ Precisión sobre `CheckStaffProfile`

Pese al nombre, **no exigía una fila en `staff_profile`**: comprobaba
`role.code ∈ {admin, staff}` o `role_id == 1`. Que `staff_profile` esté vacía en producción
no bloqueaba nada. Corregido en `API_REFERENCE.md` y `BITACORA_TECNICA.md`.

> **2026-11-26:** el middleware se **eliminó** (P-45, § 137 de la bitácora). Toda autorización
> va ahora por `permission:`.

---

## 3. Resueltos — prioridad crítica

### ✅ C-1 · Credenciales de producción en texto plano en el repositorio

`.do/deploy.template.yaml` estaba versionado con 10 secretos en claro: contraseña de la
base de datos, del CORE MikroTik (API y SSH), frase de la clave privada, secreto IPSec,
contraseña VPN, clave SMTP, clave anónima de Supabase y `APP_KEY`.

**Aplicado**

- Plantilla reescrita: cada valor sensible es ahora `<<<CAMBIAR:...>>>` con `type: SECRET`,
  de modo que App Platform lo cifra y nunca lo devuelve en claro.
- `.do/deploy.yaml` y `.do/*.local.yaml` añadidos a `.gitignore`.
- `.env.testing` destrackeado (`git rm --cached`); se versiona `.env.testing.example`.
- Runbook operativo completo: [`RUNBOOK_ROTACION_SECRETOS.md`](RUNBOOK_ROTACION_SECRETOS.md).

> 🔧 **Requiere ejecución.** El repositorio está limpio, pero **las credenciales antiguas
> siguen comprometidas**: están en el historial de Git. Hay que rotarlas siguiendo el runbook.
> Ninguna otra medida sustituye a la rotación.

### ✅ C-2 · El planificador no estaba definido en el despliegue

La especificación definía un servicio web y un worker de cola, pero **ningún componente
ejecutaba `schedule:run`**. Sin él no se factura, no se recuerda, no se corta, no se
reconcilian los cortes y no se recolecta tráfico. Es el fallo de negocio más grave del
sistema y ya se había materializado: el comando `billing:verify-monthly` existe justamente
porque el cron de producción no corría y el failover no podía detectarlo.

**Aplicado.** Tercer componente `scheduler` en `.do/deploy.template.yaml`, con
`php artisan schedule:work`, `LOG_LEVEL=info` (el planificador registra en INFO el resultado
de cada ciclo; con `warning` esa traza se perdía) y las variables de SMTP y CORE que sus
tareas necesitan.

> 🔧 **Requiere ejecución.** Aplicar la especificación en DigitalOcean y verificar con
> `billing:verify-monthly` (debe reportar `ok`, nunca `no_show`).

---

## 4. Resueltos — prioridad alta

### ✅ A-1 · Autorización incompleta en la API

Los `apiResource` de clientes, routers, planes, sectoriales, inventario y soporte —además de
instalaciones, prospectos y documentos— sólo exigían `auth:sanctum`. El control real lo hacía
la guarda de `vue-router`, que es **puramente cosmética**: cualquier usuario autenticado
podía crear, modificar o borrar clientes y routers llamando la API directamente.

**Aplicado.** Permiso en cada endpoint, separando lectura de escritura. `CheckPermission`
acepta ahora **varios permisos con semántica OR** (`permission:a,b`).

**Por qué el OR es necesario y no un atajo:** el formulario de alta de cliente carga planes,
sectoriales y routers, y el rol **Técnico** tiene `add_clients` pero **no** `view_plans`,
`view_sectorials` ni `manage_routers`. Exigir sólo el permiso dueño habría dejado los
desplegables vacíos — habríamos cambiado un agujero de seguridad por una avería funcional.
La **escritura** sí exige el permiso dueño a secas.

**Verificado** con 42 tests en `tests/Feature/Auth/ApiAuthorizationTest.php`: cada endpoint
devuelve 403 sin permiso, deja pasar con él, y la escritura sigue cerrada al técnico.

> **Deuda consciente:** no existe un permiso `delete_clients` en el catálogo. El borrado de
> cliente se apoya en `edit_internet_service` para no inventar un permiso que ningún rol
> sembrado tendría. Anotado como pendiente **P-1**.

**Rescoldo encontrado el 2026-08-06 (ya corregido).** `GET /api/billing/stats` tenía el permiso
correcto pero derivaba el tenant del **query param**: `$request->tenant_id ?? $request->tenant`,
con el frontend enviándolo desde `localStorage`. Cualquiera con `view_billing` podía leer las
finanzas de otra empresa cambiando un número en la URL. Ahora sale de
`$request->user()->tenant_id` y el frontend ya no lo manda; fijado en
`BillingStatsTest::another_tenants_figures_are_never_returned`.

El barrido posterior por el mismo patrón encontró **un solo caso más**, también corregido:
`RouterController::getFreeIps()` leía `?tenant_id`/`?tenant` y, **si no llegaba, no filtraba nada**
(`if ($tenantId) { … }`). Como el frontend nunca envió ese parámetro, en producción venía
funcionando sin filtro: daba por ocupadas las IPs de *todos* los tenants y por tanto **escondía
direcciones libres** del analizador de IPs. No era una fuga de datos de cliente —sólo devuelve
direcciones— pero sí un defecto funcional silencioso. Hoy deriva el tenant del usuario
autenticado y filtra siempre.

### ✅ A-2 · Sin límite de peticiones en la API

**Aplicado.** `$middleware->throttleApi()` en `bootstrap/app.php` y tres limitadores en
`AppServiceProvider`:

| Limitador | Límite | Alcance |
|---|---|---|
| `api` | 120/min | Toda la API, por usuario (o IP si no hay sesión) |
| `router-ops` | 10/min | Aprovisionar, suspender, activar, aplicar reglas, pruebas SSH |
| `bulk-ops` | 5/min | Importaciones y aprovisionamiento masivo |

El límite estricto en `router-ops` no es teórico: **cada llamada abre una sesión SSH al CORE
y tarda 17-34 s**, así que un puñado de peticiones concurrentes agota el pool de conexiones
del CORE y tumba el aprovisionamiento y el corte **para todos los tenants**.

### ✅ A-3 · Credenciales de red en texto plano en la base de datos

`router.password_rb`, `vpn_password`, `sectorial.pass_rb`,
`customer_profile.pppoe_password` y `hotspot_password` estaban en claro — y las columnas
`router.*_encrypted` **también**, pese al nombre.

**Aplicado.** Migración `2026_07_31_000002_encrypt_network_credentials_in_place`:

1. Ensancha a `TEXT` las columnas a cifrar (un valor cifrado ronda 230-250 caracteres y no
   cabe en `varchar(255)`).
2. Cifra **en la misma columna** y **con el modelo**, no con SQL crudo — que fue justo el
   error de la migración de 2026-05-14: el cast `encrypted` cifra al escribir *por modelo*,
   no en un `UPDATE`, y por eso aquellas columnas quedaron en claro y el cast lanzaba
   `DecryptException` en cada lectura.
3. Elimina las columnas `*_encrypted`, que sólo contenían un duplicado en claro.

Es idempotente: un valor que ya descifra se deja intacto. Los casts se activaron en `Router`,
`Sectorial` y `CustomerProfile`, así que **ningún punto de llamada cambia**:
`$router->password_rb` sigue devolviendo el valor en claro.

> **No se cifran los campos por los que se filtra en SQL** (`pppoe_username` tiene índice
> único por router): un valor cifrado no es consultable.

> **Riesgo evitado durante la implementación:** se llegó a añadir `password_rb` a `$hidden`
> para no serializarlo. Se retiró al comprobar que `RouterEdit.vue` prellena el formulario
> con `data.password_rb` y lo reenvía al guardar — ocultarlo habría **borrado la credencial
> del router en la primera edición**. Anotado como pendiente **P-2**.

> 🔧 **Requiere ejecución** (en producción, al desplegar), y **después** de rotar credenciales (C-1).

### ✅ A-4 · El guardián del frontend no reproducía el bypass de administrador

Había dos implementaciones de `hasPermission` con lógica distinta, y el guard de
`vue-router` usaba precisamente la que **no** tenía el bypass de superadministrador. Un
administrador al que le faltara un permiso concreto quedaba bloqueado en la navegación
aunque el backend sí le hubiera dado acceso — el síntoma exacto del incidente de
`manage_document_templates`.

**Aplicado.** `stores/auth.js` replica ahora el criterio de `CheckPermission`
(`role_id == 1` → acceso total). `resources/js/services/auth.js` se **eliminó**: no lo
importaba nadie y era la única fuente de la divergencia.

### ✅ A-5 · Política de seguridad de contenido permisiva

**Aplicado.** Tres directivas retiradas, **cada una verificada empíricamente antes de
tocarla** — no se quitó nada «por si acaso»:

| Retirado | Verificación |
|---|---|
| `'unsafe-eval'` de `script-src` | Se compiló el bundle de producción y se comprobó que **no contiene** `eval(` ni `new Function(` |
| `https://unpkg.com` | Único CDN externo; sólo lo usaba el mapa para cargar `@googlemaps/markerclusterer`. **Ahora se empaqueta** con la aplicación (`npm i @googlemaps/markerclusterer`) y no aparece en el bundle |
| `'unsafe-inline'` de `script-src` | Los dos únicos scripts en línea eran `onclick="window.location.href=..."` en el portal de pago; convertidos en enlaces `<a>` |

Añadidas además `object-src 'none'`, `base-uri 'self'` y `form-action 'self'`.

`style-src` **conserva** `'unsafe-inline'` a propósito: Vue inyecta estilos en línea para los
componentes con `<style scoped>` y quitarlo rompe el render.

Retirar el CDN cierra también un riesgo de cadena de suministro: un `unpkg` comprometido
inyectaba script arbitrario en una página autenticada.

### ✅ A-6 · `users.permissions` era una columna muerta

La columna existía, estaba en `$fillable` y en `$casts`, y la interfaz permitía asignar
permisos individuales — pero **nada los leía**. Conceder un permiso individual no tenía
ningún efecto ni ningún aviso: fallo de configuración silencioso. En producción hay **6
usuarios** con valores ahí que nunca surtieron efecto.

**Aplicado.** `User::effectivePermissions()` y `User::hasPermission()` hacen la unión
rol + usuario. La unión sólo **concede**, nunca revoca: un permiso individual no puede
quitar lo que el rol ya da. Cubierto por test.

### ✅ A-7 · `getPermissionsByRole()` y `role.permissions` podían divergir

**Aplicado.** Comando `permissions:sync` (`app/Console/Commands/SyncRolePermissions.php`):

- **Aditivo**: sólo añade permisos que falten. Nunca quita, porque un tenant puede haber
  ajustado su rol a mano y una sincronización no debe deshacer ese trabajo.
- Identifica los roles por **`code`**, no por `name`: el nombre es texto libre por tenant
  (`Tecnico` vs `Técnico`).
- **No toca los roles personalizados** (sin `code` canónico).
- Admite `--dry-run` y `--tenant=`.

Ejecutado en seco contra producción: **los 30 roles ya están sincronizados**, lo que
confirma que el backfill manual anterior se hizo bien. El comando es la red para el próximo
permiso. Cubierto por 7 tests.

---

## 5. Resueltos — prioridad media

### ✅ M-1 · Cobertura de pruebas desequilibrada

**Aplicado.** 49 tests nuevos y 10 rescatados:

| Archivo | Tests | Cubre |
|---|---:|---|
| `Feature/Auth/ApiAuthorizationTest.php` | 42 | Permiso por endpoint, semántica OR, bypass de superadmin, unión de permisos, 401 sin sesión |
| `Feature/Auth/ApiLoginTest.php` | 7 | Login real por `email_tenant`, verificación de correo, rate limit, no enumeración, `/auth/me` |
| `Feature/Auth/RolePermissionsSyncTest.php` | 7 | Coherencia del catálogo y comportamiento de `permissions:sync` |
| `Feature/Documents/*` | 10 | **Rescatados**: fallaban porque el test falseaba el disco `public` mientras el código escribe en `s3` |

### ✅ M-2 · Los tests sólo corrían en SQLite

**Aplicado.** `.github/workflows/tests.yml` con dos trabajos: SQLite (rápido) y
**PostgreSQL 16 + PostGIS** (el motor real), este último ejecutando migraciones antes de la
suite. Es lo único que puede detectar el booleano comparado con cadena, el `LIKE` sensible a
mayúsculas y los índices parciales.

**Dos divergencias más, medidas el 2026-08-13** (§ 28 de la bitácora), que conviene tener
presentes al escribir pruebas — ninguna se va a "arreglar", son propiedades del motor:

1. **SQLite pierde el CHECK de un `enum` si la tabla pasa por un `->change()`.** Laravel
   implementa `change()` en SQLite reconstruyendo la tabla, y el CHECK inline no sobrevive a la
   reconstrucción. En PostgreSQL sí sobrevive. Efecto práctico: **un valor de enum inventado pasa
   en local y sólo revienta en el CI real** — fue el caso de `customer_installations.status`, donde
   un test insertaba `'pending'` contra un vocabulario que es `'pendiente' | 'completada' |
   'cancelada'`. Al escribir una prueba, tomar el valor del enum de la migración, no de memoria.

2. **Un `try/catch` no protege una transacción de PostgreSQL.** Una sentencia fallida deja la
   transacción abortada y todo lo posterior revienta con `25P02`, aunque la excepción se haya
   atrapado; sólo un `ROLLBACK TO SAVEPOINT` la recupera. Toda escritura accesoria que no deba
   tumbar la operación principal (bitácora, métricas, notificaciones) tiene que ir envuelta en
   `transaction()` para que emita su propio SAVEPOINT. En sqlite la diferencia es invisible.

### ✅ M-3 · `LIKE` sensible a mayúsculas sin corregir en todas partes

**Aplicado.** `SearchMacrosServiceProvider` añade las macros `whereLike` y `orWhereLike`,
que eligen `ilike` o `like` según el driver y escapan los comodines (`%`, `_`) para que
buscar «100%» no se convierta en un comodín.

Corregidos `SupportTicketController` (usaba `like` → no encontraba «Eliud» buscando «eliud»
en producción) y **`ProspectController`, que tenía el defecto simétrico**: usaba `ilike` a
pelo, operador que SQLite no conoce, así que esa búsqueda reventaba en los tests.

### ✅ M-4 · `inventory_stock.desc` tenía tipo `date`

**Aplicado** en `2026_07_31_000003_clean_up_schema_debt`. En producción está íntegramente a
`NULL`, así que el cambio de tipo no pierde datos.

### ✅ M-5 · Llave foránea duplicada en `service_plan.tenant_id`

**Aplicado.** La migración detecta las FK sobre esa columna, conserva la de `SET NULL`
(coherente con el resto) y elimina la redundante.

### ✅ M-6 · Reglas `ON DELETE` inconsistentes

**Aplicado.** `invoices.tenant_id`, `payments.tenant_id` y `router.tenant_id` pasan de
`NO ACTION` a `CASCADE`. Las tablas hijas de esas tres (`invoice_items`,
`payment_allocations`, `traffic_*`) ya iban en cascada, así que el borrado ya lo era a partir
del segundo nivel: lo único que hacía `NO ACTION` era impedir dar de baja un tenant con un
error de clave foránea sin explicación.

### ✅ M-7 · Índices de rendimiento ausentes

**Aplicado** en `2026_07_31_000004`:

```sql
invoices     (customer_id, status)      -- listado por cliente y filtro por estado
invoices     (tenant_id, period_start)  -- auditoría mensual
invoices     (due_date) WHERE balance_due > 0   -- índice parcial: consulta exacta del corte
user_services(user_id, status)          -- lo pregunta la generación por CADA cliente
payments     (customer_id, payment_date)
```

### ✅ M-8 · Sin índice que garantizase la unicidad de IP por router

La regla se validaba **sólo** en `CustomerProfileController`; cualquier otra vía de escritura
podía duplicarla. **Aplicado** el índice único parcial, gemelo del que ya protege
`pppoe_username`. Verificado antes: **0 duplicados** en producción, así que la creación no
puede fallar.

### ✅ M-9 · Tablas muertas

**Aplicado** en `2026_07_31_000005`: se eliminan `ip_range`, `router_ip_range`,
`ip_assignment` y `activity_log`. Las cuatro cumplen las tres condiciones, verificadas una a
una: `COUNT(*) = 0` **real**, sin modelo ni referencia en `app/`, `routes/` ni
`resources/js/`, y función cubierta por otra cosa (`router.rangos_ip`,
`customer_profile.ip_user`, `audit_logs`).

**No** se eliminan `cut_type`, `type_billing` ni `script_version`: tienen filas reales,
modelo y endpoints de catálogo (ver §2).

La migración lleva salvaguarda: si alguien empezó a usarlas entre la auditoría y el
despliegue, la tabla se deja en su sitio en lugar de perder datos.

### ✅ M-10 · Comparación de `cut_type` por nombre literal *(reclasificado desde C-3)*

**Aplicado.** `CutType` expone constantes (`AUTOMATIC`, `MANUAL`, `NONE`) y un
`matches()` que normaliza **tildes, mayúsculas y espacios** antes de comparar, más los
helpers `isAutomatic()` / `isManual()`. `OverdueSuspensionService` los usa en sus dos puntos
de decisión.

Se añade además `2026_07_31_000001_ensure_cut_type_catalog_rows`, que garantiza el catálogo
en todos los esquemas **por migración y no por seeder**: los seeders nunca corren en
`public`, así que un catálogo que sólo exista por seeder puede acabar vacío en producción.

---

## 6. Resueltos — prioridad baja

### ✅ B-1 · `audit_logs` implementado pero nunca invocado

**Aplicado.** Instrumentadas las cuatro acciones de mayor impacto:

| Acción | Por qué esa |
|---|---|
| `invoice.deleted` | Deja una lápida que impide regenerar la factura: la acción **menos reversible** del módulo. Se audita **antes** de borrar, o se perdería el importe y el periodo |
| `role.permissions_updated` | Cambia lo que puede hacer **todo** el personal con ese rol. Guarda el antes y el después |
| `customer.suspended_manually` | Deja al cliente sin servicio y **no** se revierte solo al pagar |
| `customer.activated_manually` | Contrapartida de la anterior |

### ✅ B-2 · `.env.testing` versionado

**Aplicado.** `git rm --cached` + `.env.testing.example`.

### ✅ B-3 · Parámetro `tenant` residual en el interceptor de axios

**Aplicado.** Interceptor eliminado. Era peor que inútil: sugería que el cliente elige su
propio tenant, que es justo la vulnerabilidad que se corrigió, y llevaba a intentar
«arreglar» cosas cambiando ese parámetro.

### ✅ B-4 · Convención de nombres de tabla inconsistente

**Documentado** en [`BASE_DATOS.md §1`](BASE_DATOS.md#1-convenciones-y-arquitectura-de-datos).
No se renombra: el coste supera al beneficio.

### ✅ B-5 · Documentación desincronizada

**Aplicado.** Los ocho documentos de `docs/` reflejan el código actual y el `README.md` lleva
la tabla de «qué documento actualizar según lo que cambies».

### ✅ B-6 · Restos de Livewire/Volt

**Verificado y resuelto.** `routes/auth.php` **no estaba registrado** en `bootstrap/app.php`,
así que no existía ninguna superficie de autenticación paralela — la sospecha inicial era
infundada. Lo que sí había era código muerto: el archivo referenciaba un controlador
(`App\Http\Controllers\Auth\VerifyEmailController`) y unas vistas Volt que **no existen**.

Eliminado, junto con los **19 tests de andamiaje de Breeze** que probaban esas rutas y
componentes inexistentes y llevaban años en rojo. En su lugar se escribió `ApiLoginTest`,
que cubre el flujo de acceso real.

> **Por qué importa:** una suite con 34 fallos permanentes no es una red de seguridad — nadie
> la mira, y un fallo nuevo se pierde entre el ruido.

---

## 7. Pendientes

### 🔴 P-MON-1 · No hay centinela externo que consulte `/health`

El endpoint existe desde el 2026-08-20 (§ 48 de la bitácora) y reporta correctamente,
pero **nadie lo está consultando**. Un chequeo de salud que nadie mira no es monitoreo:
es un archivo de log con URL.

**Decidido el 2026-08-20:** UptimeRobot en plan gratuito, monitor de tipo *Keyword* sobre
`https://ispwatch-crm.app/health`. El alta está automatizada en
`CONVERZA-CRM/deploy/monitoring-setup.php`, que crea también el de Converza.

> **Corrección al plan original.** Este apartado pedía «cada 60 segundos, con plan gratuito
> suficiente». Son dos condiciones incompatibles: el mínimo gratuito de UptimeRobot son 300
> segundos y el minuto exige plan de pago. Se acepta el intervalo de **5 minutos**: la
> distancia entre uno y cinco minutos es despreciable frente a las quince horas que duró el
> incidente. Bajar a un minuto tendrá sentido el día que cuatro minutos extra de caída
> cuesten más que la suscripción.

**Dos condiciones sin las cuales esto no sirve:**

1. **Debe vivir fuera de DigitalOcean y de Supabase.** Una alarma no puede compartir
   infraestructura con lo que vigila. Ése fue el fallo estructural del incidente: los
   cinco comandos `Verify*` no pudieron avisar porque el planificador que los dispara, la
   base que consultan y la cola por la que sale el correo eran la misma cosa que estaba
   caída.
2. **Debe validar el contenido, no sólo el código HTTP.** Configurar la aserción sobre
   `"status":"ok"` en el cuerpo. Un monitor que sólo mira el 200 repite exactamente el
   error de `/up`.

**Dos huecos que el plan gratuito deja abiertos**, anotados para no fingir que están
cubiertos:

- **No hay escalado.** Avisa a todos los contactos a la vez y ahí termina. Si quien recibe
  la alerta duerme o está sin señal, nadie más se entera: la persona pasa a ser el punto
  único de fallo. El plan pedía escalar a un segundo contacto a los 10 minutos, y eso es
  gestión de guardia — exige plan de pago o Better Stack. Revisar cuando el equipo crezca.
- **Nadie vigila al vigilante.** UptimeRobot no avisa si deja de funcionar. *Resuelto en
  código el 2026-08-20* (§ 48.12): `system:heartbeat` avisa a Healthchecks.io si hay
  `HEALTHCHECKS_PING_URL`. **Falta crear la cuenta** y poner la URL en el componente del
  planificador — sin eso el código no hace nada.

Pendiente también en el mismo frente: activar las alertas `RESTART_COUNT` y
`MEM_UTILIZATION` por componente en App Platform. El `worker` estuvo reiniciándose en
bucle durante el incidente y eso sólo se vio como un badge *Degraded* que nadie miraba.
(`RESTART_COUNT` ya quedó declarada en `.do/deploy.template.yaml`; falta aplicar el spec.)

### 🟠 P-PROC-1 · El planificador corre de fondo dentro del `worker`

Descubierto el 2026-08-20 (§ 48.10). El `run_command` del `worker` lanza
`php artisan schedule:work &` y acto seguido `exec php artisan queue:work`. Funciona —la
facturación lleva meses saliendo— pero con tres costes:

1. **Un fallo del planificador es invisible.** `exec` deja a `queue:work` como proceso
   principal. Si el `schedule:work` de fondo muere, el contenedor sigue vivo, App Platform
   lo ve sano, y deja de ocurrir todo el ciclo automático sin una sola señal. Mismo patrón
   que el incidente: un supervisor que informa «sano» mientras lo que importa está muerto.
   *Mitigado* por el latido de `system:heartbeat`, que lo delata en cinco minutos.
2. **`composer install` está en el `run_command`**, además de en el `build_command`. Con
   `--max-time=3600` el contenedor se recicla cada hora, así que esa instalación se repite
   cada hora: alarga el arranque y mete una dependencia de red en el camino crítico. Si
   Packagist falla en ese momento, el contenedor no levanta. **Quitarlo es gratis y
   conviene hacerlo pronto.**
3. **Dos procesos en 0,5 GB.** Compiten por memoria; un pico de la cola puede llevarse por
   delante al planificador.
4. **El reciclaje horario mata tareas a mitad de corrida** (añadido 2026-10-02, § 89). Con el
   candado de 24 h de `withoutOverlapping()`, eso dejaba la tarea un día entero sin correr: así
   salió tarde la facturación de octubre. El candado ya está acotado (P-87). Separar el
   componente baja la frecuencia de esos asesinatos, pero los despliegues lo siguen matando.

El componente `scheduler` ya está definido en `.do/deploy.template.yaml`. Separarlo es el
arreglo de fondo, sin urgencia una vez que el latido está desplegado.

### 🟡 P-DEPLOY-1 · `migrate --force` corría dentro del arranque del contenedor — *resuelto en la plantilla el 2026-09-10, falta aplicar*

El `run_command` del servicio web ejecuta las migraciones antes de levantar Apache. Dos
consecuencias, ambas verificadas en producción:

- **Cualquier problema de base de datos se convierte en un despliegue fallido**, en vez de
  un despliegue exitoso con una función degradada.
- **El rollback revierte también las variables de entorno.** Durante el incidente se podía
  corregir `DB_PASSWORD` indefinidamente sin efecto: el despliegue que la aplicaba se caía
  y App Platform restauraba el valor viejo junto con el resto del despliegue anterior.

Y una tercera latente: si algún día `instance_count` sube de 1, dos contenedores migrarían
en paralelo sobre la misma base.

Y una tercera latente ya no tan latente: **el 2026-09-10 esto tumbó un despliegue de verdad.**
El commit `102d2f1` traía la migración `2026_09_09_000002` (P-43: relleno de `customer_name` /
`customer_document` sobre `invoices` y `payments`, más cinco cambios de clave foránea). El
contenedor arrancó, se puso a migrar y no llegó a `heroku-php-apache2`. El log son dos líneas:
`18:10:13 INFO Running migrations.` y `18:11:45 ERROR failed health checks after 13 attempts …
connection refused`. Entre ambas no se imprimió ni una sola migración: a los 92 segundos seguía
dentro de la primera. App Platform reportó «did not respond to health checks» — sin una palabra
sobre migraciones. El despliegue se revirtió y el arreglo del 422 de inventario, que un cliente estaba
esperando, se quedó horas sin llegar a producción mientras se buscaba el fallo en el sitio
equivocado.

`.do/deploy.template.yaml` ya tiene el job `migrate` con `kind: PRE_DEPLOY` y el `run_command`
del web sin migraciones. **Falta aplicarlo a la especificación viva**, igual que P-SECRET-1:
mientras no se aplique, la próxima migración lenta vuelve a tumbar el despliegue.

**Y se comprobó en vivo que no basta con escribirlo.** Con el job ya en la plantilla pero sin
aplicar, el despliegue volvió a fallar igual a las 20:38. Manda la especificación viva, no el
archivo del repositorio. Por eso se atacó además la otra mitad —que la migración quepa en la
ventana— que sí se arregla sólo con mergear: el relleno de `2026_09_09_000002` pasa de un
UPDATE por titular en PHP a **un solo `UPDATE ... FROM` por tabla** en PostgreSQL. Lo que lo
hacía lento no era el número de filas sino el de idas y vueltas.

### 🟢 P-SECRET-1 · Un secreto vivía en tres sitios — *resuelto en la plantilla, falta aplicar*

Cada componente llevaba su copia de las variables compartidas: 37 duplicadas, 13 secretos.
Rotar `DB_PASSWORD` exigía tres ediciones y nada impedía hacer una sola — es la causa
mecánica de que la caída del § 48 durase quince horas.

`.do/deploy.template.yaml` ya está reestructurado con un bloque `envs` a nivel de app:
37 variables compartidas en un solo sitio, cero duplicadas entre componentes, y una única
sobrescritura deliberada (`LOG_LEVEL` a `info` en el planificador).

**Falta aplicarlo a la especificación viva**, y hay una trampa: una variable declarada
dentro de un componente **tiene precedencia** sobre la de nivel de app. Añadir el bloque
sin borrar las copias viejas deja mandando a las copias, y una rotación aparentemente
correcta no surte efecto, sin ningún mensaje de error. Comprobación después de migrar,
desde la consola de cada componente:

```bash
echo $DB_PASSWORD       # los tres deben coincidir
curl -s https://ispwatch-crm.app/health
```

### 🔴 P-ENV-1 · Desarrollo y producción comparten la misma base de datos

Sólo los separa el *schema* (`ispwatch_dev` y `public`) dentro de la misma instancia de
Supabase. Tres consecuencias:

- **Cada portátil del equipo guarda credenciales de producción** en su `.env`. Es la razón
  de fondo por la que esas credenciales acabaron circulando por WhatsApp y necesitando una
  rotación de urgencia — la que provocó el incidente del § 48.
- Un `migrate:fresh` o un `DROP` mal apuntado toca producción. Lo único que lo evita hoy
  es que nadie se equivoque de variable.
- El límite de conexiones del pooler es compartido: una prueba de carga en desarrollo
  puede agotar las conexiones de producción.

Es prerrequisito real de P-RLS-1: separar roles de base de datos no significa nada mientras
el mismo usuario atienda los dos entornos.

### 🔴 P-RLS-1 · La frontera entre tenants sigue siendo 100 % de aplicación

Tras la revisión del 2026-08-15 (§ 35 de la bitácora) todos los modelos con `tenant_id`
llevan el global scope o una excepción justificada, y hay un test que lo mantiene así. Pero
la base de datos **no aísla nada por su cuenta**: si una consulta olvida el filtro, Postgres
obedece. Esa fue exactamente la falla de `Payment`, y no dio ninguna señal hasta que se
revisó a mano.

La capa que falta es **Row Level Security**, y su valor es que la protección deja de depender
de que alguien se acuerde:

```sql
ALTER TABLE payments ENABLE ROW LEVEL SECURITY;
ALTER TABLE payments FORCE  ROW LEVEL SECURITY;   -- sin FORCE, el dueño se salta su política

CREATE POLICY tenant_isolation ON payments
  USING      (tenant_id = current_setting('app.tenant_id', true)::bigint)
  WITH CHECK (tenant_id = current_setting('app.tenant_id', true)::bigint);
```

`USING` corta la lectura, `WITH CHECK` corta la escritura hacia otro tenant. Si la variable
no está puesta, `current_setting` devuelve NULL, la comparación es NULL y **no pasa ninguna
fila**: falla cerrado.

**Tres condiciones sin las cuales esto es decoración:**

1. **`FORCE`, no sólo `ENABLE`.**
2. **La app no puede conectarse como `postgres` ni con `BYPASSRLS`.** Hoy
   `config/database.php` usa un único usuario para todo. Hay que separar `ispwatch_web`
   (RLS forzado, atiende HTTP) de `ispwatch_jobs` (`BYPASSRLS`, sólo el scheduler, que es
   legítimamente cross-tenant). El tráfico de internet nunca debe tocar el rol que puede
   saltarse la frontera.
3. **Cuidado con el pooler.** `set_config('app.tenant_id', ?, true)` dentro de transacción
   (ámbito transaccional, seguro con cualquier pooler), o conexión directa en modo sesión
   con PDO no persistente. Elegir mal aquí reintroduce fuga entre peticiones.

**Orden obligatorio:** primero el punto 2, después las políticas. Al revés, la app sigue
conectándose con un rol que se las salta y RLS no protege nada — pero *parece* que sí.

Prerrequisitos de datos ya resueltos: `customer_profile.tenant_id` (migración
`2026_08_15_100000`) y el backfill de `billing.tenant_id` (`2026_08_15_100100`).

### 🟡 P-RLS-2 · `Billing` sin global scope hasta verificar el backfill

> **2026-10-06 · KAN-121:** la falta de scope **sí** era explotable. `GET` y `PUT /api/billing/configs` no filtraban por tenant: un usuario con `view_billing` leía las configuraciones de todos los ISP y modificaba la de otro, incluidos los días de facturación y de corte. Se corrigió con un filtro en el controlador que también reconoce las filas antiguas con `tenant_id` NULL por su router (bitácora § 110). El scope global sigue pendiente, a la espera de verificar el backfill.

`Billing` es la única excepción de la lista que no es estructural, sino de datos: su
`tenant_id` quedó en NULL en las filas anteriores a que `RouterController` lo poblara.
Activarle el scope antes de confirmar que no quedan NULL **escondería la configuración de
cobro y pararía la facturación**.

Secuencia para cerrarlo:

```sql
-- 1. Después de correr la migración 2026_08_15_100100, confirmar que quedó en cero:
SELECT count(*) FROM billing WHERE tenant_id IS NULL;

-- 2. Si hay filas, ver si alguna está realmente en uso (las huérfanas se pueden ignorar):
SELECT b.id FROM billing b
 WHERE b.tenant_id IS NULL
   AND EXISTS (SELECT 1 FROM router r WHERE r.billing_router_id = b.id);
```

Con el conteo en cero, agregar `use BelongsToTenant;` a `App\Models\Billing` y borrar su
entrada de `TenantScopeCoverageTest::EXCEPCIONES_JUSTIFICADAS` (el propio test exige que se
borre: verifica que ninguna excepción listada lleve ya el trait).

La urgencia es baja: a un `billing` sólo se llega por `router.billing_router_id` y `Router`
sí lleva scope, así que la frontera está puesta un nivel más arriba.

### 🟡 P-KEYS-1 · Riesgo residual del auto-servicio de llaves

El auto-servicio (§ 36 de la bitácora) se implementó por decisión de producto, sobre una
recomendación técnica que era abrir sólo la visibilidad. Los guardarraíles cubren lo que
se puede cubrir en código; lo que queda es lo que el código no puede decidir:

1. **La allowlist la escribe quien no sabe qué IP poner.** El tope de `/24` impide el
   `0.0.0.0/0`, pero no impide que alguien liste un rango de su ISP doméstico. La
   mitigación real es que el `ping` devuelve la IP de origen vista por el servidor —está
   documentado en el manual de usuario, pero nadie lee manuales cuando pelea con un 403.
   Si aparecen llaves con allowlists raras, el siguiente paso es un asistente de "usar la
   IP desde la que estoy llamando" en vez de un campo de texto libre.

2. **`read:billing` fuera del auto-servicio deja un camino manual.** Es deliberado, pero
   significa que una integración tipo CNO —que sí necesita facturas y pagos— sigue
   pasando por el operador. Si eso pasa a ser frecuente, la decisión a revisar es si el
   ability entra al subconjunto o si se parte en algo más fino (`read:invoices` sin
   `read:payments`, por ejemplo).

3. **El aviso al operador depende de una variable de entorno.** Sin
   `API_KEYS_SELF_SERVICE_NOTIFY_EMAIL`, la emisión sólo queda en el log de la
   aplicación y nadie se entera en el momento. Configurarla es parte del despliegue, no
   opcional.

4. **No hay revisión periódica de llaves.** Nada avisa de una llave que lleva 60 días sin
   usarse ni de una que está por vencer. El vencimiento obligatorio de 90 días fuerza una
   rotación, pero de la forma más brusca posible: la integración se cae. Un comando
   `api-keys:expiring` que avise por correo con una semana de margen es trabajo pequeño y
   evita ese corte.

   > **Hecho 2026-10-05 (KAN-43), solo el vencimiento** (bitácora § 99). El comando existe,
   > corre a diario a las 08:30 y avisa una vez por llave. **Sigue pendiente** la otra mitad:
   > avisar de las llaves que llevan 60 días sin usarse. Los puntos 1 a 3 siguen como están:
   > el 3 es configuración de producción (`API_KEYS_SELF_SERVICE_NOTIFY_EMAIL`). Sin él, el
   > aviso solo llega al contacto de la integración.

### 🟡 P-RADIUS-1 · El snapshot de respaldo puede reconectar a un cortado reciente

**Deuda aceptada conscientemente**, no un descuido. Ver § 32.3 de la bitácora.

El diseño RADIUS usa `rlm_rest` con ISPWatch como fuente de verdad, lo que pone a la API en el
camino crítico de cada autenticación. Para que una caída de ISPWatch no deje a toda la red sin
conectar, FreeRADIUS cae a un **snapshot SQL local** que se sincroniza cada 5 minutos.

La consecuencia: un cliente cortado por mora hace **menos de 5 minutos** puede reconectarse
durante una caída de ISPWatch, porque el snapshot todavía lo tiene al día.

**Por qué se acepta.** La alternativa es rechazar toda autenticación que no pueda confirmarse
contra la BD, o sea dejar sin servicio a los clientes al día para no darle 5 minutos de gracia a
un moroso. El compromiso está deliberadamente del lado de la continuidad del servicio.

**Si alguna vez molesta**, la salida no es bajar el intervalo (multiplica la carga de sync sin
cerrar la ventana): es que el pipeline de corte escriba el estado del moroso directo al snapshot
además de a Postgres, para que la degradación herede el corte al instante.

### 🟡 P-RADIUS-3 · No existe política de "no enviar factura" por router/grupo

Detectado el 2026-08-15 al responderle a un integrador que la daba por existente.

Hoy el aviso de factura se decide **por cliente** (`customer_profile.notify_invoice`); lo
que se configura a nivel de router (`billing.notification_type`) es sólo el **canal**
(email / WhatsApp / ambos). No hay forma de decir "a los clientes de este grupo no les
mandes factura".

El caso de uso es real: un grupo facturado por una plataforma de facturación electrónica
externa, donde ISPWatch debe seguir siendo la fuente comercial pero **no** emitir el aviso
al abonado, porque el documento lo manda la otra plataforma. Hoy eso obliga a apagar
`notify_invoice` cliente por cliente, y cada alta nueva nace con el aviso encendido.

**Recomendación.** Una columna en `billing` (p. ej. `send_invoice_notice`, default `true`)
que `BillingService::notifyInvoiceCreated()` consulte antes que la del cliente, con
precedencia grupo → cliente. Es chico, pero toca el camino de facturación: va con test que
cubra las cuatro combinaciones.

### ✅ P-RADIUS-4 · El formulario del router exige datos que el modo RADIUS nunca usa — RESUELTO 2026-10-05 (KAN-102)

> **Resuelto** en la bitácora § 92: con `radius = true`, `ip`, `user_rb`, `password_rb` y
> `firmware_version` son opcionales al crear y se pueden vaciar al editar; al salir de RADIUS
> se exigen si el router no los tiene guardados. `status` sigue siendo obligatorio. El Centro de
> Ayuda se corrigió con la migración `2026_10_05_100000`. Lo de abajo queda como contexto.

Detectado el 2026-09-22 al documentar el modo para el Centro de Ayuda (§ 75 de la bitácora).

Con `radius = true`, ISPWatch no abre una sola sesión contra el equipo. Aun así,
`StoreRouterRequest` y `UpdateRouterRequest` siguen exigiendo `ip` (con formato de IP
válido), `user_rb`, `password_rb` y `firmware_version`. El provisioning ya los ignora
—`CustomerProvisioningService` se salta el pre-check de credenciales para routers RADIUS—,
así que la validación pide datos que ninguna ruta del sistema va a leer.

Muerde justo en el caso que el modo habilita: usar routers como **agrupadores lógicos**
sin Mikrotik detrás. El operador tiene que inventarse una IP y unas credenciales para poder
guardar. Hoy el manual lo explica ("puedes poner valores de relleno"), que es documentar el
síntoma.

**Recomendación.** Hacerlos condicionales al método ya normalizado. El trait
`NormalizesRouterControlMode` expone `normalizedControlMode()` precisamente para esto, y su
comentario ya anticipaba el caso. Cuidado con el orden: la normalización corre en
`prepareForValidation()`, así que la regla condicional ve el modo definitivo. Va con test de
que un router RADIUS guarda con esos campos vacíos y uno no-RADIUS los sigue exigiendo.
### 🟡 P-RADIUS-2 · Doble contabilidad de tráfico sin fuente autoritativa

`radius_sessions` (octetos por sesión, vía Accounting) y el historial WAN existente
(`traffic_samples`, contadores por interfaz) miden cosas distintas y **no van a coincidir**: uno
cuenta tráfico de cliente autenticado, el otro todo lo que cruza la WAN del router.

Antes de mostrar ambos en el panel hay que decidir cuál manda para cada pregunta, o soporte va a
recibir llamadas por dos números distintos en dos pantallas de la misma app.

### 🔴 P-00 · 91 clientes con dinero recibido que no respalda nada (producción)

> ⚠️ **La cifra de abajo está inflada y hay que volver a medirla (2026-09-22).** Se obtuvo con
> la versión del comando que comparaba contra `credit_balance`, el **saldo actual**. Aplicar
> saldo a favor a una factura baja `balance_due` y baja el saldo **sin crear asignación**, así
> que ese dinero salía de los dos términos de la resta: el informe **denunciaba a todo cliente
> que alguna vez hubiera gastado su saldo**, por el importe exacto que gastó. El tercer término
> correcto es lo **ganado** (`earned − reversed`), y así está ya el comando (§ 76).
>
> **Antes de tocar un solo peso**, volver a correr:
> ```
> php artisan billing:verify-orphan-payments --limit=100
> php artisan billing:audit-books --detail=C6
> ```
> Lo mismo vale para el hallazgo de «9 clientes con $1.252.000 fuera del pipeline»: parte podía
> ser saldo a favor legítimamente consumido.

Detectado el 2026-08-13 con el comando `billing:verify-orphan-payments`, que comprueba
por cliente la invariante `sum(pagos) == sum(aplicado a facturas) + saldo a favor`:

| Medida | Valor |
|---|---|
| Clientes descuadrados | **91** |
| Importe sin respaldo | **$5.709.350** |
| Periodos con lápida (`suppressed`) | 27 — 8 de julio, 19 de agosto |
| Facturas sin ningún ítem | 37 |

Es dinero **recibido de verdad**: el recaudo sigue en la tabla, pero hoy no paga ninguna
factura ni figura como saldo a favor del cliente. La causa dominante es el flujo de "borrar
la factura y crear otra": el borrado devuelve el importe como saldo a favor y después, o se
ajusta ese saldo a mano, o la factura de reemplazo nace sin consumirlo. Los tres huecos de
código ya están tapados (§ 30 de la bitácora); **los datos ya descuadrados no**.

**Recomendación.** No corregirlo en bloque: cada caso necesita criterio, y un script masivo
movería dinero real sobre una suposición. Recorrer la lista por importe descendente
(`php artisan billing:verify-orphan-payments --limit=100`) y por cada cliente decidir entre
devolver el importe al saldo a favor o reasignar el pago a la factura que corresponda.

**Antes de empezar, desplegar `feat/money-audit-trail`**: parte del descuadre puede venir del
bug de anulación de pagos que esa rama arregla, y sin ella las correcciones no quedan
registradas en el libro de auditoría — que es justamente lo que se necesita aquí.

### 🟠 P-00b · Recaudos y Finanzas no suman el mismo mes

El listado de **Recaudos** suma todos los pagos a propósito («lo que está en la tabla es dinero
efectivamente recibido»); el panel de **Finanzas** filtra `status = 'completed'`. Cualquier pago
con otro estado sale en una pantalla y no en la otra, y el cliente ve dos recaudos distintos del
mismo mes sin que nada se lo explique.

Hoy los dos caminos que crean pagos (`BillingService::registerPayment()` e
`InstallationBillingService`) escriben `completed`, así que **el riesgo es de datos heredados o
de un tercer camino futuro**, no del flujo actual. `billing:audit-books` lo reporta como `C10` y
`billing:statement` le pone precio a la diferencia.

**Recomendación.** Decidir **un** criterio y aplicarlo en los dos sitios. Si se mantiene el
filtro, el listado debería excluir igual y decirlo en pantalla; si no, quitarlo del panel. Lo
que no puede quedarse es la divergencia silenciosa: es exactamente la forma de descuadre que un
cliente descubre con un Excel.

### 📋 P-0 · La devolución de saldo al borrar una factura no des-consume el origen

Al borrar una factura que había sido pagada con saldo a favor, el saldo vuelve al cliente como un
movimiento `adjusted`, pero **no se des-consumen los `earned` originales** que lo habían pagado.

Es el lado conservador a propósito —nunca destruye saldo, que es el error caro— a costa de que
anular después el pago de origen ya no arrastre esa devolución: se devolvería solo la parte que
nunca se consumió, y el saldo restituido se queda con el cliente.

**Recomendación.** Si algún día hace falta exactitud total, `CustomerCredit` tendría que
des-consumir en orden LIFO los `earned` que financiaron esa factura, en vez de compensar con un
ajuste. Hoy no compensa la complejidad: el caso es raro y el error resultante siempre favorece al
cliente, nunca al ISP.

### ✅ P-1 · Falta un permiso `delete_clients` — RESUELTO 2026-08-31 (con el nombre `delete_customers`)

> **Ya estaba resuelto** cuando se revisó KAN-44 (2026-10-05): `Permissions::DELETE_CUSTOMERS`,
> concedido **solo** a los roles `code = 'admin'` por la migración `2026_08_31_000001`, protege
> `DELETE /api/customers/{customer}`. Lo fijan `CustomerDeletionControlsTest` y
> `ApiAuthorizationTest`. Se descartó la recomendación original de darlo también a `staff`,
> porque el borrado arrastra facturas y pagos (P-43). Esta entrada y un comentario de
> `routes/api.php` seguían diciendo lo contrario. Lo de abajo queda como contexto.

Borrar un cliente se apoya hoy en `edit_internet_service` porque el catálogo no tiene un
permiso propio para ello. Es más laxo de lo deseable: quien puede editar el servicio puede
borrar al cliente con todo su historial.

**Recomendación.** Añadir `DELETE_CLIENTS` a `Permissions`, incluirlo en los roles
`admin` y `staff` y ejecutar `permissions:sync` (que ya existe justamente para esto). Es
seguro porque el sync es aditivo y cubre los 30 roles canónicos.

### ✅ P-2 · Las contraseñas de router se serializan en la API — RESUELTO 2026-10-05 (KAN-45)

> **Resuelto** en la bitácora § 97. Primero el formulario: `RouterEdit.vue` ya no prellena la
> contraseña, «en blanco = conservar», y solo envía `password_rb` si se escribe. Después,
> `Router::$hidden` = `password_rb`, `vpn_password` y `wg_private_key` (la clave privada de
> WireGuard **también** salía, y no estaba en la tarjeta), más `has_password_rb`.
> `VpnService::verifyConnection()` tampoco devuelve la contraseña. Ojo: en contra de lo que
> decía la recomendación, el backend **no** ignoraba un `password_rb` vacío: lo rechazaba
> (`sometimes|required`). Por eso el arreglo es omitir el campo. Lo de abajo queda como
> contexto.
>
> **El mismo agujero en `Sectorial::pass_rb`, cerrado el 2026-11-07** (bitácora § 123). KAN-45
> sólo cubrió `Router`: `GET /api/sectorials` y `/api/sectorials/{id}` seguían devolviendo la
> contraseña del RouterBoard descifrada, y esas rutas las abren `view_support`, `view_clients`
> y `add_clients` (los selectores de elemento de red). Mismo arreglo —`$hidden`,
> `has_pass_rb`, «en blanco = conservar» en `SectorialEdit.vue`— y además el backend **ignora**
> un `pass_rb` vacío en la edición, para que un formulario viejo en caché no la borre durante
> el despliegue.

`password_rb` y `vpn_password` viajan en la respuesta de `GET /api/routers/{id}`. No se
pusieron en `$hidden` porque `RouterEdit.vue` prellena el formulario con ese valor y lo
reenvía al guardar: ocultarlo **borraría la credencial** en la primera edición.

**Recomendación.** Cambiar el formulario a «dejar en blanco para conservar la contraseña
actual» (el controlador ignora el campo si llega vacío) y sólo entonces añadirlas a
`$hidden`. Es trabajo de frontend, no de backend.

### ✅ P-3 · Un placeholder de otro tipo de documento se blanquea sin avisar

> **Resuelto el 2026-08-06** junto con P-13. `App\Services\Templates\TemplateDiagnostics`
> detecta el caso con su propio `kind` (`wrong_type`) y un mensaje distinto al de un typo:
> *"Existe, pero sólo en la plantilla de Factura. En Contrato sale en blanco."* Cubre tanto
> escalares como bloques de los 3 tipos. El diagnóstico sigue corriendo **fuera** del render:
> el token se sigue blanqueando, exactamente igual que antes.
> Ver `BITACORA_TECNICA.md` § 16. El diagnóstico original se conserva abajo.

Si un tenant pega `{{factura.tabla_items}}` (o cualquier `{{factura.*}}`) dentro de la
plantilla de **contrato**, el sistema lo blanquea a `''` en silencio — mismo camino que un
typo genuino (`{{factura.tabla_item}}` sin la "s"). El mecanismo de aviso `X-Template-Warnings`
**no** lo cubre: sólo reporta bloques que sí correspondían al tipo de documento actual pero no
se pudieron insertar en su posición (ej. dentro de un atributo HTML); un token de otro tipo ni
siquiera llega a generar un marcador, así que `BlockMarkerInjector` nunca lo ve. Verificado
empíricamente el 2026-08-01 (no es una suposición): `lastRenderWarnings()` vuelve `[]` en este
caso.

Es consistente con la regla ya aprobada de "token desconocido → vacío, sin romper el render"
(vigente desde la Fase 1 de plantillas), pero un cross-type es plausiblemente el error más común
en la práctica — copiar y pegar entre plantillas de distinto tipo — y hoy no tiene ninguna señal,
a diferencia de un bloque mal posicionado del mismo tipo.

**Recomendación.** Extender `PlaceholderResolver::apply()` (o una capa antes) para que, cuando
un token no reconocido coincida con un nombre válido en el catálogo de **otro** tipo de
documento (`config/document_placeholders.php` + `config/document_placeholder_blocks.php` de los
3 tipos), lo reporte por el mismo canal que ya existe (`lastRenderWarnings()` /
`X-Template-Warnings`) con un mensaje distinto ("este marcador es de Factura, no de Contrato")
en vez de tratarlo como un typo genérico. No se implementó porque se identificó *después* de
cerrar el alcance de la sesión que construyó el mecanismo de avisos, no por complejidad.

### ✅ P-4 · Modo avanzado: editor de texto plano, sin editor visual ni protección contra typos en el token

> **Resuelto el 2026-08-06**, por un camino distinto al que proponía la recomendación. (a) El
> typo en el token ya no pasa desapercibido: `TemplateDiagnostics` lo reporta con sugerencia por
> cercanía, sin necesidad de un Blot atómico de Quill. (b) La ayuda visual llegó al reemplazar
> Quill por `HtmlDocumentEditor` (iframe editable): ahora el modo normal **muestra el documento
> como va a salir en el PDF**, y el interruptor de modo avanzado es una vista del mismo
> contenido, no otro contenido. El `<textarea>` del modo avanzado se conserva a propósito: para
> editar el código fuente es lo correcto. Ver `BITACORA_TECNICA.md` § 16 y § 17.
> El diagnóstico original se conserva abajo.

El modo avanzado de plantillas (HTML/CSS completo) se implementó con un `<textarea>` simple,
a propósito ("sin editor visual sofisticado, eso se mejora después" — decisión explícita del
2026-08-01 para cumplir un plazo). Un tenant en este modo puede: (a) escribir un placeholder mal
y no enterarse (mismo comportamiento que P-3, pero más fácil de gatillar sin autocompletado),
(b) no tener ninguna ayuda visual de qué placeholders existen mientras escribe.

**Recomendación.** Evaluado y descartado para V1 un Quill Blot custom (chip no editable/atómico
tipo "[📊 Tabla de ítems]") que eliminaría la clase completa de "typo en el token" — más caro
en tiempo de desarrollo, se decidió no construirlo sin evidencia real de que se necesita. Si
soporte empieza a recibir tickets de "mi plantilla avanzada no muestra X", es la señal de
retomarlo.

### 📋 P-5 · Modo avanzado no permite imágenes de fondo vía CSS, ni siquiera desde un host propio

`background-image`, `background` (shorthand) y `list-style-image` están **excluidas a
propósito** del allowlist de `AdvancedTemplateSanitizer` — ninguna propiedad que sólo tenga
sentido con `url()` está permitida, para que `url()` quede bloqueado por diseño del allowlist
y no sólo por el filtro de esquema (`URI.AllowedSchemes`). Efecto secundario: un tenant no
puede poner una imagen de fondo en su factura desde CSS, ni siquiera apuntando a un host
`https://` explícitamente permitido. Sí puede lograr un efecto similar con `<img>` en el body
(sí está permitido, con `src` validado por el mismo filtro de esquema).

**Recomendación.** Si se pide esta capacidad, la opción más segura no es abrir `url()` en CSS
— es agregar un flujo de subida de imagen propio (como ya existe para el logo del tenant,
`POST /api/tenant/logo`) y exponerla como un placeholder de bloque (`{{empresa.imagen_fondo}}`)
en vez de como CSS libre, manteniendo la garantía de "cero `url()` en CSS" intacta.

**Actualización 2026-08-03.** Exactamente este patrón ya se implementó para el logo
(`{{empresa.logo}}`, `BlockPlaceholderResolver::resolveLogo()`, ruta local vía
`public_path('storage/'.$tenant->logo)`, nunca `url()` en CSS ni una URL remota) — disponible en
los 3 tipos de documento. Un `{{empresa.imagen_fondo}}` seguiría el mismo precedente casi sin
trabajo nuevo si se pide.

### 📋 P-6 · La `APP_KEY` de este `.env` local no desencripta los datos cifrados sincronizados desde producción

Detectado 2026-08-04 al investigar por qué `GET /api/tenants/{id}` devolvía 500 y "reseteaba"
la marca (logo/color/pie de página) en cada recarga de **Configuración → Plantillas de
Documentos**. La causa real no tenía nada que ver con plantillas ni con branding:
`TenantController::show()` intentaba leer `$tenant->google_maps_api_key` (columna con cast
`encrypted`, ajena por completo al resto del payload) sólo para calcular un booleano, y el
valor guardado no se puede desencriptar con la `APP_KEY` de este `.env` — `DecryptException:
The MAC is invalid`.

Verificado que **no es un caso aislado**: en `ispwatch_dev` fallan también `Router.password_rb`,
`Router.wg_private_key`, `CustomerProfile.pppoe_password`/`hotspot_password` (todas las columnas
con cast `encrypted` que se probaron). **También falla igual apuntando directo al schema
`public`** (producción, mismo `.env`/misma `APP_KEY` de este equipo, sólo lectura) — es decir,
esta `APP_KEY` local nunca coincidió con la que cifró esos datos, en ninguno de los dos schemas.
La hipótesis con más evidencia es que **no es una incidencia de producción**: la app real en
DigitalOcean App Platform tiene su propia `APP_KEY` en sus variables de entorno (no en este
archivo), separada de la de este equipo por diseño — si production no pudiera desencriptar sus
propios datos, routers y túneles VPN estarían caídos de forma visible en vivo, no sólo en una
pantalla de configuración local. Sigue siendo una hipótesis: nadie ha comparado todavía la
`APP_KEY` real de App Platform contra la de este `.env`.

**Ya corregido (2026-08-04):** `TenantController::show()`/`mapsConfig()` ahora aíslan el acceso a
`google_maps_api_key` en `safeGoogleMapsApiKey()` — un valor no desencriptable ya no tumba el
resto del payload del tenant (branding, nombre, dirección...), sólo hace que
`has_google_maps_key`/`has_key` reporten `false`. Esto resuelve el síntoma inmediato (branding
otra vez visible) pero **no** resuelve el problema de fondo: mientras la `APP_KEY` local no
coincida con la que cifró los datos, este equipo seguirá sin poder leer contraseñas de router,
llaves WireGuard ni contraseñas PPPoE/hotspot sincronizadas desde producción — cualquier feature
de dev que dependa de desencriptar esos campos (ej. probar una conexión SSH a un router real
sincronizado) seguirá fallando en silencio o con `DecryptException` sin capturar.

**Recomendación.** Confirmar contra las variables de entorno reales de App Platform si la
`APP_KEY` de producción coincide con la de este `.env` (sin pegarla en ningún sitio inseguro,
sólo confirmar que son la misma). Si no coincide — lo más probable — no hay nada que "reparar":
es el comportamiento esperado de tener `APP_KEY` distintas entre entornos por seguridad, y
`db:sync-dev`/una copia directa de `public` seguirán trayendo ciphertext indescifrable a menos
que se traiga también la `APP_KEY` real (sólo si el equipo decide que vale la pena tener esa
clave en local, con el riesgo que eso implica). Aplicar el mismo patrón de
`safeGoogleMapsApiKey()` (degradar a `null` + loguear, nunca tumbar todo un endpoint) en
cualquier otro sitio que lea un campo `encrypted` fuera de un flujo que ya lo espera
explícitamente (ej. conexión real a un router).

### ✅ P-7 · El whitelist de contrato no tiene "departamento"/"ciudad" del cliente — RESUELTO 2026-08-05

Detectado 2026-08-04 preparando un HTML real de cliente (exportado de WispHub) para probar contra
el modo avanzado: el contrato original usaba `{{cliente.localidad}}` (Departamento) y
`{{cliente.ciudad}}` (Municipio) — ninguno de los dos existe en
`config/document_placeholders.php` para `contract` (sólo hay `cliente.direccion`, que en la
práctica es sólo la dirección de calle, sin departamento/ciudad por separado). Se reemplazaron por
texto literal `(no disponible en ISPwatch)` en el HTML de prueba corregido, no por un placeholder
real — de lo contrario se habrían blanqueado en silencio sin que nadie notara por qué.

**Resuelto 2026-08-05** (confirmado explícitamente por el usuario). Se agregaron
`cliente.ciudad` (Municipio) y `cliente.departamento` (Departamento) a la whitelist de
`contract` y a `PlaceholderResolver::forContract()`, resueltos desde
`customer_profile.city` / `.state` — las columnas existen desde la migración
`2025_12_22_163903_add_location_fields_to_customer_profile_table`, verificado antes de
implementar en vez de asumir el nombre.

Se eligió `cliente.departamento` y **no** `cliente.localidad` (el nombre de WispHub): la
columna se llama `state` y "departamento" es el término del formato CRC, mientras que
"localidad" en Colombia significa otra cosa (subdivisión de Bogotá). La equivalencia con el
nombre de WispHub quedó documentada en la tabla de migración de marcadores de
`docs/MANUAL_USUARIO.md`. Ver `docs/BITACORA_TECNICA.md` § 15.4.

### 🟡 P-8 · dompdf recorta el contenido de una celda de tabla más alta que una página — aviso en vista previa HECHO 2026-10-05 (KAN-60)

> **(b) resuelto** en la bitácora § 94: `TemplateDiagnostics` emite `kind: long_table_cell` por
> `X-Template-Warnings` cuando una celda pasa de 2.500 caracteres de texto visible. **La causa
> sigue en pie**, porque dompdf sigue recortando. Lo de raíz es P-15 (cambiar de motor de PDF).
> El umbral es una heurística y no mide el desborde real: puede avisar de una celda que sí
> cabe, y no avisa de una más corta que desborde por letra grande o por un marcador que
> resuelve mucho texto.

Detectado 2026-08-04 diagnosticando páginas en blanco en un contrato real exportado de WispHub.
dompdf **no sabe partir una celda de tabla entre páginas**: si el contenido de un `<td>` excede el
alto de la hoja, empuja la celda entera a la página siguiente (dejando la anterior en blanco) y
**descarta en silencio lo que no cabe** — sin excepción, sin log, sin warning.

Medido sobre el mismo documento, con el texto plano verificado idéntico antes y después de la
conversión:

| Bloque "TRATAMIENTO DE DATOS" | Páginas | En blanco | Texto extraído |
|---|---|---|---|
| Como `<table>` (original) | 7 | 1 | 15.847 caracteres |
| Como `<div>` | 6 | 0 | **17.682 caracteres** |

Es decir: **~1.800 caracteres de texto legal se estaban perdiendo del PDF firmado**, no sólo
maquetando mal. En un contrato eso no es cosmético.

**Por qué no se corrige en el sanitizer.** Saber si una celda va a desbordar exige renderizar
primero (depende del contenido resuelto, del tamaño de papel y de la fuente). Convertir toda tabla
de una celda a `<div>` a ciegas cambiaría el diseño de plantillas que hoy funcionan bien. Las otras
dos causas de páginas en blanco sí se automatizaron
(`AdvancedTemplateSanitizer::fixDompdfPaginationQuirks()`) precisamente porque son deterministas y
no dependen del contenido.

**Recomendación.** (a) Documentar la regla para quien edite plantillas en modo avanzado: *no
envuelvas texto largo en una celda de tabla, usa `<div>`* — ya reflejado en `MANUAL_USUARIO.md`.
(b) Evaluar un chequeo en la vista previa que detecte celdas sospechosamente largas y avise por el
header `X-Template-Warnings`, reutilizando el mecanismo que ya existe para bloques huérfanos. Es la
única forma de que el tenant se entere sin tener que comparar el PDF carácter por carácter.

### 🟡 P-9 · Auditoría de Finanzas (2026-08-05): deuda restante tras ejecutar el plan — punto 3 HECHO 2026-10-05 (KAN-52)

> **Punto 3 resuelto** (bitácora § 108): las 9 descargas que dejaban el blob en memoria usan
> `downloadBlob()`, cada una con su MIME. La vista previa de plantillas revoca su URL a los 60 s.
> Las otras 2 de las 13 ya limpiaban. `BlobDownloadLeakTest` impide que vuelva el patrón.
> **Siguen pendientes** el punto 1 (búsqueda sin índice, `pg_trgm`) y el 2 (adoptar o borrar
> `SearchBar`, `StatusBadge` y `LoadingSkeleton`, que es una decisión).

Auditoría de UX/rendimiento sobre Facturación, Pagos/Recaudos, Servicios Adicionales, Gastos y
Categorías de Gasto. Las **Fases 1** (debounce y guard anti-carrera en Facturación, índices
compuestos, búsqueda de texto en Gastos), **2** (paginación y agregados server-side en Gastos) y
**3** (totales en dinero en Facturación y Recaudos), **4** (exportación a CSV de los tres
listados), **5** (unificación visual bajo el acento esmeralda) y **6** (historial de Servicios
Adicionales) están **todas implementadas**. La 6 se resolvió con un atajo a Facturación filtrada
por tipo, no con un listado propio — el razonamiento está en el registro de decisiones de
`BITACORA_TECNICA.md`.

**Lo que queda es deuda identificada, no plan pendiente:**

- La búsqueda por cliente en Facturación y Recaudos usa `whereHas` + `ILIKE`, que no aprovecha
  índice B-tree. Al volumen actual no duele; sería el próximo cuello de botella real y la salida
  sería `pg_trgm`/GIN.
- Quedan otros componentes de `resources/js/components/ui/` sin usar en todo el proyecto
  (`SearchBar`, `StatusBadge`, `LoadingSkeleton`), andamiaje de un intento anterior de sistema de
  diseño. La Fase 5 reescribió y puso en uso `PageHeader` y añadió `StatCard`; los tres restantes
  siguen siendo código muerto: o se adoptan, o conviene borrarlos para que nadie los tome por el
  estándar vigente.
- El patrón "crear un `<a>`, hacerle click y olvidarlo" para descargar blobs está repetido en
  **13 sitios** (PDFs de factura, plantillas, importadores…). Ninguna de esas copias quita el
  elemento del DOM ni llama a `URL.revokeObjectURL()`, así que el blob queda retenido en memoria
  hasta recargar la página. La Fase 4 introdujo `resources/js/utils/download.js`, que sí limpia;
  migrar las 13 llamadas restantes es un cambio mecánico pero toca flujos ajenos a Finanzas
  (PDFs, importación), así que se dejó fuera del alcance de la fase.

### 📋 P-10 · La factura de excepción no cobra el arrastre pendiente

**Contexto.** Un cliente sin plan que cobrar (sin `user_services` activo, o con plan de cortesía
permanente) pero con servicios adicionales recibe una factura sólo con ellos —
`BillingService::issueAdditionalOnlyInvoice()`. Esa factura aplica el saldo a favor del cliente,
pero **no** llama a `applyPendingCarryoversTo()`.

**Consecuencia.** Si ese cliente abonó parcialmente una factura anterior, el saldo arrastrado queda
en `invoice_carryovers` con estado `pending` **para siempre**: el arrastre se cobra en la siguiente
factura mensual, y este cliente nunca recibe una. Es plata que se deja de cobrar sin que nadie se
entere.

**Por qué se dejó así.** La factura de excepción se diseñó para cobrar una cosa concreta e
identificable — el alquiler del equipo —, y mezclarle deuda de un abono viejo sorprendería al
cliente que la recibe. Añadirlo es una línea (`$this->applyPendingCarryoversTo($invoice)`), pero
cambia lo que esa factura significa, y el caso es la intersección de tres situaciones poco
frecuentes: cliente sin plan **y** con adicionales **y** con un abono parcial previo.

**Recomendación.** Decidirlo explícitamente cuando aparezca el primer caso real. Si se opta por
cobrarlo, el aviso al cliente debería desglosar las dos cosas para que no parezca un cobro doble.

### 📋 P-11 · `billing:generate-tenant` sigue siendo una segunda ruta de facturación

`GenerateTenantInvoicesOneOff` crea mensualidades **sin pasar por**
`BillingService::createMonthlyInvoiceFor()`: duplica la creación de la factura, el ítem del plan
y la aplicación del saldo a favor. Su propio encabezado dice *"ONE-OFF ops command (safe to delete
after use)"*.

Ya mordió una vez: al añadir los servicios adicionales recurrentes, este comando habría facturado
de menos y en silencio. Se parcheó llamando a `addRecurringExtrasTo()`, pero el problema de fondo
sigue: **cualquier cosa nueva que entre en la factura mensual hay que acordarse de replicarla
aquí**, y el día que alguien no se acuerde, el error no dará ninguna señal.

**Recomendación.** Borrarlo si ya cumplió su propósito (es la opción limpia), o reescribirlo para
que delegue en `createMonthlyInvoiceFor()` con un flag que suprima las notificaciones — que es lo
único que justificaba tener una copia.
### 🟡 P-9 · Los documentos anteriores al paso a S3 pueden estar perdidos, y la interfaz no lo distingue — auditoría HECHA 2026-10-05 (KAN-62)

> **Hecho** (bitácora § 101): `php artisan documents:audit-storage`, de solo lectura, lista
> los documentos sin archivo en S3. Separa «perdido» de «no se pudo consultar» y marca si son
> anteriores al paso a S3. **No se ha ejecutado contra producción.** Necesita autorización y
> lo corre quien tenga acceso. **Sigue pendiente la decisión** de qué hacer con los perdidos:
> purgarlos, o marcarlos con una columna para que la interfaz diga «se perdió antes de
> julio». Mientras no se decida, la interfaz sigue sin distinguirlos.

Hasta el 29-jul-2026 (`828865c`) los documentos de cliente se escribían en el disco `public`
de Laravel y se servían con `asset('storage/…')`. En App Platform el sistema de archivos del
contenedor es **efímero**: en cada despliegue los bytes desaparecían mientras las filas de
`customer_documents` sobrevivían. Ese es el origen del síntoma «subo los documentos y después
no se ven». El almacenamiento ya está corregido (todo va a S3, con URL firmada de 30 minutos),
pero quedan dos cabos:

1. **`documents:migrate-to-s3` sólo rescata lo que siga vivo en el disco local**, y sólo si se
   ejecuta desde la misma instancia que recibió los archivos. Si producción se redesplegó antes
   de correrlo, esos bytes ya no existen en ninguna parte. **No consta que se haya ejecutado.**
2. **La convención de rutas no cambió, sólo el disco**, así que una fila vieja y una nueva se
   ven idénticas: `file_path` no permite distinguirlas. La interfaz pinta la tarjeta igual y el
   enlace devuelve un error del proveedor, sin explicación para el usuario.

**Recomendación.** Un comando de auditoría que recorra `customer_documents` comprobando
`Storage::disk('s3')->exists($file_path)` y, o bien marque las filas huérfanas con una columna
propia, o las liste para decidir si se purgan. Sin eso, el operador no puede distinguir «este
documento se perdió en la migración» de «hay un problema con el almacenamiento ahora mismo», y
cada caso llega a soporte como un bug nuevo.
### ✅ P-10 · Eliminar un cliente no lo desaprovisiona del router — RESUELTO

> **Corregido el 2026-09-09.** Esta entrada seguía marcada como pendiente, pero **P-16 la
> resolvió el 2026-08-06**: `CustomerDeletionService` inyecta `CustomerDeprovisionManager`
> y limpia la configuración en el equipo antes de borrar. El texto de abajo describe el
> estado anterior al arreglo y se conserva por el diagnóstico, no como trabajo pendiente.


`CustomerProfileController::destroy()` borra `customer_profile` y `users` dentro de una
transacción y nada más: **no llama a `suspendCustomer()` ni a ninguna rutina de limpieza en
RouterOS**. La cola/secret/binding del cliente se queda en el equipo y el cliente **sigue
navegando**, ahora además invisible para el sistema — no aparece en ninguna lista, así que
nadie lo detecta salvo por consumo anómalo.

Es la variante silenciosa de la fuga de ingreso que el producto existe para cerrar. Detectado
al verificar el manual de usuario el 2026-08-03; documentado como advertencia en
`MANUAL_USUARIO.md` §5.5 mientras no se resuelva en código.

**Recomendación.** Antes de borrar, ejecutar el mismo camino que la suspensión manual
(`RouterProvisioningService::suspendCustomer`) o una limpieza dedicada, y registrar el intento
en `suspension_action_logs` para que el failover lo reintente si el equipo no responde. Un
borrado que falla en el router no debería abortar el borrado en BD, pero **sí** debe quedar
registrado: hoy no queda rastro de ninguna clase.

### 📋 P-11 · `$monthlyRevenue` se calcula en el Dashboard y nunca se usa

En `DashboardController::stats()` se consulta la suma de facturas `paid` emitidas en el mes
(`$monthlyRevenue`) y luego la respuesta devuelve `revenue.monthly => $monthlyPayments` — los
**pagos** recibidos en el mes. La variable calculada queda muerta: es una consulta agregada por
petición al Dashboard que no alimenta nada.

Las dos métricas son legítimas pero distintas (facturado-y-cobrado del mes vs. caja del mes), y
hoy no está claro cuál se quiso mostrar. El manual documenta **el comportamiento real** (pagos).

**Recomendación.** Decidir producto: si la tarjeta debe seguir siendo caja, borrar
`$monthlyRevenue`; si debía ser lo facturado, cambiar la clave de la respuesta y avisar del
cambio de significado. No tocarlo a ciegas — el número que hoy ve el operador cambiaría.

### ✅ P-12 · El Centro de Ayuda no tiene forma sancionada de actualizarse en producción — RESUELTO 2026-10-05 (KAN-75)

> **Punto 1:** el camino sancionado ya existía desde el 2026-08-19. Es una migración de datos
> idempotente que lee `database/seeders/content/*.php` y solo reescribe lo que nadie editó
> (huella md5; ver `2026_10_01_100000`). **Punto 2, resuelto en la bitácora § 104:**
> `HelpCenterSeeder` ya no empieza borrando todo. Es un upsert por nombre de categoría y por
> (categoría, título), y no toca lo creado desde la UI. Límite: un artículo que se renombre en el
> seeder deja el viejo, que debe retirarse con una migración. Lo de abajo queda como contexto.

El contenido que el usuario lee dentro de la app vive en `help_categories` / `help_articles` y
lo produce `HelpCenterSeeder`. Hay dos problemas encadenados:

1. **`migrate:both --seed` omite `public` a propósito** (`MigrateBothSchemas`: *"los datos solo
   se crean en ispwatch_dev"*). La regla es correcta para catálogos y data demo, pero el Centro
   de Ayuda **no es data demo: es contenido de producto**. Resultado: no existe un camino
   sancionado para publicar una corrección del manual, hay que correr
   `db:seed --class=HelpCenterSeeder` a mano contra `public`.
2. **`HelpCenterSeeder::run()` empieza con `HelpArticle::query()->delete()` y
   `HelpCategory::query()->delete()`.** Es un reemplazo total, no un upsert. Hoy eso es
   inofensivo — verificado el 2026-08-03 contra `public`: 30 artículos, 9 categorías, **cero**
   con `updated_at > created_at`, o sea nadie ha editado nada desde la UI. Pero el Centro de
   Ayuda **tiene editor de superadmin**: en cuanto alguien escriba un artículo desde la app, el
   siguiente seed lo borra sin aviso.

**Recomendación.** Convertir el seeder en idempotente por clave estable (`updateOrCreate` sobre
un `slug` de categoría/artículo, que hoy no existe) y borrar sólo lo que el propio seeder
gestiona, dejando intacto lo creado desde la UI. Con eso, publicar contenido deja de ser
destructivo y se puede permitir en `public` sin contradecir la separación dev/prod — que es lo
que hoy obliga a elegir entre "no actualizar el manual" y "correr un seeder destructivo contra
producción a mano".



### 📋 Observación menor

El portal de pago (`resources/views/payment-portal.blade.php`) muestra un teléfono de
soporte y un WhatsApp **fijos en el código** (`+573001234567`), iguales para todos los
tenants. Deberían salir de `tenant.billing_phone`.

> **2026-10-05 (KAN-81), parcial.** Se **retiró** el número falso (bitácora § 107): ahora el
> portal remite al teléfono que figura en la factura o el contrato del abonado. **No** se pudo
> reemplazar por `tenant.billing_phone`, porque el portal no sabe de qué ISP es el abonado: los
> routers redirigen por `dst-nat` a una sola `PORTAL_IP` de la plataforma, y la redirección no
> lleva el tenant. **Decisión pendiente** sobre cómo identificarlo. Las opciones:
> - una `PORTAL_IP` o un subdominio por tenant;
> - un parámetro en los enlaces que comparte el ISP (expone nombre y teléfono por enumeración);
> - resolverlo por la IP de origen del abonado. No es viable con NAT.

---

### ✅ P-13 · Migrar una plantilla desde otro sistema no tiene ninguna ayuda dentro de la app

> **Resuelto el 2026-08-06.** `App\Services\Templates\TemplateDiagnostics` inspecciona el
> borrador crudo y devuelve hallazgos con el mensaje ya redactado, por
> `X-Template-Warnings` (vista previa) y por la clave `warnings` del JSON (guardar, que es
> donde más importa: guardar activa la plantilla). Detecta marcadores ajenos con y sin
> llaves, cross-type (P-3), typos con sugerencia por cercanía, e imágenes remotas.
> Equivalencias en `config/document_placeholder_aliases.php`, por tipo de documento.
> **No se traduce automáticamente**, a propósito — ver el razonamiento en
> `BITACORA_TECNICA.md` § 16.3. Contra el HTML real que originó el reporte: 10 hallazgos,
> cero falsos positivos. El diagnóstico original se conserva abajo.

Detectado 2026-08-05 con un tenant que pegó su contrato completo exportado de WispHub en modo
avanzado y reportó que "no toma bien la plantilla". El HTML estaba bien y el sanitizer lo dejaba
prácticamente intacto; lo que fallaba eran los **nombres de los marcadores**, que no son
compatibles entre sistemas. `PlaceholderResolver::apply()` blanquea en silencio cualquier
`{{…}}` desconocido — comportamiento correcto y deliberado (un typo nunca debe romper el render),
pero indistinguible de "el sistema no funciona" desde la interfaz: el usuario ve el HTML correcto
y los datos en blanco, sin ninguna pista de por qué.

La tabla de equivalencias WispHub → ISPwatch quedó documentada en `MANUAL_USUARIO.md`, pero
**vive sólo en la documentación**: nadie la va a leer en el momento en que pega el HTML.

**Recomendación.** Reutilizar el mecanismo de `X-Template-Warnings` que ya existe para bloques
huérfanos: al previsualizar, recolectar los tokens `{{…}}` que no están en la whitelist del tipo
y devolverlos como aviso — *"3 marcadores no se reconocen y saldrán en blanco: `plan_internet.precio`,
`fecha_instalacion`, `cliente_nombre`"*. Cuando el token desconocido tenga un equivalente conocido,
sugerirlo. Es el mismo camino que P-8 propone para las celdas largas, y ataca la causa raíz de esta
clase entera de reportes. Relacionado con la nota existente sobre placeholders *cross-type* que se
blanquean sin aviso — es el mismo agujero de diagnóstico, visto desde otro ángulo.

### ✅ P-14 · Los mocks de dompdf en los tests se rompen con cada método nuevo del wrapper — RESUELTO 2026-10-05 (KAN-65)

> **Resuelto** en la bitácora § 109: `Tests\TestCase::fakePdf()` centraliza el doble y deja escrito el motivo una sola vez. Las 26 copias de 8 archivos lo usan, y `FakePdfHelperTest` impide volver a mockear `PDF::class` a mano. Lo de abajo queda como contexto.

Detectado 2026-08-05 al agregar `setPaper()` en `TemplateRenderer`: 14 pruebas fallaron con
`BadMethodCallException: Method Mockery_…_PDF::setPaper() does not exist on this mock object`,
apuntando al código de producción y no a la causa real.

`Barryvdh\DomPDF\PDF` **no define** la mayoría de su API fluida: la resuelve por `__call()`
reenviando al `Dompdf` interno. Mockery valida contra los métodos reales de la clase, así que
ningún método mágico existe para el mock. Se resolvió con `->shouldIgnoreMissing(\Mockery::self())`
en los 26 sitios donde se mockea el PDF.

**Por qué sigue siendo deuda.** El arreglo es correcto pero está copiado en 8 archivos de prueba, y
la trampa vuelve en cuanto alguien llame a otro método del wrapper. Un helper en `Tests\TestCase`
(`fakePdf()`) centralizaría la construcción y dejaría el motivo escrito una sola vez, en vez de
obligar a cada quien a redescubrir por qué el mensaje de error miente sobre dónde está el problema.

### 📋 P-15 · La vista previa del editor nunca va a ser idéntica al PDF mientras el motor sea dompdf

Detectado 2026-08-06 (ver `BITACORA_TECNICA.md` § 18 y § 21). El editor visual ya reproduce el **ancho
imprimible real** (calculado por `PdfPageGeometry`, no copiado a ojo), imita los defaults de dompdf
—margen del `body`, `font-size`, `line-height`—, dibuja los cortes de página, muestra el logo puesto
en su sitio y marca las imágenes remotas. Y desde § 21 hay un panel con el **PDF real** al lado, que
es lo que zanja cualquier duda concreta. Pero el editor sigue siendo un navegador y el PDF lo genera
**dompdf**, que implementa un subconjunto pobre de CSS 2.1: `float`, `position`, flexbox, grid y buena
parte del box model se comportan distinto. Cualquier plantilla que se apoye en ellos va a seguir
divergiendo **dentro del editor**, y no hay forma de arreglarlo desde ese lado.

Se suma una limitación que tampoco se puede tapar desde el editor: dompdf **no lee las fuentes del
sistema**. Sólo tiene las 14 base del PDF y las tres DejaVu que trae empaquetadas, así que
`font-family: Calibri` cae a Times y el texto ocupa distinto. Hoy se avisa
(`TemplateDiagnostics`, `kind: unsupported_font`); resolverlo de verdad es o instalar fuentes en
`storage/fonts` con `load_font`, o cambiar de motor.

**Recomendación.** Sustituir dompdf por un renderizador basado en navegador — `spatie/browsershot`
(Puppeteer) o **Gotenberg** (servicio HTTP con Chrome dentro). Con eso la paridad es exacta por
construcción: el PDF lo produce el mismo motor que dibuja el editor. Además desaparecen de un golpe
las tres limitaciones ya registradas (celda de tabla que no se parte y trunca en silencio, alturas
fijas que generan páginas en blanco, `enable_remote = false`).

**Por qué no se hizo ahora.** No es un refactor, es infraestructura: hay que meter Chrome en el
droplet de DigitalOcean (o levantar Gotenberg como componente aparte), con lo que eso implica en
imagen, memoria y despliegue. `TemplateRenderer` ya concentra los 6 caminos de render, así que el
cambio del lado del código está acotado; la decisión es de plataforma y de costo.

### 📋 P-18 · Las plantillas guardadas antes del 2026-08-06 perdieron sus reglas `body`/`html`

Detectado y arreglado el 2026-08-06 (ver `BITACORA_TECNICA.md` § 21.2). Hasta esa fecha,
`AdvancedTemplateSanitizer` descartaba en silencio **toda** regla CSS cuyo selector fuera `body` o
`html`, que es donde una plantilla exportada de Word o de otro panel pone su tipografía base
(`font-family`, `font-size`, márgenes, ancho). El sanitizer ya no lo hace, pero **lo que se descartó
entonces no está en ninguna parte**: `document_templates.body_html` guarda el resultado ya saneado,
no el original.

**Alcance.** Sólo plantillas en modo avanzado guardadas antes del 2026-08-06 y que traían reglas
`body`/`html`. Síntoma: el PDF sale con la letra por defecto de dompdf (Times) aunque el editor
muestre otra cosa.

**Recomendación.** No hay migración posible; el arreglo es volver a pegar el HTML original y guardar.
Está anotado en el manual de usuario. Si algún día importa auditarlo, se puede listar por SQL las
filas con `is_advanced_mode = true` y `updated_at < '2026-08-06'` para avisar a esos tenants.

**Aprendizaje aplicable.** Guardar únicamente el HTML saneado hace que cualquier bug del sanitizer sea
**irreversible**. Conservar el original crudo junto al saneado (una columna más) permitiría re-sanear
tras un arreglo, en vez de pedirle al usuario que rehaga su trabajo.

### ✅ P-16 · Borrar un cliente deja los archivos en S3, la configuración en el router y filas huérfanas

> **Resuelto el 2026-08-06.** `App\Services\CustomerDeletionService` orquesta el borrado
> completo y `App\Services\MikroTik\CustomerDeprovisionManager` es la contrapartida de borrado
> en el router que no existía (todos los managers tenían sólo `ensure*`). Se borran los objetos
> de S3 —incluidas las fotos de instalación, que se recogen por `installation_id` porque su
> `customer_id` puede ser NULL—, se barre la configuración del equipo (secret y sesión PPPoE,
> queue, HotSpot, lease, address-lists, ARP y amarre) y se limpian las tres tablas sin clave
> foránea. El prospecto se desliga en vez de borrarse: es un registro comercial propio.
> Un fallo del router no aborta el borrado pero se reporta como aviso, no como éxito.
> Ver `BITACORA_TECNICA.md` § 19. **Queda abierta la decisión de producto** sobre archivar
> (`SoftDeletes`) en vez de borrar, para conservar la historia contable.
> El diagnóstico original se conserva abajo.

Detectado 2026-08-06 al verificar qué se borra realmente. `CustomerProfileController::destroy()`
hace exactamente dos cosas: `$customer->delete()` y `$user->delete()`. `User` **no** usa
`SoftDeletes`, así que es un borrado real y las claves foráneas en cascada se disparan de verdad.

**Lo que sí se borra en cascada** (verificado contra `information_schema` del esquema `public`, no
supuesto): `customer_profile`, `customer_documents`, `invoices`, `payments`, `invoice_carryovers`,
`user_services`, `customer_additional_services`, `billing_action_logs`, `suspension_action_logs`,
`support_ticket_message`, `support_ticket_attachment`.

**Lo que queda, y es el problema:**

1. **Los archivos en S3 no se borran nunca.** `Storage::disk('s3')->delete()` sólo se ejecuta en
   `CustomerDocumentController::destroy()`, o sea al borrar **un** documento a mano. La cascada
   ocurre dentro de PostgreSQL, que jamás pasa por PHP: al borrar el cliente desaparecen las filas
   de `customer_documents` y los objetos quedan en el bucket **para siempre**, sin nada que apunte a
   ellos. Son contratos firmados y fotos de instalación, o sea datos personales, pagando
   almacenamiento y sin forma de localizarlos.
2. **El cliente sigue configurado en el router.** `destroy()` no llama a ningún manager de MikroTik:
   no elimina el secret PPPoE, la simple queue, el usuario de HotSpot, el lease DHCP ni las reglas de
   bloqueo. **El cliente borrado sigue navegando**, y ahora ya no existe en ISPWatch ningún registro
   de quién era ni qué IP tenía. Fuga de ingreso silenciosa y configuración huérfana en el equipo.
3. **Tres tablas quedan con filas huérfanas** porque no tienen clave foránea, sólo un índice:
   `customer_installations.customer_id` (las actas de instalación), `bulk_provision_runs.customer_id`
   y `prospects.converted_user_id`. Apuntan a un `users.id` que ya no existe.
4. `support_ticket`, `inventory_device` y `audit_logs` quedan con la referencia en `NULL`. En
   `inventory_device` **es lo correcto** (el equipo vuelve a estar libre); en `support_ticket` deja
   tickets sin dueño; en `audit_logs` es deliberado y correcto (la traza no debe borrarse).

**Recomendación.** Un hook `deleting` en el modelo `User` (o mejor, un servicio
`DeleteCustomerService` dentro de la transacción que ya existe) que antes del borrado: (a) recoja
los `file_path` de `customer_documents` y los borre de S3; (b) desaprovisione al cliente en el
router reutilizando los managers que ya existen, registrando el resultado en
`suspension_action_logs` como cualquier otra acción de red; (c) borre o reasigne las instalaciones.
Añadir las claves foráneas faltantes cierra el punto 3 pero **no** el 1 ni el 2 — ésos exigen pasar
por PHP a propósito. Conviene decidir además si el borrado debe ser un archivado (`SoftDeletes`)
en vez de un borrado real: un cliente con facturas pagadas es historia contable, y hoy se va entero.

### 📋 P-17 · La hoja de instalación no captura el puerto NAP ni el modo fibra

Detectado 2026-08-06 al hacer que la conversión de prospecto arrastre los datos técnicos de la
orden (`BITACORA_TECNICA.md` § 20). La hoja (`customer_installations.sheet`) guarda
`sectorial_id`, `router_id`, `plan_id` y `client_ip`, pero **no** el puerto de la caja NAP ni una
marca explícita de fibra. Consecuencias:

1. **El puerto NAP hay que digitarlo a mano en el alta** aunque todo lo demás venga prellenado —
   justo el dato que el técnico tiene delante en la caja y el operador de oficina no.
2. **El modo fibra se deduce**, no se lee: el alta mira si el elemento de red es de tipo `nap` y,
   si lo es, sube por `parent_id` hasta encontrar la OLT. Funciona con el árbol bien armado; una
   caja colgada directamente de un splitter sin OLT arriba deja `olt_id` vacío sin avisar.

**Recomendación.** Agregar `nap_port` (y opcionalmente `olt_id`) a las reglas de
`CustomerInstallationController::sheetValidationRules()` y a la tarjeta *Conexión / Red*, visibles
sólo cuando el elemento elegido es una NAP — el mismo criterio que ya usa `CustomerAdd.vue`. Es
media hora de trabajo; no se hizo en el mismo cambio para no mezclar el arreglo del arrastre de
datos con una ampliación del contrato de la hoja.

### ✅ P-19 · El inventario con custodia deja tres cabos sueltos conocidos — RESUELTO 2026-09-10

Detectado 2026-08-06 al implementar custodia, consumibles y kardex (`BITACORA_TECNICA.md` § 23).
Los tres cabos quedaron cerrados en la rama `fix/kan77-inventario-cabos-sueltos` (KAN-77):

1. **Cambio de `is_serialized`** → `InventoryStockController::rechazarCambioDeConteoConExistencias()`
   devuelve 422 cuando el modelo tiene `devices` o `balances`, con un mensaje que dice cuántas
   existencias estorban. Antes sólo lo impedía la pantalla, y una interfaz no es una restricción.
2. **Saldos huérfanos** → `GET /api/inventory/orphan-balances` los lista y la pantalla de
   Movimientos los muestra con un botón para traspasarlos. Hizo falta además **permitir un origen
   huérfano** en el traspaso: sin eso quedaban visibles pero atrapados, que es la mitad inútil del
   arreglo.
3. **Importación por rango de `id`** → un candado por empresa (`Cache::lock`) serializa las cargas
   del mismo tenant y responde 409 a la segunda. Cierra a la vez el problema del rango de `id` y el
   de la deduplicación de seriales cacheada en memoria, que era el otro motivo por el que dos
   importaciones simultáneas se corrompían. Como pedía la nota original: quien arregló lo uno
   arregló lo otro.

Pruebas: `tests/Feature/Inventory/InventoryStockSerializationChangeTest.php`,
`InventoryOrphanBalancesTest.php`, `InventoryImportConcurrencyTest.php`.

<details>
<summary>Descripción original del hallazgo</summary>

Nada de esto bloquea el uso, pero conviene tenerlo escrito antes de que aparezca como sorpresa:

1. **Cambiar `is_serialized` de un modelo con existencias no está bloqueado en el backend.** El
   formulario lo ofrece siempre. Si alguien pasa a "por cantidad" un modelo que ya tiene 40 filas
   en `inventory_device`, esas 40 filas quedan sin forma de contarse desde los saldos (y al revés,
   un saldo de un modelo que pasa a serializado queda huérfano). Falta una validación en
   `InventoryStockController::rules()` que rechace el cambio cuando existan `devices` o `balances`
   asociados. La UI ya lo advierte en el comentario, pero un comentario no es una restricción.
2. **Los saldos huérfanos no tienen pantalla.** Borrar una sucursal o un usuario deja su fila en
   `inventory_balances` sin custodio visible (decisión consciente: perder existencias en silencio
   sería peor). Hoy sólo se ven consultando la tabla; faltaría listarlos en Movimientos para
   poder traspasarlos.
3. **La importación masiva registra la entrada por rango de `id`.** `InventoryImport::recordEntries()`
   identifica las filas recién insertadas con `id > max(id) previo AND tenant_id = propio`. Es
   correcto frente a importaciones de otros tenants en paralelo, pero **dos importaciones
   simultáneas del mismo tenant** podrían atribuirse filas entre sí. Ese escenario ya estaba roto
   antes por otro motivo (la deduplicación de seriales se cachea en memoria por instancia), así
   que no se agrava nada; se documenta para que quien arregle lo uno arregle lo otro.

</details>

### 📋 P-20 · La allowlist de IPs de las llaves de API es falsificable por cabecera

**Detectado:** 2026-08-07, al implementar la API pública de solo lectura.

`bootstrap/app.php` declara `trustProxies(at: '*')`, que es **necesario** en DigitalOcean App
Platform: sin él Laravel vería siempre la IP del balanceador y no la del cliente. El efecto
secundario es que `$request->ip()` se resuelve a partir de `X-Forwarded-For`, una cabecera que
el emisor de la petición controla. Con todos los proxies confiados, Symfony toma la entrada
más a la izquierda de esa cabecera, que es precisamente la que puede escribir quien llama.

**Consecuencia concreta:** quien tenga una llave filtrada y sepa cuál es una de sus IPs
autorizadas puede saltarse la allowlist enviando `X-Forwarded-For: <ip autorizada>`.

**Lo que esto sí y no significa.** La allowlist sigue valiendo: eleva mucho el listón (hay que
conocer la IP autorizada, no sólo el token) y sirve contra el uso accidental desde el sitio
equivocado. Pero **no es una frontera criptográfica** y no debe presentarse como tal: el
secreto primario es el token. Los controles que no dependen de la IP —caducidad, revocación,
abilities acotadas, rate limit por token y la bitácora— son los que aguantan solos.

**Recomendación.** Sustituir `trustProxies(at: '*')` por la lista real de rangos del
balanceador de DigitalOcean, o por `TrustProxies::HEADER_X_FORWARDED_AWS_ELB` si aplica. No se
hizo aquí porque tocar la confianza de proxies afecta a **toda** la aplicación (sesiones,
`URL::forceScheme`, rate limiting por IP del login) y merece su propio cambio, verificado
contra producción. Mientras tanto está documentado en `ARQUITECTURA.md` § 14 y en el manual
no se promete más de lo que la allowlist da.

### 📋 P-21 · El resto de los managers siguen con la ventana corta para el `ssh-exec` anidado

**Detectado:** 2026-08-13, al arreglar la lectura de interfaces WAN (`BITACORA_TECNICA.md` § 27).

La causa raíz de aquel fallo —15 s de espera para un comando que obliga al CORE a abrir un SSH
**anidado** contra un RouterBOARD por el overlay— no es exclusiva de `InterfaceReader`. Es el
mismo `$this->timeout` por defecto que usan `SuspensionManager`, `QueueManager`,
`PppSecretManager`, `PppProfileManager`, `PcqManager`, `HotspotManager`, `DhcpLeaseManager`,
`IpMacBindingManager` y `CustomerDeprovisionManager` cuando llaman a `executeSsh()` sin segundo
argumento.

**Lo que ya está cubierto:** desde este cambio, una salida truncada por tiempo deja de pasar por
éxito — `executeSsh()` devuelve `success: false` con `timed_out: true`. Ninguno de esos managers
puede volver a dar por aplicado un cambio que nunca se escribió por esta vía.

**Lo que falta:** darles la ventana adecuada. Hoy, contra un router lento, esas operaciones
fallan **correctamente pero de más**: el corte o el alta se reporta fallido cuando habría
funcionado con unos segundos más. No se hizo aquí porque varias de ellas corren en lote
(aprovisionamiento masivo, `billing:auto-cut`) y subir la espera por comando multiplica el
tiempo total del lote — hay que decidir el presupuesto por lote, no solo por comando, y eso
merece su propio cambio medido contra producción.

**Mientras tanto:** `MIKROTIK_CORE_SSH_TIMEOUT` permite subir el valor por defecto de toda la
flota sin tocar código, a costa de alargar los lotes.

### P-13 · El enlace de firma no se envía solo por WhatsApp

**Detectado:** 2026-08-14, al implementar la firma remota (§ 31 de `BITACORA_TECNICA.md`).
**Prioridad:** media · **Estado:** deuda aceptada conscientemente.

Hoy el botón *Enviar por WhatsApp* abre `wa.me` con el mensaje ya escrito y **el operador lo
envía desde su teléfono**. Funciona siempre y no depende de nadie, pero no es automático: no se
puede disparar desde el alta de un cliente ni desde el recordatorio programado, que por eso hoy
sólo llega por correo.

**Por qué no se hizo:** `WhatsAppService` usa la API de Meta, que sólo permite **iniciar**
conversaciones con plantillas aprobadas una a una en Meta Business. Escribir el método era
trivial; lo que no se puede escribir desde el repositorio es la plantilla aprobada, así que el
envío habría fallado en silencio en producción — peor que no ofrecerlo.

**Camino natural:** hacerlo por Converza, que ya tiene la sesión de WhatsApp abierta y ya lee
eventos de ISPWatch por cursor de id para la falla masiva (§ *Falla masiva*). El mismo patrón
—ISPWatch registra el evento, Converza envía— evita depender de plantillas de Meta y cierra de
paso el recordatorio automático por WhatsApp.

### P-14 · Falta el QR del enlace de firma para el técnico en campo

**Detectado:** 2026-08-14 · **Prioridad:** baja · **Estado:** no implementado.

Un QR en pantalla dejaría al técnico pasar el enlace al celular del cliente sin depender de que
al cliente le llegue el WhatsApp ni de que tenga datos. Se dejó fuera porque exige una
dependencia npm nueva (`qrcode`) para un caso que hoy cubren el `wa.me`, el correo y el botón de
copiar — y porque el técnico que está delante del cliente tiene a mano el camino presencial, que
ya funcionaba.


### 📋 P-21 · Un tenant puede pisar un código de catálogo global

Los catálogos extensibles del ticket (`ticket_symptom`, `ticket_cause`, `ticket_solution`)
llevan dos índices parciales que garantizan unicidad **dentro** de cada ámbito: uno para
las filas de plataforma (`tenant_id IS NULL`) y otro por tenant. Ningún índice puede
cruzar los dos ámbitos, así que `(NULL, 'sin_senal')` y `(7, 'sin_senal')` conviven sin
error.

**Consecuencia concreta.** Un integrador que reciba el código `sin_senal` no puede saber
si es el síntoma de plataforma o el propio de ese ISP, y dos tenants podrían estar
reportando cosas distintas bajo el mismo código.

**Por qué no se resolvió ahora.** La R1 no expone administración de catálogos: las únicas
filas que existen las escribió una migración. El agujero sólo se puede explotar cuando
haya una pantalla o un endpoint que permita crear filas por tenant, que es la Fase 3.

**Recomendación.** Validar en aplicación, al dar de alta una fila con `tenant_id`, que el
código no exista ya como global. Y decidir de forma explícita en el contrato qué gana si
llegara a pasar — lo razonable es que el código global tenga prioridad y el propio se
rechace.

### 🟡 P-22 · Del vocabulario del ticket sólo faltan los códigos de subcausa

> **Corregido el 2026-09-09.** Esta entrada decía que los catálogos estaban «vacíos a
> propósito» y que las cinco columnas «no se capturan en ninguna pantalla». **Las dos
> cosas dejaron de ser ciertas el 2026-08-21** y el texto viejo llegó a producir una
> tarjeta de seguimiento equivocada. Lo que sigue es el estado real.

**Ya resuelto.** La migración `2026_08_21_000001_seed_ticket_diagnostic_catalogs.php`
sembró el vocabulario completo, transcrito literal del Anexo A del documento del cliente:
**16 síntomas** (`S01`–`S16`), **7 familias de causa** (`RF`, `FO`, `CL`, `RE`, `NF`…),
**20 acciones** (`AC01`–`AC20`) y **15 resultados** (`R01`–`R15`). La captura funciona en
alta y en edición, con validación por catálogo y por tenant.
`SEGUIMIENTO_MODULO_TICKETS.md` marca **F1-03 como cumplido**.

**Lo único que sigue abierto: los códigos de subcausa** — decisión **D-06**. El Anexo A.2
enumera las subcausas en prosa («Señal baja; interferencia; saturación…») y **no les
asigna código**. Se sembraron sólo las 7 familias, con las subcausas como texto de
referencia en `description`, nunca como valor seleccionable: inventar un `RF01` fabricaría
contrato, y los códigos son inmutables una vez sembrados.

La columna `group_code` ya existe y está libre para eso. Cuando el cliente asigne los
códigos oficiales, cada subcausa entra como fila propia apuntando a su familia.

**Lo que NO resuelve una pantalla de administración.** Un código que el integrador deba
ver es parte del contrato y hay que acordarlo con CNO antes de sembrarlo. Los códigos
propios de un ISP, en cambio, van como filas con su `tenant_id` y no tocan el contrato —
para eso sí hace falta la pantalla, que no existe (**D-13**, ver P-21 y P-24).

> **2026-10-11.** `ticket_manage_catalogs` ya gobierna una pantalla, pero es la de los
> **asuntos frecuentes** (`ticket_subjects`, bitácora § 113), no la de este vocabulario de
> diagnóstico: síntomas, causas y acciones propios de un ISP siguen sin administrarse por
> interfaz.

### ✅ P-23 · `support_ticket` ya no tiene columnas enum (R3, 2026-08-15)

**Resuelto en la rama, pendiente de desplegar.** La R3 eliminó `status`, `priority` y
`category` con sus `CHECK`. El catálogo es la única representación; los tres siguen
saliendo como cadena en la API mediante `$appends`.

Lo que queda es **operativo, no de código**: aplicar la secuencia de tres despliegues del
[`RUNBOOK_DESPLIEGUE_R3_TICKETS.md`](RUNBOOK_DESPLIEGUE_R3_TICKETS.md). Ningún schema de
producción tiene aplicada todavía ninguna de las cuatro releases.

<details>
<summary>Redacción anterior (cuando la R3 estaba pendiente)</summary>

### ✅ P-23 · Falta la R3: `support_ticket` sigue con los enums y las FK a la vez — RESUELTO

> **Corregido el 2026-09-09.** Esta entrada contradecía a la P-23 anterior, que ya daba la
> R3 por hecha el 2026-08-15. La migración
> `2026_08_15_000001_drop_ticket_enum_columns_from_support_ticket.php` existe y elimina las
> columnas enum. **Gana la entrada resuelta**; ésta quedó sin actualizar.


**R2 y R2.5 listas (2026-08-14/15).** La aplicación lee y escribe por clave foránea, y
desde la R2.5 **ya no escribe la columna enum**, que queda congelada en su último valor.
Que ningún lector dependa de ella está probado por `TicketCatalogReadPathTest`, que
corrompe el espejo a propósito y comprueba que nadie lo mira.

**Lo que falta.** R3 — eliminar los enums y sus `CHECK`, con el gate de despliegue y la
secuencia de [`RUNBOOK_DESPLIEGUE_R3_TICKETS.md`](RUNBOOK_DESPLIEGUE_R3_TICKETS.md).

> ⚠️ **La verificación previa NO es comparar el espejo con el catálogo.** Desde la R2.5
> discrepan a propósito. Lo que hay que comprobar es que la clave foránea esté resuelta:
>
> ```sql
> SELECT count(*) FROM support_ticket
> WHERE status_id IS NULL OR priority_id IS NULL OR category_id IS NULL;  -- debe ser 0
> ```

**Riesgo de alargar la convivencia.** La superficie que toca esas columnas está auditada
y hoy es mínima —worker, scheduler, jobs, comandos y observers **no tocan**
`support_ticket`—, pero cada semana entre el despliegue 2 y el 3 es una oportunidad de que
alguien introduzca código nuevo que sí las use.

</details>

### 📋 P-24 · La pantalla de catálogos de la Fase 3 tendrá que vaciar la caché

`App\Support\TicketCatalogs` cachea los catálogos **por petición** (singleton del
contenedor). En producción eso basta y es lo correcto: la edición ocurre en una petición
y la siguiente ya ve el cambio.

**El caso que sí falla.** Editar un catálogo y volver a leerlo *dentro de la misma
petición* devuelve el valor viejo. Hoy no ocurre porque no existe administración de
catálogos —las únicas filas las escribió una migración—, pero la pantalla de la Fase 3
hará exactamente eso.

**Recomendación.** Llamar a `flush()` después de guardar, y subir de paso la fila
correspondiente de `ticket_catalog_version` para que los integradores externos detecten
el cambio.

### 🟡 P-25 · El Mapa de Clientes reencuadra la cámara en cada cambio de capa — punto 1 RESUELTO 2026-10-05 (KAN-78)

> **Punto 1, hecho** (bitácora § 105): alternar una capa redibuja sin mover la cámara. Solo
> reencuadran la carga inicial y los cambios del conjunto de clientes (filtros). **Punto 2,
> pendiente:** al cambiar un filtro, los `bounds` siguen incluyendo cobertura y nodos visibles
> que no están sujetos al filtro. Lo de abajo queda como contexto.

`applyLayers()` (`resources/js/pages/CustomerMap.vue`) termina **siempre** con
`map.fitBounds(bounds)`. Como un `watch` la invoca ante cualquier cambio de
`filteredCustomers` o de `layers`, alternar una capa —Clientes, Cobertura, Nodos, Mapa de
calor— devuelve la cámara al encuadre general y **pierde el acercamiento que el usuario
había hecho a mano**. Encender «Zonas de cobertura» para mirar una antena concreta te saca
de esa antena.

Agrava el problema que los `bounds` unan los círculos de cobertura y los nodos, que no
están sujetos a los filtros: aunque el filtro de nodo deje tres clientes, el encuadre
resultante abarca todas las sectoriales del tenant.

**Por qué no se corrigió con el buscador (§ 35 de la bitácora).** Es anterior a ese cambio
y afecta a flujos que no se tocaron (trazabilidad de fibra, filtros por nodo). El buscador
lo esquivó localmente con dos banderas (`suppressNextFit`, `locateGuardUntil`) en lugar de
cambiar el comportamiento global.

**Recomendación.** Reencuadrar sólo cuando cambie el *conjunto de clientes* (carga inicial y
cambios de filtro), no al alternar capas; y calcular los `bounds` sólo con las capas que el
usuario está mirando. Alternativa mínima: recordar el `zoom`/`center` y restaurarlos cuando
el redibujado no venga de un cambio de filtro.

### 🟡 P-26 · El script de provisión no abre ICMP desde la red de gestión — en el generador desde 2026-10-05 (KAN-56)

> **Código hecho** (bitácora § 102): los dos scripts (L2TP y WireGuard) instalan también
> `protocol=icmp src-address=<red de gestión>`, con el mismo comentario `ISPWatch-CORE-MGMT`,
> así que re-aplicarlos no duplica. **Los routers ya provisionados no la tienen** hasta que
> se les vuelva a aplicar el script. No se programó una pasada por la flota, tal como pedía
> la recomendación: entra con el próximo cambio que ya obligue a re-aplicar.

`VpnService::generateL2tpScript()` y `generateWireguardScript()` instalan
`ISPWatch-CORE-MGMT` como `action=accept protocol=tcp ... dst-port=22,8291,8728`. **Sólo
TCP**: un cliente con *drop* por defecto en el chain `input` queda administrable pero
**mudo al ping**.

Eso deja a `OverlayReachabilityProbe` sin poder concluir nada en esos equipos (estado
`silent`, que por diseño no corta nada) justo en el caso en que más ayudaría: distinguir
"no responde porque filtra ICMP" de "no responde porque no hay nadie". Hoy se resuelve
mirando si además falla el `ssh-exec`, que cuesta 25 s.

**Recomendación.** Añadir una segunda regla `protocol=icmp src-address=<red de gestión>`
al bloque `ISPWatch-CORE-MGMT`. Es tráfico acotado a la red del túnel, no expone nada a
Internet, y convierte el `silent` ambiguo en un veredicto firme. Requiere re-aplicar el
script en la flota, así que conviene hacerlo junto al próximo cambio que ya lo exija.

### 📋 P-27 · `router.firmware_version` sigue admitiendo tres formatos

La columna guarda la versión cruda (`7.23.1 (stable)`), la etiqueta de familia (`v6`/`v7`)
y el id de `script_version` (`2`, `3`). `App\Support\RouterOsVersion` los interpreta a
todos, así que ya no hay bug — pero el campo sigue siendo ambiguo por naturaleza: `"7"`
puede leerse como familia v7 o como id 7, y hoy se resuelve por convención (se busca el id
y, si no existe, se trata como etiqueta).

**Recomendación.** Normalizar en dos columnas: `routeros_family` (`v6`/`v7`, lo que el
operador elige) y `routeros_version` (lo que reporta `/system resource`, idealmente leído
del propio equipo en vez de tecleado). Mientras tanto, **nunca** interpretar el campo a
mano: siempre por `RouterOsVersion`.

### 📋 P-28 · Un router sin día de facturación no factura a nadie, y la auditoría no lo dice

`generateMonthlyInvoices()` salta con `continue` todo router cuyo `billing.create_invoice`
sea `NULL`, y `auditMonthlyBilling()` hace lo mismo antes de contar nada («no es un
no-show, no hay nada que auditar»). El resultado es un router que **no le factura a ninguno
de sus clientes** y sobre el que `billing:verify-monthly` guarda silencio. Se descubrió el
2026-08-18 por un cliente que tenía su factura de instalación cobrada y la del servicio no
(§ 42 de la bitácora).

El alta ya emite la primera factura por su cuenta, así que el cliente nuevo no se pierde
— pero **el mes siguiente sí**, y nada avisa.

**Recomendación.** Que `auditMonthlyBilling()` devuelva una fila con estado `sin_configurar`
para esos routers en vez de omitirlos (informativa, sin marcar fallo el primer mes), y que
la pantalla de Routers marque visualmente al que tiene configuración de facturación
asignada pero sin día. Coste bajo; evita descubrir el hueco cliente por cliente.

### ✅ P-29 · No hay reconciliador que reintente un `UNSUSPEND` fallido — RESUELTO 2026-10-05 (KAN-53)

> **Resuelto** con `billing:reconcile-reconnections` (cada hora), bitácora § 91. Candidato =
> `status = true` cuya **última** fila en `suspension_action_logs` es un `UNSUSPEND` sin éxito;
> reintenta con `BillingService::attemptReconnection()` (preflight, candado por cliente y
> desenlace estampado). Omite routers RADIUS, fichas que se contradicen, backoff, agotados y
> filas `pending` de menos de 15 min (intento en curso). Lo de abajo queda como contexto.

`billing:reconcile-suspensions` sólo va en **un** sentido: barre los clientes con
`status = false` y re-corta en la RB lo que la BD dice cortado. No existe la simétrica —
nada busca clientes activos que sigan en `ISPWATCH_SUSPENDIDOS` para volver a abrirles.

Esto pasó a importar con el arreglo del § 43 de la bitácora. Ahora, cuando un cliente paga y
el router no confirma la reconexión, la BD se corrige igual (`status = true`) porque dejarla
en `false` haría que el reconciliador lo re-cortara. La contrapartida es que el cliente queda
**activo en el panel y bloqueado en el equipo**, y lo único que lo delata es:

- el `suspension_action_logs` en `UNSUSPEND/failed`, visible en **Acciones masivas**, y
- el mensaje rojo que el cajero ve al registrar el pago.

Ambos dependen de que **alguien mire**. Si el operador no lo hace, el cliente se queda sin
servicio habiendo pagado, y nada lo reintenta solo.

**Recomendación.** Un `billing:reconcile-reconnections` espejo del existente: candidatos =
`status = true` con último log `UNSUSPEND` en `failed`/`pending` y `next_retry_at` vencido →
reintentar `unsuspendCustomer()`. Reusa el backoff y `MAX_ATTEMPTS` que ya tiene
`SuspensionActionLog`; el trabajo real es el comando y agendarlo. Prioridad media-alta: es
justamente el caso en que el cliente ya pagó.

### ✅ P-FK-1 · El borrado de un router se protege en la aplicación, no en el esquema — RESUELTO 2026-10-05 (KAN-55)

> **Resuelto** en la bitácora § 106 con la migración `2026_10_05_120000`, solo en PostgreSQL.
> Busca en el catálogo todas las FK de `customer_profile.router_id` hacia `router` (el nombre no
> se supone), las elimina y crea una sola con `ON DELETE RESTRICT`. El camino `force` suelta las
> bajas a mano dentro de la transacción. `suspension_action_logs`, `billing_action_logs` e
> `ip_assignment` se dejan en `SET NULL` a propósito. **No se ha aplicado en producción.** Lo de
> abajo queda como contexto.

Desde el § 44 de la bitácora, `RouterController::destroy()` rechaza con 409 el borrado de un
router con clientes vivos. Pero la FK sigue siendo:

```sql
customer_profile.router_id REFERENCES router(id) ON DELETE SET NULL
```

Es decir: la base de datos **sigue aceptando** dejar huérfanos a los clientes. Cualquier
`DELETE FROM router` por SQL directo —una limpieza manual, un script de mantenimiento, una
consola de Supabase— reproduce el problema entero sin pasar por la validación.

**Recomendación.** Pasar esa FK a `ON DELETE RESTRICT`. El esquema haría estructuralmente
imposible el borrado huérfano y la validación de la aplicación quedaría como lo que debe ser:
un mensaje legible, no la única defensa.

**Lo que hay que resolver antes:** con `RESTRICT`, el camino `force` (borrar un router que
sólo referencian bajas) deja de funcionar — la BD rechazaría también ese caso. Habría que
poner `router_id = NULL` en esas filas dentro de la misma transacción, antes del `DELETE`.
Mientras tanto la protección de aplicación cubre el 100 % del tráfico HTTP, que es por donde
pasa la operación real.

Mismo patrón, sin revisar: `ip_assignment.router_id` y `suspension_action_logs.router_id`
también son `SET NULL`.

### ✅ P-30 · La API partner responde 302 en vez de 401 sin `Accept: application/json` — RESUELTO 2026-09-21

> **Resuelto el 2026-09-21** (KAN-41), junto con P-41. **Sin tocar `redirectGuestsTo`**, que es
> justo lo que hacía temer un 500: un renderizador de `AuthenticationException` en
> `bootstrap/app.php` devuelve 401 JSON cuando la petición es `api/*`, con el sobre
> `{error, message}` en la API partner y `{success, message}` en la del panel. El grupo `web`
> sigue redirigiendo igual que antes. Se añadió además un renderizador para el resto de
> `HttpException` bajo `api/*` (403, 404, 405, 429) que conserva sus cabeceras —`Retry-After`
> y `Allow` son parte de la respuesta—. Ver `BITACORA_TECNICA.md` § 65. El diagnóstico
> original se conserva abajo.

`bootstrap/app.php` declara `redirectGuestsTo('/')`, que aplica a **toda** la aplicación.
Una petición a `/api/v1/partner/*` sin llave válida y sin la cabecera `Accept` no recibe un
401: recibe un **302 hacia `/`**.

Para un integrador esto es de los errores más caros de diagnosticar, porque su cliente HTTP
suele seguir el redirect y terminar parseando el HTML del panel — el mensaje que ve no dice
"credenciales", dice "respuesta inesperada". Está documentado en el contrato y en la § 22.8
de `API_REFERENCE.md`, pero documentar un comportamiento raro no lo hace menos raro.

**Por qué no se cambió aquí.** `redirectGuestsTo` es global; devolver `null` para `api/*`
hace que el handler caiga en `route('login')`, que no existe en este proyecto, y un
`RouteNotFoundException` convertiría un 401 legítimo en un **500**. El arreglo correcto es
un `redirectGuestsTo` con closure que devuelva la ruta sólo fuera de `api/*` **y** un
`shouldRenderJsonWhen` que fuerce JSON en ese prefijo — dos cambios que tocan el
comportamiento de autenticación de toda la app y merecen su propio PR con su propia suite.

### 📋 P-31 · `/customers` devuelve `created_at`/`updated_at` en un formato distinto al resto

`2026-07-03 18:29:20`, sin `T` ni `Z`, mientras el resto de la API usa ISO-8601
(`2026-08-03T22:42:07.000000Z`). La causa: esas columnas se seleccionan sobre
`CustomerProfile`, un modelo que **no** las declara como fecha —`customer_profile` no tiene
timestamps propios, su reloj es `users.updated_at`—, así que Eloquent no las castea.

No se corrigió porque **ya hay quien consume ese contrato**: normalizarlo ahora rompería a
cualquier integrador que esté parseando el formato actual. Queda documentado campo por campo
en el OpenAPI, que es lo único que evita que alguien lo descubra en producción.

**Recomendación.** Si algún día se emite una `v2` de la API partner, unificar ahí. Mientras
tanto, no repetir el patrón: cualquier endpoint nuevo que exponga fechas debe pasarlas por
un cast o formatearlas explícitamente en el presentador.

### ✅ P-32 · La URL pública de producción decía dos cosas distintas (2026-08-19)

El ejemplo de la § 22 de `API_REFERENCE.md` decía `app.ispwatch.co`. **Es falso**: el host
real es `https://ispwatch-crm.app` (confirmado el 2026-08-19, y es lo que dicen
`.env.production` y el resto del documento). Llevaba tiempo equivocado y nadie lo notó,
porque ninguna prueba mira eso — y es el primer dato que copia un integrador.

Corregido en el ejemplo y fijado como `servers` del contrato OpenAPI.

Lo que **sigue sin cubrirse**: `PartnerOpenApiContractTest` impide que se cuele un
`localhost` y exige HTTPS, pero no puede saber cuál es el host correcto. Si el dominio
cambia, el contrato quedará mintiendo igual que mintió el ejemplo. La red de seguridad real
sería derivarlo de `config('app.url')` al servir `/openapi.yaml`; no se hizo porque
reescribir el YAML al vuelo obliga a parsearlo, y el proyecto no trae `symfony/yaml`.


### ✅ P-33 · «Estado del Sistema: Operativo» no comprueba nada — RESUELTO 2026-10-05 (KAN-68)

> **Resuelto** en la bitácora § 100: el recuadro lee `GET /api/system/status`, que es el latido
> de `system:heartbeat` con el mismo umbral que `/health`, y se pinta verde, ámbar o gris. El
> umbral es el de `/health` (5 min) y no las 2 h que sugería la recomendación, para que el
> recuadro y el centinela externo no se contradigan. Lo de abajo queda como contexto.

En **Configuración → Sistema**, junto a la versión, hay un punto verde que dice «Operativo».
Es texto fijo en la plantilla: diría lo mismo con el planificador caído, la cola parada y la
VPN al CORE muerta.

Se dejó así al versionar el producto (§ 46 de la bitácora) porque un estado honesto no es
cosmética: hay que decidir **qué** se comprueba. Y lo que de verdad haría falta comprobar ya
tuvo su propio incidente — que el planificador esté corriendo. El cron de producción estuvo
sin ejecutarse y el síntoma fue cero facturas ese mes, con el failover callado porque él sólo
ve fallos por cliente.

**Recomendación.** Que el tile refleje una señal real y barata: la marca de tiempo de la
última ejecución del planificador (un `cache()->put('scheduler.heartbeat', now())` en un
comando que ya corra cada hora) contra un umbral. Verde si latió hace menos de dos horas,
ámbar si no. Es media hora de trabajo y convierte un adorno en la única alerta pasiva que
tendría el ISP de que su facturación dejó de correr.

Mientras tanto es preferible **quitar el tile** a dejarlo mintiendo: un indicador que siempre
dice que todo está bien entrena a la gente a no mirarlo.

### 📋 P-34 · El tag de git es el único eslabón del versionado que nada verifica

`VersionConsistencyTest` ata `config/version.php`, `CHANGELOG.md` y lo que responde la API.
El **tag** no: vive fuera del repo de trabajo, así que nadie impide publicar 1.1.0, moverlo
todo, y olvidarse de `git tag`. El síntoma sería silencioso y del peor tipo — creer que
`v1.0.0` es lo último publicado cuando hay tres versiones encima.

**Recomendación.** Un job de CI que, al fusionar en `main`, compare `config('version.number')`
con `git describe --tags --abbrev=0` y falle si el tag correspondiente no existe. Alternativa
más simple: que el propio pipeline de despliegue cree el tag leyendo la config, con lo que
deja de haber un paso manual que olvidar.

### 🟠 P-35 · El tenant operador de las llaves de API no existe: ese camino lleva meses muerto

> **2026-10-05 (KAN-38), parcial.** El punto 2 está hecho (bitácora § 96): el superadmin ve en
> Configuración un aviso cuando el tenant operador no existe o no está configurado
> (`App\Support\ApiKeyOperator`, `data.api_key_operator_issue`). **El punto 1 sigue pendiente**:
> definir `API_KEYS_OPERATOR_TENANT_ID` en producción y redesplegar es un cambio de
> configuración de producción que requiere aprobación. `API_KEYS_SELF_SERVICE_NOTIFY_EMAIL`
> también sigue sin definir.
>
> **Deriva de esquema encontrada de paso:** `users.is_superadmin` existe en producción
> (BASE_DATOS.md) pero **ninguna migración la crea**. En una base nueva, o en las pruebas, no
> existe, y `$user->is_superadmin` es `null`. ✅ **Resuelto el 2026-12-10** (KAN-129):
> migración idempotente `2026_12_11_000001` y cast `boolean` en `User`.

`config/api_keys.php` toma `operator_tenant_id` de `API_KEYS_OPERATOR_TENANT_ID`, **por
defecto `1`**. En producción esa variable no está definida y **el tenant 1 no existe** (los
que hay son 16, 17, 19 y 22). Consecuencia: el camino centralizado de emisión de llaves
—`ApiClientController`, rutas `/api/api-clients/*`, el único que puede emitir para
cualquier tenant y sin tope de vigencia— **es inalcanzable para todo el mundo**.

Detectado el 2026-08-19 al ir a emitir la llave read-only de CNO sobre el tenant 19.

Lo que lo hace difícil de ver: **no falla, desaparece**. `Settings.vue` calcula
`isApiKeyOperator` comparando el tenant de la sesión con el configurado; como nunca
coincide, la pestaña simplemente no se dibuja y en su lugar aparece la de auto-servicio.
Nadie ve un error. La funcionalidad existe, está probada, y no hay forma de llegar a ella.

El auto-servicio sí funciona, así que la emisión no está bloqueada — pero con sus topes:
**vencimiento obligatorio de 90 días** y sin `read:billing`. Para una integración de
partner que no se quiere renovar cada trimestre, eso importa.

**Recomendación.** Definir `API_KEYS_OPERATOR_TENANT_ID` con un tenant real (el 17,
«ISPWATCH PRUEBAS», es el que tiene al único usuario `is_superadmin`) y redesplegar. Y en
el código, que la ausencia del tenant operador **se note**: hoy un id inexistente y un id
válido producen exactamente el mismo comportamiento visual. Un aviso al arrancar, o que la
pestaña se muestre deshabilitada explicando por qué, evita que la próxima función
configurable se pierda del mismo modo.

Relacionado: `API_KEYS_SELF_SERVICE_NOTIFY_EMAIL` sigue sin definir (§ 37.5 de la
bitácora), así que hoy **nadie se entera** cuando un ISP emite una llave: sólo queda la
línea en el log de la aplicación.

### 📋 P-36 · Las clases de formulario se copian en cada componente, y `@tailwindcss/forms` está instalado sin usar

`.input` y `.label` están definidas siete veces —`Settings.vue`, `CustomerAdd`,
`CustomerEdit`, `RouterAdd`, `RouterEdit`, `InventoryForm`, `DocumentTemplatesSection`— y
cada copia vive en un `<style scoped>`, así que **no alcanza a ningún componente hijo**.
`ApiKeysSection.vue` y `TenantApiKeysSection.vue` usaban esas clases sin declararlas y sus
campos salían con el estilo nativo del navegador: cajas blancas sobre tarjeta oscura
(§ 47 de la bitácora). Se arreglaron declarándolas también ahí — o sea, con una copia más.

El fallo no da ninguna señal: compila, no hay warning, y en modo claro pasa por un campo
feo en vez de por un error. Cualquier sección nueva que salga de un archivo grande hacia su
propio componente lo repite.

Encima, `@tailwindcss/forms` está en `package.json` pero **no está en los `plugins` de
`tailwind.config.js`**, así que hoy no hace nada: se paga la dependencia sin recibir el
único mecanismo que evitaría el problema de raíz.

**Recomendación.** Mover `.label`/`.input` (y las variantes de botón que ya se repiten:
`btn-primary`, `btn-ghost`, `chip`) a un `@layer components` de `resources/css/app.css` y
borrar las copias `scoped`. Activar `@tailwindcss/forms` es la otra mitad, pero **no es
gratis**: normaliza todos los controles nativos de la aplicación de golpe, así que exige
revisar pantalla por pantalla y va en su propio PR, no colado en otro.

### ✅ P-37 · El 403 de allowlist no dice qué IP llegó, y el remedio documentado no funciona — RESUELTO 2026-10-05 (KAN-39)

> **Resuelto** en la bitácora § 95: el 403 `ip_not_allowed` trae `your_ip`, el OpenAPI pasó a
> 1.2.0 con el campo documentado, y los manuales ya no mandan a `/ping` en ese caso. **La
> decisión aparte, si la allowlist debería poder editarse con auditoría, sigue sin tomarse**: es
> de producto. Lo de abajo queda como contexto.

Cuando una llave se usa desde una IP no autorizada, la respuesta es:

```json
{ "error": "ip_not_allowed", "message": "La IP de origen no está autorizada para esta llave." }
```

No dice **cuál** IP llegó. Y el remedio que documentábamos —«consulta `/ping`, que te
devuelve la IP con la que te ve el servidor»— **no sirve en este caso**: la comprobación de
allowlist vive en el middleware, antes del controlador, así que con la IP mal nunca se llega
a `ping`. El único endpoint pensado para diagnosticar esto es inalcanzable exactamente
cuando hace falta.

Hoy el dato existe, pero sólo del lado del ISP: la bitácora de peticiones registra la IP y el
motivo del rechazo también en las denegadas. O sea que resolverlo exige que el integrador
llame por teléfono al ISP, que el ISP entre al panel y le lea la IP. Y como **la allowlist de
una llave emitida no se puede editar**, el desenlace es revocar y emitir otra.

**Recomendación.** Incluir la IP observada en el propio 403:

```json
{ "error": "ip_not_allowed", "message": "…", "your_ip": "38.19.43.120" }
```

No es una fuga: quien llama ya conoce su propia IP de salida —es suya—, y el resto de la
respuesta no revela nada del ISP. Convierte una llamada de soporte en un arreglo de treinta
segundos. Es un cambio de tres líneas en `EnsureApiKeyRequest`; se deja anotado y no aplicado
porque toca la respuesta de un endpoint público, y eso merece entrar como cambio de contrato
—con su nota en el OpenAPI— y no colado dentro de otro trabajo.

**Aparte, evaluar si la allowlist debería ser editable.** Hoy no lo es, y hay un argumento
sólido a favor: cambiarla altera desde dónde vale una llave viva, que es justo lo que un
atacante con acceso al panel querría hacer. Pero el coste es que el error más común y más
inocente —tecleé mal mi IP— sólo se arregla emitiendo una llave nueva y coordinando el
cambio con el integrador. Una edición **auditada** de la allowlist, sin tocar permisos ni
vigencia, probablemente sea el equilibrio correcto.

### 🔴 P-38 · El origen de DigitalOcean acepta tráfico sin pasar por Cloudflare

`RequestMacrosServiceProvider::realIp()` (2026-08-21) corrige que la aplicación vea la IP
del borde de Cloudflare en vez de la del visitante real, para todo control basado en IP:
allowlist de la API partner, límites de login/registro/firma de contrato, auditoría. Pero
confía en la cabecera `CF-Connecting-IP` **sin verificar que la petición realmente pasó por
Cloudflare** — no valida que el conector inmediato esté en los rangos publicados de
Cloudflare.

**Consecuencia:** quien alcance el origen de DigitalOcean directamente —sin pasar por
`ispwatch-crm.app`— puede mandar su propia `CF-Connecting-IP` y suplantar cualquier
dirección, incluida una que sí esté en un allowlist. Rompería exactamente el control que
`realIp()` acaba de arreglar, por otra puerta.

No se cerró en el mismo cambio porque es una decisión de **infraestructura**, no de código
de aplicación: exige o bien firewallear el origen de DO para que sólo acepte los rangos de
Cloudflare (opción recomendada — es el patrón estándar de Cloudflare+DO, y no depende de
mantener una lista de rangos dentro del código), o bien activar Cloudflare *Authenticated
Origin Pulls* (el origen exige un certificado que sólo Cloudflare presenta).

**Mientras tanto**, `realIp()` sigue siendo estrictamente mejor que el estado anterior: hoy
el allowlist falla contra tráfico real de Cloudflare al 100 % de las veces (así se descubrió
esto — cero peticiones registradas antes del incidente, primera llamada real rechazada). El
riesgo que queda es "alguien descubre y alcanza el origen sin pasar por Cloudflare", no
"nadie puede usar la API en absoluto".

**Recomendación inmediata:** confirmar si el dominio `.ondigitalocean.app` del despliegue es
públicamente alcanzable hoy. Si lo es, cerrarlo es la prioridad — no requiere tocar código,
sólo configuración de la app en DigitalOcean.


### ✅ P-39 · Nada impide que un `php artisan migrate` local escriba en producción — RESUELTO 2026-09-21

> **Resuelto el 2026-09-21** (KAN-95). Dos salvaguardas: `config/database.php` ya no trae
> `public` como valor por defecto de `DB_SCHEMA` —fuera de producción, sin esa variable la
> aplicación no arranca y lo dice—, y `App\Support\ProductionDatabaseGuard` frena cualquier
> comando de consola cuya conexión **ya resuelta** apunte al esquema `public` de Supabase
> mientras `APP_ENV` no sea `production`: con terminal pide teclear el nombre del esquema,
> sin terminal se detiene. La escotilla es `ISPWATCH_ALLOW_PRODUCTION_DB=true`.
>
> Pasan sin preguntar el diagnóstico (`migrate:status`, `db:show`), el andamiaje (`make:`,
> `config:`, `route:`, `view:`, `optimize`) y `test`. Ver `BITACORA_TECNICA.md` § 65.

La suite de pruebas tiene una salvaguarda seria: `tests/TestCase.php` inspecciona la
conexión **ya resuelta** y aborta si no es SQLite en memoria o un PostgreSQL desechable.
Se escribió precisamente porque «un `DB_URL` perdido puede reescribir driver y host de una
conexión llamada "sqlite" sin que el nombre cambie».

**Esa salvaguarda sólo cubre las pruebas.** `php artisan migrate`, `db:seed`, `tinker` y
cualquier otro comando de consola no pasan por ella. Y el `.env` de desarrollo apunta a
Supabase con `DB_SCHEMA` sin definir, que `config/database.php` resuelve por defecto a
`public` — el esquema de **producción**.

El 2026-08-21 esto dejó de ser hipotético: una migración sin revisar se aplicó al esquema
`public` mientras se intentaba validarla contra una base desechable local. Las variables
exportadas en la terminal no surtieron efecto porque `DB_URL` tiene precedencia sobre
`DB_HOST`/`DB_DATABASE`. Se revirtió el mismo día sin pérdida de datos —la migración era
puramente aditiva y ningún ticket referenciaba las filas nuevas—, pero el margen fue el
que fue: `ON DELETE RESTRICT` habría hecho la reversión imposible en cuanto un solo ticket
usara uno de esos códigos. Detalle completo en `BITACORA_TECNICA.md` §51.

**Qué se hizo:** comentar `DB_URL` en el `.env` local y dejar escrito el aviso de que
`DB_HOST` sigue apuntando a Supabase.

**Qué falta**, por orden de valor:

1. **Una salvaguarda para los comandos de consola.** Un `AppServiceProvider::boot()` o un
   hook en `Command::class` que, fuera de producción, exija confirmación explícita cuando
   la conexión resuelta apunte a un host de Supabase. La comprobación tiene que hacerse
   sobre `config('database.connections.pgsql')` —la configuración resuelta—, nunca sobre
   `env()`, que es justo lo que engañó aquí.
2. **`DB_SCHEMA=ispwatch_dev` explícito en el `.env` de desarrollo.** Cambia qué datos ve
   la aplicación en local, así que requiere acuerdo previo; hoy el desarrollo trabaja
   contra producción por omisión.
3. **Que `config/database.php` no acepte `public` por defecto.** Un valor por defecto que
   apunta a producción es una trampa: es preferible fallar sin `DB_SCHEMA` que acertar en
   silencio contra el esquema equivocado.

**Aclaración (2026-08-21):** el factor decisivo fue **`DB_SCHEMA`**, no `DB_URL`. Supabase
aloja `ispwatch_dev` y `public` en la misma base; lo único que separa desarrollo de
producción es esa clave, y `config/database.php` la resuelve como `env('DB_SCHEMA',
'public')`. Con la línea comentada, el destino por defecto era producción. Ya está
descomentada como `ispwatch_dev`. `DB_URL` **no** puede anular `DB_SCHEMA` —
`ConfigurationUrlParser` sólo alimenta driver, host, puerto, base, usuario y contraseña—,
así que el punto 3 de la lista de arriba es el que de verdad queda pendiente.

**Nota aparte, ya resuelta:** los dos esquemas estuvieron desalineados —`public` con 173
migraciones e `ispwatch_dev` con 172, faltando
`2026_08_19_110000_seed_help_center_api_testing_article` en desarrollo—. El `migrate` sobre
`ispwatch_dev` del 2026-08-21 cerró la brecha.


### ✅ P-40 · `SectorialPhoto` sigue sirviendo archivos por una URL pública sobre un disco efímero — RESUELTO 2026-10-05 (KAN-96)

> **Resuelto** en la bitácora § 93. La subida va a `s3`, `url` apunta a
> `GET /api/sectorials/{sectorial}/photos/{photo}` (autenticado, con comprobación de tenant y
> lista blanca en línea) y queda el respaldo al disco `public` para las filas antiguas. Las
> fotos subidas antes **no se recuperan**: se fueron con el contenedor, y el endpoint responde
> 404 con mensaje. Lo de abajo queda como contexto.

El endurecimiento posterior al PR #2 (2026-08-23) retiró este patrón de los adjuntos de
tickets, pero `SectorialPhoto` lo conserva intacto:

```php
// app/Models/SectorialPhoto.php:42
return asset('storage/' . ltrim($this->file_path, '/'));
```

Está roto por las mismas dos razones, ya comprobadas en producción con `sp1.jpg`:

1. **La ruta no existe.** El `run_command` del despliegue no ejecuta `php artisan
   storage:link`, así que `public/storage` no está y la URL devuelve 404.
2. **El archivo tampoco.** El sistema de archivos de App Platform es efímero y por
   instancia: lo subido desaparece en el siguiente despliegue.

Y expone un tercer problema que en tickets sí se cerró: esa URL es **pública y sin sesión**.
Las rutas son adivinables, así que las fotos de infraestructura de un ISP son legibles por
cualquiera que acierte la ruta.

**Qué hacer**, siguiendo lo ya implementado en `SupportTicketAttachmentController`:

1. Subir al disco `s3` en vez de `public`.
2. Servir por endpoint autenticado que verifique el tenant del sectorial.
3. Lista blanca de tipos servibles en línea; el resto, descarga.
4. Mantener un respaldo a `public` mientras queden filas antiguas que aún existan en
   desarrollo.

No se corrigió junto con los tickets para no ampliar el alcance de un PR de corrección, pero
es el mismo fallo y conviene cerrarlo antes de que alguien lo reporte desde producción.

**Nota relacionada:** mientras el despliegue no ejecute `storage:link`, **cualquier** uso
del disco `public` seguirá fallando en silencio. Conviene decidir si se añade al
`run_command` o si se prohíbe ese disco por convención.

**Sigue abierto tras KAN-96 (2026-10-05):** el único uso de escritura que queda en el disco
`public` son los **logos de tenant**: `TenantController` guarda en `tenant_logos/{id}` con
`asset()`, y tiene exactamente el mismo fallo de disco efímero. No entró en KAN-96 para no
ampliar el alcance. Necesita su propia tarjeta, y la decisión `storage:link` frente a prohibir
`public` sigue pendiente: es un cambio de despliegue que requiere aprobación.

### ✅ P-41 · El catch-all del SPA responde 200 con HTML a rutas de API inexistentes — RESUELTO 2026-09-21

> **Resuelto el 2026-09-21** (KAN-97). El catch-all excluye ahora `api`, igual que ya excluía
> `health`, y `routes/api.php` cierra con su propio fallback. Distingue dos cosas que no son
> lo mismo: si la URL no existe, **404**; si existe bajo otro verbo, **405** con `Allow`. Lo
> segundo importa porque la API pública es de solo lectura y ese 405 es como lo comunica —
> registrar el fallback con el helper `Route::fallback()` (sólo GET) lo convertía en 404, y lo
> cazó `ApiKeySecurityTest`. Ver `BITACORA_TECNICA.md` § 65.

`routes/web.php` cierra con un catch-all que sirve el SPA:

```php
Route::get('/{any}', ...)->where('any', '(?!health$|health/).*');
```

Excluye `/health` —se añadió cuando el chequeo de salud devolvía 200 sirviendo el HTML del
SPA, incidente §48— pero **no excluye `/api`**. Cualquier ruta de API no registrada cae ahí y
devuelve el HTML del panel con código **200**.

Para el integrador esto es un problema concreto: pedir una ruta mal escrita o de una versión
que no existe no da un 404 en JSON, da HTML y un 200. Un cliente que compruebe el código de
estado concluye que la llamada funcionó.

Se descubrió el 2026-08-25 escribiendo un test del PR #3 que esperaba 404 en una ruta de
socios inexistente.

**Qué hacer:** extender la exclusión del catch-all a `api/` y dejar que el manejador de
excepciones devuelva el 404 JSON que ya produce para el resto de rutas de API. Es un cambio
de una línea, pero afecta a **toda** la API y merece su propio PR con pruebas de que ninguna
ruta legítima queda fuera — la expresión regular actual ya demostró ser delicada.

No se corrigió en el PR #3 por no ampliar el alcance de una entrega funcional.

### ✅ P-42 · Borrar un cliente destruía las notas y los adjuntos de todos sus tickets — *resuelto 2026-08-29*

Descubierto el 2026-08-27 auditando los caminos de borrado para el PR A.

`support_ticket_message.user_id` y `support_ticket_attachment.user_id` se declararon en 2025 con
**`ON DELETE CASCADE` sobre `users`**:

```php
// 2025_01_07_000002 y 2025_01_07_000003
$table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
```

Y `CustomerDeletionService` termina con `$user->delete()`.

**Consecuencia:** dar de baja a un cliente **borra físicamente todas las notas de bitácora y
todos los adjuntos** de sus tickets, en cascada y sin aviso. El ticket sobrevive —su `user_id`
es `SET NULL`— pero queda vaciado por dentro: un expediente sin evidencia ni bitácora.

El historial del PR #3 **sí** sobrevive (`actor_user_id` es `SET NULL`), así que quedaría la
traza de que hubo notas y adjuntos, apuntando a filas que ya no existen.

**Resuelto** en el PR de H-6 (2026-08-29): ambas claves foráneas pasan a `ON DELETE SET NULL`,
las columnas a nullable, y se añade `author_name` con el nombre visible congelado al escribir
para que la bitácora siga siendo legible. Ver `BITACORA_TECNICA.md` §55.

**Qué hacer:**

1. Cambiar ambas claves foráneas a `ON DELETE SET NULL`, como ya está `support_ticket.user_id`.
   Una nota cuyo autor se dio de baja sigue siendo una nota; perder el autor es aceptable,
   perder la nota no.
2. Comprobar que `SupportTicketMessage` y `SupportTicketAttachment` toleran `user_id` nulo en
   la interfaz (hoy se pinta el nombre del autor sin más).
3. Decidir con el cliente si dar de baja a un cliente debe conservar sus tickets. El
   requerimiento pide expedientes que no se alteran, lo que sugiere que sí.

Relacionado: **D-05** (retención de adjuntos) sigue sin definirse, y afecta a la misma
pregunta de fondo — cuánto tiempo se conserva la evidencia.

### ✅ P-43 · Borrar un cliente destruía su histórico de facturación — RESUELTA

Detectado el 2026-08-29 al inventariar las once claves foráneas en cascada hacia `users`
durante el correctivo de H-6.

`invoices.customer_id`, `payments.customer_id` e `invoice_carryovers.customer_id` están en
**`ON DELETE CASCADE`**, y `CustomerDeletionService` termina con `$user->delete()`.

**Consecuencia:** dar de baja a un cliente **borra sus facturas y sus pagos**, incluidos los
cargos generados desde un ticket (`invoices.ticket_id`). El ticket sobrevive con su expediente
completo desde H-6, pero el cargo que lo justificaba desaparece.

Es el reverso de lo que cerró el PR A: allí se impidió que borrar un ticket dejara la factura
huérfana; aquí la factura no queda huérfana, **deja de existir**.

**Por qué no se corrigió con H-6.** Aquél cubría el expediente del ticket. Éste es contabilidad:
afecta a cierres contables, a informes de ingresos y probablemente a obligaciones de
conservación fiscal. Cambiar esas cascadas sin entender el ciclo contable sería temerario.

**Contención aplicada el 2026-08-31** (no resuelve la deuda):

- Permiso propio `delete_customers`, sólo para roles con `code = 'admin'`. Antes bastaba
  `edit_internet_service`, que tenían **20 roles** incluido `Tecnico`.
- Motivo obligatorio validado en el servidor (10–500 caracteres) y confirmación explícita.
- Evento `customer_deleted` en `audit_logs` **antes** de destruir, con actor, tenant, motivo,
  id de correlación y **conteo de lo que se va a perder**. Si la auditoría no se puede
  escribir, se aborta.
- Enlaces de firma desvinculados y revocados en vez de quedar huérfanos.

Sigue pendiente lo de fondo: las claves foráneas no cambiaron.

**✅ RESUELTA el 2026-09-09.**

1. **La decisión de negocio se tomó: se conserva**, con nombre y documento. En Colombia los
   papeles de comercio se conservan diez años (Código de Comercio, arts. 28 y 60) y un cierre
   contable no puede depender de que nadie haya dado de baja a un abonado.
2. Las claves foráneas pasaron a `SET NULL`. **Cinco, no tres**: al inventariarlas aparecieron
   `customer_credits` (saldo a favor — dinero que el cliente entregó) y
   `customer_additional_services` (lo que justifica los cargos) con la misma cascada y la misma
   naturaleza contable. Arreglar tres y dejar dos habría dado por cerrada una deuda que seguiría
   perdiendo dinero por otro lado.
3. `invoices` y `payments` ganaron `customer_name` y `customer_document`, congelados **al
   emitir** por el trait `FreezesCustomerSnapshot` — no al borrar, porque un documento contable
   dice a quién se le facturó *entonces*. El snapshot va sólo en esas dos: las demás tablas
   cuelgan de una factura o un pago, y repetir el dato personal en cinco sitios no habría dado
   ni un informe nuevo.
4. Los informes sí toleran el nulo, con dos arreglos: las exportaciones y el panel caen a
   `customerDisplayName()`, y `send-reminder` devolvía **500** en vez de su 404 porque leía el
   perfil antes de comprobar el nulo — un fallo latente que este cambio volvía alcanzable.

**Lo que se acepta a conciencia:** el filtro por cliente de los listados no encuentra las
facturas de un cliente dado de baja (busca sobre el cliente vivo). Se llega a ellas por
período, número o rango de fechas. Darles filtro propio exigiría buscar sobre el snapshot, y
no hay caso de uso que hoy lo pida.

Relacionado con **D-05** (retención) y con la pregunta de fondo: cuánto tiempo se conserva qué.

### ✅ P-44 · El serial de un equipo se compara distinto según por dónde entre — RESUELTO 2026-09-21 (KAN-100)

> **Resuelto el 2026-09-21.** Tres capas: `App\Support\InventoryIdentifier` como única
> definición de «el mismo serial» (se guarda tal como se escribió, se compara en minúsculas y
> sin espacios), la validación del formulario comparando con `LOWER(columna)` por tenant, y
> los índices únicos funcionales y parciales `inventory_device_tenant_serial_ci_unique` /
> `..._mac_ci_unique`. La importación usa ya el mismo helper, así que no quedan dos
> definiciones.
>
> **La migración aborta si encuentra duplicados**, a propósito: son equipos reales y decidir
> cuál fila se queda con el valor es una decisión de inventario. Para verlos antes:
> `php artisan inventory:duplicate-identifiers` (cuenta con `COUNT(*)` real).
>
> **Conteo hecho el 2026-09-21 contra producción: cero duplicados** de serial y de MAC sobre
> 130 equipos. La migración está aplicada en los dos esquemas —`public` (lote 104) e
> `ispwatch_dev`— y los cuatro índices existen. Ver `BITACORA_TECNICA.md` § 65.

**Detectado:** 2026-09-10, arreglando el binding roto de `/api/inventory/{id}`
(§ 58 de `BITACORA_TECNICA.md`). **Prioridad:** media · **Estado:** deuda aceptada.

`serial` y `mac` son únicos por tenant, pero los dos caminos de alta no entienden lo mismo por
«repetido»:

| Camino | Comparación | `SN-001` vs `sn-001` |
|---|---|---|
| Formulario (`InventoryDeviceController`) | `unique`, que en PostgreSQL usa `=` — **sensible a mayúsculas** | Los deja convivir |
| Carga masiva (`InventoryImport`) | `mb_strtolower(trim(...))` | Rechaza el segundo |

**Consecuencia concreta.** Un inventario cargado uno por uno puede terminar con el mismo
equipo dos veces escrito distinto, y esas dos filas después bloquean una carga masiva que
sí las ve como duplicadas. Nadie recibe un aviso: la primera vez parece que funcionó.

**Por qué no se resolvió ahora.** Unificar hacia la comparación insensible implica decidir qué
hacer con los duplicados que ya existan en producción —hay que mirarlos antes, no
normalizarlos a ciegas— y añadir un índice único funcional (`lower(serial)`) por tenant, que es
una migración con posible fallo al aplicarse. Se dejó fuera del arreglo del 422 a propósito:
son dos problemas distintos y mezclarlos habría retrasado el que tenía al cliente parado.

**Qué hacer:**

1. Contar los duplicados reales por tenant con `lower(serial)` / `lower(mac)` — `COUNT(*)`, no
   estimaciones.
2. Decidir con el negocio si `SN-001` y `sn-001` son el mismo equipo (casi seguro que sí).
3. Normalizar al guardar en los dos caminos y añadir el índice único funcional por tenant.

### 🟠 P-45 · `view_inventory` es el único permiso del módulo: ver, crear, editar y **borrar** son el mismo — KAN-99

**Detectado:** 2026-09-10, al arreglar el binding de `/api/inventory/{id}`
(§ 59 de `BITACORA_TECNICA.md`). **Prioridad:** alta · **Estado:** **resuelto a medias el
2026-09-11** — el borrado ya tiene permiso propio (§ 63 de la bitácora); la separación de
lectura y escritura sigue abierta (punto 4 de la lista de abajo).

`app/Constants/Permissions.php` declara **un solo** permiso de inventario, `VIEW_INVENTORY`, y
con él se protegen todas las escrituras del módulo: alta y edición de equipos, entregas y
traspasos, bajas y el `DELETE`. El nombre dice «view»; lo que concede es todo.

**Por qué importa ahora y no antes.** Hasta este arreglo el `DELETE` **no borraba nada** — el
binding roto le entregaba un modelo vacío — y encima no había botón que lo llamara. Era un
endpoint muerto. Con el binding arreglado y el botón *Borrar* en la tarjeta del equipo, lo que
era inalcanzable pasa a estar a un clic de cualquiera que pueda **ver** el inventario.

El precedente está resuelto al lado: borrar un cliente exige `delete_customers`, concedido sólo
a roles con `code = 'admin'` (§ 56 de la bitácora), justamente porque `edit_internet_service`
—que tenían veinte roles, incluido *Técnico*— alcanzaba para destruir un expediente entero.
Aquí falta el mismo corte.

**Qué mitiga el riesgo hoy, y qué no.** Un equipo instalado en casa de un cliente ya no se puede
borrar (se rechaza con 422). Eso protege el expediente de la instalación, **no** el inventario:
un equipo en bodega, o asignado a un técnico, se borra sin más. El kardex conserva el serial en
`inventory_movements.device_serial`, así que queda rastro de que existió, pero la ficha se va.

**Qué hacer:**

1. ✅ **Hecho (2026-09-11).** `DELETE_INVENTORY` en el catálogo, aplicado sólo a los `destroy`,
   con el resto en `view_inventory` (entregas y bajas intactas).
2. ✅ **Hecho.** Migración `2026_09_11_000003_grant_delete_inventory_to_admin_roles`, que lo
   concede a los roles con `code = 'admin'` y no por arrastre desde `view_inventory`.
3. ✅ **Hecho, y en las cuatro pantallas.** El alcance era mayor de lo escrito aquí: los `destroy`
   de stock, proveedores y sucursales colgaban del mismo permiso, así que se gatearon los **ocho**
   botones —tabla y tarjeta móvil de `Inventory.vue`, `StockList.vue`, `ProviderList.vue` y
   `BranchList.vue`—, no sólo el de equipos.
4. ⬜ **Pendiente.** Decidir si `view_inventory` debería partirse también en lectura y escritura:
   hoy quien consulta la bodega puede crear, editar y mover existencias. Es lo que mantiene esta
   entrada abierta.

### ✅ P-46 · Tras un despliegue, el navegador sigue mostrando la aplicación vieja — RESUELTO 2026-09-21

**Detectado:** 2026-09-10, cerrando el incidente del § 60. **Prioridad:** media.

Los chunks de Vite llevan hash de contenido y **nunca** se sirven rancios. El HTML que los
referencia, no: tiene una URL estable, y un navegador que lo tenga cacheado sigue pidiendo los
nombres de chunk viejos —sigue ejecutando la aplicación anterior— aunque el servidor ya sirva
la nueva. Ese día, con el arreglo desplegado y verificado desde fuera, el cliente seguía viendo
el formulario roto hasta que limpió la caché a mano.

> **Resuelto el 2026-09-21** (KAN-101), con las dos mitades:
>
> 1. `Cache-Control: no-store` en toda respuesta HTML (`SecurityHeaders`). La caché agresiva de
>    `/build/assets` queda intacta: esos archivos no pasan por PHP.
> 2. Aviso de «hay una versión nueva, recarga», que **no** recarga solo —hacerlo por sorpresa a
>    alguien a medio llenar un alta le borra el trabajo—.
>
> Lo que se compara NO es el número de versión: `version` sólo se mueve al publicar y la mayoría
> de los despliegues corrigen algo sin tocarlo. `GET /api/system/version` publica ahora `build`,
> la huella del manifiesto de Vite, que cambia siempre que cambia un chunk.

### ✅ P-44 · Los cargos del ticket siguen sin permiso propio — RESUELTO 2026-11-26

> **Resolución (§ 137 de la bitácora).** Se creó `ticket_charge` («Tickets · generar cobros de
> la visita») y las tres rutas de cobro lo exigen. La pregunta de negocio se respondió así: es
> una capacidad **de soporte, configurable por ISP en Roles**, separada de `ticket_edit` (que
> tiene el técnico) y de `view_billing` (que se la quitaría a Staff). El backfill
> `2026_11_26_000001` se la dio exactamente a quien cobraba: los roles `admin` y `staff`. La
> pantalla muestra «Cobros» y el interruptor de cobro del alta sólo con ese permiso. Lo de abajo
> es la descripción original.


El PR B separó `view_support` en 20 capacidades `ticket_*` y dejó **todas** las rutas de ticket
detrás de un permiso… salvo dos:

```
POST /api/support/{id}/charge
GET  /api/support/{id}/charges
```

Siguen con `staff_profile` a secas, que comprueba el **código de rol** (`admin`/`staff`), no
una capacidad. Cualquier usuario con ficha de personal puede generar un cargo facturable desde
un ticket.

**Por qué no se corrigió en el PR B.** Son facturación, no operación del ticket: no aparecen en
la matriz de permisos del requerimiento, y atarlos al permiso de facturación existente
—`view_billing`— se los quitaría a roles que hoy sí pueden generarlos. Es el mismo tipo de
decisión que exigió el permiso propio para borrar clientes (§56): hace falta saber **quién debe
poder facturar desde un ticket**, y eso es una pregunta de negocio.

**Qué hacer:** decidir si generar un cargo desde un ticket es una capacidad de soporte o de
facturación, y crear el permiso correspondiente con el backfill que preserve el comportamiento
actual.

Hay un test —`toda_ruta_de_ticket_exige_un_permiso`— que fija que éstas son **la única**
excepción: si mañana alguien agrega otra ruta de ticket sin permiso, falla.

> **Actualización 2026-09-19.** El PR de anulación de facturas **no cierra P-44**, pero acota su
> daño: el cargo que ese endpoint genera ya no se puede destruir. Antes, quien lo creaba sin
> permiso propio podía además borrarlo con `delete_invoice` y no quedaba rastro; ahora el
> borrado está bloqueado y anularlo exige `invoice_void`, motivo y auditoría. La pregunta de
> negocio —**quién debe poder facturar desde un ticket**— sigue abierta.

### ✅ P-45 · `staff_profile` decide por código de rol, no por capacidad — RESUELTO 2026-11-26

> **Resolución (§ 137 de la bitácora).** El usuario pidió que lo que puede hacer el técnico con
> un ticket «se ponga en el panel de roles»: esa es la decisión D-09. `CheckStaffProfile` se
> eliminó y cada ruta de ticket exige sólo su permiso. **No amplió el acceso de nadie:** el
> backfill del PR B (`2026_09_11_000001`) sólo había dado `ticket_note`, `ticket_transition`,
> `ticket_close` y `ticket_export` a los roles `admin`/`staff`, así que los demás reciben esas
> capacidades sólo si un administrador las marca en Roles. Los cobros, que no tenían permiso,
> estrenaron `ticket_charge` (P-44). Lo de abajo es la descripción original.


`CheckStaffProfile` deja pasar a quien tenga `code` ∈ {`admin`, `staff`} más el superadmin
global. No mira permisos.

Eso significa que renombrar el `code` de un rol —o crear uno nuevo con otro código— cambia
silenciosamente qué puede hacer su gente en el módulo de tickets, al margen de los permisos que
tenga asignados. El PR B añadió el permiso concreto **encima** de `staff_profile` en cada ruta,
así que hoy hacen falta las dos cosas; pero mantener dos sistemas de autorización en paralelo
es deuda.

**Qué hacer:** una vez el cliente confirme la matriz de roles (**D-09**), evaluar si
`staff_profile` puede retirarse de las rutas de ticket y quedar cubierto por los permisos
`ticket_*`. No antes: quitarlo ahora **ampliaría** el acceso.

### ✅ Decisión · Una factura emitida se anula, no se borra — 2026-09-19

Registro de la política, no de una deuda. Se anota aquí porque es la clase de decisión que
alguien deshace por comodidad dentro de seis meses si no está escrita en alguna parte.

**Lo que se encontró** (auditoría previa al PR de anulación):

| Hallazgo | Estado antes |
|---|---|
| `DELETE /billing/invoices/{id}` destruía **cualquier** factura, incluida la que es el cargo de un ticket | Detrás de `delete_invoice`, que tienen Administración y Contabilidad en los cinco tenants |
| Anular ya se podía con `PUT` + `status: cancelled` | Detrás de **`view_billing`**, un permiso de **LECTURA**. Sin motivo, sin confirmación, sin `audit_logs` |
| La misma validación aceptaba `pending` | No existe en el CHECK de `invoices.status`: 23514 en PostgreSQL, y en SQLite pasa |
| `draft` nunca se produce | Las siete rutas de creación asignan número y dejan la factura en `issued` |

**La política que queda:**

1. Borrar alcanza **sólo** un borrador sin número y sin ticket. En la práctica, ninguna.
2. Todo lo demás se **anula** (`void`): conserva número, importes, titular, ítems, fechas y
   vínculo con el ticket. Permiso propio `invoice_void`, motivo de 10–500 caracteres, evento
   `invoice.voided` en `audit_logs` con `correlation_id`.
3. Una factura anulada es de **sólo lectura**.
4. El dinero ya aplicado vuelve como saldo a favor y **el pago se conserva**. Es deliberado y
   distinto de `markInvoiceUnpaid()`, que sí borra el pago: el recaudo es un hecho ocurrido.

**Por qué no se retiró `delete_invoice` de los roles.** Lo que protege el histórico es el
bloqueo del endpoint, no quién tiene la casilla marcada. Quitarlo habría sido ruido, y la
política de borradores podría cambiar.

**Relación con P-43.** P-43 impidió que dar de baja a un cliente destruyera sus facturas
(`customer_id` a `SET NULL` + titular congelado). Esto cierra la otra puerta: la que permitía
destruirlas una a una desde la pantalla. Las dos apuntaban al mismo histórico.

---

### 🟢 P-49 · Quedan ramas muertas de `pending` en las pantallas de facturación

`pending` no es un estado válido de `invoices.status` y nunca lo fue. La pantalla de edición lo
ofrecía en un desplegable —corregido— pero siguen existiendo ramas que lo esperan:

```
BillingDashboard.vue:131   case 'pending':   → color ámbar
InvoiceDetail.vue:146      case 'pending':   → color ámbar
InvoicesList.vue:248       case 'pending':   → color ámbar
InvoicesList.vue:434       filter(['pending', 'overdue', 'issued'])
InvoicesList.vue:751       v-if=['pending', 'overdue', 'issued']
```

Ninguna hace daño: son `case` que no se alcanzan y filtros cuyo primer elemento nunca coincide.
**No se limpiaron en el PR de anulación** para no mezclar una limpieza cosmética con un cambio
de política de borrado.

**Riesgo real de dejarlas:** sugieren que `pending` existe. El desplegable de edición salió
precisamente de ahí, y estuvo mandando un valor que PostgreSQL rechaza.

| | |
|---|---|
| **Impacto** | Ninguno hoy; induce a error a quien lea el código |
| **Esfuerzo** | Trivial |

---

### 🟠 P-52 · `ticket_close_override` no lo tiene nadie: el cierre especial es inalcanzable

Mismo defecto que dejó la reapertura sin botón, y **no se corrigió en el mismo PR a propósito**.

El PR #4 activó el endpoint `POST /support/{id}/close-exception` y su permiso, pero ninguna
migración repartió `ticket_close_override`. Medido en la base: los cinco roles `admin` tienen 17
de los 20 permisos `ticket_*`; faltan `ticket_reopen` —repartido por el correctivo de
2026-09-21—, `ticket_manage_catalogs` (sin endpoint, **D-13**; desde 2026-10-11 gobierna los asuntos frecuentes y se reparte a `admin`, § 113) y éste.

**Por qué no se repartió junto con la reapertura.** Son cosas distintas:

| | Reabrir | Cierre especial |
|---|---|---|
| Qué es | Operación **ordinaria** del flujo: «Reabierto» es uno de los nueve estados auxiliares del § 7 y la modalidad STR del Anexo B | **Potestad de excepción**: autoriza cerrar incumpliendo las reglas del § 15 |
| Sin él | El flujo del documento no se puede recorrer entero | El flujo funciona; sólo no se puede saltar una regla |
| Quién decide | Se reparte: es parte del producto | Lo **configura el ISP**: el § 18 lo sitúa en el Supervisor |

Repartirlo por migración a todos los administradores sería decidir por el cliente quién puede
saltarse las reglas obligatorias de cierre.

**Consecuencia mientras tanto:** un ticket al que le falte la causa confirmada —el caso que la
regla 1 del § 15 contempla como «excepción autorizada y justificada»— **no se puede cerrar por
ninguna vía** hasta que alguien marque el permiso en Configuración → Roles.

**Qué hacer:** que CNO designe el rol que ejerce de Supervisor y se le marque
`ticket_close_override`. Si designan al Administrador, basta una migración idéntica a la de la
reapertura; si designan otro rol, es configuración y no código.

| | |
|---|---|
| **Impacto** | Medio. Bloquea un camino que el requerimiento contempla expresamente |
| **Esfuerzo** | Trivial (una casilla) o una migración de cuatro líneas |
| **Riesgo de no hacerlo** | Que alguien cierre «como sea» por otra puerta, o que el ticket se quede abierto para siempre |

---

### 🟠 P-50 · Cinco de las diez reglas de cierre del § 15 no son exigibles todavía

> **Actualizado el 2026-09-25 (PR F2).** La **regla 5** —«exigir prueba final o justificación
> de por qué no fue posible»— **ya es exigible**: el ticket captura mediciones estructuradas
> con fase, y sin una de fase `final` el cierre pide razón de lista cerrada más justificación.
> Se aplica también al proponer. Quedan cinco.

El workflow formal exige ahora **cuatro** de las diez reglas obligatorias de cierre de la
Solicitud Maestra —causa confirmada, acción, resultado y prueba final o justificación— y una
quinta se cumple por construcción. Las otras cinco **no se comprueban** porque el ticket no
captura los datos que harían falta:

| Regla § 15 | Qué falta |
|---|---|
| 5 · «prueba final o justificación de por qué no fue posible» | Campo de pruebas finales, con su razón de no-medición. El § 12 del documento lo pide aparte («cuando no sea posible obtener la medición final, el usuario deberá seleccionar una razón y escribir la justificación») |
| 6 · «infraestructura afectada o clasificación red interna / no aplica» | `sectorial_id` existe pero no admite «no aplica» ni «red interna del cliente»: es una FK a un elemento físico |
| 7 · «validación del cliente separada de la restauración técnica» | No hay campo de validación del cliente |
| 8 · «"Otro" siempre debe requerir explicación» | Haría falta marcar en el catálogo qué códigos son «Otro» y exigir texto libre al elegirlos |
| 9 · «solución temporal, pendiente de tercero y no resuelto → seguimiento o autorización» | **Resuelta a medias**: cerrar con solución temporal obliga a pasar por el cierre especial, que ES la autorización. Falta el seguimiento para «pendiente de tercero» |

**Por qué no se hizo en el PR #4.** Son campos de captura nuevos —esquema, formulario, API y
catálogos— y mezclarlos con el cambio del ciclo de vida habría hecho imposible revisar ninguna
de las dos cosas. Los de las reglas 5 y 7 son además el alcance natural del **PR #5
(intervenciones)**, que ya contempla «pruebas finales» y «validación».

**Consecuencia mientras tanto:** **F1-10 queda parcial**, no cumplido. Un cierre puede pasar sin
prueba final registrada y sin constancia de que el cliente validó.

| | |
|---|---|
| **Impacto** | Medio. El expediente cierra con menos evidencia de la que el requerimiento pide |
| **Esfuerzo** | Alto: esquema + UI + catálogos |
| **Riesgo de no hacerlo** | Declarar cumplida una matriz de aceptación que no lo está |

---

### 🟢 P-51 · La matriz de transiciones no es configurable por el cliente

`TicketWorkflow` declara las transiciones en PHP. Es deliberado —ver la bitácora § 68— porque
una tabla sin pantalla de administración aparenta ser configurable sin serlo, y **D-13** (quién
administra los catálogos) sigue delegada sin resolver.

Pero deja una consecuencia escrita: **cambiar una transición exige desplegar.** Si un ISP quiere
permitir, por ejemplo, saltar de «En clasificación» directo a «En intervención», hoy hace falta
un PR.

**Cuándo convendría moverla a base de datos:** cuando exista la pantalla de administración de
catálogos (D-13) y cuando un segundo ISP pida un flujo distinto del de CNO. Antes, no: sería
construir configuración para un solo caso.

| | |
|---|---|
| **Impacto** | Bajo hoy; sube con el segundo tenant que quiera otro flujo |
| **Esfuerzo** | Medio (tabla versionada + pantalla) |

---

### 🟡 P-48 · Los eventos `charge_created` nunca guardaron el número de factura

**Encontrado al implementar el PR C**, comprobando qué columna lleva el número de la factura
para poder nombrarla al rechazar un archivado.

`SupportTicketController::generateCharge()` registra el evento así:

```php
metadata: array_filter([
    'invoice_id'     => $invoice->id ?? null,
    'invoice_number' => $invoice->invoice_number ?? null,   // ← siempre null
], fn ($v) => $v !== null),
```

**`invoices` no tiene una columna `invoice_number`.** Se llama `number`, y `Invoice` no declara
ningún accessor con el otro nombre. El `?? null` convierte el error en silencio y el
`array_filter` quita la clave, así que el evento se guarda sin número y nadie se entera: el
historial dice que se creó un cargo y da el `invoice_id`, que sirve, pero no el número que el
operador ve en pantalla.

**No se ha corregido aquí a propósito.** Tocar `generateCharge()` es cambiar el módulo de cargos
dentro de un PR de archivado, y el dato que falta no rompe nada: `invoice_id` permite llegar a
la factura. El código nuevo del PR C sí usa `number`, que es el correcto.

**Arreglo:** cambiar `invoice_number` por `number` en esa metadata. Los eventos ya escritos no
se pueden corregir —el historial es append-only por diseño— y no hace falta: la factura sigue
alcanzable por su id.

| | |
|---|---|
| **Impacto** | Bajo. Pérdida de legibilidad en el historial, sin pérdida de trazabilidad |
| **Esfuerzo** | Trivial |
| **Riesgo de no hacerlo** | Quien lea el historial tiene que abrir la factura para saber cuál es |

---

### 🟢 P-47 · `edit_discount` se llama como algo que ya no es lo que hace — KAN-104

Es el permiso que autoriza **guardar la cartera de una orden de instalación**: valor,
adicionales, descuento, forma de pago y abono recibido, lo que emite o recalcula la factura de
instalación. Y es lo **único** que gobierna en todo el sistema — no hay ninguna otra ruta ni
pantalla que lo consulte.

Su etiqueta decía «Editar Descuento», lo que llevó a que nadie encontrara la casilla cuando un
técnico necesitaba ver el valor de la instalación (§ 64 de la bitácora). El 2026-09-11 se
corrigió **la etiqueta** —ahora «Editar Descuento y Cartera de Instalación»— y se separó la
lectura en `view_installation_cost`. La **clave** sigue siendo `edit_discount`.

**Por qué no se renombró la clave:** vive dentro del JSON de `role.permissions` de todos los
roles de todos los tenants. Cambiarla exige recorrer la tabla entera reescribiendo arrays, y
cualquier fila que quede sin migrar deja a un rol sin el permiso, sin error visible:
simplemente desaparece un bloque de la pantalla. El beneficio es cosmético y el riesgo no.

**Qué hacer:** nada urgente. Si algún día se renombra, hacerlo junto con otras claves en una
sola pasada, con conteo previo y posterior de filas afectadas, y aceptando ambas claves durante
un ciclo de despliegue.

### 📋 P-48 · El equipo regalado en una visita sin cobro no aparece como gasto, salvo que el ISP haya encendido el interruptor

La marca `no_charge` (2026-09-22) resuelve el cobro: la visita no factura. Lo que **no**
resuelve es el otro lado del asiento — cuánto le costó ese mantenimiento a la empresa.

El gasto del equipo se registra al **entrar** al inventario, y sólo si el ISP activó
`inventory_entry_creates_expense` (§ 62 de la bitácora), que hoy **viene apagado en todos**.
Para un ISP que no lo tenga encendido y que además no registre a mano la factura del
proveedor, una visita de garantía no aparece en ningún informe de gastos: el equipo se fue de
la bodega y la contabilidad no se enteró.

**Por qué no se arregló aquí.** Crear el gasto al entregar el equipo duplicaría el de la
compra para todos los que sí tienen el interruptor encendido, y un balance que miente por
exceso de gastos es tan malo como el que miente por defecto. Elegir entre las dos fechas —
compra o entrega— es una decisión contable del ISP, no de un PR de producto.

**Lo que hay mientras tanto:** el detalle de la orden muestra el **costo interno** de la
visita (suma de `installation_equipment.unit_price`), pero es por orden y no hay informe
agregado: nadie puede responder «cuánto me costaron los mantenimientos gratis de este mes»
sin abrirlas una por una.

**Recomendación.** Un informe de visitas sin cobro con su costo interno acumulado, por
periodo y por técnico. Es la pregunta que el ISP va a hacer en cuanto empiece a usar la
marca, y los datos ya están todos en la base.

### ✅ P-49 · Los equipos del ticket (KAN-92) — RESUELTO el 2026-09-23

Se implementó completo en `feat/ticket-equipment` (§ 74 de `BITACORA_TECNICA.md`): tabla
`ticket_equipment` con `direction`, cuatro métodos nuevos en `InventoryLedger`, endpoints,
**pantalla** en el detalle del ticket y documentación en los siete manuales.

**La rama `feat/kan92-equipos-en-ticket` se abandona.** Traía el backend del 2026-09-12 y se
solapaba casi entero con lo nuevo; se recogió de ella el caso que le faltaba a la
implementación nueva —**retirar dando de baja** el equipo que volvió quemado— y se descartó su
`retrieveFromCustomer()`, que borraba las líneas de `installation_equipment` del equipo para
sortear el `unique(device_id)`: eso destruye el registro de una visita que sí ocurrió. El unique
se relajó en su lugar (ver la trampa #52 del manual de desarrollador).

**Lo que sí queda pendiente de aquella nota:** la hoja de equipos del ticket **no muestra** la
marca `support_ticket.no_charge` ni el costo interno acumulado de la visita. El bloque de Cargos
sí la muestra, unos centímetros más abajo, pero el técnico que cambia un router en garantía la
necesita donde está trabajando. Se une a P-48: el informe de visitas sin cobro con su costo
interno sigue sin existir, y ahora tendría que sumar las dos tablas
(`installation_equipment` + `ticket_equipment` con `direction = 'out'`).

### 📋 P-57 · El material gastado en un ticket no se puede devolver, sólo deshacer

En `ticket_equipment` el retiro (`direction = 'in'`) admite **sólo equipos con serial**. Un
consumible no vuelve —cuatro RJ45 ponchados no se recuperan—, lo cual es correcto para el caso
real, pero deja sin camino el error de captura descubierto tarde: si alguien cargó 40 metros de
cable en vez de 4 y ya pasaron días, la única salida es la papelera de esa línea, que devuelve
**toda** la cantidad a quien la aportó. No hay forma de corregir a la baja.

No es urgente —la papelera + volver a cargar la cifra correcta resuelve el caso— pero cuando
aparezca el primer inventario descuadrado por esto, la respuesta es una corrección de cantidad
sobre la línea, no un retiro de material.

> **2026-11-26 (§ 136):** *Entregas y traspasos → Descontar…* resolvió el error del lado de la
> **bodega** (un ingreso digitado de más). Esto sigue abierto: lo consumido en un ticket ya está en
> casa del cliente y no lo alcanza ese descuento.

### 📋 P-50 · El `$` sigue sin escaparse en el COMANDO, sólo en la contraseña

El arreglo del 2026-09-22 neutraliza `\`, `$` y `"` en la contraseña, pero el comando que
viaja en el mismo `ssh-exec` sigue pasando sólo por `addslashes()`, que escapa `\` y `"` y
**no toca el `$`**. Dentro de una cadena de RouterOS el `$` interpola una variable.

Por dónde puede entrar: el comentario de la cola y del secret lleva el **nombre del cliente**,
que se translitera a ASCII (`Str::ascii`) — y `$` es ASCII, así que sobrevive. Un cliente
apellidado, literalmente, «Ca$h» produciría un comando con una variable inexistente en medio.

No se corrigió aquí a propósito: `addslashes()` está en el camino de TODOS los comandos, y
cambiarlo sin una prueba contra un RouterOS real es cambiarle el escapado a nueve managers a
ciegas. La contraseña se pudo arreglar sola porque es un literal, no un fragmento de guion.

**Recomendación.** Escapar `$` en `coreSshExecCommand()` para el comando también, con una
prueba que fije el comando emitido byte a byte, y verificarlo contra el CORE de pruebas antes
de desplegar.

### 🟠 P-51 · `POST /api/billing/payments` acepta el `tenant_id` que le manda el navegador

Detectado el 2026-09-22 trabajando en el aviso de reconexión pendiente (§ 72 de la bitácora).
`BillingController::registerPayment()` hace `$data = $request->all()` y `BillingService` lee
`$data['tenant_id']` tal cual para crear el `Payment`. El valor lo pone el **frontend** desde la
sesión guardada en el navegador (`RegisterPayment.vue` y `CustomerBilling.vue` lo envían en el
cuerpo), no el servidor desde el token.

`created_by` sí se sella desde la sesión y se documenta como «nunca desde el cuerpo»; el
`tenant_id` del mismo endpoint no tiene esa protección. `Payment` usa `BelongsToTenant`, pero su
gancho de creación sólo rellena el campo **cuando viene vacío**: un valor explícito gana.

**Por qué no se corrigió en este PR.** El campo es hoy parte del contrato que los dos formularios
envían, y cambiarlo sin tocar el frontend a la vez es arriesgar el registro de pagos, que es el
camino de dinero más usado del sistema. Es un hallazgo independiente del trabajo de reconexión y
merece su propio cambio y sus propias pruebas.

**Recomendación.** Sellar `tenant_id` desde `$request->user()->tenant_id` en el controlador,
ignorando lo que traiga el cuerpo (igual que `created_by`), dejar de enviarlo desde las dos
pantallas, y fijarlo con una prueba que intente cobrar contra otra sede y espere un rechazo.

### 🟢 P-52 · «Reconexión ya en curso» se reporta como `pendiente_error_mikrotik`

Del mismo trabajo (§ 72). Cuando dos reconexiones del mismo servicio coinciden, la segunda no se
lanza —el candado hace su trabajo— y el desenlace se informa como `pendiente_error_mikrotik`,
que es el código más cercano del vocabulario pero no es literalmente cierto: no se llegó a hablar
con el equipo.

Se prefirió eso a inventar un noveno estado porque **la acción que necesita el operador es
idéntica** (verificar y reintentar) y porque el aviso nunca miente en lo que importa: dice que la
reconexión quedó pendiente, no que se hizo.

**Recomendación.** Si en operación aparece con frecuencia suficiente para molestar, añadir
`pendiente_en_curso` a `ReconnectionOutcome` con su mensaje propio («hay una reconexión en curso,
espera unos segundos y vuelve a mirar») y ningún botón de reintento.

### 🟢 P-53 · «No enviar notificaciones de factura» no se puede marcar al CREAR el cliente

Detectado el 2026-09-23 auditando la preferencia (§ 73 de la bitácora).

El backend acepta `notify_invoice` en el alta: está validado en `StoreCustomerRequest` y el
controlador lo persiste con `?? true`. Lo que no existe es el control en el formulario —
`CustomerAdd.vue` sólo monta «No facturar a este cliente»; la casilla de notificaciones vive
únicamente en `CustomerEdit.vue`. El manual de usuario la documentaba bajo «5.2 Crear un
cliente», que es justo donde el operador iba a buscarla sin encontrarla.

**Por qué no se añadió al arreglar el § 73.** Que cada alta nazca con el aviso encendido es el
comportamiento registrado (ver P-RADIUS-3, que lo menciona como estado actual conocido), no un
descuido. Añadir el control al alta es una decisión de producto —cambia lo que un operador puede
configurar en el onboarding—, no la corrección de un defecto, y aquel PR estaba acotado al
camino de envío. Se corrigió el manual para que diga dónde está la casilla de verdad.

**Recomendación.** Si el ISP da de alta clientes que ya piden silencio desde el primer día,
montar el mismo toggle en `CustomerAdd.vue` (el campo ya viaja en el `POST /api/customers`, así
que es sólo interfaz) y revertir la aclaración del manual. Mientras tanto, el camino es
guardar y editar.

### ✅ P-54 · La reconexión al pagar sigue siendo síncrona, y el recaudo no tiene idempotencia — **resuelta 2026-12-09** (KAN-128, partes A y B)

> **Estado.** La **parte A** (bitácora § 139) puso la red de seguridad del recaudo. La **parte B**
> (§ 153) acotó la reconexión: el pago contesta en unos 18 s aunque el router no responda, y lo
> que falte lo termina `billing:reconcile-reconnections`.
>
> - **Idempotencia.** `payments.client_request_id` con índice único por tenant. *Registrar
>   Recaudo* genera la clave al abrir el formulario y la reenvía en cada reintento. Un reenvío
>   devuelve el pago guardado (`200 replayed`), sin fila nueva y sin reconectar otra vez, con
>   el estado de la reconexión leído sin red. Si la clave llega con otros datos se rechaza
>   (`422 request_key_mismatch`). La carrera la resuelve el índice, no una consulta previa.
> - **Aviso de pago repetido.** Mismo cliente, monto y fecha, con la misma referencia o sin
>   referencia y dentro de 10 minutos: `409 possible_duplicate` con el pago anterior.
>   `confirm_duplicate` registra igual y deja `payment.duplicate_confirmed` en `audit_logs`.
>
> **Deuda aceptada a conciencia: el aviso no es atómico.** Dos pagos idénticos con **claves
> distintas** (dos formularios, dos cajeros) enviados al mismo tiempo pueden pasar los dos la
> consulta y entrar los dos. Es deliberado: es un aviso, no una restricción, porque dos pagos
> iguales pueden ser legítimos. La garantía dura contra el reenvío la da la clave. Si un día
> hiciera falta más, el camino es un bloqueo por cliente durante el registro, no endurecer la
> consulta.
>
> **Parte B (hecha):** ojo con la recomendación de abajo, que nombra el comando equivocado.
> `billing:reconcile-suspensions` **re-corta**; el que reconecta es
> `billing:reconcile-reconnections`.

El preflight (§ 72) quita el 504 del caso que lo disparó —el router sin configurar— y la guarda
del servicio compartido (§ 74) lo quita de las otras cinco puertas. Pero el camino feliz no
cambió de forma: con un router **bien** configurado, registrar un pago sigue abriendo **dos
sesiones SSH encadenadas** dentro de la petición HTTP, y eso son decenas de segundos.

Basta con que ese equipo esté lento, saturado o con el túnel inestable para que vuelva el mismo
504. Causa distinta, daño idéntico.

**Por qué no se resolvió.** El código explica por qué se hizo síncrono: que el cajero vea el
desenlace sin depender de que haya un worker de cola vivo. Volverlo asíncrono sin más le quita
esa respuesta, y hacerlo bien obliga a decidir cómo se la devuelve — sondeo desde la pantalla, o
aviso posterior. Es una decisión de producto.

**Recomendación.** Acotar el intento con un presupuesto de tiempo (~15-20 s): si el router
responde, el cajero ve el resultado como hoy; si no, el pago responde igual y la reconexión la
termina el failover que ya existe (`suspension_action_logs` + `billing:reconcile-suspensions`).
`executeSsh()` ya acepta un tiempo de espera por comando.

**Y la red de seguridad que falta pase lo que pase:** el recaudo no tiene idempotencia. Dos
pagos idénticos del mismo cliente, por el mismo monto y con el mismo comprobante, entran sin una
sola advertencia. Es lo que convierte cualquier corte de la petición en dinero mal contado — y
es exactamente lo que le pasó a este ISP antes de los dos arreglos.

### 📋 P-61 · El catálogo de formas de pago admite nombres repetidos

`payment_methods` no tiene índice único por `(tenant_id, nombre)`. El alta y la edición lo
validan en PHP, pero el auto-sembrado de `PaymentMethodController::index()` no tiene candado:
dos primeras visitas simultáneas siembran el catálogo por duplicado. Desde KAN-109 esto tiene
consecuencia visible: un pago registrado **por texto** cuyo nombre coincide con dos formas de
pago no se enlaza a ninguna (sería adivinar), y queda como «histórico».

**Recomendación.** Reportar primero los duplicados reales por tenant, fusionarlos a mano (con
decisión del ISP sobre a cuál apuntan sus pagos) y después crear un índice único sobre
`(tenant_id, lower(name))` en PostgreSQL. El sembrado debería ir en `firstOrCreate` dentro de
un lock.

### ✅ P-62 · `POST /billing/payments` tomaba el `tenant_id` del cuerpo — **resuelta 2026-09-29**

`BillingController::registerPayment()` pasa `$request->all()` al servicio y
`BillingService::registerPayment()` escribe `'tenant_id' => $data['tenant_id']`. El front lo
manda con el tenant de la sesión, pero nada lo impone: un usuario con `view_billing` puede
enviar otro `tenant_id` y el pago se crea en ese tenant (el hook de `BelongsToTenant` sólo
completa el campo cuando viene vacío). `customer_id` se valida con un `exists` sin tenant.

Detectado revisando KAN-109; **no se corrigió en esa rama** porque cambia el contrato de un
flujo de dinero y merece su propia prueba de aislamiento. KAN-109 sí evita que la forma de
pago cruce tenants: se valida contra el tenant de la sesión y se resuelve contra el del pago,
y si no coinciden responde 422 (`PaymentMethodLinkTest`).

**Resuelta en KAN-110** (bitácora § 81). El `tenant_id` se sobrescribe desde la sesión después
de leer el cuerpo —no se valida: sobrescribirlo hace que la pregunta de qué hacer ante un
valor distinto no exista— y una diferencia con la sesión queda en el log con ruta, usuario e
IP. `customer_id` pasa a validarse con `Rule::exists('users','id')->where('tenant_id', …)`, y
`BillingService::registerPayment` exige además que el cliente sea del tenant, por si mañana
aparece un segundo llamador.

No se rechaza la petición con 422 porque `RegisterPayment.vue` **sí** envía `tenant_id`, tomado
de la sesión: rechazar rompería el contrato por un campo que el propio sistema manda.

**Dos hallazgos del mismo barrido quedaron fuera a propósito:** P-65 (la misma falla en
`POST /billing/invoices`) y P-66 (`CustomerProfile` sin scope en los endpoints de saldo).

### 📋 P-63 · Los pagos con nombres renombrados antes de KAN-109 quedan como «histórico»

La migración de KAN-109 sólo enlaza pagos cuyo texto coincide con una forma de pago
**vigente**. Los que se registraron con un nombre que después se renombró —el caso concreto
de Chaguaní que originó la tarjeta— no tienen coincidencia y quedan con su texto y sin
enlace: no se perdió nada, pero siguen fuera del filtro por forma de pago. Tampoco se enlaza
`cash`, el valor por defecto de la API vieja.

No hay rastro de qué nombre anterior corresponde a qué forma de pago actual (los renombrados
del catálogo no se auditaban), así que decidirlo es del ISP. Hoy se corrige pago a pago
desde el modal de edición, que queda auditado.

**Recomendación.** Correr `php artisan payments:link-methods` (sólo lectura) contra
producción para dimensionar el caso por tenant. Si son muchos, un `--map="Nombre viejo=ID"`
explícito, con `--apply`, reporte previo y auditoría por pago; y un filtro por «métodos
históricos» en Recaudos para poder encontrarlos. Además, auditar los renombrados del
catálogo desde ya.

### 📋 P-64 · Quedan dos lugares donde la forma de pago sigue siendo texto

- `customer_installations.payment_method` es texto libre. El pago que genera ya se enlaza al
  catálogo (KAN-109), pero la orden en sí conserva el nombre: si el catálogo se renombra, la
  orden muestra el nombre viejo (se conserva como opción en el select, así que no se pierde).
- Ordenar Recaudos por **Método** ordena por el texto con que se registró cada pago, no por
  el nombre vigente del catálogo.

Ambos son cosméticos hoy; ninguno excluye pagos de un filtro ni de un reporte.

### ✅ P-95 · Guardar la cartera con «Valor recibido» en 0 puede borrar un pago hecho en Facturación — **resuelta 2026-10-16 (KAN-124)**

> **Resuelta** (bitácora § 116): el pago que crea la cartera lleva `payments.installation_id` y
> `syncPayment()` sólo crea, edita o borra ése. La migración rellena la marca de los pagos
> viejos. Queda abierto un caso menor, anotado abajo como P-103.

Detectado el 2026-10-11 (bitácora § 113) leyendo `InstallationBillingService::syncPayment()`;
**no se corrigió** en ese trabajo porque cambia cómo se identifica un pago y merece su propia
prueba.

`syncPayment()` da por hecho que la factura de instalación tiene a lo sumo **un** pago y que es
el que creó la cartera: lo busca con `PaymentAllocation::where('invoice_id', …)->first()`. Si
alguien abonó esa factura desde **Facturación** y después se guarda la cartera con
`payment_received` vacío o en 0, la rama «quitar el pago de la instalación» borra **esa**
asignación y, si el pago no financiaba otra factura, borra el pago. El dinero que entró por caja
deja de figurar.

Con cuotas el riesgo no crece (los pagos van a las mensualidades o a las facturas de cuota, no a
la madre), pero sigue abierto para las instalaciones sin acuerdo.

**Recomendación.** Marcar el pago que crea la cartera (p. ej. `payments.installation_id` o un
`source = installation`) y que `syncPayment()` sólo gestione ése; cualquier otra asignación es
de Facturación y se respeta. Prueba: abono manual + guardar cartera con 0 → el pago sigue.

### 📋 P-96 · La hoja de instalación y las plantillas no muestran el acuerdo de pago

El plan de cuotas existe en la base (bitácora § 113) y en la pantalla de la orden, pero no hay
placeholders para imprimirlo en la hoja de instalación que firma el cliente ni en la factura de
instalación. El cliente firma sin ver «3 cuotas de $40.000».

**Recomendación.** Placeholders `{{instalacion.cuotas}}`, `{{instalacion.valor_cuota}}`,
`{{instalacion.modo_cuotas}}` y un bloque con la tabla de cuotas (ver «Ejemplo: nuevo
placeholder de documento» en el manual del desarrollador).

### 📋 P-97 · Volver a facturar una instalación cuya factura se anuló

Desde § 113, guardar la cartera **ya no resucita** una factura de instalación anulada (antes le
reescribía ítems y estado sin que nadie lo decidiera). Pero tampoco emite una nueva: si la
anulación fue para corregir y hay que volver a cobrar, hoy se hace a mano en Facturación, y la
orden sigue apuntando a la anulada.

**Recomendación.** Un botón «Emitir nueva factura» en la cartera cuando la vinculada está
anulada, que cree la nueva y re-apunte `installation_id` (la anulada lo conserva en su nota).

### 📋 P-98 · Estadísticas y API de socios no usan el asunto del catálogo

El listado filtra por asunto (§ 113), pero *Soporte → Estadísticas* no agrupa por asunto, que
era la siguiente pregunta natural («¿cuántos *Sin internet* entraron este mes?»). La API de
socios expone sólo el texto `subject`, sin `subject_id`, a propósito: el catálogo es de cada ISP
y no tiene código estable.

**Recomendación.** Una tarjeta «Tickets por asunto» en estadísticas (agrupar por `subject_id`,
con «Otro» para los NULL). Para socios, esperar a que lo pidan.

### 📋 P-99 · `TicketDiagnosisFields` pierde cambios hechos en el mismo instante

El componente emite `{ ...props.modelValue, [campo]: valor }`. Dos cambios en el mismo tick
—antes de que el padre actualice la prop— se pisan y sólo sobrevive el último. Una persona
cambia un desplegable a la vez y no lo nota; se descubrió al automatizar el recorrido de
navegador de § 113. Le pasaría a cualquier autocompletado futuro («copiar el diagnóstico del
ticket anterior»).

**Recomendación.** Emitir sobre una copia local que se sincroniza con la prop, o un evento por
campo (`update:symptom`, …).

### 📋 P-100 · Un token de Converza que no coincide apaga el corte del panel sin que nadie lo vea

Detectado al construir KAN-126 (bitácora § 115). El corte del panel falla abierto a propósito:
si Converza responde 401 (token distinto) o 404 (Converza sin token configurado), el ISP sigue
trabajando. Es lo correcto para el ISP que pagó, pero deja el corte **apagado en silencio**: lo
único que queda es un `Estado SaaS: Converza respondió con error` con `status: 401` en el log,
una vez por minuto y por tenant. Nadie mira ese log hasta que un ISP moroso sigue entrando.

**Recomendación.** Un componente `converza` en `GET /health` que, si `CONVERZA_URL` está
definida, haga una consulta y reporte `degraded` ante un 401/404 (no ante un timeout, que es
transitorio). El centinela externo ya mira `/health`.

### 📋 P-101 · Durante la suspensión del panel el ISP no puede registrar pagos, pero los cortes siguen

KAN-126 pidió explícitamente no tocar la operación de los suscriptores: facturación, cortes y
reconexiones siguen corriendo en el planificador. Y el panel queda cerrado entero, incluido
*Registrar pago*. Consecuencia: un suscriptor que paga en efectivo durante la suspensión queda
cortado por mora sin forma de reconectarlo desde ISPWatch hasta que el ISP pague a Converza.

No es un fallo del código: es una decisión de negocio que nadie tomó todavía.

**Opciones.** (a) Dejarlo así: presiona al ISP a pagar rápido, y lo paga su cliente. (b) Dejar
abierto `POST /api/billing/payments` (y la búsqueda de cliente que necesita) con
`withoutMiddleware('saas_active')`. (c) Pausar los cortes automáticos del tenant mientras esté
suspendido. La (b) es la que menos castiga al suscriptor, que no tiene la culpa.

### 📋 P-102 · Cerrar sesión no invalida la sesión en el servidor

Visto al construir KAN-126: el «Cerrar sesión» de la SPA (`stores/auth.js → logout()`) sólo
borra `userData` del navegador. No existe ruta de logout en el backend, así que la sesión de
Sanctum sigue viva. Y no sólo los 120 min de `SESSION_LIFETIME`: `AuthController::login()` hace
`auth()->login($user, true)`, y la cookie de «recordarme» la vuelve a abrir cuando caduca. En un
equipo compartido, las llamadas a la API siguen autenticadas aunque la pantalla muestre el login.

**Recomendación.** `POST /api/logout` en el grupo autenticado (con `withoutMiddleware('saas_active')`)
que haga `Auth::guard('web')->logout()`, `session()->invalidate()` y `regenerateToken()`, y que
el frontend lo llame antes de limpiar el almacenamiento.

### ✅ P-103 · La cartera asigna lo recibido sin mirar lo que ya abonó Facturación — **resuelta 2026-10-16**

> **Resuelta** (bitácora § 141). La cartera solo cubre lo que la factura todavía debe (total −
> abonos de Facturación − saldo a favor aplicado − faltantes ya arrastrados). Si hay abonos de
> Facturación y lo recibido pasa de eso, se rechaza con un 422 en `payment_received`. Sin
> abonos ajenos, lo que sobra sigue siendo saldo a favor.

Visto al corregir P-95 (bitácora § 116). `syncPayment()` asigna `min(recibido, total)` a la
factura de instalación sin restar las asignaciones de **otros** pagos. Si Facturación ya saldó la
factura y después alguien escribe un «Valor recibido» en la cartera, la factura queda con más
asignado que su total: el saldo se recorta a 0, pero lo que sobra no pasa a saldo a favor y la
auditoría de libros lo puede denunciar. Antes de KAN-124 el mismo caso reescribía el abono de
Facturación, así que no es una regresión. Pero tampoco está bien.

**Recomendación.** Asignar `min(recibido, total − asignado por otros pagos − crédito − arrastres)`
y mandar el resto a `syncExcessCredit()`; o rechazar el guardado con un 422 que diga que la
factura ya está pagada en Facturación. Es una decisión de producto.

### 📋 P-104 · Borrar un router suelta a las bajas sin emitir `ROUTER_CHANGED`

Visto al documentar los esquemas de evento para CNO (bitácora § 124).
`RouterController::destroy` pone `router_id = null` a los clientes dados de baja que aún
referencian el router con `CustomerProfile::where(...)->update([...])`, una escritura masiva por
query builder que **no pasa por `PartnerEventObserver`**: el feed no publica `ROUTER_CHANGED`
para ellos. No afecta a clientes con servicio (con vivos el borrado devuelve 409), así que no deja
nada sin invalidar en un AAA; pero el feed y `/customers` dejan de coincidir para esas bajas.

**Recomendación.** Emitir con `PartnerEvent::recordMany()` dentro de la misma transacción, como ya
hace `fromRouter()`, o declarar en el contrato que las bajas quedan fuera del feed.

### 📋 P-122 · La búsqueda de la cola de tickets no ignora tildes

Visto en la bitácora § 133. `TicketBoard::buscar()` usa `whereLike` (`ilike` en PostgreSQL):
ignora mayúsculas pero **no tildes**, así que «Garcia» no encuentra «García» ni «Chaguani» a
«Chaguaní». El buscador del alta sí las ignora porque filtra en el navegador. No hay una
solución portable: SQLite (las pruebas) no tiene `unaccent` ni `translate()`.

**Recomendación.** En PostgreSQL, la extensión `unaccent` con un índice funcional
(`unaccent(lower(…))`) y una macro `whereLikeSinTildes` que en SQLite caiga a `whereLike`; o
una columna normalizada (`search_text`) mantenida por un observer. Avisado en el manual de usuario.

### 📋 P-123 · El buscador del alta trae TODOS los clientes del ISP

Visto en la bitácora § 133. `GET /support/customer-options` devuelve una fila liviana por cliente
(≈ 150 bytes) y el `SearchableSelect` filtra en el navegador, igual que hacía antes `/customers`
(que traía más columnas). Con 2.000 clientes son ~300 KB; con 20.000, demasiado.

**Recomendación.** Cuando un ISP pase de unos 10.000 clientes, búsqueda en el servidor con
`?search=` y un mínimo de 2 caracteres, y que `SearchableSelect` acepte una fuente remota.

### 📋 P-124 · «Editar ticket» y el recuadro «Atención» del detalle se solapan

Visto en la bitácora § 133. El detalle ya cambia técnico y prioridad en el sitio, y el
diagnóstico se completa en «Resolver y cerrar»; la página `SupportEdit.vue` sigue existiendo
con los mismos campos más categoría, asunto, sectorial y «sin cobro». No es un fallo —todo pasa
por el mismo `PUT` y sus permisos— pero son dos sitios para lo mismo.

**Recomendación.** Cuando se confirme con los operadores que el detalle les basta, reducir
*Editar* a lo que no está en el detalle (asunto, descripción, sectorial, sin cobro) y llevarlo a
un modal.

### 📋 P-125 · Corregir un ingreso de más no corrige su gasto automático

Visto en la bitácora § 136. *Descontar… → Se ingresó de más* (`POST /inventory/write-offs`,
tipo `ajuste`) baja el **saldo del custodio**, no una entrada concreta. Si la empresa tiene
activo el **gasto automático al ingresar inventario** (KAN-91), la entrada equivocada ya creó un
gasto por la cantidad completa (500 m × precio) y ese gasto queda igual. La respuesta lo avisa en
`warnings` y la pantalla lo muestra, pero la corrección del dinero es manual en *Gastos*.

No se resolvió a propósito: el descuento no sabe cuál de las entradas fue la equivocada, y elegir
una (la última, la más grande) sería mover dinero adivinando. Hoy el interruptor viene apagado y
ningún tenant lo tenía encendido al diseñarse KAN-91.

**Recomendación.** Una acción «Corregir cantidad» sobre la **línea de entrada** del kardex (en
*Movimientos* o en *Últimos ingresos*): descuenta la diferencia del custodio que la recibió (si
todavía la tiene) y, si había gasto, lo **anula** y emite uno nuevo por la cantidad correcta al
precio congelado del original (`amount / quantity`), enlazado al movimiento de corrección. Nunca
editar el gasto original.

### 📋 P-126 · Equipos y existencias e Instalaciones traen la lista entera y filtran en el navegador

Visto en la bitácora § 136. `GET /inventory` y `GET /installations` no paginan: devuelven todas
las filas del tenant y la pantalla busca, cuenta y pagina en el navegador. Para el volumen actual
(cientos de equipos, decenas de órdenes) es instantáneo y por eso el buscador de Instalaciones se
hizo así; con decenas de miles de equipos la primera carga pesaría (mismo patrón que P-123).

**Recomendación.** Cuando un ISP pase de unos 10.000 equipos u órdenes, paginar en el servidor con
`?search=`, `?status=` y los **conteos por estado** calculados en la misma consulta (agrupados),
para que las tarjetas sigan respondiendo «cuántos hay» sin traer las filas. Paginar sin mover los
conteos al servidor haría que las tarjetas cuenten sólo la página visible (la misma trampa que
evitó Gastos en la Fase 1).

### 📋 P-127 · El reloj del menú usa la zona horaria por defecto para quien no administra la empresa

Visto en la bitácora § 137. `Sidebar.vue` lee la zona del ISP de `GET /tenants/{id}`, que exige
`manage_tenant`. Desde el cartel global de permisos (2026-11-13) ese 403 hacía aparecer «No tienes
permiso» en **cada pantalla** a técnicos, Staff y Contabilidad; ahora el menú no lo pide sin el
permiso y el reloj se queda en `America/Bogota` — lo mismo que ya pasaba antes, en silencio.
Para un ISP en otra zona, su personal ve la hora de Bogotá.

**Recomendación.** Enviar `zone_tenant` en la respuesta de login / `/auth/me` (sólo la zona, no la
configuración entera) y que el reloj lo lea de la sesión; `/tenants/{id}` sigue siendo de
administración.

### 📋 P-128 · Quien agenda una orden ve los TOTALES de la empresa por producto, aunque sea técnico

Visto en la bitácora § 138. Desde ese cambio el técnico ve sólo sus equipos en la orden, en el
ticket y en *Mis equipos*. Queda un sitio con cifras de toda la empresa: el **catálogo de
planificación** (`/installations/planning-catalog`, el buscador de «Equipo / Materiales
previstos» al agendar), que muestra a cualquiera con `view_support` cuánto hay de cada producto
en la empresa —sin serial, sin custodio y sin precio, que siguen siendo sólo de `view_inventory`—.
Se dejó así a propósito: planificar no es usar, y la oficina que agenda sin administrar inventario
necesita saber si hay.

**Recomendación.** Si el ISP tampoco quiere que el técnico vea esos totales, condicionar la cifra a
`view_inventory` (o a un permiso de planificación) y mostrar al resto sólo el catálogo.

### 📋 P-135 · Los CSV de Finanzas no se protegen contra inyección de fórmulas

> Portado en KAN-129 desde 704cb65 (era P-110 en `develop`).

Visto al construir la exportación de tickets (bitácora § 143). `ExportsCsv::putCsvRow()` escribe
cada celda tal cual, y los exports de facturas, recaudos y gastos llevan texto que escribe una
persona: el nombre del cliente, la referencia de un pago, la descripción de un gasto. Una celda
que empiece por `=`, `+`, `-` o `@` se ejecuta como fórmula al abrir el archivo en Excel.

**Recomendación.** Pasar por `csvText()` —el helper que ya usa la exportación de tickets— los
campos de texto libre de `BillingController::exportInvoices()`, `exportPayments()` y
`ExpenseController::exportExpenses()`. **No** los importes: `-5000,00` tiene que seguir siendo un
número. Una prueba por export con un nombre que empiece por `=`.

### 📋 P-136 · El tablero de tickets mide en calendario: las esperas no se descuentan

Decidido en KAN-129 (bitácora § 144). Mediana, P90 y P95 de solución y cierre cuentan el tiempo en
`pendiente_cliente`, `pendiente_material`, `pendiente_tercero`, `pendiente_infraestructura` y
`no_fue_posible_contactar`. Para un compromiso de tiempo de atención lo normal es descontar al menos
las esperas imputables al cliente, pero cuáles lo son es una decisión del negocio que nadie ha
tomado (¿la falta de material es del ISP?).

**Recomendación.** Cuando el cliente lo defina, añadir `net_resolution_time` con los tramos de
`TicketMetrics::minutosEnEspera()` restringidos a las esperas elegidas, sin quitar el de
calendario. Hoy la exportación ya trae «Horas en espera» para estimarlo.

### 📋 P-137 · «Tickets recientes» del tablero muestra la etiqueta del formal en un ISP simple

`recent_tickets` sale del modelo, cuyo `status_label` es la del catálogo («En intervención»),
mientras `by_status` y la cola usan las del simple («En proceso»). Cosmético. **Recomendación.**
Mapear con `TicketWorkflow::etiquetaSimple()` como hace `TicketBoard`.

### 📋 P-138 · Borrar un modelo de inventario deja sus equipos sin modelo y sus saldos borrados

Lo encontró la investigación del § 145 (no fue la causa de aquel caso).
`InventoryStockController::destroy()` hace un `delete()` sin comprobar nada, y las llaves foráneas
deciden qué pasa con lo que cuelga del modelo:

- `inventory_device.stock_id` es **`SET NULL`**: los equipos quedan en el inventario **sin modelo**,
  pero conservan el serial, que sigue ocupado. Quien borró el modelo cree haber borrado sus equipos;
  al volver a cargarlos recibe «Ya tienes otro equipo registrado con este serial». Desde 1.6.0 el
  mensaje dice «sin modelo», pero el equipo huérfano sigue ahí.
- `inventory_balances.stock_id` es **`CASCADE`**: borrar un **material** borra sus saldos por
  custodio **sin aviso**. Los metros que tenía cada técnico desaparecen, y el kardex
  (`inventory_movements.stock_id` es `SET NULL`) queda con movimientos de un producto que ya no
  existe.

**Recomendación.** Que `destroy()` rechace con 422 un modelo que tenga equipos, saldos distintos de
cero o movimientos, y diga cuántos («Este modelo tiene 58 equipos en bodega: bórralos o dalos de
baja primero»), con el mismo criterio con que `InventoryDeviceController::destroy()` rechaza un
equipo instalado. Antes de activarlo, contar en producción cuántos equipos hay hoy con
`stock_id IS NULL` (son los huérfanos que ya existen) y decidir con cada ISP qué hacer con ellos.

### 🔴 P-139 · Un empleado desactivado sigue pudiendo iniciar sesión

Lo encontró la investigación del § 146. `UserController::destroy()` «desactiva» al empleado:
pone `status = false` y le cambia el **correo personal** (`email`) a `…_deleted_<timestamp>`.
Pero el login busca por **`email_tenant`**, que no cambia, y `AuthController::login()` no mira
`status`. Ningún middleware lo mira tampoco. El administrador ve «Usuario desactivado
correctamente», pero el ex empleado sigue entrando con su usuario y su contraseña, con los
permisos de su rol.

Desde 1.6.1, dar de alta a otro empleado con ese mismo usuario sí le quita el usuario al
desactivado. Eso cubre solo el caso de reutilizar el usuario: no cierra el acceso en general.

**Recomendación.** Rechazar el login de `status = false` con el mismo 401 genérico, y además
revocar sus tokens de Sanctum al desactivarlo. Antes, comprobar en producción quién tiene
`status = false` y aún inicia sesión (`last_access` posterior a la desactivación). Además del
personal pueden aparecer clientes del portal, y hay que decidir si un cliente retirado debe
seguir viendo sus facturas.

### 📋 P-140 · `email_tenant` no es único en la base y hay usuarios de acceso repetidos

Lo encontró la investigación del § 146. La columna no tiene índice único ni índice sobre
`LOWER(email_tenant)`.

- **El alta de clientes autogenera `nombre.apellido@dominio` sin revisar si ya existe.** Dos
  «Juan Pérez» comparten usuario. Desde 1.6.1 el login los separa por contraseña. Si los dos
  tienen la misma contraseña, ninguno entra.
- **`StoreCustomerRequest` valida `unique:users,email_tenant` con el texto crudo**, que distingue
  mayúsculas, y el controlador lo pasa a minúsculas **después**. Un `Juan@…` escrito a mano pasa
  la validación aunque ya exista `juan@…`.
- **Cada login recorre la tabla entera** (`LOWER(email_tenant) = ?` sin índice). Con miles de
  clientes en `users` funciona, pero escala mal.

**Recomendación.** Contar en producción los duplicados
(`GROUP BY LOWER(email_tenant) HAVING COUNT(*) > 1`) y resolverlos con cada ISP. Después, crear un
índice único sobre `LOWER(email_tenant)` con una migración, que corre al desplegar.
Mientras tanto, que el alta de clientes agregue un sufijo numérico al autogenerar
(`juan.perez2@…`) en vez de repetir el usuario.

### 📋 P-141 · Un router RADIUS sólo ofrece planes PPPoE

Decisión del § 148 (piloto `PILOTO-AAA` de CNO): en un router RADIUS el formulario del cliente
ofrece los planes **PPPoE**, porque el backend trata RADIUS como PPPoE autenticado por el AAA
(`provisionRadius` exige credenciales PPPoE). Un ISP cuyo AAA autentique **HotSpot** no tendría
planes que elegir ni campos de usuario HotSpot. Hoy no hay ningún caso.

**Recomendación.** Si aparece, agregar al router RADIUS un campo «qué autentica el AAA»
(`pppoe` | `hotspot`) y que `planTypeForRouter()` y `provisionRadius()` lo lean. No antes.

### 📋 P-142 · En RADIUS se exige la contraseña PPPoE, pero la API no la publica

El formulario (y `provisionRadius`) exigen usuario **y contraseña** PPPoE en un router RADIUS,
como dice el Centro de Ayuda. Pero la API partner deja `pppoe_password` fuera del contrato a
propósito. El AAA recibe el usuario y no la contraseña, así que la contraseña vive en dos sitios
(ISPWatch y el AAA) que nadie concilia, y el ISP la carga dos veces.

**Recomendación.** Decisión de producto: o bien en RADIUS la contraseña pasa a ser opcional
(ISPWatch sólo guarda el usuario, que es lo que publica), o bien se documenta que la de ISPWatch
es sólo un dato de referencia. **No** publicar la contraseña por la API sin una revisión de
seguridad.

### 📋 P-143 · El campo «Failover» del router se guarda y nada lo usa

`router.failover` está en el formulario de Agregar/Editar Router, con un icono de ayuda y otro
de «recargar» que no hacen nada, y con la ayuda «Para usar esta función debes agregar las IP de
tus servidores». En el backend sólo aparece en la validación y en `$fillable`: ningún servicio lo
lee. Hasta el § 148, `RouterEdit.vue` decía además «servidores de **WispHub**».

**Recomendación.** Quitar el campo de los dos formularios (la columna puede quedar) o
implementar la función. No tenerlo a la vista prometiendo algo que no existe.

> **Mitigado en el § 155 (1.11.0):** los iconos muertos se quitaron y la ayuda ahora dice
> «Solo de referencia: ISPWatch todavía no lo usa». El campo sigue a la vista: la decisión de
> quitarlo o implementarlo sigue abierta.

### 📋 P-144 · «Suspender tras X facturas vencidas» acepta 0 y lo trata como 1

En la configuración de facturación del router el campo admite `0`, pero
`OverdueSuspensionService` usa `max(1, overdue_invoices)` y el resumen «Así queda el ciclo»
también dice 1. Es coherente, pero quien escribe 0 cree que configuró otra cosa (se vio en las
capturas de CNO del 2026-12-02).

**Recomendación.** `min="1"` en el campo y validación `min:1` en el backend, sin migración: los
0 guardados ya se comportan como 1.

### ✅ P-145 · Suspender/Activar muestra un aviso verde aunque el router haya fallado — **resuelta 2026-12-07**

> **Resuelta** (bitácora § 152). Con `success === false`, `Customers.vue` muestra un aviso amarillo
> con el motivo. Hizo falta tocar también el backend: el motivo que se mostraba era un genérico, y a
> veces el de la acción contraria.

`CustomerProfileController::suspend()` y `activate()` responden **200** con `success: false`
cuando el cambio quedó en la base de datos pero el router no lo aplicó («Cliente suspendido en
BD pero error en router: …»). `Customers.vue` no mira `success`: siempre muestra el aviso de
éxito, con el título «Cliente suspendido» y debajo el error. El operador ve verde y no sabe que
el cliente sigue navegando hasta que el reconciliador lo corte. Visto al revisar el corte manual
en RADIUS (§ 149), donde no aplica: ahí `success` es siempre `true`.

**Recomendación.** En `Customers.vue`, `success === false` ⇒ aviso de advertencia con el
mensaje del servidor. No hace falta tocar el backend.

### ✅ P-146 · Lo que hay que resolver antes de volver a encender WireGuard — **resuelta 2026-12-07**

> **Resuelta** (bitácora § 151). (1) *Verificar VPN* revisa el transporte efectivo: en WireGuard lee
> el `last-handshake` del peer, no toca `router.ip` y avisa si el router sigue discando también por
> L2TP. (2) La ficha del router muestra «Túnel con el central» y avisa cuando la columna y lo que
> usa ISPWatch no coinciden (`vpn_transport_effective` en `GET /api/routers/{id}`). (3)
> `php artisan vpn:wireguard-residue` lista lo que ISPWatch dejó en el CORE y, solo con `--apply`,
> retira lo suyo sin uso; nunca toca lo que no lleva su marca. **Correrlo y decidir el `--apply`
> le toca al operador del CORE.**

El 2026-12-07 WireGuard quedó apagado en ISPWatch (§ 150): en el CORE es de otro aplicativo
(Olterra). El código se conservó, pero tiene tres huecos que el caso de Tocaima destapó y que
hay que cerrar antes de `MIKROTIK_WIREGUARD_TRANSPORT=true`:

1. **«Verificar VPN» solo mira L2TP.** `VpnService::verifyConnection()` busca el
   `vpn_username` en `/ppp active` sin mirar el transporte. Con un router WireGuard muestra el
   estado de un `l2tp-client` sobrante («VPN ACTIVA») aunque el camino que se usa esté muerto,
   y reescribe `router.ip` (y `form.ip` en `RouterEdit.vue`) con la dirección L2TP. Debe leer
   el `last-handshake` del peer, como ya hace `vpn:verify-tunnels`.
2. **El transporte no se ve en ninguna pantalla.** `vpn_transport` solo vive en la base: nadie
   pudo ver que Tocaima estaba en WireGuard. Si se reactiva, mostrarlo en la ficha del router.
3. **Objetos `ISPWatch-WG` en el CORE.** En julio se creó en el CORE la interfaz `ISPWatch-WG`
   (UDP 13231, `172.18.<tenant>.1/24`) y un peer por router. En un CORE cuyo WireGuard es de
   otro aplicativo, hay que decidir si se quitan, a mano, en el CORE. ISPWatch ya no los toca.

### ✅ P-147 · El fallo de SSH dice «TCP reset» sin haberlo visto — **resuelta 2026-12-07**

> **Resuelta** (bitácora § 151). Ante `<connection failed>` el mensaje dice que RouterOS no explica
> la causa y manda a revisar, en orden: la dirección (`/ppp active print`), el puerto y el
> `available from`.

`DetectsSshExecFailures::sshExecConnectionFailureMessage()` trata todo lo que no sea
`action timed out` como «Algo respondió y rechazó la conexión (TCP reset)… casi siempre es el
PUERTO». RouterOS solo dice `<connection failed> <ip>:<puerto> (N)`, y el número entre
paréntesis (12, 47, 101, 140 en casos reales) no tiene un significado documentado. En Tocaima
(§ 150) la causa real era otra: ISPWatch marcaba a una dirección que no era suya.

**Recomendación.** Decir «la conexión falló» sin afirmar el reset, y poner primero en la lista
de causas «¿es esta la dirección correcta del router?».

### 📋 P-148 · Los scripts de L2TP y WireGuard se borran la regla de gestión el uno al otro

Los dos scripts del router crean la regla de entrada que deja pasar al CORE con el mismo
comentario, `ISPWatch-CORE-MGMT`, y los dos empiezan con `remove [find comment="ISPWatch-CORE-MGMT"]`.
Cada uno pone la red de **su** túnel: L2TP `172.16.<tenant>.0/24`, WireGuard `172.18.<tenant>.0/24`.
Aplicar uno borra la regla del otro. Lo mismo con el *watchdog* `ISPWatch-VPN-Watchdog`: el de
WireGuard vigila `172.18.<tenant>.1` y reinicia una interfaz WireGuard.

Se encontró revisando Tocaima (§ 152), aunque allí la causa resultó otra (el router rechazaba la
clave). El mecanismo es este: si un router tuvo el script de WireGuard y vuelve a L2TP, la regla
sigue aceptando solo `172.18.<tenant>.0/24`, el CORE llega desde `172.16.<tenant>.1` y el *drop* del
propio router lo descarta: túnel arriba, cortes y reconexiones en *timeout*.

Con WireGuard apagado (§ 150) ISPWatch solo genera el de L2TP, y re-aplicarlo deja la regla bien.
El riesgo es para **cualquier router que haya tenido el script de WireGuard**: queda sin gestión
hasta que alguien re-aplique el de L2TP o agregue la regla a mano.

**Recomendación.** (1) Antes de volver a encender WireGuard, que cada transporte use su propio
comentario o que la regla acepte las dos redes. (2) Que `router:probe-overlay` (o *Verificar VPN*)
lea las reglas `ISPWatch-CORE-MGMT` del router y avise si ninguna cubre la red del túnel que se usa.

### 📋 P-149 · Un router que calla o cierra la conexión se lee como éxito

`MikroTikApiProtocol::readUntilDoneWithError()` devuelve «sin error» tras 100 lecturas vacías, y
`readAllRecords()` devuelve `[]` si el equipo no contesta. Arriba eso se lee como «corte aplicado»
o «ya estaba activo». Encontrado en KAN-128, parte B (§ 153).

En la **reconexión** ya no pasa con un router **mudo**: al vencer el plazo se lanza una excepción.
Sigue pasando:
- en los **cortes**, que no llevan plazo (y que esa tarea no podía tocar);
- en cualquiera de los dos si el equipo **cierra** la conexión a mitad de la respuesta.

**Recomendación.** Que las dos lecturas distingan «llegó `!done`» de «se acabó», como ya hace
`readAllRecordsWithStatus()` con `connection_closed`, y que el corte y la reconexión traten lo
segundo como fallo.

### 📋 P-150 · Con varios routers caídos, el reconciliador atiende dos clientes por corrida

La corrida de `billing:reconcile-reconnections` dura como mucho 200 s y cada intento contra un
router mudo gasta 90 s. Si se cae un router con 30 clientes pendientes, cada pasada intenta dos y
los demás esperan turno (§ 153). Nadie se pierde, porque lo intentado entra en backoff, pero un
cliente de **otro** router sano puede esperar detrás de ellos.

**Recomendación.** Tras el primer agotamiento por tiempo contra un router, saltar sus demás
clientes en esa corrida.

### 📋 P-151 · El incidente masivo restablece a sus asociados sin avisarles

Cuando un masivo se restablece, sus tickets asociados pasan a *Servicio restablecido* (§ 154) pero
**no sale correo a esos clientes**: son tantos envíos como asociados, dentro de la petición del
operador. El arrastre también es síncrono, un guardado y dos eventos por ticket: con decenas no se
nota; con cientos, la petición tardaría. (Era P-111 en `develop`.)

**Recomendación.** Cuando el ISP lo pida, encolar el arrastre y sus correos. Antes hace falta que
los trabajos en cola corran en producción.

### 📋 P-152 · Las modalidades STR y STN no se calculan

El § 6 de la Solicitud Maestra nombra cinco modalidades. ISPWatch captura individual y masivo, y
«asociado» se deduce del vínculo; «reabierto» (STR) y «sin falla confirmada» (STN) no se muestran
ni se exportan, a la espera de **D-04**. (Era P-112 en `develop`.)

**Recomendación.** Cuando el cliente decida si son campo, cálculo o etiqueta: STR sale de los
eventos de reapertura, y STN del resultado de cierre. No hace falta tocar el modelo.

### 📋 P-153 · Los minutos-cliente cuentan desde que se radica el masivo, no desde la caída

La duración va del radicado del incidente a su restablecimiento (§ 154). Si se radica 40 minutos
después de la caída, esos 40 minutos no cuentan. Tampoco se puede registrar un restablecimiento
anterior al momento en que alguien lo marcó. (Era P-114 en `develop`.)

**Recomendación.** Preguntar al cliente si quiere inicio y fin de la afectación editables y
auditados. `TicketIncidentService::afectacion()` y `totalesDeAfectacion()` son los dos sitios.

### 📋 P-154 · La cola de tickets y Estadísticas desbordan en el celular

A 390 px la cola mide 852 px de ancho y Estadísticas 575. El `<main>` de `DefaultLayout.vue` es un
elemento flexible sin `min-w-0`: crece con su contenido, y las pestañas y tablas que deberían
desplazarse por dentro empujan la página. Es anterior a § 154; se encontró midiéndolo.

La comprobación de `tickets-simplificados.mjs` no lo ve: emula `mobile: true`, y ahí una página que
desborda agranda también `innerWidth`, así que compararlos da siempre bien.

**Recomendación.** `min-w-0` en ese `<main>`, revisando las demás pantallas porque el layout es
común, y medir contra 390 con `mobile: false`.

### 📋 P-155 · Sin «Tickets · ver historial», abrir cualquier ticket muestra «No tienes permiso»

`SupportDetail.vue` pide el historial siempre, aunque la pestaña esté oculta para ese rol. El 403
dispara el aviso rojo global, encima del ticket. Es anterior a § 154.

**Recomendación.** Que `cargarHistorial()` no pida nada si `canViewHistory` es falso.

### ✅ P-156 · El script del central no abría «Available From» de SSH y API

El script L2TP/WireGuard aceptaba al central en el **firewall** (`ISPWatch-CORE-MGMT`), pero no
en `/ip service`. Un ISP que restringe *Available From* del SSH a sus redes deja fuera al central
aunque el firewall lo acepte: RouterOS corta la conexión antes de pedir la clave y el CORE solo ve
`<connection failed>`. Fue CORE_TOCAIMA el 2026-12-09: el SSH aceptaba siete redes, ninguna la del
túnel (172.16.16.0/24). El script tampoco respetaba `puerto_ssh` / `puerto_api`: los devolvía a
22 y 8728.

**Resuelta el 2026-12-10 (§ 155, 1.11.0).** `VpnService::managementServicesBlock()` suma la red
del túnel a *Available From* de `ssh` y `api` cuando la lista está restringida (vacía = no la
toca), lee `available-from` o `address` según la versión y escribe con `:parse`. Los puertos
salen de la ficha. Probado: el texto generado (`VpnScriptTest`). **No probado en un RouterOS
real**: la primera vez que se pegue en un equipo v6 y en uno v7, mirar `/log` por «Available From».

### 📋 P-157 · «Nuevo router» crea la configuración de facturación aunque el interruptor esté apagado

`RouterAdd.vue` manda siempre `billing` en el alta (antes y después del § 155), así que
`RouterController::store` crea una fila de `billing` con los días vacíos aunque el operador haya
dejado **Facturar este router** apagado. Al abrir *Editar router*, el interruptor aparece
encendido. No factura nada, porque sin días no hay evento, pero confunde.

**Por qué no se tocó en el § 155.** No mandar `billing` deja al router **sin** fila de facturación,
que no es lo mismo que una fila con los días vacíos. Hay que revisar antes qué leen
`billing:verify-monthly`, el tope de facturación y el alta de clientes cuando
`billing_router_id` es `NULL`.

**Recomendación.** Revisar esos lectores y, si toleran el `NULL`, mandar `billing` solo con el
interruptor encendido.

### 📋 P-158 · El código no tiene formateador: Pint está instalado pero nadie lo corre

Visto al instalar Laravel Boost (bitácora § 156). `laravel/pint` está en `require-dev`, pero no
hay `pint.json` ni paso en el CI, y `vendor/bin/pint --test` falla en casi todo `app/`
(espaciado de operadores, `! $x`, imports desordenados, líneas en blanco). Cada quien formatea
a su manera, y un agente que «arregla el estilo» de un archivo mezcla cientos de líneas de
formato con el cambio real. Por eso la guía `pint/core` de Boost está excluida en
`config/boost.php`.

**Recomendación.** Decidir en equipo si se adopta. Si sí: un `pint.json` con el preset
elegido, **un solo PR** que formatee todo el repositorio sin otros cambios (y su hash en
`.git-blame-ignore-revs`, para que `git blame` lo salte), un paso `pint --test` en el CI y
quitar `pint/core` de las exclusiones de Boost. Mientras no se decida: no formatear archivos
enteros en un PR de trabajo.

### 📋 P-159 · `main` no tiene reglas de protección

Cada merge a `main` despliega y migra producción, y hoy nada impide un push directo o mergear con el
CI en rojo. Es lo que el flujo `develop` quería resolver y no resolvió (bitácora § 158).

**Recomendación.** No es código: se configura en **GitHub → Settings → Rules**. Exigir PR, los dos
trabajos de `tests.yml` en verde y la **revisión del otro desarrollador** en los PR con migraciones o
que cambien métricas. GitHub no distingue por sí solo esos PR: se puede pedir revisión siempre, o
marcar `database/migrations/` y los servicios de métricas en un `CODEOWNERS`.

### 📋 P-160 · Secretos en el historial público

El repositorio es **público** y su historial conserva credenciales que ya se quitaron del árbol: las
del `deploy.template.yaml` anterior (C-1) y un token de API que estuvo en `.claude/settings.json`
(KAN-129). Borrarlas del árbol no las protege, y reescribir el historial tampoco: puede haber clones.

**Recomendación.** Dar todo por filtrado y **rotarlo o revocarlo**
([`RUNBOOK_ROTACION_SECRETOS.md`](RUNBOOK_ROTACION_SECRETOS.md)). Añadir un escáner (gitleaks) al CI
y valorar si el repositorio tiene que ser público.

### 📋 P-161 · Confirmar que el componente web instala sin dependencias de desarrollo

Worker, planificador y job `migrate` declaran `composer install --no-dev`; el servicio web no declara
`build_command` y usa el del buildpack. Uno propio puede reemplazarlo y dejar el panel sin
`vite build`.

**Recomendación.** Confirmar en el log de build del componente web que composer corre con `--no-dev`;
si no, añadir el `build_command` incluyendo el build de Vite.

## 8. Tabla consolidada

> **Dos avisos antes de usar esta tabla como índice.**
>
> **Hay identificadores repetidos.** Existen dos `P-9`, dos `P-10`, dos `P-11`, dos `P-13`,
> dos `P-14`, dos `P-21`, dos `P-23` y dos `P-45`, cada par sobre temas distintos. **No se
> renumeraron a propósito**: hay seguimiento externo que ya cita estos códigos y cambiarlos
> rompería esas referencias. Se distinguen aquí con un calificativo en cursiva —*(router)*,
> *(finanzas)*, *(S3)*, *(inventario)*— y buscando por el título, nunca sólo por el código.
>
> **Puesta al día el 2026-09-09.** La tabla llegaba sólo hasta P-21 y omitía la mitad del
> registro, incluidas las dos entradas más graves. Ahora cubre todo el § 7.

| ID | Problema | Impacto | Prioridad | Estado |
|---|---|---|---|---|
| **C-1** | Credenciales de producción en texto plano en el repositorio | Compromiso total: BD, CORE MikroTik, SMTP, Supabase | 🔴 Crítica | ✅ Repo limpio · 🔧 **falta rotar** |
| **C-2** | Sin componente que ejecute `schedule:run` | No se factura, no se recuerda, no se corta | 🔴 Crítica | ✅ Definido · 🔧 **falta desplegar** |
| ~~C-3~~ | ~~`cut_type` vacía~~ | — | — | ❌ **Falso positivo** → M-10 |
| ~~C-4~~ | ~~Migración pendiente~~ | — | — | ❌ **Ya estaba aplicada** |
| **A-1** | `apiResource` sin permisos | Cualquier autenticado podía borrar clientes y routers | 🟠 Alta | ✅ Resuelto (42 tests) |
| **A-2** | Sin `throttle` en la API | Enumeración, DoS, agotamiento del pool SSH del CORE | 🟠 Alta | ✅ Resuelto |
| **A-3** | Credenciales de red en texto plano en BD | Un volcado entrega el control de la red | 🟠 Alta | ✅ Código listo · 🔧 **falta migrar** |
| **A-4** | El store no replicaba el bypass de admin | Administradores bloqueados en el frontend | 🟠 Alta | ✅ Resuelto |
| **A-5** | CSP con `unsafe-inline`, `unsafe-eval` y `unpkg` | Protección XSS mermada | 🟠 Alta | ✅ Resuelto y verificado |
| **A-6** | `users.permissions` columna muerta | Permisos individuales sin efecto, en silencio | 🟠 Alta | ✅ Resuelto |
| **A-7** | Catálogo y roles podían divergir | Cada permiso nuevo exigía backfill manual | 🟠 Alta | ✅ Resuelto (`permissions:sync`) |
| **M-1** | Cobertura desequilibrada | Regresiones no detectadas | 🟡 Media | ✅ +49 tests, +10 rescatados |
| **M-2** | Tests sólo en SQLite | Fallos que sólo aparecen en producción | 🟡 Media | ✅ CI con PostgreSQL |
| **M-3** | `LIKE` sensible a mayúsculas (y `ilike` a pelo) | Búsquedas que no encuentran o que revientan | 🟡 Media | ✅ Macros `whereLike` |
| **M-4** | `inventory_stock.desc` de tipo `date` | Campo inutilizable | 🟡 Media | ✅ Migración |
| **M-5** | FK duplicada en `service_plan.tenant_id` | Borrado ambiguo | 🟡 Media | ✅ Migración |
| **M-6** | `ON DELETE` inconsistente | Borrar un tenant fallaba | 🟡 Media | ✅ Migración |
| **M-7** | Faltaban índices en tablas recorridas cada hora | Degradación al crecer | 🟡 Media | ✅ Migración |
| **M-8** | Unicidad de IP sólo en el controlador | Importaciones podían duplicar IPs | 🟡 Media | ✅ Índice único parcial |
| **M-9** | Cuatro tablas muertas | Ruido en el esquema | 🟡 Media | ✅ Migración con salvaguarda |
| **M-10** | `cut_type` comparado por nombre literal | Una tilde deja de cortar, sin error | 🟡 Media | ✅ Constantes + `matches()` |
| **B-1** | `audit_logs` nunca invocado | Sin trazabilidad de acciones sensibles | 🟢 Baja | ✅ 4 acciones instrumentadas |
| **B-2** | `.env.testing` versionado | Higiene | 🟢 Baja | ✅ Destrackeado |
| **B-3** | Parámetro `tenant` residual en axios | Induce a error | 🟢 Baja | ✅ Eliminado |
| **B-4** | Nombres de tabla mezclados | Confusión | 🟢 Baja | ✅ Documentado |
| **B-5** | Documentación desincronizada | Decisiones sobre información falsa | 🟢 Baja | ✅ Resuelto |
| **B-6** | Restos de Livewire/Volt | Código y 19 tests muertos | 🟢 Baja | ✅ Eliminados + test real |
| **P-1** | Falta `delete_clients` | Borrado de cliente demasiado laxo | 🟡 Media | ✅ Resuelto 2026-08-31 (`delete_customers`, solo admin) |
| **P-2** | Contraseñas de router en la respuesta JSON | Exposición innecesaria | 🟡 Media | 📋 Pendiente (frontend) |
| **P-1** | Falta `delete_clients` | Borrado de cliente demasiado laxo | 🟡 Media | 📋 Pendiente |
| **P-2** | Contraseñas de router en la respuesta JSON | Exposición innecesaria | 🟡 Media | ✅ Resuelto 2026-10-05 (KAN-45, incluye `wg_private_key`) |
| **P-3** | Placeholder de otro tipo de documento se blanquea sin avisar | Tickets de soporte confusos ("no aparece mi tabla") | 🟢 Baja | ✅ Resuelto 2026-08-06 (`kind: wrong_type`) |
| **P-4** | Modo avanzado sin editor visual ni protección contra typos | Mismo síntoma que P-3, más fácil de gatillar | 🟢 Baja | ✅ Resuelto 2026-08-06 (`TemplateDiagnostics` + `HtmlDocumentEditor`) |
| **P-5** | Modo avanzado no permite `background-image` vía CSS | Limitación de diseño, no de seguridad | 🟢 Baja | 📋 Pendiente (por diseño, con alternativa propuesta) |
| **P-6** | `APP_KEY` local no desencripta campos `encrypted` sincronizados desde producción | Router passwords, WireGuard keys, PPPoE passwords y Maps key ilegibles en dev; tumbaba `GET /tenants/{id}` entero | 🟡 Media | ✅ Aislado en `TenantController` · 📋 Confirmar `APP_KEY` real de App Platform pendiente |
| **P-7** | Whitelist de contrato sin departamento/ciudad del cliente | Plantillas migradas de WispHub no pueden mostrar `{{cliente.localidad}}`/`{{cliente.ciudad}}` | 🟢 Baja | ✅ Resuelto 2026-08-05 (`cliente.ciudad` + `cliente.departamento`) |
| **P-8** | dompdf recorta el contenido de una celda de tabla más alta que una página | **Pérdida silenciosa de texto legal** en el PDF firmado (~1.800 caracteres medidos), además de páginas en blanco | 🟠 Alta | 🟡 Aviso en vista previa hecho (KAN-60) · la causa sigue (P-15) |
| **P-9** | Documentos anteriores al paso a S3 con enlace roto e indistinguibles de los buenos | El usuario ve la tarjeta y el enlace falla; soporte no puede separar "se perdió en la migración" de "el almacenamiento está caído" | 🟡 Media | 🟡 Auditoría lista (KAN-62) · falta decidir: purgar o marcar en la interfaz |
| **P-10** *(router)* | Eliminar un cliente no lo saca del router | Fuga de ingreso silenciosa: sigue navegando y ya no aparece en ninguna lista | 🟠 Alta | ✅ Resuelto por P-16 (2026-08-06) |
| **P-11** | `$monthlyRevenue` calculado y nunca usado en el Dashboard | Consulta agregada inútil por petición; ambigüedad sobre qué mide la tarjeta | 🟢 Baja | 📋 Pendiente (decisión de producto) |
| **P-12** | El Centro de Ayuda no tiene forma sancionada de publicarse, y el seeder borra todo antes de sembrar | El manual en la app se queda viejo; y en cuanto alguien edite un artículo desde la UI, el próximo seed lo destruye | 🟡 Media | ✅ Resuelto 2026-10-05 (seeder upsert, KAN-75; las migraciones con huella ya publicaban) |
| **P-13** | Migrar una plantilla de otro sistema no tiene ayuda en la app | Los marcadores de WispHub se blanquean en silencio; el usuario ve HTML correcto con datos vacíos y no sabe por qué | 🟡 Media | ✅ Resuelto 2026-08-06 (`TemplateDiagnostics`) |
| **P-14** | Los mocks de dompdf se rompen con cada método nuevo del wrapper | Un cambio de una línea en `TemplateRenderer` tumba 14 pruebas con un error que señala el archivo equivocado | 🟢 Baja | ✅ Resuelto 2026-10-05 (`fakePdf()`, KAN-65) |
| **P-15** | La vista previa nunca será idéntica al PDF mientras el motor sea dompdf | `float`/`position`/flexbox divergen y dompdf no lee las fuentes del sistema; la paridad exacta exige un navegador headless | 🟡 Media | 📋 Mitigado 2026-08-06 (panel con el PDF real + avisos); el motor sigue pendiente |
| **P-16** | Borrar un cliente deja archivos en S3, config en el router y filas huérfanas | El cliente borrado **sigue navegando**; contratos y fotos quedan en el bucket para siempre | 🔴 Alta | ✅ Resuelto 2026-08-06 (`CustomerDeletionService`) |
| **P-17** | La hoja de instalación no captura el puerto NAP ni el modo fibra | En fibra, el puerto de la caja se digita a mano en el alta y la OLT se deduce subiendo por `parent_id` | 🟢 Baja | 📋 Pendiente |
| **P-18** | Las plantillas guardadas antes del 2026-08-06 perdieron sus reglas `body`/`html` | El sanitizer las descartaba en silencio y sólo se guarda el HTML ya saneado: el original no existe | 🟡 Media | 📋 Pendiente (hay que repegar el HTML; sin migración posible) |
| **P-19** | Inventario con custodia: tres cabos sueltos (cambio de `is_serialized` sin validar, saldos huérfanos sin pantalla, importación por rango de `id`) | Existencias que dejan de poder contarse; saldos invisibles | 🟡 Media | ✅ Resuelto 2026-09-10 |
| **P-20** | La allowlist de IPs de las llaves de API es falsificable por cabecera | Con una llave filtrada, `X-Forwarded-For` salta la restricción por IP | 🟡 Media | 📋 Documentado · el token sigue siendo el secreto primario |
| **P-21** | El resto de los managers MikroTik siguen con 15 s para el `ssh-exec` anidado | Contra routers lentos, cortes y altas se reportan fallidos aunque habrían funcionado con más espera | 🟡 Media | 📋 Pendiente · el falso éxito por truncamiento **sí** quedó cerrado |
| **P-0** | Devolver saldo al borrar una factura no des-consume el `earned` de origen | El error siempre favorece al cliente, nunca al ISP | 🟢 Baja | 📋 Deuda aceptada |
| **P-00** | 91 clientes con dinero recibido que no respalda ninguna factura ni saldo | **$5.709.350 sin respaldo en producción** (corte 2026-08-13) | 🔴 Crítica | 📋 Pendiente · caso por caso, nunca en bloque |
| **P-9** *(finanzas)* | Deuda restante de la auditoría de Finanzas | Búsqueda sin índice; 3 componentes muertos; fuga de blobs en 13 sitios | 🟢 Baja | 🟡 Punto 3 hecho (KAN-52) · faltan índice de búsqueda y componentes muertos |
| **P-10** *(arrastre)* | La factura de excepción no cobra el arrastre pendiente | Plata que se deja de cobrar sin que nadie se entere | 🟡 Media | 📋 Decidir al primer caso real |
| **P-11** *(generate-tenant)* | `billing:generate-tenant` es una segunda ruta de facturación | Todo lo nuevo hay que replicarlo a mano; el error no da señal | 🟡 Media | 📋 Pendiente · borrarlo o delegar |
| **P-22** | Del vocabulario del ticket sólo faltan los códigos de subcausa | Las subcausas no son seleccionables | 🟡 Media | 🟡 Parcial · sembrado 2026-08-21; falta **D-06** |
| **P-21** *(catálogos)* | Un tenant puede pisar un código de catálogo global | El integrador no sabría si `sin_senal` es global o del ISP | 🟡 Media | 📋 Pendiente · se activa con la pantalla de administración |
| **P-23** *(R3)* | Falta la R3 de `support_ticket` | — | — | ✅ Resuelto 2026-08-15 · entrada contradictoria |
| **P-24** | La pantalla de catálogos tendrá que vaciar la caché | Editar y releer en la misma petición devuelve el valor viejo | 🟢 Baja | 📋 Nota anticipada |
| **P-25** | El Mapa reencuadra la cámara en cada cambio de capa | Pierde el acercamiento hecho a mano | 🟡 Media | 🟡 Capas ya no reencuadran (KAN-78) · falta acotar los `bounds` al filtro |
| **P-26** | El script de provisión no abre ICMP desde la red de gestión | El sondeo de alcanzabilidad no puede concluir nada | 🟡 Media | 🟡 En el generador (KAN-56) · la flota la recibe al re-aplicar |
| **P-27** | `router.firmware_version` admite tres formatos | Ambiguo por naturaleza; ya no hay bug | 🟢 Baja | 📋 Deuda documentada |
| **P-28** | Un router sin día de facturación no factura a nadie y la auditoría calla | Se descubre cliente por cliente, un mes tarde | 🟠 Alta | 📋 Pendiente |
| **P-29** | No hay reconciliador que reintente un `UNSUSPEND` fallido | **El cliente paga y se queda sin servicio**; nada lo reintenta | 🟠 Alta | ✅ Resuelto 2026-10-05 (`billing:reconcile-reconnections`, KAN-53) |
| **P-30** | La API partner responde 302 en vez de 401 sin `Accept` | De los errores más caros de diagnosticar para un integrador | 🟡 Media | ✅ Resuelto 2026-09-21 (401 JSON bajo `api/*`) |
| **P-31** | `/customers` devuelve fechas en otro formato | Rompería a quien ya consume el contrato | 🟢 Baja | 📋 Deuda aceptada · unificar en una `v2` |
| **P-33** | «Estado del Sistema: Operativo» no comprueba nada | Texto fijo; entrena a la gente a no mirarlo | 🟡 Media | ✅ Resuelto 2026-10-05 (latido real, KAN-68) |
| **P-34** | El tag de git es el único eslabón que nada verifica | Creer que `v1.0.0` es lo último con tres versiones encima | 🟢 Baja | 📋 Pendiente |
| **P-35** | El tenant operador de las llaves de API no existe | El camino centralizado de emisión **es inalcanzable**; no falla, desaparece | 🟠 Alta | 🟡 Aviso al superadmin hecho (KAN-38) · falta definir la variable en producción |
| **P-36** | Clases de formulario copiadas 7 veces; `@tailwindcss/forms` sin activar | Campos sin estilo en cada componente nuevo, sin ninguna señal | 🟢 Baja | 📋 Pendiente |
| **P-37** | El 403 de allowlist no dice qué IP llegó, y el remedio no funciona | Obliga a revocar la llave y emitir otra | 🟠 Alta | ✅ Resuelto 2026-10-05 (`your_ip`, KAN-39) · la allowlist editable sigue por decidir |
| **P-38** | El origen de DigitalOcean acepta tráfico sin pasar por Cloudflare | `CF-Connecting-IP` suplantable; rompe todo control por IP | 🔴 Crítica | 📋 Pendiente · confirmar si el origen es alcanzable |
| **P-FK-1** | El borrado de un router se protege en la app, no en el esquema | Un `DELETE` por SQL directo deja clientes huérfanos | 🟡 Media | ✅ Resuelto 2026-10-05 (RESTRICT en PostgreSQL, KAN-55) · migración sin aplicar en producción |
| **P-MON-1** | No había centinela externo sobre `/health` | Quince horas de caída sin una sola alerta | 🔴 Crítica | 🟡 UptimeRobot activo; falta cuenta de Healthchecks.io y `MEM_UTILIZATION` |
| **P-PROC-1** | El planificador corre de fondo dentro del `worker` | Si muere, el contenedor sigue «sano» y se para el ciclo de negocio | 🟠 Alta | 🟡 Mitigado por el latido; falta separar el componente |
| **P-DEPLOY-1** | `migrate --force` corría al arrancar el contenedor | Tumbó el despliegue del 2026-09-10 con un error que no menciona la base de datos; el rollback revierte también las variables corregidas | 🔴 Crítica | 🟡 Resuelto en la plantilla (job `PRE_DEPLOY`); **falta aplicar** |
| **P-SECRET-1** | Un secreto vivía en tres sitios | Causa mecánica de que la caída durase quince horas | 🟢 Baja | 🟡 Resuelto en la plantilla; **falta aplicar** |
| **P-ENV-1** | Desarrollo y producción comparten la misma base | Credenciales de producción en cada portátil; origen de la cadena | 🔴 Crítica | 📋 Pendiente · staging con base propia |
| **P-RLS-1** | La frontera entre tenants es 100 % de aplicación | Si una consulta olvida el filtro, Postgres obedece | 🔴 Crítica | 📋 Pendiente · RLS con `FORCE` y rol sin `BYPASSRLS` |
| **P-RLS-2** | `Billing` sin global scope hasta verificar el backfill | Activarlo antes de tiempo **pararía la facturación** | 🟡 Media | 📋 Pendiente · comprobar que no queden NULL |
| **P-KEYS-1** | Riesgo residual del auto-servicio de llaves | Sin aviso de vencimiento, la integración se cae de golpe | 🟡 Media | 🟡 `api-keys:expiring` hecho (KAN-43) · falta el aviso de llaves sin uso |
| **P-RADIUS-1** | El snapshot de respaldo puede reconectar a un cortado reciente | Ventana de 5 min a favor de la continuidad del servicio | 🟡 Media | 📋 Deuda aceptada |
| **P-RADIUS-2** | Doble contabilidad de tráfico sin fuente autoritativa | Dos números distintos en dos pantallas de la misma app | 🟡 Media | 📋 Decisión de producto |
| **P-RADIUS-3** | No existe política de «no enviar factura» por router/grupo | Aviso duplicado en un grupo facturado por otra plataforma | 🟡 Media | 📋 Pendiente |
| **P-RADIUS-4** | El formulario del router exige IP, credenciales y firmware que el modo RADIUS nunca usa | Obliga a inventar datos para usar un router como agrupador lógico | 🟡 Media | ✅ Resuelto 2026-10-05 (KAN-102) |
| **P-39** | Nada impide que un `php artisan migrate` local escriba en producción: la salvaguarda vive sólo en la suite de pruebas y `DB_SCHEMA` resuelve a `public` por defecto | Ocurrió el 2026-08-21 y se revirtió el mismo día; con FKs `ON DELETE RESTRICT` ya en uso, la próxima vez podría no ser reversible | 🔴 Alta | ✅ Resuelto 2026-09-21 (`ProductionDatabaseGuard` + `DB_SCHEMA` sin valor por defecto) |
| **P-40** | `SectorialPhoto` sirve archivos por `asset('storage/…')`: URL pública sobre un disco efímero y sin `storage:link` | Las fotos no cargan tras cada despliegue y son legibles sin sesión por quien acierte la ruta | 🟠 Alta | ✅ Resuelto 2026-10-05 (KAN-96) · queda el logo de tenant en `public` |
| **P-41** | El catch-all del SPA responde 200 con HTML a rutas de `/api` inexistentes | Un integrador que pida una ruta mal escrita recibe HTML y código 200 en vez de un 404 JSON | 🟡 Media | ✅ Resuelto 2026-09-21 (fallback propio bajo `api/*`) |
| **P-52** | `ticket_close_override` no se repartió a ningún rol: el cierre especial es inalcanzable | Un ticket sin causa confirmada no se puede cerrar por ninguna vía hasta que alguien marque el permiso | 🟠 Media | 📋 Pendiente · **decisión del cliente**: a qué rol se le da (§ 18 lo sitúa en el Supervisor) |
| **P-50** | Cinco de las diez reglas de cierre del § 15 no son exigibles: faltan infraestructura «no aplica», validación del cliente separada de la restauración técnica y el seguimiento de solución temporal / pendiente de tercero | Un ticket puede cerrarse con menos evidencia de la que el requerimiento pide; **F1-10 queda parcial** | 🟠 Media | 🟡 **Parcial**: la regla 5 (prueba final o justificación) quedó cubierta por el **PR F2** el 2026-09-25 |
| **P-51** | La matriz de transiciones vive en PHP, no en base de datos | Cambiar una transición exige desplegar. Deliberado mientras D-13 siga sin resolver | 🟢 Baja | 📋 Aceptada a conciencia (2026-09-19) |
| **P-54** | La reconexión al pagar abre dos sesiones SSH dentro de la petición, y el recaudo no avisa de pagos repetidos | Con un router lento vuelve el 504 del mostrador, y sin idempotencia eso es dinero cobrado dos veces | 🟠 Alta | ✅ Resuelto: parte A (idempotencia + aviso) el 2026-11-30 (§ 139) y parte B (reconexión con plazo de 18 s) el 2026-12-09 (§ 153). El aviso no es atómico, a conciencia |
| **P-55** | El `unique(device_id)` de `installation_equipment` («un equipo, una casa») quedaria con un agujero al registrar equipos instalados desde un ticket | Un mismo equipo fisico podria figurar instalado en una casa y entregado en otra sin que nada lo impida | 🟠 Media | ✅ **Resuelto 2026-09-24** (§ 78): el unique se relajo a indice normal y el invariante paso a `inventory_device.status` + `customer_id`, que es UNA fila por aparato, comprobado en las CUATRO rutas que pueden dejar un equipo en un cliente |
| **P-56** | `SupportEdit.vue` sigue eligiendo tecnico filtrando la lista por NOMBRE de rol (`'técnico' \|\| 'tecnico'`) | Un tenant que llame «Campo» a su rol tecnico se queda sin candidatos, y la pantalla no explica por que | 🟡 Baja | ✅ **Resuelto 2026-11-23 (§ 129)**: Crear, Editar y el filtro de la lista toman «técnico» de `can_intervene` (`ticket_intervene` efectivo) que calcula `GET /support/staff-options`; el nombre del rol ya no cuenta |
| **P-58** | Borrar un equipo del inventario deja sin serial su linea historica de `installation_equipment` (`device_id` es `SET NULL`) | La hoja de aquella instalacion conserva marca y modelo pero pierde el serial; el kardex si lo conserva congelado. En `ticket_equipment` esto SI se frena, y la asimetria es consciente | 🟡 Baja | 📋 Pendiente · decidir si el guard de borrado se extiende a `installation_equipment` o si el serial se congela en la linea, como ya hace el kardex |
| **P-59** | Los estados de `customer_installations` se teclean como cadena suelta, y la columna es un `enum` en castellano (`pendiente`/`completada`/`cancelada`) mientras `payments.status` es en ingles (`completed`) | SQLite no hace cumplir el enum y PostgreSQL si: un valor mal escrito pasa la suite en local y solo revienta en el job de Postgres. Ya ocurrio al adaptar el PR F3 | 🟡 Baja | 📋 Pendiente · constantes o enum respaldado en `CustomerInstallation` y usarlas en codigo y pruebas. Ver trampa #63 |
| **P-61** | `payment_methods` admite nombres repetidos por tenant (sin índice único; el auto-sembrado no tiene candado) | Un pago registrado por texto con un nombre repetido no se enlaza a ninguna forma de pago y queda como «histórico» | 🟡 Media | 📋 Pendiente · reportar y fusionar duplicados, luego índice único |
| **P-62** | `POST /billing/payments` tomaba `tenant_id` del cuerpo y validaba `customer_id` sin tenant | Un usuario con `view_billing` podia crear un pago en otro tenant | 🔴 Alta | ✅ **Resuelta 2026-09-29 (KAN-110, § 81)**: el tenant se sella desde la sesion y `customer_id` se valida acotado; guardia adicional en `BillingService` |
| **P-63** | Pagos registrados con un nombre que se renombró antes de KAN-109 (y los `cash` de la API) quedan sin enlace | Siguen fuera del filtro por forma de pago; su texto se conserva | 🟡 Media | 📋 Pendiente · dimensionar con `payments:link-methods`; el mapeo es decisión del ISP |
| **P-64** | `customer_installations.payment_method` sigue siendo texto, y el orden por Método usa el texto de registro | Cosmético: la orden muestra el nombre viejo tras un renombrado | 🟢 Baja | 📋 Pendiente |
| **P-65** | `POST /billing/invoices` (`BillingController::store`) repite el patron de P-62: `tenant_id` requerido desde el cuerpo, `customer_id` con `exists:users,id` sin acotar, y `Invoice::create($data)` con el tenant recibido | Un usuario con permiso de facturacion puede crear una factura en otro operador, a nombre de un cliente ajeno | 🔴 Alta | 📋 Pendiente · detectado en KAN-110 y **deliberadamente fuera de ese PR** para no mezclar dos riesgos; merece tarjeta propia |
| **P-66** | `updateCreditBalance` y `getCustomerBalance` resuelven `CustomerProfile::where('user_id', …)` y `CustomerProfile` no lleva scope de tenant | El saldo a favor de un cliente de otro operador podria leerse o ajustarse conociendo su `user_id` | 🟠 Media | 📋 Pendiente · detectado en el barrido de KAN-110; falta confirmar si alguna otra capa lo acota |
| **P-67** | El inventario aceptaba bodegas y personas de OTRO tenant como custodio: retiro desde el ticket a bodega o técnico ajeno, destino de Entregas a una persona ajena, y alta/edición de equipo con modelo, proveedor, bodega o persona ajenos (`exists:tabla,id` sin tenant) | El equipo del cliente podía acabar con `branch_id`/`user_id` de otra empresa: fuera del inventario propio y dentro del ajeno | 🔴 Alta | ✅ **Resuelta 2026-09-29 (§ 82)**: `InventoryLedger::assertCustodioDelTenant()` en toda escritura con custodio interno, y `Rule::exists(...)->where('tenant_id')` en el alta de equipos |
| **P-68** | `SupportTicketController` valida `user_id` y `staff_id` con `exists:users,id` sin tenant (alta y edición), igual que `ExpenseController` con `user_id` | Un ticket puede quedar con cliente o técnico de otra empresa. En inventario ya no mueve nada (P-67 lo frena en el ledger), pero el ticket sí queda mal referenciado | 🟠 Media | 📋 Pendiente · barrido fuera del alcance de P-67 |
| **P-69** | Borrar una orden de instalación arrastra en cascada sus líneas de `installation_equipment` sin devolver nada, y cancelarla no las toca | Los equipos siguen figurando instalados en el cliente, el material consumido desaparece del saldo sin contrapartida, y la hoja pierde su prueba; el kardex conserva los movimientos con `installation_id` en null | 🔴 Alta | 🟡 **Bloqueo preventivo hecho 2026-09-30 (§ 83)**: no se borra una orden con líneas, firma o factura (`409`), no se cancela con líneas o firma (`422`), y el modelo lanza en `deleting`. **Pendiente la conciliación (entrega B)** y el camino del borrado de cliente (P-71) |
| **P-70** | Una línea del ticket o de la instalación se puede cobrar varias veces: «Cobrar equipo…» sólo copia la etiqueta y el precio, sin enlazar la línea con el cargo | Doble cobro del mismo equipo o material si nadie lo nota | 🟡 Media | 📋 Pendiente · desde § 83 la pantalla no ofrece dos veces la misma línea **dentro del mismo formulario**, pero entre cargos distintos (o tras recargar) sigue sin enlace. No está resuelto |
| **P-71** | `CustomerDeletionService::deleteRecords()` borra las órdenes del cliente con `CustomerInstallation::where(...)->delete()`: el borrado masivo no dispara el `deleting` del modelo y la FK CASCADE se lleva `installation_equipment` | Borrar un cliente pierde las líneas de sus instalaciones; los equipos siguen figurando instalados a su nombre | 🟠 Media | 📋 Pendiente · detectado en § 83; no se tocó porque es el flujo de borrado de clientes y sus pruebas no corren en el equipo local (openssl/fileinfo bloqueados) |
| **P-72** | `resources/js/components/customer/CustomerInstallations.vue` no lo importa ninguna página ni ruta, aunque el manual describe una pestaña «Instalaciones» en la ficha del cliente | Lo que se cambie ahí no lo ve nadie; el manual promete una pantalla que no está | 🟢 Baja | 📋 Pendiente · se le añadió el selector del plan igual (§ 83); falta decidir si se monta en `CustomerEdit.vue` o se retira |
| **P-73** | El campo «Cable utilizado (metros)» de la hoja técnica es un número libre, independiente del consumo de cable registrado en «Equipos y materiales usados» | La hoja puede decir 30 m y el inventario haber descontado 20 m, sin aviso | 🟢 Baja | ✅ **Resuelto 2026-10-10 (bitácora § 111)**: el campo ya no se escribe; la pantalla muestra el cable calculado de las líneas en metros y el valor manual previo se conserva como histórico. **Ampliado 2026-10-11 (§ 114)** a marca, modelo y MAC del módem, serial ONU, antena y «otros insumos»: la hoja ya no tiene campos de equipo a mano |
| **P-74** | En una orden de **prospecto** (sin `customer_id`), registrar una unidad con serial la deja `installed` con `customer_id` en null y conserva el `user_id` del técnico; el kardex apunta a un cliente nulo | La unidad deja de estar disponible pero no figura en casa de nadie: no aparece para retirar en un ticket ni en el inventario del técnico | 🟡 Media | ✅ **Resuelto 2026-11-25 (bitácora § 134)** · decidido: se sigue pudiendo registrar en la orden del prospecto; el inventario y el kardex lo nombran («Instalado · Prospecto: Nombre (orden #N)») y al convertir la unidad pasa al cliente (`InventoryLedger::adoptInstallationCustomer`). Pasivo: `inventory:adopt-converted-prospect-devices --apply`. Sigue sin poder retirarse en un ticket mientras el prospecto no se convierta (no hay ticket sin cliente) |
| **P-75** | Detalles de interfaz previos vistos al verificar § 84: la cabecera del detalle de instalación desborda a 390 px de ancho; la fila «Retirar equipo del cliente» del ticket se sale de su tarjeta en escritorio; y al agregar material en el ticket el aviso dice «Equipo cargado al ticket…» | Cosmético | 🟢 Baja | 🟡 Parcial · el aviso de material ya dice «Material registrado…» (§ 111); los dos desbordes siguen pendientes |
| **P-76** | `CustomersSheetImport` crea los usuarios con `role_id = 3` fijo, mientras el alta del panel usa `Role::idByName('Cliente', $tenant)` | Si el rol «Cliente» no es el id 3 (otro despliegue, o un tenant con rol propio), la importación falla por clave foránea o asigna el rol equivocado | 🟢 Baja | 📋 Pendiente · detectado en § 85 al probar la importación |
| **P-77** | `customer_profile.status` (`is_enabled`) y `service_status` pueden quedar desalineados en datos anteriores a `service_status`. (La primera versión de esta entrada culpaba al auto-corte: no aplica, sólo toma clientes con `status = true`.) | Un integrador AAA tiene que exigir las dos señales para no dar acceso de más; el reconciliador barre por `status = false` y re-corta en la RB sin que cambie `service_status` | 🟡 Media | ✅ **Resuelta 2026-10-01 (§ 87)**: `customers:audit-access-flags` en `public` dio **0** fichas desalineadas en los tres casos; no hubo datos que corregir. El auto-corte ya no revive bajas (§ 86) y el feed avisa cuando `is_enabled` cambia solo (§ 85). La auditoría queda para repetirla (KAN-117) |
| **P-78** | La unicidad de IP por router se valida sólo en la aplicación; no hay índice (el usuario PPPoE sí lo tiene) | Dos guardados concurrentes, o un escritor que no pase por la validación, pueden duplicar una IP en el mismo router | 🟡 Media | 🟡 **Migración lista (§ 86)**: índice parcial `customer_profile_ip_user_router_unique`. **Pendiente** correr en `public` la consulta de duplicados antes de `migrate:both`: si los hay, la migración aborta listándolos (KAN-118) |
| **P-79** | Cambiar a un cliente de router no limpia su configuración en el equipo anterior (cola, secret, lease, entrada en `ISPWATCH_SUSPENDIDOS`); y `CustomerDeletionService::purgeRouter()` no mira `usesRadius()` | El cliente puede seguir navegando por el equipo viejo y la IP queda ocupada allí; borrar un cliente de un router RADIUS intenta SSH y espera el timeout | 🟡 Media | ✅ **Resuelta 2026-09-30 (§ 86)**: `CustomerRouterMoveObserver` + `PurgeCustomerFromPreviousRouterJob` (en cola, resultado en Auditoría); el borrado salta los routers RADIUS (KAN-119) |
| **P-80** | La mensualidad no era atómica ni exclusiva: corrida, reintento, alta (y ahora reparación) comprobaban «¿ya existe?» sin bloqueo y escribían por separado | Dos ejecuciones a la vez emitían dos mensualidades y aplicaban el saldo a favor dos veces; un fallo a mitad dejaba una factura a medio armar | 🔴 Alta | ✅ **Resuelta 2026-10-01 (§ 88)**: transacción + bloqueo de `customer_profile` + segunda comprobación dentro del bloqueo (`MonthlyInvoiceAlreadyExists`) |
| **P-81** | Una mensualidad **anulada** cuenta como «ya tiene» y la corrida no la repone; `voidInvoice()` devuelve sus pagos como saldo a favor | El cliente queda sin factura vigente y con el pago como saldo, el mismo síntoma del incidente § 88. Hoy es deliberado (anular = sin efecto), pero nada avisa de que el mes quedó sin cobrar | 🟠 Media | 📋 Pendiente · decidir si anular una mensualidad debe ofrecer «reemitir». `billing:missing-invoices` ya la reporta como `invoice_voided` |
| **P-82** | `billing:generate-tenant` compara `period_start` exacto y no toma el bloqueo de P-80 | No veía una primera factura prorrateada (arranca a mitad de mes) y duplicaba; también si corría junto a la corrida horaria | 🟠 Media | ✅ **Resuelta 2026-10-01 (§ 88)**: escribe a través de `withMonthlyInvoiceLock()`, sin cambiar su cálculo. Probado: antes emitía 2 mensualidades al prorrateado |
| **P-84** | `billing:generate-tenant` tiene reglas propias: descuenta el saldo a favor **sin movimiento en `customer_credits`**, ignora «No facturar», el estado del servicio y la política de primera factura, y vence a 5 días fijos | Una corrida suya deja saldo a favor consumido sin rastro (descuadre en `billing:audit-books`) y factura a quien no debía | 🟠 Media | 📋 Pendiente · fuera del incidente § 88; **no usarlo para repararlo**. Ver P-11 / KAN-49 |
| **P-85** | Anular una mensualidad deja sus ítems de servicios adicionales contando como «ya cobrados» en ese mes (`additionalServiceAlreadyBilled` no filtra por estado) | Si se reemite el mes a mano, los adicionales no se vuelven a cobrar | 🟡 Baja | 📋 Pendiente · decidir junto con P-81 |
| **P-86** | La unicidad «una mensualidad por cliente y mes» cubre los caminos automáticos y la reparación, **no** la factura manual: `POST /billing/invoices` nace `monthly` por defecto y el cargo adicional admite el tipo `monthly`, sin bloqueo ni comprobación. Además `POST /billing/run-monthly` corre `generateMonthlyInvoices()` para **todos** los tenants | Un operador puede crear una segunda mensualidad a mano, y la corrida manual de un tenant factura a los demás | 🟠 Media | 📋 Pendiente · la factura manual es una decisión del operador y cambiarla toca reglas de facturación; el endpoint global va aparte |
| **P-83** | `billing:missing-invoices` no cubre la factura de sólo adicionales (cliente sin plan o con plan de cortesía) | Esos clientes salen como `no_active_service` / `courtesy_plan` «revisar a mano» | 🟢 Baja | 📋 Pendiente · cubrirlo si algún caso real lo pide |
| **P-87** | `withoutOverlapping()` sin argumento deja el candado 24 h en `cache_locks`, y el `worker` que aloja al planificador se recicla cada hora: una corrida que muere a mitad deja la tarea sin correr hasta el día siguiente, en silencio | La facturación de octubre de Chaguaní salió un día tarde (677 facturas) y la de septiembre de Tocaima, dos. `traffic:collect` estaba bloqueada 16 h al diagnosticarlo | 🔴 Alta | ✅ **Resuelta 2026-10-02 (§ 89)**: cada candado vence antes del siguiente tick de su tarea (55/55/25/4 min). `ScheduledTaskLockExpiryTest` lo exige a toda tarea nueva |
| **P-88** | La compuerta horaria de `generateMonthlyInvoices()` (y la del auto-corte) compara con la hora configurada **de hoy** también en los días posteriores al de creación | Si la corrida del día de creación se pierde entera, la recuperación no llega en la próxima hora sino a la hora configurada del día siguiente | 🟡 Media | 📋 Pendiente · con P-87 resuelta, una corrida muerta se recupera en el siguiente tick del mismo día. Cambiarlo altera cuándo salen las facturas y los cortes, así que queda como decisión aparte |
| **P-89** | `billing:verify-monthly` (06:00) y `billing:verify-cuts` (07:00) combinaban la hora de creación o de corte con la fecha de **hoy** | Todo router que factura o corta después de esa hora salía `pending` todos los días: los dos detectores **no podían alertar de ningún router de producción** | 🔴 Alta | ✅ **Resuelta 2026-10-02 (§ 89)**: la hora se aplica sobre el día de creación o de corte |
| **P-90** | El latido (`system:heartbeat`, `/health`) prueba que el planificador vive, no que cada tarea corra: una tarea saltada por su candado no deja señal | Lo que se para sin el planificador parado sólo lo ven los `verify-*` del día siguiente | 🟡 Media | 📋 Pendiente · candidato: guardar la última ejecución terminada de las tareas críticas y que `/health` la compare con su frecuencia |
| **P-91** | `POST /api/inventory/transfers` recorre equipos y materiales sin una transacción que los envuelva: si el tercer material falla (saldo, precisión), los dos primeros ya quedaron movidos | Una entrega a medias que la pantalla muestra como error; hay que revisar Movimientos para saber qué sí pasó | 🟡 Media | 📋 Pendiente · visto en § 111, no tocado para no cambiar la semántica de Entregas en este PR |
| **P-93** | `inventory_stock.price` es un único número por unidad de medida que el sistema usa a la vez como **precio sugerido de cobro** (línea consumida) y como **costo** (gasto automático de entrada, si está activo) | Quien lo carga como costo de compra subcobra al cliente; quien lo carga como precio de venta infla los gastos. El manual lo explica, pero el dato no distingue | 🟡 Media | 📋 Pendiente · decisión de negocio: separar costo y precio de venta (no se inventó regla en § 112) |
| **P-94** | En Entregas y traspasos, «Equipos con serial» sigue listando filas antiguas de `inventory_device` colgadas de un material (las que creaba el formulario de equipos antes de § 112) | Se pueden traspasar como si fueran equipos; no afectan saldos ni existencia, pero confunden | 🟢 Baja | 📋 Pendiente · Stock ya las señala (`serial_rows`); limpiarlas en producción es tarea de datos, dando de baja cada fila |
| **P-95** | `InstallationBillingService::syncPayment()` trata la primera asignación de la factura de instalación como «el pago de la cartera»: guardar con valor recibido 0 borra un abono hecho en Facturación | Dinero recibido que deja de figurar en los libros | 🟠 Alta | ✅ Resuelta 2026-10-16 (KAN-124, § 116): `payments.installation_id` marca el pago de la cartera |
| **P-96** | La hoja de instalación y las plantillas no muestran el acuerdo de pago en cuotas | El cliente firma sin ver las cuotas pactadas | 🟡 Media | 📋 Pendiente · placeholders nuevos |
| **P-97** | Guardar la cartera ya no resucita una factura de instalación anulada (§ 113), pero tampoco emite una nueva | Re-facturar una instalación corregida es manual | 🟢 Baja | 📋 Pendiente · botón «Emitir nueva factura» |
| **P-98** | Estadísticas de soporte no agrupan por asunto del catálogo; la API de socios sólo da el texto | Falta el «cuántos de cada asunto» | 🟢 Baja | 📋 Pendiente |
| **P-99** | `TicketDiagnosisFields` pierde cambios hechos en el mismo tick (emite sobre la prop sin actualizar) | Sin impacto manual; rompería un autocompletado | 🟢 Baja | 📋 Pendiente |
| **P-100** | Token de Converza distinto (401/404) apaga el corte del panel sin aviso; sólo queda en el log | Un ISP moroso sigue entrando y nadie lo nota | 🟡 Media | 📋 Pendiente · componente `converza` en `/health` |
| **P-101** | Con el panel suspendido (KAN-126) el ISP no puede registrar pagos y los cortes automáticos siguen | El suscriptor que paga en efectivo queda cortado | 🟡 Media | 📋 Pendiente · decisión de negocio |
| **P-102** | El logout de la SPA no invalida la sesión del servidor (no hay ruta de logout) | La sesión sigue viva en un equipo compartido (y la cookie de «recordarme» la reabre) | 🟡 Media | 📋 Pendiente · `POST /api/logout` |
| **P-103** | La cartera asigna `min(recibido, total)` sin restar los abonos de Facturación: la factura de instalación puede quedar con más asignado que su total | El excedente no llega a saldo a favor y la auditoría lo denuncia | 🟢 Baja | ✅ Resuelta 2026-10-16 (§ 141): solo se asigna el faltante y, con abonos de Facturación, el exceso se rechaza con 422 |
| **P-104** | `RouterController::destroy` suelta el `router_id` de las bajas con un `update()` masivo que no emite `ROUTER_CHANGED` | El feed no refleja ese cambio para clientes ya dados de baja (los vivos bloquean el borrado) | 🟢 Baja | 📋 Pendiente · emitir con `recordMany()` o declararlo fuera del feed |
| **P-92** | La unidad del producto es texto libre (`m`, `metro`, `mts` conviven) y no hay catálogo de unidades; el resumen de cable de la orden reconoce una lista fija de unidades de longitud | Un producto en «mtrs.» o «rollo de 305 m» no suma en el cable calculado, aunque sí descuenta bien | 🟢 Baja | 🟡 **Parcial 2026-11-13 (bitácora § 126)**: catálogo de unidades por empresa (`inventory_units` + básicas) y el producto elige de él; renombrar unifica «mts» → «metro» en todos sus productos. **Falta** la magnitud: el catálogo no sabe qué unidad es de longitud y el cable calculado sigue con su lista fija; los productos viejos con unidad fuera del catálogo la conservan hasta que alguien la cambie |
| **P-115** | Las líneas registradas **después de la firma** (§ 126) no las confirma el cliente: el acta firmada no las incluye y no se le envía nada | El cliente no tiene constancia de esos equipos o materiales; si los disputa, sólo queda el motivo escrito por quien los registró | 🟡 Media | 📋 Pendiente · aceptado conscientemente para destrabar las órdenes ya firmadas; candidato: anexo firmable o aviso por WhatsApp con la lista |
| **P-116** | El registro posterior a la firma sólo existe en la orden de instalación; un ticket cerrado sigue sin poder registrar lo que faltó | Mismo problema en soporte: equipo entregado en la visita y no registrado antes de cerrar | 🟢 Baja | 📋 Pendiente · no reportado; misma solución (`late_reason` + marca) si aparece |
| **P-117** | *Ingresar al inventario* registra los equipos con serial con un `POST /inventory` **por unidad**: cada unidad es atómica (equipo + entrada de kardex), el lote no | Si la red se cae a mitad de un lote de 20 ONU, entran unas sí y otras no. Mitigado: las registradas salen de la lista y las que fallan quedan en pantalla con su motivo, así que reintentar no duplica (y el serial único lo impediría igual) | 🟢 Baja | 📋 Pendiente · aceptado conscientemente (§ 128 de la bitácora); candidato: endpoint de alta por lotes en una transacción, que además validaría los seriales de una vez |
| **P-118** | «Asignado a» en la ficha del equipo (`InventoryForm`) lista **todos** los usuarios del tenant —clientes incluidos— porque llama a `/catalogs/users` sin `staff=1`; Ingresar y Entregas sí filtran personal | Se puede dejar un equipo «en custodia» de un cliente como si fuera un técnico, fuera del flujo de instalación | 🟢 Baja | 📋 Pendiente · no se cambió al ponerle buscador: un equipo que hoy tiene un cliente en `user_id` saldría «Sin asignar» y guardar lo movería de custodio sin querer. Requiere revisar primero los datos existentes |
| **P-119** | En la hoja de instalación, **Sectorial / Switch / Nodo**, **Core / Router** y **Plan** siguen siendo `<select>` nativos; `SearchableSelect` no soporta grupos (`optgroup`) y el de sectoriales los usa | Con muchas NAP o nodos hay que bajar a ojo por la lista | 🟢 Baja | 📋 Pendiente · fuera del alcance «asignar a / asignar material» de § 128; candidato: prop `item-group` en `SearchableSelect` |
| **P-120** | El artículo «Gestionar dispositivos e inventario» del Centro de ayuda (`HelpCenterSeeder`) describe el menú viejo: «Lista de equipos → nuevo» y cuatro niveles, sin materiales, ingreso ni entregas | Quien busca ayuda en la app lee un camino que ya no existe (el manual sí está al día) | 🟢 Baja | 📋 Pendiente · no se tocó en § 128 para no sumar un `migrate:both` a un cambio de pantallas: el texto de producción se actualiza con una migración de contenido con huella md5, como `2026_10_01_100000_update_help_center_integracion_aaa`, y el seeder junto con ella |
| **P-121** | `SupportTicketController::store/update` valida `staff_id`, `user_id` y `sectorial_id` con `exists` **sin acotar al tenant** (mismo patrón que P-62/P-65; las intervenciones ya lo hacen bien con `Rule::exists(...)->where('tenant_id', …)`) | Quien tenga permiso de crear o asignar tickets puede mandar a mano el id de un técnico, cliente o sectorial de **otro ISP** y el ticket lo guarda | 🟠 Media | ✅ **Resuelto 2026-11-23 (§ 129)**: los tres se validan con `existeEnTenant()`, acotado al tenant donde se guarda (alta) o al del ticket (edición). En la edición el valor que el ticket ya tiene pasa siempre, así que los datos heredados no hacía falta limpiarlos antes |
| **P-122** | La búsqueda de la cola de tickets (`TicketBoard`) no ignora tildes | «Garcia» no encuentra «García» | 🟢 Baja | 📋 Pendiente · requiere `unaccent` en PostgreSQL o columna normalizada (§ 133) |
| **P-123** | `/support/customer-options` trae todos los clientes del ISP para filtrar en el navegador | Lento en ISP de decenas de miles de clientes | 🟢 Baja | 📋 Pendiente · búsqueda en servidor cuando haga falta (§ 133) |
| **P-124** | «Editar ticket» y el recuadro «Atención» del detalle cambian lo mismo | Dos sitios para lo mismo | 🟢 Baja | 📋 Pendiente · reducir *Editar* tras validarlo con los operadores (§ 133) |
| **P-125** | *Descontar… → Se ingresó de más* baja el saldo del custodio pero no corrige el **gasto automático** de la entrada equivocada (KAN-91) | Con el gasto automático encendido, el gasto de la compra queda inflado hasta que alguien lo ajuste a mano (la pantalla lo avisa) | 🟡 Media | 📋 Pendiente · aceptado conscientemente (§ 136): no se adivina qué entrada fue; candidato: «Corregir cantidad» sobre la línea de entrada, anulando y reemitiendo su gasto |
| **P-126** | `GET /inventory` y `GET /installations` devuelven todas las filas; buscar, contar y paginar es en el navegador | Primera carga lenta en un ISP de decenas de miles de equipos u órdenes | 🟢 Baja | 📋 Pendiente · paginar en servidor con los conteos por estado en la misma consulta (§ 136) |
| **P-127** | El reloj del menú lateral usa `America/Bogota` para quien no tiene `manage_tenant` | En un ISP de otra zona, su personal ve una hora que no es la suya | 🟢 Baja | 📋 Pendiente · enviar `zone_tenant` en la sesión (§ 137) |
| **P-128** | El catálogo de planificación muestra a quien agenda (también a un técnico) los totales de la empresa por producto | El técnico ve cuánto hay en la empresa, aunque no qué ni dónde | 🟢 Baja | 📋 Pendiente · decisión de negocio (§ 138): hoy se deja porque planificar no es usar |
| **P-129** | Un error **fatal** de PHP en la corrida mensual (memoria agotada, proceso matado por el host) no se puede atrapar: corta la corrida igual que antes de § 140 | Los routers que vienen después en el orden no se facturan hasta la siguiente corrida; si el fatal se repite en el mismo punto, nunca | 🟠 Media | 📋 Pendiente · § 140 deja «Router N — start / done» y la memoria pico en el log para ubicarlo. Opción: un subproceso por router, o un tope de memoria que corte con log antes del fatal |
| **P-130** | Un fallo de un router **entero** no deja fila en `billing_action_logs` (`customer_id` es obligatorio) | Sólo queda en el log y en el no-show de `billing:verify-monthly` | 🟡 Baja | 📋 Pendiente · la corrida horaria lo reintenta sola; una tabla de corridas por router lo haría consultable |
| **P-131** | Una fila `generate_additional_only_invoice` en `failed` no se cierra si después el cliente ya no tiene nada que cobrar (adicional desactivado) | Queda `failed` para siempre, como falsa alarma | 🟡 Baja | 📋 Pendiente |
| **P-132** | Los avisos de factura (correo y WhatsApp) se envían **sincrónicamente dentro de la corrida**, uno por factura | Cada factura espera a Meta o al SMTP: una corrida grande o un proveedor lento alarga la corrida y la deja más expuesta a P-129. Hipótesis abierta para el router 59 del tenant 19 (83 facturas repartidas entre 09:00 y 22:50 UTC el 2026-10-01) | 🟠 Media | 📋 Pendiente · encolar el aviso tras el commit |
| **P-133** | En la cartera de la orden, el resumen local («Saldo pendiente» / «Pagado en su totalidad») calcula `total − valor recibido` y no descuenta los abonos de Facturación ni lo arrastrado | Con un abono previo en Facturación la tarjeta dice «Saldo pendiente $60.000» sobre una factura ya **Pagada**. Desde § 141 se nota más, porque la cartera ya no puede subir lo recibido para «cuadrarlo» | 🟡 Baja | 📋 Pendiente · visto en el recorrido de KAN-129; que la pantalla use el `balance_due` de la factura cuando existe |
| **P-134** | Un cliente que falla siempre en la corrida mensual hace que `billing:generate-monthly` salga con 1 **cada hora** hasta que se corrija (§ 140, § 142) | El log recibe un `Scheduled command [...] failed with exit code [1]` por hora: ruido que puede tapar un fallo nuevo | 🟢 Baja | 📋 Pendiente · la fila de `billing_action_logs` ya dice quién es; opción: salir con 1 solo si el fallo es nuevo en esa corrida |
| **P-135** | Los CSV de facturas, recaudos y gastos escriben el texto libre sin neutralizar fórmulas (`=`, `+`, `-`, `@`) | Un nombre o referencia malicioso se ejecuta como fórmula al abrir el archivo en Excel | 🟡 Media | 📋 Pendiente · aplicar `ExportsCsv::csvText()` a los campos de texto (no a importes) |
| **P-136** | El tablero de tickets mide solución y cierre en calendario: las esperas (`pendiente_*`, sin contacto) cuentan | Un ticket que esperó días al cliente sube el P90 del ISP | 🟡 Media | 📋 Pendiente · decisión de negocio: qué esperas son imputables; la exportación ya trae «Horas en espera» |
| **P-137** | «Tickets recientes» del tablero muestra la etiqueta del formal en un ISP simple | Dos nombres para el mismo estado en la misma pantalla | 🟢 Baja | 📋 Pendiente · `etiquetaSimple()` como en `TicketBoard` |
| **P-138** | Borrar un modelo de inventario deja sus equipos sin modelo (`SET NULL`) y borra los saldos de un material (`CASCADE`) | El serial sigue ocupado tras «borrar»; los metros de cada técnico desaparecen sin aviso | 🟡 Media | 📋 Pendiente · `destroy()` debe rechazar un modelo con equipos, saldos o movimientos |
| **P-139** | Un empleado desactivado sigue pudiendo iniciar sesión: `destroy()` cambia `email` pero el login busca por `email_tenant` y no mira `status` | Un ex empleado conserva el acceso con los permisos de su rol | 🔴 Alta | 📋 Pendiente · rechazar `status = false` en el login y revocar sus tokens |
| **P-140** | `email_tenant` sin índice único: el alta de clientes autogenera usuarios repetidos y valida la unicidad distinguiendo mayúsculas | Dos cuentas con el mismo usuario; desde 1.6.1 el login las separa por contraseña | 🟡 Media | 📋 Pendiente · contar duplicados, índice único sobre `LOWER(email_tenant)` |
| **P-141** | Un router RADIUS sólo ofrece planes PPPoE (decisión del § 148) | Un AAA que autentique HotSpot no tendría planes ni campos | 🟢 Baja | 📋 Pendiente · sólo si aparece el caso: campo «qué autentica el AAA» |
| **P-142** | En RADIUS se exige la contraseña PPPoE, pero la API partner no la publica | La contraseña vive en ISPWatch y en el AAA sin conciliar; el ISP la carga dos veces | 🟡 Media | 📋 Decisión de producto: opcional en RADIUS o dato de referencia |
| **P-143** | El campo «Failover» del router se guarda y nada lo usa | El formulario promete una función que no existe | 🟢 Baja | 🟡 Mitigada (§ 155): la ayuda dice que no se usa · falta quitarlo o implementarlo |
| **P-144** | «Suspender tras X facturas vencidas» acepta 0 y lo trata como 1 | Quien escribe 0 cree haber configurado otra cosa | 🟢 Baja | 📋 Pendiente · `min=1` en el campo y en la validación |
| **P-145** | Suspender/Activar muestra aviso verde aunque el router no haya aplicado el cambio (`success: false` ignorado en `Customers.vue`) | El operador cree que cortó y el cliente sigue navegando hasta el reconciliador | 🟡 Media | ✅ Resuelta 2026-12-07 (§ 152): aviso amarillo con el motivo real del router |
| **P-146** | WireGuard apagado (§ 150) con tres huecos sin cerrar: «Verificar VPN» solo mira L2TP, el transporte no se ve en pantalla, objetos `ISPWatch-WG` en el CORE | Si alguien lo reenciende, se repite lo de Tocaima | 🟡 Media | ✅ Resuelta 2026-12-07 (§ 151): verificación por transporte, transporte en la ficha y `vpn:wireguard-residue` |
| **P-147** | El fallo de SSH afirma «TCP reset» ante cualquier `<connection failed>` | Manda a revisar el puerto cuando la causa puede ser otra | 🟢 Baja | ✅ Resuelta 2026-12-07 (§ 151): no afirma el reset y revisa primero la dirección |
| **P-149** | Un router que calla o cierra la conexión se lee como éxito | Un corte puede darse por aplicado sin estarlo (hallado en § 153) | 🟡 Media | 📋 Pendiente · la reconexión ya no cae en esto con un router mudo |
| **P-150** | Con varios routers caídos, `billing:reconcile-reconnections` atiende dos clientes por corrida | Un cliente de un router sano puede esperar detrás de los de uno caído | 🟢 Baja | 📋 Pendiente · saltar el resto del router tras el primer agotamiento |
| **P-151** | El masivo restablecido arrastra a sus asociados sin correo y de forma síncrona (§ 154) | El cliente no se entera de que volvió el servicio; lento con cientos de asociados | 🟢 Baja | 📋 Pendiente · cuando el ISP lo pida, en cola |
| **P-152** | Las modalidades STR y STN del § 6 no se calculan | El cliente CNO no las ve en la exportación | 🟢 Baja | 📋 Pendiente · decisión D-04 |
| **P-153** | La duración de un masivo arranca en su radicado, no en la caída | Los minutos-cliente salen por debajo de los reales | 🟢 Baja | 📋 Pendiente · decisión del cliente |
| **P-154** | La cola y Estadísticas desbordan a 390 px (`<main>` sin `min-w-0`), y la prueba móvil no lo detecta | Hay que desplazar la página de lado en el celular | 🟡 Media | 📋 Pendiente · una clase en `DefaultLayout.vue` |
| **P-155** | Un rol sin `ticket_view_history` ve «No tienes permiso» al abrir cualquier ticket | Aviso rojo en cada ticket a quien sí puede verlo | 🟡 Media | 📋 Pendiente · no pedir el historial sin el permiso |
| **P-156** | El script del central no abría *Available From* de SSH/API ni respetaba `puerto_ssh`/`puerto_api` | Con el SSH restringido a las redes del ISP, el central no entraba aunque el firewall lo aceptara (Tocaima, 2026-12-09) | 🟡 Media | ✅ Resuelta 2026-12-10 (§ 155): el script suma la red del túnel y usa los puertos de la ficha |
| **P-157** | «Nuevo router» crea la facturación aunque el interruptor esté apagado | *Editar router* abre con «Facturar este router» encendido y sin días | 🟢 Baja | 📋 Pendiente · revisar quién lee `billing_router_id = NULL` y mandar `billing` solo si está encendido |
| **P-148** | Los scripts de L2TP y WireGuard comparten el comentario `ISPWatch-CORE-MGMT`: aplicar uno borra la regla de gestión del otro | Un router que tuvo el script de WireGuard queda sin gestión al volver a L2TP (hallado en § 152) | 🟡 Media | 📋 Pendiente · comentario por transporte, o que el diagnóstico lea la regla |
| **P-158** | El código no sigue ningún formateador: Pint está en `require-dev` pero sin `pint.json` ni paso en el CI | Diffs de formato mezclados con cambios reales; la guía de Pint de Boost se tuvo que excluir | 🟢 Baja | 📋 Pendiente · decisión de equipo; si se adopta, un PR solo de formato + `pint --test` en CI |
| **P-159** | `main` sin reglas de protección: admite push directo y merges con el CI en rojo | Un descuido despliega y migra producción | 🟡 Media | 📋 Pendiente · GitHub → Settings → Rules (no es código) |
| **P-160** | Secretos en el historial de un repositorio público | Lo filtrado sigue sirviendo hasta que se revoque | 🔴 Alta | 📋 Pendiente · rotar y revocar; escáner en el CI |
| **P-161** | Sin confirmar que el componente web instala con `--no-dev` | Podría llevar paquetes de desarrollo a producción | 🟢 Baja | 📋 Pendiente · mirar el log de build; si no, `build_command` con el build de Vite |
| **P-60** | La comparación inicial/final del § 13 empareja por `test_type` **literal**: «RSSI» y «rssi» son tipos distintos y salen en filas separadas | Una comparación partida en dos filas parece que falta la medición final cuando existe | 🟡 Baja | 📋 Pendiente · con texto libre era inevitable sin inventar una normalización que el documento no pide; las sugerencias reducen el problema |
| **P-49** | Ramas muertas de `pending` en las pantallas de facturación: no es un estado válido de `invoices.status` | Ninguno hoy; sugieren que el estado existe, y de ahí salió el desplegable que mandaba un valor inválido | 🟢 Baja | 📋 Pendiente · el desplegable sí se corrigió (2026-09-19) |
| **P-48** | Los eventos `charge_created` del historial guardan `invoice_number`, columna que no existe: la de `invoices` se llama `number` | El historial del ticket registra el cargo sin su número; el `invoice_id` sí queda | 🟡 Baja | 📋 Pendiente · detectado en el PR C, no corregido ahí por estar fuera de alcance |
| **P-47** | `edit_discount` autoriza guardar la cartera de una instalación y es lo **único** que gobierna; su etiqueta decía «Editar Descuento» | Nadie encontraba la casilla que muestra el valor de la instalación, y el rol Técnico no tenía ninguna que marcar | 🟢 Baja | 🟡 Etiqueta corregida y lectura separada en `view_installation_cost` (KAN-104); **la clave sigue mal nombrada** |
| **P-42** | Borrar un cliente destruía en cascada las notas y adjuntos de todos sus tickets | El expediente sobrevivía vaciado por dentro | 🔴 Alta | ✅ **Resuelto 2026-08-29**: ambas FK a `SET NULL` + `author_name` congelado |
| **P-43** | Borrar un cliente destruía sus facturas y pagos (`customer_id` con `ON DELETE CASCADE`) | Se perdía el histórico de facturación, incluidos los cargos de ticket; posible incumplimiento de retención fiscal | 🔴 Alta | ✅ **Resuelta** (2026-09-09): cinco FK a `SET NULL` + titular congelado en `invoices` y `payments` |
| **P-44** *(inventario)* | `serial`/`mac` se comparan distinto según entren por el formulario o por la carga masiva | El mismo equipo entra dos veces escrito distinto, y esas filas bloquean después una carga masiva entera | 🟡 Media | ✅ Resuelto 2026-09-21 · migrado en ambos esquemas · 0 duplicados en producción |
| **P-46** | Tras un despliegue, el navegador sigue mostrando la aplicación vieja | Le pasa a cualquier usuario después de cualquier despliegue, y nadie le va a decir que pulse Ctrl+F5 | 🟡 Media | ✅ Resuelto 2026-09-21 (`no-store` + aviso de versión nueva) |
| **P-48** | El equipo entregado en una visita sin cobro no genera gasto si el ISP no encendió `inventory_entry_creates_expense` | El mantenimiento gratis no aparece en ningún informe de gastos, y no hay costo interno agregado | 🟡 Media | 📋 Pendiente · decisión contable del ISP + informe de visitas sin cobro |
| **P-49** | La pantalla de equipos del ticket (KAN-92, sin mergear) no muestra la marca «sin cobro» | El técnico que cambia un router en garantía no vería «no le cobres» donde está trabajando | 🟢 Baja | 📋 Pendiente · costura entre dos ramas, al mergear KAN-92 |
| **P-50** | `addslashes()` no escapa el `$` del comando que corre en el router | Un nombre de cliente con `$` mete una variable inexistente en medio del comando | 🟢 Baja | 📋 Pendiente · toca el escapado de los nueve managers, exige prueba contra RouterOS real |
| **P-44** *(tickets)* | Los cargos del ticket (`/support/{id}/charge`) no tenían permiso propio, sólo `staff_profile` | Cualquier usuario con código de rol admin/staff generaba un cargo facturable, y no se podía dar ni quitar en Roles | 🟡 Media | ✅ **Resuelto 2026-11-26 (§ 137)**: permiso `ticket_charge` («Tickets · generar cobros de la visita») en las tres rutas de cobro, con backfill `2026_11_26_000001` a los roles admin/staff (exactamente quien cobraba). Decisión: capacidad de soporte configurable por ISP, separada de `ticket_edit` y de `view_billing` |
| **P-45** *(inventario)* | `view_inventory` era el único permiso del módulo: ver, crear, editar y borrar eran el mismo | Un permiso de lectura autorizaba vaciar el inventario, y KAN-98 lo dejó a un clic | 🟠 Alta | ⚠️ **Resuelto a medias** (2026-09-11): borrar ya exige `delete_inventory` · **falta partir lectura y escritura** |
| **P-45** *(tickets)* | `staff_profile` autorizaba por código de rol, no por capacidad | Un técnico con «Tickets · cerrar» marcado en Roles recibía 403: el panel no gobernaba lo que decía | 🟡 Media | ✅ **Resuelto 2026-11-26 (§ 137)**: `CheckStaffProfile` eliminado; cada ruta exige sólo su permiso. No amplió el acceso de nadie: el backfill del PR B ya había dado esas capacidades sólo a admin/staff. La decisión D-09 la tomó el usuario: lo gobierna el panel de Roles |

---

## 9. Qué hay que ejecutar para cerrar el ciclo

El código está aplicado y verificado. Estos cuatro pasos **no se pueden hacer desde el
repositorio** y quedan en manos del equipo, en este orden:

### 1. Rotar las credenciales expuestas 🔴

Seguir [`RUNBOOK_ROTACION_SECRETOS.md`](RUNBOOK_ROTACION_SECRETOS.md). Mientras no se haga,
las credenciales del CORE y de la base de datos siguen comprometidas en el historial de Git.

### 2. Desplegar el componente `scheduler` 🔴

```bash
doctl apps update <APP_ID> --spec .do/deploy.yaml
# Verificar después:
php artisan billing:verify-monthly   # debe reportar 'ok', nunca 'no_show'
php artisan billing:verify-cuts
```

### 3. Aplicar las migraciones nuevas

Las aplica el job `migrate` (*PRE_DEPLOY*) al desplegar `main`.

Son cinco, en este orden:

| Migración | Qué hace | Nota |
|---|---|---|
| `..._000001_ensure_cut_type_catalog_rows` | Garantiza el catálogo de tipos de corte | Idempotente |
| `..._000002_encrypt_network_credentials_in_place` | Cifra credenciales y elimina las columnas duplicadas | **Ejecutar DESPUÉS de rotar `APP_KEY`** |
| `..._000003_clean_up_schema_debt` | Tipo de `desc`, FK duplicada, `ON DELETE` | Sólo PostgreSQL |
| `..._000004_add_performance_and_integrity_indexes` | Índices + unicidad de IP por router | 0 duplicados verificados |
| `..._000005_drop_unused_ip_management_tables` | Elimina 4 tablas vacías | Con salvaguarda |

> ⚠️ **Orden crítico entre C-1 y A-3.** Si se rota `APP_KEY` **después** de cifrar, habrá que
> descifrar y re-cifrar también estos valores. Rotar primero, migrar después.

Y las cinco del inventario con custodia (2026-08-06), que van juntas y en este orden:

| Migración | Qué hace | Nota |
|---|---|---|
| `..._130000_add_serialization_to_inventory_stock_table` | `is_serialized` + `unit` | Default `true` = comportamiento actual |
| `..._130100_add_custody_to_inventory_device_table` | `status` + `customer_id` + índices | Hace backfill: lo asignado pasa a `assigned` |
| `..._130200_create_inventory_balances_table` | Saldos de consumibles | — |
| `..._130300_create_inventory_movements_table` | Kardex append-only | — |
| `..._130400_create_installation_equipment_table` | Equipos por instalación | `device_id` único **hasta el 2026-09-23** (lo relaja `..._000003`, ver § 74) |

### 4. Sincronizar permisos tras cada despliegue

```bash
php artisan permissions:sync --dry-run   # revisar
php artisan permissions:sync
```

Conviene añadirlo al comando de arranque del componente web, junto a `migrate --force`.

---

## 10. Lo que ya estaba bien resuelto

Registro de las decisiones acertadas que se encontraron, para que una refactorización futura
no las deshaga sin conocer su motivo.

| Acierto | Por qué importa |
|---|---|
| **`tenant_id` derivado sólo del usuario autenticado** | Cierra la fuga entre tenants por query param (OWASP A01/A04) |
| **Cliente de otro tenant = «no encontrado»** | Evita enumeración entre tenants en el aprovisionamiento |
| **`created_by` sellado desde la sesión** | El cliente no puede falsear quién registró un pago o un gasto |
| **Idempotencia de la facturación** | Las ejecuciones horarias adicionales son no-ops seguras |
| **Recuperación ante caídas** (`today->day >= create_day`) | Si el sistema estuvo caído el día de facturación, recupera al arrancar |
| **Lápida `suppressed`** | Una factura borrada a conciencia no resucita, y sólo afecta a ese mes |
| **Failover con backoff diferenciado** | Cortes cada 30 min (fuga de ingreso), facturas cada 2 h |
| **Auditoría de no-show** (`verify-monthly` / `verify-cuts`) | Cubre el punto ciego que el failover no puede ver por definición |
| **`FirstInvoicePolicy` como fuente única** | Generación, auditoría y vista previa usan la misma fórmula: no puede divergir |
| **`RouterEndpointResolver`** | Resuelve la deriva de IP del overlay leyendo la verdad del CORE |
| **Índice único parcial de `pppoe_username` por router** | Impide que RouterOS sobrescriba en silencio el secret de otro cliente |
| **`config/database.php` sin `url` en `sqlite`** | Hace estructuralmente imposible que los tests escriban en la base real |
| **Aprovisionamiento masivo asíncrono** | Reconoce el coste real (17-34 s/cliente) en vez de pelear con el timeout |
| **`manage_document_templates` separado de `manage_tenant`** | Acota el radio de acción de un rol personalizado sobre texto legal |
| **Comentarios que explican el *porqué*, no el *qué*** | Buena parte de esta auditoría fue posible gracias a ellos |
