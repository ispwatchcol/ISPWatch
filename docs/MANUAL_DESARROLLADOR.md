# MANUAL DE DESARROLLADOR — ISPWatch

> Todo lo necesario para instalar, ejecutar, probar, desplegar y extender el sistema.
> Complementa a [`ARQUITECTURA.md`](ARQUITECTURA.md) (diseño) y
> [`BITACORA_TECNICA.md`](BITACORA_TECNICA.md) (inventario de código).

**Última actualización:** 2026-11-26 (el técnico ve sólo lo suyo, `/inventory/mine`, permisos OR en el router; autorización sólo por permiso, técnico de instalación, reloj del menú; descontar material, `utils/textSearch.js`)

---

## Índice

1. [Requisitos](#1-requisitos)
2. [Instalación](#2-instalación)
3. [Variables de entorno](#3-variables-de-entorno)
4. [Ejecución local](#4-ejecución-local)
5. [Base de datos y migraciones](#5-base-de-datos-y-migraciones)
6. [Pruebas](#6-pruebas)
7. [Compilación y despliegue](#7-compilación-y-despliegue)
8. [Comandos Artisan](#8-comandos-artisan)
9. [Convenciones de desarrollo](#9-convenciones-de-desarrollo)
10. [Cómo añadir funcionalidad](#10-cómo-añadir-funcionalidad)
11. [Trampas conocidas](#11-trampas-conocidas)
12. [Solución de problemas](#12-solución-de-problemas)

---

## 1. Requisitos

| Herramienta | Versión mínima | Notas |
|---|---|---|
| PHP | 8.2 | Extensiones: `pdo_pgsql`, `mbstring`, `openssl`, `zip`, `gd`, `bcmath` |
| Composer | 2.0 | |
| Node.js | 18 | |
| NPM | 9 | |
| PostgreSQL | 14 | O una cuenta Supabase. PostGIS necesario para `sectorial.coordinates` |
| Git | — | |

**Acceso adicional para trabajar con la red:** credenciales SSH del router CORE MikroTik.
Sin ellas todo el módulo de aprovisionamiento y corte queda inoperativo en local
(el resto del sistema funciona con normalidad).

---

## 2. Instalación

```bash
git clone https://github.com/ispwatchcol/ISPWatch.git
cd ISPWatch

composer install
npm install

cp .env.example .env      # si no existe, parte de las claves de la sección 3
php artisan key:generate
```

### Configurar la base de datos

**Opción A — Base local (recomendada para desarrollo aislado)**

```bash
createdb ispwatch
psql -d ispwatch -c "CREATE EXTENSION IF NOT EXISTS postgis;"
```

Ajusta `DB_HOST=127.0.0.1`, `DB_DATABASE=ispwatch`, `DB_SCHEMA=public` y ejecuta:

```bash
php artisan migrate
php artisan db:seed
```

**Opción B — Supabase compartida, esquema de desarrollo**

Apunta las credenciales a Supabase y usa **`DB_SCHEMA=ispwatch_dev`**.

> ⚠️ **`DB_SCHEMA=public` es PRODUCCIÓN.** Con ese valor, cualquier `migrate`, `db:seed`
> o escritura desde tinker impacta datos reales. Si tu `.env` apunta a `public`, limítate a
> comandos de solo lectura (`migrate:status`).

### Orden del seeder

`DatabaseSeeder` ejecuta: roles → tenant demo → tipos de plan → tipos de corte →
planes de servicio → routers → usuarios base → clientes de ejemplo.

---

## 3. Variables de entorno

### Aplicación

| Clave | Ejemplo | Descripción |
|---|---|---|
| `APP_NAME` | `ISPWatch` | |
| `APP_ENV` | `local` \| `production` | Controla CSP y HSTS en `SecurityHeaders` |
| `APP_KEY` | `base64:…` | **Obligatoria.** Cifra la clave de Google Maps del tenant |
| `APP_DEBUG` | `true` en local, **`false`** en producción | |
| `APP_URL` | `http://localhost:8000` | |
| `FRONTEND_URL` | `http://localhost:8000` | Respaldo de CORS |

### Base de datos

| Clave | Ejemplo | Descripción |
|---|---|---|
| `DB_CONNECTION` | `pgsql` | |
| `DB_HOST` | `aws-0-us-east-1.pooler.supabase.com` | |
| `DB_PORT` | `5432` | |
| `DB_DATABASE` | `postgres` | |
| `DB_USERNAME` / `DB_PASSWORD` | — | |
| `DB_SCHEMA` | `ispwatch_dev` \| `public` | **`public` = producción** |
| `DB_SSLMODE` | `require` (por defecto) | Supabase exige TLS. Sólo se baja a `disable` en CI, cuyo contenedor de PostgreSQL no tiene SSL |

> `DB_URL` **no debe definirse.** `ConfigurationUrlParser` la mezcla en *cualquier* conexión
> que se resuelva, incluida `sqlite`, y podría redirigir los tests a la base real.
> `config/database.php` omite la clave `url` en `sqlite` justamente por eso.
>
> **Esto ya pasó** (2026-08-21, `BITACORA_TECNICA.md` §51). Con `DB_URL` presente en `.env`,
> exportar `DB_HOST` y `DB_DATABASE` en la terminal para apuntar a una base desechable **no
> tuvo ningún efecto**: la URL gana sobre todas las demás claves, en silencio, y un
> `php artisan migrate` acabó escribiendo en el esquema `public` de producción.
>
> Antes de cualquier `migrate`, `db:seed` o `tinker` que escriba, comprueba la conexión
> **resuelta**, no la que crees haber configurado:
>
> ```bash
> php artisan tinker --execute="\$c=config('database.connections.pgsql'); \
>   echo \$c['host'].' / '.\$c['database'].' / schema='.\$c['schema'] \
>   .' / url='.(empty(\$c['url'])?'(vacia)':'DEFINIDA — ANULA EL RESTO').PHP_EOL;"
> ```
>
> **`DB_SCHEMA` ya no tiene valor por defecto** (2026-09-21, KAN-95 · P-39). Antes, si no
> estaba definida, `config/database.php` tomaba `public` —**producción**—: el olvido de una
> línea apuntaba la terminal de desarrollo a la base de los clientes. Ahora, fuera de
> producción, la aplicación **no arranca** sin esa variable y explica por qué.

#### El freno de mano de la consola

`App\Support\ProductionDatabaseGuard` frena cualquier comando de consola cuya conexión **ya
resuelta** apunte al esquema `public` de Supabase mientras `APP_ENV` no sea `production`:

```
$ php artisan migrate

 [WARNING] Este comando va a escribir en PRODUCCIÓN.
           Comando: migrate · host: aws-0-us-east-1.pooler.supabase.com · esquema: public

 Escribe el nombre del esquema para confirmar que sabes dónde estás escribiendo:
 >
```

* **Con terminal**, hay que teclear el nombre del esquema (`public`). No vale un «sí».
* **Sin terminal** (un script, un cron, la salida redirigida a un archivo) el comando se
  detiene y no llega a correr.
* **Escotilla:** `ISPWATCH_ALLOW_PRODUCTION_DB=true` en el entorno.
* **En `production` no actúa nunca**: allí `public` es el destino correcto y el contenedor
  corre sin terminal — preguntar sería una caída.

Pasan sin preguntar el diagnóstico (`migrate:status`, `db:show`, `db:table`, `db:monitor`,
`about`, `list`), el andamiaje que no toca la base (`make:`, `config:`, `route:`, `view:`,
`storage:`, `key:`, `optimize`), **`inventory:duplicate-identifiers`** —su razón de existir es
mirar producción antes de migrar (KAN-100)— y **`test`** — PHPUnit fuerza `sqlite :memory:` y tiene su
propia salvaguarda en `tests/TestCase.php`. `cache:clear` **sí** se frena: con
`CACHE_STORE=database` vacía la caché de producción.

Si añades un comando que sólo lee, agrégalo a `ALLOWED_COMMANDS` en
`app/Support/ProductionDatabaseGuard.php`. La lista es una excepción explícita: **lo que no
esté ahí se trata como escritura**, que es el lado seguro del error.

Un detalle que importa si tocas esto: el esquema «destino» es el **primero** del `search_path`
—`ispwatch_dev,public` escribe en desarrollo y sólo lee de `public`—, y la decisión se toma
sobre `config('database.connections.pgsql')`, la configuración **resuelta**, nunca sobre
`env()`, que es justo lo que engañó en agosto.

### Sesión, cache y cola

| Clave | Local | Producción |
|---|---|---|
| `SESSION_DRIVER` | `file` | `database` |
| `CACHE_STORE` | `database` | `database` |
| `QUEUE_CONNECTION` | `database` | `database` |
| `SESSION_LIFETIME` | `120` | `120` |
| `SESSION_ENCRYPT` | — | `true` |
| `SESSION_SECURE_COOKIE` | — | `true` |

### Autenticación SPA

| Clave | Descripción |
|---|---|
| `SANCTUM_STATEFUL_DOMAINS` | Dominios que reciben cookie de sesión. **Añade el host de Vite** en local |
| `CORS_ALLOWED_ORIGINS` | Lista separada por comas. Local: `http://localhost:8000,http://localhost:5173,http://127.0.0.1:8000,http://127.0.0.1:5173` |

### MikroTik

| Clave | Descripción |
|---|---|
| `MIKROTIK_CORE_SSH_HOST` / `_PORT` / `_USER` / `_PASS` | Acceso SSH al CORE |
| `MIKROTIK_CORE_SSH_KEY_PASSPHRASE` | Frase de la clave privada |
| `MIKROTIK_CORE_API_HOST` / `_PORT` / `_USER` / `_PASS` | Acceso API (8728) |
| `MIKROTIK_CORE_VPN_IP` | IP del CORE en el overlay |
| `MIKROTIK_USE_CORE_TUNNEL` | `true` en producción |
| `MIKROTIK_CORE_SSH_CONNECT_TIMEOUT` | Segundos para el *handshake* servidor→CORE (por defecto 8). Falla rápido si el CORE no responde |
| `MIKROTIK_WIREGUARD_TRANSPORT` | `false` (por defecto). Con `false`, todo router va por L2TP aunque la base diga `wireguard`: en el CORE el WireGuard es de otro aplicativo (§ 150). Para encenderlo hace falta un CORE donde el WireGuard sea de ISPWatch |
| `MIKROTIK_CORE_SSH_TIMEOUT` | Segundos de espera por la **salida** de un comando en el CORE (por defecto 15) |
| `MIKROTIK_CORE_SSH_EXEC_TIMEOUT` | Igual, pero para los comandos que hacen al CORE abrir un SSH **anidado** al cliente (lectura de interfaces WAN). Por defecto 25, acotado a 10-50 para no rebasar el límite del *gateway* |
| `MIKROTIK_TUNNEL_READY_TIMEOUT` | Segundos que se espera a que el `ssh -L` quede listo (por defecto 6) |
| `MIKROTIK_VPN_PASSWORD`, `MIKROTIK_IPSEC_SECRET` | Secretos de los scripts VPN generados |
| `PORTAL_IP` | IP del portal de pago. **La regla de firewall la deja accesible al cliente cortado** |

En producción la clave privada llega como `MIKROTIK_CORE_SSH_KEY_B64` (base64) y el comando
de arranque la materializa en `storage/keys/mikrotik_core_id_ed25519` con permisos `600`.

### Correo, S3 y WhatsApp

| Clave | Descripción |
|---|---|
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | SMTP (Brevo en producción) |
| `FILESYSTEM_DISK` | `local` en desarrollo, `s3` para documentos |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT` | S3 |
| `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_BUSINESS_ACCOUNT_ID` | WhatsApp Cloud API. **Sin ellas, el servicio registra un aviso y devuelve error controlado** |

### Chequeo de salud (`config/health.php`)

| Clave | Descripción |
|---|---|
| `HEALTH_CHECK_TOKEN` | Opcional. Si se define, `/health` lo exige en `X-Health-Token` o `?token=`; sin él responde 404. Sin definir, el endpoint queda abierto: no revela secretos |
| `HEALTH_SCHEDULER_EXPECTED` | `true` por defecto. En `false`, la ausencia de planificador no cuenta como fallo. **Déjalo en `true` en producción**: un scheduler no desplegado es precisamente el fallo silencioso que esto delata |
| `HEALTH_SCHEDULER_MAX_SILENCE` | Segundos sin latido antes de reportar fallo. `300` por defecto |
| `HEALTH_QUEUE_MAX_PENDING` | Trabajos encolados que se toleran. `500` |
| `HEALTH_QUEUE_MAX_AGE` | Segundos que puede esperar el trabajo más viejo. `900`. Importa más que la cantidad: mil trabajos moviéndose es carga, uno solo esperando quince minutos es un worker muerto |
| `HEALTHCHECKS_PING_URL` | URL de «sigo vivo» de Healthchecks.io (`https://hc-ping.com/<uuid>`). La llama `system:heartbeat` cada minuto; si los avisos dejan de llegar, Healthchecks alerta. Va **sólo en el componente del planificador**. Sin definir, no se envía nada y el latido local sigue igual |

### Converza · corte del panel por falta de pago (`config/services.php` → `converza`)

KAN-126. Ver ARQUITECTURA § 17.

| Clave | Descripción |
|---|---|
| `CONVERZA_URL` | Base de Converza, sin `/saas/estado` (p. ej. `https://converza.ejemplo.com`). **Vacía = no se consulta nada y nadie se corta** |
| `CONVERZA_SAAS_STATUS_TOKEN` | El **mismo valor** que `BRAIN_SAAS_STATUS_TOKEN` en Converza. Vacío = igual que arriba. Si no coincide, Converza responde 401 y el corte queda apagado sin error visible: sólo un `Estado SaaS: Converza respondió con error` con `status: 401` en el log |
| `CONVERZA_SAAS_STATUS_TIMEOUT` | Segundos de espera por petición (por defecto `3`). Pasado el plazo, el panel sigue abierto |
| `CONVERZA_SAAS_STATUS_CACHE_STORE` | Store de la caché del estado. Por defecto `file`, **no** el `CACHE_STORE` de la app: con `database` cada petición del panel sumaría un viaje a Postgres. En pruebas, `array` (`phpunit.xml`) |

Van en el **servicio web** de App Platform: el planificador no las necesita.

### Frontend (Vite)

| Clave | Descripción |
|---|---|
| `VITE_APP_NAME` | Nombre visible |
| `VITE_API_URL` | Base de la API. Por defecto `/api` |
| `VITE_SUPABASE_URL`, `VITE_SUPABASE_ANON_KEY` | **Residuales.** El frontend ya no accede a Supabase directamente |

---

## 4. Ejecución local

```bash
# Backend + Vite en un comando
npm run dev

# Full-stack con cola y logs (recomendado para depurar)
composer run dev        # serve + queue:listen + pail + vite

# Terminales separadas
php artisan serve
npm run vite
```

Aplicación en **http://localhost:8000**.

### Probar las tareas programadas

```bash
php artisan schedule:work                       # ejecuta el planificador en primer plano
php artisan billing:generate-monthly 2026-07    # una tarea concreta
php artisan billing:simulate                    # simulador del ciclo completo
```

---

## 5. Base de datos y migraciones

### Regla número uno

> **Desde local, las migraciones se aplican sólo en `ispwatch_dev`.** Producción (`public`)
> las recibe **en el despliegue**: el job `migrate` (*PRE_DEPLOY*) de App Platform corre
> `php artisan migrate --force` en cada push a `main` (`.do/deploy.template.yaml`).
> **No uses `migrate:both` desde tu máquina**: escribe también en `public`, o sea, cambia
> producción antes de que el código que la usa esté desplegado.

```bash
php artisan config:show database.connections.pgsql.schema   # debe decir ispwatch_dev
php artisan migrate:status                                   # qué falta
php artisan migrate                                          # sólo ispwatch_dev
php artisan db:sync-dev                                      # copia public → ispwatch_dev
```

`migrate:both` **se niega** si el host es Supabase, aunque `DB_SCHEMA` diga `ispwatch_dev` (la
salvaguarda de consola no lo detecta, porque el comando salta a `public` después de arrancar).
`db:sync-dev` migra sólo `ispwatch_dev` antes de copiar; si esa migración falla, no borra nada.
La escotilla sigue siendo `ISPWATCH_ALLOW_PRODUCTION_DB=true`. **Los seeders nunca corren sobre `public`**: crean filas de
demostración que contaminarían producción.

### Escribir migraciones

1. **Portables a SQLite.** Los tests corren sobre SQLite en memoria. SQL exclusivo de
   PostgreSQL (`information_schema`, `REGEXP_REPLACE`, índices parciales) rompe **toda** la
   suite Feature. Protégelo por driver:

   ```php
   if (DB::getDriverName() === 'pgsql') {
       DB::statement('CREATE UNIQUE INDEX ... WHERE ...');
   }
   ```

2. **Idempotentes.** Usa `Schema::hasColumn()` / `hasTable()` antes de alterar: las
   migraciones se aplican sobre esquemas que pueden diferir.

3. **Backfill explícito para permisos.** Un permiso nuevo en `Permissions.php` **no llega
   solo** a los roles ya existentes: el frontend lee `role.permissions` de la base. Añade
   una migración de backfill (ver `2026_07_27_120000_backfill_admin_roles_manage_document_templates`).

### Secuencias desincronizadas

PostgreSQL puede quedar con secuencias por detrás del `MAX(id)` tras importaciones
manuales. El trait `FixesSequences` lo corrige al crear, y hay comando manual:

```bash
php artisan db:fix-sequences --all
php artisan db:fix-sequences --table=customer_profile
```

---

## 6. Pruebas

```bash
php artisan test                          # toda la suite
composer run test                         # limpia config y ejecuta
php artisan test tests/Feature/Billing    # sólo facturación
php artisan test --filter=FirstInvoice    # por nombre
```

> **Memoria.** La suite completa usa ~300 MB (~2.400 tests, 2026-12-10). Con el `memory_limit`
> de 128 MB que trae el PHP de Herd revienta con `Allowed memory size ... exhausted`, y
> `php -d ... artisan test` no sirve porque el `-d` no llega al proceso hijo. Usa
> `php -d memory_limit=1G vendor/bin/phpunit` o sube el límite en el `php.ini`.

**Entorno de pruebas:** SQLite `:memory:`, `BCRYPT_ROUNDS=4`, cache/sesión en array,
cola `sync`, correo `array`. Definido en `phpunit.xml` y reforzado en `.env.testing`
(que no se versiona: parte de `.env.testing.example`).

**Estado:** 358 tests, **0 fallos** (2026-08-03). Hasta 2026-07-30 había 34 fallos permanentes —
19 de andamiaje de Breeze que probaba rutas y componentes inexistentes, 10 de documentos que
falseaban el disco `public` mientras el código escribe en `s3`, y el resto residuos del
esqueleto de Laravel. Se eliminaron los muertos y se arreglaron los reales: una suite con
fallos crónicos no es una red de seguridad, porque nadie la mira.

**CI:** `.github/workflows/tests.yml` ejecuta la suite dos veces, en SQLite y en
**PostgreSQL 16 + PostGIS**. Sólo el segundo puede detectar el booleano comparado con
cadena, el `LIKE` sensible a mayúsculas y los índices parciales.

**La salvaguarda de `tests/TestCase.php`.** La suite usa `RefreshDatabase`, que ejecuta
`migrate:fresh`: apuntarla por error a la base real la deja vacía, y el `.env` local
apunta a Supabase. Por eso cada `setUp` comprueba la conexión **ya resuelta** (no la
configuración escrita, que un `DB_URL` perdido puede reescribir sin cambiar el nombre de
la conexión) y aborta salvo en dos casos:

| Motor | Se admite si |
|---|---|
| `sqlite` | la base es `:memory:` — nunca un archivo del proyecto |
| `pgsql` | es **desechable**: host local (`127.0.0.1`, `localhost`, `::1`, `postgres`) y base terminada en `_test` — o sea, el contenedor del CI |

> Hasta el 2026-07-31 la salvaguarda exigía driver `sqlite` **y nada más**, así que el job
> de PostgreSQL abortaba en todos los tests con base de datos y nunca llegó a ejecutar una
> sola aserción. Si necesitas correrlo en local, levanta un Postgres desechable
> (`ispwatch_test` en `127.0.0.1`); apuntar la suite a Supabase seguirá abortando, y debe
> seguir haciéndolo.

### Cobertura actual (51 archivos, 413 tests)

| Suite | Archivos |
|---|---|
| `Feature/Billing` | `AutoCutoffTest`, `AutoReconnectOnPaymentTest`, `BillingEventTimeTest`, `BillingModuleTest`, `DeleteInvoiceTest`, `FirstInvoiceFreeMonthsTest`, `FirstInvoiceProrationTest`, `MarkInvoiceUnpaidTest`, `PaymentReminderTest`, `PaymentsListFilterTest`, `ReconcileSuspensionsTest`, `RouterMonthlyBillingTest`, `VerifyAutomaticCutsTest`, `VerifyMonthlyBillingTest` |
| `Feature/Documents` | `BillingPdfDownloadTest`, `CustomerContractSignTest`, `DocumentTemplateControllerTest`, `InstallationSheetSignTest` |
| `Feature/Auth` | `ApiAuthorizationTest` (42: permiso por endpoint, OR, bypass admin, unión de permisos), `ApiLoginTest` (7: login real, verificación, rate limit), `RolePermissionsSyncTest` (7) |
| `Feature/Router` | `RouterOutageTest` |
| `Feature/Inventory` | `InventoryImportTest` |
| `Feature` (raíz) | `BillingTest`, `StaffDeletionTest`, `SecurityHeadersTest`, `TemplateRendererFallbackTest`, `TemplateRendererBlockPlaceholdersTest`, `TemplateRendererAdvancedModeTest`, `TemplateRendererPageSetupTest` (papel por plantilla, verificado sobre el `/MediaBox` del PDF real), `TenantBrandingConfigTest`, `TenantLogoUploadTest` |
| `Unit` | `CoreSshExecTest`, `FirewallRulesManagerTest`, `InterfaceReaderTest`, `NormalizesRouterCommentTest`, `PppProfileManagerTest`, `WireguardTransportTest` |
| `Unit/Services` | `PlaceholderResolverTest`, `BlockPlaceholderResolverTest`, `BlockMarkerInjectorTest`, `TemplateSanitizerTest`, `AdvancedTemplateSanitizerTest`, `TemplateDiagnosticsTest` |
| `Unit/Spikes` | `CssTidyExtractStyleBlocksSpikeTest` (prueba aislada de `Filter.ExtractStyleBlocks`, no forma parte del sanitizer de producción) |

**Zona sin cobertura relevante:** la lógica de negocio de clientes, prospectos, sectoriales,
soporte y gastos. La **autorización** de todos ellos sí está cubierta.

### Cuidado con SQLite

Diferencias que los tests **no** detectan y sí rompen en producción:

| Aspecto | PostgreSQL | SQLite |
|---|---|---|
| Comparar `boolean` con `'active'` | `SQLSTATE 22P02` | Coincide con cero filas, silenciosamente |
| `LIKE` | **Sensible** a mayúsculas | Insensible |
| Índices parciales | Soportados | No |
| Ids tras el rollback de `RefreshDatabase` | La secuencia **no** se revierte: el siguiente test empieza donde quedó el anterior | El `AUTOINCREMENT` se recicla: cada test vuelve a empezar en 1 |

Cuando el filtrado sea insensible a mayúsculas, usa `ilike` seleccionado por driver.

**Nunca des por hecho un id concreto.** Un test daba por sentado que la primera fila de
`role` recibía el id 1 —el que `CheckPermission` trata como superadministrador—, y en
PostgreSQL el rol nacía con id 77 a partir del segundo test del proceso, así que el
bypass "fallaba" con el código intacto. Si un test necesita un id fijo, fíjalo a mano
(`$role->id = 1; $role->save();`, ver `ApiAuthorizationTest::crearRol()`).

---

## 7. Compilación y despliegue

### Build

```bash
npm run build            # assets optimizados en public/build/
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### DigitalOcean App Platform

La app se define en `.do/deploy.template.yaml`: buildpack `php`, Ubuntu 22, región `atl`,
**egress con IP dedicada** (necesario para la lista blanca del CORE), despliegue automático
al hacer push a `main`.

| Componente | Comando de arranque |
|---|---|
| `migrate` (job, `kind: PRE_DEPLOY`) | `php artisan migrate --force` |
| `ispwatch` (web) | Materializa la clave SSH → `heroku-php-apache2 public/` |
| `worker` | Materializa la clave SSH → `php artisan queue:work --tries=1 --timeout=120 --sleep=3 --max-time=3600` |

> **Las migraciones NO van en el arranque del web.** Estuvieron ahí hasta el 2026-09-10 y ese
> día tumbaron un despliegue: el contenedor arrancaba, se ponía a migrar y no llegaba a
> `heroku-php-apache2` hasta terminar. App Platform sondea el puerto a los pocos segundos —con
> los valores por defecto, nueve fallos de diez en diez segundos: **unos 90 s**— no obtuvo
> respuesta y declaró *«did not respond to health checks»*, un mensaje que no menciona la base
> de datos y manda a buscar el fallo donde no está. El despliegue se revirtió y el arreglo que
> traía se quedó horas sin llegar a producción. Ver § 60 de la bitácora y P-DEPLOY-1.
>
> Un job `PRE_DEPLOY` separa las dos preguntas —¿migró bien? y ¿arrancó bien?— y si falla,
> detiene el despliegue dejando los contenedores viejos sirviendo.

### El planificador

Desde 2026-07-30 la especificación incluye un tercer componente, `scheduler`, que ejecuta
`php artisan schedule:work`. **Antes no existía**, y sin él nada del ciclo automático
ocurre: no se factura, no se recuerda, no se corta, no se recolecta tráfico. Es un fallo que
ya se materializó en producción.

> 🔧 Falta **aplicar** la especificación en DigitalOcean para que el componente exista de
> verdad. Alternativa si se prefiere un cron externo:
> `* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1`

Verificación de que está funcionando:

```bash
php artisan billing:verify-monthly        # debe reportar 'ok', no 'no_show'
php artisan billing:verify-cuts
```

**Al agendar una tarea con `withoutOverlapping()`, pásale siempre un vencimiento menor que
su intervalo** (`->hourly()->withoutOverlapping(55)`, `->everyFiveMinutes()->withoutOverlapping(4)`).
Sin argumento, Laravel deja el candado 24 horas en la base. Si el proceso muere a mitad —el
contenedor del planificador se recicla cada hora y en cada despliegue—, la tarea no vuelve a
correr hasta el día siguiente, y no lo avisa nada. `ScheduledTaskLockExpiryTest` falla si se
olvida. Ver § 89 de la bitácora.

Para ver qué candado está tomado en producción (sólo lectura):

```sql
SELECT key, to_timestamp(expiration) AT TIME ZONE 'UTC' AS vence_utc FROM cache_locks;
```

La clave es `…framework/schedule-<sha1(expresión cron + "php artisan <comando>")>`.

### Checklist previo a producción

- [ ] `APP_DEBUG=false`
- [ ] `APP_KEY` definida y **la misma** que cifró los datos existentes
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`
- [ ] `SANCTUM_STATEFUL_DOMAINS` y `CORS_ALLOWED_ORIGINS` con el dominio real
- [ ] Migraciones aplicadas en **ambos** esquemas
- [ ] Worker de cola activo
- [ ] **Planificador activo**
- [ ] Clave SSH del CORE materializada y con permisos `600`
- [ ] IP de egreso en la lista blanca del CORE

---

### Publicar una versión

**Desde 2026-08-19 el producto está versionado.** Antes no lo estaba de verdad: el
único tag era `v1.0.0-beta` (mayo de 2026) con 395 commits encima, y la pantalla de
Sistema mostraba `v1.0.0` escrito a mano dentro de un `<p>`. Nadie podía responder
«¿qué versión tiene este cliente?» sin leer el log de git.

**SemVer**, con este criterio:

| | Cuándo |
|---|---|
| **MAYOR** | El ISP tiene que hacer algo para seguir operando: se retira un endpoint público, cambia el significado de un campo que ya se consumía, o una migración exige intervención manual |
| **MENOR** | Función nueva compatible hacia atrás. Es lo normal |
| **PARCHE** | Corrección de un fallo, sin función nueva |

**La versión del producto NO es la de la API partner.** `/api/v1/partner` tiene su
propio contrato y su propio ciclo (`docs/openapi/`), justamente para que ISPWatch
pueda avanzar sin romperle nada al integrador. Que el producto pase a 2.0.0 no
convierte a la API en v2.

Tres cosas se mueven **juntas** al publicar, y `VersionConsistencyTest` falla si se
separan:

```bash
# 1. config/version.php  → number + released_at
# 2. CHANGELOG.md        → nueva entrada "## [1.1.0] — 2026-09-04" arriba del todo
# 3. el tag, una vez fusionado en main:
git checkout main && git pull
git tag -a v1.1.0 -m "ISPWatch 1.1.0"
git push origin v1.1.0
```

El número que ve el usuario sale de `GET /api/system/version`, **no** del bundle:
un valor escrito en la plantilla gana sobre el del servidor, nadie lo nota porque
*parece* bien, y además el bundle puede venir cacheado de un despliegue anterior.
Hay una prueba que rechaza cualquier `v1.2.3` escrito a mano en `Settings.vue`.

Qué va en el CHANGELOG y qué no: ahí va **lo que le cambia al usuario, en su
idioma**. El porqué de cada decisión, las causas raíz y la deuda aceptada van en
`BITACORA_TECNICA.md`, que es otro documento y mucho más largo a propósito.

## 8. Comandos Artisan

### Facturación

| Comando | Descripción |
|---|---|
| `billing:generate-monthly {period?}` | Genera facturas. Sin argumento deriva el periodo por router; `YYYY-MM` fuerza uno y **salta el gate de hora**. Sale con **1** si algún cliente o router falló, aunque los demás se hayan facturado; el detalle va al log (`[BILLING-RUN]`) y a `billing_action_logs` |
| `billing:first-invoice {customer...}` | Emite a mano la **primera factura** (prorrateo del mes en curso) de clientes ya creados. Misma vía que el alta e **idempotente**: si el mes ya tiene mensualidad no hace nada |
| `billing:retry-failed` | Reintenta filas `failed` de **mensualidades** (`generate_monthly_invoice`) con `next_retry_at` vencido. Un reintento que revienta suma un intento y no frena al resto del lote |
| `billing:verify-monthly` | Auditoría de no-show. **No escribe nada** |
| `billing:verify-orphan-payments {--tenant=} {--min=} {--limit=} {--no-mail}` | Auditoría de caja: dinero recibido que no respalda factura ni saldo a favor. **No escribe nada** |
| `billing:audit-books {--tenant=} {--detail=C1,C6} {--limit=} {--json} {--mail} {--warnings-ok}` | **Cierre de libros**: las catorce invariantes contables. **No escribe nada**. Sale con 1 si hay críticos |
| `billing:statement --tenant= {--month=YYYY-MM} {--since=} {--target=} {--tolerance=} {--json}` | Extracto conciliable de un mes bajo todos los criterios. `--target` señala qué diferencia explica el desfase que reclama un cliente. **No escribe nada** |
| `payments:link-methods {--tenant=} {--apply}` | Enlaza pagos con su forma de pago del catálogo (`payment_method_id`) por nombre **único** del mismo tenant y reporta por tenant lo que queda como «método histórico». **Sin `--apply` no escribe** y funciona incluso antes de la migración. Idempotente. Ver KAN-109 |
| `billing:send-reminders` | Recordatorios de pago |
| `billing:void-courtesy {period?}` | Anula facturas de planes de cortesía |
| `billing:generate-tenant {tenant} {period} {--dry-run}` | Facturación puntual por tenant |
| `billing:simulate` | Simulador del ciclo |

### Cortes

| Comando | Descripción |
|---|---|
| `billing:auto-cut` | Corte automático por router |
| `billing:process-overdue` | Procesamiento manual de morosos |
| `billing:reconcile-suspensions` | Re-corta a los suspendidos en BD no confirmados en el router |
| `billing:reconcile-reconnections` | Reabre a los activos en BD cuya reconexión no confirmó el router (P-29) |
| `billing:verify-cuts` | Auditoría de no-show de cortes |
| `billing:repair-paid-suspended {--tenant=} {--apply}` | Reconecta a los que ya pagaron pero quedaron marcados suspendidos. **Arranca en dry-run**; delega en `reactivateIfCleared()` para no duplicar reglas |
| `inventory:adopt-converted-prospect-devices {--tenant=} {--apply}` | Pasa al cliente los equipos instalados en órdenes de prospectos que se convirtieron antes de P-74 (quedaron `installed` con `customer_id` null). **Arranca en dry-run**; delega en `InventoryLedger::adoptInstallationCustomer()`, la misma regla que usa `mark-converted` |

#### Reconexión al pagar: las dos señales

`BillingService::reactivateIfCleared()` decide si un cliente "está cortado" mirando **BD o
router**, y le basta con una:

```php
$cutInDb     = $profile->status === false || $serviceStatus === 'suspendido';
$cutOnRouter = $latest && $latest->action === SuspensionActionLog::ACTION_SUSPEND;
```

Ojo con `$cutOnRouter`: **no** filtra por `STATUS_SUCCESS`. Filtrarlo era el bug del § 43 de
la bitácora — un corte que quedó en `failed` dejaba a la BD en `suspendido` y al cliente
fuera de la reconexión, y encima `billing:reconcile-suspensions` (que barre por
`status = false`) lo volvía a cortar tras pagar. Si vas a tocar esta condición, la prueba que
lo ancla es `a_customer_whose_cut_log_failed_is_still_reconnected_after_paying`.

Dos invariantes más que conviene no romper:

- **`retirado` / `cancelado` nunca se reactivan con un pago** — se filtran con
  `CustomerProfile::BILLABLE_SERVICE_STATUSES`, el mismo vocabulario del ciclo mensual.
- **La BD se corrige aunque el router falle.** Deliberado: dejar `status = false` en alguien
  que ya pagó garantiza que el reconciliador lo re-corte. El fallo se reporta en
  `reactivation.router_ok` y queda como `UNSUSPEND/failed`. Lo reintenta (cada 5 min, con el
  backoff de cada fila) `billing:reconcile-reconnections` (P-29), que pasa por `attemptReconnection()` igual que el
  pago: si cambias el preflight o el candado, cambian los dos caminos a la vez.

El aviso previo al cobro sale de `suspensionStatusFor()`, que evalúa **las mismas dos
señales** a propósito: si el aviso y la acción usaran criterios distintos, el panel podría
decirle al cajero "está suspendido" y luego no reconectar (o al revés).

### Red

| Comando | Descripción |
|---|---|
| `traffic:collect` | Muestrea contadores WAN (routers con `historial_trafico`) |
| `traffic:prune {--days=30}` | Poda muestras finas |
| `router:diagnose-wan` | Diagnóstico de interfaz WAN |

### Contratos

| Comando | Descripción |
|---|---|
| `contracts:remind-unsigned [--after=24] [--dry-run]` | Un recordatorio por enlace de firma sin usar. **Emite un enlace nuevo**: el token original sólo existe hasheado, así que reenviarlo es imposible por diseño |

### Base de datos y mantenimiento

| Comando | Descripción |
|---|---|
| `migrate:both [--fresh] [--seed] [--path=] [--force]` | Migraciones en ambos esquemas. **Se niega contra Supabase**: `public` migra en el despliegue (§ 5) |
| `db:sync-dev [--no-migrate] [--tables=] [--yes]` | Migra `ispwatch_dev` y copia en él los datos de `public` |
| `db:fix-sequences [--table=] [--all]` | Repara secuencias |
| `inventory:duplicate-identifiers [--tenant=]` | Lista seriales y MAC repetidos dentro de un tenant **ignorando mayúsculas**. **No escribe nada**; sale con código 1 si encuentra algo. Correrlo ANTES de la migración `2026_09_21_000001`, que aborta mientras queden duplicados (KAN-100) |
| `documents:migrate-to-s3 [--dry-run]` | Migra documentos locales a S3 |
| `documents:audit-storage [--tenant=] [--show=50]` | Solo lectura: documentos sin archivo en S3, perdidos frente a error de consulta (P-9) |

### Observabilidad

| Comando | Descripción |
|---|---|
| `system:heartbeat` | Deja constancia de que el planificador está vivo. Agendado **cada minuto**; lo lee `/health` para alertar **por silencio**. No lo llames a mano salvo para probar: su valor está en que lo ejecute el planificador |

Para ver el estado completo del sistema no hay comando: es un endpoint, porque tiene que
poder consultarse desde fuera cuando la aplicación no está bien.

```bash
curl -s https://ispwatch-crm.app/health | python -m json.tool
```

Devuelve 200 con `"status":"ok"`, o **503** con `"status":"degraded"` y la lista de
componentes en `failing`. Ver `ARQUITECTURA.md` § 16 y `API_REFERENCE.md` § 3.

### Permisos

| Comando | Descripción |
|---|---|
| `permissions:sync [--dry-run] [--tenant=]` | Añade a los roles canónicos los permisos que les falten según `App\Constants\Permissions`. **Aditivo**: nunca quita. No toca roles personalizados |

---

## 9. Convenciones de desarrollo

### Dónde va cada cosa

| Tipo de cambio | Dónde |
|---|---|
| Nuevo endpoint | `routes/api.php` + controlador + `FormRequest` |
| Regla de negocio | `app/Services` |
| Regla de facturación **pura** | `app/Billing` |
| Comando RouterOS | `app/Services/MikroTik/<Recurso>Manager` |
| Permiso nuevo | `app/Constants/Permissions.php` **+ migración de backfill** |
| Cambio de esquema | `database/migrations` + `migrate` en `ispwatch_dev` (producción migra al desplegar) |
| Página nueva | `resources/js/pages` + `router/index.js` con `meta.permission` |
| Llamada HTTP nueva | `resources/js/services/api/<dominio>.js` |

### Reglas obligatorias

1. **Nunca derives el tenant del request.** Usa siempre `auth()->user()->tenant_id`
   o el trait `BelongsToTenant`.
2. **Nunca confíes en un `user_id` del cuerpo.** Séllalo desde `$request->user()->id`
   (patrón ya aplicado en `payments.created_by` y `expenses.created_by`).
3. **Un cliente de otro tenant se reporta como inexistente**, no como prohibido: evita
   enumeración entre tenants.
4. **Los importadores no consultan por fila.** Precarga los modelos en bloque; con 200 filas
   se alcanza el `504` del gateway.
5. **Cada permiso nuevo necesita backfill** de los roles ya sembrados.
6. **Los comandos RouterOS usan comillas planas** `"` en los compuestos; el escapado lo
   añade `coreSshExecCommand()`. Envuelve todo statement en `:do {} on-error={}`.
7. **Verifica el `exit-code`** de `ssh-exec`: un código distinto de cero se reportaba como
   éxito y ocultaba fallos reales.
8. **Toda ruta nueva lleva su permiso.** La guarda de `vue-router` es cosmética: quien llame
   la API directamente la evita. Añade además un caso a `ApiAuthorizationTest`.
9. **Los permisos de LECTURA pueden llevar varios valores** (`permission:a,b`, semántica OR)
   cuando son datos de referencia que otra pantalla necesita. Los de ESCRITURA, nunca.
10. **Si un permiso de escritura es lo único que deja ver algo, falta un permiso de lectura.**
    El bloque de cartera de una orden de instalación —valor, abono, saldo— se abría con
    `edit_discount`, etiquetado «Editar Descuento». Quien administraba roles no tenía forma
    de adivinar que esa casilla era la que mostraba el valor, y el rol Técnico no tenía
    ninguna que marcar. Se separó en `view_installation_cost` (lectura) + `edit_discount`
    (escritura). El patrón: el filtrado de campos y la ruta de guardado responden a puertas
    distintas, y la respuesta declara ambas (`can_view_billing` / `can_edit_billing`) para
    que el frontend no pinte un formulario que la API va a rechazar.
10. **Un token que viaja al exterior se guarda hasheado, nunca en claro.** Vale para las
    llaves de la API pública y para los enlaces de firma remota
    (`contract_signature_links.token_hash`). La consecuencia hay que asumirla de frente:
    si el token no se puede recuperar, **no puede existir un "reenviar"** — se emite uno
    nuevo y se revoca el anterior. No inventes una columna en claro para ahorrarte ese
    diálogo con el usuario.
11. **Un `SoftDeletes` nuevo obliga a auditar cada lectura que SÍ debe ver lo retirado.**
    `SupportTicket` lo usa desde el PR C y ahí «borrado» significa **archivado**. El *global
    scope* excluye las filas en todas partes a la vez —que es la ventaja— y en silencio —que
    es el riesgo—. Antes de añadirlo, haz la lista de consultas que deben seguir viéndolas y
    ponles `withTrashed()` con su comprobación de permiso: en tickets son el detalle, el
    historial, los cargos y los adjuntos. Y en un contrato congelado hacia fuera, escribe
    además el `whereNull(...)` explícito: no debería depender de que nadie añada un
    `withTrashed()` por descuido.

    Cuidado con el guardia: `forceDelete()` dispara **también** el evento `deleting`, así que
    para distinguir archivar de destruir se comprueba `isForceDeleting()` dentro de `deleting`,
    no un `forceDeleting` aparte. Y el vocabulario cuenta: si hacia el usuario es «archivar»,
    `deleted_at` va en `$hidden` y expones un atributo con el nombre del negocio.

12. **`Rule::requiredIf(false)` no desactiva las reglas que van a su lado.** Se colapsa a una
    cadena vacía, y `[Rule::requiredIf($cond), 'accepted']` sigue exigiendo `accepted` cuando
    la condición es falsa. Si un campo sólo aplica en ciertos casos, **añade la clave al array
    de reglas** dentro de un `if`, en vez de declararla siempre con una condición dentro.

13. **El `z-index` sale de la escala con nombre, nunca de un número a mano.**
    `resources/css/app.css` declara `.z-app-dropdown`, `.z-app-modal` y `.z-app-toast`, en ese
    orden. Un `z-[9999]` suelto es como se abrió el agujero que dejaba los avisos detrás de los
    modales: el número de al lado no se ve desde donde se escribe. Hay un test
    (`NotificationLayeringTest`) que recorre los `.vue` y falla si alguien vuelve a hacerlo.

    Y para avisar al usuario, **no montes un `<NotificationToast>` nuevo ni un contenedor
    propio**: importa `useNotifications()`. El contenedor es uno solo, `NotificationHost`,
    montado en `App.vue`.

14. **Una acción destructiva se bloquea en el ENDPOINT, no ocultando el botón.**
    Ocultar el botón es buena experiencia y cero seguridad: un `curl` con el permiso llega
    igual. Cuando el usuario **tiene** el permiso pero la operación no procede para ese
    recurso, responde **422 con un mensaje que diga cuál es el camino correcto**, no 403 — no
    le falta autorización, le falta que la operación tenga sentido. Es lo que hacen
    `DELETE /billing/invoices/{id}` (anula en vez de borrar) y el archivado de tickets con un
    cargo vivo.

15. **Antes de ofrecer un valor en un desplegable, compruébalo contra el CHECK.**
    La pantalla de edición de facturas ofrecía «Pendiente de pago» durante meses.
    `invoices.status` no admite `pending`: PostgreSQL lo rechaza con un 23514 y **SQLite lo
    acepta**, así que la suite no lo veía. Si una columna tiene un CHECK, la lista de opciones
    y la regla `in:` del validador salen de ahí, no de la memoria.

16. **El estado de un ticket NO se escribe: se transiciona.**
    `PUT /support/{id}` ignora `status` a propósito. Para moverlo hay que pasar por
    `PATCH .../status`, que valida el ESTADO ORIGEN contra `App\Support\TicketWorkflow`, y
    cerrar/reabrir tienen endpoint propio con sus requisitos. Si añades un camino que cambie
    `status_id`, hazlo pasar por `transicionar()` o te saltarás la matriz, los timestamps que
    declara el catálogo y el evento del historial.

    **Al añadir un estado al catálogo**, declara su `legacy_code`: es lo que mantiene congelado
    el contrato del integrador y lo que hace que las estadísticas lo cuenten. Un estado sin
    equivalencia sale por `/v1/partner` con su propio código y desaparece de los tableros.

17. **Una ruta pública lleva su propio limitador por IP.** Sin usuario autenticado no hay
    otra cosa que contar (`throttle:public-contract` en `AppServiceProvider`), y además un
    techo por recurso: los 5 intentos de verificación de `ContractSignatureLink` protegen
    un enlace concreto, el limitador protege al servidor de un barrido.

### Añadir una operación que ya existe por otro camino

Si una operación va a tener **dos entradas** (por ejemplo firmar un contrato: presencial
con empleado autenticado y remota por enlace), la lógica va a un servicio compartido —
`ContractSigningService` es el caso de referencia — y los controladores quedan como
adaptadores de autorización. Lo que se protege no es la elegancia: la reserva del
consecutivo y el candado de "un solo contrato vigente" duplicados en dos sitios acaban
divergiendo, y cada divergencia es un hueco permanente en la numeración legal del ISP.

En el frontend aplica lo mismo: `SignaturePad.vue` es un componente compartido porque la
firma presencial y la remota producen el **mismo PDF** con el mismo valor legal, y una
diferencia sutil entre ambas —la detección de tinta, sobre todo— sería un contrato firmado
en blanco según por dónde entró el cliente.

### Los cuatro desenlaces de un `ssh-exec` (y el que falta si añades uno)

Todo empuje al router del cliente pasa por el CORE con `/system ssh-exec`, y su salida se
clasifica en `DetectsSshExecFailures` **antes** de que ningún manager la interprete:

| Detector | Qué ocurrió | Qué NO hay que revisar |
|---|---|---|
| `isSshExecConnectionFailure()` | La sesión no se abrió | Ni el comando, ni las credenciales |
| `isSshExecAuthFailure()` | Se abrió y el cliente rechazó la clave | Ni el comando, ni el plan/perfil |
| salida vacía | No se puede confirmar nada | — (se trata como fallo a propósito) |
| `isSshExecCommandFailure()` | El cliente ejecutó y rechazó la orden | — |

Los tres primeros significan **que en el router no corrió nada**. Reportarlos con el texto
del cuarto —que es lo que pasaba con el fallo de autenticación hasta el 2026-09-22— manda al
operador a revisar una cola, un plan o un perfil que nunca se llegaron a tocar.

**Si añades un camino nuevo que empuje al router**, las cuatro comprobaciones van en ese
orden y las cuatro son obligatorias. El orden importa: `authentication failure` contiene la
palabra «failure», así que el detector genérico se lo come si va primero.

**El escapado de la contraseña no es el del comando.** El comando lleva una capa de
`addslashes()`; la contraseña se neutraliza aparte con `strtr()` sobre `\`, `$` y `"`, porque
dentro de una cadena de RouterOS los tres significan algo. Nunca encadenes `str_replace()`
ahí: el segundo reemplazo vuelve a escapar las barras que metió el primero.

### Nada de red dentro de una petición sin preguntar antes

Cualquier camino que empuje algo a un router pregunta primero si el equipo se puede gestionar.
La pregunta se hace en dos alturas y cada una tiene su sitio:

| Pregunta | Quién la responde | Dónde se usa |
|---|---|---|
| ¿Este **router** es operable? (credenciales, y dirección o VPN) | `Router::manageabilityIssue()` | `RouterProvisioningService::suspendCustomer()` y `unsuspendCustomer()` |
| ¿Se dan las condiciones para reconectar a **este cliente**? | `ReconnectionPreflight::check()` | `BillingService::reactivateIfCleared()` |

**Por qué falló un corte o una reconexión: pregúntaselo al servicio.** Después de
`suspendCustomer()` / `unsuspendCustomer()`, `RouterProvisioningService::lastError()` trae el motivo
de **ese** intento (lo que dijo el router, o por qué no se intentó). No lo reconstruyas leyendo «el
último `suspension_action_logs` del cliente»: cada acción reutiliza su fila abierta, así que la más
nueva puede ser la de la acción contraria. Eso mostró en Tocaima el error de una reconexión al
suspender (bitácora § 152). Es un valor de la instancia: pide el servicio una vez y usa la misma.
Si el texto no lo lee un cajero, se puede mostrar; en el flujo de cobro, no (§ 72).

La segunda delega la primera. **No repitas la lista de campos** en un tercer sitio: contra un
equipo dado de alta a medias la sesión SSH no falla, espera, y si eso ocurre dentro de una
petición que además escribe dinero, el gateway la corta con un 504, el usuario ve un error por
algo que sí se guardó y lo repite. Así aparecieron los cobros dobles del recaudo (§ 72 y § 73
de la bitácora).

### Una marca que impide cobrar (`no_charge`)

`customer_installations.no_charge` y `support_ticket.no_charge` marcan la visita que **no
se le factura al cliente** (mantenimiento, garantía). Si tocas alguno de los dos módulos,
tres reglas que no son obvias leyendo el esquema:

1. **La marca se comprueba donde se emite el dinero, no en el modelo.** En instalaciones,
   `CustomerInstallationController::updateBilling()` salta `InstallationBillingService`; en
   tickets, `generateCharge()` responde 422 antes de validar nada más. Si añades un tercer
   camino que facture una visita, el guardia hay que ponerlo ahí también — no hay un
   observador que lo haga por ti, y ponerlo en el modelo obligaría a que el modelo supiera
   de facturas.

2. **Los campos NO se filtran por permiso**, a diferencia del resto de la cartera
   (`stripBillingFields()`). Es deliberado: el técnico sin `view_installation_cost` tiene
   que ver «no le cobres», y la marca no revela ninguna cifra. Si añades el campo a otra
   respuesta, no lo escondas.

3. **Cambiarla después de crear la orden exige permiso; ponerla al crear, no.** Quien
   agenda es quien sabe si va de garantía, y exigirle `edit_discount` dejaría el botón
   inservible justo para quien lo usa. El comparador normaliza `''` y `null` para que
   reenviar el formulario entero no cuente como cambio (`guardNoChargeChange()`); si
   replicas el patrón, replica también esa normalización o provocarás 403 fantasma.

Y una que sí es de negocio: **no se ponen las cifras en cero solas**. Una orden marcada que
traiga valores se rechaza con 422. Borrar dinero en silencio es como se pierde la pista de
un abono que el cliente sí entregó.

**Una página pública no usa `apiClient`.** Su interceptor de `401` borra la sesión y
redirige a `/`; un cliente final sin sesión acabaría mirando la pantalla de acceso del
panel sin entender qué pasó. Usa una instancia propia de axios
(`services/api/public-contract.js` es el patrón).
10. **Las búsquedas de texto usan `whereLike`/`orWhereLike`**, jamás `like` ni `ilike` a pelo.

### La forma de pago de un pago va por id, nunca por nombre (KAN-109)

`payments` tiene dos columnas de forma de pago y **no son intercambiables**:

| Columna | Qué es | Quién la escribe |
|---|---|---|
| `payment_method_id` | Referencia estable al catálogo (FK SET NULL) | Alta, edición cuando se elige **otra** forma de pago, relleno |
| `method` | Nombre con que se registró el pago (constancia) | Alta, y edición sólo cuando se elige **otra** forma de pago. **Nunca** un renombrado ni el relleno |

Reglas para quien toque pagos:

- **Filtrar, agrupar o reportar por forma de pago = por `payment_method_id`.** Comparar por
  `method` era el bug: tras un renombrado, los pagos anteriores quedaban fuera. Para
  **mostrar**, usa `Payment::methodLabel()` (nombre vigente si está enlazado; si no, el texto)
  y carga la relación `paymentMethod:id,name` para no hacer N+1.
- **Para crear un pago fuera de `registerPayment`** (como `InstallationBillingService`), pasa
  por `BillingService::resolvePaymentMethod($tenantId, $id, $texto)`. No copies la
  lógica: el criterio de emparejamiento vive sólo en `PaymentMethodLinker` (mismo tenant,
  `trim` + `mb_strtolower`, coincidencia **única**), y lo comparten el alta, la migración y
  el comando. Si divergen, lo que enlaza el relleno y lo que enlaza el alta dejan de cuadrar.
- **Un valor vacío nunca borra la forma de pago.** En edición, `payment_method_id` nulo y
  `method` vacío significan "no tocar". Un select que abre sin selección no puede ser una
  orden de borrado.
- **No se "arreglan" pagos históricos adivinando.** Si un texto no empareja (nombre viejo,
  `cash`, duplicado en el catálogo), el pago se queda sin enlace y con su texto. Mapear un
  nombre viejo a una forma de pago actual cambia la contabilidad de ese pago: es decisión del
  ISP y se hace editando el pago, que queda auditado (`MoneyAuditObserver` vigila `method` y
  `payment_method_id`).
- La prueba que ancla todo esto es `tests/Feature/Billing/PaymentMethodLinkTest.php`.

### La ecuación del libro (todo lo que toque dinero)

Antes de tocar facturación, ten presente que **una factura se salda por cuatro caminos y
sólo uno deja fila en `payment_allocations`**:

| Camino | Dónde queda |
|---|---|
| Pago asignado | `payment_allocations.amount` |
| Saldo a favor aplicado | `customer_credits` (`applied`, negativo). **No crea asignación** |
| Faltante de un abono parcial | `invoices.carried_out` → `invoice_carryovers` |
| Cuota de un acuerdo de pago de instalación | `invoices.carried_out` → `invoice_carryovers` con `installment_number` |
| Anulación | `balance_due = 0`, `carried_out = 0` |

De ahí las dos invariantes que `BooksAuditService` verifica y que **tu código debe conservar**:

```
balance_due == total − asignado − saldo_aplicado − arrastrado_fuera     (por factura)
recibido    == asignado + ganado                                        (por cliente)
```

Tres consecuencias prácticas:

1. **Nunca recalcules `balance_due` como `total − allocated`.** Es la forma más fácil de
   borrar un saldo a favor ya aplicado y dejar al cliente debiendo algo que pagó. Resta
   también `customer_credits.applied` (`InstallationBillingService::syncPayment()` es el
   ejemplo, y es donde ya pasó).

2. **«Ganado» es `earned` menos `reversed`, no `credit_balance`.** El saldo actual no sirve
   para cuadrar caja: aplicarlo a una factura lo baja sin dejar asignación, y entonces ese
   dinero desaparece de los dos lados de la resta. Comparar contra `credit_balance` denunciaba
   a todo cliente que hubiera gastado su saldo.

3. **`carried_in` ya está dentro de `total`.** Entra como un ítem más de la factura; sumarlo
   aparte lo duplica.

Si recibes dinero por un camino nuevo, **acredita el excedente**: lo que no se asigna a una
factura tiene que volverse saldo a favor, o desaparece de los libros. Se comprueba corriendo
`php artisan billing:audit-books --tenant=N` — si tu cambio está bien, no sale ningún hallazgo.

**Cuotas de instalación: no inventes un camino nuevo para diferir un cobro.** El acuerdo de pago
reutiliza el arrastre (`InstallationInstallmentPlanner`): la factura madre saca lo financiado
por `carried_out` y cada cuota es una fila de `invoice_carryovers` con `installment_number` /
`installment_count`. Tres cosas que hay que respetar si tocas algo de eso:

> Desde 2026-11-25 el mismo planificador sirve a los cargos de ticket: recibe un
> `InstallmentPlan` (`fromInstallation()` / `forTicketCharge()`), no la orden. Si agregas otro
> origen diferible, crea su `InstallmentPlan` y su servicio delgado (ver
> `TicketChargeInstallments`), no otro planificador. El renglón de la cuota nombra el origen con
> `InstallmentPlan::conceptFor($madre)`.


- **Qué arrastres cobra una mensualidad lo decide un solo método**,
  `BillingService::chargeablePendingCarryovers()`: todos los faltantes y, de cada acuerdo, la
  cuota de número más bajo. La generación y la vista previa (`explainMonthlyInvoice`) lo
  llaman los dos; si filtras arrastres en otro sitio, la vista previa mentirá.
- **`InvoiceCarryover::pendingTotalFor()` ya sólo suma faltantes** («se cobra entero en la
  próxima factura»). Las cuotas pendientes van por `pendingInstallmentsFor()`.
- **Lo cobrado no se reescribe.** El planificador deja fijas las cuotas ya cobradas y reparte
  sólo lo que falta; lo que no cuadra es un 422, nunca un ajuste silencioso. Y una factura de
  cuota que sobra se **anula** con `voidInvoice()`, no se borra.

**Añadir una comprobación nueva:** un método `protected` en `BooksAuditService`, su nombre en
el array de `run()`, y devuélvela por `hallazgo()` pasando la **expresión SQL** del importe (no
el alias del `SELECT`: el agregado es otra consulta y el alias no existe ahí). Marca `critical`
sólo si hay plata que no cuadra; lo demás es `warning`, o el correo diario se vuelve ruido.

### Trampa: un umbral numérico jamás va como binding en SQL crudo

```php
->whereRaw('ABS(x - y) > ?', [0.01])   // ✗ en SQLite: SIEMPRE falso
->whereRaw('ABS(x - y) > ' . 0.01)     // ✓
```

PDO manda los `float` como **texto**, y SQLite —donde corren las pruebas— ordena todo número
por debajo de cualquier texto: `25000 > '0.01'` es **falso**. Con `<=`, siempre verdadero.

Lo grave es que no falla: **enmudece**. Una comprobación así no revienta, simplemente deja de
encontrar nada, y las pruebas del caso sano pasan por la razón equivocada. En PostgreSQL el
mismo código funciona, así que el error sólo aparece donde menos se mira.

Los umbrales son constantes de clase, no datos de fuera: interpólalos y no hay nada que
inyectar. Los bindings de **texto** (`LOWER(name) = ?`) no están afectados.

### Pago confirmado ≠ reconexión confirmada

Cuando un cliente suspendido por mora paga, ocurren **dos cosas distintas** que el sistema
tiene que contar por separado:

1. El **pago**, que es una operación financiera: se aplica dentro de una transacción y no se
   revierte nunca por un problema de router.
2. La **reconexión**, que depende de un equipo que puede no existir, no estar asignado, no
   tener credenciales o no responder.

La reconexión corre **después del commit** del pago (`BillingService::registerPayment()`), no
lanza nunca, y su resultado viaja en la respuesta. Si falla, el endpoint **sigue devolviendo
`201`**: un `500` haría creer al cajero que el pago no entró, y volvería a cobrarlo.

**El desenlace se nombra, no se deduce.** Usa `App\Support\ReconnectionOutcome`, un vocabulario
cerrado de nueve códigos (uno de éxito, `ya_reactivado`, `no_aplica` y seis `pendiente_*`). Cada
código trae su `message()` para el operador y su `action()` con la acción recomendada.

Tres reglas al tocar este camino:

- **Nunca supongas éxito por defecto.** El bug que originó esto era literalmente eso: un
  `$routerOk = true` que sólo se sobrescribía si había router e IP, así que un cliente sin
  router salía con «reactivado» sin que nadie hubiera tocado ningún equipo. Si no hubo
  confirmación del equipo, **no hubo reconexión**.
- **`reactivated` y `router_ok` responden preguntas distintas.** El primero es «se levantó el
  corte en la BD», el segundo es «el equipo confirmó». Pueden diverger, y cuando divergen el
  cliente pagó y sigue sin servicio. La BD se corrige igual a `activo` a propósito (si no,
  `billing:reconcile-suspensions` barre por `status = false` y vuelve a cortar a quien ya pagó);
  lo que no se puede hacer es llamar a eso «reconectado».
- **Si la condición se puede detectar antes, detéctala antes.** `ReconnectionPreflight` mira la
  ficha y el equipo antes de abrir nada. Lanzar un SSH sin datos no falla limpio: vuelve como un
  timeout genérico que el operador lee como «router caído» y se va a revisar un equipo sano.

Lo pendiente se registra en `suspension_action_logs.outcome` (**no** hay tabla nueva; `reason`
responde otra pregunta —qué originó la acción— y `error_message` es texto libre del equipo). De
ahí lo lee la alerta persistente de la ficha del cliente, vía
`BillingService::pendingReconnectionFor()`.

**Nada de secretos en la respuesta.** Lo que llega al navegador es el código, su motivo y su
acción: ni IP, ni usuario, ni contraseña, ni el error crudo del MikroTik. El detalle técnico se
queda en el log del servidor. Hay una prueba que lo fija.

El reintento manual (`POST /api/billing/customers/{id}/retry-reconnection`) exige
`execute_mass_actions`, no `register_payments`: cobrar en el mostrador y escribir en un
RouterBoard son atribuciones distintas. Va con candado por cliente (`409` si ya hay uno en
curso), porque dos procesos escribiendo la misma lista del RouterBoard es la carrera que
produce falsos positivos.

#### La reconexión tiene un plazo (KAN-128, parte B)

`attemptReconnection()` corre entera dentro de `TimeBudget::run()`: 18 s cuando hay un cajero
esperando, 90 s con `['background' => true]`. Los números están en `config/billing.php`, sin
variables de entorno a propósito: el pago promete menos de 25 s y la corrida del reconciliador
tiene que caber en su candado, así que se mueven juntos.

- **Si agregas una espera de red en la reconexión**, pásala por `TimeBudget::cap($timeout)` o
  llama a `TimeBudget::check()`. Una espera que no pregunta vuelve a dejar el pago sin tope. Sin
  plazo activo `cap()` devuelve lo mismo que recibe, así que no afecta a los cortes.
- **Nunca conviertas el vencimiento en «vacío».** Se lanza porque el protocolo lee el silencio
  como éxito.
- **Muchas capas atrapan `\Throwable`** y devuelven `success: false`. Por eso la verdad se decide
  arriba: un `true` es reconectado aunque llegara tarde; un `false` con el plazo vencido es
  `pendiente_en_curso`.
- **Una puerta nueva que reconecte** pasa por `unsuspendCustomer()`, que toma `ReconnectionLock`
  solo. Para saber si está ocupado usa `ReconnectionLock::busy()`, que mira sin tomarlo.
- **Para pintar el estado de un cliente** usa `SuspensionActionLog::openReconnections()` +
  `pendingSummary()`. `status = true` no alcanza.

En pruebas, `TimeBudget::useClock()` permite un router «colgado 60 s» que tarda cero
(`BoundedReconnectionTest`); los sockets de verdad los cubre `SilentRouterTest`.

> **Al testear este camino, los routers de prueba necesitan credenciales y dirección.** Antes
> daba igual qué llevara la fila porque `RouterProvisioningService` iba mockeado entero; ahora
> el preflight la lee, y un `Router::create(['name', 'tenant_id', 'status'])` a secas se
> clasifica —correctamente— como `pendiente_configuracion_incompleta`.

### El recaudo es idempotente y avisa del pago repetido (KAN-128)

Como la reconexión corre dentro de la petición del pago, un router lento produce un 504
**después** de que el pago se guardó. Para que ese reintento no cuente el dinero dos veces,
`POST /billing/payments` pasa por `BillingService::registerPaymentOnce()`, no por
`registerPayment()`:

```php
[$payment, $created] = $this->billingService->registerPaymentOnce($data, $request->boolean('confirm_duplicate'));
// $created === false → repetición: 200 + replayed, SIN llamar a la reconexión.
//   reactivation = $this->billingService->reconnectionSnapshotFor($payment)  (sólo lectura)
// PossibleDuplicatePaymentException   → 409 possible_duplicate (existing)
// PaymentRequestKeyMismatchException  → 422 request_key_mismatch (existing)
```

- **El orden es parte del contrato**: repetición por clave → aviso de duplicado → escritura con
  `catch (UniqueConstraintViolationException)`. Si inviertes los dos primeros, el reintento de
  un pago que sí entró recibe un 409 sobre sí mismo.
- **La garantía es el índice** `payments_client_request_unique`, no la consulta previa. Si
  agregas otra escritura al alta de un pago, tiene que ir **dentro** de la transacción de
  `registerPayment()`: así el perdedor de la carrera la revierte junto con el pago.
- **`registerPayment()` sigue existiendo sin aviso ni clave** para los llamadores internos
  (pruebas, comandos). Un llamador nuevo que represente a un **cajero** debe usar
  `registerPaymentOnce()`.
- El pago anterior de un duplicado confirmado entra como **parámetro**
  (`registerPayment($data, $previous)`), nunca como clave de `$data`: `$data` trae el cuerpo de
  la petición, y la entrada `payment.duplicate_confirmed` no se debe poder fabricar.
- La ventana del aviso sin referencia es `BillingService::DUPLICATE_WINDOW_MINUTES`. **El aviso
  no es atómico** a propósito: dos pagos iguales con claves distintas a la vez pueden entrar.
  Si un día hace falta impedirlo, es un bloqueo por cliente, no endurecer la consulta.
- En pantalla, la clave nace al **abrir** el formulario (`utils/requestKey.js`). Se conserva
  ante 5xx, falta de respuesta o 409, y cambia tras un 2xx, tras «No registrar», al cambiar de
  cliente o al editar monto, fecha, referencia o forma de pago **después de haberla enviado**.
  Para otro POST de dinero, repite las tres piezas: columna + índice único por tenant, método
  `…Once()` con ese orden, y la clave del formulario en la pantalla.
- Pruebas: `PaymentIdempotencyTest`, `PossibleDuplicatePaymentTest` y, para la carrera real con
  dos procesos, `PaymentIdempotencyPostgresTest` (sólo en el job de PostgreSQL). La simulación de
  la carrera en SQLite usa un `DB::listen` que inserta la fila rival **después** de la búsqueda
  por clave y **fuera** del savepoint del pago. Si la insertas dentro, se revierte con él y la
  prueba no prueba nada.

### Git

- **Una tarea = una rama desde `main` = un PR contra `main`.** No hay rama `develop`: se probó en
  octubre y noviembre de 2026 y no se adoptó (bitácora § 158).
- **Nunca hagas push directo a `main`**: es producción. Cada push despliega y aplica las
  migraciones (job `migrate`, *PRE_DEPLOY*).

  ```bash
  git fetch origin
  git switch --no-track -c feat/kan-123-lo-que-sea origin/main
  # … commits …
  git push -u origin HEAD && gh pr create --base main
  ```

- Antes de hacer push, comprueba el upstream:

  ```bash
  git branch -vv        # NO debe apuntar a origin/main
  ```

### Enlazar los commits con Jira (smart commits)

El tablero vive en `ispwatch.atlassian.net`, proyecto **KAN**. Con la integración
*GitHub for Jira* conectada, basta con nombrar el issue en el mensaje del commit
para que Jira lo enlace, y se pueden dar órdenes en el mismo texto.

Activa la plantilla de mensaje una vez por clon:

```bash
git config commit.template .gitmessage
```

Sintaxis: la clave del issue primero, los comandos después, **en la misma línea**.

```
fix(inventario): un celular no cabia en el Numero de una sucursal

KAN-89 #comment migracion aplicada en el despliegue, /health en verde
KAN-89 #in-review
```

**La trampa que hace que no funcione:** git **borra toda línea que empiece por
`#`** antes de crear el commit. Una línea suelta con `#done` desaparece sin dejar
rastro y parece que la integración está rota.

| Se escribe | Qué pasa |
|---|---|
| `KAN-89 #done` | Bien — la línea empieza por `K` y llega entera |
| `#done` | Git la borra. Jira nunca la ve |

Transiciones válidas en este tablero — el nombre del estado con guiones:
`#to-do`, `#in-progress`, `#in-review`, `#done`.

Otros comandos: `#comment <texto>` y `#time 2h 30m`.

**Requisito para que te atribuya el cambio:** el email de tus commits
(`git config user.email`) tiene que ser el mismo de tu cuenta de Atlassian. Si no
coincide, el commit se enlaza pero el comentario y la transición se rechazan sin
avisar.

> **Estado a 2026-09-09: la integración todavía NO está conectada.** Nombrar el
> issue en el commit no hace daño y deja el historial listo, pero hasta que
> alguien instale *GitHub for Jira* (admin de Jira + propietario de la
> organización en GitHub) el tablero **no se actualiza solo**.

### Trabajar con un agente de IA (CLAUDE.md y Laravel Boost)

Desde el 2026-12-10 (bitácora § 156), el contexto que un agente lee al abrir el proyecto tiene
dos capas, en este orden de prioridad:

| Capa | Dónde | Qué aporta |
|---|---|---|
| **Nuestra** | `CLAUDE.md`, arriba del bloque de Boost | Mapa del proyecto, reglas que no se ven en el código (tenant, migraciones sólo en `ispwatch_dev`, ecuación del libro, SQLite), índice de `/docs`, protocolo de Jira. **Se escribe a mano** |
| **Boost** | `CLAUDE.md`, bloque `<laravel-boost-guidelines>`; `.claude/skills/`; `.mcp.json` | Guías genéricas de Laravel 12 / PHPUnit y un servidor MCP (`php artisan boost:mcp`) con esquema de BD, logs, último error y búsqueda en la documentación oficial según versión. **Lo genera Boost** |

Si las dos chocan, manda la nuestra (lo dice la nota de precedencia al inicio de `CLAUDE.md`).

**No edites a mano el bloque de Boost**: `php artisan boost:update` lo regenera. Córrelo
después de actualizar paquetes de Laravel. Lo que no queremos de Boost se excluye en
`config/boost.php`, no borrándolo del archivo:

| Excluido | Por qué |
|---|---|
| Herramienta `database-query` | Es de solo lectura, pero el `.env` local ve `public`: un `SELECT ... FROM public.x` mete datos reales de clientes en el contexto del agente |
| Herramienta `tinker` | Ejecuta PHP arbitrario contra la base configurada (ya viene apagada; se fija explícito) |
| Guía `pint/core` | Obliga a pasar Pint por cada archivo tocado, y el código **no** está formateado con Pint: cada PR reformatearía archivos enteros (ver MEJORAS P-158) |
| Guías `livewire/core`, `volt/core` y sus skills | Livewire/Volt son restos de Breeze; el frontend es Vue |
| Guía `deployments` y skill `deploying-to-cloud` | Desplegamos en DigitalOcean App Platform, no en Laravel Cloud |
| Guía `herd` | No todo el equipo usa Herd; en local se sirve con `php artisan serve` (§ 4) |

Boost solo arranca con `APP_ENV=local` o `APP_DEBUG=true`, nunca dentro de los tests, y es
dependencia de desarrollo: App Platform no la instala.

**Si en Windows el servidor MCP no conecta** (`/mcp` en Claude Code lo muestra caído), el
`php` de Herd es un `.bat` y algunos clientes no lo lanzan sin shell. Regístralo solo para tu
máquina, sin tocar `.mcp.json`:

```bash
claude mcp add -s local laravel-boost -- cmd /c php artisan boost:mcp
```

**Al cerrar un cambio, actualizar `CLAUDE.md` es parte de la regla de documentación** cuando
cambie algo de su sección: una regla nueva que no se ve en el código, un archivo de `/docs`
nuevo o un cambio en el flujo de Jira.

---

## 10. Cómo añadir funcionalidad

### Ejemplo: nuevo endpoint protegido

**1. Permiso** (`app/Constants/Permissions.php`)

```php
const VIEW_REPORTS = 'view_reports';
// …y añádelo al grupo correspondiente en getAllPermissions()
```

**2. Backfill** (`database/migrations/AAAA_MM_DD_..._backfill_view_reports.php`)

```php
DB::table('role')->where('code', 'admin')->get()->each(function ($role) {
    $perms = json_decode($role->permissions ?? '[]', true);
    if (!in_array('view_reports', $perms, true)) {
        $perms[] = 'view_reports';
        DB::table('role')->where('id', $role->id)->update(['permissions' => json_encode($perms)]);
    }
});
```

**3. Ruta** (`routes/api.php`)

```php
Route::middleware(['permission:view_reports'])->group(function () {
    Route::get('/reports/revenue', [ReportController::class, 'revenue']);
});
```

> **Si lo que proteges aparte es el borrado de un `apiResource`,** parte el recurso en dos
> grupos en vez de renunciar a `apiResource`:
>
> ```php
> Route::middleware('permission:view_inventory')->group(function () {
>     Route::apiResource('inventory-stock', InventoryStockController::class)
>         ->only(['store', 'update']);
> });
> Route::middleware('permission:delete_inventory')->group(function () {
>     Route::apiResource('inventory-stock', InventoryStockController::class)
>         ->only(['destroy']);
> });
> ```
>
> Declarar el mismo recurso dos veces **no** choca: los nombres que genera Laravel son
> distintos (`inventory-stock.update` vs `inventory-stock.destroy`). Ver KAN-99 y § 63 de
> `BITACORA_TECNICA.md`.

> **El corte por falta de pago lo hereda solo.** Toda ruta dentro del grupo `auth:sanctum`
> pasa por `saas_active` (KAN-126): si Converza suspendió al ISP, responde 423 sin llegar a
> tu controlador. No hay nada que hacer para que tu endpoint quede cortado. Si de verdad
> tiene que seguir respondiendo durante una suspensión —son dos en todo el panel—,
> declara la excepción en la ruta y añádela a la lista de la prueba
> `toda_ruta_del_panel_lleva_el_corte_y_ninguna_de_la_api_partner`:
>
> ```php
> Route::get('/saas/status', [SaasStatusController::class, 'show'])->withoutMiddleware('saas_active');
> ```

**4. Controlador** — sólo traduce HTTP; la lógica va a un servicio.

**5. Frontend** — módulo en `services/api/reports.js`, página en `pages/` y ruta con
`meta: { permission: 'view_reports' }`.

**6. Test** en `tests/Feature/`.

**7. Documentación** — actualiza `API_REFERENCE.md`, `BITACORA_TECNICA.md`,
`MANUAL_USUARIO.md` y `BASE_DATOS.md` según corresponda.

### Ejemplo: un endpoint que CREA algo de un tenant

`BelongsToTenant` da una falsa sensación de estar cubierto. Hace dos cosas, y sólo una sirve
aquí:

```php
static::addGlobalScope('tenant', …);          // filtra lo que se LEE
static::creating(function ($model) {
    if (empty($model->tenant_id)) { … }       // rellena sólo si viene VACÍO
});
```

El scope protege `SELECT` y `findOrFail`. En un alta con el `tenant_id` **ya puesto en el
cuerpo**, ninguna de las dos aplica: el hook no lo corrige porque no está vacío. Así se creaban
pagos en otro operador (**KAN-110**, bitácora § 81), con `Payment` teniendo el trait.

**Dos reglas, en este orden:**

**1 · Sobrescribe el `tenant_id` desde la sesión después de leer el cuerpo.** No lo valides:
validar obliga a decidir qué hacer cuando no coincide; sobrescribir hace que la pregunta no
exista.

```php
$data = $request->all();
$data['tenant_id'] = $this->sellarTenant($request, $data['tenant_id'] ?? null);
```

No devuelvas 422 por un `tenant_id` distinto sin mirar antes el frontend: varias pantallas lo
envían de forma legítima, tomándolo de la sesión, y rechazarlo rompe el contrato. Registra la
diferencia en el log —un cliente legítimo nunca la produce— y sigue.

**2 · Acota al tenant toda clave foránea a una entidad con dueño.**

```php
// MAL: comprueba que existe, no que sea tuyo.
'customer_id' => 'required|exists:users,id',

// BIEN: acota en la misma consulta, y no se puede olvidar en un segundo paso.
'customer_id' => ['required', 'integer',
    Rule::exists('users', 'id')->where('tenant_id', $request->user()?->tenant_id)],
```

Esto importa sobre todo con **`User`, `Role`, `CustomerProfile`, `Billing` y
`BulkProvisionRun`**, que están en la tabla de excepciones deliberadas de `ARQUITECTURA.md` §9:
no tienen scope automático, así que cada referencia se acota a mano o no se acota.

Y **también con los modelos que sí tienen el trait**: la regla `exists:` consulta con el query
builder, no con Eloquent, así que se salta el scope global. `exists:inventory_branch,id`
aceptaba bodegas de otra empresa aunque `InventoryBranch` usa `BelongsToTenant` (bitácora
§ 82). En inventario, además, toda escritura con custodio pasa por
`InventoryLedger::assertCustodioDelTenant()`: si agregas un método al ledger que deje
existencias con una bodega o una persona, llámalo.

**Al acotar una edición, deja pasar el valor que la fila ya tiene.** Las pantallas de edición
reenvían el formulario entero, y una fila vieja con un id ajeno quedaría imposible de guardar
por un campo que nadie tocó. `SupportTicketController::existeEnTenant($tabla, $tenant, $actual)`
arma `exists` con `(tenant_id = X OR id = $actual)`. El closure va entre paréntesis
(`DatabasePresenceVerifier` lo anida), así que el `OR` sólo deja pasar **ese** id, no
cualquiera del otro tenant. Pon `bail` delante: sin él, un texto no numérico llega al `exists`
y PostgreSQL responde 22P02 en vez de 422 (bitácora § 129, P-121).

**3 · Si el servicio es quien escribe la fila, ponle su propia guarda.** El controlador es el
único llamador *hoy*. Una comprobación de pertenencia dentro del servicio cuesta una consulta
indexada y evita que un segundo llamador —un comando, un job, la API de socios— reabra el
agujero sin que nadie lo note. Lanza `InvalidArgumentException`: el controlador ya la traduce a
422, que es lo que es.

**4 · Comprueba que tus pruebas fallan sin el arreglo.** Revierte sólo los archivos de código,
deja el test, y corre. Si no falla, está pasando por la razón equivocada. En KAN-110 fallaron
seis de trece — las seis que cubrían el agujero.

### Ejemplo: exponer datos nuevos en la API pública

La API de integraciones (`/api/v1/partner`) es un **contrato con un tercero** y su
superficie es deliberadamente estrecha. Antes de agregar nada, dos reglas que no son
negociables:

1. **Nunca reutilices un controlador del panel.** Los del panel devuelven el modelo
   entero, y ahí viajan `pppoe_password`, `hotspot_password` y credenciales de router.
2. **Nunca confíes sólo en el global scope para el tenant.** `customer_profile` no tiene
   `tenant_id` propio: su frontera es el join con `users`. Un endpoint que lo olvide
   devuelve la base de clientes completa de la plataforma sin dar ningún error.

**1. Ability** (`config/api_keys.php`) — sólo si el área es nueva:

```php
'abilities' => [
    // …
    'read:inventory' => 'Inventario (equipos y existencias)',
],
```

Agregar el ability aquí **no abre nada por sí solo**: alimenta las casillas del panel y
la validación. El acceso lo concede el `ability:` de la ruta.

**2. Controlador** en `app/Http/Controllers/Api/Partner/`, extendiendo `PartnerController`:

```php
class PartnerInventoryController extends PartnerController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate($this->commonRules() + ['status' => 'sometimes|string|max:30']);

        $tenantId = $this->tenantId($request);   // ← de la llave, nunca del request

        $query = InventoryDevice::query()
            ->where('inventory_devices.tenant_id', $tenantId)   // ← explícito, siempre
            ->select([                                          // ← lista blanca
                'inventory_devices.id',
                'inventory_devices.serial',
                'inventory_devices.status',
            ]);

        return $this->paginated($query, $request, fn ($row) => [
            'id'     => (int) $row->id,
            'serial' => $row->serial,
            'status' => $row->status,
        ]);
    }
}
```

El `select()` con columnas explícitas es lo que hace que agregar mañana una columna
sensible a esa tabla no la publique sola. `paginated()` aplica el tope de 100 por página
y la envoltura `{data, meta}`.

**3. Ruta** (`routes/api.php`, grupo `v1/partner`):

```php
Route::middleware('ability:read:inventory')->group(function () {
    Route::get('/inventory', [PartnerInventoryController::class, 'index']);
});
```

**4. Test de aislamiento** — no es opcional. Puebla **dos** tenants y afirma que sólo
sale el propio; afirmar que «sale algo» no prueba nada:

```php
$this->assertCount(1, $response->json('data'));
$response->assertJsonMissing(['serial' => 'DEL-TENANT-B']);
```

Ver `tests/Feature/ApiKeys/PartnerApiIsolationTest.php`.

**5. Documenta el endpoint** en `API_REFERENCE.md` § 22. Es un contrato publicado: si no
está escrito, el integrador no puede usarlo.

> ⚠️ **No agregues verbos de escritura ni endpoints que hablen con el router.** La API es
> de lectura por diseño, y una llamada al CORE tarda 17-34 s: un integrador con
> reintentos agotaría el pool de conexiones y tumbaría el aprovisionamiento y el corte
> para todos los tenants.

### Ejemplo: mover existencias de inventario

**Nunca escribas `inventory_device.status`, `inventory_balances` ni `inventory_movements` a
mano.** Todo pasa por `App\Services\Inventory\InventoryLedger`, que mueve la existencia y escribe
el kardex dentro de la misma transacción. Un controlador que actualice el estado por su cuenta
deja el historial sin explicar el saldo, y no hay forma de reconstruirlo después.

```php
public function __construct(private InventoryLedger $ledger) {}

// Entregar un equipo a un técnico
$this->ledger->transferDevice($device, InventoryMovement::HOLDER_USER, $tech->id, $actor, 'Entrega');

// Descargar un equipo en una instalación (valida custodia y lanza ValidationException)
$this->ledger->assignDeviceToInstallation($installation, $device, $actor);

// Material por cantidad (descuenta saldo; falla si no alcanza)
$this->ledger->assignMaterialToInstallation($installation, $stock, 4.0, 'user', $tech->id, $actor);

// Deshacer: devuelve la existencia a quien la aportó (source_type/source_id de la línea)
$this->ledger->releaseFromInstallation($item, $actor);

// ── Lo mismo desde un TICKET de soporte (2026-09-23) ──
$this->ledger->assignDeviceToTicket($ticket, $device, $actor);
$this->ledger->assignMaterialToTicket($ticket, $stock, 4.0, 'user', $tech->id, $actor);

// Y lo que la instalación no sabe hacer: RETIRAR de casa del cliente.
// El 3.º/4.º parámetro es el DESTINO (a dónde vuelve), no el origen.
$this->ledger->returnDeviceFromTicket($ticket, $device, 'branch', $branch->id, $actor);

// Deshacer, en cualquiera de los dos sentidos: una entrega vuelve a quien la
// aportó, un retiro vuelve a casa del cliente.
$this->ledger->releaseFromTicket($item, $actor);

// ── Bajar un saldo de material sin entregárselo a nadie (2026-11-26) ──
// AJUSTE = la entrada se digitó de más; BAJA = dañado, perdido, devuelto.
$this->ledger->writeOffQuantity($stock, 'branch', $branch->id, 450.0, InventoryMovement::TYPE_AJUSTE, $actor, 'Corrección: se ingresó de más');
```

**`ajuste` y `baja` no se mezclan.** Los dos salen del saldo hacia `scrap`, pero un error de
digitación no es una pérdida: si algún día se hace un informe de mermas, suma sólo `baja`. El
motivo que ve el usuario (`ingreso_de_mas`, `danado`, `perdido`, `devuelto`) y su tipo viven en
`InventoryMovementController::WRITE_OFF_REASONS`. **Un tipo nuevo del kardex** se agrega en
`InventoryMovement::TYPES` (el filtro de `GET /inventory/movements` se valida contra esa lista) y en
los dos mapas de `pages/InventoryMovements.vue`; `tests/Feature/Ui/InventoryAndInstallationsScreensTest`
falla si la pantalla no lo conoce. El descuento **no** toca el gasto automático de la entrada
(P-125): si lo resuelves, hazlo sobre la entrada concreta, no adivinando.

**El ticket mueve inventario en dos sentidos; la instalación sólo en uno.** Por eso
`ticket_equipment` es una tabla propia con `direction` (`out`/`in`) y no una columna más en
`installation_equipment`. Un cambio de router son dos líneas del mismo ticket.

**Deshacer no es borrar.** `InventoryLedger::reverseTicketLine()` devuelve el inventario a su
sitio y **marca** la línea (`reversed_at`, `reversed_by`, `reversed_by_name`, `reversal_reason`);
la fila se queda y se sigue listando. El modelo lanza si alguien intenta `delete()`. Si añades un
camino nuevo que «quite» equipos, pasa por ahí: no hay ningún sitio del sistema donde una línea
de equipos desaparezca.

**Permiso: `ticket_equipment`, uno solo y en las cuatro rutas.** No lo mezcles con
`ticket_edit` —la matriz se lo niega al Técnico de campo— ni con `ticket_intervene` —relatar la
visita y mover un aparato son capacidades distintas—, y **no lo pongas en un OR**: ver la
trampa 61. Si algún día añades otro permiso de escritura de inventario, créalo con su backfill
en el mismo PR (P-52).

**Al añadir un evento de historial de equipos**, dale tipo propio en vez de una bandera en
`metadata`: `event_type` es el único campo indexado, y «qué se dio de baja en este ticket» no
debería obligar a abrir un JSON para responderse.

`canTakeFrom()` acepta `CustomerInstallation|SupportTicket`: el «técnico asignado a la visita» es
`technician_id` en una y `staff_id` en el otro (`assignedTechnicianId()` lo resuelve). Si algún
día aparece una tercera clase de visita, es ese `match` el que hay que ampliar — no duplicar la
regla de custodia.

**Lo del técnico asignado es sólo para la oficina (2026-11-26, § 138).** `canTakeFrom()` lo concede
únicamente a quien `managesInventory()` (`view_inventory`); un técnico toma —y VE— sólo lo suyo.
Las listas de «disponible» (`allowedSources()` de `InstallationEquipmentController` y
`TicketEquipmentController`) añaden el custodio del técnico asignado **preguntándole a
`canTakeFrom()`**, no por su cuenta: si agregas otra lista de equipos utilizables, que salga de la
misma regla, o el técnico verá en pantalla lo que la API le va a rechazar (o peor, al revés).
La vista de inventario del técnico es `GET /inventory/mine` (`view_own_inventory`, sin precios);
`GET /inventory` y `/inventory/{id}` son sólo de `view_inventory`.

**`meta.permission` del router admite un arreglo** (semántica OR, como `CheckPermission`):
`permission: ['view_own_inventory', 'view_inventory']`. La guarda es
`[].concat(to.meta.permission).some(...)`; una ruta hija hereda el `meta` del padre y lo pisa con el
suyo.

> **`assertCanHandOverTo()` no es lo mismo que `assertCanTakeFrom()` aunque compartan la
> comprobación.** Quien **recibe** un equipo retirado responde por él: dejar que cualquiera
> meta un aparato en la mochila de otro técnico es el mismo problema que dejar que se lo saque,
> visto del revés. Los mensajes son distintos porque el usuario está haciendo otra cosa.

### Planificar, usar y cobrar (selector de inventario, 2026-09-30)

Son tres piezas separadas y **sólo una mueve inventario**:

```php
// 1. PLANIFICAR — App\Services\InstallationPlanService. No toca el ledger.
$rules    = $this->planService->rules($tenantId);           // se suman a las del formulario
$warnings = $this->planService->sync($installation, $data['planned_items'] ?? null, $actor);
//   null  → no toca el plan (el cliente no mandó la clave)
//   []    → lo vacía
//   ['id' => 7, 'quantity' => 2]        → conserva etiqueta/unidad congeladas
//   ['stock_id' => 101, 'quantity' => 30] → línea nueva, copia label/unit del producto

// 2. USAR — InventoryLedger, como siempre (descuenta UNA vez, valida saldo y custodia).

// 3. COBRAR — sólo copia descripción y precio a la cartera o al cargo. Nada de ledger.
```

- **No metas el plan en el ledger** ni lo uses para reservar: la regla del negocio es que
  planificar no aparta existencias. Si algún día se quiere reservar, es un diseño nuevo
  (saldo comprometido), no un `if` en `sync()`.
- **No sustituyas la sincronización por «borrar y recrear»**: las líneas existentes se
  reconocen por `id` precisamente para no reescribir su `label` con el nombre de hoy.
- **Disponibilidad y explicaciones: `InventoryAvailability`.** `planningCatalog()` agrega por
  tenant y oculta precio y custodios sin `view_inventory` (usa
  `InventoryLedger::managesInventory()`, pública para no duplicar la regla).
  `materialsStatus($tenantId, $accesibles, 'esta orden')` explica una lista vacía; filtra
  `tenant_id` a mano además del scope, porque la regla `exists` y los agregados no pasan por él.
- **Bloqueos.** Antes de dejar que algo borre o cancele una orden, mira
  `CustomerInstallationController::deletionBlockers()` / `assertCancellable()`; el modelo lanza en
  `deleting` si hay líneas. OJO: un `CustomerInstallation::where(...)->delete()` masivo **no**
  dispara ese evento (ver P-71). En tickets, `TicketEquipmentController::assertOperable()` rechaza
  estados terminales (`TicketWorkflow::esTerminal`) con `ticket_already_closed`; el cargo
  (`generateCharge`) no pasa por ahí a propósito.
- **«Quitar» (`releaseFromInstallation`) es corrección de captura, no devolución.** No lo
  reutilices para cancelar ni para devoluciones parciales: eso es la conciliación de la entrega B.
- **Orden firmada (2026-11-13).** `InstallationEquipmentController::lateReasonFor()` decide si un
  `POST` puede registrar lo que faltó: firmada + `managesInventory()` + `late_reason` ≥ 5. La
  marca `after_signature`/`late_reason` se escribe con `forceFill` **dentro de la misma
  transacción** que la línea (no las metas en `$fillable`). `destroy()` sobre una orden firmada
  sólo deja quitar líneas `after_signature`. No amplíes esto a corregir o quitar lo firmado: eso
  sigue siendo la conciliación de la entrega B.

**Buscador en ventana (2026-11-13).** Las listas largas de inventario ya no son `<select>`:
`components/ui/SearchPickerModal.vue` recibe `items` (`{ key, title, subtitle?, meta?, badge?,
badgeClass?, search?, disabled? }`), pestañas opcionales (`filters: [{ key, label, test }]`) y
sólo emite `select(item)`; quien lo usa decide qué hacer. Busca sin mayúsculas ni tildes, ignora
separadores (`AA:BB` = `aabb`), exige todas las palabras y pinta como mucho `limit` (200)
resultados. Lo usan el plan (`InstallationPlanEditor`), los materiales de la hoja
(`InstallationDetail`) y `SerialDevicePicker` (hoja y ticket). Para cualquier otra lista larga,
úsalo en vez de otro `<select>`. Las cantidades se formatean con `fmtQty` de
`utils/materialQuantity.js`, que ahora usa separador de miles (`1.400`); no dupliques otro
formateador.

**Desplegable con buscador: `SearchableSelect` (2026-11-23).** Para un campo de formulario que
hoy sería un `<select>` largo (técnico asignado, custodio, material, modelo, proveedor, códigos de
diagnóstico) se usa `components/SearchableSelect.vue`, el reemplazo directo con `v-model`. La
ventana `SearchPickerModal` queda para catálogos de cientos de filas con varias líneas de detalle.

| Prop | Para qué |
|---|---|
| `items`, `item-key` (`id`), `item-label` (clave o función) | Las opciones. Si el valor del formulario no es un id (custodios `"branch:3"`), arma los items con un campo `key` y pasa `item-key="key"`: el componente trabaja con valores primitivos, no con objetos |
| `item-sublabel`, `item-search` | Segunda línea («Sucursal / bodega», el correo) y texto extra por el que también se encuentra |
| `clearable`, `clear-label`, `clear-value` | Opción «Sin asignar». `clear-value` es lo que se emite: `''` por compatibilidad; pasa `:clear-value="null"` donde el backend espera null (técnico de una orden, diagnóstico) |
| `disabled`, `invalid`, `error`, `size` (`sm`/`md`/`lg`), `title` | Estado y tamaño; `invalid` pinta el borde rojo cuando el mensaje lo pinta la pantalla |

Reglas que ya costaron un fallo:

- **No hay `@change`.** Si una pantalla recargaba algo en el `change` del `<select>`, usa un
  `watch` sobre el valor (ver `InventoryTransfers` y `InventoryMovements`).
- **La lista va teletransportada a `<body>`.** Dentro de un modal `z-app-modal`, la capa normal
  `z-app-dropdown` (1000) queda **detrás** del modal (2000); el componente lo detecta con
  `closest('.z-app-modal')` y usa `z-app-modal-dropdown` (2500). Un modal nuevo con un `z-50`
  suelto no necesita nada, pero no lo hagas: usa la escala de `app.css`.
- **Sin validación del navegador.** `required` de un `<select>` no existe aquí: valida al enviar
  (ver `InventoryForm`, que exige el modelo).
- En los recorridos de navegador se maneja con `choose()` de `tests/Browser/material-por-cantidad.mjs`
  (abrir, escribir, pulsar la opción), no con `selectedIndex`.

**Buscar en una lista que filtra en el navegador: `utils/textSearch.js` (2026-11-26).** Es la misma
regla que usan `SearchableSelect` y `SearchPickerModal` —sin tildes ni mayúsculas, sin separadores
(«rgew300» encuentra «RG-EW300»), varias palabras y todas deben aparecer—, en una sola utilidad para
las páginas de listas (*Equipos y existencias*, *Entregas y traspasos*, *Instalaciones*). Arma el
índice de cada fila **una vez al cargar** con `searchIndex([...campos])` y filtra con
`matchesIndex(searchTerms(q), fila._search)`; no pliegues texto en cada tecla. Si una lista con
buscador también pagina, **el total y las páginas salen de lo filtrado** y un `watch` sobre los
filtros vuelve a la página 1 (lo que faltaba en *Equipos y existencias*, § 136).

**Ingresar al inventario (2026-11-23).** `pages/InventoryIntake.vue` (`/inventory/ingreso`,
`name: 'InventoryIntake'`) es la única pantalla de alta de mercancía y no tiene endpoint propio:
material → un `POST /inventory/transfers` sin origen con todas las líneas (atómico en el backend);
equipos → un `POST /inventory` por unidad (cada uno atómico con su entrada de kardex; el lote no,
P-117); producto inexistente → `POST /inventory-stock` en línea. `/inventory/create` redirige ahí
con `?tipo=equipo`, y `/inventory/transfers?entrada=<id>` (o `#entrada`) con
`?tipo=material&material=<id>` (`beforeEnter` de la ruta). `InventoryForm.vue` queda para editar.
El menú usa `match` en el ítem «Catálogo» de `Sidebar.vue` para encenderse en tres rutas
(`SubmenuItem.isItemActive`), y `components/InventoryCatalogNav.vue` es la barra de pestañas de
Stock / Proveedores / Sucursales.

**Catálogo de unidades (2026-11-13, P-92).** `App\Models\InventoryUnit` + `InventoryUnitController`.
Las básicas viven en `InventoryUnit::BUILT_IN` (no en BD). `InventoryStockController` valida la
unidad con `InventoryUnit::existsNamed()` sólo si el producto es «por cantidad» y la unidad cambió.
En pantalla: `components/InventoryUnitsModal.vue` (gestor, abierto desde *Stock / Modelos*) y el
`<select data-testid=stock-unit>` del formulario de producto, que sugiere la precisión de la
unidad al crear. El resumen de cable (`isLengthUnit`) sigue con su lista fija: el catálogo no
guarda magnitud (ver P-92 en MEJORAS).

**Frontend.** El editor del plan es `components/InstallationPlanEditor.vue` (lo usan
`pages/Installations.vue` y `components/customer/CustomerInstallations.vue`) y las reglas de
presentación compartidas —resumen, motivos de bloqueo, payload por `id`/`stock_id`— viven en
`utils/installationPlan.js`. El servidor decide los bloqueos; la pantalla sólo evita ofrecer un
botón que va a fallar y explica por qué.

**Unidades con serial: una por una (2026-09-30).** El plan trabaja por **modelo**; el uso, por
**unidad**. El selector de unidades es `components/SerialDevicePicker.vue`, compartido por
`InstallationDetail.vue` («Agregar») y `SupportDetail.vue` («Entregar»):

- Recibe `devices` tal como los da `/equipment/available` —que ya viene filtrado por las fuentes
  que el usuario puede tomar— y **no calcula nada con otros datos**: las cifras «a tu alcance»
  salen de esa lista. No le pases el catálogo de planificación: eso es la empresa entera.
- Elegir en la lista no emite nada; sólo el botón de acción emite `pick(device)`, y es el padre el
  que hace el `POST` con `device_id`. No vuelvas a un `<select @change>` que registre al elegir.
  Desde 2026-11-13 la lista es el `SearchPickerModal` (serial, MAC o modelo); la prop `disabled`
  bloquea la confirmación (la hoja la usa mientras falta el motivo de un registro tardío).
- `v-model:model` fija el filtro de modelo (`stock_id`). «Elegir serial» del plan sólo fija ese
  filtro y llama a `focus()` del componente (expuesto con `defineExpose`), que abre el buscador ya
  filtrado; nunca registra.
- Con la lista vacía, el componente **no desaparece**: explica el motivo y el siguiente paso sin
  nombrar unidades ni custodios que el usuario no puede consultar.
- Las etiquetas salen de `utils/deviceLabels.js` (`deviceFullLabel`, `deviceIdsText`,
  `deviceMatchesSearch`): modelo · serial · MAC siempre, con «sin informar» en el que falte; la
  búsqueda compara sin mayúsculas ni separadores (`:`, `-`, `.`, espacios).

Las pruebas que fijan el contrato del lado del servidor —se guarda el `device_id` elegido y no
«uno del modelo», el kardex lleva ese serial, y serial + consumibles conviven en la misma orden y
el mismo ticket— están en `tests/Feature/Inventory/SerializedUnitsAndConsumablesTest.php`.

**Consumo por cantidad: precisión y reenvío (2026-10-10).**

```php
// Precisión: la decide el PRODUCTO, la exige el LEDGER. No la valides sólo en el controlador.
$stock->quantityDecimals();        // 0 (piezas) | 1 | 2 (metros). Serializado → 0
$stock->acceptsQuantity(12.55);    // true si respeta esos decimales

// Reenvío: toda escritura nueva de línea de orden/ticket va envuelta en once().
[$item, $created] = $this->ledger->once(
    InstallationEquipment::class, $tenantId, 'installation_id', $installation->id,
    $data['client_request_id'] ?? null,
    fn () => $this->ledger->assignMaterialToInstallation(..., $requestId)   // guarda la clave en la línea
);
// $created === false → reenvío: responde 200 + replayed, sin historial ni toast de "descontado".
```

- Un método nuevo del ledger que **cree una línea** debe aceptar `?string $requestId` y
  guardarlo en `client_request_id`; si no, `once()` no podrá reconocer el reenvío.
- Un método nuevo que **consuma un equipo** debe llamar a `assertDeviceStillAt()` dentro de su
  transacción; uno que **consuma cantidad**, a `assertQuantityFor()` antes.
- Frontend: `utils/materialQuantity.js` lo comparten orden y ticket. `quantityError()` adelanta
  el rechazo (precisión y saldo de la fuente), `quantityStep()` da el `step` del input,
  `newRequestKey()` genera la clave y `keepKeyAfterError(e)` dice si conservarla (sin respuesta o
  5xx) o descartarla (4xx: rechazo definitivo). Cambiar material o cantidad descarta la clave.
  Desde KAN-128 esas dos funciones viven en `utils/requestKey.js` (también las usa el recaudo);
  `materialQuantity.js` las reexporta.
- `cableSummary(items)` calcula el cable de la orden a partir de las líneas cuya unidad es de
  longitud (`m`, `metro`, `mts`…). **No reintroduzcas un input de cable**: el servidor ignora
  `sheet.cable_meters` y conserva el histórico (`withStoredCable()` en
  `CustomerInstallationController`).

Pruebas: `tests/Feature/Inventory/MaterialConsumptionByQuantityTest.php` (caso fibra 9830 m en
orden y ticket, precisión, saldo, tenants, reenvío, cable) y `QuantityDecimalsBackfillTest.php`.

**Catálogo ≠ existencia; serial ≠ material (2026-10-11).**

- Un material nace en dos pasos: `inventory_stock` con `is_serialized = false` (pantalla Stock →
  «Agregar material», o en línea desde *Ingresar al inventario*) y una **entrada** por
  `InventoryLedger::transferQuantity()` sin origen (*Ingresar al inventario* → «Material por
  cantidad»; hasta el PR #344 era Entregas y traspasos → «Entrada de material»). No hay otra
  puerta para su existencia. La única forma de **bajarla** sin entregarla ni consumirla es
  `writeOffQuantity()` (*Entregas y traspasos* → «Descontar…», § 136).
- `inventory_device` es sólo para modelos por serial. Lo exigen
  `InventoryDeviceController::onlySerializedStock()` (alta, y edición si cambia el modelo) e
  `InventoryImport` (fila rechazada). Si agregas otra forma de crear equipos, aplica la misma regla.
- Las filas viejas de `inventory_device` sobre un material **no** son existencia:
  `InventoryAvailability` cuenta equipos sólo de modelos por serial (`serializedStockIds()`) y las
  informa aparte (`serialRowsOnConsumables()` → `serial_rows` en `GET /inventory-stock`). Los
  selectores de orden y ticket tampoco las ofrecen.
- `inventory_stock.price` es un precio de catálogo por unidad de medida con dos usos (precio
  congelado de la línea consumida y, si el tenant lo activó, costo del gasto de entrada). No le
  agregues un tercer significado sin separar el campo (P-93).

**Recorrido de navegador de los tickets (§ 133).** `tests/Browser/tickets-simplificados.mjs`
recorre la cola (pestañas, contadores, búsqueda por teléfono), «Resolver y cerrar» en el flujo
formal (camino + diagnóstico + medición final), el alta desde la ficha del cliente, el cambio a
flujo simple en Configuración, el cierre simple, el celular a 390 px y la vista del técnico. Se
corre igual que el de abajo, contra un backend aislado sembrado con los datos que describe su
cabecera (`WAIT_MS=30000` con `php -S`).

**Recorrido de navegador del reporte de Chaguaní (§ 136).** `tests/Browser/inventario-conteos-y-descontar.mjs`
recorre las tarjetas por estado y el paginador de *Equipos y existencias* (ir a la última página
del inventario completo y buscar: vuelve a la 1 y nunca queda en blanco), el origen por defecto y el
aviso de materiales de *Entregas y traspasos*, «Descontar…» (tope de saldo, motivo obligatorio,
ajuste en *Movimientos*, y la **respuesta perdida**: `Fetch.enable` en etapa *Response* +
`Fetch.failRequest` deja que el servidor grabe y corta la respuesta), el buscador de
*Instalaciones* con `?q=` y la vista a 390 px. Ese truco de `Fetch` sirve para probar cualquier
pantalla contra «se grabó pero el navegador no se enteró». Se corre
igual que el de abajo, contra un backend aislado sembrado con los datos que describe su cabecera
(`WAIT_MS=30000` con `php -S`); **modifica datos**, así que para repetirlo hay que volver a sembrar.

**Recorrido de navegador del pago repetido (§ 139).** `tests/Browser/pago-repetido.mjs`
recorre *Registrar Recaudo*:
- un pago normal;
- el mismo pago otra vez (aviso «Posible pago repetido» con monto, fecha, referencia, quién y
  cuándo);
- «No registrar», que no crea nada;
- «Registrar de todas formas»;
- la **respuesta perdida** con el truco de `Fetch` del recorrido de Chaguaní: el botón está bloqueado en vuelo,
  el formulario no se limpia, y volver a pulsar devuelve «Este pago ya estaba registrado»
  (+1 pago, no +2);
- el monto corregido tras el 504, que entra como pago nuevo.

Cuenta los pagos del cliente con `GET /api/billing/payments?customer_id=` desde la misma sesión.
El backend aislado necesita un tenant, `admin_demo` con rol `*` («Laura Caja» en
`user_name`/`user_lastname`, que es como sale en el aviso) y un cliente activo **sin facturas**
(«Rosa Pago Repetido», `CUSTOMER_ID`). Sin facturas, cada pago es «en exceso» y el recorrido
también pasa por ese modal. Se corre como el de abajo (`WAIT_MS=30000` con `php -S`). Cada
corrida usa referencias nuevas, así que se puede repetir sobre la misma base.

**Recorrido de navegador del rescate de facturación (§ 142).** `tests/Browser/rescate-facturacion.mjs`
recorre la cartera de una orden con un abono previo en Facturación: subir «Valor recibido» por
encima de lo que falta da el rechazo de P-103 bajo el campo, y volver al faltante guarda. A
diferencia de los demás, es **autocontenido**:
- crea un SQLite desechable en el temporal y lo migra;
- siembra con `tests/Browser/rescate-facturacion.seed.php`, que se niega a correr fuera de
  ese SQLite;
- genera en cada corrida un administrador de prueba con contraseña aleatoria;
- levanta `php -S` en 127.0.0.1.

No pide credenciales ni toca `.env`. Solo necesita el frontend compilado sin las URL de
producción (`ASSET_URL= VITE_API_URL= npx vite build`) y se corre con
`node tests/Browser/rescate-facturacion.mjs`. Deja las capturas en
`storage/app/e2e/rescate-facturacion/`. En Windows, el `php` de Herd es un `.bat`: el script
resuelve el `php.exe` real con `PHP_BINARY`, o con `PHP_BIN` si se lo das.

**Recorrido de navegador de la reconexión acotada (§ 153).** `tests/Browser/reconexion-acotada.mjs`
es autocontenido como el anterior y además levanta, en el mismo proceso de Node, un **simulador
del protocolo API de RouterOS** que puede estar mudo o sano. Todas las `MIKROTIK_*` del backend
apuntan a 127.0.0.1: nada llega al CORE. Paga un cliente cortado con todo mudo, mide que conteste
en menos de 25 s, corre el reconciliador a su hora y comprueba que la misma pantalla se actualice.
Tarda unos tres minutos porque las esperas son las reales. El simulador sirve para probar
cualquier otra cosa contra un router lento.

**Recorrido de navegador de los filtros por columna (§ 147).** `tests/Browser/inventario-filtros-columna.mjs`
recorre las cajas por columna de *Equipos y existencias*: un serial en minúsculas, un pedazo de
serial que trae el par `VSOL…`/`VISOL…` y su combinación con *Dónde está*, la MAC con y sin
dos puntos, *Dispositivo* + *Proveedor*, el ID exacto, la precisión frente a la barra general
(«carlos») y «Limpiar filtros». También comprueba que a 390 px las cajas vayan plegadas y que la
página no se desborde a lo ancho. Sigue el mismo patrón autocontenido, con
`inventario-filtros-columna.seed.php` (17 equipos). **No modifica nada.** Capturas en
`storage/app/e2e/inventario-filtros-columna/`.

Los filtros viven en `Inventory.vue`. Cada fila trae un índice por columna (`row._cols`, armado
con `searchIndex()` al cargar), y `activeColumnFilters` es una lista de funciones, una por caja
con texto. Para agregar una columna filtrable:
1. Agrega su clave a `blankColumnFilters`, `COLUMN_TEXT_KEYS` y `columnFilterFields`.
2. Agrega su índice en `row._cols`.

La fila de cajas del `<thead>` y el panel del celular salen de `columnFilterFields`, así que no
hay que tocar el template.

**Recorrido de navegador del alta en un router RADIUS (§ 148).** `tests/Browser/radius-alta-cliente.mjs`
reproduce el piloto `PILOTO-AAA` de CNO con `radius-alta-cliente.seed.php` (un router RADIUS
sin IP ni credenciales, un router PPPoE para comparar, un plan PPPoE y uno Queue). Comprueba que el
router clásico no cambió; que en PILOTO-AAA aparece el plan PPPoE y no el Queue, se piden las
credenciales PPPoE y no hay avisos de rangos ni de «router sin Control PPPOE», ni botón «Guardar y
cargar a RB»; que el cliente se guarda con router, plan y usuario PPPoE y sin IP (lo lee del SQLite
con `artisan tinker`); que Editar Cliente lo abre igual; que el modal «Cargar a RB» de Planes no
ofrece PILOTO-AAA; y que Editar Router ya no dice «WispHub» y redacta bien el ciclo sin días.
Capturas en `storage/app/e2e/radius-alta-cliente/`.

**Recorrido de navegador de las pantallas de router (§ 155).** `tests/Browser/router-script-y-pantallas.mjs`
usa el simulador de la API de RouterOS de `reconexion-acotada.mjs`, que esta vez contesta
`/ppp/active/print` con la sesión L2TP de un router (`e2eTunel01` en `172.16.<tenant>.248`). El SSH
apunta a un puerto cerrado para que falle en el acto. Siembra con `router-script-y-pantallas.seed.php`
(un router sin script, uno con script y los catálogos de versión y corte). Comprueba que *Nuevo
router* sale por secciones y que crear lleva a la ficha con «no se le ha generado el script».
Comprueba que *Generar script* muestra los pasos con la red del túnel en *Available From* y deja
`ispwatch` en el formulario, y que el router con script abre **conectado** con su IP, en tema
oscuro y claro. Por último, comprueba que un comentario a medio escribir sobrevive a *Comprobar
conexión* y se guarda. `FASE=antes` solo toma capturas, para comparar contra la pantalla
anterior. Capturas en `storage/app/e2e/router-script-y-pantallas/`.

**Pantallas de router.** *Nuevo router* (`RouterAdd.vue`) y *Editar router* (`RouterEdit.vue`)
comparten piezas en `resources/js/components/routers/`:
- `RouterSection`: tarjeta con título, explicación y una ranura `actions`;
- `RouterSwitch`: interruptor accesible, en línea o como tarjeta;
- `RouterControlFields`: tipo de corte, método de control (excluyente, con
  `setRouterControlMode` de `utils/routerControlMode.js`) y opciones adicionales; escribe sobre
  `form` como `BillingPanel` sobre `billing`;
- `RouterTunnelPanel`: solo en Editar. Recibe `vpn_configured`, comprueba el túnel al montar y
  emite `connected` / `generated`.

La página **no recarga el formulario** cuando el servidor cambia algo por su cuenta: la IP del
túnel con *verify-vpn*, o el usuario `ispwatch` al generar el script. Lo adopta con
`adoptServerValue()`, que solo pisa el campo si el operador no lo tocó y actualiza la foto con
la que se calcula «Tienes cambios sin guardar». Recargar entero, como antes, borraba lo escrito.

**El script del túnel** se arma en `VpnService`. El bloque de servicios (`managementServicesBlock`)
es un *nowdoc* con marcadores (`__MGMT_NET__`, `__SSH_PORT__`) y `strtr`: el código RouterOS va
tal cual, sin escapar cada `$`. Para escribir una propiedad que cambió de nombre entre versiones
(`address` en v6, `available-from` en v7 recientes) se usa `[[:parse "…"]]`: un parámetro
desconocido en un `set` literal es error de sintaxis y no corre **nada** del script.

> **Compila desde Bash, no desde PowerShell.** En PowerShell 5.1 `$env:ASSET_URL=''` **borra**
> la variable: Vite toma entonces las URL de producción del `.env` y el recorrido ve una página en
> blanco. Usa `ASSET_URL= VITE_API_URL= node node_modules/vite/bin/vite.js build` en Bash y
> comprueba que `public/build/assets/app-*.js` no contenga el dominio de producción.

**Recorrido de navegador del tablero de tickets (§ 144, KAN-129).** `tests/Browser/metricas-tickets.mjs`
siembra cinco tickets restablecidos en 1, 2, 4, 8 y 20 h y compara el tablero con las cifras
calculadas a mano (mediana 4 · P90 15,2 · P95 17,6); filtra por «Torre Sur» (2 y 8 h → mediana
5 · P90 7,4) y exporta el CSV, que descarga con `Page.setDownloadBehavior` y revisa fila por fila.
Mismo patrón autocontenido que el anterior (SQLite desechable, `metricas-tickets.seed.php`, admin
con contraseña aleatoria, 127.0.0.1). Capturas y CSV en `storage/app/e2e/metricas-tickets/`.

**Recorrido de navegador de los incidentes masivos (§ 154, KAN-129).** `tests/Browser/incidentes-masivos.mjs`
radica un masivo, le asocia dos tickets, marca otro como duplicado, corrige la cifra de afectados,
lo restablece y comprueba el arrastre, las estadísticas y los permisos; después pasa el ISP al flujo
simple y repite el cierre. Mismo patrón autocontenido, más tres detalles que sirven de modelo:
`MAIL_MAILER=array` (mover un ticket envía correo), caché en memoria (el robot supera las 120
peticiones por minuto de la API) y los errores de JavaScript de la página hacen fallar el recorrido.
Capturas en `storage/app/e2e/incidentes-masivos/`.

**Recorrido de navegador del material por cantidad.** `tests/Browser/material-por-cantidad.mjs`
recorre por pantalla *Ingresar al inventario* (crea «Fibra drop» ahí mismo, entran 100 m, y un
modelo con dos ONU de una vez), la redirección de `/inventory/create`, la entrega con origen y
destino con buscador, y el consumo en orden y ticket, y guarda capturas. La suite de PHPUnit no tiene navegador y el CI tampoco: se corre a
mano contra un backend de pruebas (nunca producción; el script se niega a usar otro host que
127.0.0.1/localhost porque crea datos):

```bash
# backend aislado: APP_ENV=testing, DB_CONNECTION=sqlite con un archivo propio, y
# `cd public && php -S 127.0.0.1:5186 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`
# con además SESSION_DRIVER=file y SANCTUM_STATEFUL_DOMAINS=127.0.0.1:5186: el login es por
# cookie de sesión, y con el driver `array` de .env.testing o sin ese dominio «con estado»
# cada petición llega sin usuario.
#
# ASSET_URL vacío también, no sólo VITE_API_URL: `vite build` lee .env.production y sin
# esto el bundle pide los chunks al dominio de PRODUCCIÓN (la pantalla sale en blanco o,
# peor, con el código viejo desplegado).
ASSET_URL= VITE_API_URL= npx vite build
WAIT_MS=30000 BASE_URL=http://127.0.0.1:5186 ADMIN_USER=admin_demo ADMIN_PASS=... \
TECH_USER=tecnico_demo TECH_PASS=... TECH_NAME="Técnico Demo" INSTALLATION_ID=2 TICKET_ID=1 \
node tests/Browser/material-por-cantidad.mjs
```

Necesita Node ≥ 22 y Edge o Chrome (`BROWSER=`). El técnico no debe tener `view_inventory`; la
orden y el ticket deben estar asignados a él, y `TECH_NAME` es su nombre tal como sale en el
desplegable de *Entregas*. Cada corrida usa nombres únicos, así que se puede repetir sobre la misma
base. `php -S` atiende **una petición a la vez** (~1 s cada una con SQLite): con la espera por
defecto de 10 s los pasos fallan por lentitud, no por la pantalla; de ahí `WAIT_MS=30000`.

Ojo al escribir pasos nuevos: los desplegables con buscador (`SearchableSelect`) se manejan con
`choose(selectorDelContenedor, textoDeLaOpción, búsqueda)` y `optionsFor()`, no tocando
`<select>`; la lista va teletransportada a `<body>` y su mensaje «Nada coincide con «X»» contiene
lo buscado, así que se leen sólo los `li[data-item-id]`.

**Dos cosas que no deben volver a mezclarse.** Cargar un equipo **no** lo cobra: la línea guarda
`unit_price` congelado del catálogo y la interfaz lo precarga editable en el cargo, pero facturar
sigue siendo `generateCharge()` con su propio bloqueo por `no_charge`. Y las líneas `in` nacen
con `unit_price = null` a propósito — un precio ahí acabaría arrastrado al cargo por descuido.

Para añadir un tipo de movimiento nuevo: constante en `InventoryMovement`, método público en el
ledger que llame a `record()` dentro de su `DB::transaction`, y una entrada en el `match` de
`InventoryMovementController::holderLabel()` si estrena un extremo (`from_type`/`to_type`).

### Ejemplo: nuevo comando RouterOS

Crea el manager en `app/Services/MikroTik/`, usa los traits
`BuildsCoreSshExec`, `DetectsSshExecFailures` y `VerifiesRouterOsObjectState`, y añade el
caso en `CustomerProvisioningService::provisionByControlMode()` si aplica al alta de cliente.
Cubre el manager con un test unitario que verifique **la cadena de comando generada**
(patrón de `CoreSshExecTest` y `FirewallRulesManagerTest`).

> **Si el recurso se crea, alguien tiene que poder borrarlo.** Durante dos años todos los
> managers tuvieron sólo métodos `ensure*` y ninguno de borrado; el resultado fue que eliminar
> un cliente le dejaba el servicio funcionando (ver `BITACORA_TECNICA.md` § 19). Cuando añadas
> un recurso nuevo, añádelo también al barrido de
> `App\Services\MikroTik\CustomerDeprovisionManager` o quedará como residuo permanente en el
> equipo.

Tres reglas del barrido de borrado que no son evidentes y ya costaron un bug:

1. **En RouterOS un `remove [find ...]` que no encuentra nada es un ERROR**, no un no-op:
   aborta el script. Cada sentencia va envuelta en su propio `:do { } on-error={}` o el primer
   recurso ausente impide borrar los demás.
2. **Nunca emitas un `find` sin criterio.** Sin una clave por la que buscar borrarías recursos
   de otros clientes; si no hay identidad, no se manda nada.
3. **La IP y la MAC se interpolan sin comillas**, así que se validan con `FILTER_VALIDATE_IP` y
   una expresión regular canónica antes de entrar al script. Los nombres van entre comillas y
   se escapan con `addcslashes($v, "\\\"\$")`, igual que en el resto de managers.

### Ejemplo: nuevo placeholder de documento

**Escalar** (texto plano, ej. `{{cliente.telefono}}`):

1. Añádelo a la whitelist del tipo correspondiente en `config/document_placeholders.php`
   (`{'namespace.campo' => 'Etiqueta legible'}`).
2. Resuélvelo en `App\Services\Templates\PlaceholderResolver::forInvoice()` /
   `forContract()` / `forInstallation()` — el array de retorno debe tener **exactamente**
   las mismas claves que la whitelist (`PlaceholderResolverTest` lo verifica con
   `assertEqualsCanonicalizing`). Si el dato puede no existir, cae a `''`, nunca `null`.
3. No hace falta tocar nada más: `apply()` ya escapa el valor con `htmlspecialchars()`.

**De bloque** (HTML de confianza, ej. una tabla o imagen — sólo úsalo si el contenido
necesita un `<img>`, atributos que el allowlist del tenant prohíbe, o repetir filas; para
todo lo demás, usa un placeholder escalar):

1. Whitelist en `config/document_placeholder_blocks.php`.
2. Partial Blade en `resources/views/documents/blocks/` — nunca pasa por
   `TemplateSanitizer`/`AdvancedTemplateSanitizer`, así que puedes usar cualquier tag/atributo.
3. Resuélvelo en `App\Services\Templates\BlockPlaceholderResolver`, envuelto en
   `safeRender()` (try/catch — un bloque que revienta al renderizar **nunca** debe tumbar
   el documento completo, se degrada a `''` y queda logueado).
4. **No** lo insertes directo con `str_replace`: `TemplateRenderer::compile()` /
   `compileAdvanced()` ya orquestan `BlockMarkerInjector::markify()` (antes de sustituir
   escalares) y `::splice()` (después) — ver `docs/ARQUITECTURA.md` § Plantillas de
   documentos para el porqué del orden.
5. Si el frontend debe ofrecerlo en el selector de placeholders, ya llega solo:
   `DocumentTemplateController::show()` expone `block_placeholders` desde el mismo config.

> **Un placeholder desconocido se blanquea, pero ya no en silencio.**
> `PlaceholderResolver::apply()` reemplaza por `''` cualquier `{{…}}` que no esté en el array
> resuelto — deliberado, para que un typo nunca rompa el render. Eso no cambió; lo que cambió
> el 2026-08-06 es que `TemplateDiagnostics` avisa por qué (ver abajo). El silencio era la
> causa raíz del reporte del 2026-08-05 con una plantilla migrada de WispHub
> (`docs/BITACORA_TECNICA.md` § 15 y § 16).

### Ejemplo: enseñarle al sistema un marcador de otro sistema

Cuando un tenant migra desde otra plataforma, sus marcadores no coinciden con los de ISPwatch
y el documento sale con los datos en blanco. Para que la app lo explique en vez de dejarlo
adivinar, agrega la equivalencia a `config/document_placeholder_aliases.php`:

```php
'scalar' => [
    'common'   => ['cliente_nombre' => 'cliente.nombre'],   // aplica a los 3 tipos
    'contract' => ['fecha_instalacion' => 'contrato.fecha'], // el tipo gana sobre 'common'
],
'literal' => [   // marcadores SIN llaves: aquí son texto y se imprimen tal cual
    'contract' => ['NUMERO_CONTRATO_TAG' => 'contrato.numero'],
],
```

Cuatro cosas que no son evidentes:

1. **Es un catálogo de diagnóstico, no de resolución.** `PlaceholderResolver` sigue sin
   conocer estos nombres: el alias sólo alimenta el mensaje de aviso. Traducir automáticamente
   dejaría la plantilla guardada diciendo una cosa y el PDF imprimiendo otra, y el tenant
   nunca aprendería el vocabulario real.
2. **La misma etiqueta puede significar cosas distintas según el tipo.** `fecha_instalacion`
   es la fecha de firma en un contrato y la fecha de la orden en una hoja de instalación; por
   eso la tabla está partida por tipo y no es una lista plana.
3. **`literal` es para marcadores sin llaves.** No los ve el escaneo de `{{…}}` porque para
   ISPwatch son texto normal — se imprimen tal cual en el PDF, que es un síntoma distinto
   ("me sale un texto raro") al de un marcador que se blanquea.
4. **No toques el frontend.** El mensaje se arma en PHP y viaja ya escrito en
   `X-Template-Warnings`; el editor sólo lo lista. Así se verifica en
   `TemplateDiagnosticsTest` junto con la detección que lo origina.

`TemplateDiagnosticsTest::test_no_token_from_the_official_catalogue_is_ever_flagged` recorre
el catálogo completo de los 3 tipos: si agregas un placeholder nuevo y el diagnóstico lo
marcara como desconocido, ese test falla antes de que un tenant vea un aviso que miente.

### Ejemplo: agregar una plantilla base al editor

1. Escribe el documento en `resources/document-starters/{tipo}/{slug}.html` como **HTML plano**.
   No es una vista Blade y no debe serlo: Blade interpretaría cada `{{marcador}}` como una
   expresión PHP y reventaría al compilar. Se lee con `file_get_contents`, nunca se compila.
2. Regístrala en `config/document_template_starters.php` con `advanced`, `page_size` y
   `page_orientation` — son los que la plantilla **necesita** para verse bien, no sugerencias:
   el frontend los aplica al cargarla.
3. Ya aparece en el editor: `DocumentTemplateController::show()` expone el catálogo del tipo.

Tres reglas para que el PDF no salga roto, todas aprendidas midiendo (ver `BITACORA_TECNICA.md`
§ 15 y § 17):

- **Nunca metas texto largo en una celda de tabla.** dompdf parte una tabla entre filas, pero
  **no** parte una celda: si una celda no cabe en la hoja, recorta el excedente sin avisar. Para
  un diseño a dos columnas, usa una tabla con muchas filas cortas (una sección por celda), no
  dos columnas gigantes. La primera versión del contrato CRC ocupaba 6 páginas por esto; con la
  misma cantidad de texto repartida en filas cortas ocupa 2.
- **Respeta el ancho imprimible.** No es el de la hoja: dompdf mete **1,2 cm** de margen por
  lado (`@page` de `dompdf/lib/res/html.css`), o sea 45 px a 96 dpi. A4 vertical deja
  **703 px**, A4 horizontal **1032 px**, Carta vertical **726 px**. Una tabla con ancho fijo
  mayor que eso no se encoge — se desborda sobre lo que tenga al lado y el PDF sale con los
  textos montados. El editor visual ya edita dentro de ese ancho exacto y avisa cuando no cabe
  (`HtmlDocumentEditor`, evento `@fit`).
  > Estas cifras eran 698/1027/720 hasta el 2026-08-06: el editor tenía sus propias constantes
  > y usaba 1,27 cm de margen, que dompdf nunca aplicó. Ahora salen de
  > `App\Services\Templates\PdfPageGeometry` y **el frontend no calcula ninguna** — llegan por
  > `GET /document-templates/{type}` (`page_metrics`). Si cambias el dpi o el margen, se cambia
  > ahí y en un solo sitio.
- **Nada de alturas fijas.** `height=` en tablas sólo produce páginas en blanco.
- **Imágenes: `{{empresa.logo}}` o `data:`, nunca `https://`.** dompdf corre con
  `enable_remote = false` y una `<img>` a internet sale rota siempre. Desde el 2026-08-06 el
  sanitizer del modo avanzado acepta `data:` para `image/jpeg|gif|png` (valida los bytes
  reales, no el mime declarado; SVG queda fuera porque puede llevar script), así que una imagen
  embebida sí llega al PDF.
- **Declara una fuente que dompdf tenga, o al final de la pila.** dompdf no lee las fuentes del
  sistema: sólo conoce `serif`/`sans-serif`/`monospace`, `times`, `helvetica`, `courier`,
  `symbol`, `zapfdingbats` y las tres DejaVu. `font-family: Calibri` cae a Times y el texto
  ocupa distinto que en el editor; `font-family: Calibri, Arial, sans-serif` funciona, porque
  dompdf recorre la pila. `TemplateDiagnostics` lo avisa (`unsupported_font`).
- **Nada de texto largo dentro de una celda.** dompdf no parte un `<td>` entre páginas y recorta
  lo que no cabe. `TemplateDiagnostics` avisa (`long_table_cell`) por encima de
  `LONG_TABLE_CELL_CHARS`. Si una plantilla base o del catálogo dispara ese aviso, el arreglo es
  pasar ese texto a `<div>`, no subir el umbral.
- **Sólo marcadores del catálogo del tipo.** `DocumentStarterLibraryTest` corre
  `TemplateDiagnostics` sobre cada plantilla base y falla si aparece uno que el sistema no
  resuelve; `DocumentTemplateControllerTest` las renderiza todas y exige un PDF real sin avisos.
  Entre las dos, una plantilla base rota no llega a producción.

### Ejemplo: cambiar el tamaño o la orientación del PDF

Vive en `document_templates.page_size` / `page_orientation` y lo aplica
`TemplateRenderer::applyPaper()` con `setPaper()`. Tres cosas que no son evidentes:

1. **Hay 6 caminos, no 3.** `renderInvoice`/`renderContract`/`renderInstallationSheet` leen
   el papel de la fila; los tres `preview*` lo reciben **por parámetro**, porque la vista
   previa debe reflejar lo que el tenant tiene seleccionado en el editor sin haber guardado.
   Si agregas un camino nuevo de render, tiene que pasar por `applyPaper()` o saldrá con el
   default sin que nada avise.
2. **La ruta legacy (sin fila en `document_templates`) no lleva `setPaper()`** a propósito:
   se queda con el default de `config/dompdf.php`, que es lo que hacían todas antes de que
   existieran estas columnas.
3. **`applyPaper()` revalida contra `DocumentTemplate::PAGE_SIZES`/`PAGE_ORIENTATIONS`**
   aunque el FormRequest ya validó. No es redundancia decorativa: ver la trampa 30 abajo.

Para agregar un tamaño nuevo hay que tocar **tres** sitios: `DocumentTemplate::PAGE_SIZES` (la
columna es texto, no enum, justamente para no necesitar una migración), la tabla `PAPER_PT` de
`PdfPageGeometry` (si no, el editor no sabe cuánto mide la hoja y cae al default) y los
`<option>` de `DocumentTemplatesSection.vue`.

### Ejemplo: que el editor y el PDF se vean igual

Son dos motores distintos: el editor es el navegador, el PDF lo genera dompdf. La paridad se
sostiene en tres piezas, y romper cualquiera devuelve el problema de "en pantalla se ve bien y
el PDF sale horrible":

1. **`PdfPageGeometry` es la única definición de los números.** Papel, margen, dpi, `font-size`
   y `line-height` por defecto. El frontend los pide, no los calcula. `PdfPageGeometryTest` los
   contrasta contra el dompdf instalado (`lib/res/html.css`, `CPDF::$PAPER_SIZES`,
   `Css\Style::$default_line_height`) y contra el Blade de cada shell: si actualizas dompdf y
   cambia un default, el test falla en vez de que se entere un tenant.
2. **Dos CSS base, según lo que se edite.** Un documento completo (modo avanzado) hereda los
   defaults de dompdf → `editorBaseCss()`. Un fragmento (modo seguro) va dentro de
   `.custom-block` del shell y hereda la letra del shell → `editorFragmentCss($type)`. Ambos se
   inyectan en el iframe **antes** del `<style>` del tenant, para que él siga ganando.
3. **El panel "PDF real" es el árbitro.** Llama al mismo `POST .../preview` con *debounce*, así
   que lo que muestra no es una imitación: es el PDF. Cuando algo no se puede imitar en el
   editor (`float`, `position`, flexbox), es ahí donde se ve la verdad.

**Trampa:** al leer el valor del editor (`readValue()`) hay que quitar todo lo que sólo existe
mientras se edita — las dos hojas de estilo del editor, el `contenteditable` del body y las
imágenes que sustituyen a un marcador. Se hace sobre una **copia** del documento. Si se te
olvida algo ahí, se guarda dentro de la plantilla del tenant y sale impreso en el PDF (el fondo
gris del editor, las guías de página, o la URL del logo congelada, que dejaría de actualizarse
cuando el tenant cambie de logo).

### Ejemplo: consecutivos (facturas y contratos)

Hay dos secuencias en el sistema y ambas siguen el mismo patrón; si algún día hace falta una
tercera (remisiones, órdenes…), cópialo tal cual en vez de inventar otro:

| Secuencia | Contador | Reserva | Respaldo |
|---|---|---|---|
| Facturas | `tenant.next_invoice_number` | `BillingService::generateInvoiceNumber()` | **UK** `(tenant_id, number)` en `invoices` |
| Contratos | `tenant.next_contract_number` + `tenant.contract_prefix` | `ContractNumberService::allocate()` | **UK** `(tenant_id, contract_number)` en `customer_documents` |

Las tres reglas que hacen que funcione:

1. **`DB::transaction` + `lockForUpdate` sobre la fila del tenant.** Sin el lock, dos
   peticiones concurrentes leen el mismo contador y emiten el mismo número. En SQLite el
   `for update` se ignora (la gramática lo compila a vacío), así que los tests pasan igual
   pero **no** demuestran la exclusión: eso lo garantiza la UK.
2. **Reserva antes de renderizar.** El número va impreso dentro del PDF, así que no puede
   asignarse después. Un render fallido quema el número; un hueco en la secuencia es mucho
   menos grave que un duplicado.
3. **Previsualizar no consume.** Usa el helper estático de formato
   (`ContractNumberService::format($prefix, $n)`) sobre el contador actual — nunca
   `allocate()` — en cualquier ruta de preview.

4. **Si el prefijo es configurable, no lo restrinjas para proteger el sistema de archivos.**
   Es el error que tuvo la primera versión: `regex:/^[A-Za-z0-9\-]+$/` en el `FormRequest`,
   porque el prefijo acababa dentro de la clave de S3. Eso le quitaba al ISP formatos
   perfectamente legítimos (`CNO/`, `Contrato N° `). Lo correcto es separar las dos cosas:

   | Cosa | Quién manda | Dónde |
   |---|---|---|
   | El número que se **imprime y se guarda** | El ISP, texto libre | `format()` |
   | El nombre del **archivo** en S3 | El sistema, saneado a ASCII | `fileName()` |

   `fileName()` translitera (`Nº` → `No`), reemplaza lo que no sea `[A-Za-z0-9._-]` por `-` y
   cae a `contrato` si no queda nada. La parte numérica siempre sobrevive, así que dos
   contratos del mismo cliente no colisionan aunque sus prefijos se saneen igual.

   Dos detalles que se aprendieron por las malas:

   - El separador se decide con `preg_match('/[\p{L}\p{N}]$/u', $prefix)` — sólo se añade `-`
     si el prefijo termina en letra o dígito. Si no, el ISP ya puso el suyo.
   - **El espacio final es significativo** (`Contrato N° `) y `TrimStrings` se lo comía. El
     campo está exceptuado en `bootstrap/app.php`. Si añades otro campo donde el espacio
     final signifique algo, tiene que ir en esa misma lista o nunca llegará a la base.

### Ejemplo: añadir un filtro por columna a un listado

Recaudos, Facturación y Gastos siguen la misma estructura de tres piezas. Cópiala; no
inventes una variante:

```php
// 1. Reglas — compartidas por el listado Y la exportación.
private function validatedInvoiceFilters(Request $request): array
{
    return $request->validate([
        'total_min' => 'nullable|numeric',
        'sort_by'   => 'nullable|in:issue_date,due_date,number,total,balance_due',
        'per_page'  => 'nullable|integer|min:1|max:200',
    ]);
}

// 2. Consulta — SIN orden ni paginación, para que el CSV no pueda divergir
//    de lo que el usuario tiene en pantalla.
private function filteredInvoicesQuery(Request $request, array $f)
{
    // Texto: SIEMPRE con las macros, nunca `like` ni `ilike` a pelo (trampa 4).
    if (!empty($f['number'])) $query->whereLike('number', $f['number']);

    // Importes: `isset`, no `!empty` — 0 es un valor válido y `!empty(0)` es false.
    if (isset($f['total_min'])) $query->where('total', '>=', $f['total_min']);

    // El tenant sale del usuario autenticado, jamás de un query param.
    ...
}

// 3. Listado — orden con desempate estable por `id`.
$query->orderBy($f['sort_by'] ?? 'issue_date', $f['sort_dir'] ?? 'desc')
      ->orderBy('id', 'desc')
      ->paginate($f['per_page'] ?? 20);
```

Cuatro reglas que no son opcionales:

- **`sort_by` va en lista blanca (`in:`)**: entra directo en el `ORDER BY`. Sin la lista, el
  parámetro es una inyección.
- **El desempate por `id`** hace falta en cualquier columna que repita valores (`issue_date`
  es una fecha sin hora y toda la facturación mensual comparte día): sin él, dos páginas
  repiten u omiten filas.
- **El `summary` se calcula sobre la MISMA consulta filtrada** (`clone $query`), no sobre la
  página ni en un endpoint aparte: si no, la cifra y la lista pueden responder a filtros
  distintos sin que nada lo delate.
- **El frontend no manda los vacíos** y devuelve a la página 1 en cada cambio de filtro; los
  campos de texto van con `debounce` de 400 ms y descartan respuestas viejas con un
  `requestId`, o al teclear rápido la primera en llegar pinta resultados obsoletos.

---


### Ejemplo: añadir una regla de cierre al § 15

El PR F2 metió la **regla 5** —«exigir prueba final o justificación de por qué no fue
posible»— y el camino no fue el que parecía.

**1 · Mira si tu regla tiene la forma de las demás.** `TicketWorkflow::REQUISITOS_DE_CIERRE`
es un mapa `campo => descripción`, y `requisitosFaltantes()` hace un `blank($ticket->{$campo})`.
Eso sirve para nueve de las diez reglas del § 15, que son todas «¿está lleno este campo?».

La quinta no: se cumple con una consulta a **otra tabla** («¿hay alguna medición con
`phase = final`?») **o** con un par de columnas que tienen que venir las dos. Forzarla en el
mapa habría obligado a que la constante dejara de ser declarativa.

Va aparte, en un método propio:

```php
private function faltaPruebaFinal(SupportTicket $ticket): bool
{
    if (TicketMeasurement::tienePruebaFinal((int) $ticket->getKey())) return false;

    return blank($ticket->final_test_waiver_reason) || blank($ticket->final_test_waiver_note);
}
```

Es el mismo patrón que ya usaba la regla 9 (solución temporal), que tampoco es un campo.

**2 · Súmala en LOS TRES sitios.** Es el error fácil:

| Sitio | Por qué |
|---|---|
| `cerrar()` | La regla en sí |
| `proposeClosure()` | El § 18 pone «pruebas finales» y «propuesta de cierre» en la misma frase |
| `transitions` (endpoint) | Para que la pantalla lo avise **antes** de abrir el modal |

Si se te olvida el tercero, la interfaz dirá «listo para cerrar» y el cierre responderá 422 —
justo lo que ese endpoint existe para evitar.

**3 · Si la regla admite una excepción documentada, persístela ANTES de evaluar.** El orden
importa: `faltaPruebaFinal()` lee el ticket, así que la justificación tiene que estar guardada
cuando se evalúe. Y deja **evento propio**, no basta con el del cierre: tiene que poder
consultarse aunque el ticket se reabra después.

**4 · Una lista «cerrada» que el documento no enumera se compone con su vocabulario, no se
inventa.** El § 13 pide «seleccionar una razón» y no da la lista. Las cinco razones salen de
A.4 R14/R15, A.1 S09, § 7 y la familia NF del Anexo A.2, más `otro`, que el § 15.8 exige que
siempre pida explicación. Queda registrada como decisión pendiente del cliente (**D-16**).

Ventaja de que viva en PHP y no en un catálogo de base: cambiarla es un cambio de lista
cerrada, no de código inmutable, así que no arrastra el coste de la R1. Desventaja: exige
desplegar. Aquí compensa porque **gobierna una validación** — poder editarla en caliente
cambiaría cuándo se puede cerrar un ticket sin revisión.

**5 · Cuenta con romper los tests que codificaban el contrato anterior.** El PR F2 rompió
nueve. Ninguno era un bug: cerraban tickets sin medición final, que hasta ese día era legal.

La regla **no se toca** para que pasen. Se actualiza el helper compartido —`ticketCerrable()`,
un solo sitio— y la prueba que contaba requisitos. Y la medición se inserta por SQL directo en
esos archivos: prueban el *workflow*, y hacerla pasar por el controlador de mediciones los
acoplaría a los permisos de otro módulo.

**6 · Elige el tipo mirando los EJEMPLOS del documento, no la intuición.** `value` es texto y
no `decimal` porque el § 13 mezcla «PPPoE conectado» con «RSSI –76 dBm» en la misma frase. Un
decimal habría obligado a partir la medición en dos tablas o a perder la mitad de los casos.

**7 · Clave foránea compuesta: mejor al crear la tabla.** La del PR F1 sobre
`support_ticket_attachment` hubo que añadirla con `ALTER TABLE` y quedó **sólo en
PostgreSQL** —SQLite no lo admite—. `ticket_measurement` nace con ella y la aplican los dos
motores:

```php
$table->foreign(['intervention_id', 'support_ticket_id'], 'ticket_measurement_intervention_fk')
    ->references(['id', 'support_ticket_id'])
    ->on('ticket_intervention')
    ->onDelete('restrict');
```

Requiere el `UNIQUE(id, support_ticket_id)` en la tabla referenciada, que por eso existe en
`ticket_intervention` además del `UNIQUE(support_ticket_id, sequence)`.

### Ejemplo: extender el expediente del ticket con una entidad nueva

El PR F1 (intervenciones técnicas) es la plantilla. Si mañana toca añadir mediciones (F2) o
materiales (F3), el camino ya está trillado y conviene repetirlo.

**1 · Decide si la entidad puede desaparecer.** Es la pregunta que gobierna todo lo demás.

- El **ticket** usa `SoftDeletes`: archivarlo es una operación de negocio reversible y
  auditada (PR C).
- Una **intervención** no: es la constancia de que alguien fue y actuó. Por eso
  `ticket_intervention` **no tiene `deleted_at`**, no tiene endpoint de borrado, y el modelo
  bloquea `deleting`.

Un borrado blando en una entidad de evidencia es una puerta trasera: basta marcar la fila para
que desaparezca del expediente sin que el histórico lo cuente. El § 15.10 del requerimiento lo
prohíbe expresamente.

**2 · Si no se borra, define cómo se corrige.** La inmutabilidad sin salida es inutilizable.
En intervenciones el cerrojo es `finished_at`:

```
finished_at NULL  → en curso, editable
finished_at lleno → cerrada; corregir exige REABRIR con motivo (10–500 caracteres)
```

El cerrojo va en **dos sitios**: el controlador (que devuelve un 422 explicando qué hacer) y
el hook `saving` del modelo (para que un camino nuevo no se lo salte en silencio).

**3 · Congela lo que pueda desaparecer.** `technician_name` se copia al registrar, igual que
`author_name` en notas y adjuntos (H-6) y el titular en `invoices` (P-43). Las FK a `users`
van a `SET NULL`, nunca `CASCADE`: dar de baja a un empleado no puede borrar lo que hizo.

**4 · Si una tabla hija debe pertenecer al mismo padre, dilo en la base.** El caso de la
evidencia:

```sql
ALTER TABLE support_ticket_attachment
ADD CONSTRAINT support_ticket_attachment_intervention_fk
FOREIGN KEY (intervention_id, ticket_id)
REFERENCES ticket_intervention (id, support_ticket_id)
```

Requiere un `UNIQUE(id, support_ticket_id)` en la tabla referenciada, que por eso existe
además del `UNIQUE(support_ticket_id, sequence)`.

Con una foránea simple, colgar una evidencia del ticket 10 de una intervención del ticket 77
sólo lo impediría el `where` del controlador. Y `support_ticket_attachment` **no tiene
`tenant_id`** —lo deriva del ticket—, así que ese cruce podría saltar de ISP.

> **Ojo con SQLite.** No admite añadir foráneas a una tabla existente con `ALTER TABLE`, así
> que la restricción se crea sólo bajo `pgsql` y el test correspondiente se salta con
> `markTestSkipped` y un mensaje que dice por qué. No lo silencies: el CI sí corre PostgreSQL.

**5 · Correlativos: calcula dentro de una transacción y garantiza en la base.**

```php
SupportTicket::whereKey($id)->lockForUpdate()->first();
$siguiente = (int) TicketIntervention::where('support_ticket_id', $id)->max('sequence') + 1;
```

El `lockForUpdate` serializa el cálculo; el `UNIQUE(support_ticket_id, sequence)` es la
garantía real. En SQLite el lock no emite SQL, pero el motor serializa las escrituras y el
índice sigue protegiendo.

**6 · Permiso nuevo ⇒ backfill en el MISMO PR.** `ticket_close_override` se declaró sin
repartirse y quedó inalcanzable (**P-52**). Un permiso sin backfill no es una capacidad nueva,
es una función muerta. El backfill de `ticket_intervene` concede a quien ya tenía
`ticket_attach`, recorre `role` fila a fila —`permissions` es JSON y los operadores difieren
entre motores— y salta los roles con comodín `*`.

**7 · Escrituras sobre ticket archivado.** Usa `SupportTicket::findOrFail()` sin
`withTrashed()`: el scope global de `SoftDeletes` lo deja fuera y responde 404. Para **leer**,
`withTrashed()` condicionado a `ticket_archive`/`ticket_restore`, porque el expediente
archivado sigue siendo consultable para quien puede verlo.

**8 · Componente Vue aparte.** `SupportDetail.vue` pasa de 1 800 líneas. `TicketInterventions.vue`
recibe `puedeIntervenir` y `ticketArchivado` como props y emite `cambio`; la autorización real
la pone siempre el servidor. Y usa la escala con nombre (`z-app-modal`), no un `z-[9999]`
suelto — hay un test que lo vigila.

### Ejemplo: agregar o cambiar un código de catálogo del ticket

Los catálogos del ticket (`ticket_status`, `ticket_priority`, `ticket_category`,
`ticket_symptom`, `ticket_cause`, `ticket_solution`, `ticket_result`) tienen una regla que
no es negociable y que conviene entender antes de tocarlos:

> **`code` es inmutable. `label` no.**

**1. ¿Qué cambió de verdad?**

| Lo que quieres hacer | Qué es en realidad | Cómo se hace |
|---|---|---|
| Corregir «Alat» → «Alta» | Cambió la **redacción** | `UPDATE ... SET label = 'Alta', revision = revision + 1` sobre la misma fila. Aplica retroactivamente a todos los tickets, que es lo que quieres |
| `high` pasa a llamarse `alta_prioridad` | Cambió el **significado** (o al menos la identidad) | Fila **nueva** con el código nuevo + `valid_until = now()` en la vieja. Nunca un `UPDATE` del código |
| Retirar una prioridad que ya no se usa | Retiro | `valid_until = now()`. **Nunca `DELETE`** |

Si intentas borrar una fila que algún ticket usa, la base de datos te lo impedirá: las FK
son `ON DELETE RESTRICT`. Eso es deliberado — un ticket histórico tiene que poder decir
siempre en qué estado quedó.

**2. Siembra desde una migración, jamás desde un seeder**

```php
// database/migrations/AAAA_MM_DD_..._add_ticket_symptoms.php
$existentes = DB::table('ticket_symptom')->whereNull('tenant_id')->pluck('code')->all();

foreach ($nuevos as $fila) {
    if (in_array($fila['code'], $existentes, true)) {
        continue;  // idempotente: no toca lo que ya está
    }
    DB::table('ticket_symptom')->insert($fila + [
        'valid_from' => now(), 'revision' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}
```

Las migraciones llegan a `public` (en el despliegue), pero los seeders **nunca siembran
`public`**. Un catálogo que dependa del seeder queda vacío en producción, y sin filas en
`ticket_status` no se puede crear ni un ticket. Ya pasó con `cut_type` (ver
`2026_07_31_000001`); no vuelvas a pagarlo.

**3. Sube la versión del catálogo**

```php
DB::table('ticket_catalog_version')
    ->where('catalog', 'symptom')
    ->update(['version' => DB::raw('version + 1'), 'updated_at' => now()]);
```

Es lo que un integrador externo consulta para saber si su copia cacheada sigue vigente sin
descargar el catálogo entero.

**4. Filas propias de un ISP**

En los tres catálogos extensibles (`symptom`, `cause`, `solution`), `tenant_id NULL` es
fila de plataforma y un valor es fila de ese ISP. Al crear una fila con `tenant_id`,
**valida en código que el código no exista ya como global**: ningún índice puede impedirlo
(ver P-21 en `MEJORAS_RECOMENDADAS.md`).

### Ejemplo: tocar el flujo del ticket (formal y simple)

Desde la bitácora § 133 cada ISP elige su flujo (`tenant.ticket_workflow_mode`). Lo que hay
que saber antes de tocar `AppSupportTicketWorkflow`:

1. **Todo método que decide algo del flujo lleva el modo.** `destinosSegunModo`,
   `permiteSegunModo`, `puedeCerrarDesde`, `puedeProponerDesde`, `caminoAlCierreSegunModo`,
   `requisitosDeCierre`, `requisitosDePropuesta`, `exigePruebaFinal`,
   `solucionTemporalExigeAutorizacion`, `siguientePaso`, `pasosAlAsignar`. Las constantes
   viejas (`TRANSICIONES`, `PUEDE_CERRAR_DESDE`, `REQUISITOS_DE_CIERRE`…) son **el formal**;
   un endpoint nuevo que las use a pelo ignora el modo simple sin ningún error. Resuelve el
   modo con `TicketWorkflow::modoDelTenant($ticket->tenant_id)` —del **ticket**, no del usuario—.
2. **Un estado nuevo necesita grupo y nombre corto.** Añádelo a `GRUPOS` (decide en qué
   pestaña de la cola sale y su color) y a `ETIQUETAS_SIMPLES`. Si no, la prueba
   `todo_codigo_de_la_matriz_tiene_grupo_y_nombre_simple` falla.
3. **El simple no tiene estados propios.** No crees filas de `ticket_status` para él: reutiliza
   los códigos del formal y cambia la etiqueta en `ETIQUETAS_SIMPLES`. Así el historial, los
   reportes y la API de socios hablan el mismo idioma en los dos modos.
4. **Los permisos no dependen del modo.** Si te tienta poner `if (esSimple) no pidas X permiso`,
   no: el modo decide qué es posible; el rol, quién.
5. **La pantalla no tiene copia de la matriz.** Pinta lo que devuelve
   `GET /support/{id}/transitions` (`next_step`, `checklist`, `transitions[].primary`). Un paso
   nuevo que deba ser el principal se declara en el servidor (`siguientePaso()`), no en Vue.
6. **Colores: por grupo, en un solo sitio.** `resources/js/utils/ticketStyles.js`
   (`groupBadgeClass`, `priorityBadgeClass`, `ageInfo`, `telUrl`, `whatsappUrl`, `mapsUrl`).
   No vuelvas a escribir un mapa `{ open: …, in_progress: … }` en un componente.
7. **El cliente desde soporte:** `components/support/TicketCustomerCard.vue` sobre
   `GET /support/customer-context/{user}`. El saldo sólo llega con `view_billing`/`view_invoices`;
   si añades un dato de dinero, va dentro de `billing`, nunca en `customer`.

**Trampa de PostgreSQL:** no intentes garantizar la unicidad con
`UNIQUE(tenant_id, code)`. En SQL `NULL` nunca es igual a `NULL`, así que ese índice deja
pasar dos filas globales con el mismo código. Por eso hay dos índices parciales disjuntos.

**5. Después de escribir, vacía la caché**

`App\Support\TicketCatalogs` cachea por petición. Si editas un catálogo y vuelves a
leerlo en la MISMA petición, obtendrás el valor viejo:

```php
app(TicketCatalogs::class)->flush();   // o flush('ticket_status') para uno solo
```

En producción esto sólo hace falta en la petición que hace la edición; la siguiente
recarga sola.

**6. En el frontend no escribas etiquetas**

Usa el composable, que pide `GET /api/catalogs/ticket` una sola vez por sesión:

```js
import { useTicketCatalogs } from '@/composables/useTicketCatalogs'

const { statuses, cargar, statusLabel } = useTicketCatalogs()
onMounted(() => cargar())
```

Los mapas de **color** sí se quedan en el componente, indexados por `code`. La regla:
el color es presentación y se decide por código —que es estable—; la etiqueta es dato de
negocio y viene del catálogo. Nunca compares contra la etiqueta.

**7. Los asuntos frecuentes NO son uno de estos catálogos**

`ticket_subjects` es vocabulario propio de cada ISP (sin filas de plataforma, sin `code`, sin
vigencia por fechas, con `is_active`) y se administra por pantalla, no por migración. En el
backend no hay que tocar nada para añadir un asunto. En el frontend:

- El campo de asunto es **un componente**, `TicketSubjectField` (`{ subject_id, subject }`), que
  usan el alta, la edición y el modal de cierre. No vuelvas a poner un `<input>` de asunto suelto:
  el filtro sólo sirve si todo el que radica elige del mismo catálogo.
- Los vigentes llegan en `subjects` de `GET /api/catalogs/ticket`. Quien los cambie tiene que
  refrescar con `cargar(true)` (lo hace `Support.vue` al cerrar el gestor). El **filtro** del
  listado usa `GET /api/support/subjects`, que incluye los desactivados: un asunto retirado no
  se ofrece al radicar, pero sus tickets se tienen que poder encontrar.
- En el servidor, `subject_id` manda sobre `subject`: con asunto del catálogo el texto lo pone
  `SupportTicketController::resolverAsunto()`. Si aceptas el asunto por otra puerta, pásalo por
  ahí.

**Trampa de Eloquent (te va a morder):** si te tienta escribir un ayudante que devuelva
`Attribute` para no repetir accessors, **no le declares el tipo de retorno**. Eloquent
descubre los accessors reflexionando sobre los métodos cuyo tipo declarado es `Attribute`
y los **invoca sin argumentos**; un ayudante con parámetros revienta el modelo entero con
«Too few arguments». Está documentado en `SupportTicket::atributoDeCatalogo()`.
## 11. Trampas conocidas

| # | Trampa | Detalle |
|---|---|---|
| 1 | **`.env` local apunta a producción** | `DB_SCHEMA=public` = datos reales. Verifica antes de cualquier escritura |
| 2 | **`migrate:both` desde local** | Aplica en `public` (producción) una migración cuyo código aún no está desplegado. Desde local, `migrate` sólo en `ispwatch_dev`; `public` migra en el despliegue (§ 5) |
| 3 | **`customer_profile.status` es booleano** | Compararlo con `'active'` lanza `22P02` en PostgreSQL y coincide con cero filas en SQLite |
| 4 | **`LIKE` sensible a mayúsculas** | Usa las macros `whereLike`/`orWhereLike`, que eligen operador por driver. Escribir `ilike` a pelo tiene el defecto simétrico: SQLite no lo conoce y revienta en los tests |
| 5 | **Scope de tenant sobre `Role`** | Si `users.tenant_id` ≠ `role.tenant_id`, el rol se anula y sale un falso 403. Carga el rol con `withoutGlobalScope('tenant')` |
| 6 | **Permiso nuevo sin backfill** | El frontend lee `role.permissions` de la base, no `getPermissionsByRole()`. Ejecuta `php artisan permissions:sync` |
| 7 | **Cifrado de credenciales** | Ya resuelto: se cifran en su propia columna y las `*_encrypted` se eliminaron. **No cifres columnas por las que se filtre en SQL** (`pppoe_username` tiene índice único): un valor cifrado no es consultable |
| 8 | **La IP del router deriva** | Usa `RouterEndpointResolver`, no `router->ip` directamente |
| 8a | **El `l2tp-client` NUNCA debe usar el perfil `default`** | En un router que también es servidor PPPoE, `default` trae `local-address` y el túnel se queda con esa IP en vez de la del overlay: ISPWatch pierde el equipo entero sin ningún error visible. El script crea `ISPWatch-VPN` (sin direcciones) y lo recrea **después** de quitar la interfaz — con la interfaz puesta, el perfil está en uso y el `remove` falla |
| 8b | **Que el túnel esté arriba no significa que el router responda** | La sesión puede figurar en `/ppp active`, con contadores subiendo, mientras el equipo del otro lado **no se quedó con la dirección** del overlay y reenvía nuestros paquetes a su gateway. Compruébalo con `php artisan router:probe-overlay <id>` antes de auditar credenciales o firewalls |
| 8c | **`firmware_version` tiene tres formatos** | `7.23.1 (stable)`, la etiqueta `v6`/`v7` que escribe el formulario, y el id de `script_version` (`2`=v7, `3`=v6). Léelo **siempre** con `App\Support\RouterOsVersion`; una expresión `N.N` a pelo da false para `v7` y degrada el transporte a L2TP sin avisar |
| 9 | **SSH del cliente puede no estar en el 22** | Usa `Router::sshPort()` y pasa `port=` |
| 10 | **`/ip hotspot user profile` no acepta `comment`** | Añadirlo rompe el comando entero |
| 11 | **Subida múltiple de fotos** | `413`/`504` sin JSON. Comprimir y enviar de una en una |
| 12 | **Push PPPoE síncrono** | 17–34 s por cliente; el gateway corta. Usa el camino asíncrono |
| 13 | **`cut_type` vacío en producción** | `OverdueSuspensionService` compara por el **nombre literal** `'Corte Automático'`. Sin filas en la tabla, nadie se corta |
| 14 | **`email_verified_at` no está en `$fillable`** | `User::create()` lo descarta en silencio y el usuario nace sin verificar → el login devuelve 403. Márcalo con `forceFill()` |
| 15 | **`SubstituteBindings` corre antes que el middleware de ruta** | En el grupo `api`, un id inexistente en una ruta con vinculación implícita (`destroy(Router $router)`) devuelve **404 antes** de comprobar el permiso. Al testear autorización, crea el registro |
| 16 | **`password_rb`, `vpn_password` y `wg_private_key` están en `$hidden`, y el formulario NO debe volver a prellenarlas** | Desde KAN-45 la API no las devuelve; para saber si hay contraseña guardada está `has_password_rb`. `RouterEdit.vue` arranca el campo vacío y sólo envía `password_rb` si se escribió una nueva («en blanco = conservar»). Si un formulario vuelve a mandar `password_rb: ""`, la validación la rechaza (`sometimes\|required`); si la manda `null` en un router RADIUS, la **vacía**. No reintroduzcas el prellenado: era lo que obligaba a serializar el secreto. **Lo mismo vale para `Sectorial::pass_rb`** (desde el 2026-11-07: `$hidden`, `has_pass_rb`, y `SectorialController::update()` ignora un `pass_rb` vacío). Toda columna con cast `encrypted` es un secreto: si la añades a un modelo, va también en `$hidden` |
| 17 | **El modo de corte se compara normalizado** | Usa `CutType::matches()` / `isAutomatic()`, nunca `=== 'Corte Automático'`: una tilde de menos dejaba de cortar sin ningún error |
| 18 | **`*/` dentro de un docblock lo cierra antes de tiempo** | Un comentario tipo `/** ... on*/url() ... */` rompe con `syntax error, unexpected identifier` en la línea *siguiente*, no en la que tiene el error. Pasó dos veces escribiendo docs de `BlockMarkerInjector`/`AdvancedTemplateSanitizer` (`on*/url()`, `cliente.*/empresa.*`). Evita `algo*/algo` en prosa dentro de `/** */` |
| 19 | **No todas las propiedades CSS de HTMLPurifier están activas por default** | `CSSDefinition::doSetup()` sólo registra un subconjunto; `display`/`visibility`/`overflow`/`opacity` requieren `CSS.AllowTricky`, `border-radius` (y variantes) requiere `CSS.Proprietary` (no `Tricky`) — mensajes de error como `Style attribute 'X' is not supported` no dicen cuál flag falta. Verifica contra el código fuente de `CSSDefinition.php` instalado, no contra la memoria/docs generales de HTMLPurifier. **Nunca** actives `CSS.Trusted` (habilita `position`/`z-index`) ni `HTML.Trusted` (habilita `<script>`) para resolver esto |
| 20 | **`id` se descarta siempre sin `Attr.EnableID`** | Declarar `div[id]` en `HTML.Allowed` **no alcanza** — sin `Attr.EnableID => true`, HTMLPurifier lo quita en silencio. Con el flag activo, además valida sintaxis (rechaza valores como `javascript:alert(1)`) y fuerza unicidad en todo el documento (un `id` duplicado se descarta en la 2ª aparición) — verificado empíricamente antes de activarlo en `AdvancedTemplateSanitizer` (auditoría 2026-08-03) |
| 21 | **El serializador de libxml percent-codifica `\` en atributos URI** | Cualquier fragmento HTML que pase por el round-trip de `DOMDocument::saveHTML()` (ej. `BlockMarkerInjector::spliceIntoDom()`) y tenga un `src`/`href` con backslash lo convierte en `%5C` — invisible en producción (Linux, `public_path()` sólo da `/`), pero rompe rutas locales en un dev Windows. `BlockPlaceholderResolver::resolveLogo()` normaliza a `/` explícitamente antes de renderizar el partial por esto |
| 22 | **Nunca crees archivos/directorios a mano bajo `public_path('storage/...')` en un test** | Si el symlink de `php artisan storage:link` todavía no existe en ese entorno, un `mkdir(..., true)` recursivo lo reemplaza por un **directorio real** — y `storage:link` después se salta la creación porque el destino "ya existe", dejando el symlink roto de forma permanente (rompe el logo de **toda** la app, no sólo del test). Pasó de verdad en un dev Windows real escribiendo los tests de `empresa.logo` (auditoría 2026-08-03/04). Usa `Storage::disk('public')->put()/delete()` (escribe directo en `storage/app/public`, nunca toca `public/storage`) y, si el test necesita que el symlink exista, créalo defensivamente con `if (!is_link(public_path('storage'))) Artisan::call('storage:link')` — nunca con `mkdir()` |
| 23 | **Un campo `encrypted` no desencriptable tumba TODO el endpoint que lo toca, aunque sea sólo de paso** | `TenantController::show()` leía `$tenant->google_maps_api_key` (cast `encrypted`, sin relación con el resto del payload) sólo para armar un booleano — un `DecryptException` ahí tumbaba con 500 branding, nombre, dirección, todo. La `APP_KEY` de este `.env` local no coincide con la que cifró los datos sincronizados desde producción (`ispwatch_dev` **y** `public` fallan igual — no es cosa del schema), probablemente porque dev y producción tienen `APP_KEY` distintas por diseño (ver `MEJORAS_RECOMENDADAS.md` P-6). Cualquier acceso a un campo `encrypted` que no sea el propio flujo que lo espera (conexión a router, túnel VPN) debe envolverse — patrón: `TenantController::safeGoogleMapsApiKey()` |
| 24 | **`insertBefore()` con un `DocumentFragment` vacío dispara un warning de PHP** | `BlockMarkerInjector::replaceMarkersInTextNode()` construía el fragmento a insertar sin comprobar si el valor del bloque era `''` (caso normal y frecuente: `{{empresa.logo}}` sin logo subido, `{{contrato.firma_cliente}}` antes de firmar) — `insertBefore($fragmentoVacio, $textNode)` dispara "Document Fragment is empty", detectado sólo al probar end-to-end con un HTML real (2026-08-04), ningún test unitario aislado lo cubría. Saltar el `insertBefore()` cuando el fragmento es `''` es equivalente a insertar "nada" — mismo resultado, sin el warning |
| 25 | **dompdf y las alturas fijas en tablas: páginas en blanco** | `height` en `<table>`/`<td>` (atributo o CSS) es un MÍNIMO en un navegador, que se ignora cuando el contenido crece; dompdf lo trata rígidamente y genera páginas EN BLANCO. `AdvancedTemplateSanitizer::fixDompdfPaginationQuirks()` lo retira de toda la familia `<table>` (no de `<img>`/`<div>`, donde es legítimo). Medido sobre un contrato real: sólo quitando las alturas, 8 páginas con 3 en blanco → 7 con 1 |
| 26 | **dompdf no parte una celda de tabla entre páginas — y RECORTA lo que no cabe** | Un `<td>` cuyo contenido excede el alto de una página se empuja entero a la siguiente (dejando la anterior en blanco) y el excedente **se pierde**, sin ningún error. Medido sobre un contrato real: el mismo bloque como tabla daba 7 páginas / 1 en blanco / 15.847 caracteres; convertido a `<div>` (texto plano idéntico), 6 páginas / 0 en blanco / **17.682** caracteres. **Nunca envuelvas contenido que pueda superar una página en una celda de tabla**; usa `<div>`, que fluye entre páginas. No se corrige en el sanitizer a propósito: saber si el contenido desbordará exige renderizar, y convertir tablas a divs a ciegas alteraría el diseño del tenant |
| 27 | **Una ruta literal debe declararse ANTES que su hermana con `{id}`** | `Route::get('/billing/invoices/{id}')` captura también `/billing/invoices/export` si se registra primero: la petición entra a `show('export')` y devuelve un 404 de "factura no encontrada" en vez de exportar — sin ningún indicio de que el problema es el orden de las rutas. Las tres rutas `/export` de Finanzas van deliberadamente encima de sus `{id}` |
| 28 | **Un CSV para Excel en español necesita `;`, BOM y coma decimal** | Con configuración regional es-CO: separado por comas, Excel apelmaza todas las columnas en una; sin BOM UTF-8, las tildes salen como `Ã³`/`Ã±`; y un importe escrito `50000.00` se lee como **texto** (no suma) porque el separador decimal esperado es `,`. El trait `ExportsCsv` resuelve los tres (`;`, `\xEF\xBB\xBF`, `number_format(..., ',', '')`) — no "corrijas" el separador a coma sin probarlo en un Excel es-CO real |
| 29 | **Un `default` en la migración NO le da valor al objeto recién creado** | `CustomerAdditionalService::create([...])` sin `is_active` ni `quantity` devuelve una instancia con **ambos en `null`**: el default de PostgreSQL protege a la *fila*, no al *objeto* que quedó en memoria. La fila en base sale bien; el modelo que tienes en la mano, no — hasta que lo relees. Lo detectó un test de la fase 1 de servicios adicionales (`coversPeriod()` daba la asignación por inactiva), pero el daño real habría llegado al cobrar: `unit_price * null` deja el cargo en **cero**, sin error y sin que nadie lo note. Repite los defaults en `protected $attributes` de todo modelo cuyos valores se lean antes de releer la fila |
| 30 | **Una relación cuyo snake_case coincide con una columna FK la PISA en el JSON** | La relación `assignedBy()` se serializa como `assigned_by` — exactamente el nombre de la columna FK. Con la relación cargada, `assigned_by` deja de ser un id y pasa a ser un objeto; sin cargar, vuelve a ser un id. La misma clave significa dos cosas según el `->with()` del controlador, y quien consume la API no tiene forma de saber cuál le va a llegar. Detectado por un test de la fase 3 de servicios adicionales (`assertJsonPath('assigned_by', $id)` recibía un array). Se renombró a `assigner()`, conservando `'assigned_by'` como FK. **Nunca nombres una relación igual que su propia columna FK** — pasa con todo par `xxxBy()`/`xxx_by` y `xxxTo()`/`xxx_to` |
| 27 | **Cachear el contexto 2D de un `<canvas>` en una variable de `<script setup>`** | El canvas de firma de `InstallationDetail.vue` vive dentro de un `v-if="loading"`/`v-else`: **cada recarga de la orden lo desmonta y monta otro**. Un `let ctx = canvas.getContext('2d')` guardado aparte sigue apuntando al canvas viejo, ya fuera del DOM → el trazo se dibuja donde nadie lo ve y `toDataURL()` del canvas nuevo devuelve un PNG transparente que el backend acepta como firma válida (era exactamente el bug de "la firma no se ve ni se guarda", 2026-08-05). Cachea el contexto en un `WeakMap` **por elemento**, refresca sin desmontar (`loadInstallation({ silent: true })`) y comprueba que haya trazo real barriendo el canal alfa (`canvasHasInk()`), nunca con una bandera reactiva |
| 28 | **`frame-src` no se hereda gratis de `default-src`** | Mostrar un PDF generado en el navegador (`<iframe src="blob:…">`) exige `frame-src 'self' blob:` explícito en `SecurityHeaders`; sin él la CSP cae en `default-src 'self'` y el navegador rechaza el frame — recuadro gris con icono de documento roto, **cero rastro en los logs del servidor**. Cualquier cambio de CSP se despliega con el **backend**: subir sólo el frontend no arregla nada. Fijado en `SecurityHeadersTest` |
| 29 | **Un `<img>` a `public_path('storage/…')` en un PDF NO funciona: los archivos están en S3** | La hoja de instalación pintaba recuadros de imagen rota durante meses sin que nadie lo notara (dompdf no lanza error: dibuja el hueco). Para meter un archivo de S3 en un PDF hay que **leerlo e incrustarlo como data URI**; `enable_remote = false` además impide cualquier fetch por URL. El logo del tenant sí funciona porque vive en el disco `public` local, no en S3 |
| 30 | **`setPaper()` con un tamaño desconocido no falla: se queda callado** | dompdf no lanza excepción ni loguea si le pasas `'papiro'`; produce un canvas raro y sigue. Por eso `TemplateRenderer::applyPaper()` revalida contra `DocumentTemplate::PAGE_SIZES`/`PAGE_ORIENTATIONS` y cae al default aunque `UpdateDocumentTemplateRequest` ya haya validado en la entrada — la fila puede venir de un `UPDATE` a mano o de una migración desde otro sistema |
| 31 | **`Barryvdh\DomPDF\PDF` resuelve casi toda su API por `__call()`** | `setPaper()`, `setWarnings()` y compañía **no están declarados** en la clase: se reenvían al `Dompdf` interno. Mockery valida contra los métodos reales, así que un `Mockery::mock(PDF::class)` revienta con `BadMethodCallException: Method … does not exist on this mock object` **señalando el código de producción, no el test**. Por eso el doble se construye **siempre** con `$this->fakePdf()` (`Tests\TestCase`, KAN-65), que ya trae `shouldIgnoreMissing(\Mockery::self())`. `FakePdfHelperTest` falla si alguien mockea `PDF::class` a mano |
| 32 | **Un diseño a dos columnas no cabe en A4 vertical** | A 96 dpi, A4 vertical deja ~698 px útiles y horizontal ~1027 px. Un contrato CRC a dos columnas necesita ~950 px: en vertical dompdf lo aprieta y descuadra la maquetación entera, **sin error alguno**. Se resuelve con `page_orientation = 'landscape'` en la plantilla, no rediseñando un formato regulado |

| 33 | **Un `delete payload.campo` en el frontend es indistinguible de "no se guardó"** | `InstallationDetail.vue::buildSheetPayload()` borraba `client_ip` del payload cuando el core tenía PPPoE: el técnico escribía la IP del cliente, el POST salía sin ella y el backend guardaba bien lo que le llegó. Ni error, ni log, ni validación que se queje — sólo un campo vacío la próxima vez que se abre la orden. Si un campo se muestra, se guarda; si no se debe guardar, no se debe mostrar. Ver `BITACORA_TECNICA.md` § 20 |
| 34 | **Un formulario largo con un solo botón de guardar al final** | La tarjeta *Conexión / Red* de `InstallationDetail.vue` no tenía botón propio: el único `Guardar hoja` vivía en la tarjeta siguiente y guardaba las dos, pero nada lo decía en pantalla. Llenar la primera y salir perdía el trabajo en silencio. Cada bloque visualmente independiente necesita su acción de guardado (aunque llame al mismo handler). *Desde § 114 la hoja ya no tiene campos a mano: `Guardar hoja` desapareció y señal y observaciones viven en Conexión / Red* |
| 31 | **El `$periodStart` de `createMonthlyInvoiceFor()` NO siempre es el día 1** | Llega como `$charge['period_start']`, y en una primera factura prorrateada eso es el **día de instalación** (`2026-07-11`), no el inicio del mes. Cualquier cálculo que necesite el mes natural —la ventana de vigencia de un servicio adicional, su prorrateo— debe derivarlo de `$periodEnd->copy()->startOfMonth()`, que sí es siempre fin de mes en ese método. Usar el `$periodStart` recibido prorratea por error asignaciones antiguas, y el error sólo aparece en clientes instalados a mitad de mes |
| 35 | **Una relación NO puede llamarse igual que una columna del mismo modelo** | `customer_installations` tiene una columna `equipment` (texto libre "equipo previsto"). Al añadir la relación `equipment()` hacia `installation_equipment`, `$installation->equipment` seguía devolviendo **el string**: Eloquent resuelve primero `$attributes` y sólo cae a las relaciones si no hay atributo con ese nombre — ni siquiera un `loadMissing('equipment')` previo cambia eso, porque la relación queda cargada pero inalcanzable por la propiedad. La vista del PDF habría hecho `->count()` sobre un texto. Se llama `equipmentItems()`. Es la trampa gemela de la #30 (relación que pisa una FK), pero al revés: aquí la **columna** gana |
| 37 | **El tenant NUNCA sale de un parámetro de la petición** | Dos casos vivos encontrados el 2026-08-06: `billing/stats` lo leía de `?tenant=` (cualquiera con `view_billing` podía pedir las finanzas de otra empresa cambiando la URL) y `routers/{id}/free-ips` de `?tenant_id=` con un `if ($tenantId)` que, al no llegar nunca desde el frontend, dejaba la consulta **sin filtro** y escondía IPs libres. Deriva siempre de `$request->user()->tenant_id`, o usa `BelongsToTenant` — y desconfía de todo `if ($tenantId)`: un filtro condicional es un filtro que algún día no se aplica |
| 36 | **Un `whereIn` polimórfico con NULL no filtra: usa un índice único sin nulos** | En `inventory_balances` el custodio es `holder_type` + `holder_id` **NOT NULL** en vez de `branch_id`/`user_id` nulables, porque el índice único `(tenant_id, stock_id, holder_type, holder_id)` es lo que impide saldos duplicados — y en PostgreSQL **dos NULL son distintos entre sí**, así que un único sobre columnas nulables deja pasar duplicados en silencio. Si necesitas unicidad sobre "una de dos referencias", conviértelo en par tipo+id antes que en dos columnas nulables |
| 38 | **Un `try/catch` NO protege una transacción de PostgreSQL: hace falta un SAVEPOINT** | Una sentencia que falla deja la transacción **abortada**, y desde ahí toda consulta revienta con `SQLSTATE[25P02] current transaction is aborted` aunque la excepción se haya atrapado — sólo un `ROLLBACK` la desbloquea, y sólo un `ROLLBACK TO SAVEPOINT` sin perder lo anterior. `MoneyAuditObserver::write()` tenía el `try` y aun así tumbaba el `Payment::create()` que auditaba. Toda escritura accesoria que no deba tumbar la operación principal (bitácora, métricas, notificaciones) va envuelta en `Connection::transaction()`, que emite el SAVEPOINT solo cuando ya hay transacción abierta. **En sqlite la diferencia es invisible**, así que esto sólo lo caza el job de PostgreSQL del CI. Ver `BITACORA_TECNICA.md` § 28 |
| 52 | **Un `unique` que codifica «no a la vez» como «nunca»** | `installation_equipment.device_id` era único para impedir que un equipo estuviera instalado en dos casas **a la vez**. Mientras la única forma de devolver algo fue *borrar* la línea de la hoja, las dos lecturas coincidían. Al añadir el retiro desde un ticket —que respeta la hoja vieja como historia— reinstalar ese equipo en otro cliente reventaba el INSERT, y el aparato quedaba inservible para el resto de su vida útil sin que nadie entendiera por qué. Un invariante temporal («no a la vez») va en la fila que representa el estado actual (`inventory_device.status`), no en la tabla que acumula historia. Ver `BITACORA_TECNICA.md` § 78 |
| 61 | **`permission:a,b` es un OR, no un AND** | `CheckPermission` deja pasar a quien tenga **cualquiera** de los permisos listados, y está documentado en su propio docblock. Las rutas de equipos del ticket nacieron con `permission:view_support,ticket_edit` pensando «hace falta ver soporte **y** poder editar»: lo que decían de verdad era «basta con `view_support`», que lo tiene todo el módulo. Un permiso de **lectura** autorizaba descontar existencias y cambiar la custodia de un bien. Regla: para gobernar una escritura, **un solo permiso**. El OR es para datos de referencia que una pantalla necesita aunque el permiso dueño no sea suyo |
| 62 | **Un guard que usa «existe la fila» como proxy de «es el estado actual»** | `InventoryDeviceController::destroy` rechazaba borrar un equipo si aparecía en `installation_equipment`. Era correcto mientras la única forma de devolver un equipo fuera **borrar** esa fila. En cuanto el retiro por ticket pasó a **conservarla** como historia, el proxy mintió: un aparato ya devuelto a bodega seguía teniéndola y el guard lo rechazaba para siempre, con un mensaje falso y sin salida. Una tabla que **acumula historia** no puede responder «¿dónde está hoy?»; eso lo responde la fila de estado (`inventory_device.status`). Hermana de la trampa 52 |
| 63 | **`$table->enum()` no se hace cumplir en SQLite, y sí en PostgreSQL** | En PostgreSQL, Laravel traduce `enum` a `varchar` + un `CHECK` con nombre (`<tabla>_status_check`). En SQLite lo traduce a `varchar` **y nada más**. Un valor fuera de la lista pasa la suite entera en local y revienta únicamente en el job de PostgreSQL, con un error que apunta a la línea del `create()` y no a la causa. Pasó con `customer_installations.status`, que es `enum('pendiente','completada','cancelada')` —en **castellano**, a diferencia de `payments.status`, que es `'completed'` en inglés—: un fixture nuevo escribió `'completed'` y el PR se fue a rojo en CI estando verde en local. **Antes de inventar un valor de estado, mira la migración que creó la columna**; el idioma no es uniforme entre tablas. La corrección de fondo —pendiente, ver P-59— son constantes en el modelo (`CustomerInstallation::STATUS_COMPLETADA`) para que el valor no se teclee nunca a mano |
| 53 | **Autorizar por código de rol en vez de por permiso** | Hasta 2026-11-26 existía `staff_profile` (`CheckStaffProfile`), que dejaba pasar los **códigos** `admin`/`staff` y no miraba permisos. Las operaciones de ticket vivían detrás: un técnico con «Tickets · cerrar» marcado en Roles veía el botón y la API le respondía 403, y no había casilla que lo arreglara (P-45, § 137). Se eliminó: **toda** autorización va por `permission:`, que es lo que configura el panel de Roles. Si una regla parece depender del rol («sólo Staff cobra»), conviértela en un permiso nuevo **con su backfill** a los roles que ya la tenían (ej. `ticket_charge`, migración `2026_11_26_000001`). `TicketGranularPermissionsTest::ninguna_ruta_autoriza_por_codigo_de_rol` falla si alguien lo reintroduce |
| 51 | **Tocar una ruta de `v1/partner` sin tocar el OpenAPI** | `docs/openapi/ispwatch-partner-v1.yaml` es el archivo que el integrador **compila**, no que lee: con él genera su cliente y valida sus respuestas. Un endpoint nuevo sin documentar, uno documentado que ya no existe, o un `ability` que no coincide, rompen su integración semanas después y en su entorno — donde lo primero que se sospecha es su código. `PartnerOpenApiContractTest` compara rutas y `x-ability` en los dos sentidos y falla en el mismo PR |
| 52 | **Contenido del Centro de Ayuda escrito sólo en el seeder** | `HelpCenterSeeder` es desde KAN-75 un **upsert** (categoría por `name`, artículo por `category_id` + `title`) que no borra lo creado desde la UI. Pero los seeders corren **sólo en `ispwatch_dev`**. Un artículo escrito únicamente en el seeder nunca llega a producción, que es el único sitio donde un ISP lo lee; escrito sólo en una migración, desaparece la próxima vez que alguien re-siembre en desarrollo. El contenido va en `database/seeders/content/*.php` (archivo compartido) + una migración idempotente **que no sobrescriba**: si alguien editó el texto desde el panel, su versión manda |
| 43 | **`customer_profile.service_id` NO es un servicio: es el PLAN** | FK a `service_plan.id`, pese al nombre (`Plan::find($customer->service_id)` en `CustomerProvisioningService`). Cualquiera que lo mapee a un "id de servicio" —sobre todo integrando con un sistema externo que sí distingue cliente de servicio— correlaciona clientes contra planes y **no ve ningún error**. El id de servicio de verdad es `user_services.id`. La API pública ya lo expone renombrado como `plan.id` justamente para no propagar la trampa |
| 60 | **`customer_profile` NO tiene columna `id` — y SQLite esconde que la pidas** | Su clave primaria es `user_id` (`unsignedBigInteger('user_id')->primary()`). Un `CustomerProfile::…->latest('id')` revienta en PostgreSQL con *column "id" does not exist*, pero en SQLite **pasa**: un identificador entrecomillado que no resuelve a ninguna columna se trata como literal de texto, así que `order by "id"` ordena por la cadena `'id'` — no ordena nada. Comprobado: `order by "columna_inventada"` también pasa. Es decir que el fallo no es sólo de portabilidad: en SQLite el `latest()` era un no-op silencioso y `first()` devolvía una fila arbitraria. Localiza el perfil por `user_id`, nunca por orden, y en un *eager load* con columnas pide `customerProfile:user_id,...` (sin `id`): ese error llegó a `TicketLinkController` y al panel de failover de facturación (§ 157). Lo cazó el job de PostgreSQL del CI (§ 73)  |
| 44 | **Hay DOS punteros al plan y nada garantiza que coincidan** | `user_services.service_plan_id` es el que usa **facturación** (`BillingService` resuelve por ahí qué cobrar); `customer_profile.service_id` es el que usa **aprovisionamiento**. `UserService::syncForCustomer()` los mantiene alineados cuando el cambio pasa por el alta/edición, pero no hay restricción en base que lo imponga: un camino que escriba solo uno los desincroniza en silencio, y el cliente termina facturado por un plan y configurado con otro. Al exponer "el plan" hacia afuera, decidir explícitamente cuál — la API pública usa el de facturación en `/services` |
| 45 | **Una escritura masiva por query builder no dispara observers** | `Modelo::insert([...])` y `Modelo::where(...)->update([...])` no pasan por Eloquent, así que ni `MoneyAuditObserver` ni `PartnerEventObserver` se enteran. Este manual decía que la carga masiva de clientes estaba cubierta: **no lo estaba** desde que pasó a `insert()` en bloque (fix del 504), y sus altas no aparecían en el feed partner hasta KAN-111. Hoy emiten a mano con `PartnerEvent::recordMany()` la carga masiva de clientes y el cambio de RADIUS de un router. Si agregas un camino masivo que mueva estado comercial, router, IP o PPPoE, emite el evento tú: el integrador externo quedaría desincronizado **sin ninguna señal** |
| 65 | **Cambiar `router_id` deja trabajo en el router VIEJO** | El aprovisionamiento sólo mira el router nuevo. `CustomerRouterMoveObserver` encola `PurgeCustomerFromPreviousRouterJob` con la identidad **original** (la que el cliente tenía allí, aunque la misma edición cambie IP o PPPoE) y sólo si el router viejo lo gestiona ISPWatch. Si escribes un camino que mude clientes por query builder (`where()->update()`), el observer no se entera y el residuo vuelve: despacha el job a mano. El job omite cualquier dato que hoy use otro cliente del router viejo, porque el barrido borra por esas claves (KAN-119) |
| 66 | **Toda mensualidad automática se escribe dentro de `withMonthlyInvoiceLock()`; el «¿ya existe?» de afuera no protege nada** | Comprobar `monthlyInvoiceExists()` y después crear es una carrera: la corrida horaria, `billing:retry-failed`, el alta, `billing:generate-tenant` y la reparación pueden llegar al mismo cliente a la vez. La protección real es `BillingService::withMonthlyInvoiceLock()`: transacción, bloqueo de `customer_profile` y segunda comprobación, que lanza `MonthlyInvoiceAlreadyExists`. `createMonthlyInvoiceFor()` ya la usa. Un camino nuevo que emita mensualidades tiene que escribir dentro de ella y tratar esa excepción como «ya estaba hecha», no como fallo. La factura MANUAL no pasa por ahí (P-86): no afirmes unicidad global. **Los avisos van con `DB::afterCommit`, nunca dentro de la transacción**: un correo caído desharía la factura, y un lote deshecho avisaría de facturas que no existen (bitácora § 88). Y una prueba de «se factura aunque X» tiene que **ejecutar la corrida**: la que cubría «No enviar notificaciones» creaba la factura a mano y no probaba nada |
| 67 | **Un controlador no importa la capa de red de MikroTik** | `tests/Unit/Architecture/MikroTikBoundaryTest.php` falla si un controlador usa `App\Services\MikroTik\*` o `MikroTikSshService` fuera de su `BASELINE`, la deuda de 2026-10-05: `RouterController`, `PlanController` y `CustomerProfileController`. Pasa por un servicio de dominio. Si migras uno de esos tres, borra su entrada, porque el test exige que la lista solo encoja (KAN-16) |
| 68 | **Los datos de acceso al router dependen del modo en que QUEDA, no del que traía** | En `StoreRouterRequest`/`UpdateRouterRequest`, `ip`, `user_rb`, `password_rb` y `firmware_version` son opcionales (y vaciables) sólo si el router queda en RADIUS (KAN-102). En la edición, si el request no menciona ningún flag de modo, manda el `radius` guardado; si lo saca de RADIUS, se exigen los que estén vacíos en la base (`UpdateRouterRequest::equipmentRule()`). Si agregas un modo sin equipo detrás, pásalo por esa misma regla, o volverá a obligar a inventar datos de relleno |
| 69 | **Un campo de la hoja que repite un dato del inventario** | Marca, modelo, MAC y serial del módem, cable y «otros insumos» se digitaban en la hoja además de registrarse en `installation_equipment`, y podían contradecirse. Se retiraron (§ 114): están en `CustomerInstallationController::LEGACY_SHEET_FIELDS`, el servidor los ignora si llegan y conserva lo guardado. **No vuelvas a añadir a la hoja un campo que describa un equipo o un material**: si hace falta un dato del equipo, léelo de la línea del inventario (como `CustomerInstallation::installedDeviceMac()`). La MAC va aparte de `InstallationEquipment::label()` porque ese texto es también la descripción del cobro |
| 64 | **En `partner_events`, el cursor es `seq`, nunca `id`** | El `id` se toma al insertar, dentro de la transacción del cambio, y las transacciones confirman en cualquier orden: un cursor o una revisión calculados sobre `id` pueden saltarse para siempre un evento que confirmó tarde. Todo lo que se publica hacia afuera (`event_id`, `revision`, `next_since`) es `seq`, que asigna `PartnerEventSequencer` después del commit y en serie. Un evento con `seq` nulo **todavía no existe** para el feed. Si escribes un lector nuevo, filtra con `->published()` y ordena por `seq`, y llama antes a `publishPendingEvents()`. Ver `ARQUITECTURA.md` § 14.8 |
| 70 | **En la corrida mensual, cada cliente y cada router va dentro de su propio `try`** | `generateMonthlyInvoices()` recorre los routers de **todos** los tenants en un solo proceso. Hasta § 140 sólo la creación de la factura estaba protegida: una excepción en la ruta de adicionales, en la primera factura, en el tope o en la configuración del router salía del método, cortaba la corrida para todos los routers que venían después y el comando la imprimía en una consola que el scheduler descarta — sin log ni fila de reintento. Si agregas un paso a la corrida, va **dentro** del `try` del cliente (o del router) y un fallo se registra con `recordRunFailure()` + `markActionLogFailedSafely()`. No conviertas un fallo en `continue` silencioso: el comando sale con 1 gracias a `lastRunFailures()`. Los errores fatales de PHP (memoria, proceso matado) no se pueden atrapar: para eso están las líneas «Router N — start / done» del log |
| 40 | **El orden del método de control vive en TRES sitios y tienen que coincidir** | `CustomerProvisioningService::resolveControlMode()` decide el modo **al leer**; el trait `NormalizesRouterControlMode` decide cuál sobrevive **al escribir**; y `CONTROL_MODES` en `RouterAdd.vue`/`RouterEdit.vue` decide cuál queda encendido **en el formulario**. Si los órdenes divergen, la base guarda un modo y el aprovisionamiento ejecuta otro — sin ningún error, sólo un router que "no carga los clientes". **Y un cuarto sitio, el formulario del cliente:** `resources/js/utils/routerControlMode.js` dice qué tipo de plan admite cada modo y si pide credenciales PPPoE (lo usan `CustomerAdd.vue` y `CustomerEdit.vue`). Hasta el § 148 cada pantalla tenía su copia y ninguna conocía `radius`: en un router RADIUS no había planes y no se podía guardar al cliente. Al agregar un modo hay que tocar los cinco archivos |
| 41 | **En los endpoints RADIUS `BelongsToTenant` NO rellena `tenant_id`** | El trait lo deriva de `auth()->user()`, y las rutas RADIUS son máquina-a-máquina: no hay usuario autenticado, así que ni el hook de `creating` asigna ni el scope global filtra. Toda escritura del pipeline de accounting/authorize debe fijar `tenant_id` **explícitamente desde el router registrado** — nunca desde un campo del request, que es exactamente el vector de fuga cross-tenant. Si se olvida, la fila nace con `tenant_id` null y desaparece del panel |
| 42 | **`apt install freeradius` NO instala `rlm_rest`** | Va en el paquete aparte `freeradius-rest`, y además hay que enlazarlo a `mods-enabled/`. El servidor arranca bien y sólo falla al cargar el sitio, con un mensaje sobre un módulo desconocido que **no menciona la palabra "paquete"**. Diagnostica siempre con `freeradius -X`. Ojo: el directorio de config se llama `3.0` aunque corras 3.2.x — no es señal de versión vieja. Ver `RADIUS_FREERADIUS.md` |
| 39 | **SQLite pierde el CHECK de un `enum` si la tabla pasó por un `->change()`** | Laravel implementa `change()` en SQLite **reconstruyendo la tabla**, y el CHECK inline del enum no sobrevive a la reconstrucción (en PostgreSQL sí, porque ahí sólo se emite un `ALTER COLUMN`). Efecto: **un valor de enum inventado pasa en local y sólo revienta en el CI real**. Pasó con `customer_installations.status`, cuyo vocabulario es español (`pendiente`/`completada`/`cancelada`) y un test insertaba `'pending'` — 5 fallos en el job de PostgreSQL, verde en sqlite. Al escribir una prueba, toma el valor del enum de la migración, no de memoria |
| 43 | **En `CustomerMap.vue`, filtrar NO es filtrar: es reconstruir el mapa entero** | Un `watch` sobre el `computed` `filteredCustomers` dispara `applyLayers()`, que **destruye y recrea todos** los marcadores, círculos de cobertura y polilíneas, y termina en `map.fitBounds()`. Añadir ahí un criterio que cambie por tecla (lo natural al implementar un buscador) reconstruye el mapa y **reencuadra la cámara en cada carácter**. Además los `bounds` unen los círculos y nodos, que **no** están filtrados: aunque el filtro deje un solo cliente, el encuadre abarca todas las sectoriales, así que filtrar *no* acerca a nadie. El buscador de clientes se implementó por eso como **localizador** —vuela con `panTo`/`setZoom` sin tocar `filteredCustomers`— con dos banderas (`suppressNextFit`, `locateGuardUntil`) que impiden que un redibujado le robe la cámara. Ver `BITACORA_TECNICA.md` § 35 |
| 44 | **`/api/customers/map` es un contrato de búsqueda, no sólo de dibujo** | Varios campos del payload (`cedula`, `ip_user`, `precinto`, `address`, `city`, `email`) no se pintan en ningún sitio: existen porque el buscador del mapa filtra **en el navegador** sobre esa respuesta. Quitarlos del `select` no rompe nada visible — la búsqueda simplemente deja de encontrar por ese campo, en silencio y sólo en producción. Lo fija `tests/Feature/Customers/CustomerMapSearchDataTest.php` |
| 46 | **Un modelo con `tenant_id` y sin `BelongsToTenant` no da NINGUNA señal** | No lanza error, no rompe pruebas y en desarrollo —con un solo tenant— se comporta igual. Simplemente devuelve de más. Así llegó `Payment` a producción: `filteredPaymentsQuery()` arranca en `Payment::query()` sin filtro y alimenta el listado **y la exportación CSV** de recaudos, así que cualquier operador con `manage_billing` podía descargar los pagos de todos los ISP; por el mismo hueco, `Payment::findOrFail($id)` aceptaba ids ajenos en `updatePayment`/`deletePayment`. Al crear un modelo con `tenant_id`, ponle el trait. Si de verdad no debe llevarlo, declara el motivo en `TenantScopeCoverageTest::EXCEPCIONES_JUSTIFICADAS` — ese test recorre `app/Models` contra el esquema real y **rompe CI** si encuentra uno suelto. No lo silencies borrando la comprobación |
| 48 | **Para saber si un modelo usa un trait, NO busques su nombre en el archivo** | Un docblock que lo mencione da falso positivo. Pasó con `ApiClient`, `InvoiceType` y `PartnerEvent`: los tres explican `BelongsToTenant` en un comentario y ninguno lo usa, y una auditoría que contó ocurrencias de la cadena los dio por protegidos. Busca el `use` **dentro del cuerpo de la clase** (`grep -E "^\s+use [A-Za-z, ]*Trait"`) o pregúntaselo a PHP con `class_uses_recursive()`, que es lo que hace `TenantScopeCoverageTest` |
| 49 | **La vinculación implícita de modelo resuelve ANTES de tu filtro por tenant** | Con `storeKey(ApiClient $client)`, Laravel carga el registro de **cualquier** tenant antes de que corra ninguna comprobación tuya, así que un id ajeno responde 403 en vez de 404 — y esa diferencia confirma que el id existe, que es todo lo que hace falta para enumerar los recursos de otro ISP. Las rutas de `/api/my-api-keys` declaran `{client}` como entero y resuelven el modelo dentro del controlador filtrando por tenant. Es la trampa #15 vista desde el otro lado: allí `SubstituteBindings` corre antes que el middleware de permisos, aquí antes que el filtro por tenant |
| 47 | **Una ruta pública NO está libre del scope de tenant: `EnsureFrontendRequestsAreStateful` está activo** | Las rutas de firma remota (`/public/contract/{token}`) no tienen middleware de autenticación, pero si quien abre el enlace tiene una sesión del panel en el mismo navegador, `auth()->check()` es `true` y el global scope filtra por **ese** tenant. Un operador del ISP A abriendo el link del ISP B habría visto un 404 inexplicable — y, peor, `existingSignedContract()` habría devuelto `null` dejando **firmar dos veces** el mismo contrato, y `issueLink()` no habría revocado los enlaces viejos. En un flujo público el tenant se deriva del **recurso** (el link, el cliente), nunca de la sesión: `withoutGlobalScope('tenant')` + `where('tenant_id', $recurso->tenant_id)` explícito. Ver `PublicContractController::resolveLink()` y `ContractSigningService` |
| 50 | **El primer rol que crea un test se lleva el `id = 1` y con él el bypass de superadmin** | `CheckPermission` salta toda comprobación cuando `role_id == 1`. Con `RefreshDatabase` la tabla arranca vacía, así que el «usuario sin permiso» que fabrica el helper de un test **es** el superadmin: la prueba que debía verificar que el permiso cierra la puerta verifica que el bypass la abre. Y no hay señal — una prueba de permisos que pasa por el bypass **pasa**; sólo se delata la que espera un 403. Pasó en `TenantSelfServiceApiKeyTest`, donde las trece pruebas corrían con los permisos desactivados. Si un test toca permisos, reserva el id 1 en `setUp()` con un rol de plataforma que nadie use, para que los roles de tenant nazcan del 2 en adelante. Ver `BITACORA_TECNICA.md` § 39.2 |
| 53 | **`.input`/`.label` son `scoped`: no bajan a los componentes hijos** | `Settings.vue` define esas dos clases en su `<style scoped>`, así que sólo aplican a su propia plantilla. Un componente hijo (`ApiKeysSection.vue`, `TenantApiKeysSection.vue`) que escriba `class="input"` **no recibe nada**: el navegador pinta el control nativo — caja blanca, sin relleno y con la etiqueta en línea, ilegible sobre la tarjeta oscura. No falla el build, no hay warning y en modo claro casi no se nota, que es como llegó a producción. Cada sección que use esas clases debe declararlas en su propio `<style scoped>`. Ver `BITACORA_TECNICA.md` § 47 |
| 54 | **Un `<v-icon>` con un nombre no registrado no se ve, y no dice nada** | `oh-vue-icons` sólo dibuja los iconos pasados a `addIcons()` en `resources/js/app.js`; con cualquier otro nombre renderiza un hueco vacío, sin error de consola. Así quedaron sin icono las pestañas *Llaves API* y *Auditoría* (`md-vpnkey`, `md-history`) mientras sus vecinas sí lo tenían. Al usar un icono nuevo hay que **importarlo y registrarlo** en las dos listas de `app.js`; el nombre en kebab-case sale de `node_modules/oh-vue-icons/icons/<familia>/index.js` (`MdChevronleftRound` → `md-chevronleft-round`) |
| 55 | **`$request->ip()` detrás de Cloudflare devuelve el borde de Cloudflare, no el visitante** | `trustProxies(at: '*')` no basta: DigitalOcean App Platform no conserva la cadena `X-Forwarded-For` que Cloudflare arma, así que Symfony recorre una cadena de un solo eslabón —el propio borde de Cloudflare (rango `104.16.0.0/13` y similares)— y ahí se queda. Nunca se detectó porque toda la suite fija `allowed_ips = ['127.0.0.1']` sin pasar por ningún proxy, y hasta el 2026-08-21 nunca había llegado una petición externa real a la API partner. Usa `$request->realIp()` (`RequestMacrosServiceProvider`), que lee `CF-Connecting-IP` cuando está presente y es válida. **Antes de usarlo en un sitio nuevo, `grep '\->ip()'` en `app/`** — si aparece algo, probablemente también debería ser `realIp()` |
| 57 | **El comodín de la ruta debe llamarse IGUAL que el argumento del controlador** | `Route::get('/inventory/{inventory}', …)` con `show(InventoryDevice $inventoryDevice)` **no ata nada**: el binding empareja por nombre y, al no encontrar pareja, Laravel resuelve el type-hint por el contenedor y le pasa al controlador un modelo **vacío**. No lanza ningún error. Ver la trampa desarrollada más abajo |
| 56 | **Escribir un archivo con Python en Windows sin fijar el salto de linea mete CRLF a TODO el archivo, no solo a lo que tocaste** | El modo texto por defecto de Python traduce cada salto de linea que escribes al separador del sistema operativo (en Windows, CR+LF), sin importar si el resto del archivo ya estaba en LF. Rompio `VersionConsistencyTest`: la prueba ancla el fin de linea justo despues de la fecha del encabezado, y un CR colado ahi hace que ningun encabezado del CHANGELOG coincida. Se arregla leyendo con `newline=None` (normaliza cualquier entrada) y escribiendo con `newline` fijado al salto de linea de Unix. Comprueba con `cat -A`: una linea sana termina en `$`; una con CRLF cuela un `^M` antes del `$`. **Paso de verdad al escribir esta misma tabla** |
| 57 | **Una fila de dinero puede no tener titular** | Desde P-43, `invoices`/`payments`/`invoice_carryovers`/`customer_credits`/`customer_additional_services` tienen `customer_id` **nullable** con `ON DELETE SET NULL`: dar de baja a un cliente conserva su contabilidad. Todo lo que lea esas tablas debe tolerar el nulo. `(int) $fila->customer_id` da **0**, un cliente que no existe, y revienta contra la clave foránea; agrupar por `customer_id` mete el grupo `NULL` como clave `""`, que en un `whereIn` contra un bigint es un `22P02` en PostgreSQL |
| 58 | **`saveQuietly()` no congela `updated_at`** | Silencia los *eventos*, no las marcas de tiempo. Para tocar una fila sin moverla al principio de los listados por actividad reciente (ni meterla en el delta `updated_since` de la API partner), pon `$modelo->timestamps = false` antes de guardar |
| 59 | **El frontend está en `resources/js/pages`** | No en `resources/js/views` ni en `src/`, que no existen. Buscar ahí y concluir que «el frontend vive en otro repositorio» ya costó que una funcionalidad entera saliera sin su mitad visible |
| 71 | **Un CSV con texto escrito por personas se neutraliza contra fórmulas** | Excel ejecuta como fórmula una celda que empieza por `=`, `+`, `-`, `@`, tabulador o retorno, y el asunto de un ticket lo escribe cualquiera con acceso al alta. En una exportación, todo campo de **texto libre** va por `ExportsCsv::csvText()`, que antepone un apóstrofo. **No** lo apliques a importes ni a fechas: un `-5000,00` legítimo dejaría de ser número; por eso es un helper y no parte de `putCsvRow()`. Las fechas con hora van por `csvDateTime($valor, TicketMetrics::ZONA)`: la base guarda en UTC y un ticket de las 21:00 en Bogotá sale con el día siguiente si no se convierte. Los exports de Finanzas todavía no usan `csvText()` (MEJORAS P-135). Portado en KAN-129 desde 704cb65 |
| 72 | **`Carbon::setTestNow()` en el pasado invalida los catálogos de tickets** | `TicketCatalogs::vigentes()` filtra `valid_from <= now()`, y las filas del catálogo se siembran con la hora real al migrar. Un test que fija el reloj ANTES de esa hora ve todos los estados como no vigentes: `PATCH /support/{id}/status` responde 422 «The selected status is invalid» sin que el estado tenga nada de raro. Fija el reloj en el futuro (p. ej. el día 10 del mes siguiente, como `TicketReportsMainModelTest`) o inserta las fechas con `DB::table` sin pasar por la validación |
| 73 | **La regla `boolean` de Laravel rechaza `?x=true` en una URL** | Sólo acepta `true`, `false`, `1`, `0`, `'1'` y `'0'` con comparación estricta, y de una query string llega el **texto** `'true'`: 422. OpenAPI serializa un `type: boolean` en la query como `true`/`false`, así que la regla rechaza justo lo que el contrato documenta (le pasó a CNO con `/partner/routers?managed_by_external_aaa=true`, 1.7.2). Para un filtro booleano en la query usa `in:true,false,1,0` y lee el valor con `$request->boolean()`. Y pruébalo con `true`: el test original sólo usaba `=1` y por eso no lo vio |
| 74 | **Un estado que apunta a otro ticket se alcanza con su vínculo, y un masivo no tiene cliente** | `duplicado` exige `duplicate_of_id` y `asociado_incidente_masivo` exige `parent_ticket_id` en el mismo `PATCH .../status` (`TicketWorkflow::VINCULO_REQUERIDO`, § 154). Un destino nuevo así va en esa constante y su regla en `TicketIncidentService`; no escribas el vínculo con un `update()` suelto. Un `masivo` no tiene `user_id`: `$ticket->user->…` revienta con él, usa `?->`. Y cualquier cifra de resueltos o de tiempos tiene que pasar por `SupportReportController::conTiempoPropio()`, o un masivo con 40 asociados contará 41 veces |
| 75 | **Un CHECK de PostgreSQL que da `NULL` se cumple** | `(a IS NULL AND b IS NULL) OR (a >= 0 AND b = ANY (…))` deja pasar `a = 5, b = NULL`: la segunda mitad da `NULL`, no falso. Escribe las condiciones con `IS NULL`, `=` entre dos `IS NULL` e `IS NOT DISTINCT FROM`. SQLite no lo prueba: hace falta un caso que sólo corra en pgsql (§ 154) |
| 76 | **Dos URL de la misma ruta no vuelven a montar la página** | De `/support/5` a `/support/7` Vue reutiliza el componente: con `const id = route.params.id` cambia la dirección y se queda el contenido viejo. Pon `meta: { remountOnChange: true }` en la ruta (`DefaultLayout.vue` le da clave) o vigila el parámetro |
---


### Trampa: SQLite convierte una columna inexistente en una cadena literal

**Síntoma.** Un test pasa en el job de SQLite y falla en el de PostgreSQL con
`column "status" does not exist`.

**Causa.** SQLite arrastra el *double-quoted string misfeature*: cuando un identificador
entre comillas dobles **no resuelve a ninguna columna**, en vez de fallar lo reinterpreta
como un literal de cadena. Como el query builder de Laravel entrecomilla siempre los
nombres de columna, esto:

```php
DB::table('support_ticket')->whereNotNull('status')->count();
```

compila a `where "status" is not null`. Si `status` ya no existe, SQLite lo lee como
`where 'status' is not null` — **siempre cierto** — y devuelve un número plausible en vez
de reventar. PostgreSQL sí lanza el error.

Comprobado sobre una tabla `t(id, fk)` sin columna `status`:

```
hasColumn(status): false
whereNotNull('status')->whereNull('fk')->count()  →  1   (no lanza)
SQL: select * from "t" where "status" is not null
```

**Por qué importa aquí.** Es la clase de fallo que la suite rápida no puede cazar y que
sólo aparece en el motor real. Ya costó un CI en rojo en la R3 de la reestructuración de
tickets: un test consultaba las columnas enum recién eliminadas, SQLite lo dejaba pasar
en falso y PostgreSQL lo tumbaba.

**Cómo protegerse.** Cuando un test manipule un esquema que cambia entre migraciones
—restaurar columnas con un `down()`, por ejemplo— **comprueba que la restauración
funcionó antes de consultar**:

```php
$this->assertTrue(
    Schema::hasColumn('support_ticket', 'status'),
    'No se pudo restaurar `status`: en SQLite la consulta pasaría en falso.'
);
```

Un `assertTrue` con mensaje falla igual en los dos motores y dice qué pasó. Confiar en
que la consulta reviente sólo funciona en uno de los dos.

### El nombre del parámetro de ruta no es cosmético

**Síntoma.** Un cliente reporta que en Inventario no puede *editar* un equipo ("Error al
guardar: Request failed with status code 422"), que *ver* uno abre el formulario en blanco
y que *borrar* dice "eliminado correctamente" pero el equipo sigue en la lista.

**Causa.** Las rutas declaraban `/inventory/{inventory}` mientras el controlador recibía
`InventoryDevice $inventoryDevice`. El route-model binding **empareja por nombre** (exacto o
en `snake_case`): busca un parámetro de ruta llamado `inventoryDevice` o `inventory_device`,
y sólo hay uno llamado `inventory`. Al no encontrar pareja no ata nada — y el argumento sigue
teniendo un type-hint, así que Laravel cae en el resolutor de dependencias y **construye un
`InventoryDevice` vacío** con `app()->make()`. El controlador recibe un modelo sin `id`, sin
atributos y sin `exists`.

Lo grave es que nada falla de forma visible:

| Método | Lo que hacía en realidad |
|---|---|
| `show()` | Devolvía **200** con un objeto en blanco. El formulario de edición cargaba vacío |
| `update()` | El `unique` de `serial` recibía un id a ignorar **vacío**, así que el equipo chocaba **consigo mismo**: 422 "el serial ya está en uso" sobre un serial que sólo tenía él |
| `destroy()` | `delete()` sobre un modelo con `exists = false` **retorna sin hacer nada**. La respuesta era 200 "Equipo eliminado correctamente ✅" y la fila seguía ahí |

Ningún test lo cazaba porque no había ninguno que tocara `GET`/`PUT`/`DELETE` de un equipo
concreto: sólo se probaban `index` y `store`, que no usan binding.

**Por qué no lo delata un `php artisan route:list`.** El nombre del comodín no aparece en la
URL, así que la ruta se ve perfecta desde fuera y responde 200. El desajuste sólo se nota
comparando la ruta con la firma del método.

**Cómo protegerse.**

1. Con `apiResource` el problema no existe: Laravel nombra el parámetro a partir del recurso
   (`inventory-stock` → `{inventory_stock}`) y coincide con `$inventoryStock`. Las rutas
   escritas a mano son las que hay que revisar.
2. Al declarar una ruta con vinculación implícita, el comodín y el argumento del controlador
   se escriben igual. Aquí se igualaron por el lado del controlador —`{inventory}` ↔
   `InventoryDevice $inventory`— para que el comodín siga llamándose como el recurso, que es lo
   que hace `apiResource`; la dirección contraria vale lo mismo mientras sea **una sola**.
3. Todo modelo que llegue por binding merece **una prueba que compruebe el efecto**, no sólo
   el código de estado: `assertJsonPath('id', $device->id)` en el `show` y
   `assertDatabaseMissing` tras el `delete`. Un `assertOk()` a secas pasaba con el bug puesto.

Ver `tests/Feature/Inventory/InventoryDeviceCrudTest.php`.

### Los 403 de permisos se avisan en grande (`PermissionDeniedAlert`)

Antes cada pantalla trataba un 403 a su manera —un toast genérico («Error al cargar…») o nada— y
el usuario no sabía que le faltaba un permiso (así costó diagnosticar el de Editar ticket como
técnico, § 125 de la bitácora). Ahora hay **un solo punto**:

| Pieza | Archivo | Qué hace |
|---|---|---|
| Detección + estado | `composables/usePermissionDenied.js` | `isPermissionDeniedError` (403 con `required_permission`, o mensaje «Forbidden…»/«Unauthorized…»/«…permiso…») y la lista de avisos, deduplicada por petición+permiso, máx. 5 |
| Interceptor | `services/api.js` | Anota todo 403 de permisos; **la promesa se rechaza igual**, el cartel avisa y no reemplaza el manejo de la pantalla |
| Cartel | `components/PermissionDeniedAlert.vue` | Diálogo centrado, rojo, con el permiso que falta (su nombre de la pantalla de Roles + la clave), la acción bloqueada y **el rol con que se evaluó** («Tu rol actual es «Técnico»…»). Se monta **una sola vez** en `App.vue`; no montes otro ni pintes un aviso propio para un 403 de permisos |

**Llamadas opcionales.** Si una petición es accesoria y su pantalla de verdad funciona sin ella,
márcala con `silentForbidden: true` en la config de axios —`api.x.getAll({}, { silentForbidden: true })`—
o el usuario verá el cartel en cada pantalla. **No** lo uses para esconder un permiso que la
pantalla sí necesita: ahí el cartel es justo lo que se quiere.

> **El ejemplo que había aquí era el error.** Este párrafo ponía como caso típico la lista de
> personal de soporte (`api.staff.getAll` con el 403 silenciado). No era accesoria: en una
> intervención el técnico es **obligatorio**, así que el técnico sin `view_staff` veía el
> desplegable vacío y no podía registrar la visita, sin ningún aviso (§ 129 de la bitácora). Si una
> pantalla necesita un dato que vive tras un permiso de administración, la salida es un endpoint
> propio del módulo con sólo lo necesario, no silenciar el 403.

> **El menú lateral era el peor caso (2026-11-26).** `Sidebar.vue` pide `GET /tenants/{id}` (que
> exige `manage_tenant`) sólo para la zona horaria del reloj. Desde el cartel (2026-11-13), todo
> rol sin ese permiso —técnicos, Staff, Contabilidad— veía «No tienes permiso» **en cada
> pantalla**. Ahora no lo pide si el usuario no tiene `manage_tenant` (y va con
> `silentForbidden`); el reloj usa la zona por defecto, como ya hacía antes cuando el 403 se
> tragaba en silencio (P-127). Una petición del **layout** (menú, cabecera) se monta en todas las
> pantallas: antes de añadir una, comprueba qué permiso exige y quién no lo tiene.

**Personal en los desplegables de soporte → `api.support.getStaffOptions()`** (`GET
/support/staff-options`, `ticket_view`). Nunca `api.staff.getAll()`. Trae personal activo sin
abonados y la bandera `can_intervene`; **«técnico» es `can_intervene`**, no el nombre del rol (un
rol «Técnico de campo» no casa con `'técnico'`). Para inventario y gastos sigue
`catalogsApi.getUsers({ staff: 1 })`.

**El técnico de una INSTALACIÓN usa la misma regla (2026-11-26).** `GET /installations/technicians`
y la validación de `technician_id` (`CustomerInstallationController::puedeIrDeTecnico()`) aceptan
al superadministrador, a quien tenga `ticket_intervene` (los administradores) **y** a los roles de
código `technician` aunque no lo tengan —los roles por defecto de una empresa nueva no lo traen y
nadie puede desaparecer de la lista por el cambio—. Antes sólo el código `technician`, así que un
administrador que también instala no salía. Si cambias quién es «técnico», cambia los dos sitios
(`SupportStaffOptionsController` y ese método).

**Qué NO es un 403 de permisos** y por tanto no dispara el cartel: reglas de negocio con 403
(«los tickets no se pueden eliminar», «no se puede eliminar un rol en uso»). Si añades un 403 de
permisos con un texto nuevo que no encaje en la detección, incluye `required_permission` en la
respuesta y se reconocerá solo.

**Rol y nombres de permiso (2026-11-13).** `CheckPermission` responde también `permission_labels`
(sale de `Permissions::getAllPermissions()`) y `role: { id, name }`. El composable los guarda como
`labels` y `roleName`, ambos opcionales: un 403 sin esos campos se sigue mostrando como antes.

## 12. Solución de problemas

| Problema | Diagnóstico | Solución |
|---|---|---|
| **No se generan facturas** | `php artisan billing:verify-monthly` | Si reporta `no_show`, el planificador no corre. Ver §7 |
| **Un router concreto no factura** | Revisa `billing_router_id` y `create_invoice` | Asigna configuración de facturación al router |
| **El cliente nuevo tiene factura de instalación pero no la del servicio** | ¿El router tiene `create_invoice`? Sin día de facturación la corrida mensual **salta el router entero** y `billing:verify-monthly` ni lo audita | Configura el día en el router y emite la que falta con `billing:first-invoice {id}`. Desde 2026-08 el alta la emite sola (`issueFirstInvoiceOnSignup`), pero el mes SIGUIENTE sigue dependiendo del día del router |
| **Un cliente no recibe factura** | ¿`user_services.status = 'active'`? ¿`exclude_from_billing`? ¿plan de cortesía? ¿lápida `suppressed` en `billing_action_logs`? | Según el caso |
| **Un cliente recibe la factura pero no el aviso por correo/WhatsApp** | ¿`customer_profile.notify_invoice = false`? | Es intencional: la factura y la mora/corte siguen igual, sólo el aviso está silenciado. Ver `notifyInvoiceCreated()` en `BillingService` y `sendDueReminders()` en `PaymentReminderService` |
| **"El cliente abonó y no se le cortó"** | Por diseño: un abono parcial cierra la factura (`paid`, `carried_out > 0`) y saca al cliente de la mora | El faltante se cobra en la próxima factura. Ver `invoice_carryovers` (`status = pending`) |
| **Una factura salió más cara de lo esperado** | ¿Tiene un ítem `carryover`? `invoices.carried_in > 0` | Es el arrastre de un abono parcial anterior; `invoice_carryovers.from_invoice_id` dice de cuál |
| **El arrastre no volvió al anular el pago** | Ya estaba `applied`: otra factura lo cobró | Correcto: devolverlo lo cobraría dos veces. Si hay que deshacerlo, borrar la factura que lo cobró lo devuelve a `pending` |
| **`SQLSTATE 22P02`** | Comparación de booleano con cadena | Corrige la consulta a `where('status', true)` |
| **Falso `403 No role assigned`** | Desajuste de `tenant_id` entre usuario y rol | Carga el rol con `withoutGlobalScope('tenant')` |
| **Pestaña ausente para un admin** | Permiso nuevo sin backfill | Migración de backfill, o marcar en `/roles` y re-loguear |
| **`<connection failed> <ip>:22`** | IP obsoleta o puerto SSH distinto | `RouterEndpointResolver` + `router.puerto_ssh`. El CORE necesita `forwarding-enabled=both`. Comprueba que el puerto llegue **hasta el `ssh-exec`**: si un método intermedio no lo recibe en su firma, el `port=` se pierde y todo cae al 22 |
| **Aprovisionamiento con éxito pero sin efecto** | `ssh-exec` con `exit-code ≠ 0` | Revisar centinelas `ISP_BEGIN`/`ISP_FAIL`/`ISP_END` en el log |
| **`<connection failed> 172.18.x.x:22` con la VPN «activa»** | El router está marcado como WireGuard en la base y ISPWatch marca a su overlay `172.18.<tenant>.x`. En el CORE el WireGuard es de otro aplicativo (Olterra); el de ISPWatch es L2TP (§ 150) | Desde la 1.7.3 no pasa mientras `MIKROTIK_WIREGUARD_TRANSPORT` esté apagado (por defecto). En versiones anteriores: `UPDATE router SET vpn_transport='l2tp', wg_address=NULL WHERE id=<id>` y *Verificar VPN* para que la IP vuelva a la del L2TP |
| **`No se pudo abrir SSH… La conexión falló sin llegar a abrirse`** | RouterOS solo dice `<connection failed> <ip>:<puerto> (N)`; el número no tiene significado documentado y **no** prueba un reset | En orden: ¿esa IP es la de este router? (`/ppp active print` en el CORE); el puerto SSH (`/ip service print`); el `available from` del servicio. Desde § 151 el mensaje no afirma la causa |
| **Quedaron objetos `ISPWatch-WG` en el CORE** | ISPWatch creó la interfaz, una dirección por tenant y un peer por router cuando usaba WireGuard (hasta el § 150) | `php artisan vpn:wireguard-residue` (solo lista). Con `--apply` retira lo de ISPWatch sin uso; lo que no lleva su marca o saludó hace menos de `--stale` minutos se queda |
| **La VPN figura activa y aun así todo lo que el CORE inicia al router se cuelga** | **Túnel duplicado**: dos secrets **L2TP** discando desde la misma IP pública (`caller-id`). Una sesión de otro tipo (SSTP, OVPN) desde la misma pública no cuenta: el detector la descarta por `service` (§ 150). Se reciclan entre sí y el router queda con dos direcciones de overlay | `php artisan vpn:verify-tunnels` → estado `DUPLICADO`. Deja UN solo túnel por pública: quita el `l2tp-client` al equipo que sobre y borra su secret del CORE |
| **La VPN figura activa y el router no responde a NADA (ni ping, ni API, ni SSH)** | El equipo **no se quedó con la dirección** del overlay: la contesta otro. `php artisan router:probe-overlay <id>` → estado `NO ES ÉL` (o `/ping <ip> count=2 ttl=1` en el CORE: si responde un tercero con `TTL exceeded`, es esto) | Se arregla **en el router cliente**, no en ISPWatch: `/interface l2tp-client print detail` (¿running?), `/ip address print` (¿está la `<ip>/32` dinámica sobre esa interfaz?). Un `disable`+`enable` de la interfaz la vuelve a negociar. Verifica también que no haya un segundo equipo discando con las mismas credenciales |
| **"Respuesta del router: `ISP_BEGIN`"** al leer la WAN | No es una respuesta del router: es media respuesta del CORE. El `ssh-exec` seguía esperando al cliente cuando venció el tiempo de espera, y `phpseclib` devuelve lo poco que llegó sin lanzar excepción | Ya se reporta como *timeout* explícito. Diagnostica con `php artisan router:diagnose-wan <id>`; si el enlace es lento pero sano, sube `MIKROTIK_CORE_SSH_EXEC_TIMEOUT` (segundos, por defecto 25) |
| **"Credenciales incorrectas en el router cliente: `no_done`"** | Tampoco es la contraseña: el router no respondió **nada** al login API. El socket abrió pero al otro lado no había una API MikroTik escuchando | Verifica en el cliente `/ip service print` (servicio `api` habilitado y su *available from*). Hoy este caso se reporta como tiempo de espera agotado, no como credenciales |
| **La modal de WAN falla y no deja escribir la interfaz** | Resuelto: el bloque de error ya no oculta la entrada manual | Escribe el nombre a mano, o pulsa *Reintentar lectura* |
| **Cliente cortado sigue navegando** | Faltan reglas en el router o falta flush de conntrack | *Aplicar reglas de bloqueo* + `billing:reconcile-suspensions` |
| **`ERR_TOO_MANY_REDIRECTS` en todo el sitio** | La base de datos no responde. Comprueba `curl -s .../health`. Antes del 2026-08-20 el manejador de `QueryException` hacía `redirect()->back()`, que sin sesión cae a la raíz y se redirige a sí mismo | Ya no ocurre: un fallo de infraestructura devuelve **503** con vista estática. Si vuelve a verse, es que algún otro punto redirige sin sesión disponible. **Borrar cookies no es un paso de diagnóstico:** el bucle lo genera el servidor |
| **Todo devuelve `422` con «Ocurrió un error al procesar tu solicitud»** | Es el manejador de `QueryException`, no una validación. Casi siempre la base no responde | `php artisan migrate:status` desde la consola del contenedor da el error crudo. Desde 1.1.0 los fallos de conexión son 503 y sólo los errores de datos siguen siendo 422 |
| **`/up` responde 200 y aun así nada funciona** | Es el chequeo por defecto de Laravel: no toca ninguna dependencia. Por diseño | Usa `/health`, que sí las verifica. Ver `ARQUITECTURA.md` § 16.2 |
| **`/health` devuelve el HTML del panel** | El catch-all del SPA está atendiendo la ruta: las de `routes/health.php` se registran después | El `where` del catch-all en `routes/web.php` debe excluir `health/` |
| **`checks.scheduler.status = fail`** | El componente `scheduler` no está desplegado, o murió. Nada del ciclo automático está corriendo | Desplegarlo (está en `.do/deploy.template.yaml`). Verifica con `php artisan system:heartbeat` seguido de una consulta a `/health` |
| **Toda la suite Feature falla** | SQL exclusivo de PostgreSQL en una migración | Protégelo por driver |
| **Error CORS/CSRF con Vite** | Host de Vite ausente | Añádelo a `SANCTUM_STATEFUL_DOMAINS` y `CORS_ALLOWED_ORIGINS` |
| **`504` al importar** | Consultas por fila | Precargar modelos en bloque |
| **Documentos no se ven** | Bucket privado | La URL firmada dura 30 minutos; recarga la vista |
| **PDF sin datos de empresa** | `tenant` incompleto | Completar identidad fiscal en Configuración |

### Logs útiles

```bash
php artisan pail                            # log en vivo
tail -f storage/logs/laravel.log

# Filtrar por módulo
grep "Billing:"   storage/logs/laravel.log
grep "Auto-cut:"  storage/logs/laravel.log
```

Los servicios registran con prefijos consistentes (`Billing:`, `Auto-cut:`) y los comandos
MikroTik incluyen `variant`, `envelope_state` y `exit_code` para diagnóstico exacto.

---

## Auditar un cambio nuevo

Todo lo que mueve plata debe quedar registrado. Hay dos mecanismos y **no son intercambiables**.

### Un campo nuevo que mueve plata

Agrégalo a la lista blanca de `MoneyAuditObserver::WATCHED`, con su etiqueta en español:

```php
Plan::class => [
    'cost_product' => 'precio',
    'mi_campo'     => 'etiqueta legible',
],
```

Eso basta: el observer atrapa el cambio venga de donde venga —panel, API, carga masiva o
consola—. **No instrumentes el controlador.** Es la lección del episodio del precio mal cargado:
un cambio equivalente entró por `CustomersUpdateImport`, que no pasa por ningún controlador de
planes, y por eso quedó sin registro.

Si el valor no se lee bien en crudo (un `service_id` no le dice nada a nadie), agrégale
traducción en `MoneyAuditObserver::readable()`.

**Un modelo nuevo** se registra además en `AppServiceProvider::registerMoneyAudit()`.

**Cuidado con el volumen.** La lista blanca es corta a propósito. `Invoice::balance_due` queda
fuera porque cambia en cada pago y ya deja asiento en `payment_allocations`; `credit_balance`
queda fuera porque lo cubre el libro con más detalle. Auditarlo todo hace la bitácora ilegible.

### Tocar el saldo a favor

**Nunca escribas `customer_profile.credit_balance` directamente.** Es una caché; la verdad son los
movimientos de `customer_credits`, y escribir el escalar a pelo rompe el invariante
`SUM(amount) == credit_balance`.

Usa `CustomerCredit::earn()`, `applyToInvoice()`, `adjust()` o `reverseForPayment()` según el caso.
Todos sincronizan la caché por su cuenta. Si después necesitas el saldo actualizado en un modelo
que ya tenías cargado, llama `$profile->refresh()`: el libro trabaja sobre su propia instancia y la
tuya queda vieja.

Cuando escribas un test que toque saldo, afirma el invariante. Es una línea y es lo que detecta el
tipo de error que hace desaparecer dinero:

```php
$this->assertEqualsWithDelta(
    (float) CustomerProfile::where('user_id', $id)->value('credit_balance'),
    CustomerCredit::ledgerBalanceFor($id),
    0.01
);
```

### Marcar el origen de un proceso

Un proceso que escribe en nombre de otro —una importación, un comando— debe marcar sus escrituras
para que la bitácora las distinga:

```php
AuditContext::as(AuditContext::SOURCE_IMPORT, fn () => Excel::import($import, $file));
```

Sin eso, una carga masiva lanzada desde el panel queda registrada como `web` y se vuelve
indistinguible de un cambio hecho a mano — que es exactamente la ambigüedad que costó la auditoría
manual del episodio 56.000 → 60.000.

### Dos reglas que la bitácora aprendió a golpes

**La bitácora nunca tumba la operación que audita.** `MoneyAuditObserver::write()` traga cualquier
excepción y la manda a `Log::error`. Perder la trazabilidad de un pago es malo; perder el pago es
peor. En PostgreSQL además no es solo el registro: una excepción dentro de la transacción la deja
abortada y **todo lo que venga detrás revienta en cadena** con «current transaction is aborted».
SQLite no tiene ese estado, así que un observer frágil pasa los tests en local y tumba producción.

**No todo lo que se autentica es un `User`.** La API pública autentica un `ApiClient`, cuyo id vive
en otra tabla. `audit_logs.user_id` y `customer_credits.created_by` tienen clave foránea contra
`users`, así que `AuditContext::actorId()` comprueba el tipo antes de estampar nada. **SQLite no
aplica claves foráneas por defecto**: este fallo es invisible en la suite rápida y solo aparece en
el job de PostgreSQL. Si tocas algo que guarde un id de actor, pásalo por ahí.
