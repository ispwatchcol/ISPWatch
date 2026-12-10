# BITÁCORA TÉCNICA — ISPWatch

> Inventario estructural del repositorio, responsabilidad de cada directorio y archivo
> relevante, módulos de negocio y trazabilidad entre componentes.
> Documento pensado para mantenimiento a largo plazo: **si cambias código, actualiza aquí.**

**Última actualización:** 2026-12-10 · Rama: `chore/kan-129-r3-tooling`

Últimos bloques de trabajo, unificados en esta rama:

- **Contexto para agentes de IA (2026-11-03, § 119):** `CLAUDE.md` pasa de dos reglas a un mapa
  del proyecto con las reglas que no se ven en el código, un índice de `/docs` y el protocolo de
  Jira. Se instala Laravel Boost (guías de Laravel 12 y servidor MCP) recortado en
  `config/boost.php`: sin `database-query` ni `tinker`, porque el `.env` local ve producción, y
  sin la guía de Pint, porque el código no está formateado con Pint.

- **La hoja de instalación ya no tiene campos de equipo a mano (2026-10-11, § 114):** marca,
  modelo y MAC del módem, serial ONU, antena y «otros insumos» repetían lo que ya registra la
  línea del inventario —y podían contradecirla—. Se retiran de la pantalla y el servidor los
  ignora; señal y observaciones pasan a *Conexión / Red*. La MAC del alta y la del acta salen
  ahora del equipo instalado.

- **El «Acuerdo de pago» de la instalación no hacía nada, y el asunto del ticket no servía
  para filtrar (2026-10-11, § 113):** la casilla se guardaba y la factura de instalación nacía
  vencida por todo el saldo, así que al cliente que pactó cuotas se le cortaba al día
  siguiente. Ahora lo financiado sale de la factura por `carried_out` y se cobra en cuotas
  —dentro de la mensualidad o en facturas aparte, a elección del asesor— reutilizando el
  arrastre. El asunto pasa a elegirse de un catálogo propio de cada ISP (`ticket_subjects`),
  con filtro en el listado y corrección del asunto y el diagnóstico en el modal de cierre.

- **La facturación de octubre salió un día tarde y ningún detector lo vio (2026-10-02, § 89):**
  la corrida del día 1 murió a los dos minutos con el candado de `withoutOverlapping` tomado. Ese
  candado dura 24 h por defecto y vive en la base, así que cada tick siguiente se saltó en
  silencio. Ahora cada candado vence antes del siguiente tick de su tarea. De paso apareció otro
  fallo: `verify-monthly` y `verify-cuts` medían la hora sobre el día de hoy y no podían alertar
  de ningún router de producción. Cierra el § 88.

- **En un ticket no se podían asignar equipos, y el retiro no existía en ninguna parte
  (2026-09-24, § 78):** el inventario sólo sabía salir por una orden de instalación, y un equipo
  que llegaba a `installed` sólo salía de ahí **borrando** la línea de la hoja — que es destruir
  el registro de una visita que sí ocurrió. Nueva tabla `ticket_equipment` con `direction`,
  permiso propio `ticket_equipment`, y **nada se borra**: deshacer una línea escribe una
  **reversa auditada** con actor, motivo y fecha, y las dos líneas siguen a la vista.
- **Una visita que se puede borrar no es evidencia (2026-09-23, § 77):** PR F1 del módulo de
  tickets, las intervenciones técnicas del § 14 de la Solicitud Maestra. Lo que decide el diseño
  no es qué campos lleva la tabla sino **qué no se puede hacer con ella**: sin `deleted_at`, sin
  ruta de borrado, y una intervención finalizada no se edita — se **reabre con motivo** y la
  corrección queda en el historial. La evidencia ya subida se **enlaza** sin duplicar archivos,
  y una FK compuesta impide colgar de una intervención la evidencia de otro ticket.
- **Un desfase de tres millones, y ninguna forma de saber de quién era la culpa (2026-09-22, § 76):**
  un cliente reportó un descuadre contra su Excel y no teníamos con qué responder si el error era
  nuestro o suyo. Nuevo `billing:audit-books` (catorce invariantes contables, lector puro) y
  `billing:statement` (el mes bajo todos los criterios defendibles, con el precio de cada
  diferencia). Por el camino: el verificador de dinero huérfano estaba mal planteado y denunciaba
  a quien gastara su saldo a favor, y el excedente cobrado en una instalación se perdía de los libros.
- **El manual no mencionaba un método de control que el formulario sí ofrecía
  (2026-09-22, § 75):** la opción **RADIUS (AAA)** llevaba mes y medio en la ficha del router
  y el Centro de Ayuda seguía listando cinco métodos. Artículo nuevo sembrado por migración
  —no por seeder, que en producción no corre—, corrección del artículo que describía el diseño
  archivado del § 33, y cuatro deudas anotadas: el código ya se comportaba bien, lo que
  faltaba era contarlo.
- **El mismo 504, en las otras cinco puertas (2026-09-23, § 74):** el § 72 blindó el camino del
  pago con un preflight, pero a empujar algo al router se entra por **seis** puertas y las otras
  cinco seguían marcando a ciegas contra un equipo sin credenciales — donde la sesión SSH no
  falla, **espera**. La comprobación vive ahora en `RouterProvisioningService::suspendCustomer()`
  y `unsuspendCustomer()`, por donde pasan las seis. `Router::manageabilityIssue()` es la **única**
  definición de qué necesita un equipo para ser operable, y `ReconnectionPreflight` delega ahí.
- **«No enviar notificaciones de factura» no sobrevivía a un envío masivo (2026-09-23, § 73):**
  la preferencia se guardaba y se respetaba bien en los dos caminos automáticos, pero el
  recordatorio **masivo** la ignoraba — heredaba por delegación la excepción del envío
  individual, que sí es intencional. El cliente que pidió silencio recibía el mensaje igual al
  entrar su factura en una selección del listado. Ahora el masivo comprueba `notify_invoice` y
  `exclude_from_billing` justo antes de cada envío, y el omitido se reporta como `skipped`,
  nunca como `failed`.
- **El cliente pagaba, la pantalla decía «reactivado», y nadie había tocado el router
  (2026-09-22, § 72):** con el cliente sin router asignado, la reconexión salía con
  `router_ok = true` —el valor por defecto de la variable, no la confirmación de ningún
  equipo— y el cajero leía el aviso verde sobre un servicio que seguía cortado. Ahora hay un
  vocabulario cerrado de desenlaces (`ReconnectionOutcome`), se comprueba que el equipo sea
  operable ANTES de intentar, y lo pendiente queda como alerta persistente en la ficha con
  botón de reintento para quien tenga `execute_mass_actions`. Regla: **pago confirmado ≠
  reconexión confirmada**.
- **«No se pudo crear la queue» cuando la queue nunca se intentó (2026-09-22, § 71):** el
  router rechazaba las credenciales del CORE y el panel lo reportaba como un fallo del comando.
  Tercer caso propio en `DetectsSshExecFailures` con su diagnóstico, y de paso el escapado de la
  contraseña, que sólo cubría las comillas y deformaba las claves con `\` o `$`.
- **La visita de garantía dependía de que nadie escribiera un precio (2026-09-22, § 70):**
  cambiar el router quemado de un cliente consume inventario pero no se le cobra, y no había
  forma de decirlo. Nueva marca `no_charge` en la orden de instalación y en el ticket: la orden
  no emite factura y el ticket no admite cargos. El equipo sale igual de la bodega.
- **El técnico veía la instalación pero no cuánto costaba (2026-09-11, § 64):** el bloque de
  cartera de la orden estaba gobernado por `edit_discount` —«Editar Descuento» en la pantalla de
  roles—, así que no había casilla que un administrador pudiera reconocer y el rol Técnico no
  veía el apartado. Nuevo `view_installation_cost`, de **sólo lectura**: muestra valor, abono y
  saldo sin autorizar a guardarlos, porque guardar factura.
- **Caída total de quince horas sin una sola alerta (2026-08-20, § 48):** se rotó la contraseña de
  Supabase y no se actualizó en DigitalOcean. Como sesión, caché y cola viven en esa base, no falló
  una función: fallaron todas. El manejador de errores respondía con `redirect()->back()`, que sin
  sesión apunta a la raíz → bucle infinito de redirecciones. Nadie se enteró porque `/up` devolvió
  **200 las quince horas**: es el chequeo por defecto de Laravel y no toca la base de datos. Ahora hay
  `/health`, un 503 honesto en vez del bucle, y un latido del planificador que alerta por silencio.
- **Las llaves de API y la auditoría se veían rotas en modo oscuro (2026-08-19, § 47):** `.input`/`.label`
  viven `scoped` en `Settings.vue` y no bajan a los componentes hijos, así que los campos salían con el
  estilo nativo del navegador — cajas blancas sobre tarjeta oscura. Además `md-vpnkey` y `md-history`
  nunca se registraron en `addIcons()`, dejando sin icono las pestañas *Llaves API* y *Auditoría*.
- **Borrar un core se llevaba por delante a sus clientes (2026-08-19, § 44):** el DELETE devolvía
  200 y la FK `ON DELETE SET NULL` dejaba a los abonados sin router — fuera de facturación, de
  cortes y de falla masiva, y sin rastro de a qué core pertenecían. Ahora la API rechaza con 409;
  si sólo quedan bajas, exige `force` explícito.
- **El túnel colgaba del perfil PPP del cliente (2026-08-18, § 41):** causa raíz del § 40. El script
  L2TP creaba el túnel con `profile=default`; en un router que además es servidor PPPoE ese perfil trae
  `local-address`, y el túnel se quedaba con ESA dirección ignorando la del overlay. Es el caso normal, no
  el raro, y explica de fondo el «la v7 funciona y la v6 no»: WireGuard fija la dirección, L2TP la negocia.
  **Hay que reaprovisionar toda la flota L2TP.**
- **El túnel estaba arriba y el router no era él (2026-08-18, § 40):** sesión L2TP activa,
  contadores subiendo y el equipo sin haberse quedado con la dirección del overlay: reenviaba
  nuestros paquetes a su gateway. Cada camino lo reportaba como otra cosa (credenciales,
  puertos, timeouts). Nueva `OverlayReachabilityProbe` (`/ping ttl=1`: contesta él o contesta
  otro) y `router:probe-overlay` para sondear la flota. De regalo: un router marcado *v7*
  recibía el script *L2TP* porque la versión sólo se sabía leer como `N.N`.
- **El contrato obligaba a un viaje (2026-08-14, § 31):** firmar sólo se podía sobre la pantalla
  de un empleado logueado, así que cada contrato costaba un desplazamiento y muchos clientes
  llevaban meses instalados sin firmar. Ahora se manda un enlace personal (correo, WhatsApp o
  copiado) y el cliente lee y firma desde el celular; el PDF remoto lleva constancia de fecha, IP
  y dispositivo, y el token sólo se guarda hasheado.
- **Borrar una factura pagada dejaba el dinero en el aire (2026-08-13, § 30):** el modal no
  decía cuánto dinero soltaba, el alta manual no creaba el ítem ni aplicaba el saldo a favor, y
  nadie auditaba que el dinero ya cobrado siguiera cuadrando. En producción: 91 clientes y
  $5.709.350 sin respaldo. Nuevo `billing:verify-orphan-payments`.
- **Facturación se revisaba a ciegas (2026-08-13, § 29):** la pantalla tenía un solo buscador
  para nueve columnas, así que "qué facturas de más de $100.000 vencen esta semana y siguen
  debiendo" sólo se podía responder exportando a Excel. Ahora hay una casilla bajo cada título,
  títulos ordenables y tamaño de página — la misma mecánica que ya usaba Recaudos.
- **Dos fallos que sólo el CI de PostgreSQL podía ver (2026-08-13, § 28):** un estado de
  instalación inventado que sqlite dejaba pasar porque pierde el CHECK del enum al reconstruir la
  tabla, y un `try` en la bitácora que daba falsa confianza: en PostgreSQL atrapar la excepción no
  descongela la transacción, hace falta un SAVEPOINT.
- **Túnel duplicado: la VPN "activa" que rompe la gestión (2026-08-13, § 28):** dos secrets L2TP
  discando desde la misma IP pública se reciclan entre sí y tumban todo lo que el CORE inicia hacia
  el router, mientras el túnel figura activo. ISPWatch no lo miraba; ahora lo detecta por
  `caller-id` y lo dice en los tres sitios donde el operador pregunta.
- **La lectura de interfaces WAN mentía sobre quién fallaba (2026-08-13, § 27):** un tiempo de
  espera que phpseclib no reporta como error hacía pasar media respuesta del CORE por una
  respuesta del router; de paso, un sondeo de túnel con falsos positivos, dos variantes de comando
  inalcanzables y una modal que al fallar no dejaba escribir la interfaz a mano.
- **Bitácora de flujo de caja y libro de saldo a favor (2026-08-11, § 26):** el saldo a favor deja
  de ser un escalar suelto y pasa a tener libro de movimientos; se arregla un bug que borraba
  dinero al anular pagos; y todo lo que mueve plata queda registrado con quién, cuándo y desde
  dónde —incluidas las cargas masivas, que eran el camino ciego.
- **Panel de Finanzas mensual, con gastos y balance (2026-08-06, § 24):** las cifras dejan de ser
  el acumulado histórico, se excluyen anuladas, entran los gastos y el tenant deja de viajar por
  la URL.
- **Inventario con custodia, consumibles y kardex (2026-08-06, § 23):** un equipo sabe quién lo
  tiene, los consumibles se llevan por saldo, una instalación puede descargar varios equipos, y
  todo movimiento queda escrito en una tabla append-only.
- **Plantillas de documentos y borrado de cliente (2026-08-06, §§ 16-19):** diagnóstico de
  marcadores migrados de otros sistemas, editor visual que no pierde el documento y muestra la
  hoja real, plantillas base reguladas de 6 países, y borrado de cliente sin residuos (archivos
  de S3, configuración del router y filas huérfanas).
- **Finanzas y servicios adicionales (2026-08-05, desde `main`):** auditoría de Finanzas
  Fases 1-6 (debounce e índices de listado, búsqueda en Gastos, paginación y agregados
  server-side, totales en dinero, exportación a CSV, unificación visual bajo el acento
  esmeralda) y **Servicios adicionales recurrentes Fases 1-6/6** (esquema, modelos, CRUD del
  catálogo, asignación por cliente, integración con el ciclo mensual, factura de excepción y
  detector de servicios sin cobrar).

---

## Índice

1. [Resumen ejecutivo](#1-resumen-ejecutivo)
2. [Estructura de carpetas](#2-estructura-de-carpetas)
3. [Backend — archivo por archivo](#3-backend--archivo-por-archivo)
4. [Frontend — archivo por archivo](#4-frontend--archivo-por-archivo)
5. [Relación entre componentes](#5-relación-entre-componentes)
6. [Módulos de negocio](#6-módulos-de-negocio)
7. [Reglas de negocio no evidentes](#7-reglas-de-negocio-no-evidentes)
8. [Flujo completo del sistema](#8-flujo-completo-del-sistema)
9. [Trazabilidad módulo → código → datos](#9-trazabilidad-módulo--código--datos)
10. [Registro de decisiones técnicas](#10-registro-de-decisiones-técnicas)
11. [Auditoría del manual de usuario — 2026-08-03](#11-auditoría-del-manual-de-usuario--2026-08-03)
12. [Consecutivo de contratos — 2026-08-04](#12-consecutivo-de-contratos--2026-08-04)
13. [El prefijo del consecutivo pasa a ser texto libre — 2026-08-05](#13-el-prefijo-del-consecutivo-pasa-a-ser-texto-libre--2026-08-05)
14. [Vista previa de la hoja de instalación y firma que no se dibujaba — 2026-08-05](#14-vista-previa-de-la-hoja-de-instalación-y-firma-que-no-se-dibujaba--2026-08-05)
15. [Tamaño/orientación de página y plantillas migradas de WispHub — 2026-08-05](#15-tamañoorientación-de-página-y-plantillas-migradas-de-wisphub--2026-08-05)
16. [La app explica por qué un marcador sale en blanco — 2026-08-06](#16-la-app-explica-por-qué-un-marcador-sale-en-blanco--2026-08-06)
17. [El editor perdía el documento al cambiar de modo, y abría en blanco — 2026-08-06](#17-el-editor-perdía-el-documento-al-cambiar-de-modo-y-abría-en-blanco--2026-08-06)
18. [El PDF salía con los textos montados: el editor mentía sobre el ancho — 2026-08-06](#18-el-pdf-salía-con-los-textos-montados-el-editor-mentía-sobre-el-ancho--2026-08-06)
19. [Borrar un cliente pasa a ser un borrado real, sin residuos — 2026-08-06](#19-borrar-un-cliente-pasa-a-ser-un-borrado-real-sin-residuos--2026-08-06)
20. [El PDF no se parecía al editor porque el modo avanzado estaba apagado — 2026-08-06](#20-el-pdf-no-se-parecía-al-editor-porque-el-modo-avanzado-estaba-apagado--2026-08-06)
21. [El PDF no se parecía al editor: cuatro causas medidas — 2026-08-06](#21-el-pdf-no-se-parecía-al-editor-cuatro-causas-medidas--2026-08-06)
22. [Las tarjetas de Inventario contaban dispositivos, no catálogos — 2026-08-06](#22-las-tarjetas-de-inventario-contaban-dispositivos-no-catálogos--2026-08-06)
23. [Custodia de inventario, consumibles y kardex — 2026-08-06](#23-custodia-de-inventario-consumibles-y-kardex--2026-08-06)
24. [El Panel de Finanzas era el acumulado histórico y no sabía de gastos — 2026-08-06](#24-el-panel-de-finanzas-era-el-acumulado-histórico-y-no-sabía-de-gastos--2026-08-06)
25. [API pública de solo lectura por llave — 2026-08-07](#25-api-pública-de-solo-lectura-por-llave--2026-08-07)
26. [El saldo a favor movía plata sin dejar asiento — 2026-08-11](#26-el-saldo-a-favor-movía-plata-sin-dejar-asiento--2026-08-11)
27. [El botón de WAN culpaba al router de un silencio nuestro — 2026-08-13](#27-el-botón-de-wan-culpaba-al-router-de-un-silencio-nuestro--2026-08-13)
28. [La WAN seguía sin leerse: había dos túneles peleándose — 2026-08-13](#28-la-wan-seguía-sin-leerse-había-dos-túneles-peleándose--2026-08-13)
28. [Dos fallos que sólo el CI de PostgreSQL podía ver — 2026-08-13](#28-dos-fallos-que-sólo-el-ci-de-postgresql-podía-ver--2026-08-13)
29. [Facturación se revisaba a ciegas: un solo buscador para nueve columnas — 2026-08-13](#29-facturación-se-revisaba-a-ciegas-un-solo-buscador-para-nueve-columnas--2026-08-13)
30. [Borrar una factura pagada dejaba el dinero en el aire — 2026-08-13](#30-borrar-una-factura-pagada-dejaba-el-dinero-en-el-aire--2026-08-13)
35. [El aislamiento entre tenants se apoyaba en que nadie olvidara el `WHERE` — 2026-08-15](#35-el-aislamiento-entre-tenants-se-apoyaba-en-que-nadie-olvidara-el-where--2026-08-15)
36. [Auto-servicio de llaves de API — 2026-08-15](#36-auto-servicio-de-llaves-de-api--2026-08-15)

---

## 1. Resumen ejecutivo

### Propósito

ISPWatch es la plataforma operativa de un **Proveedor de Servicios de Internet**.
Unifica en un solo sistema la gestión comercial (prospectos, clientes, instalaciones),
la gestión financiera (facturación, pagos, gastos) y **el control efectivo de la red**
(aprovisionamiento, suspensión y reconexión sobre routers MikroTik RouterOS).

### Problema que resuelve

Un ISP pequeño o mediano suele operar con tres sistemas desconectados: una hoja de
cálculo para clientes, un software contable para facturar y acceso manual (Winbox) a cada
RouterBoard para dar de alta o cortar servicios. Esa desconexión produce tres fugas
concretas:

1. **Fuga de ingreso:** clientes morosos que siguen navegando porque nadie los cortó a mano.
2. **Fuga de tiempo:** cada alta exige entrar al router y crear cola/secret manualmente.
3. **Fuga de información:** no hay trazabilidad de quién cortó, cuándo, ni por qué.

ISPWatch cierra el ciclo: **la factura vencida dispara el corte real en el equipo, y el
pago registrado dispara la reconexión real**, con bitácora y reintentos automáticos.

### Funcionalidades principales

| Área | Capacidades |
|---|---|
| **Clientes** | Alta individual o masiva por Excel, mapa georreferenciado, documentos en S3, contrato firmado, exclusión de facturación por cliente |
| **Comercial** | Prospectos, agenda de instalaciones, acta de instalación firmada, cobro de instalación |
| **Facturación** | Generación mensual por router, prorrateo y meses de cortesía, numeración segura por tenant, tipos de factura administrables, PDF, recordatorios email/WhatsApp, pagos con asignación automática, saldo a favor y arrastre de abonos parciales |
| **Cobranza** | Corte automático por mora con día y hora configurables, reconexión automática al pagar, reconciliación DB ⇄ router |
| **Red** | Aprovisionamiento por método de control (Queue/PCQ/HotSpot/PPPoE/DHCP), reglas de bloqueo, scripts VPN L2TP/IPSec, lectura de interfaces, historial de tráfico WAN |
| **Planta externa** | Árbol FTTH (OLT → splitter → NAP → mufa), puertos calculados, topología visual |
| **Soporte** | Tickets con categorías, mensajes internos, adjuntos, cargos facturables |
| **Administración** | Multi-tenant, roles con permisos granulares, inventario, gastos, plantillas de documentos, centro de ayuda |

### Tipos de usuario

| Rol | `role_code` | Alcance típico |
|---|---|---|
| **Administrador** | `admin` | Acceso total. `role_id == 1` obtiene bypass en el backend |
| **Staff** | `staff` | Clientes, planes, sectoriales, inventario, soporte, facturación (lectura y registro de pagos) |
| **Técnico** | `technician` | Clientes, instalaciones, activar/desactivar, tráfico |
| **Contabilidad** | `accounting` | Facturas, pagos, gastos, transferencias |
| **Cliente** | `client` | Sin permisos en el panel; es el sujeto de la facturación |

Los roles son **editables por tenant**: `role.permissions` es un array JSON, y se pueden
crear roles personalizados desde `/roles`.

---

## 2. Estructura de carpetas

```
ISPWatch/
├── .do/                     # Especificación de despliegue DigitalOcean App Platform
│   ├── deploy.template.yaml #   web + worker + scheduler. SIN secretos (type: SECRET)
│   └── nginx.conf
├── .github/workflows/       # CI: suite en SQLite y en PostgreSQL+PostGIS
├── app/                     # Código de aplicación (PSR-4: App\)
│   ├── Billing/             #   Políticas de facturación puras (sin IO)
│   ├── Console/Commands/    #   19 comandos Artisan
│   ├── Constants/           #   Catálogo de permisos
│   ├── Exports/             #   Plantillas Excel de descarga
│   ├── Helpers/             #   Traducción de errores de BD
│   ├── Http/
│   │   ├── Controllers/     #   37 controladores de API
│   │   ├── Middleware/      #   Permisos, perfil staff, cabeceras de seguridad
│   │   └── Requests/        #   6 FormRequest con validación
│   ├── Imports/             #   Importadores Excel
│   ├── Jobs/                #   ProvisionCustomerJob
│   ├── Mail/                #   4 mailables
│   ├── Models/              #   43 modelos Eloquent
│   ├── Notifications/       #   Verificación de correo
│   ├── Policies/            #   CustomerInstallationPolicy
│   ├── Providers/           #   AppServiceProvider, SearchMacros, Volt
│   ├── Services/            #   Lógica de negocio
│   │   ├── MikroTik/        #     Managers por recurso RouterOS
│   │   │   └── Concerns/    #     Traits compartidos (SSH, escapado, verificación)
│   │   └── Templates/       #     Render y saneado de plantillas
│   ├── Traits/              #   BelongsToTenant, FixesSequences, InputSanitizer
│   └── View/Components/
├── backup/                  # Respaldos manuales
├── bootstrap/               # app.php: rutas, middleware, manejo de excepciones
├── config/                  # 14 archivos de configuración
├── database/
│   ├── factories/           #   PlanFactory, TenantFactory, UserFactory
│   ├── migrations/          #   134 migraciones
│   └── seeders/             #   13 seeders
├── docs/                    # ESTA DOCUMENTACIÓN
├── public/                  # Punto de entrada + assets compilados
├── resources/
│   ├── css/ · sass/
│   ├── js/                  #   SPA Vue 3
│   └── views/               #   Blade: shell de la SPA, PDFs, correos, portal de pago
├── routes/                  # api.php · web.php · console.php
├── scripts/                 # gen_favicon.py · supabase_lockdown_rls.sql
├── storage/                 # Logs, cache, claves SSH (keys/ está en .gitignore)
└── tests/                   # 27 archivos de prueba (245 tests, 0 fallos)
```

### Responsabilidad de cada directorio

| Directorio | Responsabilidad | Cuándo tocarlo |
|---|---|---|
| `app/Billing` | **Política de facturación pura**, sin acceso a base de datos ni IO. Hoy sólo `FirstInvoicePolicy` | Al cambiar reglas de prorrateo o cortesía |
| `app/Console/Commands` | Tareas ejecutables por cron u operador | Al añadir automatización |
| `app/Http/Controllers` | Traducir HTTP ⇄ dominio. **No debe contener lógica de negocio** | Al añadir endpoints |
| `app/Http/Requests` | Validación declarativa reutilizable | Al cambiar el contrato de entrada |
| `app/Models` | Esquema, relaciones, casts, constantes de dominio | Al cambiar el esquema |
| `app/Services` | Lógica de negocio y orquestación | La mayoría de los cambios funcionales |
| `app/Services/MikroTik` | Todo lo que habla RouterOS. **Un manager por recurso** | Al tocar la integración de red |
| `app/Traits` | Comportamiento transversal (multi-tenancy, secuencias) | Rara vez |
| `database/migrations` | Evolución del esquema. En local, `migrate` sólo en `ispwatch_dev`; `public` migra al desplegar | Al cambiar el esquema |
| `resources/js/pages` | Una página = una ruta del SPA | UI |
| `resources/js/services/api` | Cliente HTTP por dominio | Al añadir endpoints |
| `resources/views/documents` | Plantillas Blade de PDF y sus *shells* | Al cambiar documentos legales |
| `tests` | PHPUnit sobre **SQLite en memoria**; el CI repite la suite en PostgreSQL | Siempre que cambies lógica |

---

## 3. Backend — archivo por archivo

### 3.1 `app/Billing`

| Archivo | Descripción |
|---|---|
| `FirstInvoicePolicy.php` | **Fuente única** de la política de primera factura. Resuelve la cascada cliente → plan → router para dos ejes independientes (`mode` y `freeMonths`) y calcula el cargo del periodo. Usada por la generación mensual, la auditoría y la vista previa del formulario — **no hay una segunda copia de la fórmula** |

### 3.2 `app/Console/Commands`

| Archivo | Comando | Descripción |
|---|---|---|
| `GenerateMonthlyInvoices.php` | `billing:generate-monthly {period?}` | Dispara `BillingService::generateMonthlyInvoices()` |
| `RetryFailedInvoices.php` | `billing:retry-failed` | Reintenta filas `failed` con `next_retry_at` vencido |
| `VerifyMonthlyBilling.php` | `billing:verify-monthly` | Auditoría de no-show; alerta por log y correo |
| `AutoCutByRouter.php` | `billing:auto-cut` | Corte automático por router |
| `ReconcileSuspensions.php` | `billing:reconcile-suspensions` | Reconcilia DB ⇄ RouterBoard |
| `VerifyAutomaticCuts.php` | `billing:verify-cuts` | Auditoría de no-show de cortes |
| `SendPaymentReminders.php` | `billing:send-reminders` | Recordatorios de pago |
| `ProcessOverdueInvoices.php` | `billing:process-overdue` | Procesamiento manual de morosos |
| `SimulateBillingFlow.php` | `billing:simulate` | Simulador del ciclo completo |
| `VoidCourtesyInvoices.php` | `billing:void-courtesy {period?}` | Anula facturas de planes de cortesía |
| `GenerateTenantInvoicesOneOff.php` | `billing:generate-tenant {tenant} {period} {--dry-run}` | Facturación puntual |
| `CollectTrafficHistory.php` | `traffic:collect` | Muestrea contadores WAN |
| `PruneTrafficHistory.php` | `traffic:prune {--days=30}` | Poda muestras finas |
| `VerifyVpnTunnels.php` | `vpn:verify-tunnels {--stale=15} {--no-mail}` | Salud del túnel por router: `last-handshake` en WireGuard, `/ppp active` en L2TP. Solo lee |
| `CleanWireguardResidue.php` | `vpn:wireguard-residue {--apply} {--stale=60}` | Lista lo que ISPWatch dejó de WireGuard en el CORE; con `--apply` retira lo suyo sin uso (§ 151). Las reglas, en `App\Support\WireguardResidue` |
| `MigrateBothSchemas.php` | `migrate:both` | Migraciones en ambos esquemas. **Se niega contra Supabase** (§ 158) |
| `SyncDevFromPublic.php` | `db:sync-dev` | Copia producción → desarrollo |
| `FixSequences.php` | `db:fix-sequences` | Repara secuencias PostgreSQL |
| `MigrateDocumentsToS3.php` | `documents:migrate-to-s3 {--dry-run}` | Migra documentos locales a S3 |
| `DiagnoseRouterWan.php` | `router:diagnose-wan` | Diagnóstico de interfaz WAN |
| `SyncRolePermissions.php` | `permissions:sync` | Reconcilia los roles canónicos con el catálogo de permisos (aditivo) |

### 3.3 `app/Http/Controllers`

| Archivo | Líneas | Responsabilidad |
|---|---:|---|
| `CustomerProfileController.php` | 1385 | CRUD de clientes, estadísticas, mapa, IPs usadas, aprovisionamiento (individual, masivo síncrono y asíncrono), suspender/activar, vista previa de primera factura |
| `CustomerInstallationController.php` | 757 | Instalaciones: agenda, acta, fotos, firmas, cobro |
| `RouterController.php` | 650 | CRUD de routers, VPN, interfaces, reglas de bloqueo, pruebas de conexión, tráfico |
| `SupportTicketController.php` | 591 | Tickets, mensajes, estados, cargos, estadísticas |
| `BillingController.php` | 466 | Facturas, pagos, saldo, configs, disparadores del ciclo |
| `PlanController.php` | 327 | CRUD de planes + sincronización de perfiles al router |
| `RegistrationController.php` | 321 | Alta de tenant + administrador con verificación |
| `ImportController.php` | 301 | Plantillas y procesamiento de importaciones masivas |
| `DocumentTemplateController.php` | 281 | Plantillas de factura/contrato/acta con saneado |
| `UserController.php` | 277 | Personal (staff) |
| `AuthController.php` | 248 | Login con rate limiting y detección de inyección; `/auth/me` |
| `TenantController.php` | 242 | Datos de empresa, logo, config de mapas |
| `DashboardController.php` | 235 | Estadísticas del panel |
| `SectorialController.php` | 223 | Elementos de red y topología |
| `PaymentReminderController.php` | 218 | Recordatorios individuales y masivos |
| `CustomerDocumentController.php` | 189 | Documentos en S3, contrato |
| `RoleController.php` | 180 | Roles y catálogo de permisos |
| `ProspectController.php` | 173 | Prospectos y conversión |
| `BillingActionLogController.php` | 170 | Failover de facturación |
| `SuspensionActionLogController.php` | 145 | Failover de cortes + reconciliación |
| `HelpCenterController.php` | 125 | Centro de ayuda |
| `ExpenseController.php` / `ExpenseCategoryController.php` | — | Gastos |
| `InventoryDevice/Stock/Provider/BranchController.php` | — | Inventario |
| `SectorialPhoto/Note/HistoryController.php` | — | Anexos de elementos de red |
| `RouterOutageController.php` | — | Falla masiva |
| `CatalogController.php` | — | Catálogos globales |
| `PaymentMethodController.php` | — | Formas de pago |
| `InvoiceTypeController.php` | — | Catálogo de tipos de factura (sistema + propios del tenant) |
| `AdditionalServiceController.php` | — | Catálogo de servicios adicionales recurrentes (plantilla reutilizable) |
| `CustomerAdditionalServiceController.php` | — | Asignación de servicios adicionales a un cliente (rutas anidadas bajo el cliente) |
| `SettingsController.php` | — | Limpieza de cache |
| `VerificationController.php` | — | Verificación de correo |

### 3.4 `app/Services`

| Archivo | Líneas | Responsabilidad |
|---|---:|---|
| `BillingService.php` | ~1560 | Núcleo financiero: generación, numeración, primera factura, pagos, asignación, saldo a favor, **arrastre de abonos parciales**, anulación con lápida, reconexión al pagar, notificaciones |
| `VpnService.php` | 945 | Generación y verificación de scripts L2TP/IPSec |
| `RouterApiService.php` | 912 | Protocolo API nativo MikroTik |
| `MikroTikSshService.php` | 603 | SSH directo o vía CORE |
| `OverdueSuspensionService.php` | 412 | Corte automático: elegibilidad, gate de día/hora, ejecución |
| `CustomerProvisioningService.php` | 338 | Aprovisionar cliente según método de control. **Fuente única** para el job, el masivo y el alta |
| `InstallationBillingService.php` | 253 | Factura de instalación |
| `RouterProvisioningService.php` | 218 | Suspender/reactivar en el router |
| `TrafficHistoryService.php` | 164 | Muestreo y agregación de tráfico |
| `WhatsAppService.php` | 162 | WhatsApp Cloud API (Graph v18) |
| `PaymentReminderService.php` | 209 | Recordatorios (uno por cliente, con todas sus facturas pendientes) |
| `RouterPolicyInstallerService.php` | 151 | Instalación de reglas de bloqueo |
| `CustomerDeletionService.php` | — | **Borrado completo del cliente**: filas, archivos de S3 y configuración del router. El orden de las operaciones no es arbitrario — ver § 19 |
| `Templates/TemplateRenderer.php` | — | Render de plantillas |
| `Templates/TemplateSanitizer.php` | — | Saneado con HTMLPurifier |
| `Templates/PlaceholderResolver.php` | — | Resolución de placeholders |
| `Templates/TemplateDiagnostics.php` | — | Explica por qué un marcador sale en blanco (§ 16) |
| `Templates/DocumentStarterLibrary.php` | — | Catálogo de plantillas base editables (§ 17) |

### 3.5 `app/Services/MikroTik`

| Archivo | Líneas | Recurso RouterOS |
|---|---:|---|
| `InterfaceReader.php` | 912 | Lectura robusta de interfaces WAN (multi-variante v6/v7, envelope `:do/:put`, centinelas, puerto SSH del cliente propagado hasta el `ssh-exec`) |
| `FirewallRulesManager.php` | 753 | `/ip firewall filter` + address-list de suspendidos |
| `PppProfileManager.php` | 723 | `/ppp profile` |
| `MikroTikApiProtocol.php` | 602 | Protocolo binario del API |
| `PppSecretManager.php` | 592 | `/ppp secret` |
| `MikroTikConnectionManager.php` | 525 | Gestión de conexiones |
| `SuspensionManager.php` | 510 | Alta/baja en la lista de morosos |
| `SshTunnelManager.php` | 446 | Túnel SSH |
| `HotspotManager.php` | 387 | `/ip hotspot user` y `user profile` |
| `QueueManager.php` | 381 | `/queue simple` |
| `PcqManager.php` | 320 | `/queue type` + address-list |
| `DhcpLeaseManager.php` | 234 | `/ip dhcp-server lease` |
| `IpMacBindingManager.php` | 233 | ARP estático + drop por par IP/MAC |
| `CustomerDeprovisionManager.php` | — | **Contrapartida de borrado**: barre secret y sesión PPPoE, queue, HotSpot, lease, address-lists, ARP y amarre. Era el único manager de borrado; el resto sólo tenía `ensure*` |
| `SshTunnel.php` | 207 | Conexión SSH individual |
| `RouterEndpointResolver.php` | 157 | Resuelve la IP real desde `/ppp active` del CORE y la reescribe en BD |
| `Concerns/BuildsCoreSshExec.php` | — | Construye la línea `/system ssh-exec` (puerto + escapado) |
| `Concerns/DetectsSshExecFailures.php` | — | Clasifica la salida del `ssh-exec`: no conectó / rechazó la clave / rechazó el comando / salida vacía |
| `Concerns/NormalizesRouterComment.php` | — | Normaliza comentarios de objetos |
| `Concerns/VerifiesRouterOsObjectState.php` | — | Verifica que el objeto quedó como se pidió |

### 3.6 Otros directorios de `app`

| Archivo | Descripción |
|---|---|
| `Constants/Permissions.php` | Catálogo de **35 permisos** agrupados en 8 categorías + mapa rol → permisos. Reconciliado con la base por `permissions:sync` |
| `Helpers/ErrorMessages.php` | Traduce `QueryException` a mensajes en español |
| `Http/Middleware/CheckPermission.php` | Verifica permiso, con **semántica OR** (`permission:a,b`). Carga el rol con `withoutGlobalScope('tenant')`. Bypass `role_id == 1`. Consulta los permisos **efectivos** (rol ∪ usuario) |
| `Http/Middleware/CheckStaffProfile.php` | Pese al nombre, **no** exige fila en `staff_profile`: comprueba `role.code ∈ {admin, staff}` o `role_id == 1` |
| `Http/Middleware/SecurityHeaders.php` | CSP, HSTS, X-Frame-Options, COOP, Permissions-Policy |
| `Traits/BelongsToTenant.php` | Global scope + auto-relleno de `tenant_id` desde el usuario autenticado |
| `Traits/FixesSequences.php` | Repara secuencias PostgreSQL desincronizadas al crear |
| `Traits/InputSanitizer.php` | Saneado de entrada |
| `Providers/SearchMacrosServiceProvider.php` | Macros `whereLike`/`orWhereLike`: eligen `ilike` o `like` según el driver y escapan comodines |
| `Jobs/ProvisionCustomerJob.php` | Un job por cliente en el aprovisionamiento masivo asíncrono |
| `Imports/UnifiedImport.php` + `Sheets/*` | Importación de clientes, planes, routers y sectoriales en un solo archivo |
| `Imports/CustomersUpdateImport.php` | Actualización masiva de clientes |
| `Imports/InventoryImport.php` | Carga masiva de equipos |
| `Exports/*` | Plantillas descargables y exportación de errores |
| `Mail/InvoiceCreatedMail.php`, `PaymentReminderMail.php`, `SendTicketNotification.php`, `VerificationCodeMail.php` | Correos transaccionales |
| `Policies/CustomerInstallationPolicy.php` | Autorización de instalaciones |

### 3.7 Configuración y rutas

| Archivo | Descripción |
|---|---|
| `bootstrap/app.php` | Registro de rutas, alias de middleware, `trustProxies('*')`, manejo de `QueryException` → JSON 422 |
| `routes/api.php` | Toda la API REST. **Cada endpoint lleva su permiso** desde 2026-07-30; los de lectura usan semántica OR |
| `routes/web.php` | Redirección raíz, portal de pago, ruta CSRF de Sanctum, **catch-all de la SPA** |
| `routes/console.php` | Planificador: 9 tareas programadas |
| ~~`routes/auth.php`~~ | **Eliminado** (2026-07-30): no lo cargaba `bootstrap/app.php` y referenciaba un controlador y unas vistas Volt inexistentes |
| `config/database.php` | Conexiones. **Nota de seguridad:** `sqlite` no define `url` a propósito, para que `DB_URL` no pueda redirigir los tests a la base real |
| `config/cors.php` | Orígenes desde `CORS_ALLOWED_ORIGINS`; `supports_credentials = true`; `exposed_headers` incluye `X-Template-Warnings` (sin eso el aviso de la vista previa de plantillas no llega al JS en desarrollo, donde Vite y la API están en puertos distintos) |
| `config/sanctum.php` | Dominios stateful, guard `web`, sin expiración de token |
| `config/document_placeholders.php` | Placeholders disponibles en las plantillas |
| `config/filesystems.php` | Disco `s3` para documentos |

---

## 4. Frontend — archivo por archivo

### 4.1 Núcleo

| Archivo | Descripción |
|---|---|
| `router/index.js` | ~40 rutas, todas *lazy-loaded*. Guarda `beforeEach`: autenticación, `requiresStaff`, `meta.permission`, título de página |
| `stores/auth.js` | Pinia: `user`, `isAuthenticated`, `permissions`, `roleCode`, `isStaffOrAdmin`, `hasPermission()` (espejo exacto de `CheckPermission`, **con** bypass de superadmin), `refreshUserPermissions()` |
| `services/api.js` | Instancia axios y manejador global de `401`. El interceptor que inyectaba `tenant`/`tenant_id` se eliminó: el backend siempre lo ignoró |
| ~~`services/auth.js`~~ | **Eliminado**: duplicaba `hasPermission` con lógica distinta a la del store, que es la que usa el guard |
| `services/billing.js` | Cliente de facturación |
| `services/api/*.js` | 21 módulos por dominio: `auth`, `customers`, `routers`, `plans`, `staff`, `support`, `inventory`, `inventory-stock/-provider/-branch`, `sectorials`, `tenant`, `roles`, `prospects`, `catalogs`, `expense`, `expense-category`, `additional-service`, `customer-additional-service`, `document-templates`, `help-center` |

### 4.2 Composables

| Archivo | Descripción |
|---|---|
| `useNotification.js` | Notificaciones toast |
| `usePermissions.js` | Verificación de permisos en componentes |
| `useProvisionPolling.js` | Sondeo del progreso de aprovisionamiento masivo |
| `useTableControls.js` | Búsqueda, orden y paginación de tablas |

### 4.3 Páginas (44 + 8 de facturación)

| Grupo | Páginas |
|---|---|
| Acceso | `Login`, `Register`, `ResendVerification` |
| Panel | `Dashboard` |
| Clientes | `Customers`, `CustomerAdd`, `CustomerEdit`, `CustomerStatistics`, `CustomerMap` |
| Red | `Routers`, `RouterAdd`, `RouterEdit`, `Sectorial`, `SectorialAdd`, `SectorialEdit`, `SectorialDetail`, `FiberTopology` |
| Planes | `PlanList`, `PlanCreate`, `PlanEdit` |
| Facturación | `Billing/BillingDashboard`, `InvoicesList`, `InvoiceDetail`, `InvoiceEdit`, `PaymentsList`, `RegisterPayment`, `PaymentMethods`, `InvoiceTypes`, `AdditionalCharges` |
| Gastos | `Expenses`, `ExpenseCategories` |
| Soporte | `Support`, `SupportCreate`, `SupportDetail`, `SupportEdit`, `SupportStatistics`, `Installations`, `InstallationDetail` |
| Inventario | `Inventory`, `InventoryForm`, `StockList`, `ProviderList`, `BranchList` |
| Administración | `Staff`, `StaffNew`, `EditStaff`, `RolesManagement`, `Settings`, `MassActions` |
| Ayuda | `Manual`, `NotFound` |

### 4.4 Componentes

| Componente | Descripción |
|---|---|
| `Sidebar.vue` | Navegación por grupos: Usuarios, Soporte, Gestión, Inventarios, Finanzas. Filtra por permisos **y por `role_code`** |
| `BillingPanel.vue` | Panel de facturación del cliente |
| `IpRangeAnalyzer.vue` | Análisis de rangos IP |
| `DatePicker.vue` / `DayPicker.vue` | Selección de fecha / día del mes |
| `SearchableSelect.vue` | Selector con búsqueda |
| `StatCard.vue`, `NotificationToast.vue`, `TimezoneClock.vue`, `WhatsAppButton.vue`, `SubmenuItem.vue`, `SettingsSection.vue` | Piezas de UI |
| `customer/CustomerBilling · CustomerDocuments · CustomerInstallations · CustomerTickets` | Pestañas de la ficha de cliente |
| `customer/CustomerAdditionalServices.vue` | Servicios adicionales del cliente (asignar, editar, dar de baja) con el total recurrente. Segunda tarjeta de la pestaña Facturación |
| `billing/AdditionalServiceCatalog.vue` | Catálogo de servicios adicionales recurrentes (grid de tarjetas + alta/edición). Vive como pestaña de `Billing/AdditionalCharges`; emite `notify` al padre en vez de montar su propio toast |
| `import/ImportSection · CustomersUpdateSection · InventoryImportSection · ErrorsModal · FieldDocsModal` | Flujos de carga masiva |
| `settings/DocumentTemplatesSection.vue` | Editor de plantillas |
| `ui/ConfirmModal · Pagination` | Primitivas en uso real. `Pagination` acepta acento `blue` \| `indigo` \| `emerald` |
| `ui/PageHeader.vue` | Encabezado de página (chip de ícono + título + subtítulo + slot `actions`). **Lo usan los 7 módulos de Finanzas**; es lo que hace que la consistencia sea estructural y no copiada |
| `ui/StatCard.vue` | Tarjeta de cifra con el orbe de color en la esquina, distintivo de Finanzas. Importes en `tabular-nums` |
| `DatePicker.vue` | Calendario propio (`YYYY-MM-DD`), en español y con semana de lunes a domingo. Prop `accent`: `blue` (por defecto) \| `emerald` (Finanzas) |
| `MonthPicker.vue` | Gemelo del anterior con rejilla de meses (`YYYY-MM`). Sustituye al `<input type="month">` del filtro de Facturación, cuyo desplegable nativo no se puede estilar ni traducir |
| `ui/LoadingSkeleton · SearchBar · StatusBadge` | ⚠️ **Sin usar en ninguna vista** — andamiaje de un intento anterior de sistema de diseño. Ver P-9 en `MEJORAS_RECOMENDADAS.md` |

### 4.5 Vistas Blade

| Archivo | Descripción |
|---|---|
| `app.blade.php` | Shell de la SPA |
| `payment-portal.blade.php` | Portal de pago para clientes suspendidos (`/portal-pago`) |
| `billing/invoice_pdf.blade.php` | PDF de factura |
| `documents/contract_pdf.blade.php`, `installation_sheet_pdf.blade.php` | PDF de contrato y acta |
| `documents/shells/*.blade.php` | *Shells* donde se inserta el HTML editable de cada plantilla |
| `emails/*` | Factura creada, recordatorio, notificación de ticket, verificación |

---

## 5. Relación entre componentes

```mermaid
flowchart TB
    subgraph Frontend
        PG["pages/*.vue"] --> SV["services/api/*.js"]
        PG --> ST["stores/auth.js"]
        RT["router/index.js"] --> ST
        SV --> AX["services/api.js<br/>(axios)"]
    end

    AX -->|HTTPS| RA["routes/api.php"]
    RA --> MW["CheckPermission<br/>CheckStaffProfile"]
    MW --> CT["Controllers"]

    CT --> FR["Http/Requests<br/>validación"]
    CT --> SVC["Services"]
    CT --> MD["Models"]
    SVC --> MD
    SVC --> BIL["Billing/FirstInvoicePolicy"]
    SVC --> MK["Services/MikroTik"]
    MD --> TR["Traits/BelongsToTenant"]
    MD --> DB[("PostgreSQL")]

    SCH["routes/console.php"] --> CMD["Console/Commands"]
    CMD --> SVC
    CT --> JOB["Jobs/ProvisionCustomerJob"]
    JOB --> SVC
    MK --> CORE["CORE MikroTik"]
```

### Dependencias entre servicios

| Servicio | Depende de |
|---|---|
| `BillingService` | `WhatsAppService` (constructor), `FirstInvoicePolicy`, modelos de facturación |
| `OverdueSuspensionService` | `BillingService`, `RouterProvisioningService` |
| `CustomerProvisioningService` | `RouterEndpointResolver` + managers MikroTik |
| `RouterProvisioningService` | `SuspensionManager`, `FirewallRulesManager` |
| Todos los managers MikroTik | `BuildsCoreSshExec`, `DetectsSshExecFailures` |

---

## 6. Módulos de negocio

### 6.1 Módulo Clientes

**Objetivo.** Mantener el registro maestro del abonado y su configuración de servicio,
y reflejarla en el equipo de red.

**Funcionalidades.** Alta individual y masiva; edición con detección automática de fibra;
mapa georreferenciado; documentos y contrato; exclusión de facturación; suspensión y
activación manual; aprovisionamiento individual y masivo; **borrado completo sin residuos**
(filas, archivos de S3 y configuración del router — ver § 19).

**Dependencias.** `service_plan` (plan), `router` (equipo), `sectorial` (elemento de red /
OLT-NAP), `user_services` (contrato de facturación), `CustomerProvisioningService`,
`CustomerDeletionService` (borrado).

**Flujo interno.**

```mermaid
flowchart LR
    A["Formulario"] --> B["StoreCustomerRequest"]
    B --> C{"¿Límite de<br/>clientes?"}
    C -- excedido --> X["403 upgrade_required"]
    C -- ok --> D["Normalizar email_tenant a ASCII"]
    D --> E{"¿IP libre<br/>en el router?"}
    E -- no --> Y["422"]
    E -- sí --> F["Transacción:<br/>users + customer_profile"]
    F --> G["UserService::syncForCustomer()"]
    G --> H{"push_to_router?"}
    H -- no --> I["Sólo BD"]
    H -- sí --> J["CustomerProvisioningService"]
    J --> K["SSH CORE → ssh-exec router"]
```

---

### 6.2 Módulo Facturación

**Objetivo.** Emitir la factura correcta a cada cliente en el momento correcto, cobrarla
y dejar trazabilidad de todo.

**Funcionalidades.** Generación mensual dirigida por router; política de primera factura;
numeración segura por tenant; PDF; recordatorios; registro de pagos con asignación
automática y saldo a favor; anulación con lápida; failover y auditoría.

**Dependencias.** `billing` (config del router), `user_services` (qué facturar),
`FirstInvoicePolicy`, `WhatsAppService`, Mail.

**Flujo interno de la generación mensual.**

```mermaid
flowchart TD
    A["billing:generate-monthly (cada hora)"] --> B["Routers con billing_router_id"]
    B --> C{"today.day >=<br/>create_invoice day?"}
    C -- no --> Z["Siguiente router"]
    C -- sí --> D{"hora actual >=<br/>create_invoice_time?"}
    D -- no --> Z
    D -- sí --> E["Periodo según billing_mode<br/>anticipado = mes actual<br/>vencido = mes anterior"]
    E --> F["Clientes facturables del router<br/>service_status ∈ activo/gratis/suspendido<br/>exclude_from_billing=false"]
    F --> G{"¿Servicio activo<br/>y no cortesía?"}
    G -- no --> Z
    G -- sí --> H{"¿Ya existe factura<br/>del periodo?"}
    H -- sí --> Z
    H -- no --> I{"¿Lápida suppressed?"}
    I -- sí --> Z
    I -- no --> T{"¿Pendientes >= tope?<br/>overdue_invoices + stop_invoicing_extra"}
    T -- sí --> Z
    T -- no --> J["FirstInvoicePolicy::chargeFor()"]
    J --> K{"¿Devuelve null?"}
    K -- sí --> Z
    K -- no --> L["Crear factura + ítem"]
    L --> M["billing_action_logs = success"]
    L -.->|excepción| N["billing_action_logs = failed<br/>backoff 2h/6h/24h"]
```

**Regla clave — el día se recorta al mes.** Un `create_invoice` configurado en día 31 se
convierte en 30 en abril y 28 en febrero (`Billing::clampDayToMonth`), para que la
configuración "último día del mes" siga disparando.

**Regla clave — el corte NO congela la deuda; el tope sí.** La audiencia de la generación es
`service_status` (`CustomerProfile::BILLABLE_SERVICE_STATUSES`), no el booleano `status`: al
cliente **cortado por mora** se le siguen emitiendo mensualidades porque puede reconectarse
pagando. Lo que detiene la acumulación es el **tope de facturación**
(`Billing::invoiceStopThreshold()` = `overdue_invoices + stop_invoicing_extra`, `null` = sin
tope): al llegar a ese número de facturas **pendientes** (con saldo, de cualquier tipo, vencidas
o no) no se emite ninguna más. `retirado` y `cancelado` no facturan nunca. El mismo tope se
aplica en `retryFailedInvoice` (después de la idempotencia) y en `auditMonthlyBilling`, que
reporta esos clientes en la columna informativa `capped` para no dar falsos `partial`.

**Notificación al crear.** No se notifica la factura de un mes de cortesía ni la que **nace
saldada** con el saldo a favor del cliente (`balance_due = 0` tras `applyCreditToInvoice`). Si el
cliente arrastra deuda anterior, `InvoiceCreatedMail` incluye `pending_count`, `previous_due` y
`pending_total` para que el correo muestre la deuda total y no sólo el mes.

---

### 6.3 Módulo Cobranza y corte

**Objetivo.** Convertir la mora en una acción real sobre el equipo, y el pago en una
reconexión real.

**Condiciones de corte** (todas deben cumplirse):

1. El router tiene `cut_type` con nombre **`Corte Automático`**.
2. El router tiene configuración de facturación (`billing_router_id`).
3. `hoy.día >= billing.cut_day` (recortado al mes).
4. `hora actual >= billing.cut_time`.
5. El cliente acumula al menos `billing.overdue_invoices` facturas vencidas
   (`balance_due > 0` y `due_date < now`).

Los routers marcados **`Corte Manual`** no suspenden: sólo encolan y reportan los pendientes.

```mermaid
sequenceDiagram
    participant CRON as Scheduler (horario)
    participant OSS as OverdueSuspensionService
    participant RPS as RouterProvisioningService
    participant RB as RouterBoard
    participant LOG as suspension_action_logs

    CRON->>OSS: billing:auto-cut
    OSS->>OSS: filtrar routers y clientes elegibles
    OSS->>RPS: suspend(cliente)
    RPS->>RB: address-list add + flush conntrack
    alt éxito
        RB-->>LOG: status=success
    else fallo
        RB-->>LOG: status=failed, backoff 30m/2h/6h/24h
    end
    Note over CRON,LOG: billing:reconcile-suspensions re-aplica lo no confirmado
    Note over CRON,LOG: billing:verify-cuts alerta si un router quedó sin cortar
```

**Reconexión automática.** Al registrar un pago, `BillingService::reactivateIfCleared()`
comprueba si el cliente quedó al día y, **sólo si el corte fue de facturación**, lo reactiva
en el router. Un corte manual no se revierte solo.

> **Detalle no evidente:** `RouterProvisioningService::suspend`/`unsuspend` **no tocan**
> `customer_profile.status` — el estado real del corte vive en el router y en
> `suspension_action_logs`. Quienes sí lo escriben son los llamadores: el auto-cut
> (`OverdueSuspensionService`) y la suspensión manual dejan `status = false` +
> `service_status = 'suspendido'` antes de hablar con la RB, para que el reconciliador
> (que escanea `status = false`) cubra los cortes fallidos.
>
> Ese `service_status = 'suspendido'` **no** saca al cliente de la facturación: la generación
> mensual filtra por `CustomerProfile::BILLABLE_SERVICE_STATUSES` y sólo excluye
> `retirado`/`cancelado`. Ver §6.2 (tope de facturación).

---

### 6.4 Módulo Red / MikroTik

**Objetivo.** Ejecutar sobre el equipo lo que el sistema decide.

**Funcionalidades.** Aprovisionamiento por método de control; reglas de bloqueo; scripts
VPN; lectura de interfaces; historial de tráfico; falla masiva.

**Flujo interno.** Ver [`ARQUITECTURA.md §8`](ARQUITECTURA.md#8-integración-mikrotik-el-núcleo-diferencial).

**Puntos de fallo documentados en el propio código:**

| Síntoma | Causa real |
|---|---|
| `<connection failed> <ip>:22` | `router.ip` obsoleto por reasignación del pool L2TP **o** SSH en puerto distinto de 22 |
| Aprovisionamiento "exitoso" pero sin efecto | `ssh-exec` con `exit-code ≠ 0` se reportaba como éxito (corregido) |
| Perfil HotSpot no se crea | `/ip hotspot user profile` **no acepta `comment`** y el comando entero falla |
| Cliente en la lista de morosos sigue navegando | Faltaba `place-before`, dependencia de `out-interface=wan`, sin flush de conntrack y sin regla de acceso al portal (los cuatro corregidos) |
| "Actualiza pero no carga a la RB" | Timeout del gateway en el push PPPoE síncrono, no un error de datos |
| `authentication failure (/system/ssh-exec; line 1)` | El CORE abrió la sesión y el router **rechazó la clave**: credenciales cambiadas, usuario de RouterOS limitado por `address=`, la IP ahora es de otro equipo, o una contraseña con `\` o `$` que llegaba deformada (las tres primeras se revisan; la cuarta se corrigió el 2026-09-22) |

---

### 6.5 Módulo Comercial (prospectos e instalaciones)

**Objetivo.** Acompañar al futuro cliente desde el interés hasta la instalación cobrada
y firmada.

**Flujo.**

```mermaid
stateDiagram-v2
    [*] --> interesado
    interesado --> agendado: se agenda instalación
    agendado --> instalado: instalación completada
    instalado --> convertido: se crea el cliente
    interesado --> rechazado
    agendado --> rechazado
    convertido --> [*]
```

La instalación registra costo, cargos adicionales (con ítems en JSON), descuento con motivo,
forma de pago y monto recibido; genera factura de tipo `installation`; guarda el acta en
JSON y las firmas del cliente y el técnico como imágenes en S3.

---

### 6.6 Módulo Soporte

**Objetivo.** Registrar y resolver incidencias, y cobrar lo que sea cobrable.

Ticket con categoría, prioridad, estado, cliente, staff asignado y **elemento de red
afectado** (`sectorial_id`). Los mensajes admiten la marca `is_internal`. Un ticket puede
generar facturas de tipo `service_charge`.

> **Detalle de permisos poco intuitivo:** **Instalaciones no tiene permiso propio**: todo el
> grupo Soporte (Tickets, Nuevo Ticket, Instalaciones, Estadísticas) se muestra con
> `view_support`. Quien pueda ver tickets puede ver instalaciones, y viceversa.
> Las operaciones de conversación y cargo exigen además fila en `staff_profile`.

---

### 6.7 Módulos de apoyo

| Módulo | Objetivo | Dependencias |
|---|---|---|
| **Inventario** | Equipos por serial/MAC, con stock, proveedor y sucursal | `BelongsToTenant`; importación masiva |
| **Gastos** | Registro de gastos operativos por categoría y beneficiario | Sin borrado físico: se anulan |
| **Plantillas de documentos** | HTML editable por tenant para factura, contrato y acta | `HTMLPurifier`, `PlaceholderResolver`, permiso propio |
| **Centro de ayuda** | Manual embebido por categorías y artículos | — |
| **Acciones masivas** | Importaciones, aprovisionamiento masivo, paneles de failover | `execute_mass_actions` |

---

## 7. Reglas de negocio no evidentes

Recopilación de decisiones que **no se deducen leyendo sólo el esquema** y que han causado
incidentes reales.

| # | Regla | Dónde vive |
|---|---|---|
| 1 | La facturación **se dirige por router**, no por tenant ni por cliente | `BillingService::generateMonthlyInvoices` |
| 2 | Se factura desde `user_services`, **no** desde `customer_profile.service_id` | `BillingService` |
| 3 | `is_courtesy` en el plan ⇒ el servicio queda en `gratis` ⇒ nunca se factura | `UserService::statusForPlan` |
| 4 | Una factura borrada **nunca se regenera** (lápida `suppressed`) | `BillingService::suppressRegeneration` |
| 5 | La política de primera factura tiene **dos ejes independientes** con cascada propia cliente → plan → router | `FirstInvoicePolicy::resolve` |
| 6 | El prorrateo **no cobra el día de instalación**: instalado el 20 de un mes de 30 ⇒ 10 días | `installationMonthCharge` |
| 7 | Los meses de cortesía son **posteriores** al de instalación y se emiten en **cero**, no se omiten | `chargeFor` |
| 8 | El método de control del router es **excluyente**; `ip_bindings` y `amarre` son aditivos | `resolveControlMode` |
| 9 | `customer_profile.status` es **booleano** | Comentario explícito en `BillingService` |
| 10 | `LIKE` es sensible a mayúsculas en PostgreSQL; hay que usar `ilike` por driver | Búsqueda de facturación |
| 11 | Los tests corren en **SQLite**: las migraciones deben evitar SQL exclusivo de PostgreSQL o protegerlo por driver | `tests/` |
| 12 | La IP es única **por router**, no por tenant | `CustomerProfileController` |
| 13 | El usuario PPPoE es único por router; sin ello RouterOS **sobrescribe en silencio** el secret de otro cliente | Índice parcial + `StoreCustomerRequest` |
| 14 | El correo de login se normaliza a ASCII; los nombres conservan tildes y ñ | `User::sanitizeEmail` |
| 15 | Un permiso nuevo **no llega solo** a los roles existentes: hay que ejecutar `permissions:sync` (o una migración de backfill) | `SyncRolePermissions` |
| 16 | El scope de tenant sobre `Role` puede anular el rol propio y producir un falso `403` | `CheckPermission`, `AuthController@login` |
| 17 | Los permisos efectivos son la **unión** de `role.permissions` y `users.permissions`; la unión sólo concede, nunca revoca | `User::effectivePermissions()` |
| 18 | `email_verified_at` **no está en `$fillable`**: `User::create()` lo descarta en silencio y el usuario nace sin verificar (login 403) | `User::$fillable` |
| 19 | En el grupo `api`, `SubstituteBindings` corre **antes** que el middleware de la ruta: un id inexistente da 404 antes de comprobar el permiso | `RouterController::destroy(Router $router)` |
| 20 | El modo de corte se compara con `CutType::matches()`, que normaliza tildes y mayúsculas: `'Corte Automatico'` sin tilde dejaba de cortar sin error | `CutType`, `OverdueSuspensionService` |
| 21 | Un **abono parcial cierra la factura** (`paid`, saldo 0) y el faltante viaja a la siguiente en `invoice_carryovers`. Efecto buscado: el cliente sale de mora y **se reconecta** aunque no haya pagado todo | `BillingService::carryOverShortfall` |
| 22 | Sólo la generación **mensual** absorbe arrastres; los cargos adicionales, las facturas manuales y los meses de cortesía **no** | `BillingService::applyPendingCarryoversTo` |
| 23 | Un arrastre ya `applied` **no se revierte** al anular el pago original: la deuda se queda en la factura que la cobró para no duplicarla | `revertPendingCarryoversOfPayment`, `markInvoiceUnpaid` |
| 24 | `invoices.invoice_type` guarda el **slug en texto**, no una FK a `invoice_types`: los tipos del sistema son globales (`tenant_id` NULL) y hay facturas anteriores al catálogo | `InvoiceType`, `Invoice::type()` |

---

## 8. Flujo completo del sistema

Recorrido de extremo a extremo: **desde que un prospecto llama hasta que su mora le corta
el servicio y su pago se lo devuelve.**

```mermaid
sequenceDiagram
    autonumber
    actor OP as Operador
    participant SPA as Vue SPA
    participant API as Laravel API
    participant DB as PostgreSQL
    participant SCH as Scheduler
    participant CORE as CORE MikroTik
    participant RB as RouterBoard
    actor CL as Cliente

    rect rgb(240,248,255)
    Note over OP,DB: FASE 1 — Captación
    OP->>SPA: Registra prospecto
    SPA->>API: POST /api/prospects
    API->>DB: prospects (status=interesado)
    OP->>SPA: Agenda instalación
    SPA->>API: POST /api/prospects/{id}/installations
    API->>DB: customer_installations (status=pendiente)
    end

    rect rgb(245,255,245)
    Note over OP,RB: FASE 2 — Instalación y alta
    OP->>SPA: Completa acta + firmas + cobro
    SPA->>API: PUT /sheet · POST /sign · PUT /billing
    API->>DB: sheet, firmas en S3, invoice tipo installation
    OP->>SPA: Crea el cliente
    SPA->>API: POST /api/customers/first-invoice-preview
    API-->>SPA: prorrateo + meses de cortesía
    SPA->>API: POST /api/customers
    API->>DB: users + customer_profile + user_services
    API->>CORE: SSH
    CORE->>RB: ssh-exec (queue / secret / hotspot / lease)
    RB-->>API: ok
    SPA->>API: POST /api/prospects/{id}/mark-converted
    end

    rect rgb(255,250,240)
    Note over SCH,CL: FASE 3 — Ciclo mensual
    SCH->>API: billing:generate-monthly (cada hora)
    API->>DB: gate por create_invoice day + time
    API->>DB: FirstInvoicePolicy → invoice + invoice_items
    API->>CL: correo / WhatsApp "factura creada"
    SCH->>API: billing:send-reminders
    API->>CL: recordatorio en payment_reminder day+time
    SCH->>API: billing:verify-monthly (06:00)
    API->>OP: alerta si algún router no facturó
    end

    rect rgb(255,245,245)
    Note over SCH,RB: FASE 4 — Mora y corte
    SCH->>API: billing:auto-cut (cada hora)
    API->>DB: ¿cut_day + cut_time y N facturas vencidas?
    API->>CORE: suspender
    CORE->>RB: address-list add + flush conntrack
    RB-->>DB: suspension_action_logs
    CL->>CL: navega sólo al portal de pago
    SCH->>API: billing:reconcile-suspensions
    SCH->>API: billing:verify-cuts (07:00)
    end

    rect rgb(245,245,255)
    Note over OP,RB: FASE 5 — Pago y reconexión
    CL->>OP: paga
    OP->>SPA: Registrar pago
    SPA->>API: POST /api/billing/payments
    API->>DB: payment + allocations (más antigua primero)
    API->>DB: excedente → credit_balance
    API->>API: reactivateIfCleared()
    API->>CORE: reconectar
    CORE->>RB: address-list remove
    RB-->>CL: servicio restablecido
    end
```

### Ciclo de vida de una factura

```mermaid
stateDiagram-v2
    [*] --> draft: creación manual
    [*] --> issued: generación mensual
    draft --> issued
    issued --> paid: pago total
    issued --> paid: abono parcial (carried_out > 0)
    issued --> overdue: vence sin pago
    overdue --> paid: pago total o abono parcial
    paid --> issued: mark-unpaid (revierte pagos)
    paid --> partial: mark-unpaid con arrastre ya cobrado en otra factura
    partial --> paid: se completa
    issued --> void: anulación
    issued --> [*]: DELETE → lápida suppressed
    paid --> [*]
```

> **`partial` ya casi no se ve.** Desde el arrastre de saldo, un abono que no cubre la
> factura la deja en `paid` con `carried_out > 0`. El estado `partial` sólo aparece al
> revertir un pago cuyo arrastre **ya** lo cobró otra factura: entonces la original
> vuelve a deber sólo la parte que el abono había cubierto.

---

## 9. Trazabilidad módulo → código → datos

| Módulo | Página SPA | Endpoint | Controlador | Servicio | Tablas |
|---|---|---|---|---|---|
| Clientes | `Customers`, `CustomerAdd/Edit` | `/api/customers*` | `CustomerProfileController` | `CustomerProvisioningService` | `users`, `customer_profile`, `user_services` |
| Mapa | `CustomerMap` | `/api/customers/map`, `/api/tenant/maps-config` | `CustomerProfileController`, `TenantController` | — | `customer_profile`, `tenant` |
| Prospectos | `Installations` | `/api/prospects*` | `ProspectController` | — | `prospects` |
| Instalaciones | `InstallationDetail` | `/api/installations*` | `CustomerInstallationController` | `InstallationBillingService` | `customer_installations`, `customer_documents`, `invoices` |
| Facturación | `Billing/*` | `/api/billing/*` | `BillingController` | `BillingService`, `FirstInvoicePolicy` | `billing`, `invoices`, `invoice_items`, `invoice_carryovers`, `payments`, `payment_allocations` |
| Tipos de factura | `Billing/InvoiceTypes` | `/api/billing/invoice-types*` | `InvoiceTypeController` | — | `invoice_types` |
| Servicios adicionales (catálogo) | `Billing/AdditionalCharges` → `billing/AdditionalServiceCatalog` | `/api/billing/additional-services*` | `AdditionalServiceController` | — | `additional_services` |
| Servicios adicionales (asignación) | `customer/CustomerAdditionalServices` | `/api/billing/customers/{customer}/additional-services*` | `CustomerAdditionalServiceController` | — | `customer_additional_services` |
| Cobranza | `MassActions` | `/api/billing/suspension-logs*` | `SuspensionActionLogController` | `OverdueSuspensionService`, `RouterProvisioningService` | `suspension_action_logs`, `cut_type` |
| Failover facturación | `MassActions` | `/api/billing/action-logs*` | `BillingActionLogController` | `BillingService` | `billing_action_logs` |
| Routers | `Routers`, `RouterAdd/Edit` | `/api/routers*` | `RouterController` | `VpnService`, `RouterApiService`, managers MikroTik | `router` |
| Tráfico | `Routers` | `/api/routers/{id}/traffic` | `RouterController` | `TrafficHistoryService` | `traffic_samples`, `traffic_daily` |
| Falla masiva | `Routers` | `/api/routers/{id}/outage*` | `RouterOutageController` | — | `router_outage_events` |
| Sectoriales / FTTH | `Sectorial`, `FiberTopology` | `/api/sectorials*` | `SectorialController` + anexos | — | `sectorial`, `sectorial_history/note/photo` |
| Planes | `PlanList/Create/Edit` | `/api/plans*` | `PlanController` | `PppProfileManager`, `HotspotManager`, `PcqManager` | `service_plan`, `type_plans` |
| Soporte | `Support*` | `/api/support*` | `SupportTicketController` | — | `support_ticket`, `_message`, `_attachment`, `invoices` |
| Inventario | `Inventory`, `StockList`… | `/api/inventory*` | `InventoryDevice/Stock/Provider/BranchController` | — | `inventory_*` |
| Gastos | `Expenses` | `/api/expenses*` | `ExpenseController` | — | `expenses`, `expense_categories` |
| Personal / Roles | `Staff`, `RolesManagement` | `/api/staff*`, `/api/roles*` | `UserController`, `RoleController` | — | `users`, `staff_profile`, `role` |
| Empresa | `Settings` | `/api/tenants*`, `/api/document-templates*` | `TenantController`, `DocumentTemplateController` | `Templates/*` | `tenant`, `document_templates` |
| Acciones masivas | `MassActions` | `/api/import/*` | `ImportController` | `UnifiedImport` y afines | Múltiples |

---

## 10. Registro de decisiones técnicas

Decisiones deliberadas cuya justificación está documentada en el propio código.

| Decisión | Justificación registrada |
|---|---|
| El `tenant_id` se deriva **sólo** del usuario autenticado | Mitigación OWASP A01/A04 — el query param permitía fuga entre tenants |
| `BulkProvisionRun` **sin** global scope de tenant | Los jobs en cola corren sin sesión; el filtrado se hace explícito en el controlador |
| El rol propio se carga con `withoutGlobalScope('tenant')` | Un desajuste de `tenant_id` anulaba el rol y producía un falso 403 |
| `GET /api/roles` abierto a cualquier autenticado | Los desplegables de personal lo necesitan; la escritura sigue protegida |
| `manage_document_templates` separado de `manage_tenant` | Un rol creado para "cambiar el teléfono" no debe poder reescribir cláusulas de contrato |
| Sin `->where()` en la ruta `{type}` de plantillas | Un tipo inválido debe llegar al controlador y devolver 404 JSON, no caer en el catch-all de la SPA |
| Las columnas `*_encrypted` **no** llevan cast `encrypted` | La migración copió texto plano con SQL crudo; el cast lanzaba `DecryptException` en toda lectura |
| `config/database.php` omite `url` en la conexión `sqlite` | `ConfigurationUrlParser` mezcla `DB_URL` en **cualquier** conexión: los tests podían acabar escribiendo en la base real |
| `withoutOverlapping` en las tareas horarias | Una ejecución larga no debe apilarse con el siguiente tick |
| El corte usa `drop` incondicional en `chain=forward` | Funciona con cualquier topología: mono-WAN, multi-WAN, PCC, failover, PPPoE upstream |
| Backoff de cortes más agresivo (30 min) que el de facturación (2 h) | Un corte sin aplicar es fuga de ingreso directa |
| El aprovisionamiento es asíncrono **también en el alta individual y en el botón "Aprovisionar"**, no sólo en el masivo | Cada cliente tarda 17–34 s por el doble salto SSH; el síncrono provocaba timeout del gateway. El alta persiste el cliente de forma síncrona y encola sólo el tramo que toca RouterOS (`startAsyncProvision`, run dedicado con `total=1`), así que un fallo de cola nunca se reporta como fallo de creación |
| Las fotos de instalación se suben **de una en una** y comprimidas | Varias fotos juntas producían `413`/`504` sin JSON en el gateway |
| Los importadores no consultan por fila | Con 200 filas se alcanzaba el `504` del gateway |
| El transporte VPN es **por router**, no global (`router.vpn_transport`) | WireGuard existe desde RouterOS 7.1 y en v6 no lo hay: los dos transportes conviven de forma permanente |
| Ante un firmware ilegible se elige **L2TP**, no WireGuard | L2TP funciona en las dos ramas; emitir un script WireGuard a un v6 lo deja sin túnel |
| Las claves WireGuard las acuña **ISPWatch** (phpseclib X25519), no el router | Leer la clave pública del equipo exigiría un túnel previo, y un router recién instalado no tiene ninguno |
| El `listen-port` WireGuard del cliente se **busca libre** en tiempo de ejecución | 13231 es el default de RouterOS y lo ocupa el Back To Home VPN; al chocar, la interfaz queda deshabilitada. Como el cliente disca, el puerto local es indiferente |
| Las reglas `ISPWatch-CORE-no-nat` / `-no-mark` son **obligatorias** en el script L2TP | Con multi-WAN el IKE y los datos salen por IPs públicas distintas y el CORE rechaza el L2TP; en v6 es la única defensa posible |
| `wg_public_key` **no** lleva cast `encrypted` (`wg_private_key` sí) | Se compara contra los peers registrados en el CORE, y un valor cifrado no es consultable en SQL |
| `RouterEndpointResolver` no consulta `/ppp active` para routers WireGuard | No aparecen ahí: el "no encontrado" se confundiría con un túnel caído. En WireGuard la IP de overlay es fija por diseño |
| El sanitizer de plantillas corre **antes** de sustituir placeholders, no después | `TemplateSanitizer`/`AdvancedTemplateSanitizer` no saben qué es un placeholder — `{{token}}` es texto inerte para HTMLPurifier. Sanitizar después de insertar el HTML de bloque (tabla, fotos) lo destruiría, porque ese HTML necesita tags (`<img>`, `colspan`) prohibidos en el allowlist del tenant |
| Los placeholders de bloque se sustituyen vía marcador opaco + `DOMDocument`, nunca `str_replace` directo | Un tenant podría poner el token dentro de un atributo HTML (`title="{{factura.tabla_items}}"`); insertar HTML real ahí corrompería el atributo. El marcador sólo se expande si un recorrido de nodos de texto lo encuentra — un atributo no es un nodo de texto navegable, así que es estructuralmente imposible que se expanda ahí |
| Un marcador de bloque repetido reutiliza el **mismo** marcador (no uno por ocurrencia) | Consistencia con cómo ya se comportaban los placeholders escalares (mismo token = mismo valor en todas sus apariciones) |
| `PlaceholderResolver::apply()` escapa con `htmlspecialchars()` en vez de depender de una pasada de sanitización posterior | Una segunda pasada de sanitización después de insertar bloques destruiría el HTML de confianza (`<img>` de fotos/firmas). Escapar en el momento de sustituir da la misma garantía sin ese conflicto |
| Un placeholder desconocido, con typo, o de **otro tipo de documento** se blanquea a `''`, no queda visible | Regla ya establecida desde la Fase 1 (`{{no.existe}} → ''`): un typo nunca debe romper el render. Sigue vigente — lo que cambió el 2026-08-06 es que además se **avisa** (`TemplateDiagnostics`), no que se deje de blanquear |
| `X-Template-Warnings` cubre **dos** fuentes distintas: bloques huérfanos (post-render) y diagnóstico del borrador crudo (pre-render) | Un bloque huérfano sólo se sabe después de renderizar (`BlockMarkerInjector`); un marcador ajeno o de otro tipo ni siquiera llega a generar un marcador, así que hay que detectarlo inspeccionando el HTML antes. Se unifican en un solo canal para que el editor tenga un único lugar donde mirar |
| Las equivalencias con marcadores de otros sistemas **no** se traducen automáticamente | La plantilla guardada diría una cosa y el PDF imprimiría otra; y una equivalencia puede no aplicar (`fecha_instalacion` = fecha de firma en contrato, fecha de la orden en instalación). Se avisa y se sugiere; el reemplazo lo hace el humano |
| El diagnóstico se topa en 12 hallazgos y va ordenado por severidad | Viaja en una cabecera HTTP: una plantilla migrada entera pasa del límite del proxy (8 KB en nginx) y el navegador se queda sin el PDF. Ordenar antes de topar garantiza que lo que se pierde sea lo cosmético |
| `cerdic/css-tidy` es dependencia de **producción**, no `--dev` | El modo avanzado lo necesita en tiempo de ejecución (`Filter.ExtractStyleBlocks`), no sólo para el spike de prueba que lo introdujo originalmente |
| El modo avanzado nunca activa `CSS.Trusted` ni `HTML.Trusted`, aunque el CSS permitido sea "amplio" | `CSS.Trusted` habilitaría `position`/`top`/`left`/`right`/`bottom`/`z-index` (overlays que ocultan/falsifican contenido en un documento fiscal); `HTML.Trusted` habilitaría `<script>`. Ninguno de los dos es necesario para lo que se pidió ("CSS amplio, excepto url()") |
| Ninguna propiedad CSS que sólo tenga sentido con `url()` está en el allowlist del modo avanzado (`background-image`, `background` shorthand, `list-style-image`) | Así `url()` queda excluido por diseño del allowlist, no sólo por el filtro de esquema de `URI.AllowedSchemes` — defensa en profundidad, no una sola capa |
| `<html>`/`<head>`/`<body>` del tenant en modo avanzado no se validan como tags permitidos | HTMLPurifier no está diseñado para sanear documentos completos, sólo contenido de body. Se descartan y el documento final se reconstruye con un esqueleto propio (`AdvancedTemplateSanitizer::sanitizeParts()`), inyectando ahí el `<style>` ya limpiado por `Filter.ExtractStyleBlocks` |
| `config/dompdf.php` se publicó y `enable_remote` quedó hardcodeado en `false`, no vía `env()` | El contenido de plantillas de tenant se renderiza con esta misma instancia de dompdf; no debe depender de un default del paquete que podría cambiar en una futura versión |
| `AdvancedTemplateSanitizer` habilita `id`/`style` en **todos** los tags del allowlist, y `Attr.EnableID=true` (auditoría 2026-08-03) | Diagnóstico sobre 2 plantillas reales exportadas de WispHub (contrato + hoja de instalación) mostró `<div style="page-break-before:always">` perdiendo `style` (sólo lo tenían div/span/td/th) y `#clausulas{...}` en `<style>` sin efecto porque el `id` correspondiente se descartaba en silencio. Verificado empíricamente vía tinker antes de activar: `Attr.EnableID` valida sintaxis y fuerza unicidad, no es un bypass; el riesgo típico del flag (colisión con la página anfitriona) no aplica porque la salida es siempre un PDF standalone |
| `{{empresa.logo}}` es un placeholder de **bloque**, no escalar, y rompe la invariante previa de "contrato sin bloques" | Una imagen no puede ser un placeholder escalar (texto plano escapado); se agregó a los 3 tipos de documento porque no hay razón de negocio para excluir logo del contrato — antes sólo instalación/factura tenían bloques |
| El logo se resuelve a una ruta **local** en disco (`public_path('storage/'.$tenant->logo)`), nunca una URL | Mismo patrón ya probado en `invoice_shell.blade.php`; más seguro que una URL (cero fetch de red, inmune a `enable_remote`) y sin riesgo de path traversal porque la ruta la construye el servidor, el tenant sólo escribe el token |
| `BlockPlaceholderResolver::resolveLogo()` normaliza `\` a `/` en la ruta antes de renderizar el partial | El serializador de libxml usado por `BlockMarkerInjector::spliceIntoDom()` (`DOMDocument::saveHTML()`) percent-codifica el backslash en atributos URI (`src`) — invisible en producción (Linux), pero rompe la ruta en un dev local Windows. Detectado al escribir el test end-to-end de este bloque, no era un supuesto de diseño previo |
| Una plantilla guardada **antes** de habilitar `Attr.EnableID` no recupera automáticamente sus `id` | La sanitización corre una sola vez, al guardar (`DocumentTemplateController::update()` persiste el HTML ya saneado, no el original) — un cliente con plantillas ya guardadas debe volver a pegar/guardar su HTML original para que sobrevivan los `id` |
| La corrupción de encoding (`Ã³` etc.) observada en las plantillas de prueba del usuario **no** la introduce `AdvancedTemplateSanitizer` | Verificado empíricamente: texto UTF-8 con tildes bien codificado sobrevive intacto a través del sanitizer real. La causa más probable es el origen del archivo `.txt` (exportación/copiado desde WispHub), no el pipeline de ISPwatch |
| **Incidente 2026-08-04**: el logo del tenant se veía "roto" en Configuración → Plantillas | Causa raíz confirmada en disco: `public/storage` era un directorio real, no el symlink de `storage:link` — creado como efecto colateral de los tests de `empresa.logo` del día anterior, que hacían `mkdir()` manual bajo `public_path('storage/...')` en un entorno donde el symlink todavía no existía (ver trampa #22 en `MANUAL_DESARROLLADOR.md`). El logo ya subido seguía intacto en `storage/app/public/tenant_logos/`, sólo era inalcanzable por la ruta pública. Corregido con `rm` del directorio real + `php artisan storage:link`, y los tests reescritos para no volver a causarlo |
| `loadTenantBranding()` en `DocumentTemplatesSection.vue` ahora reporta el error en vez de fallar en silencio | El `catch` vacío original hacía indistinguible "el GET falló" de "nunca se guardó nada" — el usuario reportó exactamente ese síntoma (color/pie de página vueltos a los valores por defecto en cada reingreso) sin ningún rastro para diagnosticarlo. El guardado (`PUT /tenant/config`) se verificó correcto de punta a punta (controlador → modelo → DB → GET), así que el defecto está en la visibilidad del fallo de carga, no en la persistencia — ahora con un toast/`console.error` que la expone |
| **Causa raíz real del "reseteo" de marca (2026-08-04):** `google_maps_api_key` (campo `encrypted`, ajeno a branding) no se puede desencriptar con la `APP_KEY` de este `.env` local — `TenantController::show()` tumbaba con 500 **todo** el payload del tenant por un campo sin relación alguna con lo que el usuario estaba editando | Reproducido fuera del navegador (mismo usuario, mismo middleware, vía el HTTP Kernel directo) para obtener el mensaje real: `DecryptException: The MAC is invalid`. Verificado que no es exclusivo de este campo (`Router.password_rb`, `wg_private_key`, `CustomerProfile.pppoe_password` fallan igual) ni del schema `ispwatch_dev` (falla igual apuntando a `public`, sólo lectura) — ver `MEJORAS_RECOMENDADAS.md` P-6 para la hipótesis de por qué (APP_KEY distinta por entorno, no necesariamente un incidente de producción) |
| `TenantController::safeGoogleMapsApiKey()` aísla el único campo `encrypted` que se lee fuera de un flujo que ya espera desencriptar (routers, VPN) | Un campo sin relación con el resto del payload no debe poder tumbar `show()`/`mapsConfig()` completos; degrada a `null` + `Log::warning`, nunca deja el `DecryptException` sin capturar |
| `{{contrato.firma_cliente}}` agregado como 2° placeholder de bloque de contrato (auditoría 2026-08-04) | Descubierto al preparar y probar end-to-end un HTML real de un cliente (WispHub) contra el modo avanzado: la firma capturada por `CustomerDocumentController::signContract()` nunca llegaba al PDF en modo avanzado porque no hay shell fijo que la imprima fuera de `body_html` — a diferencia de modo seguro. `BlockPlaceholderResolver::forContract()` ahora acepta `?string $signature` |
| `BlockMarkerInjector::replaceMarkersInTextNode()` salta `insertBefore()` cuando el fragmento del bloque es `''` | `insertBefore()` con un `DocumentFragment` sin hijos dispara un warning de PHP ("Document Fragment is empty") — inofensivo (el bloque igual queda vacío, como se espera) pero ruidoso en logs; ningún test end-to-end previo había ejercitado un bloque presente-pero-vacío hasta probar un HTML real completo |
| `AdvancedTemplateSanitizer::fixDompdfPaginationQuirks()` retira `page-break-before` del primer elemento y las alturas fijas de la familia `<table>` (auditoría 2026-08-04) | Diagnóstico por variantes controladas sobre un contrato real (una sola variable a la vez): quitar los saltos de página, la tabla más ancha que la hoja o los `<div>` anidados **no cambiaba nada**; quitar sólo las alturas llevaba el PDF de 8 páginas con 3 en blanco a 7 con 1. Se limita a `<table>`/`<tr>`/`<td>`/`<th>`: en `<img>`/`<div>` la altura es legítima y no causa el problema. Ambas correcciones van en UNA pasada de DOM para no parsear dos veces |
| **NO** se automatiza la conversión de celdas de tabla sobredimensionadas a `<div>`, pese a ser la causa de la última página en blanco | dompdf no parte un `<td>` entre páginas: lo empuja entero y **recorta lo que no cabe en silencio** (medido: 15.847 → 17.682 caracteres al convertir ese bloque a `<div>`, con el texto fuente verificado idéntico — se estaban perdiendo ~1.800 caracteres de texto legal). Saber si desbordará exige renderizar primero, y convertir tablas a divs a ciegas alteraría el diseño de plantillas que hoy funcionan. Se corrige en la plantilla y se documenta; ver `MEJORAS_RECOMENDADAS.md` P-8 |
| Lección de método (2026-08-04): dos mediciones erróneas se colaron antes de llegar a la causa real | (1) Contar páginas vacías partiendo la salida de `pdftotext` por `\f` con `awk` daba un desfase — lo correcto es `pdftotext -f N -l N` página por página. (2) Un experimento de conversión con `str_replace` coincidió 3 veces en vez de 1 y destruyó el 34% del contenido, invalidando su resultado. Desde entonces, toda transformación estructural de prueba **verifica que el texto plano sea idéntico antes y después** antes de creerle al conteo de páginas |
| **`customer_profile.notify_invoice`** (2026-08-05) es un flag **separado** de `exclude_from_billing`, no una reutilización | `exclude_from_billing` saca al cliente de la generación misma (filtrado en las queries del ciclo mensual, recordatorios y corte); el pedido era "seguir facturando y calculando mora igual, sólo silenciar el aviso". Mezclar ambas semánticas en una columna habría hecho imposible pedir "factúrame pero no me avises" sin tocar la lógica de generación/mora/suspensión |
| El guard de `notify_invoice` vive **dentro** de `BillingService::notifyInvoiceCreated()` (tras la factura ya creada), no en `createMonthlyInvoiceFor()` | La creación de la factura y el envío de notificación ya estaban desacoplados por un `try/catch` (un fallo de notificación no revierte la factura); el guard nuevo es una condición más en ese mismo punto de salida, sin tocar el flujo de generación |
| `PaymentReminderService::sendDueReminders()` filtra `notify_invoice=true` en la **query** de selección de perfiles, no dentro del loop de envío | Sigue el mismo patrón ya usado ahí para `exclude_from_billing`: más barato excluir en SQL que iterar y descartar, y mantiene un único lugar por leer para saber quién entra al recordatorio |
| `PaymentReminderController::sendReminder()` (envío manual de un agente desde la ficha de una factura puntual) **no** respeta `notify_invoice` | Es una decisión explícita de un humano en el momento, distinta del envío automático que el flag está pensado para silenciar; se documenta como excepción intencional, no como deuda pendiente |
| **La excepción anterior NO se extiende a `sendBulkReminders()`** (corregido el 2026-09-23, § 73) | El masivo no es una decisión por cliente: el operador marca casillas en el listado —o «seleccionar todo»— y dispara sobre el lote. Heredaba la exención sólo porque estaba implementado llamando a `sendReminder()` en un bucle, no porque se hubiera decidido. Ahora comprueba `notify_invoice` y `exclude_from_billing` antes de cada envío y devuelve el omitido como `skipped`, nunca como `failed` |
| **Auditoría de Finanzas (2026-08-05)**: el debounce que faltaba en `InvoicesList.vue` se trató como **bug de correctitud**, no como optimización | Sin `requestId`, dos respuestas del buscador pueden llegar desordenadas y la lenta pinta resultados obsoletos sobre los recientes — el usuario ve datos viejos indistinguibles de los correctos. `PaymentsList.vue` ya tenía resuelto el patrón completo (debounce 400 ms + guard + `refreshing` en vez de vaciar la tabla); se copió literal en vez de inventar una variante |
| Gastos: la búsqueda usa las macros `whereLike`/`orWhereLike`, nunca `LIKE` ni `ilike` a pelo | `LIKE` distingue mayúsculas en PostgreSQL pero no en SQLite: escrito a mano pasa los tests y falla en producción (ya ocurrió en la búsqueda de Facturación, ver `SearchMacrosServiceProvider`). El test lo deja explícito buscando "arriendo" contra un registro guardado como "Arriendo" |
| Los índices nuevos son `(tenant_id, issue_date)` y `(tenant_id, expense_date)`, pese a que ya existían índices sobre esas tablas | Ninguno cubría el acceso real del listado —filtrar por tenant **y** ordenar por fecha a la vez—: `invoices_tenant_period_idx` es sobre `period_start` (el filtro por período, no el orden por emisión) y en `expenses` los tres índices eran de una sola columna |
| **Gastos NO se paginó en la Fase 1, a propósito** | `Expenses.vue` calcula "Total del período filtrado" y el desglose por categoría en el cliente, sumando el array completo. Paginar sin mover esos agregados al servidor haría que las tarjetas sumen sólo la página visible y sigan rotuladas como total del período: un importe incorrecto mostrado con la misma confianza que uno correcto. Paginación y agregados server-side son una unidad indivisible — ver P-9 en `MEJORAS_RECOMENDADAS.md` |
| **Fase 2 (2026-08-05)**: el `summary` de gastos viaja en la **misma respuesta** que la página, no en un endpoint `/expenses/summary` aparte | Un endpoint separado obliga al cliente a mandar los mismos filtros dos veces y a mantenerlos sincronizados; en cuanto diverjan, la pantalla muestra un total que no corresponde a la lista que hay debajo — y nada lo delataría. En la misma respuesta eso es estructuralmente imposible |
| Los gastos anulados se excluyen del `summary` **aunque el filtro de estado no los excluya** | Es exactamente la regla que ya aplicaba la vista (`activeItems` = `status !== 'anulado'`) antes de mover el cálculo al servidor. Se conservó al pie de la letra: cambiar la semántica del total mientras se cambiaba dónde se calcula habría sido un segundo cambio invisible, imposible de atribuir si el número se veía raro |
| El listado de gastos ordena por `(expense_date desc, id desc)`, no sólo por fecha | `expense_date` es una fecha sin hora y se repite muchísimo (varios gastos el mismo día). Sin desempate estable, dos páginas consecutivas pueden repetir u omitir el mismo gasto — mismo problema que ya se había resuelto en el listado de recaudos |
| El desglose por categoría va por `toBase()` y resuelve "Sin categoría" en PHP, no con `COALESCE` en SQL | `toBase()` evita hidratar modelos y disparar los eager loads del listado en lo que es una agregación. El `COALESCE` se evitó para no depender de cómo agrupa cada motor una columna nula: agrupar por `expense_categories.name` y mapear el `null` después se comporta igual en PostgreSQL y en SQLite |
| **Fase 3 (2026-08-05)**: Facturación y Recaudos reutilizan la convención `summary` de Gastos en vez de inventar la suya | Tres listados financieros con tres formas distintas de devolver totales es deuda garantizada. La convención quedó fijada en la Fase 2 precisamente para esto: clave `summary`, en la misma respuesta que la página, calculada en SQL sobre el filtro completo |
| Las facturas `void`/`cancelled` se excluyen del `summary`, pero los recaudos **no** excluyen ningún estado | No es una inconsistencia: se verificó contra la base y el código. Las facturas sí tienen anulación (`VoidCourtesyInvoices` escribe `status = 'void'`, y la UI y `BillingService` tratan `void`/`cancelled` como no cobrables). Los pagos, en cambio, **sólo existen como `completed`**: no hay anulación, se eliminan con `deletePayment`, que revierte las asignaciones. Excluir estados en recaudos habría sido simetría cosmética sin nada que excluir |
| **Fase 6 (2026-08-05)**: Servicios Adicionales **no** recibió un listado propio; se le dio un enlace a Facturación ya filtrada por tipo | Un cargo adicional *es* una factura (`storeAdditionalCharge` crea un `Invoice` con su `invoice_type`). Un listado paralelo habría duplicado tabla, filtros, totales y exportación para un subconjunto de los mismos datos, y esas dos copias divergirían — el mismo razonamiento que mantuvo el `summary` dentro de la respuesta del listado (Fase 2) y los filtros del export compartidos con los del listado (Fase 4). Así el historial hereda gratis todo lo construido en las fases anteriores |
| Los filtros de Facturación se leen de la URL **una sola vez**, al construir la vista, y no con un `watch` sobre `route.query` | Aplicarlos después del montaje dispararía el `watch` de filtros y con él una segunda petición inmediata a un listado que acaba de cargar. Inicializar el `ref` desde `route.query` deja una única consulta |
| El enlace fuerza `period: ''` en vez de dejar el mes por defecto | El filtro de mes nace en el mes actual. Si el enlace lo respetara, un cargo generado el mes pasado no aparecería y la pantalla diría "No se encontraron facturas" justo al llegar desde "Ver cargos generados" — el peor momento posible para un vacío que parece un error |
| **Fase 5 · ajustes (2026-08-05)**: "A nombre de quién" (gastos) filtra por **ausencia de `customer_profile`**, no por presencia de `staff_profile` | El desplegable mezclaba clientes y personal, así que se podía dejar un gasto a nombre de un cliente. Lo obvio era filtrar por `staff_profile`, pero se consultó la base antes de escribirlo: esa tabla tiene **0 filas** frente a 214 perfiles de cliente, así que ese filtro habría dejado el desplegable vacío — peor que el defecto original. El filtro va como `?staff=1` opcional para no cambiar el contrato de los otros consumidores (inventario) |
| Las fechas se recortan con `slice(0, 10)` en vez de pasarlas por `new Date()` | El API entrega `expense_date` como ISO completo (`2026-08-06T00:00:00.000000Z`). Convertirlo con `new Date()` y formatear en local **resta un día** en cualquier huso al oeste de UTC: en Colombia (UTC-5) el gasto del 6 de agosto se mostraba como 5 de agosto. Se trabaja siempre con la parte de fecha como texto |
| El modal de edición de un gasto también recibía la fecha en ISO completo | `<input type="date">` sólo acepta `YYYY-MM-DD`: con el ISO completo el campo aparecía **vacío** al abrir "Editar". Se detectó al arreglar el formato de la tabla; era un defecto silencioso, no una consecuencia del cambio |
| Se creó `MonthPicker.vue` en vez de estilar el `<input type="month">` de Facturación | El desplegable del input nativo lo dibuja el navegador: no se puede estilar, sale en inglés ("August 2026", "This month") y en modo oscuro aparece con fondo claro. En la pantalla donde el mes es el filtro principal, eso no se podía dejar. `DatePicker` ganó una prop `accent` (azul por defecto, esmeralda en Finanzas) para no alterar las pantallas que ya lo usaban |
| Los minifiltros de fecha de la cabecera de Recaudos **siguen siendo inputs nativos**, con CSS global | Están dentro de un contenedor con `overflow-x-auto`: un desplegable posicionado en absoluto se recortaría con el scroll horizontal de la tabla. Se les aplica `color-scheme` (única forma de que el calendario del navegador se dibuje en oscuro) y `accent-color`; el resto de los formularios sí usa el componente |
| **Fase 5 (2026-08-05)**: la consistencia visual se resolvió con **componentes compartidos** (`ui/PageHeader`, `ui/StatCard`), no replicando el mismo marcado en cada vista | El hallazgo de la auditoría era precisamente que había tres lenguajes visuales en el mismo submenú porque cada pantalla se había escrito por su cuenta. Copiar un encabezado bonito siete veces habría reproducido el problema con mejor aspecto: al primer retoque vuelven a divergir. Los 7 módulos de Finanzas consumen hoy el mismo `PageHeader` |
| `ui/PageHeader.vue` se reescribió en vez de crear un componente nuevo | Ya existía, junto a `SearchBar`, `StatusBadge` y `LoadingSkeleton`, pero **ninguna vista del proyecto lo usaba** (verificado con una búsqueda global): era andamiaje muerto de un intento anterior. Reescribirlo era riesgo cero y evita dejar dos componentes con el mismo nombre y distinto criterio |
| El acento esmeralda se aplicó al *chrome*, nunca a los colores que codifican datos | Se conservaron intactos `INVOICE_TYPE_COLORS` (etiqueta por tipo de factura), `METHOD_COLORS` (forma de pago) y la paleta de estados (`paid` esmeralda, `overdue` rosa, `issued` azul…). Teñir esos de esmeralda habría hecho la sección más uniforme y **menos legible**: son información, no decoración. La regla queda: esmeralda = identidad de sección y acción primaria; rosa = deuda; ámbar = parcial; pizarra = dato neutro |
| Los importes usan `tabular-nums` | Con cifras proporcionales, una columna de montos queda desalineada y comparar de un vistazo cuesta más. Es la única decisión tipográfica de la fase, y responde al trabajo real de estas pantallas (leer y comparar dinero), no al gusto |
| Se unificaron también `RegisterPayment`, `InvoiceDetail` e `InvoiceEdit`, que no estaban en el alcance nombrado | Son el destino directo de los botones primarios de Facturación y Recaudos: dejarlas en índigo significaba que pulsar "Registrar pago" desde una pantalla esmeralda aterrizaba en una índigo. La consistencia pedida se rompía justo en el clic |
| **Fase 4 (2026-08-05)**: los tres exports comparten el constructor de consulta con su listado (`filteredInvoicesQuery`, `filteredPaymentsQuery`, `filteredExpensesQuery`), en vez de duplicar los filtros | Es el mismo riesgo que motivó poner el `summary` dentro de la respuesta del listado: dos copias de la misma lógica de filtrado divergen tarde o temprano, y un CSV que ya no corresponde a lo que el usuario vio en pantalla es indistinguible de uno correcto. La extracción se hizo **antes** de escribir la exportación, no después |
| El CSV usa `;`, BOM UTF-8 e importes con coma decimal, en vez de un CSV RFC "limpio" con comas | El destino real de estos archivos es Excel en un equipo con configuración regional de Colombia. Con comas, Excel es-CO apelmaza todo en una columna; sin BOM, las tildes salen como `Ã±`; y `50000.00` se lee como texto y no suma. Un CSV formalmente correcto que el contador no puede usar no sirve de nada |
| La exportación va por `lazy(500)` y `StreamedResponse`, no por `get()` | El export cubre todo el filtro por decisión de producto, así que puede ser mucho mayor que cualquier respuesta normal del listado. `lazy()` (y no `cursor()`) porque recorre en lotes aplicando los eager loads por lote: con `cursor()` cada relación dispararía una consulta por fila |
| El CSV de gastos incluye los anulados; el de facturas los lista pero no los suma | No es incoherencia: son cosas distintas. El CSV es un **registro** de lo que pasó —esconder los anulados ocultaría las correcciones—, mientras que `summary` es **dinero**, y ahí un anulado no cuenta. Quien quiera sólo los vigentes filtra por estado antes de exportar, y el archivo respeta ese filtro |
| El listado de facturas también recibió desempate por `id` | Toda la facturación mensual comparte `issue_date`, así que el problema es aún más agudo que en gastos: sin desempate, dos páginas consecutivas pueden repetir u omitir facturas del mismo lote mensual |
| **Servicios adicionales — Fase 1 (2026-08-05)**: se creó un catálogo (`additional_services`) + asignaciones (`customer_additional_services`) en vez de reutilizar `user_services` | `user_services` es el contrato del plan de internet y apunta a `service_plan`; además la facturación toma sólo el **primer** servicio activo del cliente (`->first()`), así que colgar de ahí los adicionales o los volvía invisibles o cambiaba el plan facturado. Son dos conceptos distintos que comparten la palabra "servicio" |
| `customer_additional_services.customer_id` apunta a `users.id`, no a `customer_profile.id` | Es la misma llave que `invoices.customer_id`: el cobro mensual no tiene que traducir entre dos identificadores del mismo cliente en el punto más delicado del flujo |
| El precio de la asignación es **nullable**: `null` sigue al catálogo, con valor queda congelado | Sin esa distinción, subir el precio de lista o se lo cambia a 200 clientes de golpe o no se lo cambia a nadie nunca. El caso real —"a este cliente se lo dejamos al precio viejo"— no tenía forma de expresarse |
| La idempotencia del cobro se **deriva** de `invoice_items.customer_additional_service_id`, no de un "último periodo cobrado" en la asignación | Con un contador, si un administrador borra la factura del mes (flujo que ya existe y deja lápida en `billing_action_logs`), el contador queda adelantado y ese periodo **no se cobra nunca**. Derivándolo de los ítems, borrar la factura libera el periodo solo |
| `charge_on_courtesy_month` por defecto **true**, y `proration_mode` por defecto **`full`** (los planes usan `none`) | La promoción que se vende es "N meses de internet gratis", no "N meses de equipos gratis", y el equipo cuesta plata cada mes. Y un adicional suele ser algo físico ya entregado: `full` es el único modo cuyo monto el operador predice sin hacer cuentas, y `starts_at` ya permite empezar el mes siguiente |
| `proration_mode` reutiliza `Billing::FIRST_INVOICE_MODES` en vez de definir su propia lista | Mismas palabras y mismo significado que la política de primera factura de los planes: el operador no aprende dos idiomas para la misma decisión. Un test (`el_vocabulario_de_prorrateo_es_el_mismo_que_el_de_los_planes`) impide que las dos listas se separen |
| Los defaults de `CustomerAdditionalService` se repiten en `protected $attributes` | El default de la migración protege la **fila**, no el **objeto**: una instancia recién creada traía `is_active` y `quantity` en `null`. Lo cazó un test de esta fase, pero el daño real habría sido en el cobro — `unit_price * null` = cargo en cero, sin error. Ver trampa #29 del manual del desarrollador |
| La FK de `invoice_items` se crea sólo en PostgreSQL | SQLite (los tests corren en `:memory:`) no admite agregar una `FOREIGN KEY` a una tabla existente. La columna sí existe en ambos, que es lo que el código y los tests necesitan |
| **Servicios adicionales — Fase 2 (2026-08-05)**: el catálogo vive como pestaña de la pantalla existente (`/billing/additional-charges`), no como ruta nueva | Lo recurrente y lo puntual son cosas distintas y se gestionan distinto, pero para el operador ambas son "servicios adicionales": separarlas en dos entradas del menú obligaría a recordar cuál es cuál. Mantener la ruta además no rompe los enlaces del `Sidebar`, del router ni el "Volver a facturación" de Facturación |
| El catálogo es la pestaña por defecto, no el cargo puntual | Es el propósito principal del módulo a partir de ahora — lo que se cobra mes a mes — y coincide con el nombre de la entrada del menú. El cargo puntual sigue existiendo íntegro, a un clic |
| Sin guardas `can(...)` en el frontend del catálogo | Todo el grupo de rutas va bajo `permission:view_billing` y **no existe un `edit_billing`**: una guarda con ese nombre habría escondido el botón de "Nuevo servicio" para *todos* los usuarios. Se sigue el patrón de `InvoiceTypes` y `PaymentMethods`, que tampoco guardan en el front porque llegar a la pantalla ya implica el permiso |
| Un servicio con asignaciones **no se puede borrar** (422), sólo desactivar — y cuenta también las asignaciones dadas de baja | Los ítems de factura apuntan a la asignación y la asignación a este servicio: borrarlo dejaría sin explicación facturas ya emitidas. Se cuentan también las inactivas porque una asignación dada de baja **ya cobró** en meses anteriores. Mismo criterio que `InvoiceTypeController::destroy` con los tipos ya usados |
| Nombre único por tenant, sin distinguir mayúsculas, con `lower()` y no con la macro `whereLike` | Dos "Alquiler de router extra" en el desplegable de asignación son indistinguibles para quien asigna. `whereLike` no sirve aquí: añade comodines y compara "contiene", cuando hace falta igualdad exacta. `lower()` existe igual en PostgreSQL y en SQLite |
| `update` valida con `sometimes|required` en vez de `required` | Un PUT parcial (por ejemplo, sólo `is_active` desde la tarjeta) no debe resucitar los defaults y cambiarle en silencio el modo de prorrateo o la regla de cortesía a un servicio que ya se le está cobrando a clientes |
| **Servicios adicionales — Fase 3 (2026-08-05)**: las cuatro rutas de asignación van anidadas bajo el cliente (`/billing/customers/{customer}/additional-services/{id}`), incluidas `PUT` y `DELETE` | El ámbito viaja siempre en la URL y el controlador comprueba que la asignación sea **de ese cliente**. Con `PUT /billing/customer-additional-services/{id}` a secas, un id válido serviría para editar la asignación de cualquier otro cliente de la misma empresa: el scope de tenant no lo impediría porque ambos clientes son del mismo tenant |
| La relación a quien asignó se llama `assigner()`, no `assignedBy()` | Eloquent serializa la relación en snake_case: `assignedBy` saldría como `assigned_by` y **pisaría la columna FK del mismo nombre**. La misma clave sería un id o un objeto según el `->with()` del controlador. Ver trampa #30 del manual del desarrollador |
| `effective_price` NO está en `$appends`; se añade explícitamente en el controlador | El accesor lee `service->price` cuando la asignación no tiene precio propio: en `$appends` dispararía una consulta por fila en cada listado. El controlador ya trae la relación con `->with()`, así que lo añade después con `->each->append()` |
| Una segunda asignación **activa** del mismo servicio al mismo cliente se rechaza (422) y el mensaje remite a la cantidad | Dos filas activas cobrarían dos veces sin que se note en pantalla ni en la factura. El caso real ("dos routers extra") se expresa con `quantity`, que sí es explícito y viaja al ítem de factura. Una asignación **dada de baja** no bloquea: volver a contratar el servicio es legítimo |
| Reactivar una asignación refresca `assigned_at` y `assigned_by` | Es una nueva alta a efectos de historial: si conservara la fecha original, diría que el cliente lleva el servicio desde antes de la baja, que es justo lo que no pasó |
| El servicio del catálogo no se puede cambiar en una asignación existente | Sería otra asignación distinta con el historial de cobro de la anterior colgando de ella. El formulario muestra el servicio como texto fijo al editar |
| Borrar una asignación se permite **sólo si nunca facturó**; si tiene ítems de factura, 422 | Simétrico al catálogo, pero con el criterio correcto para este nivel: un alta por error (que nunca llegó a una factura) no tiene historial que proteger y estorbaría para siempre si no se pudiera borrar |
| El panel vive en la pestaña **Facturación** de la ficha del cliente, no en una pestaña propia | Es parte de lo que el cliente paga cada mes; en una quinta pestaña habría que mirar en dos sitios para saber cuánto se le factura. Se monta como segunda tarjeta, junto al resumen financiero que ya estaba |
| **Servicios adicionales — Fase 4 (2026-08-05)**: los adicionales entran en `createMonthlyInvoiceFor()`, entre el arrastre y el saldo a favor | Es el único punto por el que pasan **tanto la corrida mensual como los reintentos del failover** (`retryFailedInvoice`), así que el failover los hereda sin trabajo extra. Antes del crédito porque aplicarlo contra un total incompleto dejaría `balance_due` mal y el aviso al cliente con otra cifra |
| Se quitaron los atajos `'balance_due' => $free ? 0 : $total` y `'status' => $free ? 'paid' : 'issued'` | Cortocircuitaban la lógica correcta, que ya existía. Ahora el saldo sale del total y el estado de si hay algo que cobrar: un mes de cortesía sigue naciendo en cero **porque su subtotal es cero**, no porque se le fuerce, y si un adicional le suma algo la factura sube a `issued` sola. Hay un test de regresión para el caso sin adicionales |
| La notificación salió del `if (!$free)` y ahora la decide sólo `balance_due > 0` | Ese `if` era correcto cuando una cortesía siempre valía $0. Con adicionales dejaba **muda** una factura real: el cliente debía $20.000 de alquiler de equipo y nadie se lo decía. La guarda interna `balance_due > 0` ya expresaba la regla buena; la externa sobraba y estorbaba |
| La idempotencia del cobro se comprueba por **solape de periodos**, no por igualdad de `period_start` | Una primera factura prorrateada arranca el día de la instalación, no el 1º: una comparación exacta no la reconocería y cobraría el adicional dos veces |
| `applyAdditionalServicesTo` deriva el mes de `$periodEnd->startOfMonth()` y no usa el `$periodStart` que recibe | Ese `$periodStart` es `$charge['period_start']`, que en una primera factura prorrateada es el día de instalación. Los adicionales razonan sobre el mes natural: usar el otro habría prorrateado por error asignaciones antiguas. Cubierto por `la_primera_factura_prorrateada_del_plan_no_confunde_el_mes_del_adicional` |
| Las consultas usan `withoutTenantScope()` + `where('tenant_id', $invoice->tenant_id)` explícito, y el eager load del catálogo quita el scope global | El scope de `BelongsToTenant` deriva el tenant del usuario autenticado. Esto corre en el scheduler (sin sesión) y también desde la UI, donde quien dispara la corrida puede pertenecer a otro tenant que el de la factura: dejar que el scope decida haría que los adicionales de otras empresas se saltaran en silencio. Sin el `withoutGlobalScope` en la relación, `service` habría venido `null` y el cargo habría salido en cero |
| Un servicio **desactivado en el catálogo** se sigue cobrando a quien ya lo tiene | Desactivar significa "no ofrecerlo más al asignar", no "dejar de cobrárselo a 50 clientes de golpe y sin avisar". Para cortar el cobro está dar de baja la asignación, que es explícito y por cliente. Mismo criterio que los tipos de factura desactivados, que no borran la etiqueta de las facturas emitidas |
| La fórmula de prorrateo se extrajo a `FirstInvoicePolicy::prorate()` en vez de copiarse | El docblock de esa clase presume, con razón, de que "no hay una segunda copia de la fórmula en ningún otro lado". Mantenerlo vale más que ahorrarse el refactor: el próximo ajuste de redondeo se hace en un solo sitio. `installationMonthCharge()` ahora la llama |
| Se redondea el precio UNITARIO y después se multiplica por la cantidad | Así `unit_price × quantity = amount` cuadra exacto en la factura, que es lo que el cliente ve y lo que un operador va a recalcular a mano si le reclaman |
| **Servicios adicionales — Fase 5 (2026-08-05)**: la factura de excepción se emite sólo en **2** de los 7 motivos por los que la corrida mensual salta a un cliente | Los dos son "no hay **plan** que cobrarle" (sin `user_services` activo, plan de cortesía permanente): el cliente sigue vigente y puede estar alquilando un equipo. Los otros cinco son "no hay que **cobrarle**" — excluido, retirado, tope de mora, mes suprimido por borrado manual, política de primera factura — y en todos alguien ya lo decidió; facturarle sería desobedecerlo |
| La factura de excepción respeta el **tope de facturación** del router | Es el caso más delicado de los cinco: ese tope existe para dejar de inflar deuda incobrable en un moroso. Si la factura de adicionales lo ignorara, sabotearía el único freno que hay. Tiene test propio |
| Lleva `invoice_type = additional` y el `due_date` **del ciclo del router** | El tipo hace que ni `monthlyInvoiceExists()` ni `auditMonthlyBilling()` la confundan con la mensualidad que falta (ambos filtran por `monthly`). El vencimiento del ciclo —y no "hoy + 5 días" como el cargo puntual— la mete en el seguimiento de mora y en el corte igual que cualquier otra |
| `applyAdditionalServicesTo` se partió en calcular (`chargeableAdditionalServices`) y aplicar | La factura de excepción necesita saber si hay algo que cobrar **antes** de crear nada: emitir una factura vacía gastaría un consecutivo y confundiría al cliente. Partirlo evita la alternativa mala, que era duplicar el filtro en las dos rutas y dejarlas divergir |
| La excepción pasa `courtesyMonth = false` | `charge_on_courtesy_month` habla de los meses de cortesía **por instalación**, no de un plan de cortesía permanente. Aquí no hay factura de plan de la que ser cortesía, así que el interruptor no aplica y los adicionales se cobran normal |
| La factura de excepción **no** cobra el arrastre pendiente | Decisión consciente, registrada como deuda **P-10** en `MEJORAS_RECOMENDADAS.md`: esa factura cobra una cosa concreta e identificable, y mezclarle deuda de un abono viejo sorprendería. El caso es la intersección de tres situaciones poco frecuentes |
| **Servicios adicionales — Fase 6 (2026-08-05)**: el detector de "sin cobrar este mes" reutiliza `chargeableAdditionalServices()`, el mismo filtro del cobro | Un indicador que grita en falso se acaba ignorando, y entonces no sirve para nada. Con el filtro compartido es imposible que reporte como pendiente algo que el cobro no iba a cobrar de todos modos (asignación fuera de ventana, modo `none` en su primer mes, exclusión por cortesía) |
| El detector **calla** si el cliente no tiene factura vigente del periodo | Que no haya factura significa que el ciclo del router todavía no ha corrido, no que se haya saltado el cobro. Avisar ahí convertiría el indicador en ruido durante los primeros días de cada mes. Una factura anulada tampoco cuenta como factura del periodo |
| El barrido del tenant itera sólo los clientes **con adicionales activos**, no toda la base | Ese conjunto es pequeño por naturaleza, así que el barrido cuesta poco aunque el tenant tenga miles de clientes. Recorrer todos los clientes para preguntar por algo que casi ninguno tiene habría sido caro y sin motivo |
| `GenerateTenantInvoicesOneOff` se **redirigió** al método compartido (`addRecurringExtrasTo`) en vez de borrarse | Ese comando crea mensualidades por su cuenta, sin pasar por `createMonthlyInvoiceFor()`: sin el cambio facturaría de menos y en silencio. Se conservó porque es una herramienta de operaciones y borrarla sin que su dueño lo pida es una decisión que no me corresponde — pero sigue siendo una segunda ruta de creación de facturas, y eso es deuda (ver P-11) |
| `addRecurringExtrasTo()` es la única puerta pública a los adicionales | Cualquier camino nuevo que cree una mensualidad por su cuenta tiene que llamar ahí — o, mejor, no existir. Tenerla pública y documentada hace que el siguiente que escriba un comando de facturación tropiece con ella antes que con el bug |
| El consecutivo del contrato se reserva **antes** de renderizar el PDF | El número va impreso en el encabezado del documento. Un render fallido quema el número, y un hueco en la secuencia es preferible a dos contratos con el mismo número (§12) |
| Los contratos subidos a mano (`signed = false`) **no** reciben consecutivo | No se puede sellar por dentro un archivo que el sistema no generó; el número existiría sólo en la base y no en el papel (§12) |

---

## 11. Auditoría del manual de usuario — 2026-08-03

Repaso completo de `MANUAL_USUARIO.md` contra el código, para eliminar información que había
quedado desactualizada tras los cambios de julio. Se verificó afirmación por afirmación; lo que
sigue es lo que **estaba mal** y por qué.

| Afirmación del manual | Realidad verificada en código | Corregido en |
|---|---|---|
| «La búsqueda distingue mayúsculas» | Falso desde el 2026-07-30: `SearchMacrosServiceProvider` elige `ilike` en pgsql y `like` en sqlite; `BillingController::index` hace lo propio en línea | §5.1, §7.2, FAQ |
| «Sube las fotos de instalación de una en una» | Falso desde el fix de compresión en navegador (#195, en producción): el usuario las selecciona todas y el front las comprime y envía de a una | §6.2, FAQ |
| «Ingresos del mes = suma de las facturas pagadas este mes» | La respuesta devuelve `revenue.monthly => $monthlyPayments` — **pagos** recibidos en el mes. `$monthlyRevenue` se calcula y se descarta (ver `MEJORAS_RECOMENDADAS.md` P-11). Faltaban además `pending` y `collection_rate` | §4 |
| «La carga al router tarda 17–34 s; si sale timeout, reaprovisiona» | Ya no aplica: el alta encola el push (`startAsyncProvision`). El cliente se guarda de inmediato y no hay timeout que ver | §5.2 |
| Nada sobre `agregar_cliente_mkt` | Es la compuerta real del push y **por defecto viene en `false`**. Con ella apagada el alta se guarda y nunca llega al equipo, sin señal en pantalla. Causa raíz frecuente de "creé el cliente y no navega" | §5.2, §18.4, FAQ |
| «Eliminar un cliente borra su perfil, facturas y documentos» | Cierto pero incompleto: `destroy()` no desaprovisiona nada en RouterOS. El cliente sigue navegando y deja de ser visible (`MEJORAS_RECOMENDADAS.md` P-10) | §5.5, FAQ |
| «El aviso de falla masiva se difunde por WhatsApp» | `RouterOutageController` sólo registra el evento y marca `falla_general`; el envío depende de que el sistema de mensajería conectado consuma el registro. Si esa integración no está montada, no le llega nada al cliente | §11.6 |
| Nada sobre estados de servicio | `BILLABLE_SERVICE_STATUSES = ['activo','gratis','suspendido']`: al **suspendido se le sigue facturando** a propósito, y sólo `retirado`/`cancelado` son bajas definitivas. Dejar suspendido a quien se fue genera cartera incobrable | §5.4 (nueva) |
| Nada sobre la VPN como dependencia | Todo el control de red pasa por el túnel contra el CORE; con el túnel caído el sistema marca cortes que nunca llegan al equipo. `vpn:verify-tunnels` corre cada 30 min y sólo alerta | §9.4 y §11.7 (nuevas) |
| Catálogo de permisos incompleto | Faltaban 8 permisos de `Permissions::getAllPermissions()` y no se documentaban los roles de fábrica | §16.2 |

**Añadido además:** §9.4 (diagnóstico ordenado de "aparece cortado pero navega": VPN caída →
reglas por debajo en la cadena → conntrack → *Reconciliar*), retención real del historial de
tráfico (detalle 30 días, diario permanente), puertos de splitter derivados del `split_ratio`,
y la nota de que sin `PORTAL_IP` las reglas de bloqueo ni siquiera se pueden aplicar.

**Deuda detectada durante el repaso:** `MEJORAS_RECOMENDADAS.md` P-10 (borrado sin
desaprovisionamiento) y P-11 (`$monthlyRevenue` muerto).

### 11.1 El manual dentro de la app (Centro de Ayuda)

`MANUAL_USUARIO.md` no es lo que lee el usuario final: lo que ve en la app es el **Centro de
Ayuda** (`pages/Manual.vue`), que renderiza `help_categories` / `help_articles` sembrados por
`HelpCenterSeeder`. Los dos venían divergiendo por separado, así que el seeder se reescribió
para que sea el espejo del manual corregido.

| | Antes | Después |
|---|---:|---:|
| Categorías | 9 | **11** |
| Artículos | 30 | **41** |

**Categorías nuevas:** *Corte y Reconexión* (el diagnóstico de "aparece cortado pero navega",
qué ve el cliente cortado, y las bitácoras) y *Prospectos e Instalaciones*, que no existía en
la app pese a ser un módulo completo.

**Artículos nuevos:** estados del cliente, eliminar un cliente (con la advertencia de que no lo
saca del router), abonos parciales, clientes que no se facturan, el método de control del
router, herramientas de diagnóstico, la VPN, falla masiva, historial de tráfico, plantillas de
documentos, y aprovisionamiento masivo.

**Errores que tenía la versión en la app y que el `.md` ya no tenía** (además de todos los de
la tabla anterior, que también estaban replicados aquí):

| Decía el Centro de Ayuda | Realidad |
|---|---|
| «La suspensión automática corre una vez al día» | Corre **cada hora** (`billing:auto-cut`) |
| «Días de gracia» como campo del router | No existe: son día de vencimiento, día de corte y N facturas vencidas |
| «IP: déjala en blanco para asignación automática» | No hay asignación automática. El formulario carga los rangos del router y marca libres/ocupadas para que el operador **elija** |
| Estados del cliente: activo / suspendido / **inactivo** | Son `activo`, `gratis`, `suspendido`, `retirado`, `cancelado` |
| Estados de factura: pendiente / pagada / vencida | Faltaban **borrador**, **parcial** y **anulada** |
| «Generar script VPN: configura el túnel L2TP/IPSec» | Transporte dual desde julio: WireGuard en v7, L2TP sólo en v6 |
| Acciones del router: «Sincronizar colas», «Asignar IP libre» | No son botones reales; los de verdad son los 8 de diagnóstico |
| «Recordatorios: indica los días antes del vencimiento» | Se configuran por **día y hora del mes** en el router, no por días de antelación |
| «El nombre del plan debe coincidir con el perfil en MikroTik» | No es requisito del aprovisionamiento |
| Google Maps en «Configuración → Tenant» | Es **Configuración → Mapas** |

**Verificación:** estructura y HTML validados artículo por artículo, y el seeder se ejecutó
contra `ispwatch_dev` (11 categorías / 41 artículos). **`public` no se tocó** — ver la nota de
despliegue en `MEJORAS_RECOMENDADAS.md` P-12: `migrate:both --seed` omite `public` a propósito,
así que publicar contenido del Centro de Ayuda no tiene hoy un camino sancionado.

---

## 12. Consecutivo de contratos — 2026-08-04

### Qué se pidió

Que **todo contrato firmado lleve un número consecutivo**. Hasta esta fecha no existía nada:
`customer_documents` no tenía columna de número, el archivo se llamaba
`contrato_firmado_{Ymd_His}.pdf` (marca de tiempo, no consecutivo), el PDF no lo imprimía en
ninguna parte, y `config/document_placeholders.php` no exponía ningún token para insertarlo
desde una plantilla editable. La única secuencia del sistema era la de facturas.

### Qué se hizo

| Pieza | Archivo |
|---|---|
| Columnas `tenant.contract_prefix` / `tenant.next_contract_number` y `customer_documents.contract_number` + **UK** `(tenant_id, contract_number)` | `2026_08_04_120000_add_contract_numbering.php` |
| Numeración retroactiva de los contratos ya firmados | `2026_08_04_120100_backfill_contract_numbers.php` |
| Reserva del número | `App\Services\ContractNumberService` |
| Asignación al firmar + nombre del archivo | `CustomerDocumentController::signContract()` |
| Placeholder `{{contrato.numero}}` | `config/document_placeholders.php`, `PlaceholderResolver::forContract()` |
| Impresión en el PDF (ruta legacy y shell de plantilla) | `documents/contract_pdf.blade.php`, `documents/shells/contract_shell.blade.php` |
| Prefijo configurable | `UpdateTenantRequest`, `DocumentTemplatesSection.vue` |
| Número visible en la ficha y antes de firmar | `CustomerDocuments.vue` |

El formato es `PREFIJO-00001`; el prefijo sale de `tenant.contract_prefix` y cae a `CTR` si
está vacío.

### Decisiones y su porqué

| Decisión | Justificación |
|---|---|
| El número se reserva **antes** de renderizar | Va impreso en el encabezado del PDF; no se puede asignar después de generar el archivo. Un render fallido quema el número: un hueco en la secuencia es preferible a dos contratos con el mismo |
| La vista previa (`contract-data` y el preview de plantillas) **no** consume secuencia | Previsualizar no es firmar. Ambas rutas usan el helper estático `format()` sobre el contador actual, nunca `allocate()` |
| Los PDF **subidos a mano** (`signed = false`) no reciben número | No se puede sellar por dentro un archivo que el sistema no generó; un consecutivo que no aparece en el papel prometería una trazabilidad inexistente |
| El backfill numera por **orden cronológico de firma**, por tenant | El consecutivo refleja el orden real en que se celebraron los contratos. El PDF viejo no se regenera —ya está firmado— así que en los históricos el número existe sólo en la ficha |
| La lógica de formato está **duplicada** entre el servicio y la migración de backfill | Una migración tiene que poder re-ejecutarse aunque la clase de servicio cambie o desaparezca |
| ~~El prefijo se valida con `regex:/^[A-Za-z0-9\-]+$/`~~ · **Revertido el 2026-08-05**: el prefijo es texto libre | La restricción existía para proteger la clave de S3, pero le quitaba al ISP formatos legítimos (`CNO/`, `Contrato N° `). Se separaron las responsabilidades: `format()` respeta lo que el ISP escribió, `fileName()` sanea aparte lo que va al bucket. Ver §13 |

### Efecto colateral corregido: la hoja de instalación firmada no se veía

Mientras se revisaba el flujo de documentos apareció un síntoma reportado desde hacía tiempo
—«al firmar, los documentos no quedan cargados»— que ya **no** era el bug de almacenamiento
resuelto en `828865c` (paso del disco `public` efímero a S3), sino un filtro del frontend:
`InstallationDetail.vue` construía la lista de `photos` con
`documents.filter(d => /\.(jpe?g|png|webp)$/.test(d.file_name))`, así que la hoja de
instalación en PDF —generada correctamente y guardada en S3— quedaba fuera de la única lista
que esa pantalla pintaba. El PDF sólo era alcanzable desde la pestaña **Documentos** del
cliente, y en una instalación de prospecto sin convertir (con `customer_id = NULL`) no era
alcanzable desde ninguna parte hasta la conversión.

Se añadió el bloque **Documentos de la orden**, que lista todo lo que no es imagen con enlace
directo al PDF.

### El manual dentro de la app

`MANUAL_USUARIO.md` y el Centro de Ayuda son **dos fuentes distintas**: `Manual.vue` lee
`help_categories`/`help_articles` vía `api.helpCenter`, no el markdown. Se actualizaron los
tres artículos afectados en `HelpCenterSeeder` — *Editar y gestionar un cliente* (firma con
consecutivo), *Agendar y ejecutar una instalación* (el PDF firmado ya visible en la orden) y
*Plantillas de documentos* (campo de prefijo). Siguen siendo 41 artículos.

Publicarlos en producción sigue topando con **P-12**: `migrate:both --seed` omite `public` a
propósito y el seeder es un reemplazo total (`delete()` antes de sembrar), así que hay que
correr `db:seed --class=HelpCenterSeeder` a mano contra `public` asumiendo que borra lo que
alguien hubiera editado desde la UI.

### Deuda que queda

Los documentos subidos **antes** del paso a S3 (29-jul-2026) pueden estar perdidos: vivían en
el disco efímero del contenedor y `documents:migrate-to-s3` sólo sirve ejecutado desde la
misma instancia que los recibió. Las filas sobreviven y la interfaz las pinta con un enlace
roto, sin distinguirlas de las buenas — anotado en `MEJORAS_RECOMENDADAS.md`.

---

## 13. El prefijo del consecutivo pasa a ser texto libre — 2026-08-05

### Qué estaba mal

La primera versión validaba el prefijo con `regex:/^[A-Za-z0-9\-]+$/` y volvía a saltear
cualquier otro carácter en `format()`. La justificación era real —el prefijo acababa dentro
del nombre del archivo y de la clave de S3, donde una `/` crea una carpeta fantasma— pero la
solución era la equivocada: **se le quitó al ISP el control sobre su propio documento para
resolver un problema del sistema de archivos.** Formatos perfectamente legítimos y de uso
corriente en Colombia (`CNO/`, `Contrato N° `, `FIBRA_2026.`) quedaban prohibidos.

### Qué se hizo

Separar las dos responsabilidades que estaban mezcladas en un solo valor:

| | Quién manda | Función |
|---|---|---|
| Número impreso y guardado en `contract_number` | El ISP, tal cual lo escribió | `format()` |
| Nombre del archivo en S3 | El sistema, saneado | `fileName()` |

La validación ahora sólo rechaza caracteres de control (`regex:/^[^\p{C}]*$/u`), que nunca son
intencionales y romperían el PDF.

### Decisiones y su porqué

| Decisión | Justificación |
|---|---|
| El separador `-` se añade sólo si el prefijo termina en letra o dígito (`preg_match('/[\p{L}\p{N}]$/u')`) | Quien escribe `CNO/` ya eligió su separador; `CNO/-00001` sería un error del sistema, no del usuario |
| `contract_prefix` exceptuado de `TrimStrings` en `bootstrap/app.php` | El espacio final de `Contrato N° ` **es** el separador. El middleware global se lo comía y el número salía `Contrato N°00012`. Se detectó porque el test de extremo a extremo del prefijo libre falló con exactamente esa diferencia |
| `fileName()` usa `Str::ascii()`, no `transliterator_transliterate()` ni `iconv` | Con `iconv` (única vía disponible en este entorno, sin `intl`) `CÓRDOBA` salía `C-ORDOBA`: transliteraba a `'O` y la comilla se volvía guion. Peor aún, el resultado **dependía del entorno**, así que el mismo contrato tendría distinto nombre en el Windows del desarrollador que en el Linux del contenedor. `Str::ascii()` lleva su propio mapa de caracteres y es determinista |
| El nombre del archivo conserva siempre la parte numérica | Dos prefijos distintos pueden sanearse al mismo texto; el consecutivo es lo que garantiza que no colisionen dentro de la carpeta del cliente |
| Ningún cambio de esquema ni migración | `contract_prefix` ya era `varchar(20)`; sólo cambia qué se acepta dentro. Los contratos ya numerados no se tocan |

### Lo que no cambia

Los contratos ya firmados conservan su número. Cambiar el prefijo no renumera nada: la
secuencia sigue desde donde iba y sólo los contratos nuevos salen con el formato nuevo.

---

## 14. Vista previa de la hoja de instalación y firma que no se dibujaba — 2026-08-05

Dos problemas reportados juntos desde el detalle de instalación: no había forma de mostrarle
al cliente qué estaba firmando, y la firma **no se veía al trazarla ni quedaba guardada**.

### 14.1 Vista previa antes de firmar

`POST /api/installations/{installation}/sheet-preview` devuelve **el mismo PDF que genera
`/sign`**, con las firmas vacías, sin crear `customer_documents` y sin cerrar la orden.

`CustomerInstallationController::renderSheetPdf()` se partió en dos: `buildSheetPdf()` arma el
PDF (sin persistir) y `renderSheetPdf()` lo guarda como documento. La vista previa usa la
primera; la firma sigue usando la segunda. Así el documento que lee el cliente y el que se
archiva salen literalmente del mismo código, incluida la plantilla del tenant si la tiene.

| Decisión | Justificación |
|---|---|
| El body acepta `sheet` (los mismos campos que `PUT .../sheet`) y se mezcla **en memoria** | El técnico previsualiza con lo que acaba de escribir aunque no haya pulsado *Guardar hoja*. Una vista previa que muestre datos viejos no sirve para el propósito: que el cliente lea lo que firma |
| Las reglas de validación se extrajeron a `sheetValidationRules($presence)` | Guardar y previsualizar deben aceptar exactamente lo mismo; duplicarlas garantizaba que se separaran con el tiempo |
| Sin marca de agua "VISTA PREVIA" | Habría que atravesar todo el pipeline de plantillas con un flag. El PDF sale sin firmas —se distingue solo— y nunca se guarda |
| Permiso `view_support`, igual que `/sign` | Quien puede firmar la orden puede verla antes |

En el frontend el PDF se abre en un modal con `<iframe>` sobre un blob URL, con enlace
*Abrir en pestaña* como alternativa (los iframes con PDF no siempre renderizan en móviles).
El blob se revoca al cerrar y en `onBeforeUnmount`.

### 14.2 La firma no se veía ni se guardaba — causa raíz

El contexto 2D de cada canvas se cacheaba en dos variables sueltas del `<script setup>`
(`ctxCust` / `ctxTech`). El bloque completo de la orden vive dentro de un `v-if="loading"` /
`v-else`, así que **cada recarga desmonta y vuelve a montar los canvas**. Tras cualquier
recarga —subir fotos era el caso típico— la variable seguía apuntando al canvas viejo, ya
desconectado del DOM:

1. El trazo se dibujaba en un canvas fuera de pantalla → *no se ve la firma*.
2. `canvasCustomer.value.toDataURL()` leía el canvas nuevo, en blanco → *se guardaba un PNG
   transparente*, y el backend lo aceptaba porque es un PNG base64 válido.

Los tres arreglos, en orden de importancia:

| Arreglo | Qué resuelve |
|---|---|
| El contexto se cachea en un `WeakMap` **por elemento canvas** | Un canvas nuevo obtiene un contexto nuevo. La caché no puede volverse obsoleta |
| `loadInstallation({ silent: true })` en los refrescos (subida de fotos) | El spinner de pantalla completa ya no desmonta el bloque, así que una firma en curso sobrevive al refresco. En modo silencioso un error tampoco vacía `installation` |
| `canvasHasInk(canvas)` (barrido del canal alfa) decide si hay firma, en vez de la bandera reactiva | La bandera mentía cuando el canvas se re-montaba. Ahora es imposible cerrar una orden con una firma en blanco |

### 14.3 El visor salía en gris: `frame-src` faltaba en la CSP

Ya en producción, el modal abría pero el PDF no se pintaba (recuadro gris con el icono de
documento roto). No era el PDF: la CSP de `SecurityHeaders` **no declaraba `frame-src`**, así
que heredaba `default-src 'self' {origen}` y el navegador **rechazaba** el
`<iframe src="blob:…">`. Añadido `frame-src 'self' blob:` en las dos ramas (local y
producción).

`blob:` sólo habilita documentos generados por la propia página —quien pueda crear uno ya
ejecuta script— y el blob hereda la CSP del contexto que lo creó, así que no abre una vía de
escape. **No** se añadió `data:`, que sí es un vector clásico de XSS.

Lo importante del fallo no es la directiva sino cómo se manifestó: **una regresión de CSP no
rompe nada en el servidor**, falla en el navegador del usuario y no deja rastro en los logs de
la aplicación. Por eso ahora hay `tests/Feature/SecurityHeadersTest.php`, que fija
`frame-src 'self' blob:`, prohíbe `data:` en esa directiva y vuelve a comprobar las tres
restricciones de la auditoría de 2026-07-30 (`object-src 'none'`, sin `unsafe-eval`, sin
`unsafe-inline` en `script-src`).

Como segunda red, `previewSheet()` comprueba que la respuesta empiece por `%PDF-` antes de
abrir el modal: si el gateway devuelve 200 con HTML propio, sale un aviso claro en vez de un
visor gris. El modal ofrece además **Abrir en pestaña** y **Descargar** para los navegadores
móviles que no pintan PDFs dentro de un iframe.

> **Despliegue:** este arreglo es de **backend** (cabecera HTTP). Desplegar sólo el frontend
> deja el visor exactamente igual de gris.

### 14.4 Fuera las fotos del PDF, y un solo documento firmado por tipo

Dos cosas que salieron al usarlo de verdad en producción.

**Las fotos no van en la hoja.** El PDF traía una sección *Fotos de la Instalación* con
recuadros de imagen rota y el nombre del archivo debajo. Nunca funcionó: se referenciaban
como `public_path('storage/'.$file_path)` mientras que se almacenan en **S3**, así que dompdf
no encontraba nada. Además son redundantes — las fotos se consultan en los documentos del
cliente, que es su sitio. Retirado de la vista legacy, del shell y como bloque:

| Se eliminó | Consecuencia |
|---|---|
| Sección de fotos en `installation_sheet_pdf.blade.php` y `shells/installation_shell.blade.php` | La hoja ya no intenta pintar imágenes que no puede resolver |
| Bloque `{{instalacion.fotos}}` (config, resolver y su partial) | Una plantilla que todavía lo use se blanquea, como cualquier token desconocido — nunca deja el marcador ni el texto crudo a la vista (fijado en `TemplateRendererBlockPlaceholdersTest`) |
| Parámetro `$photos` en `renderInstallationSheet`/`previewInstallationSheet`/`forInstallation` | Ya no lo consume nadie; se quitó de la firma en vez de dejarlo muerto |

Si algún día se quieren fotos dentro del PDF, hay que **incrustarlas desde S3 como data URI**
— no basta con volver a poner el `<img>`, que es exactamente el error que se retira aquí.

**Un solo documento firmado por tipo.** Firmar dos veces dejaba dos PDF casi idénticos entre
los documentos del cliente, sin forma de saber cuál vale. Ahora:

- `sign()` (hoja de instalación) devuelve **409** si la orden ya tiene su hoja firmada.
- `signContract()` devuelve **409** si el cliente ya tiene contrato firmado — comprobado
  **antes** de `allocate()`, porque rechazar después gastaría un número de la secuencia en un
  contrato que nunca se genera (fijado con un test que compara `next_contract_number`).
- El bloqueo mira los **documentos**, no una marca en la orden: borrar el anterior habilita
  volver a firmar, que es justamente el flujo pedido. Las fotos (`signed = false`) no cuentan.
- En la interfaz, mientras exista el documento firmado la zona de firma se sustituye por el
  aviso de eliminar el anterior, y **Documentos de la orden** estrenó botón *Eliminar*: sin
  él no había forma de rehacer una hoja mal firmada en una orden de prospecto.

`CustomerDocuments.vue` tenía el **mismo bug de contexto de canvas** que 14.2, latente hasta
que la sección de firma pasó a montarse y desmontarse; se le aplicó el mismo arreglo
(`WeakMap` por elemento + `canvasHasInk()`).

### 14.5 Efecto colateral en las pruebas

La migración `2026_05_27_223001_link_installations_to_prospects` dejaba `customer_id` como
`NOT NULL` en sqlite (sólo pgsql/mysql aplicaban el `DROP NOT NULL`), con un comentario que
lo daba por aceptable. No lo era: hacía **imposible representar una orden de prospecto en los
tests**, justo el caso que motivó la vista previa. Con Laravel 11+ `change()` ya no necesita
doctrine/dbal, así que la rama sqlite ahora hace lo mismo que las demás. La suite completa
(398 pruebas) sigue en verde.

---

## 15. Tamaño/orientación de página y plantillas migradas de WispHub — 2026-08-05

### 15.1 El reporte

Un tenant pegó en **modo avanzado** el HTML completo de su contrato exportado de WispHub —
un contrato CRC a dos columnas— y reportó que "el contrato no está tomando bien la
plantilla", subrayando que *ese mismo HTML sí funciona en el otro sistema*.

### 15.2 Diagnóstico: el sanitizer no tenía nada que ver

La sospecha natural era `AdvancedTemplateSanitizer`, porque es la capa que más recorta. Se
descartó midiendo, no razonando: pasando el HTML real por `sanitizeParts()`, el documento
salía **prácticamente intacto** (2664 → 2632 caracteres) y conservaba `width="964"`,
`page-break-before`, `class`, colores y la estructura de tablas completa. El allowlist ya
cubría este caso desde las auditorías del 03 y 04 de agosto (`Attr.EnableID`, `width` como
atributo HTML en `table`/`td`/`th`).

Las causas reales eran tres, y ninguna era de saneado:

1. **Los marcadores eran los de WispHub.** `PlaceholderResolver::apply()` blanquea en
   silencio cualquier `{{…}}` que no reconozca — comportamiento deliberado desde la Fase 1,
   para que un typo nunca rompa el render. De los 11 marcadores de la plantilla, **8 se
   estaban borrando**: `{{ plan_internet.precio }}`, `{{ fecha_instalacion }}`,
   `{{ cliente_nombre }}`, `{{ cliente_apellidos }}`, `{{ cliente.user.email }}`,
   `{{ plan_internet.nombre }}`, `{{cliente.localidad}}`, `{{cliente.ciudad}}`. Sólo
   coincidían por casualidad `cedula`, `telefono` y `direccion`.
2. **El logo apuntaba a una URL remota** (`https://wisphub.app/media/…`). Con
   `enable_remote = false` en `config/dompdf.php`, dompdf nunca hace un *fetch* de red: la
   imagen sale rota siempre. Para eso existe el bloque `{{empresa.logo}}`, que resuelve una
   ruta **local** en disco.
3. **El diseño no cabía en la página.** Éste era el único que requería código.

### 15.3 Por qué hizo falta la orientación configurable

El contrato es a dos columnas, con tablas declaradas a 475 px por columna: la fila necesita
~950 px. `TemplateRenderer` entregaba todo a `Pdf::loadHTML()`/`loadView()` **sin
`setPaper()`**, o sea siempre el default de `config/dompdf.php` (A4 vertical), que a 96 dpi
deja ~698 px útiles. dompdf apretaba el diseño y descuadraba la maquetación entera. A4
horizontal da ~1027 px y cabe intacto.

Las alternativas se descartaron por lo que costaban: rediseñar el contrato a una columna
significa tocar un **formato regulado por la CRC**, y forzar horizontal sólo para
`contract` afectaría a todos los tenants con un contrato ya en uso.

Se agregaron `page_size` / `page_orientation` a `document_templates` (migración
`2026_08_05_120000`, defaults `a4`/`portrait` = comportamiento previo exacto) y
`TemplateRenderer::applyPaper()`, aplicado en los 6 caminos (3 `render*` + 3 `preview*`) y
en ambos modos. La ruta legacy (sin fila) queda intacta a propósito.

**`applyPaper()` revalida contra la whitelist** aunque `UpdateDocumentTemplateRequest` ya
validó en la entrada. No es paranoia decorativa: `setPaper()` con un tamaño desconocido no
lanza excepción, se queda callado con un canvas raro. Una fila con basura (escritura directa
a la BD, migración desde otro sistema) cae al default en vez de producir un PDF absurdo.

**La vista previa usa la selección del editor, no la fila guardada** — mismo criterio que ya
tenía `is_advanced_mode`. Si usara lo persistido, cambiar a horizontal y previsualizar
seguiría mostrando el diseño roto en vertical, que es exactamente el momento en que el
usuario necesita la confirmación.

### 15.4 `cliente.ciudad` y `cliente.departamento`

Municipio y departamento del servicio son campos **obligatorios** en el formato de contrato
CRC, y no existían como marcador; se blanqueaban en silencio. Las columnas
`customer_profile.city` / `.state` existen desde `2025_12_22_163903`, así que sólo hubo que
exponerlas en `PlaceholderResolver::forContract()` y en la whitelist de
`config/document_placeholders.php`.

### 15.5 Deuda de los tests: mocks contra una API mágica

14 pruebas rompieron con `BadMethodCallException: Method Mockery_…_PDF::setPaper() does not
exist on this mock object`. La causa no era el cambio: `Barryvdh\DomPDF\PDF` **no define**
`setPaper()`, lo resuelve por `__call()` reenviando al `Dompdf` interno. Mockery valida
contra los métodos reales de la clase, así que un método mágico no existe para el mock.

Se resolvió con `->shouldIgnoreMissing(\Mockery::self())` en los 26 sitios donde se mockea
el PDF, que devuelve el propio mock para cualquier método no declarado — preserva el
encadenamiento fluido sin tener que declarar cada método mágico de dompdf uno por uno.

Vale registrarlo como patrón: **cualquier método nuevo que se llame sobre el wrapper de
dompdf va a romper estos mocks de la misma forma**, y el mensaje de error apunta al código
de producción, no a la causa.

`TemplateRendererPageSetupTest` verifica el **`/MediaBox` del PDF real**, no que se haya
llamado a `setPaper()`. Un mock probaría que el código invoca el método; sólo el PDF
generado prueba que dompdf de verdad produce la página en la orientación pedida, que es lo
único que le importa al usuario. Suite completa: **413 pruebas en verde**.

---

## 16. La app explica por qué un marcador sale en blanco — 2026-08-06

### 16.1 De dónde viene

El 2026-08-05 (§ 15) se diagnosticó el reporte "el contrato no toma bien la plantilla" y
resultaron ser tres causas, de las cuales **sólo una** requirió código (la orientación de
página). Las otras dos —marcadores con nombres de WispHub y logo enlazado a una URL remota—
se cerraron escribiendo una tabla de equivalencias en `MANUAL_USUARIO.md`.

Eso dejó el problema real sin resolver, y así quedó anotado como **P-13**: la tabla vive en
la documentación, y nadie va a leer la documentación en el momento exacto en que pega el
HTML. Desde la interfaz, "marcador que ISPwatch no conoce" y "el sistema no funciona" se ven
idénticos: HTML correcto, datos en blanco, cero pistas.

### 16.2 Qué se hizo

`App\Services\Templates\TemplateDiagnostics` — capa de inspección **separada del render**,
que no cambia una sola sustitución. Recibe el `body_html` crudo (antes de sanear: es lo que
el tenant ve en el editor) y devuelve hallazgos con el mensaje ya redactado. Seis tipos:

| `kind` | Detecta |
|---|---|
| `foreign_marker` | `NUMERO_CONTRATO_TAG`, `FIRMA_CLIENTE_NO_BORRAR` — sin llaves, aquí son texto y se imprimen literales |
| `foreign_placeholder` | `{{plan_internet.precio}}` y compañía, con equivalente conocido |
| `wrong_type` | Token válido pero del catálogo de otro tipo de documento (cierra **P-3**) |
| `unknown_placeholder` | Typo genuino; sugiere el más cercano por Levenshtein si lo hay |
| `remote_image` | `<img src="https://…">`, que dompdf nunca descarga |
| `orphaned_block` | Lo que ya reportaba `BlockMarkerInjector`, ahora por el mismo canal |

Se expone por `X-Template-Warnings` en la vista previa y por la clave `warnings` del JSON al
guardar. El frontend lo muestra en un panel debajo del editor.

Corrido contra el HTML real del contrato que originó el reporte: **10 hallazgos**, que son
exactamente las 3 causas del § 15 (7 marcadores de WispHub, 2 marcadores literales, 1 imagen
remota), y ni un falso positivo sobre los 4 marcadores que sí coincidían por casualidad
(`cedula`, `telefono`, `direccion`, `ciudad`). Cabecera resultante: 2123 bytes.

### 16.3 Decisiones y su porqué

**No se traduce automáticamente.** Sería trivial reescribir `plan_internet.precio` →
`plan.valor_mensual` al guardar, y se descartó por dos razones. La primera es que la
plantilla guardada diría una cosa y el PDF imprimiría otra, con el tenant sin forma de
entender qué se está renderizando de verdad. La segunda es que la equivalencia **no siempre
aplica**: `fecha_instalacion` es la fecha de firma en un contrato y la fecha de la orden en
una hoja de instalación. Por eso `config/document_placeholder_aliases.php` está partido por
tipo, y por eso es un catálogo de *diagnóstico*, no de *resolución* — `PlaceholderResolver`
sigue sin conocer ninguno de esos nombres.

**El mensaje se arma en PHP, no en el frontend.** Viaja ya escrito en la cabecera. Así se
verifica en `TemplateDiagnosticsTest` junto con la detección que lo origina, y el editor no
duplica el catálogo de equivalencias. El costo es el tamaño de la cabecera, que se paga con
el tope.

**Panel y no toast.** La vista previa abre el PDF en otra pestaña: un toast se dispara
mientras el usuario está mirando el PDF y se pierde. Un panel debajo del editor sigue ahí
cuando vuelve. Al guardar sí hay toast además, porque ahí no se cambia de pestaña.

**El aviso también va en `update()`, no sólo en `preview()`.** Guardar **activa** la
plantilla en el mismo request: sin esto, quien pega el HTML y le da directo a "Guardar y
activar" —que es el camino más probable— se queda con una plantilla activa generando
documentos con los datos en blanco y sin haber visto nunca el aviso.

**Umbral corto en la sugerencia por Levenshtein** (≤ 3 y ≤ 34 % de la longitud). Una
sugerencia equivocada es peor que ninguna: manda al tenant a cambiar el marcador que sí
estaba bien.

**Tope de 12 hallazgos, aplicado después de ordenar por severidad.** Los avisos viajan en una
cabecera HTTP y una plantilla migrada entera puede tener decenas de marcadores ajenos; pasarse
del límite del proxy dejaría al navegador sin el PDF, que es peor que un aviso incompleto.
Ordenar antes de topar garantiza que lo que se pierde sea lo cosmético (imagen remota) y no lo
que deja el documento sin datos. Por la misma razón el `json_encode` va **sin**
`JSON_UNESCAPED_UNICODE`: el escapado `\uXXXX` deja la cabecera en ASCII puro, que es lo único
que una cabecera HTTP garantiza transportar (los mensajes llevan tildes y comillas angulares).

### 16.4 Un bug encontrado de paso: los bloques no toleraban espacios

`BlockMarkerInjector::markify()` buscaba la forma exacta `{{token}}` con `str_contains`,
mientras que `PlaceholderResolver::apply()` siempre aceptó `{{ token }}` con espacios. Como
`apply()` corre **después** de `markify()` y blanquea todo `{{…}}` que no reconozca, un
bloque escrito con espacios —`{{ empresa.logo }}`— desaparecía sin dejar rastro: el mismo
síntoma que un token inventado, pero con el nombre perfectamente bien escrito.

Estaba documentado en `MANUAL_USUARIO.md` como si fuera una regla del sistema ("los bloques
van sin espacios por dentro"). No era una regla, era una inconsistencia entre dos capas que
corren una detrás de otra. `markify()` ahora usa el mismo patrón con `\s*` que `apply()`.

### 16.5 Estado

Suite completa: **434 pruebas en verde** (413 antes, +21 nuevas: 17 de
`TemplateDiagnosticsTest`, 3 de `DocumentTemplateControllerTest`, 1 de
`BlockMarkerInjectorTest`). Cierra **P-13** y **P-3** de `MEJORAS_RECOMENDADAS.md`.

---

## 17. El editor perdía el documento al cambiar de modo, y abría en blanco — 2026-08-06

### 17.1 Los dos reportes

Al probar el diagnóstico del § 16 con el contrato real, salieron dos problemas que no tenían
nada que ver con los marcadores:

1. **El editor abre en blanco.** No hay forma de partir del formato base ni de un formato
   regulado: o escribes un documento entero desde cero, o pegas el de otro sistema — que es
   exactamente de donde venían todos los reportes de plantillas migradas.
2. **Apagar el modo avanzado dejaba el editor vacío.** Con el HTML del contrato cargado en modo
   avanzado, al quitar el interruptor el editor visual aparecía sin nada.

### 17.2 El segundo no era un fallo de renderizado: era pérdida de datos

La lectura natural del reporte es "el editor visual no sabe mostrar ese HTML". El
comportamiento real era peor. El interruptor sólo decidía qué componente se monta sobre el
**mismo** `draftHtml`:

```
<textarea v-if="is_advanced_mode" v-model="draftHtml">
<QuillEditor v-else v-model:content="draftHtml" contentType="html">
```

Quill no guarda HTML: guarda un modelo propio (Delta) y **regenera** el HTML a partir de él.
Todo lo que su configuración no contempla —tablas, `<div>`, `<style>`, atributos de ancho, un
documento completo con `<head>`— no es que se muestre mal: no existe. Al montarse parseaba el
contrato, se quedaba con casi nada, y por el `v-model` **escribía ese casi nada de vuelta en
`draftHtml`**. El documento del tenant quedaba destruido en memoria; bastaba con guardar
después para destruirlo también en la base.

### 17.3 Qué se hizo: el editor visual pasa a ser un iframe

`resources/js/components/settings/HtmlDocumentEditor.vue` reemplaza a Quill en el modo seguro.
El contenido se edita dentro de un `<iframe>` con el `body` en `contentEditable`, y la barra de
herramientas actúa sobre el documento del iframe.

Un `contenteditable` normal en la misma página no servía, por dos razones independientes:

- **Preservación.** El navegador conserva el HTML que le das, sin normalizarlo a ningún modelo
  intermedio. Eso es justo lo que Quill no podía hacer y lo que el usuario pedía: el interruptor
  cambia **cómo** se edita, nunca **qué** se edita.
- **Aislamiento.** Las plantillas del tenant son documentos completos con su propio `<style>`.
  En la misma página, un `body { font-size: 11px }` o un `table { ... }` del tenant se aplicaría
  al panel de configuración entero y lo desmaquetaría. El iframe tiene su propio documento.

El componente recuerda si lo que recibió era un documento completo o un fragmento, y devuelve lo
mismo que le dieron: el modo seguro guarda un fragmento que va dentro del shell fijo y el
avanzado un documento entero — confundirlos rompe el render. Antes de escribir en el iframe se
quitan `<script>`, atributos `on-*` y `javascript:`; no sustituye al saneado del servidor (que
sigue corriendo al guardar), es la capa de esta pantalla, porque un borrador escrito en modo
avanzado todavía no pasó por ninguna.

**Lo que el interruptor sí sigue cambiando es cómo se GUARDA**, y eso no se tocó: el modo seguro
sanea con un allowlist estrecho que descarta tablas, `<img>` y `<style>`. Ahora se avisa en rojo
cuando el contenido los usa, con un botón para activar el modo avanzado. La diferencia entre
"lo decides tú" y "se borró y no sé por qué".

Quill sigue instalado: `Manual.vue` lo usa y ahí sí es la herramienta correcta (texto con
formato, no documentos).

### 17.4 Plantillas base seleccionables

`DocumentStarterLibrary` + `config/document_template_starters.php` +
`resources/document-starters/{tipo}/{slug}.html`. Cuatro plantillas: la base del sistema para
cada uno de los 3 tipos, ya editables, y el **Contrato único CRC** a dos columnas.

Los cuerpos son **HTML plano y no vistas Blade**, a propósito: Blade interpretaría cada
`{{marcador}}` como una expresión PHP y reventaría al compilar. El catálogo lleva además el modo
y el papel con los que cada plantilla tiene sentido, y el frontend los aplica al cargarla — el
CRC en A4 vertical sale descuadrado, y en modo seguro el sanitizer le quitaría las tablas.

El `slug` llega por URL y es entrada del usuario: sólo se convierte en ruta de disco **después**
de existir en el catálogo. Concatenarlo directamente sería un salto de directorio
(`../../../.env`), y hay una prueba dedicada.

### 17.5 El contrato CRC pasó de 6 páginas a 2 midiendo, no razonando

La primera versión copiaba la estructura del original: una tabla de dos columnas donde cada celda
contenía media hoja de texto. Renderizada de verdad daba **6 páginas** en horizontal para un
documento diseñado como 2.

La causa es la limitación de dompdf ya registrada en § 15: parte una tabla **entre filas**, pero
no parte una **celda**. Con dos celdas gigantes no tiene dónde cortar y lo empuja todo. La
solución fue invertir la estructura: una sola tabla con siete filas cortas, una sección por
celda, de modo que ninguna celda llegue a ser más alta que la página. Mismo texto, mismo diseño
a dos columnas, **2 páginas**.

Vale como regla para cualquier plantilla futura: en dompdf, el layout a dos columnas se hace con
muchas filas cortas, nunca con dos columnas largas.

### 17.6 Estado

Suite completa: **445 pruebas en verde** (434 antes, +11: 6 de `DocumentStarterLibraryTest`,
5 de `DocumentTemplateControllerTest`). Dos de ellas son las que impiden que una plantilla base
rota llegue a producción: ninguna puede usar un marcador que el sistema no resuelva, y todas
tienen que renderizar un PDF real sin disparar avisos.

---

## 18. El PDF salía con los textos montados: el editor mentía sobre el ancho — 2026-08-06

### 18.1 El reporte

Con el editor visual ya funcionando (§ 17), el tenant reportó que **lo que ve en el editor no es
lo que sale en la vista previa**: el PDF traía los textos y las cajas superpuestos, las imágenes
mal, y lo mismo al firmar un contrato real. Además pidió los formatos regulados de más países.

### 18.2 No era dompdf portándose raro: era aritmética

La causa se calcula, no se adivina. A 96 dpi (el `dpi` de `config/dompdf.php`) un A4 vertical
mide 794 px, y dompdf mete 1.27 cm de margen por lado = 96 px en total, así que deja **698 px
imprimibles**. El contrato del tenant es a dos columnas con las cajas internas declaradas a
475 px cada una: pide **~950 px**.

dompdf encoge la tabla exterior a 698 px, pero **no encoge una tabla interna con ancho fijo**:
la deja desbordarse. Las cajas de la columna izquierda se salen sobre la derecha y el resultado
es exactamente lo que muestra el reporte — la caja "INFORMACIÓN DEL SUSCRIPTOR" invadiendo
"CESIÓN", y 8 páginas donde el original tiene 3.

Las cifras coinciden con las medidas el 2026-08-05 (§ 15.3: ~698 px vertical, ~1027 px
horizontal), lo que confirma el modelo: **ancho imprimible = papel a 96 dpi − 96 px**.

**Por qué el editor no lo mostraba.** El iframe era tan ancho como el panel de configuración,
o sea 1300-1600 px. Un diseño de 950 px cabía de sobra ahí. El editor no estaba mintiendo sobre
el HTML: estaba mintiendo sobre **el papel**.

### 18.3 Qué se hizo

`HtmlDocumentEditor` fija el ancho del body al área imprimible real y pinta la hoja sobre fondo
gris. Encima dibuja los cortes de página con `html::before` — un pseudo-elemento, que no existe
en el DOM y por tanto no puede acabar dentro del HTML guardado. La misma hoja de estilos marca
las `<img>` remotas en rojo translúcido, porque el navegador sí las descarga y dompdf no
(`enable_remote = false`): sin marcarlas, el editor prometía una imagen que el PDF nunca iba a
mostrar. Todo eso vive en un `<style>` con id conocido que `readValue()` elimina de una copia
del documento antes de serializar, junto con el `contenteditable` del body.

El componente emite además una medición (`@fit`) y la pantalla la convierte en un aviso con los
números exactos y un botón para girar la hoja.

**Un bug propio, encontrado al revisar:** la primera versión de la medición usaba
`Math.max(body.scrollWidth, documentElement.scrollWidth)`. `documentElement.scrollWidth` es el
ancho del **iframe**, no del contenido — siempre mayor que la hoja — así que habría dado "no
cabe" en el 100 % de los documentos, incluidos los que caben de sobra. Sólo sirve
`body.scrollWidth`, porque el ancho del body está fijado al de la hoja.

### 18.4 Lo que NO se resolvió, y por qué se deja escrito

El editor es un navegador; el PDF lo genera dompdf, que implementa un subconjunto pobre de
CSS 2.1. Las tres causas reportadas (ancho de hoja, cortes de página, imágenes remotas) ya
están cubiertas, pero `float`, `position` y flexbox seguirán comportándose distinto entre los
dos. **La paridad exacta exige cambiar el motor de PDF por un navegador headless** (Browsershot
o Gotenberg), lo que significa meter Chrome en el droplet: es una decisión de infraestructura,
no un refactor. Anotado como **P-15**.

### 18.5 Plantillas base de seis países

Se sumaron cinco formatos regulados a los dos que ya había: México (IFT, en tamaño **Carta**),
Argentina (ENACOM), Perú (OSIPTEL), Chile (SUBTEL) y Bolivia (ATT). Cada uno lleva las secciones
propias de su regulador — velocidad mínima garantizada del 40 % en Perú, baja por el mismo medio
de contratación en Argentina, Carta de Derechos del IFT en México, descuento de oficio por
indisponibilidad en Chile.

Todos usan una sola columna en vertical, a diferencia del colombiano: el formato a dos columnas
es una particularidad del "contrato único" de la CRC, y una columna es además mucho más seguro
en dompdf. Verificado renderizando los 9: **1 o 2 páginas cada uno**, con el papel correcto y
sin marcadores inválidos.

Los formatos son la **estructura** que exige cada regulador, no asesoría jurídica ni
cumplimiento certificado; llevan huecos marcados en cursiva para completar y así está dicho en
la propia pantalla y en el manual.

### 18.6 Estado

Suite completa: **445 pruebas en verde**. Las dos pruebas que blindan las plantillas base
(marcadores válidos + PDF real sin avisos) recorren el catálogo, así que cubrieron las cinco
nuevas sin tocar el código de prueba.

---

## 19. Borrar un cliente pasa a ser un borrado real, sin residuos — 2026-08-06

### 19.1 Qué estaba mal

`CustomerProfileController::destroy()` hacía sólo `$profile->delete()` + `$user->delete()` y
confiaba en las claves foráneas en cascada. Eso limpia bien las tablas que **sí** tienen la
clave (facturas, pagos, documentos, servicios, arrastres, bitácoras de facturación y de cortes,
mensajes y adjuntos de tickets), pero dejaba tres clases de basura que ya nadie iba a poder
limpiar:

1. **Los archivos en S3.** `Storage::disk('s3')->delete()` sólo se ejecutaba en
   `CustomerDocumentController::destroy()`, o sea al borrar **un** documento a mano. La cascada
   ocurre dentro de PostgreSQL, que jamás pasa por PHP: desaparecían las filas de
   `customer_documents` y los objetos —contratos firmados, fotos de instalación— se quedaban en
   el bucket para siempre, sin nada que apuntara a ellos. Datos personales, pagando
   almacenamiento y sin forma de localizarlos.
2. **La configuración en el router.** No se llamaba a ningún manager de MikroTik. El cliente
   borrado **seguía navegando**, y sin ficha en ISPWatch ya no quedaba de dónde sacar la IP para
   ir a limpiarlo a mano. Fuga de ingreso silenciosa.
3. **Filas huérfanas** en las tres tablas que tienen columna de cliente pero **no** clave
   foránea, sólo un índice: `customer_installations`, `bulk_provision_runs` y
   `prospects.converted_user_id`.

Verificado contra `information_schema` del esquema real, no supuesto. `User` **no** usa
`SoftDeletes` pese a tener `deleted_at` en `$casts`: el borrado siempre fue real.

### 19.2 Qué se hizo

Dos piezas nuevas:

- **`App\Services\MikroTik\CustomerDeprovisionManager`** — la contrapartida de borrado que no
  existía. Todos los managers tenían sólo métodos `ensure*` (crear/actualizar). Barre secret y
  sesión PPPoE, simple queue, usuario y sesión de HotSpot, lease DHCP, entradas de address-list
  (PCQ y suspendidos), ARP estático y la regla de amarre.
- **`App\Services\CustomerDeletionService`** — orquesta el borrado completo.

### 19.3 El orden de las operaciones, que no es arbitrario

1. **Tomar la identidad de red antes de tocar nada.** Una vez borrado el cliente no hay de dónde
   sacar IP, usuario PPPoE ni MAC.
2. **Limpiar el router PRIMERO.** Si fallara después del borrado quedaría un cliente navegando
   sin ningún registro de quién era: irrecuperable. Al revés —router limpio, borrado fallido— el
   cliente sigue en ISPWatch y se re-aprovisiona con un clic.
3. **Borrar en base de datos** dentro de una transacción, con las tres tablas huérfanas
   explícitas antes del cliente.
4. **Borrar los archivos de S3 después del commit.** S3 no es transaccional: hacerlo antes
   significaría borrar los archivos de un cliente que sigue existiendo si la transacción se
   revierte.

**Un fallo al limpiar el router NO aborta el borrado** — un router caído dejaría clientes
imposibles de eliminar — pero se reporta explícitamente en el mensaje de la respuesta y en el
log, y el frontend lo muestra como aviso y no como éxito.

### 19.4 Detalles que no son evidentes

**Las fotos de instalación se recogen por `installation_id`, no por `customer_id`.** Esa columna
es nullable desde que las instalaciones pueden colgar de un prospecto, así que filtrar sólo por
cliente habría dejado fuera justamente el residuo más numeroso.

**El prospecto se desliga, no se borra.** Es un registro comercial propio que sobrevive al
cliente; lo único que quedaría colgando es el vínculo, y eso es lo que se pone a `NULL`.

**Todo el barrido del router va en un solo `ssh-exec`.** Cada viaje al CORE cuesta ~15 s, y no se
sabe de antemano por qué método estaba controlado el cliente: el método del router pudo cambiar
después del alta, dejando restos del anterior. Barrer todos los recursos por sus claves es más
barato y además limpia esos restos.

**Cada sentencia va envuelta en `:do { } on-error={}`.** En RouterOS un `remove [find ...]` que no
encuentra nada es un **error**, no un no-op: sin el envoltorio, el primer recurso ausente
abortaría el resto del barrido.

**Sin ninguna clave por la que buscar, no se manda nada.** Un `find` sin criterio borraría
recursos de otros clientes — el peor error posible en esta clase. Hay una prueba dedicada.

**La IP y la MAC se interpolan sin comillas**, así que se validan con `FILTER_VALIDATE_IP` y una
expresión regular canónica antes de entrar al script; un valor con formato inválido se descarta
en vez de llegar al router. Los nombres van entre comillas y se escapan con la misma regla que el
resto de managers.

### 19.5 Una divergencia dev/prod encontrada de paso

`customer_documents.customer_id` era **nullable en producción pero NOT NULL en sqlite**: la
migración `2026_05_27_223002` sólo escribió las ramas de pgsql y mysql. Como la suite corre en
sqlite, era imposible probar el caso real de una foto de instalación sin cliente — que es
exactamente la fila que ninguna clave foránea arrastra. Se corrigió con
`2026_08_06_120000`, limitada a sqlite: en pgsql la columna ya es nullable y relanzar un
`change()` allí arriesgaría la clave foránea con ON DELETE CASCADE sin ganar nada.

Es el mismo patrón ya registrado en la bitácora: las migraciones con SQL específico de un motor
tienen que cubrir **todos** los que se usan, o el entorno de pruebas deja de representar a
producción justo en el caso que importa.

### 19.6 Estado

Suite completa: **458 pruebas en verde** (445 antes, +13: 7 de `CustomerDeletionCleanupTest`,
6 de `CustomerDeprovisionManagerTest`). Cierra **P-16**.

**Queda una decisión de producto abierta:** un cliente con facturas pagadas es historia contable
y hoy se va entero. Si se quiere conservar, el camino es archivar (`SoftDeletes`) en vez de
borrar, y no se hizo porque cambia la semántica del módulo entero, no sólo este método.

---

## 20. La conversión de prospecto tiraba los datos técnicos de la orden — 2026-08-06

### 20.1 El síntoma reportado

*"Una vez que se cargan los datos del cliente cuando es prospecto y luego se llenan los datos
técnicos en detalle, no queda guardado al intentar convertir en cliente esta parte."*

Y, sobre la misma pantalla: hay que poder **elegir la IP de un desplegable, la del cliente, no
la local, porque se confunde**.

### 20.2 Tres causas distintas, no una

**1. El alta nunca leía la hoja de la orden.** `CustomerAdd.vue::loadProspect()` copiaba del
prospecto los datos personales y la fecha de instalación, y ahí paraba. Todo lo que el técnico
había cargado en `customer_installations.sheet` —core, plan, sectorial/caja, IP, credenciales
PPPoE, MAC del módem— se quedaba en la orden: la sección *Configuración del Servicio* salía en
blanco y había que digitarla de nuevo. Para el operador eso es indistinguible de "no se guardó".

**2. En cores PPPoE la IP del cliente se descartaba al guardar.** `buildSheetPayload()` hacía
`delete payload.client_ip` cuando el core tenía PPPoE activo. Ese dato **sí** existe en PPPoE
(es la IP que termina asignada al abonado, y la que el alta necesita); se borraba del payload
antes de salir del navegador, así que el backend nunca lo veía. Escribirlo y encontrarlo vacío
después era el comportamiento esperado del código.

**3. La tarjeta *Conexión / Red* no tenía botón de guardar.** El único `Guardar hoja` vivía en
la tarjeta siguiente (*Hoja técnica de instalación*) y guardaba las dos, pero nada en pantalla
lo decía. Llenar la primera tarjeta y salir perdía el trabajo, sin ningún aviso.

Encima, en cores PPPoE el campo *IP del cliente* estaba oculto (`v-if="!isPppoeRouter"`) y el
único selector de IPs visible era el de la **IP local** del secret. De ahí la confusión
reportada: el técnico llenaba la IP local creyendo que asignaba la del abonado.

### 20.3 Qué se hizo

- `applyInstallationSheet()` en `CustomerAdd.vue` vuelca la hoja sobre el formulario de alta.
  **Sólo rellena campos vacíos**: lo que el operador ya escribió manda. El router se asigna
  junto con el plan en el mismo tick, para que el watcher que descarta planes incompatibles con
  el modo de control del core vea el par completo y no borre el plan de la orden. Si el
  elemento de red es una caja **NAP**, activa el modo fibra y sube por `parent_id` hasta la OLT
  (con un `Set` de visitados: un árbol mal armado no puede colgar la pantalla).
- Si la orden elegida no tiene hoja, se busca la más reciente que sí la tenga — el técnico pudo
  llenarla en una visita anterior.
- Se dejó de borrar `client_ip` del payload en cores PPPoE, y el campo se pide **siempre**.
- Botón **Guardar datos técnicos** en la tarjeta *Conexión / Red* (mismo `saveSheet`).
- Desplegable de IPs libres pegado al campo, en las tres pantallas (`CustomerAdd`,
  `CustomerEdit`, `InstallationDetail` vía `IpRangeAnalyzer`), con el título del analizador
  diciendo a cuál pertenece: *IP del cliente* o *IP local PPPoE*.

### 20.4 Decisiones de diseño

**El desplegable tiene tope de 512 IPs por segmento.** Un `/20` son 4.094 hosts: un `<select>`
con esa cantidad de opciones es inservible en un teléfono. La grilla del analizador sigue
mostrando el rango entero, así que no se pierde ninguna IP — sólo se acota el atajo.

**Una IP escrita a mano deja el desplegable en blanco** en vez de mostrar otra seleccionada.
Mentir sobre cuál está elegida es peor que no mostrar nada. Por lo mismo, en *Editar cliente* la
IP actual se agrega como grupo aparte ("Asignada actualmente"): figura como ocupada —es suya— y
si no se agregara, el desplegable saldría vacío en cada edición.

**Prellenar sin pisar.** `setIfEmpty()` no toca un campo con valor. Si el operador corrigió algo
antes de que llegara la respuesta del prospecto, su valor sobrevive.

### 20.5 Deuda aceptada

El **puerto NAP** no se captura en la hoja de instalación, así que en fibra hay que escribirlo a
mano en el alta aunque todo lo demás venga prellenado (`MEJORAS_RECOMENDADAS.md` P-17).

---

## 20. El PDF no se parecía al editor porque el modo avanzado estaba apagado — 2026-08-06

### 20.1 El reporte

Con el editor mostrando el contrato CRC del tenant perfectamente maquetado, la vista previa
devolvía **la plantilla base del sistema** (cláusulas 1 a 3.5 con datos de ejemplo) y el
contenido del tenant desmaquetado al final, en 10 páginas.

### 20.2 La causa, medida

El tenant editaba un documento HTML completo con el **modo avanzado apagado**. El editor visual
es un iframe: un navegador que entiende todo y lo dibuja bien. Pero al renderizar, el modo seguro
pasa el cuerpo por `TemplateSanitizer` —allowlist estrecho— y lo incrusta dentro del shell fijo.

Medido sobre el contrato real del tenant:

| | Modo avanzado | Modo seguro |
|---|---:|---:|
| Bytes conservados | **95 %** | 51 % |
| Tablas | 2 | 2 |
| Imágenes | 2 | **0** |
| `width` / `background-color` | conservados | **0** |

Las tablas sobreviven, pero **sin anchos ni colores**: exactamente lo que sostiene un diseño a
dos columnas. Por eso el resultado no es "parecido pero peor", es otro documento.

Ya existía un aviso rojo en el editor, pero sólo hablaba de lo que pasa **al guardar** y estaba
lejos del botón. El momento en que el usuario descubre el problema es al previsualizar.

### 20.3 Qué se hizo

- **`TemplateDiagnostics::inspectRenderMode()`** — nuevo `kind: needs_advanced_mode`, el primero
  en severidad. `inspect()` recibe ahora el modo con el que se va a renderizar; `null` significa
  "no lo compruebes" (plantillas base, donde el modo lo decide quien las carga).
- **Confirmación antes de previsualizar.** Si el borrador es un documento completo y el modo
  avanzado está apagado, el editor lo dice antes de generar el PDF y ofrece activarlo. Se puede
  seguir adelante igual — a veces se quiere ver justamente eso.

### 20.4 Un segundo bug, del mismo contrato

`{{plan.valor_mensual}` (una sola llave de cierre) y `{{ cliente.cedula&nbsp;}}` (un `&nbsp;`
dentro) **no se blanquean: se imprimen tal cual en el PDF**. `PlaceholderResolver::apply()` sólo
reconoce `{{nombre.campo}}` bien formado; lo que no coincide con ese patrón ni siquiera es un
marcador para él, así que pasa como texto.

Es un síntoma distinto —"me sale un texto raro" en vez de "me sale vacío"— y por eso el escaneo
de marcadores no lo veía: sólo miraba los bien formados. Nuevo `kind: malformed_placeholder`,
que busca `{{...}` y `{{...}}` con contenido inválido y descarta los que sí coinciden con el
patrón real del resolver, para no reportar dos veces lo mismo.

Verificado contra el resolver real antes de escribir el código:

```
ENTRADA : A: {{plan.valor_mensual} B: {{plan.valor_mensual}} C: {{ cliente.cedula&nbsp;}}
SALIDA  : A: {{plan.valor_mensual} B: 80.000 C: {{ cliente.cedula&nbsp;}}
```

### 20.5 Sobre las líneas rojas del editor

Las guías de corte de página son **una regla, no una paginación**. El editor es un navegador
mostrando un flujo continuo: no reflowea el contenido para respetarlas, y un párrafo que las
cruza se queda cruzándolas. En el PDF, dompdf **sí** empuja a la página siguiente el bloque que
no cabe — salvo dentro de una celda de tabla, donde recorta sin avisar (§ 15). Las líneas sirven
para ver *dónde* va a cortar, no para forzar el corte.

### 20.6 Estado

Suite completa: **578 pruebas en verde** (573 antes, +5 de `TemplateDiagnosticsTest`).

---

## 21. El PDF no se parecía al editor: cuatro causas medidas — 2026-08-06

### 21.1 El reporte

> "El texto está encima de las líneas rojas, pero al descargar el PDF de la vista previa se ve
> horrible. Necesito que lo que se vea en el render sea sí o sí lo que se va a ver en el PDF, y
> que se previsualice la imagen del logo."

Sobre el mismo contrato CRC de § 20. La § 18 ya había metido el editor dentro de la hoja real y
la § 20 ya avisaba del modo seguro, pero seguía habiendo una brecha entre pantalla y PDF. Esta
vez no era una causa: eran cuatro, y tres de ellas silenciosas.

### 21.2 Causa 1 (la grave): el sanitizer borraba las reglas `body { … }`

`Filter.ExtractStyleBlocks` valida cada selector contra los elementos de `HTML.Allowed` y
**descarta la regla entera** si no lo reconoce. `body` y `html` no están —ni pueden estar:
declararlos lanza *"Element 'body' is not supported"*— así que toda regla que aplicara al
documento completo desaparecía al guardar. Medido sobre un `<style>` típico de Word:

```
ENTRADA : body { font-family: Arial, sans-serif; font-size: 11px; width: 900px; }
          html { margin: 0; }
          .tbl { width: 100%; }
          @media print { body { font-size: 10px; } }
SALIDA  : .tbl { width:100% }
          @media print { }
```

Ahí es exactamente donde una plantilla exportada de Word o de otro panel pone su tipografía
base. El PDF salía con los defaults de dompdf (Times 16 px) mientras el editor mostraba la
letra del tenant: el mismo documento, distinto en cada lado, **sin que nada fallara**.

Arreglo: enmascarado de ida y vuelta. Antes de purificar, los selectores `html`/`body` de cada
`<style>` se reescriben como clases (que HTMLPurifier sí acepta) y después se devuelven a su
nombre. El CSS se recorre carácter a carácter para tocar sólo la parte de **selector**, no las
declaraciones, incluidas las reglas anidadas en un `@media`. Las declaraciones siguen pasando
por el mismo allowlist: `position`, `behavior` y `url()` sobre `body` se caen igual, con test
dedicado.

> **Deuda asumida:** las plantillas guardadas antes de hoy ya perdieron esas reglas en disco.
> No hay migración posible —el original no se conservó—; hay que volver a pegar el HTML.
> Anotado en `MEJORAS_RECOMENDADAS.md` y en el manual de usuario.

### 21.3 Causa 2: el editor tenía su propia copia de la geometría, y estaba mal

`HtmlDocumentEditor.vue` calculaba el área imprimible con constantes propias: milímetros de
papel y "margen de dompdf = 48 px por lado". El margen real de dompdf es `@page{margin:1.2cm}`
= 45 px. Dos copias del mismo número en dos lenguajes, y nada las ataba.

| | Editor (antes) | Real |
|---|---|---|
| A4 vertical | 698 × 1027 px | **703 × 1032 px** |
| Margen/lado | 48 px (1,27 cm) | **45 px (1,2 cm)** |

5 px por lado no rompen un documento, pero son la prueba de que la copia podía derivar sin que
nadie se enterara — y ya había derivado.

Arreglo: `App\Services\Templates\PdfPageGeometry` como única definición, y el frontend deja de
calcular: pide `page_metrics` a `GET /document-templates/{type}`. `compileAdvanced()` inyecta
además un `@page{margin:1.2cm}` explícito en el PDF; no cambia cómo se ve nada (es el default
que dompdf ya aplicaba), pero fija el contrato para que el editor no tenga que adivinarlo.

`PdfPageGeometryTest` no comprueba la aritmética: lee los valores del dompdf **instalado**
(`lib/res/html.css`, `CPDF::$PAPER_SIZES`, `Css\Style::$default_line_height`,
`$default_font_size`) y del Blade de cada shell, y falla si se separan. Es la red que faltaba
la primera vez.

### 21.4 Causa 3: los defaults del navegador no son los de dompdf

Aun con la misma hoja y el mismo HTML, el texto caía en otro sitio:

| | Navegador | dompdf |
|---|---|---|
| `body` margin | 8 px | 0 |
| `line-height: normal` | ~1.15 (métricas de la fuente) | **1.2** (`Style::$default_line_height`) |
| Familia por defecto | Times New Roman | `serif` → Times-Roman |

El `line-height` es el caro: un 4 % de deriva vertical es casi una línea por página, y por eso
los cortes de página del editor no coincidían con los del PDF ni con la hoja bien medida.
`editorBaseCss()` fija los tres en el iframe (sólo en el editor: el PDF no cambia).

Y una cuarta diferencia, que sólo aplica al **modo seguro**: ahí el fragmento no es el
documento, va dentro de `.custom-block` del shell fijo. El editor lo mostraba en Times 13 px
mientras la factura salía en DejaVu Sans **9 px** — el mismo párrafo ocupaba casi el doble en
pantalla. `editorFragmentCss($type)` copia la tipografía de cada shell, y un test la lee del
Blade para que no puedan separarse.

### 21.5 Causa 4: el logo sólo se veía abriendo el PDF

`{{empresa.logo}}` era texto en el editor. Ahora se dibuja como la `<img>` real, con las mismas
medidas que `documents/blocks/logo.blade.php`. La sustitución se hace **sólo en posiciones de
texto** (el HTML se parte en etiquetas y contenido; las etiquetas se devuelven intactas), por el
mismo motivo que `BlockMarkerInjector` no inserta bloques dentro de atributos: sustituir dentro
de un `alt="{{empresa.logo}}"` metería una etiqueta dentro de otra. `readValue()` lo devuelve a
texto sobre la copia que serializa, así que **la URL nunca se guarda** — si se guardara, cambiar
de logo dejaría los documentos con el viejo para siempre.

De paso, `URI.AllowedSchemes` acepta ahora `data`: es el único esquema que produce una imagen
que de verdad sale en el PDF (`enable_remote = false` mata http/https). No es un pase libre —
HTMLPurifier sólo admite `image/jpeg|gif|png`, comprueba el tipo **real de los bytes** y
reescribe la URI; SVG queda fuera porque puede llevar script.

### 21.6 Lo que zanja la duda: el PDF real al lado del editor

Las cuatro causas se arreglaron, pero el editor sigue siendo un navegador imitando a dompdf y
esa imitación tiene un techo (`float`, `position`, flexbox). En vez de prometer una paridad que
no se puede sostener, el editor muestra ahora el **PDF de verdad** en un panel a la derecha:
mismo endpoint `preview`, mismo `TemplateRenderer`, mismo dompdf que los documentos reales, con
*debounce* de 1,2 s. Las respuestas que llegan desordenadas se descartan por id de petición, y
mientras se regenera se sigue viendo el anterior — poder comparar el antes y el después de un
cambio es la mitad del valor.

Es la única forma honesta de cumplir "lo que se ve es lo que se imprime": no imitándolo mejor,
sino enseñando el original.

### 21.7 Y una quinta diferencia, ahora avisada

dompdf no lee las fuentes del sistema: sólo conoce las 14 base del PDF y las tres DejaVu que
trae empaquetadas. Una plantilla de Word con `font-family: Calibri` se ve perfecta en el editor
y en el PDF cae a Times, más angosta — el texto ocupa distinto y los saltos de página se mueven.
No se puede arreglar sin instalar fuentes, así que se avisa: nuevo `kind: unsupported_font`, que
**no** salta si la pila termina en una familia conocida (`Calibri, Arial, sans-serif` sí
funciona, porque dompdf recorre la lista) — el ruido es lo que hace que se ignore el panel
entero.

### 21.8 Estado

Suite completa: **599 pruebas en verde** (593 antes de empezar; +9 de `PdfPageGeometryTest`,
+6 de `AdvancedTemplateSanitizerTest`, +3 de `TemplateDiagnosticsTest`, +2 de
`DocumentTemplateControllerTest`).

---

## 22. Las tarjetas de Inventario contaban dispositivos, no catálogos — 2026-08-06

**Síntoma.** Con proveedores y sucursales ya creados, las cuatro tarjetas de
`resources/js/pages/Inventory.vue` mostraban **0**. Sólo empezaban a subir después de registrar
un dispositivo.

**Causa.** `calculateStats()` derivaba las cuatro cifras del array `devices`: los proveedores
eran `new Set(devices.map(d => d.provider_id))`, las sucursales lo mismo con `branch_id`, y "En
stock" era `devices.filter(d => d.stock_id).length`. Es decir, no contaba los catálogos sino
**cuántos catálogos distintos referenciaba el inventario** — con el inventario vacío, cero por
definición. La página ya cargaba `providers` y `branches` para los filtros; nadie los usaba para
las tarjetas.

**Arreglo.** `stats` pasa de `ref` recalculado a la mano a `computed` sobre los cuatro
catálogos, y se añade `loadStocks()` (`GET /inventory-stock`, mismo permiso
`view_inventory,view_support` que ya usaban los otros dos) porque el catálogo de modelos no se
cargaba en esta pantalla. Al ser `computed` desaparece la otra mitad del problema: `stats` sólo
se refrescaba desde `loadDevices()`, así que aunque los catálogos llegaran después no movían las
tarjetas.

**Efecto de contrato.** "En stock" cambia de significado: antes era *dispositivos con modelo
asignado*, ahora es *modelos en el catálogo*. Es lo que el nombre de la tarjeta y las otras tres
ya prometían — cada tarjeta cuenta su propia sección del menú de Inventarios.

---

## 23. Custodia de inventario, consumibles y kardex — 2026-08-06

**Lo que se pidió.** Que un técnico sólo pueda instalar los equipos que tiene él; que quede
registro de los movimientos; que una instalación pueda llevar varios equipos y no uno solo
(«agregué una LDF pero no me deja un router, el plato, los RJ»); y que *Modelo de antena*
desaparezca porque ese dato ya viene del equipo cargado.

### 23.1 De dónde partía

Tres limitaciones encadenadas, todas en el mismo sitio:

1. La hoja guardaba **un** `sheet.inventory_device_id` dentro de su JSON. Una visita = un equipo.
2. El filtro de "equipos disponibles" del frontend comparaba el custodio contra el **id del
   cliente**: `d.user_id === installation.customer_id`. Como esos dos identificadores nunca
   coinciden, la condición se resolvía por el `!d.user_id` de la izquierda y **salía cualquier
   equipo sin asignar, sin importar quién lo tuviera**.
3. No existía ninguna tabla de movimientos, y `inventory_device` no sabía decir "instalado".

Los consumibles directamente no existían: los RJ45 y el cable se escribían a mano en el campo de
texto *Materiales utilizados*.

### 23.2 El catálogo decide cómo se cuenta

`inventory_stock.is_serialized` parte el inventario en dos mundos que no se mezclan. Con serial:
una fila por aparato, como siempre. Por cantidad: **ninguna** fila por unidad y un saldo por
custodio en `inventory_balances`. Registrar 500 RJ45 uno por uno no lo iba a hacer nadie, y sin
esa alternativa el material seguiría fuera de todo control.

El custodio de un saldo es polimórfico (`holder_type` + `holder_id`, NOT NULL, sin FK) y no dos
columnas nulables `branch_id`/`user_id`. El motivo es el índice único
`(tenant_id, stock_id, holder_type, holder_id)`: PostgreSQL considera **distintos** dos NULL, así
que con columnas nulables el índice dejaría entrar saldos duplicados del mismo material — el bug
clásico que hace que un inventario deje de cuadrar sin que nadie sepa cuándo empezó. Se acepta a
cambio que borrar una sucursal deje saldos huérfanos: un saldo huérfano se ve y se traspasa, uno
borrado en cascada no se recupera.

### 23.3 `status` como árbitro de la custodia

`inventory_device` ya tenía `user_id` y `branch_id`, pero nada decía cuál de los dos mandaba. Un
equipo con las dos llenas podía estar en la bodega o en la mochila del técnico. Ahora `status`
(`stock` / `assigned` / `installed` / `retired`) decide qué columna es el custodio real, y la
migración hace el backfill respetando lo que la tabla ya significaba: lo que tenía "asignado a"
queda en `assigned`, el resto en `stock`. Ningún equipo existente cambia de dueño.

### 23.4 Todo pasa por `InventoryLedger`

Cada operación hace dos cosas que tienen que ocurrir juntas o no ocurrir: mover la existencia y
escribir la línea del kardex. Si eso viviera en los controladores, tarde o temprano alguno movería
existencias sin registrar el movimiento y el historial dejaría de explicar el saldo —que es
exactamente el problema que el módulo vino a resolver. Por eso el servicio es el único que toca
`inventory_device.status`, `inventory_balances` e `inventory_movements`, siempre en transacción, y
los saldos se leen con `lockForUpdate()` salvo en SQLite (donde corre la suite y no hay
concurrencia real).

`inventory_movements` es **append-only**: un movimiento equivocado se corrige con el contrario,
como en contabilidad. `device_serial` duplica el serial a propósito para que la traza sobreviva
al borrado del equipo.

### 23.5 La regla de quién puede tomar qué

Lo suyo siempre; la bodega sólo con `view_inventory`; la mochila de otro técnico, nadie.

Con una excepción que el trabajo real exige: en una orden también se puede descargar lo que carga
el **técnico asignado a esa orden**, aunque quien llene la hoja sea la secretaria. Sin ella,
cualquier hoja capturada en oficina obligaría a traspasar antes los equipos a nombre de quien
digita, y el kardex acabaría diciendo una mentira para poder registrar una verdad.

La pantalla de **Entregas** sí mueve equipos de cualquier custodio —recoger lo que un técnico no
usó es su función—, pero exige `view_inventory` y deja el traspaso escrito. La distinción es
entre *mover* con rastro y *consumir* en silencio.

### 23.6 Dos trampas que costaron encontrar

**La relación no podía llamarse `equipment()`.** `customer_installations` ya tiene una **columna**
`equipment` (el texto libre "equipo previsto" que se escribe al agendar). Eloquent resuelve
primero el atributo, así que `$installation->equipment` habría seguido devolviendo el string
incluso después de un `loadMissing()`, y la vista del PDF habría hecho `->count()` sobre un
texto. Se llama `equipmentItems()`.

**`/inventory/movements` se registra antes que `/inventory/{inventory}`.** Al revés, el parámetro
se traga la ruta literal y `movements` llega al controlador como si fuera un id.

### 23.7 Qué cambió de cara al usuario

- La hoja tiene un bloque **Equipos y materiales usados** con varias líneas, agrupadas por
  custodio, y un botón **Devolver** por línea.
- **Modelo de antena** desaparece: el primer equipo cargado rellena marca, modelo, MAC y serial.
  *Materiales utilizados* sigue existiendo pero pasa a ser explícitamente para lo que no está en
  el inventario.
- El PDF de la hoja imprime la lista de equipos **con serial** — es lo que el cliente firma que
  recibió.
- Dos pantallas nuevas: **Entregas y traspasos** y **Movimientos**.
- El cobro de adicionales ya sólo ofrece los equipos **realmente descargados** en esa
  instalación, para que factura y acta no puedan decir cosas distintas.

### 23.8 Estado

611 pruebas en verde (599 antes; +12 de `InventoryCustodyTest`, que cubre el filtro por custodia,
el rechazo de equipo ajeno, el descuento por cantidad, el saldo insuficiente, la devolución, el
traspaso, la entrada sin origen y el kardex por custodio).

### 23.9 Los tres cabos sueltos, cerrados — 2026-09-11

Al entregar el § 23 quedaron anotados tres cabos (P-19 en `MEJORAS_RECOMENDADAS.md`). Ninguno
bloqueaba el uso, y por eso sobrevivieron un mes. Se cerraron juntos en KAN-77.

**1 · Cambiar cómo se cuenta un modelo que ya tiene existencias.** `is_serialized` decide de dónde
salen las cantidades: de `inventory_device` (una fila por aparato) o de los saldos por custodio en
`inventory_balances`. Al cambiarlo, lo registrado bajo la forma anterior deja de mirarse —no se
borra, se vuelve invisible, que en contabilidad es peor: nadie se entera de que faltan—.

El backend no lo impedía; lo impedía la pantalla, y el propio docblock de `rules()` daba eso por
hecho. Pero **una interfaz no es una restricción**: la API estaba abierta y un formulario con
estado viejo bastaba. Ahora `rechazarCambioDeConteoConExistencias()` devuelve 422 nombrando cuántas
existencias estorban y cómo dejarlas en cero — un "no se puede" a secas obliga a adivinar qué
mover.

**2 · Saldos huérfanos.** Borrar una sucursal o un usuario no borra sus saldos, y es deliberado.
Pero sólo se veían consultando la tabla a mano, así que en la práctica era material perdido.
`GET /api/inventory/orphan-balances` los lista y la pantalla de Movimientos los muestra arriba, con
un botón para traspasarlos.

Lo que no era obvio al empezar: **listarlos no alcanzaba**. `store()` validaba con
`assertHolderExists()` también el **origen** del traspaso, así que un saldo huérfano quedaba
visible y atrapado — la mitad inútil del arreglo. Ahora el origen se acepta si existe una fila de
saldo real suya con ese material (`assertOrigenUtilizable()`). No es un agujero: no se puede
inventar un origen para sacar existencias de la nada, y el **destino** sí tiene que existir, porque
mandar material a un custodio inventado lo haría desaparecer otra vez.

**3 · Importación por rango de `id`.** `recordEntries()` reconocía las filas recién insertadas por
`id > max(id) previo`. La nota original decía que el escenario ya estaba roto por otro motivo —la
deduplicación de seriales se cachea en memoria por instancia— y pedía que *quien arregle lo uno
arregle lo otro*. Un candado por empresa lo hace: `Cache::lock("inventory-import:tenant:{id}")`
serializa las cargas del mismo tenant y la segunda recibe un 409 con un mensaje que se entiende.

Serializar es la respuesta correcta y no un parche: son cargas manuales de un Excel, no un flujo
concurrente que haya que escalar. El TTL evita que un proceso muerto deje la empresa bloqueada, y
el `release()` va en un `finally` para que un archivo inválido no la deje trancada tampoco.

**Pruebas:** `InventoryStockSerializationChangeTest` (5), `InventoryOrphanBalancesTest` (7),
`InventoryImportConcurrencyTest` (4). La carpeta `tests/Feature/Inventory` pasa de 35 a 46.

---

## 24. El Panel de Finanzas era el acumulado histórico y no sabía de gastos — 2026-08-06

**Síntoma reportado.** «En la vista de facturación no se me están descontando los gastos, y
tampoco me lleva el balance mensual sino general desde siempre.»

**Lo que había.** `BillingController::getStats()` eran tres consultas sin un solo filtro:

```php
$totalInvoiced = Invoice::where('tenant_id', $tenantId)->sum('total');
$totalPaid     = Payment::where('tenant_id', $tenantId)->sum('amount');
$totalPending  = Invoice::where('tenant_id', $tenantId)->sum('balance_due');
```

Tres defectos, dos reportados y uno que apareció al mirar:

1. **Sin condición de fecha.** Las cuatro tarjetas eran el histórico completo del ISP y crecían
   para siempre.
2. **Los gastos no se consultaban.** La tabla `expenses` no aparecía. «Recaudado» era ingreso
   bruto; el panel nunca fue construido para restar nada.
3. **Sumaba facturas anuladas** (`void`/`cancelled`) y **pagos anulados** (`payments.status =
   void`). El listado de facturas sí las excluye desde hace tiempo, así que el panel y el listado
   daban cifras distintas para lo mismo. Además las anuladas inflaban lo facturado sin aportar
   pagos, así que **hundían la tasa de cobro**: el 77,34 % que se veía en pantalla era peor que
   el real.

Y un cuarto, de seguridad: el tenant salía del query param (`$request->tenant_id ?? $request->tenant`)
y el frontend lo mandaba desde `localStorage`. Cualquiera con `view_billing` podía pedir
`?tenant=<otra empresa>` y leer sus finanzas — la misma clase de agujero que la auditoría A-1
cerró en el resto de la API. Ahora sale de `$request->user()->tenant_id` y el frontend ya no lo
envía.

### 24.1 Flujo y saldo no se filtran igual

La decisión de diseño de fondo es que las tarjetas mezclaban dos naturalezas distintas:

- **Flujo** (facturado, recaudado, gastos): sólo significan algo dentro de un periodo.
- **Saldo** (cartera): es un acumulado por definición.

Por eso el panel es mensual **salvo la cartera**, que sigue siendo de todos los meses y lo dice
en su propia etiqueta ("Cartera total · acumulada, no sólo de este mes"). Hacerla mensual habría
escondido la mora vieja, que es exactamente la que hay que perseguir.

### 24.2 El balance es de caja, no de causación

`balance = total_paid − total_expenses`, no `total_invoiced − total_expenses`. Un ISP de este
tamaño decide con caja: una factura emitida y no pagada no cubre la nómina. La cifra de
causación se puede añadir después como dato secundario si hace falta, pero no debe ser *el*
balance.

### 24.3 La tasa de cobro no es recaudado ÷ facturado

Al pasar a mensual aparece un problema que en el acumulado no existía: si se cobra mora vieja,
ese dinero entra en `total_paid` del mes pero pertenece a facturas de meses anteriores.
`total_paid / total_invoiced` daría tasas por encima del 100 % que no significan nada.

Se mide contra las facturas del propio mes, uniendo por `payment_allocations` (que ya existía y
guarda cuánto de cada pago se imputó a cada factura), y descartando los pagos anulados en el
join. La prueba `the_collection_rate_measures_the_months_own_invoices` fija justo ese caso:
250.000 recaudados en el mes, de los cuales 100.000 son de una factura de mayo → 75 %, no 125 %.

### 24.4 Los gastos son de otro permiso

El panel exige `view_billing`, pero los gastos viven bajo `view_expenses` (el rol Contabilidad
los ve; uno de sólo facturación, no). `total_expenses` y `balance` llegan en **`null`** —no en
`0`— cuando falta el permiso, y el frontend esconde esas dos tarjetas. Devolver `0` habría
mostrado un balance falso igual al recaudado.

### 24.5 El barrido encontró un segundo caso, peor de lo que parecía

Buscar el mismo patrón por todos los controladores dio un único resultado más:
`RouterController::getFreeIps()` leía `?tenant_id`/`?tenant` y, cuando no llegaba, **no aplicaba
filtro alguno** (`if ($tenantId) { $usedQuery->where(...) }`). Y el frontend nunca lo enviaba
(`routers.js` llama a `/routers/{id}/free-ips` a secas), así que en producción esa consulta
llevaba tiempo corriendo sin filtro: marcaba como ocupadas las IPs de **todos** los tenants y por
tanto escondía direcciones libres en el analizador de IPs del alta de cliente. No es fuga de
datos —sólo devuelve direcciones— pero sí un defecto funcional que nadie podía ver. Corregido con
el mismo criterio: tenant del usuario autenticado y filtro siempre aplicado.

### 24.6 Estado

620 pruebas en verde (611 antes; +9 de `BillingStatsTest`: filtro por mes, exclusión de anuladas,
gastos y balance de caja, cartera acumulada, tasa de cobro por `payment_allocations`, mes actual
por defecto, aislamiento entre tenants aun pidiendo otro por URL, ocultamiento de gastos sin
permiso y rechazo de un `month` mal formado).

---

## 25. API pública de solo lectura por llave — 2026-08-07

**Motivo:** un ISP cliente necesita leer sus propios datos (clientes, facturación, soporte)
desde un sistema externo. El requisito explícito fue «super seguro, sin inestabilidad, y que
sólo vea su propio tenant».

### 25.1 Lo que el código ya tenía en contra

Tres cosas del estado previo definieron el diseño más que cualquier preferencia:

1. **`customer_profile` no tiene `tenant_id`.** Su frontera es el join con `users`
   (`CustomerProfileController` lo hace explícito en cada consulta). Un endpoint nuevo que
   se olvidara del join devolvería la base de clientes **completa de la plataforma** sin dar
   ningún error. Es el fallo más caro posible aquí y el que dirigió toda la estrategia de
   pruebas.
2. **`CheckPermission` tiene bypass por `role_id == 1`.** Cualquier identidad con ese rol
   pasa cualquier control. Colgar la llave de un usuario era jugar con eso.
3. **`sanctum.expiration` es `null`.** Un token sin caducidad explícita vive para siempre.

### 25.2 Por qué la identidad NO es un usuario

Se descartó el «usuario-máquina» en `users`: heredaría el camino de login, aparecería en los
listados de Personal y bastaría un `role_id = 1` mal puesto para abrir la aplicación entera.
En su lugar, tabla propia `api_clients` — `Authenticatable` con `HasApiTokens`, sin
contraseña y **sin rol que asignar**, de modo que ese error deja de ser posible.

Lo que sí se reutiliza es el aislamiento: `api_clients.tenant_id` hace que el global scope de
`BelongsToTenant` funcione igual que con un humano. No se creó ninguna resolución paralela
«llave → tenant» que pudiera divergir de la del panel.

### 25.3 El hallazgo: la separación salió estructural, no por middleware

El diseño inicial ponía un middleware (`DenyApiClients`) en el grupo del panel para impedir
que una llave de integración alcanzara `/api/customers`. Al escribir los tests apareció algo
mejor: **el guard de Sanctum comprueba que el dueño del token sea del modelo del provider del
guard**.

De hecho eso mismo fue lo que primero rompió el `ping` con un 401: `guards.sanctum.provider`
es `users`, así que un token de `ApiClient` no autenticaba en ninguna parte. La solución no
fue relajar la comprobación sino aprovecharla — un guard propio:

```php
'api_key' => ['driver' => 'sanctum', 'provider' => 'api_clients'],
```

Con eso, un token de integración da **401** contra las rutas del panel y un token de usuario
da 401 contra `/api/v1/partner/*`, sin que nadie tenga que acordarse de nada al agregar
rutas nuevas. El test que esperaba el 403 de `DenyApiClients` pasó a esperar 401 y a
documentar por qué. El middleware se conservó como segunda capa: hoy no llega a dispararse,
y existe para que una regresión en `config/auth.php` no se vuelva una fuga silenciosa.

### 25.4 Decisiones de contrato

- **Controladores propios** en `Api/Partner/`, nunca los del panel: esos devuelven el modelo
  entero, con `pppoe_password`, `hotspot_password` y credenciales de router. Cada endpoint
  declara su `select()` con columnas explícitas, así que agregar mañana una columna sensible
  a una tabla no la publica sola.
- **Filtro de tenant explícito en cada consulta**, aunque el modelo traiga el global scope.
  `Payment` ni siquiera usa el trait (sólo tiene la columna), y depender de qué modelo lo usa
  y cuál no es exactamente el detalle que se olvida al agregar un endpoint.
- **404 y no 403** al pedir un recurso de otro tenant: un 403 le confirmaría al integrador
  que ese id existe en la plataforma.
- **Allowlist de IPs obligatoria**, que falla cerrado si está vacía. Una llave sin IPs no es
  «sin restricción», es una llave inutilizable.
- **Sin ability comodín `*`**: Sanctum lo interpreta como «puede todo», y una llave que lo
  tuviera pasaría cualquier control futuro sin que nadie lo revise.
- **Revocar conserva la fila** (marca `revoked_at` y rompe el hash): un registro de auditoría
  que apunta a una llave borrada no sirve de nada.

### 25.5 Estabilidad

- Cubo de rate limit **propio del token** (60/min y 5.000/hora): el consumo del integrador no
  puede comerse la capacidad que el ISP necesita para cobrar y reconectar. Los 5.000/hora
  cortan el barrido sostenido de toda la base, que es la forma realista de exfiltrarla con
  una llave legítima.
- **Ningún endpoint habla con el router.** Una llamada al CORE tarda 17-34 s; un integrador
  con reintentos agotaría el pool y tumbaría el aprovisionamiento y el corte para todos.
- **Bug corregido de paso:** el limitador general `api` llaveaba por `$request->user()->id` a
  secas, así que el usuario 7 y el `ApiClient` 7 habrían compartido cubo. Ahora es `Clase:id`.

### 25.6 Deuda aceptada conscientemente

`trustProxies(at: '*')` (necesario en DigitalOcean App Platform) hace que `$request->ip()`
salga de `X-Forwarded-For`, una cabecera que el cliente controla. **La allowlist de IPs es,
por tanto, defensa en profundidad y no una frontera criptográfica**: el secreto primario
sigue siendo el token. Anotado en `MEJORAS_RECOMENDADAS.md`.

### 25.7 Estado

**644 pruebas en verde**, 24 de ellas nuevas en `tests/Feature/ApiKeys/`:

- `PartnerApiIsolationTest` (5): dos tenants poblados; cada listado afirma que sale
  **exactamente uno** —no que «salga algo»—, el detalle de otro tenant da 404 y la respuesta
  no contiene credenciales de red.
- `ApiKeySecurityTest` (12): allowlist (exacta, CIDR y vacía), abilities, revocación,
  caducidad, cliente desactivado, solo-lectura, las dos direcciones de la separación
  panel ⇄ API, y la bitácora.
- `ApiKeyManagementTest` (7): el admin de otro tenant no administra llaves, el texto plano se
  ve una sola vez, catálogo cerrado de abilities, IPs obligatorias, revocación que rompe el
  hash y `tenant_id` inmutable.

**Pendiente de despliegue:** `php artisan migrate:both` (4 migraciones) y decidir el
`API_KEYS_OPERATOR_TENANT_ID` real si no es el 1.

---

## 26. El saldo a favor movía plata sin dejar asiento — 2026-08-11

### 26.1 Cómo se detectó

Una clienta de Tocaima llegó a pagar y la factura le apareció en **$36.000** cuando ella paga
**$70.000** todos los meses. No era un error: su plan cuesta $60.000, viene pagando $70.000 desde
junio, y el sistema le venía descontando solo el saldo acumulado de la factura siguiente.

Al auditarlo apareció que no era un caso aislado: **101 clientes** tenían al menos una factura
cuyo monto a cobrar no era el precio de su plan, repartidos en las dos sedes (66 facturas en
Tocaima, 55 en Chaguaní).

### 26.2 Las causas, que eran cuatro y no una

De 129 pagos con excedente:

| Origen | Pagos | Clientes | Monto |
|---|---|---|---|
| Prepago de varios meses (múltiplo exacto del plan) — **legítimo** | 68 | 61 | $5.805.500 |
| Residuo que no cuadra con el plan — **el problema** | 61 | 42 | $1.473.358 |

Dentro del segundo grupo:

1. **Cambio de precio 56.000 → 60.000 desincronizado (Tocaima), 20 clientes.** En junio el sistema
   facturó $56.000 a 94 clientes mientras en la calle ya se cobraba $60.000. Cada uno pagó 60.000
   contra una factura de 56.000 y quedaron **$4.000 atascados**. Como el crédito se aplica solo,
   en julio y agosto a esos mismos clientes les siguió apareciendo $56.000 en vez de $60.000.
2. **Pagos registrados sin factura abierta, 53 clientes, $4.639.708.** El pago entra completo a
   saldo y la siguiente factura nace pagada.
3. **Clientes que pagan una cifra redonda distinta a su plan.**
4. **Errores puntuales:** un pago de $660.000 contra una factura de 60.000, un pago duplicado, y
   saldo sobre un plan de cortesía de $0.

### 26.3 El defecto estructural

`applyCreditToInvoice` bajaba el `balance_due` de la factura y el `credit_balance` del cliente
**sin crear ningún asiento**. Consecuencias medidas en producción:

- 66 pagos sin una sola fila en `payment_allocations`, por $4.639.708. El libro no cuadraba con la
  caja.
- Facturas en estado `paid` sin ningún peso asignado.
- Nadie podía explicarle al cliente en el mostrador de dónde salía el descuento.

### 26.4 El bug de pérdida de dinero

`reversePaymentAllocations` restaba el excedente **completo** del `credit_balance` al anular o
corregir un pago, sin mirar si ese excedente ya había sido consumido por una factura posterior. El
`max(0, ...)` tapaba el resultado.

Reproducido en test: cliente con dos pagos de $70.000 sobre facturas de $60.000. El primer
excedente ($10.000) ya se había gastado; al anular ese primer pago el saldo caía de $20.000 a
$10.000. **$10.000 reales desaparecían sin traza**, y venían del segundo pago.

### 26.5 Por qué observers y no instrumentar controladores

Fue la decisión de diseño central. El precio del plan de Tocaima se cambió desde `PlanController`,
pero los planes equivocados de Chaguaní se reasignaron en masa desde `CustomersUpdateImport`, que
no pasa por ningún controlador de planes. Instrumentar controladores habría dejado ciega justo la
mitad del problema.

`MoneyAuditObserver` cubre las cuatro puertas: panel, API, carga masiva y consola (incluido
tinker). Hay un test que lo comprueba por el camino del import, que es el que importaba.

### 26.6 Qué se construyó

- **`customer_credits`** — libro de movimientos del saldo a favor, espejo positivo de
  `invoice_carryovers`, que ya resolvía lo mismo para los faltantes y por la misma razón: para
  revertir con precisión hay que guardar movimientos, no un acumulado. Tipos `earned`, `applied`,
  `adjusted`, `reversed`. El campo `consumed` de cada `earned` es lo que hace posible anular un
  pago sin destruir saldo ajeno. `credit_balance` queda como caché denormalizada.
- **`audit_logs` reforzado** — se le agregó `tenant_id` (sin él era imposible filtrar por sede en
  un sistema multi-tenant) y `source` (`web`/`api`/`console`/`import`/`scheduler`), que es lo que
  distingue "lo cambió un operador" de "lo cambió un Excel".
- **`MoneyAuditObserver`** — lista blanca corta y deliberada por modelo. `credit_balance` queda
  fuera a propósito: lo cubre el libro con mucho más detalle.
- **`audit:backfill-money`** — reconstruye el histórico. **No mueve plata**: si el saldo
  reconstruido no coincide con el real, deja el real intacto y escribe un movimiento de descuadre.
- **Visor** en Ajustes → Auditoría y **extracto de saldo** en la ficha del cliente, que delata en
  pantalla si el libro y la caché divergen.

### 26.7 Deuda aceptada conscientemente

Al borrar una factura que había sido pagada con saldo, el saldo vuelve como `adjusted` sin
des-consumir los `earned` originales. Es el lado conservador —nunca destruye saldo— a costa de que
anular después el pago de origen ya no arrastre esa devolución. Anotado en
`MEJORAS_RECOMENDADAS.md`.

### 26.8 Estado

**667 pruebas en verde**, 23 nuevas:

- `CustomerCreditLedgerTest` (7): el asiento de `earned` y `applied`, el caso real de los tres
  meses reproducido al peso, la devolución del saldo vivo, el ajuste manual con motivo, y **el
  test del bug** — verificado que falla con el código anterior antes de darlo por bueno.
- `MoneyAuditTrailTest` (7): cambio de precio con valores viejo y nuevo, ruido descartado, alta y
  baja, **la carga masiva** (el camino ciego), día de corte, autoría y origen sin sesión.
- `BackfillMoneyAuditTest` (5): reconstrucción de excedentes y de créditos aplicados, el descuadre
  sin tocar la plata, idempotencia y dry-run que no escribe.
- `AuditLogApiTest` (4): permiso exigido, aislamiento entre sedes, filtro y detección de descuadre.

### 26.9 Ejecución en producción — 2026-08-11

`migrate:both` aplicado en `ispwatch_dev` y `public`. Backfill corrido: **117 clientes, 241
movimientos**. Invariante `SUM(amount) == credit_balance` verificado en los **100 clientes con
libro: 0 descuadrados**.

**El backfill hubo que reescribirlo.** La primera versión reutilizaba los métodos del modelo
cliente por cliente, que es más elegante pero eran 4-5 viajes a la base por movimiento: contra
Supabase se tradujo en **más de 10 minutos con la conexión `idle in transaction`**, que sobre un
pooler es la mejor forma de que te maten la conexión a medio camino. Es la misma lección que ya
había dejado la carga masiva de clientes —nada de consultas por fila en procesos masivos— y se
repitió igual. Ahora son tres consultas, replay en memoria e inserción por lotes de 500 en
transacciones cortas; el dry-run no escribe nada en absoluto. Pasó de >10 min a segundos.

### 26.10 Lo que destapó el backfill: pagos fuera del pipeline

Aparecieron **9 clientes por $1.252.000** con una firma idéntica: el histórico reconstruye saldo
positivo pero el `credit_balance` real es **0**.

| Cliente | Reconstruido | Real | Qué se ve |
|---|---:|---:|---|
| 636 GABRIEL BRAVO (T19) | 567.000 | 0 | Pago de **$630.000** sin asignar, con plan de 63.000 |
| 325 Normelys Garate (T16) | 224.000 | 0 | **Cuatro** pagos de 56.000 el 16-17 jun, todos sin asignar |
| 336, 854, 214, 339, 228, 212, 288 | 4.000 – 120.000 | 0 | Mismo patrón |

No es el bug de reversión ni dinero que el sistema haya destruido: son **pagos que entraron a la
base sin pasar por `BillingService::registerPayment`**. Por eso no generaron asignación ni
incrementaron el saldo. Los cuatro pagos idénticos de Normelys en dos días apuntan a carga directa
o duplicada, no a operación de mostrador.

Quedan registrados como movimiento `adjusted` de descuadre, **sin tocar el saldo de nadie**. Es
exactamente para lo que se diseñó así: el libro dice "aquí faltan $X sin explicar" en vez de
cuadrar cambiándole el saldo a alguien.

### 26.11 Lo que solo vio PostgreSQL

El CI tumbó los 5 tests de `PartnerApiIsolationTest`, **únicamente en el job de PostgreSQL**. En
local todo estaba verde porque `.env.testing` usa SQLite. Es exactamente la clase de divergencia
para la que ese segundo job existe, y esta vez la cobró entera.

**1. `audit_logs.user_id` tiene clave foránea contra `users`, pero no todo lo que se autentica es
un `User`.** La API pública autentica un `ApiClient`, cuyo id vive en otra tabla; estamparlo ahí
viola la foránea. **SQLite no aplica claves foráneas por defecto**, así que el error era invisible
en la suite rápida y habría reventado directamente en producción. `AuditContext::actorId()` ahora
comprueba el tipo del actor.

**2. Una excepción del observer se llevaba por delante la operación de negocio.** Verificado
quitando el `try`: `Payment::create()` revienta entero si falla el log. En PostgreSQL es peor que
perder el registro — la excepción deja la transacción **abortada** y todo lo que venga detrás falla
en cadena con «current transaction is aborted», que es justo la firma de que cayeran los 5 tests de
una misma clase y ninguno más. Ahora `MoneyAuditObserver::write()` traga y registra en
`Log::error`.

Las dos reglas quedaron escritas en `MANUAL_DESARROLLADOR.md`.

**Pendiente:** desplegar el código. Mientras prod corra sin él, cada pago con excedente moverá
`credit_balance` sin escribir en el libro; tras el despliegue hay que correr
`audit:backfill-money --force` para reconstruir el intervalo.

---

## 27. El botón de WAN culpaba al router de un silencio nuestro — 2026-08-13

### 27.1 Lo que veía el operador

Modal *Configurar Interfaz WAN* sobre `CORE_SAN_ISIDRO` (172.16.17.248), dos métodos y dos
diagnósticos, **los dos falsos**:

```
1. API directa (puerto 8728): Credenciales incorrectas en el router cliente: no_done
2. SSH vía CORE: El router respondió pero no se pudieron leer las interfaces.
   Respuesta del router: ISP_BEGIN
```

Ni las credenciales estaban mal, ni el router había respondido `ISP_BEGIN`.

### 27.2 La causa raíz: phpseclib no lanza excepción al vencer el tiempo

`SSH2::exec()` **no** lanza excepción cuando se agota el tiempo de operación. `get_channel_packet()`
captura la `TimeoutException` y devuelve `true`, que `exec()` interpreta como "canal cerrado":
retorna **los bytes que alcanzaron a llegar** y marca `isTimeout()`. Nadie miraba esa marca.

El guion que corre en el CORE empieza con `:put "ISP_BEGIN"` y luego entra al `/system ssh-exec`
contra el cliente. Ese `ssh-exec` tarda: es un *handshake* SSH completo contra un RouterBOARD
pequeño al otro lado del overlay. A los 15 s (el `$this->timeout` fijo del connection manager)
phpseclib se rendía y devolvía exactamente `"ISP_BEGIN\n"` con `success: true`. Aguas abajo:

- `parseSshExecEnvelope()` veía `ISP_BEGIN` sin `ISP_END` y lo trataba como "salida legado sin
  centinelas", devolviendo el centinela **como si fuera la respuesta del cliente**;
- el parser no encontraba interfaces en él y el mensaje resultante le atribuía al router una frase
  que había escrito el CORE.

**15 s no es un margen apretado: es insuficiente.** Un `ssh-exec` sano por el overlay contra un
equipo modesto pasa de 15 s con frecuencia. Es decir, el tiempo de espera no solo escondía la
causa — muy probablemente *era* la causa en los routers lentos.

### 27.3 Los otros tres defectos que salieron con el hilo

1. **`no_done` reportado como credenciales.** `loginDetailed()` devolvía `no_response` cuando el
   router no contestaba **nada** al login API, e `InterfaceReader` lo imprimía como *"Credenciales
   incorrectas en el router cliente"*. Un socket mudo no es un `!trap`: no hubo rechazo, hubo
   silencio. `readWord()` no distingue "palabra de longitud 0" (fin de sentencia legítimo) de "no
   llegó nada", así que ahora se consulta `stream_get_meta_data()['timed_out']` y existe el motivo
   `timeout`.

2. **El sondeo TCP daba falsos positivos.** `tryDirectClientConnection()` hacía `fsockopen()` al
   extremo local del `ssh -L`. Ese proceso acepta la conexión local **antes** de saber si el CORE
   puede abrir el canal remoto; si no puede, cierra el socket después. El sondeo decía
   "alcanzable" y el fallo reaparecía disfrazado de credenciales en el paso siguiente. Ahora se
   espera 400 ms: *timeout* de lectura = bien (la API MikroTik nunca habla primero), EOF inmediato
   = el canal se cayó. El stderr de ssh se traduce a causa concreta —`administratively prohibited`
   es el CORE sin `forwarding-enabled=both`, no el cliente—.

3. **Las variantes 2 y 3 eran código muerto.** El bucle `return`aba dentro de la primera iteración
   ante una salida no parseable, así que `output_field_envelope` y `legacy_autoprint` no llegaban a
   ejecutarse nunca. Existían justo para cubrir versiones de RouterOS que responden con otra forma.

4. **La modal era un callejón sin salida.** `v-if` / `v-else-if` encadenados: al mostrarse el error
   desaparecía la entrada manual. El propio mensaje decía "ingresa el nombre de la interfaz en el
   campo de texto" y no había campo de texto, con *Guardar* deshabilitado.

### 27.4 Qué se cambió

| Archivo | Cambio |
|---|---|
| `MikroTikConnectionManager` | `executeSsh($cmd, $timeoutSeconds = null)`; una salida truncada por tiempo vuelve como `success: false` + `timed_out: true` en vez de éxito silencioso. `$this->timeout` configurable (`MIKROTIK_CORE_SSH_TIMEOUT`) |
| `MikroTikConnectionManager` | Sondeo del túnel con verificación de EOF + `lastProbeError()` traducido del stderr de ssh |
| `MikroTikApiProtocol` | `loginDetailed()` distingue `timeout` de credenciales rechazadas |
| `InterfaceReader` | Ventana propia (`MIKROTIK_CORE_SSH_EXEC_TIMEOUT`, 25 s, acotada 10-50); estado `truncated` del sobre; mensaje de *timeout* con los tres pasos de verificación; el bucle recorre las tres variantes |
| `Routers.vue` | El error deja de ocultar la entrada manual; botón *Reintentar lectura* |
| `DiagnoseRouterWan` | Usa la misma ventana que producción y reporta el *timeout* aparte |

**Una variante que expira corta el intento entero**: las otras dos se colgarían igual contra el
mismo cliente mudo y tres esperas seguidas rebasarían el límite del *gateway* (~60 s). Solo se
reintenta con otra sintaxis cuando el CORE **sí** respondió algo.

### 27.5 Lo que este arreglo no puede arreglar

Si `CORE_SAN_ISIDRO` sigue sin leer sus interfaces después de esto, el mensaje dirá cuál de los dos
saltos falla y qué comprobar. Un router realmente inalcanzable seguirá siendo inalcanzable: lo que
cambia es que ISPWatch ya no le atribuye al router palabras que nunca dijo, y que la modal siempre
deja escribir la interfaz a mano.

---

## 28. Dos fallos que sólo el CI de PostgreSQL podía ver — 2026-08-13

### 28.1 El síntoma: verde en local, rojo en el CI

`php artisan test` en local: **672 pasadas, 0 fallos**, repetible. El mismo commit en CI:

| Job | Resultado |
|---|---|
| PHPUnit (SQLite, rápido) | ✅ |
| PHPUnit (PostgreSQL, motor real) | ❌ 6 fallos |

Es exactamente el escenario para el que se creó el segundo job en la auditoría (M-2). Los seis
fallos eran **dos defectos distintos**, ninguno visible en sqlite.

### 28.2 Un estado inventado que sqlite no podía rechazar

Los 5 fallos de `PartnerApiIsolationTest` eran todos el mismo `INSERT`, en el `setUp` compartido:

```
SQLSTATE[23514]: Check violation: new row for relation "customer_installations"
violates check constraint "customer_installations_status_check"
```

`seedCustomer()` insertaba `status => 'pending'`. El vocabulario real de la columna es **español**:
`enum('status', ['pendiente', 'completada', 'cancelada'])`, que es lo que usa todo
`CustomerInstallationController`. El valor simplemente no existe.

Lo interesante es **por qué sqlite lo aceptaba**, porque su gramática sí genera el CHECK
(`varchar check ("status" in (...))`). Lo pierde después: la migración
`link_installations_to_prospects` hace `customer_id` nullable, y en la rama sqlite eso se resuelve
con `->change()`. Laravel implementa `change()` en SQLite **reconstruyendo la tabla entera**, y en
esa reconstrucción regenera las columnas desde el tipo introspectado — el CHECK inline del enum no
sobrevive. En PostgreSQL la misma migración sólo emite `ALTER COLUMN ... DROP NOT NULL`, así que
ahí el CHECK sigue vivo.

> Consecuencia general, no sólo de este test: **la base de pruebas local no valida los enums de
> ninguna tabla que haya pasado por un `->change()`.** Anotado en `MEJORAS_RECOMENDADAS.md`.

### 28.3 Atrapar la excepción no basta: hace falta un SAVEPOINT

El sexto fallo era el test que se escribió el 2026-08-12 justamente para blindar esto:

```
SQLSTATE[25P02]: In failed sql transaction: current transaction is aborted,
commands ignored until end of transaction block
SQL: select exists(select * from "payments" where "id" = 11 and "amount" = 60000)
```

El `try/catch` que se le puso al observer **detiene la propagación pero no descongela la
transacción**. En PostgreSQL, cualquier sentencia que falla deja la transacción en estado abortado
y toda consulta posterior revienta hasta que haya un `ROLLBACK`; sólo un `ROLLBACK TO SAVEPOINT`
la recupera sin perder lo anterior. El test escribe el pago, la bitácora falla, el `catch` la
silencia — y el `assertDatabaseHas` siguiente cae igual.

**El fallo no era del test: el arreglo del día anterior estaba incompleto.** En producción la
consecuencia es la que el propio commit decía querer evitar: si `AuditLog::log()` falla dentro de
la transacción de registro de un pago, el pago se pierde de todos modos y el `try` sólo sirve para
que nadie se entere.

La escritura ahora va dentro de `transaction()`, que emite `SAVEPOINT` cuando ya hay una
transacción abierta y hace `ROLLBACK TO SAVEPOINT` al fallar. El daño queda acotado a la bitácora.

### 28.4 Qué se cambió

| Archivo | Cambio |
|---|---|
| `MoneyAuditObserver::write()` | La escritura va envuelta en `transaction()` → SAVEPOINT; el `catch` sigue registrando en `Log::error` |
| `PartnerApiIsolationTest::seedCustomer()` | `status` pasa de `'pending'` a `'pendiente'`, con nota de por qué sqlite no lo cazaba |

### 28.5 La regla que deja

Un `try/catch` alrededor de una escritura a base de datos **no es una red de seguridad en
PostgreSQL** si ocurre dentro de una transacción. Si el objetivo es que un fallo accesorio (bitácora,
métrica, notificación) no tumbe la operación principal, tiene que ir en su propio SAVEPOINT. En
sqlite la diferencia es invisible, así que este tipo de error sólo lo caza el job de PostgreSQL.

---

## 28. La WAN seguía sin leerse: había dos túneles peleándose — 2026-08-13

Continuación de § 27. Con los mensajes ya honestos, la modal decía la verdad —"el CORE se quedó
esperando al router 172.16.17.248:22"— pero el operador seguía sin poder leer la WAN, y con razón:
**el diagnóstico estaba bien, la causa era de red**.

### 28.1 Lo que dijo el CORE

Consultando `/ppp active` en producción, tres sesiones:

| Sesión | Overlay | `caller-id` | Uptime T1 (16:43:50) | Uptime T2 (16:44:57) |
|---|---|---|---:|---:|
| `mL6b8SjaHa` — CORE_TOCAIMA | 172.16.16.254 | 190.14.255.110 | 1h43m15s | 1h44m21s |
| `6hRZFLsOnM` — CORE_SAN_ISIDRO | 172.16.17.248 | **190.14.255.100** | 1m16s | 2m22s |
| `SV5YANDeKg` — VEN_CORE_VEGA | 172.16.17.249 | **190.14.255.100** | 2m20s | **45s** |

En 67 segundos `SV5YANDeKg` pasó de 2m20s a 45s: se cayó y volvió. Las dos sesiones que comparten
la pública 190.14.255.100 reciclan cada 1-2 minutos; la que no la comparte llevaba casi dos horas
sin moverse.

`/ppp secret` confirmó de quién es cada una: `SV5YANDeKg` es *"ISPWatch - VEN_CORE_VEGA"*, perfil
`vpn-isp-17` —el mismo tenant— y **no existe en la tabla `router`**. Es un secret huérfano cuyo
equipo sigue discando.

### 28.2 Por qué eso rompe justamente la lectura de la WAN

Es la patología de los dos flujos de `ARQUITECTURA.md` en su forma peor. El router acaba con dos
direcciones de overlay y dos rutas de vuelta al CORE. Cuando el CORE abre TCP contra .248, la
respuesta sale por la interfaz equivocada o no sale, y a los pocos segundos la sesión recicla y se
lleva la conexión por delante. De ahí, exactamente:

- **API:** el TCP figura aceptado y el login nunca recibe respuesta.
- **`ssh-exec`:** el CORE se queda esperando y no termina en 25 s.

Y explica el *"antes funcionaba"*: funcionó hasta que un segundo equipo empezó a discar desde esa
misma pública.

### 28.3 El hueco de ISPWatch

Ninguna de las dos comprobaciones que el operador tenía a mano miraba el `caller-id`:

- `isVpnConnected()` devolvía el **primer** match y respondía `✅ VPN ACTIVA`.
- `vpn:verify-tunnels` daba `UP`, porque el túnel efectivamente **no está caído**.
- `RouterEndpointResolver` tomaba la dirección y seguía.

Es decir: el sistema afirmaba que la VPN estaba bien y a continuación fallaba todo, sin nada que
relacionara ambas cosas. Un túnel duplicado era invisible por diseño.

### 28.4 Qué se construyó

| Archivo | Cambio |
|---|---|
| `PppSecretManager` | `sessionsSharingCallerId()`; `isVpnConnected()` devuelve `caller_id` y `duplicate_tunnels` |
| `RouterEndpointResolver` | `liveOverlayIp()` → `liveSession()` (la fila entera, no solo la IP); expone `duplicate_tunnels` y lo registra en el log |
| `VpnService::verifyConnection` | *Verificar VPN* deja de decir "activa" a secas cuando hay otro túnel en la misma pública |
| `RouterController::getInterfaces` | Si hay duplicado, encabeza el error: es la causa y deja sin sentido al resto de las pistas |
| `VerifyVpnTunnels` | Estado `DUPLICADO`, distinto de `DOWN`, con su propia frase en consola y en el email |

Verificado contra el CORE real: `#60 CORE_SAN_ISIDRO … DUPLICADO — otra sesión desde la misma
pública 190.14.255.100: SV5YANDeKg (172.16.17.249)`.

**Sin caller-id no se afirma nada.** Si la tabla no lo trae, no se reporta "sin duplicados": no se
sabe, y decirlo sería inventar. Hay un test para eso.

### 28.5 Lo que queda del lado de la red

ISPWatch ya sabe **nombrar** el problema; no puede resolverlo solo, y no debe: quitar un
`l2tp-client` o borrar un secret es tocar infraestructura en producción. Debe quedar **un solo
túnel discando desde 190.14.255.100**. Si `VEN_CORE_VEGA` ya no se gestiona, se le quita la
configuración al equipo y se borra su secret del CORE. Si son dos equipos reales en la misma sede,
con L2TP/IPsec no pueden compartir pública: uno tiene que ir a WireGuard (necesita v7, y
`CORE_SAN_ISIDRO` es v6) o salir por otra pública.

**Observación aparte, sin acción:** `CORE_TOCAIMA` está en WireGuard (`172.18.16.2`, handshake
fresco) y **además** mantiene una sesión L2TP viva (`mL6b8SjaHa`, 172.16.16.254). No colisiona
—su `caller-id` es único— pero es un resto de la migración que conviene revisar.

---

## 29. Facturación se revisaba a ciegas: un solo buscador para nueve columnas — 2026-08-13

Recaudos ya tenía una casilla debajo de cada título (§ auditoría de Finanzas, fases 1-6);
Facturación se había quedado con **un buscador general, dos selectores y el mes**. Para
comprobar algo tan corriente como *"qué facturas de más de $100.000 vencen esta semana y
siguen debiendo"* no había forma: había que exportar el CSV y filtrar en Excel — la propia
pantalla no podía responderlo.

### 29.1 Qué faltaba exactamente

| Pregunta del operador | Antes |
|---|---|
| Facturas de un rango de importe | No existía |
| Las que aún deben algo (saldo > 0) | Sólo aproximable por estado, y `partial` no cubre las emitidas con abono |
| Lo que vence entre dos fechas | No existía: el único filtro de fecha era el **mes del periodo**, que no es el vencimiento |
| Una factura por su número | Sólo por el buscador general, mezclado con el nombre del cliente |
| Un cliente por cédula | El buscador no miraba `cedula` (Recaudos sí) |

Además el listado estaba clavado en 20 por página sin poder cambiarlo, y no se podía ordenar
por ninguna columna: el orden era siempre `issue_date desc`.

### 29.2 Lo que se hizo

Se replicó tal cual la mecánica de Recaudos, no una variante:

| Capa | Cambio |
|---|---|
| `BillingController::validatedInvoiceFilters()` | Nuevo. Reglas de los filtros, compartidas por listado y exportación. `sort_by` es **lista blanca**: entra directo en el `ORDER BY` |
| `BillingController::filteredInvoicesQuery()` | Pasa a recibir los filtros ya validados. Suma `number`, `customer`, `due_from/to`, `total_min/max`, `balance_min/max` |
| `BillingController::index()` | `sort_by`/`sort_dir`/`per_page`, con desempate por `id` para cualquier columna de orden |
| `InvoicesList.vue` | Fila de minibuscadores bajo los títulos, títulos ordenables, selector de tamaño de página, "Limpiar filtros" |
| `InvoicesListFilterTest` | 10 casos, espejo de `PaymentsListFilterTest` |

Tres detalles que no son cosméticos:

**La búsqueda general pasó a las macros `whereLike`.** Tenía su propio `ilike` con escape a mano
y un `DB::getDriverName()` en línea —justo el patrón que `SearchMacrosServiceProvider` existe para
borrar—. De paso hereda `applyCustomerSearch()`, que ya buscaba por **cédula y nombre completo**:
esas dos coincidencias faltaban aquí y ya funcionaban en Recaudos.

**Estado y Tipo se bajaron a su columna.** Dejarlos también arriba habría puesto dos controles
sobre el mismo filtro en la misma pantalla. Arriba se quedan el buscador general y el mes, que no
tienen columna propia.

**El mes se apaga al buscar texto.** Ya pasaba con `search`; ahora también con `number` y
`customer`. Buscar una factura por su número teniendo el mes actual puesto por defecto devolvía
una tabla vacía sin decir por qué. `period` tampoco lo borra "Limpiar filtros": tiene su propio
selector a la vista y siempre tendría algo puesto.

### 29.3 Lo que NO se tocó

El `summary` sigue excluyendo `void`/`cancelled` y el tenant sigue saliendo del usuario
autenticado (se quitó el `tenant` que el frontend mandaba de más, que el backend ya ignoraba
desde la corrección de OWASP A01). La entrada por URL de Servicios Adicionales
(`/billing/invoices?invoice_type=…&period=`) sigue funcionando igual.

> **Deuda menor detectada, no corregida:** este documento tiene **dos secciones numeradas 28**
> (`Dos fallos que sólo el CI de PostgreSQL podía ver` y `La WAN seguía sin leerse`), resultado
> de dos ramas que añadieron sección a la vez. No se renumeran aquí para no romper las
> referencias cruzadas de otras ramas abiertas.

---

## 30. Borrar una factura pagada dejaba el dinero en el aire — 2026-08-13

Un cliente preguntó qué pasa exactamente al eliminar una factura y al crear otra en su lugar.
La respuesta, mirando el código **y los datos de producción**, resultó ser que el flujo que se
estaba usando a diario pierde dinero por tres sitios distintos, y que ninguna auditoría lo veía.

### 30.1 El caso que lo destapó

Un cliente con una mensualidad de julio ya pagada (52.500, efectivo, ref 2186):

| Hora | Qué pasó |
|---|---|
| 13-ago 17:04:09 | Un operador borra la mensualidad **de julio** — la que ya estaba pagada |
| 13-ago 17:04:25 | 16 s después crea una factura nueva, periodo agosto, 68.000, **sin ítems** |
| 13-ago 19:28:58 | Otro operador borra la mensualidad **de agosto** |
| entre medias | Cuatro ajustes manuales del saldo a favor: +52.500, −52.500, +52.500, −52.500 |

La intención era cambiarle el precio a agosto. Se borró la factura equivocada y, al final, el
pago de julio no respaldaba ninguna factura ni figuraba como saldo: el cliente aparecía
debiendo 68.000 después de haber pagado 52.500.

**No era un caso aislado.** En producción, el día de la revisión: 91 clientes con
**$5.709.350** de dinero recibido que no respalda factura ni saldo, 27 periodos con lápida y
37 facturas sin un solo ítem. 15 borrados de factura en los siete días anteriores.

### 30.2 Los tres huecos

**El modal de borrado no decía cuánto dinero estaba en juego.** Decía *"si tiene pagos, el
monto se devolverá como saldo a favor"* — en condicional y sin cifra. Quien borraba no podía
distinguir una factura de $0 pendiente de una de $52.500 ya cobrada. Justo el dato que habría
frenado el primer clic.

**El alta manual no creaba el ítem de detalle.** `generateMonthlyInvoices()` siempre creó el
suyo; `BillingController::store()` sólo insertaba la cabecera. Resultado: PDF con la tabla de
detalle vacía y un total suelto al pie, en 37 facturas.

**El alta manual no aplicaba el saldo a favor.** La automática termina en
`applyCreditToInvoice()`; la manual no. Combinado con el borrado —que devuelve el dinero
*como saldo a favor*— el resultado era el peor posible: el cliente con saldo a favor **y** con
la factura de reemplazo debiendo entera. El dinero seguía en el sistema sin pagar nada.

### 30.3 Qué se construyó

| Archivo | Cambio |
|---|---|
| `components/billing/InvoiceDeleteWarning.vue` | Nuevo. Cuerpo del modal, compartido por listado y detalle: importe ya aplicado, mes que queda bloqueado, y las dos alternativas (ítem negativo / Cancelada) |
| `BillingController::store()` | Crea el `invoice_item` con su concepto y aplica el saldo a favor, **todo en una transacción** |
| `BillingService::applyCreditToManualInvoice()` | Envoltura pública de `applyCreditToInvoice()` para el alta manual |
| `BillingService::auditOrphanPayments()` | Comprueba la invariante de caja por cliente. No escribe |
| `billing:verify-orphan-payments` | Comando de alerta (log + email + exit-code), diario a las 08:00 |
| `InvoicesList.vue` | Campo **Concepto** en *Nueva factura* |

La invariante del comando nuevo es la más simple que tiene el módulo:

```
sum(payments.amount) == sum(payment_allocations.amount) + credit_balance
```

Todo peso que entró está aplicado a una factura o está en el saldo a favor. Se mide **por
cliente** y no en total, porque en el total se compensa solo: a uno le sobra lo que al otro le
falta y el descuadre desaparece. Da igual qué lo provocó —borrar una factura pagada, un ajuste
manual a la baja, un pago que nunca se asignó—: el síntoma es el mismo y es el que hay que ver.

Cubre un punto ciego real: `billing:verify-monthly` mira que las facturas se generen y
`billing:verify-cuts` que se corte a quien debe. Que el dinero **ya cobrado** siguiera cuadrando
no lo miraba nadie.

### 30.4 Decisiones

**El comando no arregla nada, sólo avisa.** Igual que las otras dos auditorías. Reasignar un
pago o devolver un saldo exige saber qué se quiso cobrar; automatizarlo movería dinero real
sobre una suposición. La alerta trae, por cliente, qué revisar y en qué orden.

**El aviso de borrado no bloquea.** Se consideró prohibir eliminar facturas con pagos
aplicados. Se descartó: hay casos legítimos (factura duplicada que ya recibió un abono) y una
prohibición se acaba sorteando por la vía peor. Se da la cifra y se exige escribir `ELIMINAR`.

**Los 91 clientes descuadrados NO se tocaron.** Son dinero real de clientes reales y cada caso
necesita criterio: no es lo mismo un pago que nunca se asignó que uno cuyo saldo alguien ajustó
a mano. Parte puede venir además del bug de anulación de pagos que arregla
`feat/money-audit-trail`, **todavía sin desplegar**. Queda en `MEJORAS_RECOMENDADAS.md`.

---

## 31. El contrato obligaba a un viaje: firma remota por enlace — 2026-08-14

### 31.1 El problema

Firmar el contrato existía desde el § 16, pero **sólo presencialmente**: el canvas vivía en
`CustomerDocuments.vue` y `POST /customers/{id}/contract-sign` estaba detrás de `auth:sanctum` +
`permission:edit_internet_service,add_clients`. Es decir, para que un cliente firmara hacía falta
un empleado logueado con su pantalla delante. En la práctica eso significa un desplazamiento por
contrato, y el resultado conocido: clientes meses instalados sin contrato firmado, que es
exactamente el documento que hace falta el día que hay un pleito.

### 31.2 Por qué una tabla y no un signed URL

Laravel ya trae `URL::temporarySignedRoute` y el proyecto lo usa para la verificación de correo
(`routes/api.php:62`). Cero migraciones, tentador. Se descartó:

| | Signed URL | `contract_signature_links` |
|---|---|---|
| Revocar | Sólo rotando `APP_KEY` (rompería también los correos de verificación) | `revoked_at` |
| Un solo uso | No | `signed_at` |
| Quién lo abrió y desde dónde | No hay dónde anotarlo | `opened_at`, `signer_ip`, `signer_user_agent` |
| Intentos fallidos | No hay dónde contarlos | `failed_attempts` |

Un contrato es un documento legal y lo que le da valor probatorio **es el rastro**. Sin sitio
donde escribirlo, el mecanismo barato no servía.

### 31.3 Lo que se construyó

| Archivo | Rol |
|---|---|
| `2026_08_13_150000_create_contract_signature_links.php` | Tabla + `customer_documents.content_sha256` |
| `ContractSignatureLink` | Estados del enlace (`isUsable`, `unusableReason`, scope `usable`) |
| `ContractSigningService` | **Punto único de firma**, compartido por los dos caminos, + `issueLink()` |
| `ContractAlreadySignedException` | El candado de contrato único, como excepción de dominio |
| `PublicContractController` | `show` / `verify` / `sign`, sin autenticación |
| `ContractSignatureLinkController` | Emisión, historial y anulación (lado ISP) |
| `ContractSignatureLinkMail` + vista | Envío e insistencia por correo |
| `RemindUnsignedContracts` | Un recordatorio a las 24 h, diario a las 09:00 |
| `PublicContractSign.vue` + `SignaturePad.vue` | Página pública y pad compartido |
| `public-contract.js` | Cliente axios propio, sin el interceptor de sesión |
| `signature_audit.blade.php` | Constancia de firma electrónica dentro del PDF |

### 31.4 Las cinco decisiones que no son obvias

**El token no se guarda, y eso mata el "reenviar".** `token_hash` es el SHA-256, igual que
`personal_access_tokens`. Ni el servidor puede reconstruir el enlace, así que **no existe**
endpoint de reenvío: reenviar es emitir uno nuevo, y emitirlo revoca el anterior en la misma
transacción. Dos enlaces vivos sólo sirven para que el cliente firme por el que nadie sigue.
Consecuencia práctica que la UI tuvo que asumir: el enlace se muestra **siempre** al generarlo,
incluso cuando salió por correo, porque puede ser la única copia que llegue a existir.

**`sign` vuelve a pedir los 4 dígitos.** El flujo es `show → verify → sign`, pero confiar en que
se pasó por `verify` habría sido regalar el único control de identidad: un `POST` directo a
`/sign` se lo salta sin despeinarse. La comprobación se repite en el servidor. Y un cliente **sin
cédula registrada** queda exento — lo contrario lo encerraría fuera de su propio contrato.

**La portada no filtra datos.** Antes de verificar sólo salen el nombre de pila y el del ISP.
Un enlace reenviado por error no puede convertirse en una cosecha de cédula, dirección y plan.
Hay un test que lo fija buscando la cédula en el cuerpo de la respuesta.

**El contrato se lee en HTML, no en un PDF embebido.** Fue el hallazgo que cambió el diseño:
Safari iOS no renderiza un `data:application/pdf` dentro de un iframe y el visor de Chrome
Android abre el documento **fuera** de la página, sacando al cliente del flujo a mitad de camino
— justo antes de firmar. `TemplateRenderer::renderContractHtml()` devuelve el mismo documento
como cadena y la página lo monta en un `<iframe srcdoc>`, que además lo aísla del CSS de la
página (el contrato trae selectores globales `* { … }` capaces de repintar los botones).

`renderContract()` **no** se reescribió para pasar por ahí: sus tests de caracterización fijan
que se llama `Pdf::loadView` con un nombre de vista concreto. La ramificación se extrajo a
`contractDocument()` y los dos métodos la consumen, así que el camino del PDF sigue siendo
literalmente el mismo.

**El inlineado de imágenes está acotado a `public/storage`.** El HTML del preview convierte a
data URI las imágenes que dompdf lee por ruta local (el logo), porque si no el cliente vería un
icono roto en el encabezado del contrato que está a punto de firmar. Pero en modo avanzado **el
HTML lo escribe el tenant**: sin esa restricción, un `<img src="/etc/passwd">` habría convertido
la vista previa en lectura arbitraria de archivos del servidor. Se restringe por `realpath()` bajo
`public/storage` y por extensión de imagen.

### 31.5 Qué NO cambia para el flujo existente

La firma presencial sale **byte a byte igual que antes**: `signatureAudit` llega `null` y el
bloque de constancia no se imprime. Es deliberado — un empleado presenció el acto, la constancia
es lo que suple esa ausencia en el flujo remoto. Los 4 tests de caracterización de
`CustomerContractSignTest` (§ 16) siguen pasando sin tocar una línea, que era la prueba de que la
extracción a `ContractSigningService` fue transparente.

`content_sha256` sí se llena en **ambos** caminos: es la huella del PDF almacenado y se calcula
sobre los bytes que se suben, no releyendo S3 (un hash de la relectura documentaría una corrupción
de escritura como si fuera lo firmado). No va impreso dentro del PDF: sería circular.

### 31.6 Alcance legal

Esto es **firma electrónica simple** en el sentido de la Ley 527 de 1999 — válida por
trazabilidad y consentimiento (la casilla de aceptación es obligatoria y explícita), no firma
digital certificada. Si algún día se exige lo segundo hace falta una autoridad certificadora, y
el diseño actual no lo estorba: la constancia y el hash ya están donde tienen que estar.

### 31.7 Deuda aceptada

Ver `MEJORAS_RECOMENDADAS.md`: envío automático por WhatsApp (hoy es un `wa.me` que dispara el
operador) y QR del enlace para el técnico en campo.

---

## 32. RADIUS entra como sexto método de control — 2026-08-14

### 32.1 El encargo y la decisión de forma

El cliente tiene un servidor **FreeRADIUS** propio en Ubuntu y quiere gestionar desde ahí a sus
usuarios. La pregunta de arquitectura no era "¿se puede?" sino **quién manda sobre el dato**.

Se eligió **FreeRADIUS + `rlm_rest` con ISPWatch como fuente de verdad viva**: FreeRADIUS consulta
por HTTP en cada `Access-Request` y responde con lo que diga la BD, en vez de que ISPWatch escriba
en las tablas `radcheck`/`radreply` y las dos copias se desincronicen. También se decidió que
**conviva** con los cinco modos actuales (bandera por router, migración gradual, sin fecha límite)
y que el corte por mora use **CoA/Disconnect + perfil restringido** hacia el portal de pago.

### 32.2 Lo que RADIUS cambia de fondo

Los cinco modos existentes **empujan**: `provisionByControlMode()` abre SSH y escribe la queue, el
secret PPPoE o el lease. RADIUS **invierte el flujo** — el router pregunta y la respuesta sale de
Postgres. El aprovisionamiento por-cliente deja de escribir en el RouterBoard, y con eso
desaparecen por construcción los 504 del gateway en cargas masivas y los timeouts del push PPPoE
sincrónico. No es una optimización: es que la operación ya no toca la red.

De ahí una decisión concreta en el código: la rama RADIUS de `provisionByControlMode()`
**retorna antes** de llamar a `RouterEndpointResolver`. Resolver el endpoint abre SSH contra el
CORE para averiguar qué IP tiene realmente el router (la deriva del pool documentada en el § 24), y
en este modo ese dato no se usa. Dejarlo pasar habría metido 17-34 s y un punto de falla —CORE
inalcanzable— en una operación que no necesita la red en absoluto.

Por la misma razón el pre-chequeo de credenciales de gestión (`ip` + `user_rb` + `password_rb`) se
saltea para routers RADIUS: exigirlas rechazaría clientes perfectamente aprovisionables en un
equipo que quizá ni tenga VPN configurada todavía.

### 32.3 El riesgo que asume `rlm_rest`, y cómo se desactiva

Elegir `rlm_rest` mete a ISPWatch **en el camino crítico de cada autenticación**. Un despliegue, un
pico de latencia o una caída de Postgres se traducen en clientes que no pueden conectarse. Un ISP
tolera el panel caído diez minutos; la red no.

La mitigación, que es parte del diseño y no un extra: un **snapshot SQL local** en el host del
FreeRADIUS que ISPWatch sincroniza cada 5 minutos, consultado mediante

```
authorize { redundant { rest  sql } }
```

`redundant` cae al siguiente módulo **sólo ante `fail`**, nunca ante `reject`. Esa distinción es
todo el diseño: un `reject` legítimo de ISPWatch (moroso) no debe caer al snapshot, o el cortado se
reconectaría por la puerta de atrás. Es también la razón por la que la versión de FreeRADIUS no es
un detalle de gusto — ver § 32.6.

**Deuda aceptada:** un cliente cortado hace menos de 5 minutos puede reconectarse durante una caída
de ISPWatch, porque el snapshot todavía lo tiene al día. Es el compromiso correcto (falla a favor
de la continuidad del servicio) y queda anotado en `MEJORAS_RECOMENDADAS.md`.

### 32.4 Por qué el CoA necesita un agente aparte

El paquete CoA es UDP y va **de ISPWatch hacia el router**, al revés que el resto del tráfico
RADIUS. Los MikroTik viven detrás del overlay VPN del CORE (§ 27) y **el droplet de la API no está
dentro de ese overlay**: no los alcanza.

Por eso el emisor real es un agente en el host del FreeRADIUS (que sí es par del overlay), y
`radius_coa_commands` es el contrato entre ambos: ISPWatch encola, el agente toma, ejecuta
`radclient` y confirma. Se reusó a propósito el patrón cola + reintentos + confirmación de
`suspension_action_logs` (§ 12) en vez de inventar uno nuevo.

Se eligió **`Disconnect` y no CoA de reemplazo**: un CoA en caliente deja el estado del cliente
viviendo en la sesión del router; un `Disconnect` fuerza la reautenticación y el perfil correcto
sale de ISPWatch en ese momento. Es idempotente y sobrevive a reinicios del NAS, del RADIUS y de la
API. Cortar y reconectar recorren **la misma cola** — la reconexión al pagar no es un camino
especial, es otra orden de desconexión.

### 32.5 Dos decisiones de detalle que se apartaron del diseño original

**Se eliminó la tabla `radius_nas_clients`.** El diseño la contemplaba, pero habría duplicado
exactamente las columnas que ya viven en `router` con un join de por medio. El `clients.conf` se
genera desde `router where radius = true`, única fuente de verdad.

**La exclusividad del método de control se normaliza, no se rechaza.** La tentación era validar
"solo uno" y devolver 422. El problema es el dato heredado: si un router quedara en BD con dos
banderas encendidas, el formulario lo carga y lo reenvía tal cual, así que el operador tendría un
router que **no puede guardar ni para corregirlo**. Una validación que sólo se resuelve con SQL a
mano no es una validación, es una trampa. El trait `NormalizesRouterControlMode` deja encendido el
de mayor prioridad —mismo orden que `resolveControlMode()` usa al leer— y de paso arregla la fila.

**`radius_secret` se estrena con el contrato correcto.** Va cifrado y en `Router::$hidden`, al
revés que `password_rb`, que viaja en claro porque el formulario lo reenvía y ocultarlo lo
sobrescribiría con vacío (nota en `Router::$casts`). El campo nuevo no arrastra ese lastre: el
formulario lo manda **sólo si el operador escribe uno nuevo** y `RouterController::update()`
conserva el vigente cuando llega vacío o ausente.

### 32.6 La versión de FreeRADIUS sí importa

Objetivo **3.2.10** (última estable, junio 2026). La 3.0.x sólo recibe mantenimiento y la 4.0 no
tiene release estable —y además cambia la sintaxis de configuración, incluido el bloque
`redundant` del que depende toda la resiliencia del § 32.3.

La trampa que más tiempo hace perder: `apt install freeradius` **no instala `rlm_rest`**. Va en
`freeradius-rest`, y además hay que enlazarlo a `mods-enabled/`. Falla sin un mensaje que mencione
la palabra "paquete". Todo el detalle operativo, con checklist de verificación, en
[`RADIUS_FREERADIUS.md`](RADIUS_FREERADIUS.md).

### 32.7 Alcance de esta entrega (fase 1 de 6)

Esquema, modelos, el modo en el dispatcher y el toggle en el formulario. **Nada de esto afecta a
ningún cliente en producción todavía**: no hay router con `radius = true` y las tres tablas nacen
vacías. Faltan los endpoints `/api/radius/*` (fase 2), FreeRADIUS contra un router de laboratorio
(fase 3), el piloto en producción (fase 4) y el corte por mora con el agente CoA (fase 5).

---

## 33. RADIUS se reduce a un interruptor: llega la propuesta de CNO — 2026-08-14

### 33.1 Qué cambió el mismo día

Horas después de implementar la fase 1 del § 32, Colombia Net de Occidente (CNO) envió una
propuesta de integración de ocho contratos. CNO **ya opera su propio FreeRADIUS 3.x** sobre
MariaDB, con MikroTik como NAS y una plataforma propia que hace provisioning, lectura de
sesiones y reconciliación. Su principio rector, textual:

> «ISPwash no necesita escribir directamente en FreeRADIUS ni en los routers.»

Eso contradice de frente el diseño `rlm_rest` elegido en el § 32, donde ISPWatch respondía
cada `Access-Request`. **Los dos modelos son mutuamente excluyentes** para un mismo cliente:
no puede haber dos sistemas dueños de la misma respuesta RADIUS.

### 33.2 Por qué se cede la capa técnica (y por qué conviene)

La decisión no se tomó por complacer al cliente, sino por lo que ISPWatch es: **un SaaS
multi-inquilino, no un desarrollo a la medida**. Con `rlm_rest`, un despliegue de ISPWatch o
un pico de latencia dejan **sin internet** a los abonados de ese ISP — no sin panel, sin red.
Vender eso a cinco ISP y subiendo no es sostenible: obliga a ofrecer un SLA de red cuando el
producto es de gestión.

En el modelo de CNO esa dependencia desaparece: FreeRADIUS decide, CNO provisiona e ISPWatch
queda fuera del camino de datos. Se pierde control y visibilidad; se gana que una caída del
panel no sea una caída del servicio. Para un SaaS, ese canje es correcto.

### 33.3 Qué quedó y qué se archivó

De la fase 1 sobrevive lo que sirve **en los dos modelos**:

- `MODE_RADIUS` en el dispatcher. Bajo el modelo de CNO pasa de conveniencia a **requisito**:
  es el interruptor de «ISPWatch no escribe en este RouterBoard».
- `router.radius` como bandera única.
- El trait `NormalizesRouterControlMode`, que además arregla una inconsistencia previa.

Se archivó en la rama `spike/radius-rlm-rest`:

- Las tablas `radius_sessions`, `radius_auth_logs` y `radius_coa_commands`. Bajo este modelo
  esos datos son del orquestador externo; mantener migraciones que nadie escribiría es deuda,
  y peor, deuda que alguien puede aplicar por error.
- Las columnas `radius_secret`, `radius_coa_port`, `radius_nas_identifier` y
  `radius_walled_garden_list`: configuración del NAS, que la tiene quien opera el NAS.

No se borró: el diseño completo sigue siendo válido para un ISP **sin** orquestador propio,
donde resuelve un dolor real (se acaban los pushes SSH por cliente). Se retoma si un segundo
ISP lo pide; sostenerlo por un solo cliente que además no lo quiere, no.

### 33.4 Tres trampas encontradas al mapear los contratos

**`customer_profile.service_id` NO es un servicio: es el plan** (FK a `service_plan.id`; ver
`Plan::find($customer->service_id)`). Mapearlo al `service_id` canónico de un integrador
correlaciona clientes contra planes y **falla en silencio**. Es la única de las tres que no
avisa.

**No hay soporte real de multi-punto por cliente.** `user_services.id` sí sirve como
`service_id` estable y distinto del cliente, pero los atributos de red (`router_id`,
`ip_user`, `pppoe_username`) viven en `customer_profile`. Una segunda fila de servicios no
tendría configuración de red propia. Publicar el identificador sin aclararlo llevaría al
integrador a construir sobre una capacidad inexistente.

**La Partner API es de solo lectura por diseño**: el middleware `api_key` devuelve **405** a
todo lo que no sea `GET` (`READ_ONLY_METHODS`). Es una invariante valiosa — una llave filtrada
expone datos pero no cambia nada. Cualquier retorno técnico del integrador exige abrirla de
forma acotada, nunca en general.

### 33.5 Postura de producto

ISPWatch publica **su** Partner API y el integrador es consumidor, no autor. La propuesta de
CNO se usa como criterio de validación —si nuestra API cierra sus ocho contratos, está bien
diseñada— pero no se adopta su vocabulario: con varios ISP encima, un dialecto por integrador
es un contrato que nadie puede romper nunca.

Dos posiciones que se sostienen aunque incomoden:

- **Feed de cambios por cursor, no webhooks salientes.** Un webhook obliga a hacer peticiones
  a URLs que controla el cliente: SSRF, presión de cola y un endpoint caído que degrada a los
  demás inquilinos. El feed append-only con cursor no tiene ninguno de los tres, y ya hay
  precedente probado (`router_outage_events` ↔ Converza).
- **El retorno técnico del integrador es requisito nuestro, no una concesión.** Si ISPWatch
  cede la ejecución, el corte por mora —del que depende el cobro— pasa a depender de que un
  tercero ejecute. Sin confirmación no hay forma de saber que ocurrió. Este proyecto ya tiene
  cinco comandos de verificación (`VerifyAutomaticCuts`, `ReconcileSuspensions`,
  `VerifyMonthlyBilling`, `VerifyOrphanPayments`, `VerifyVpnTunnels`) precisamente porque un
  cambio de estado no confirmado es un cambio que no ocurrió.

---

## 34. Partner API: feed por cursor, servicios y revisión — 2026-08-14

### 34.1 Qué se construyó y por qué así

Primera entrega de la capa de integración como **producto**, no como desarrollo para un
cliente (ver § 33.5). Tres piezas: la tabla `partner_events`, el contrato de servicio
(`/v1/partner/services`) y el feed de cambios (`/v1/partner/events`).

Ninguna depende de que el integrador conteste nada. Son capacidades que cualquier ISP con
un sistema externo va a necesitar, y por eso se publican con vocabulario propio de
ISPWatch en vez de adoptar el del primero que las pidió.

### 34.2 `revision` sale del log, no de un contador por fila

El plan inicial era una columna `revision` incrementada por un observer. Se descartó al
mirar el ejemplo del integrador (`18493` en el recurso, `18494` en el evento siguiente):
su modelo mental es una **secuencia global monotónica**, y con razón —un contador por
fila no sirve como cursor, porque dos recursos distintos tendrían la misma revisión y no
habría orden entre ellos.

Un timestamp tampoco alcanza: dos escrituras dentro del mismo segundo son indistinguibles
para un cursor, y ahí se pierden cambios en silencio.

Así que la revisión de un recurso es el `id` de su último evento. Un solo mecanismo en vez
de dos que pueden divergir. Se lee con una subconsulta correlacionada y no con un
`GROUP BY` sobre toda la tabla: `partner_events` crece sin techo y agregarla entera en cada
listado se degradaría con el tiempo; con el índice `(tenant_id, customer_id, id)` es una
búsqueda por índice por fila.

Un test cubre el error fácil de cometer aquí: devolver el último id **del feed** en vez del
último **del recurso**, que haría creer al integrador que todos sus clientes cambiaron cada
vez que cambia uno.

### 34.3 Feed por cursor y no webhooks

Decisión de arquitectura, no de comodidad. Un webhook obliga a ISPWatch a hacer peticiones
salientes hacia URLs que controla el integrador, y en multi-inquilino eso trae SSRF,
secretos de firma por destino, garantías de entrega que pasan a ser nuestras y —el peor—
**presión de cola: el endpoint caído de un integrador degradaría a los demás inquilinos**.

El feed no tiene ninguno de esos efectos: no hay llamadas salientes, la contrapresión queda
del lado del consumidor y es reproducible desde cualquier punto. Precedente ya probado en
producción: `router_outage_events` ↔ Converza.

Detalle que parece menor y no lo es: cuando no hay eventos nuevos, `next_since` devuelve el
mismo valor recibido y **nunca cero**. Devolver cero haría que el integrador reprocesara
todo el historial en cada ciclo vacío.

### 34.4 Duplicados: se aceptan a propósito

Un cambio de plan toca `customer_profile.service_id` y `user_services.service_plan_id` en
la misma operación, así que puede emitir dos `PLAN_CHANGED`. Suprimirlos exigiría recordar
estado entre llamadas, y en un worker de cola ese estado persiste entre trabajos — lo que
terminaría **ocultando eventos legítimos**.

Como el evento es delgado (dice qué cambió, no transporta el recurso), un duplicado le
cuesta al consumidor una petición. Perder uno lo deja desincronizado sin saberlo. Se
prefiere un evento de más.

### 34.5 Dos hallazgos del modelo de datos

**`customer_profile.service_id` no es un servicio: es el plan.** Trampa heredada del nombre.
La API pública ya lo expone renombrado como `plan.id`, pero cualquiera que llegue al campo
por otra vía va a correlacionar clientes contra planes sin ver ningún error.

**Hay dos punteros al plan y nada garantiza que coincidan.**
`user_services.service_plan_id` es el que usa facturación; `customer_profile.service_id`, el
que usa aprovisionamiento. `UserService::syncForCustomer()` los alinea cuando el cambio pasa
por el alta/edición, pero no hay restricción en base. Un camino que escriba solo uno deja al
cliente facturado por un plan y configurado con otro. `/services` expone el de facturación,
porque el estado comercial es la autoridad que ISPWatch conserva. Ambos quedan anotados como
trampas 43 y 44 del manual del desarrollador.

### 34.6 Estado

749 tests en verde. Las migraciones **no** se aplicaron: el `.env` local apunta a producción.
Falta `migrate:both` y emitir la primera llave con las abilities nuevas (`read:services`,
`read:events`).

---

## 26. Reestructuración del ticket · Fase 1 R1 — catálogos versionados — 2026-08-14

### 26.1 Por qué

Colombia Net de Occidente solicitó formalmente dos cosas: reestructurar el módulo de
tickets y recibir un contrato OpenAPI de la API. La auditoría previa dejó claro que lo
segundo depende de lo primero: **síntoma, causa, solución, resultado, restablecimiento y
SLA no existen en ninguna forma**, ni en base de datos ni en la interfaz. No es un
problema de exposición por API, es que el dato no se captura.

Los tres enums del ticket (`status`, `priority`, `category`) tampoco servían como
catálogo: sin versión, sin etiqueta editable, sin código estable separado de la etiqueta,
y cambiar un valor exigía una migración.

### 26.2 Alcance de esta entrega

**R1 (expandir) únicamente.** Estrictamente aditiva: los tres enums siguen intactos y
siguen siendo la fuente de lectura de toda la aplicación. R2 (leer y escribir por
catálogo) y R3 (eliminar los enums) requieren aprobación aparte.

### 26.3 Decisiones de diseño

| Decisión | Qué se eligió | Por qué |
|---|---|---|
| Alcance por catálogo | 4 globales estrictos (`status`, `priority`, `category`, `result`), 3 extensibles por tenant (`symptom`, `cause`, `solution`) | La máquina de estados de la Fase 2 se define sobre `status`: estados por tenant serían una máquina de estados por tenant. `category` es el filtro de alcance del contrato con el integrador. El vocabulario técnico, en cambio, sí difiere entre un ISP de fibra y uno inalámbrico |
| Causa sospechada vs. confirmada | **Un solo catálogo**, dos columnas | El vocabulario diagnóstico es el mismo; lo que cambia es quién lo afirma. Compartirlo es lo que permite medir si el diagnóstico automático del integrador acertó (`suspected IS DISTINCT FROM confirmed`), que es la razón de ser de la integración. Con dos catálogos haría falta una tabla de equivalencias mantenida a mano |
| Versionado | `code` inmutable + `label` editable + retiro suave por `valid_until` | Renombrar un código no es un UPDATE: es fila nueva más retiro de la vieja. Los tickets históricos siguen apuntando por FK a la fila original y siguen diciendo el código de siempre en la API |
| Sin `is_active` | Sólo `valid_until` | Dos columnas para lo mismo terminan divergiendo. Vigente se define una vez: `valid_from <= now() AND (valid_until IS NULL OR valid_until > now())` |
| Sin copia del código en el ticket | Sólo la FK | Mientras los códigos sean inmutables y las filas no se borren, la FK basta. Copiar el código en cada ticket duplicaría la verdad |
| Transiciones | **No entran en la Fase 1** | Una tabla de transiciones que nadie aplica es peor que ninguna: se lee, se confía en ella, y mientras tanto `updateStatus()` sigue aceptando cualquier cosa. Sí entran los flags que definen la semántica de cada estado (`is_initial`, `is_terminal`, `stamps_resolved_at`, `stamps_closed_at`), porque cambiar eso después, con tickets ya apuntando, sí es caro |
| `resolved` y `closed` | **Ambos terminales** | Por eso reabrir es una transición explícita (Fase 2) y no el efecto colateral de escribir un estado cualquiera, que es lo que pasa hoy |

### 26.4 Qué se creó

Tres migraciones, todas reversibles:

- `2026_08_14_000001_create_ticket_catalog_tables` — 7 catálogos + `ticket_catalog_version`.
- `2026_08_14_000002_seed_ticket_catalogs` — siembra idempotente.
- `2026_08_14_000003_add_catalog_columns_to_support_ticket` — 9 columnas + backfill + verificación.

**La siembra va en una migración y no en un seeder.** `migrate:both` aplica migraciones en
`ispwatch_dev` y en `public`, pero **nunca siembra `public`**. Un catálogo dependiente del
seeder quedaría vacío en producción, y sin filas en `ticket_status` no se puede crear ni un
ticket. Esa factura ya se pagó con `cut_type` (ver `2026_07_31_000001`).

### 26.5 El backfill no necesitó mapeo manual

Los códigos sembrados son **exactamente** los doce valores de los enums actuales, con la
misma grafía. Eso convierte el backfill en un join por código, y su completitud es
verificable en vez de ser una apuesta: el `CHECK` constraint del enum lleva desde 2024
garantizando que en esas columnas no hay nada fuera de esos doce valores.

La migración ejecuta la consulta anti-join y **aborta** si no da cero. Una migración de
datos a medias que se reporta como exitosa es peor que una que falla: el problema aparece
semanas después, ya con tickets nuevos encima.

Se usa subconsulta correlacionada y no `UPDATE ... FROM` porque la primera es SQL estándar
y corre igual en SQLite (donde se prueba) y en PostgreSQL (donde se despliega). Esa
divergencia ya produjo un fallo en este mismo módulo con `LIKE`/`ILIKE`.

### 26.6 Relleno hacia adelante

El backfill cubre las filas que ya existían. Sin nada más, **todo ticket creado después de
la migración nacería con `status_id` nulo** y el invariante se rompería el mismo día del
despliegue. Se añadió un hook `saving` en `SupportTicket` que mantiene las tres columnas
nuevas al día a partir del enum.

Es la única modificación de código de la R1, y no invierte la dirección: el enum sigue
siendo la fuente de verdad y nadie lee todavía por FK. Invertirla es la R2.

No memoiza los ids a propósito: un caché estático sobreviviría a `RefreshDatabase` entre
tests y devolvería ids obsoletos. Los guardados de ticket son de una fila y poco
frecuentes; tres consultas extra no se notan.

### 26.7 Vocabulario de diagnóstico: tablas sí, contenido no

`ticket_symptom`, `ticket_cause`, `ticket_solution` y `ticket_result` quedan **vacíos a
propósito**. Su vocabulario no está acordado todavía con el ISP ni con el integrador, y
como los códigos son inmutables por diseño, inventarlos ahora significaría o cargar para
siempre con códigos equivocados, o retirarlos en dos semanas dejando basura en el
histórico. Hay un test que afirma que siguen vacíos.

### 26.8 Un detalle de PostgreSQL que obliga a bajar a SQL

`UNIQUE(tenant_id, code)` **no impide duplicados entre filas globales**, porque en SQL
`NULL` nunca es igual a `NULL`. Sin resolverlo, dos filas de plataforma podrían compartir
código y la unicidad sería decorativa. Se resuelve con dos índices parciales disjuntos,
que ambos motores soportan.

Lo que **no** se puede expresar en un índice: impedir que un tenant use un código que ya
existe como global. Queda en validación de aplicación y está anotado como deuda.

### 26.9 Estado

**690 pruebas en verde**, 46 de ellas nuevas en `tests/Feature/Support/` — un módulo que
hasta hoy **no tenía ni una sola**:

- `PartnerTicketContractTest` (8): congela el contrato de `/api/v1/partner/tickets`.
  `status`, `priority` y `category` deben seguir saliendo como **cadena** (el código), no
  como entero. Escrito **antes** de tocar nada, porque el modo de fallo al migrar a FK es
  silencioso: el `if (status === 'open')` del integrador deja de coincidir sin lanzar
  ningún error.
- `SupportTicketModuleTest` (23): creación, consulta, cambio de estado, actualización,
  mensajes y estadísticas. Tres tests fijan **defectos conocidos** a propósito y van
  marcados como `DEFECTO FIJADO`: la prioridad de creación se ignora, se admite cualquier
  transición incluida cerrado → abierto, y `resolved_at` sobrevive a la reapertura.
- `TicketCatalogBackfillTest` (15): la consulta anti-join como afirmación de la suite y no
  sólo como verificación manual, en sus dos mitades (hacia atrás y hacia adelante), más
  las reglas estructurales: no se puede borrar una fila en uso, dos filas globales no
  comparten código, dos tenants sí pueden usar el mismo código propio, y retirar una fila
  no la hace irresoluble para los tickets viejos.

**Verificado ejecutando, no por inspección:** el `rollback` falló en el primer intento
porque en SQLite `DROP COLUMN` no arrastra sus índices y la tabla quedaba con uno
apuntando a una columna inexistente. Corregido soltando el índice antes que la columna.

**No verificado en local:** el SQL contra PostgreSQL real. No hay PG ni Docker en la
máquina de desarrollo; lo cubre el job «PHPUnit (PostgreSQL, motor real)» del CI, que
existe justamente para esto.

**Pendiente de despliegue:** `php artisan migrate:both` (3 migraciones).

---

## 27. Reestructuración del ticket · Fase 1 R2 — migrar la lectura al catálogo — 2026-08-14

### 27.1 Criterio de «hecho»

La R2 no consiste en que la aplicación siga funcionando con catálogos: consiste
en que **nada dependa ya de las columnas enum**. Esa, y no otra, es la condición
que habilita la R3, porque lo que la R3 hace es borrarlas.

Así que el trabajo fue inventariar todos los lectores de `support_ticket.status`,
`priority` y `category`, y llevarlos uno por uno a la clave foránea.

### 27.2 La inversión, en una frase

En la R1 se escribía el enum y la clave foránea se rellenaba a partir de él. En
la R2 se resuelve el id contra el catálogo y **el enum queda como copia**. Se
conserva a propósito mientras la R3 no se apruebe: es lo que permite revertir sin
pérdida de datos.

La sincronización vive en el modelo y no en un trigger de PostgreSQL, como se
acordó: un trigger sólo existiría en el motor de producción, que es justamente
donde no se puede probar. En el modelo lo cubre la suite.

### 27.3 Lo que cambió, archivo por archivo

| Dónde | Antes | Ahora |
|---|---|---|
| `app/Support/TicketCatalogs.php` | — | Resolución código ⇄ id. Singleton de petición: una consulta por catálogo, resolución en memoria |
| `SupportTicket` | El enum era la fuente | Accessors/mutators: `status` sigue siendo el CÓDIGO en texto para todos sus consumidores, pero sale del catálogo. El `set` escribe FK y espejo de una vez |
| `SupportTicket` (scopes) | `where('status', …)` | `where('status_id', …)` resolviendo el código |
| `SupportTicketController` | Filtros sobre el enum; validación `in:` escrita a mano en 3 sitios | Filtros por FK; validación construida desde los códigos **vigentes** del catálogo |
| `SupportTicketController::statistics()` | Etiqueta fabricada con `ucfirst(str_replace('_',' '))` | Etiqueta de `label`, más el `code` estable junto a ella |
| `PartnerSupportController` | Leía las columnas enum | `LEFT JOIN` a los tres catálogos, emitiendo `code` |
| `DashboardController` | `whereIn('status', […])` | `whereIn('status_id', …)` |
| `emails/ticket_notification.blade.php` | `ucfirst($ticket->status)` | `status_label`; la clase CSS sigue yendo por código |
| `CatalogController` | — | `GET /api/catalogs/ticket` |
| 5 componentes Vue | Mapas de etiquetas duplicados | `useTicketCatalogs()` |

### 27.4 Etiqueta y color no son lo mismo

Los mapas de **etiquetas** del frontend desaparecieron; los de **color** se
quedaron. No es incoherencia:

- la etiqueta es un dato de negocio, puede cambiar sin desplegar y por eso vive
  en el catálogo;
- el color es presentación, se decide por CÓDIGO —que es estable— y no tiene por
  qué viajar en la respuesta ni convertir a un ISP en diseñador.

Por eso `statistics()` devuelve ahora `code` **además** de la etiqueta: el
frontend colorea por el primero y muestra el segundo.

### 27.5 Efecto secundario que vale la pena: la validación dejó de estar duplicada

`in:open,in_progress,resolved,closed` estaba escrito a mano en tres puntos del
mismo controlador. Ahora la regla se construye desde
`codigosVigentes()`, con dos consecuencias:

1. Agregar un estado ya no obliga a acordarse de tres sitios.
2. **Retirar una fila del catálogo deja de aceptarla en la API sin desplegar**,
   porque la vigencia es parte de la regla.

### 27.6 Una trampa de Eloquent que costó un rato

Un ayudante privado que devolvía `Attribute` para no repetir tres veces el mismo
accessor hacía reventar el modelo entero con «Too few arguments».

Causa: Eloquent descubre los accessors reflexionando sobre los métodos cuyo tipo
de retorno **declarado** es `Attribute`, y los **invoca sin argumentos** para
construir su caché de mutators. El ayudante caía en esa red.

Solución: no declarar el tipo de retorno (queda en el docblock). Va comentado en
el propio método, porque sin la explicación parece un descuido y el primero que
pase lo «arregla» volviendo a romperlo.

### 27.7 Caché por petición, y lo que implica

`TicketCatalogs` es singleton **del contenedor**, no una estática. Una estática
sobreviviría a `RefreshDatabase` entre tests y resolvería ids de una base que ya
no existe — un fallo que sólo aparecería a partir del segundo test del archivo.

La consecuencia a tener presente: dentro de una misma petición, editar un
catálogo no se ve hasta vaciar con `flush()`. En producción es irrelevante
(cada petición recarga), pero **la pantalla de administración de catálogos de la
Fase 3 tendrá que llamarlo** tras guardar. Anotado en `MEJORAS_RECOMENDADAS.md`.

### 27.8 Cómo se probó que ya nadie lee el enum

Leer el código no basta para afirmarlo. `TicketCatalogReadPathTest` **corrompe a
propósito** la columna enum —la deja diciendo algo distinto de lo que dice la
clave foránea, escribiendo con el query builder para saltarse el modelo— y
comprueba que modelo, API del panel, API pública, filtros y estadísticas siguen
respondiendo lo que dice la FK.

Es un escenario imposible en producción, y ese es el punto: funciona como
detector, no como caso de uso. Si algún camino se hubiera quedado leyendo el
espejo, ahí saldría el valor corrupto.

### 27.9 Estado

**790 pruebas en verde** (81 s), 60 de ellas en `tests/Feature/Support/`:

- `PartnerTicketContractTest` (8): **intacto y sin tocar una línea**. Es la
  prueba de que la R2 no rompió el contrato con el integrador: el listado ahora
  sale de un `LEFT JOIN` en vez de la columna enum, y el JSON es idéntico.
- `SupportTicketModuleTest` (24): un test cambió **a propósito** —el de
  etiquetas de `statistics()`, que ahora dice «Abierto» y «En progreso» en vez
  de «Open» e «In progress»— y se le agregó otro que comprueba que reetiquetar
  el catálogo cambia lo que se muestra sin tocar el código.
- `TicketCatalogBackfillTest` (15): sin cambios.
- `TicketCatalogReadPathTest` (13): nuevo, descrito arriba.

Frontend compilado con `vite build` sin errores.

**Pendiente:** la R3 (eliminar los enums y sus `CHECK`) requiere aprobación
aparte. Es el punto sin retorno.

---

## 28. Reestructuración del ticket · R2.5 y auditoría del despliegue real — 2026-08-15

### 28.1 De dónde sale este paso intermedio

La R2.5 no estaba en el diseño original. Apareció al auditar cómo despliega este proyecto
de verdad, y el hallazgo invalidó el plan que había sobre la mesa.

**Lo que dice `.do/deploy.template.yaml`:**

```yaml
run_command: |
  ...
  php artisan migrate --force      ← migra
  heroku-php-apache2 public/       ← recién aquí empieza a servir
```

Las migraciones corren en el `run_command` del contenedor **nuevo**, antes de que ese
contenedor levante Apache. Como App Platform no le enruta tráfico hasta que responde, **el
contenedor viejo sigue atendiendo peticiones contra una base ya migrada** durante todo ese
intervalo. La base es compartida (Supabase), no por contenedor.

Se suma que `deploy_on_push: true` está activo sobre `main` para los tres componentes:
**mergear es desplegar**, sin punto intermedio donde intervenir.

### 28.2 El maintenance mode no es una opción aquí

No es que falte configurarlo: **no puede funcionar**. `php artisan down` escribe un archivo
en `storage/framework/`, y los contenedores de App Platform tienen filesystem efímero y no
compartido. Un `down` en el contenedor viejo no lo ve el nuevo, y viceversa. Haría falta un
driver de mantenimiento compartido que hoy no existe.

Conclusión: **la R3 tiene que ser segura sin ventana controlada.**

### 28.3 Por qué dos despliegues no bastan

El primer plan fue: despliegue 1 con R1+R2, despliegue 2 con R3. Pero en el despliegue 2 el
contenedor viejo correría código R2, que **sí escribe el espejo**. Dropear las columnas
mientras eso ocurre rompe toda escritura de ticket durante la ventana.

De ahí el paso intermedio:

| # | Qué entra | Por qué la convivencia es segura |
|---|---|---|
| 1 | R1 + R2 | Aditivo. El código viejo usa las columnas enum, que siguen ahí |
| 2 | **R2.5** — sólo código: dejar de escribir el espejo | Viejo (R2) y nuevo (R2.5) leen por FK. Las columnas siguen, sólo quedan congeladas |
| 3 | R3 | Todo el código vivo es R2.5, que ya no toca esas columnas |

### 28.4 Qué cambia la R2.5

Sólo código, ninguna migración:

- El mutator escribe **únicamente** la clave foránea. Antes devolvía además `$enum => $code`.
- El hook `saving` deja de sincronizar el espejo. Conserva sólo el rescate de una fila que
  llegue sin clave foránea resuelta, que desaparece con la R3.
- `status`, `priority` y `category` entran en `$appends`.

Ese último punto **es preparación de la R3, y sin él la R3 rompería en silencio.** Se
comprobó ejecutando: con una base donde las columnas ya están dropeadas, el accessor sigue
devolviendo `'open'` si se le pide directamente, pero **la clave desaparece del JSON** —
Laravel sólo serializa columnas reales más `$appends`. `GET /api/support/{id}` habría dejado
de traer `status` sin dar ningún error. Declararlo ahora deja el comportamiento fijado por
la suite antes de que la migración pueda romperlo.

A partir de aquí **el espejo miente por diseño**, y eso cambia el rollback: restaurar las
columnas con su último valor guardado devolvería datos incorrectos. Hay que reconstruirlas
desde el catálogo. Documentado en [`RUNBOOK_DESPLIEGUE_R3_TICKETS.md`](RUNBOOK_DESPLIEGUE_R3_TICKETS.md).

### 28.5 Auditoría: qué toca las columnas enum

Se revisó toda la superficie que corre fuera del servicio web, porque `worker` y
`scheduler` también se redespliegan con `deploy_on_push` y comparten base:

| Superficie | Resultado |
|---|---|
| `app/Jobs/` | Sólo `ProvisionCustomerJob`. No referencia `SupportTicket` |
| 24 comandos de consola | Ninguno referencia `SupportTicket` ni `support_ticket` |
| 14 tareas programadas | Facturación, tráfico, VPN, contratos, llaves API. Ninguna toca tickets |
| SQL crudo | Cero `DB::table('support_ticket')` en todo el backend |
| Observers | `PartnerEventObserver` y `MoneyAuditObserver` cubren CustomerProfile, UserService, Plan, Payment, Invoice y Billing. **Ninguno sobre SupportTicket** |
| `SendTicketNotification` | `extends Mailable` **sin** `ShouldQueue`: se envía en línea, nunca pasa por el worker |

**Las tres columnas sólo se tocan desde el servicio web.** Worker y scheduler pueden
reemplazarse en cualquier orden sin riesgo para la R3.

### 28.6 Corrección: las migraciones «ajenas» ya estaban aplicadas

En el análisis previo di por pendientes cuatro migraciones de otras ramas
(`customer_credits`, `add_tenant_and_source_to_audit_logs`, `contract_signature_links`,
`add_radius_to_router_table`). **Estaba equivocado**: consultando `public.migrations` se ve
que ya corrieron —batches 81 a 83— más una quinta que ni siquiera había listado,
`create_partner_events_table` (batch 84).

El error fue deducir «pendiente» de que los archivos fueran recientes, sin comprobar el
estado real. Con `deploy_on_push`, cada merge de otra rama a `main` ya las aplicó.

Estado verificado el 2026-08-15 (sólo `SELECT`, ningún comando `migrate`):

| Schema | Migraciones R1 | Tabla `ticket_status` |
|---|---|---|
| `public` | ausentes las 3 | no existe |
| `ispwatch_dev` | aplicadas las 3 | existe |

Volumen en producción: **14 tickets**. La migración durará milisegundos; la ventana la
domina el arranque del contenedor, no los datos.

### 28.7 Gate de despliegue para la R3

`.do/deploy.template.yaml` está versionado, pero el App Spec **vivo** se administra desde el
panel de DigitalOcean y puede haber divergido. Nadie del equipo que preparó esta fase tiene
acceso para comprobarlo.

Queda como **gate obligatorio**: antes de mergear el PR de la R3, alguien con acceso al
panel debe confirmar que el `run_command` vivo del componente `ispwatch` sigue ejecutando
`php artisan migrate --force` antes de `heroku-php-apache2`. Toda la secuencia depende de
ese supuesto. Detalle en el runbook.

### 28.8 Estado

**811 pruebas en verde** (77 s), 62 de ellas en `tests/Feature/Support/`.

Tres tests cambiaron **a propósito**, porque afirmaban justo lo que la R2.5 elimina:

- `escribir_el_codigo_ya_no_toca_la_columna_enum` y
  `escribir_la_clave_foranea_directamente_tampoco_toca_el_espejo` — antes afirmaban que el
  espejo se sincronizaba; ahora afirman que queda congelado.
- `el_backfill_apunta_cada_fila_heredada_a_su_codigo_exacto` — como el modelo ya no escribe
  el espejo, el escenario de partida se construye ahora simulando explícitamente una fila
  heredada (enum escrito, clave foránea vacía), que es lo que de verdad hay en producción
  antes de la migración.

Dos tests nuevos: que la aplicación responde bien **con el espejo obsoleto**, y que el JSON
del ticket conserva las tres claves gracias a `$appends`.

`PartnerTicketContractTest` sigue intacto y en verde: la R2.5 tampoco toca el contrato.

---

## 29. Reestructuración del ticket · R3 — eliminar los enums — 2026-08-15

Último paso de la Fase 1. Con esto `support_ticket` deja de tener columnas enum y el
catálogo queda como única representación de estado, prioridad y categoría.

**Gate de infraestructura cumplido:** se confirmó desde el panel de DigitalOcean que el App
Spec vivo coincide con `.do/deploy.template.yaml` y que nadie modificó el `run_command` a
mano. Toda la secuencia de despliegue se apoyaba en ese supuesto.

### 29.1 La comprobación previa NO es la que parecía

El encargo pedía abortar la migración si el espejo (`support_ticket.status`) divergía del
catálogo. **Habría roto el despliegue**, y de forma intermitente.

Desde la R2.5 el espejo está congelado a propósito: cada cambio de estado entre aquel
despliegue y este lo deja obsoleto. Esa divergencia es el comportamiento diseñado, no un
síntoma. Medido el 2026-08-15 en `ispwatch_dev`: divergencia **0** en las tres columnas,
porque allí la R2.5 nunca llegó a desplegarse. Es decir, el criterio **pasaría en
desarrollo y podría fallar en producción**, donde sí habrá corrido.

Y fallar aquí es caro: la migración se ejecuta dentro del `run_command`, antes de que el
contenedor levante Apache. Una migración que aborta deja el contenedor nuevo sin arrancar.

Lo que sí hace irrecuperable el dato es que la **clave foránea** no esté resuelta: con
`status_id` nulo, al dropear la columna no quedaría de dónde sacar el estado. Eso es lo que
aborta. La divergencia se cuenta igual y se registra en el log —dice cuánta actividad hubo
entre la R2.5 y la R3— pero nunca detiene nada.

### 29.2 Qué elimina

| Objeto | Tipo |
|---|---|
| `support_ticket.status` | `varchar(255) NOT NULL DEFAULT 'open'` |
| `support_ticket.priority` | `varchar(255) NOT NULL DEFAULT 'medium'` |
| `support_ticket.category` | `varchar(255) NOT NULL DEFAULT 'general'` |
| `support_ticket_status_check` · `_priority_check` · `_category_check` | CHECK |

En PostgreSQL el CHECK cae solo con la columna; se suelta explícitamente de todos modos
para no depender de esa cascada implícita. Intactas: `status_id`, `priority_id`,
`category_id`, las cinco de diagnóstico, `closed_at`, `resolved_at` y `sectorial_id`.

### 29.3 Lo único que mantiene vivas las tres claves en el JSON

`$appends`. Al dejar de ser columnas dejan de estar en `$attributes`, y Eloquent sólo
serializa columnas reales más lo declarado ahí. Sin esa línea, `status`, `priority` y
`category` **desaparecerían de las respuestas del panel sin dar ningún error** — el
frontend se rompería en silencio. Se declararon en la R2.5 justamente para que la R3 no
pudiera introducir ese fallo.

Se retiró además el hook `saving` (rescataba la clave foránea leyendo la columna enum) y el
respaldo `?? $value` del accessor. `status`, `priority` y `category` **siguen en
`$fillable`**: ya no son columnas, pero son el nombre con el que entran los datos
(`create(['status' => 'open'])`), y el mutator los traduce. Quitarlos haría que la
asignación masiva los descartara en silencio.

### 29.4 Verificación de que nada más las tocaba

La prueba no es un grep, es que **la suite completa corre contra un esquema donde esas
columnas ya no existen**: cualquier lectura o escritura superviviente daría error de SQL.
820 pruebas en verde lo cubren, más la auditoría de la § 28.5 (worker, scheduler, jobs,
comandos y observers no tocan `support_ticket`).

### 29.5 Tests

**820 en verde**, 71 en `tests/Feature/Support/`. Dos archivos nuevos:

- `TicketEnumColumnsDroppedTest` (12) — no simula el estado final, **está en él**: el
  esquema, la serialización, el contrato de la API pública, y crear/actualizar tickets sin
  columnas físicas.
- `TicketEnumDropGuardTest` (6) — la guarda de la migración. Prueba que aborta con la clave
  foránea sin resolver, que al abortar **no ha tocado el esquema** (si alguien moviera la
  comprobación después del primer DROP, quedaría a medias), que el mensaje trae la consulta
  de reparación, y sobre todo que **NO aborta** por divergencia del espejo congelado.

Dos archivos se ajustaron, y conviene entender por qué:

- `TicketCatalogReadPathTest` perdió ocho tests. Su técnica era corromper el espejo para
  demostrar que nadie lo leía — el detector que justificó poder eliminar las columnas. Sin
  columnas no hay espejo que corromper: la técnica se quedó sin sujeto. Su cobertura vive
  ahora en `TicketEnumColumnsDroppedTest`. Quedan seis tests sobre vigencia, etiquetas y el
  endpoint de catálogos.
- `TicketCatalogBackfillTest` restaura el esquema con el `down()` de la R3 antes de montar
  su escenario. Sigue valiendo la pena: **el esquema `public` todavía no ha corrido la R1**,
  así que ese backfill se ejecutará de verdad allí sobre datos reales.

Ciclo `migrate → rollback → migrate` verificado ejecutándolo contra una base desechable.

### 29.6 Estado de la Fase 1

| Release | Contenido | Estado |
|---|---|---|
| R1 | Catálogos + claves foráneas + backfill | ✅ en rama · aplicada en `ispwatch_dev` |
| R2 | Lectura y escritura por clave foránea | ✅ en rama |
| R2.5 | Deja de escribirse el espejo | ✅ en rama |
| R3 | Se eliminan las columnas enum | ✅ en rama · **sin aplicar en ningún schema** |

`public` no ha recibido **ninguna** de las cuatro. El despliegue sigue la secuencia de
[`RUNBOOK_DESPLIEGUE_R3_TICKETS.md`](RUNBOOK_DESPLIEGUE_R3_TICKETS.md).

### 29.7 CI en rojo tras el PR #236: SQLite escondía una consulta imposible

El PR de la R3 pasó el job de SQLite y falló el de PostgreSQL:
`QueryException: column "status" does not exist`.

**Causa raíz.** El test `ningun_ticket_queda_sin_catalogo_resuelto` seguía formulando el
invariante contra la columna enum (`WHERE status IS NOT NULL AND status_id IS NULL`), una
columna que la propia R3 acababa de eliminar. Lo que hacía que no saltara antes es una
peculiaridad de SQLite: el *double-quoted string misfeature*.

Cuando un identificador entre comillas dobles no resuelve a ninguna columna, SQLite lo
reinterpreta como **literal de cadena** en vez de fallar. Como el query builder de Laravel
entrecomilla siempre los nombres, `where "status" is not null` pasaba a ser
`where 'status' is not null` —siempre cierto— y la consulta devolvía un número plausible.
Comprobado sobre una tabla sin esa columna:

```
hasColumn(status): false
whereNotNull('status')->whereNull('fk')->count()  →  1   (no lanza)
SQL: select * from "t" where "status" is not null
```

PostgreSQL hace lo correcto y lanza. De ahí que el fallo sólo apareciera en el motor real.

**Ninguna de las hipótesis de partida era la buena**: la migración sí devuelve una clase
anónima, el `down()` sí recrea las columnas, y la ruta del archivo era correcta. El
problema estaba en un test que ni siquiera intentaba restaurar el esquema.

**Corrección.**

- El invariante se reformula contra lo único que existe tras la R3 y que además es lo que
  de verdad importa: que la clave foránea esté resuelta. Renombrado a
  `ningun_ticket_queda_sin_clave_foranea_resuelta`.
- La restauración del esquema se extrae a `restaurarEsquemaPrevio()`, que **comprueba con
  `Schema::hasColumn` que las tres columnas volvieron** y falla con un mensaje explícito
  si no. `huerfanos()` repite la comprobación en el punto exacto donde SQLite mentiría.
- `volverAlEstadoPrevio()` del guard test pasa a verificar las tres columnas, no sólo
  `status`, y `la_reversion_reconstruye_los_codigos_desde_el_catalogo` lo usa en vez de
  llamar a `down()` a pelo: leer `$fila->status` de una columna inexistente daría `null`
  en PHP sin lanzar nada, y el test habría pasado en falso.

No se tocó la migración R3 ni se debilitó su protección: la guarda de claves foráneas sin
resolver sigue igual. El fallo era del test, no del código de producción.

La trampa quedó documentada en [`MANUAL_DESARROLLADOR.md`](MANUAL_DESARROLLADOR.md) § 11,
porque es una clase de error que la suite rápida no puede cazar por definición.

**Verificación.** 820 pruebas en verde sobre SQLite. **El job de PostgreSQL no se pudo
reproducir en local**: no hay PostgreSQL ni Docker en la máquina de desarrollo, y la
salvaguarda de `tests/TestCase.php` rechaza —correctamente— apuntar la suite a Supabase,
porque `RefreshDatabase` ejecuta `migrate:fresh` y vaciaría la base real. Queda a cargo del
job «PHPUnit (PostgreSQL, motor real)» del CI.

---

## 35. Buscador de clientes en el mapa: localizar, no filtrar — 2026-08-15

**Petición.** «Colocar un buscador de los clientes para poderlos encontrar en el mapa».

### 35.1 Por qué NO se implementó como un filtro más

El camino obvio era añadir el texto de búsqueda al `computed` `filteredCustomers` de
`CustomerMap.vue`, junto a los filtros de nodo y estado. Es el camino equivocado, y por
cuatro razones que sólo se ven leyendo cómo se dibuja el mapa:

1. **`filteredCustomers` no filtra: reconstruye.** Un `watch` sobre él dispara
   `applyLayers()`, que destruye y vuelve a crear *todos* los marcadores, círculos de
   cobertura y polilíneas. Buscar así significaría reconstruir el mapa entero en cada tecla.
2. **`applyLayers()` termina en `map.fitBounds(bounds)`.** La cámara se reencuadraría en
   cada carácter tecleado: el mapa saltando mientras el usuario escribe.
3. **Los `bounds` incluyen las antenas.** Se unen los círculos de cobertura y los nodos, que
   **no** están filtrados. Aunque el filtro dejara un único cliente, `fitBounds` encuadraría
   todas las sectoriales: el mapa *no* se acercaría al cliente buscado. Filtrar, por sí solo,
   no cumple lo que se pidió.
4. **Los clientes van agrupados (MarkerClusterer).** A zoom bajo, el cliente «encontrado»
   sigue escondido dentro de una burbuja de clúster.

### 35.2 Lo que se hizo: un localizador

El buscador **no toca `filteredCustomers`**. Es un autocompletado sobre los datos ya
cargados en memoria (`/api/customers/map` se pide una sola vez al abrir la pantalla, así que
no hace falta endpoint de búsqueda ni hay latencia por tecla). Al elegir un resultado,
`locateCustomer()`:

- vuela con `panTo` + `setZoom(17)` — zoom suficiente para que el clúster se abra solo;
- abre la ficha del cliente, anclada a su marcador (o por posición si aún no existe);
- hace rebotar el pin 1,6 s, porque en una zona densa el popup solo no dice *cuál* pin es.

Los demás clientes siguen visibles: el mapa no se vacía, que es justo lo que se quiere al
ubicar a alguien respecto de su entorno de red.

### 35.3 Las dos banderas de cámara

Si la capa «Clientes» está apagada no hay pin al que volar, así que `locateCustomer()` la
enciende. Pero encenderla dispara el `watch` → `applyLayers()` → `fitBounds`, que devolvería
la cámara al encuadre general justo después del vuelo. De ahí dos banderas de módulo:

- `suppressNextFit`: salta el `fitBounds` del redibujado que provocó el propio buscador.
- `locateGuardUntil`: ventana de 2,5 s en la que el listener `idle` de `applyLayers` no
  aplica su tope de zoom 16 — si no, un `idle` pendiente de un `fitBounds` anterior podría
  deshacer el acercamiento a 17.

### 35.4 Normalización y memoización

Se comparan cadenas normalizadas (`NFD` + `\p{Diacritic}`): nadie escribe la tilde al
buscar, y sin esto «gomez» no encontraría a «Gómez» ni «munoz» a «Muñoz» — inaceptable con
nombres colombianos. Se exige que **todos** los términos aparezcan, en cualquier orden, para
que «gomez juan» funcione igual que «juan gomez».

La cadena de búsqueda de cada cliente se memoiza en un `WeakMap` con el objeto cliente como
clave. Sin caché, cada tecla normalizaría ocho campos de todos los clientes; en un tenant
grande eso se siente como lag al escribir. Los objetos vienen de `allCustomers` y sólo se
reemplazan al recargar el mapa, así que el `WeakMap` se vacía solo.

### 35.5 Deuda evitada: «no existe» vs. «lo esconde un filtro»

La búsqueda corre sobre `filteredCustomers`, no sobre `allCustomers`: ofrecer un cliente que
los filtros dejaron fuera llevaría a un pin que no está dibujado. Pero eso crea una trampa
propia — el usuario deja puesto «Estado: suspendido», busca a un cliente activo, ve «Sin
resultados» y concluye que el cliente no existe en el sistema. Por eso, cuando no hay
resultados visibles se cuentan las coincidencias ocultas por los filtros y se ofrece
quitarlos con un clic.

### 35.6 Cambio de contrato en el backend

`CustomerProfileController::mapData()` no enviaba `cedula`, `ip_user` ni `precinto` — justo
los campos por los que un técnico busca a un cliente. Se añadieron al `select` (son los
mismos de la búsqueda global del listado, para que buscar signifique lo mismo en ambas
pantallas). `cedula` **no** está cifrada en `customer_profile` (sólo lo están
`pppoe_password` y `hotspot_password`) y ya se exponía en `show()` bajo el mismo permiso
`view_clients`, así que no se amplía la superficie de datos: se reutiliza la existente.

Como la búsqueda se resuelve en el navegador sobre esa respuesta, **el payload ES el
contrato del buscador**: si un campo deja de enviarse, la búsqueda deja de encontrar por él
en silencio y sólo en producción. `tests/Feature/Customers/CustomerMapSearchDataTest.php` lo
fija: campos presentes, aislamiento por tenant (ahora que viaja la cédula) y exclusión de
los clientes sin coordenadas.

### 35.7 Deuda conocida que NO se tocó

`applyLayers()` reencuadra con `fitBounds` en *cada* invocación, así que alternar cualquier
capa (Clientes, Cobertura, Nodos…) devuelve la cámara al encuadre general y pierde el
acercamiento del usuario. Es anterior a este cambio y no se corrigió aquí para no alterar un
comportamiento del que otros flujos podrían depender. Anotado en `MEJORAS_RECOMENDADAS.md`.

---

## 36. El aislamiento entre tenants se apoyaba en que nadie olvidara el `WHERE` — 2026-08-15

Origen: una consulta de arquitectura sobre cómo endurecer la separación entre clientes de
cara a la API y a los bots. La pregunta era si convenía **un schema por cliente**. La
respuesta fue que no, y la revisión que la sustentó destapó que la capa que ya existía
tenía huecos.

### 36.1 Por qué no un schema por cliente

Cuatro razones, en orden de gravedad para este proyecto:

1. **Migraciones.** Ya duele con dos schemas (`migrate:both`). Con N ISPs, cada migración
   se multiplica por N y un fallo parcial deja tenants en versiones distintas del esquema.
   Eso es un incidente de disponibilidad, que es la prioridad #2 declarada del producto.
2. **El pooler.** Schema por tenant exige `SET search_path` por petición. Con pooling en
   modo transacción el estado de sesión se filtra entre conexiones: la petición del tenant
   B puede heredar el `search_path` del A. Es la fuga que se quería evitar, pero silenciosa.
3. **Colisiona con `DB_SCHEMA`**, que hoy separa `ispwatch_dev` de `public`.
4. **No ataca la causa.** El riesgo real no es que la base mezcle filas: es que una consulta
   olvide el filtro. Con schemas, el bug equivalente es olvidar el `search_path` — misma
   clase de falla, y sin una sola consulta capaz de auditarla.

### 36.2 Lo que estaba roto

**`Payment` no llevaba el global scope.** No era teórico:
`BillingController::filteredPaymentsQuery()` arranca en `Payment::query()` sin filtro y
alimenta a la vez el **listado de recaudos y su exportación a CSV**. Cualquier operador con
permiso de facturación veía —y podía descargar— los pagos de todos los ISP del sistema.
Por el mismo hueco, `Payment::findOrFail($id)` en `updatePayment`/`deletePayment` aceptaba
el id de otro tenant: no era sólo leer plata ajena, era poder **borrarla**. Y borrar un pago
revierte sus asignaciones (ver sección 30), así que el daño no se quedaba en la fila.

**Otros diez modelos con `tenant_id` y sin frontera automática**: `CustomerDocument`,
`ContractSignatureLink`, `Prospect`, `PaymentMethod`, `InvoiceCarryover`, `DocumentTemplate`,
`BillingActionLog`, `ApiKeyRequestLog`, `AuditLog`. La mayoría estaba compensada con filtros
explícitos en el controlador; el problema es que esa compensación es invisible y opcional.

**`customer_profile` no tenía la columna** y **`billing.tenant_id` estaba en NULL** en las
filas anteriores a que `RouterController` la poblara. Ninguna de las dos era una fuga —ambas
tienen la frontera un nivel más arriba— pero las dos bloquean RLS.

### 36.3 La trampa que casi introduce el arreglo

Poner el scope en `ContractSignatureLink` y `CustomerDocument` estuvo a punto de romper la
firma remota. Las rutas públicas de firma no tienen middleware de autenticación, pero
`EnsureFrontendRequestsAreStateful` está activo: si quien abre el enlace tiene una sesión
del panel en el mismo navegador, `auth()->check()` es `true` y el scope filtra por **ese**
tenant. Un operador del ISP A abriendo el link del ISP B habría visto un 404 inexplicable.

Peor: `ContractSigningService::existingSignedContract()` lo usan el flujo del panel y el
público. Bajo el scope habría devuelto `null` en el flujo público, y el cliente habría
podido **firmar dos veces el mismo contrato**. Y la revocación de links viejos al emitir uno
nuevo (`issueLink`) habría dejado vivos dos enlaces firmables.

Los tres sitios ahora derivan el tenant del **link o del cliente**, nunca de la sesión, con
`withoutGlobalScope('tenant')` y el filtro explícito. Es la regla general: un flujo público
no puede depender de que haya —o no haya— una sesión en el navegador de quien entra.

### 36.4 Lo que impide la reincidencia

`TenantScopeCoverageTest` recorre `app/Models`, mira el esquema real con `Schema::hasColumn`
y falla si algún modelo con `tenant_id` no lleva el trait ni figura en la lista de
excepciones justificadas. Un segundo test verifica que la lista no se pudra: si a un modelo
excluido le ponen el trait, o le quitan la columna, la entrada pasa a mentir y CI lo dice.

Las cinco excepciones (`User`, `Role`, `CustomerProfile`, `BulkProvisionRun`, `Billing`)
están declaradas con su motivo dentro del test, no en un comentario suelto.

### 36.5 Deuda consciente

`Billing` recibe backfill pero **no** el scope. Su `tenant_id` pudo quedar en NULL en filas
antiguas y activarlo antes de verificarlo escondería toda la configuración de cobro —es
decir, pararía la facturación. El acceso ya está protegido un nivel más arriba (`Router`),
así que la urgencia es baja y el riesgo de equivocarse, alto.

### 36.6 Estado

Cuando se escribió esta entrada la máquina no tenía PHP y la verificación fue estática.
**El 2026-08-16 se corrió la suite completa: 850 pruebas en verde** (ver § 39). Falta
`migrate:both` antes de desplegar. La capa de RLS queda pendiente y documentada en
`MEJORAS_RECOMENDADAS.md`.

---

## 37. Auto-servicio de llaves de API — 2026-08-15

Decisión de producto del ISP: que cada empresa pueda emitir sus propias llaves sin pedirlas
al operador. La recomendación técnica había sido abrir sólo la **visibilidad** (ver y
revocar) y dejar la emisión centralizada; se pidió el auto-servicio completo y se
implementó completo, con los guardarraíles que hacían falta para que la decisión sea
sostenible.

### 37.1 Qué cambia de fondo

No cambia la mecánica —el token, el hash, la allowlist y el middleware son los mismos—
sino **quién decide el alcance**. Antes lo decidía alguien que administra la plataforma;
ahora lo decide alguien que quiere que su bot funcione. Ese cambio de perfil es todo el
problema: el camino de menor resistencia para esa persona es marcar todos los permisos,
escribir `0.0.0.0/0` en la allowlist y dejar la llave sin vencimiento.

Por eso los límites no se sugieren en el formulario: se imponen en el servidor
(`config/api_keys.php → self_service`) y hay pruebas que los fijan. Un tope que sólo vive
en el frontend no es un tope.

### 37.2 Dos controladores, no uno con ramas

`TenantApiKeyController` es una clase aparte de `ApiClientController`. La tentación era
añadirle un `if ($esOperador)` al que ya existía, y se descartó: los dos modelos de
autorización son incompatibles —"cualquier tenant" contra "sólo el mío"— y unificarlos
convierte cada método en una pregunta sobre quién llama. Ese es exactamente el código
donde se cuela el caso que nadie contempló.

La única pieza que sí se compartió es la validación de IP, extraída al trait
`ValidatesIpAllowlist`. Tenía que ser compartida: quien decide en runtime si una IP está
permitida es `IpUtils` desde el middleware, y dos validadores parecidos pero distintos
producen el peor fallo posible — una llave que el formulario acepta y que después no
autentica desde ninguna parte, sin que el error diga por qué.

### 37.3 Por qué 404 y no 403 en un `{client}` ajeno

Las rutas de auto-servicio **no usan vinculación implícita de modelo**. Con
`storeKey(ApiClient $client)`, Laravel resuelve el `ApiClient` de cualquier tenant antes
de que corra ninguna comprobación, y devolver 403 sobre un id ajeno confirma que ese id
existe. Con el filtro dentro del controlador, un id ajeno es indistinguible de uno
inexistente y no se puede enumerar las integraciones de la competencia.

Es la trampa #15 del manual del desarrollador vista desde el otro lado: allí el problema
era que `SubstituteBindings` corre antes que el middleware de permisos; aquí es que corre
antes que el filtro por tenant.

### 37.4 Un hallazgo colateral: tres falsos positivos de la revisión anterior

Al leer `ApiClient` completo apareció que el modelo **no** usa `BelongsToTenant` — sólo lo
nombra en un docblock. La revisión de la § 36 había contado ocurrencias de la cadena
"BelongsToTenant" en el archivo, y eso da falso positivo con cualquier comentario que la
mencione. Afectaba a tres modelos: `ApiClient`, `InvoiceType` y `PartnerEvent`.

Ninguno estaba filtrando de más —los tres tienen filtros explícitos en sus
controladores—, pero los tres habrían hecho fallar a `TenantScopeCoverageTest` en su
primera ejecución. Los tres van ahora a la lista de excepciones justificadas:

- **`InvoiceType`**: sus tipos de sistema viven con `tenant_id NULL` y `scopeForTenant()`
  hace `whereNull(tenant_id) OR tenant`. El global scope los escondería y **rompería la
  facturación**. Mismo caso que `Role`.
- **`ApiClient`**: el operador administra los consumidores de todos los tenants desde una
  sola pantalla; `index()` los lista sin filtrar a propósito.
- **`PartnerEvent`**: exclusión ya documentada en el propio modelo.

La lección de método: para saber si una clase usa un trait no sirve buscar su nombre en el
archivo. Hay que buscar el `use` **dentro del cuerpo de la clase** — o preguntárselo a PHP
con `class_uses_recursive()`, que es lo que hace el test.

### 37.5 Estado

La suite se corrió el 2026-08-16 y destapó un fallo propio de este archivo de pruebas
(§ 39.2). Falta `migrate:both` (para el backfill de `manage_own_api_keys` en los roles admin
existentes) y definir `API_KEYS_SELF_SERVICE_NOTIFY_EMAIL`, sin la cual la emisión sólo
queda en el log.

---

## 38. El interruptor no cubría los cortes — 2026-08-15

### 38.1 El hueco

CNO pidió confirmar formalmente que el interruptor de gestión externa detiene las
escrituras por SSH de ISPWatch. Al ir a confirmarlo contra el código apareció que **solo
cubría el aprovisionamiento**.

`OverdueSuspensionService` no consultaba la bandera en ningún punto:
`suspendCustomer()` llamaba a `RouterPolicyInstallerService::ensurePolicyInstalled()` y a
`addIpToSuspendedList()`, ambos por SSH, sobre cualquier router. Es decir que un equipo
marcado como gestionado por el orquestador seguía recibiendo intentos de escritura **en la
operación más sensible y más frecuente de todas**: el ciclo de mora, que corre a diario.

En el mejor caso esos intentos fallan y llenan el log. En el peor **funcionan** y le pisan
la configuración a quien administra el equipo.

### 38.2 Dónde va la guarda y por qué ahí

En `RouterProvisioningService`, no en el llamador. A suspender/reconectar se entra por
**seis puertas**: dos rutas del panel, el reintento manual de un log fallido, el corte
automático por mora, el reconciliador y la reactivación al registrar un pago. Poner la
comprobación en `OverdueSuspensionService` habría dejado descubiertas las otras cinco.

### 38.3 Por qué devuelve `true` sin hacer nada

No es fingir éxito. Cuando el control es externo, la responsabilidad de ISPWatch termina en
**ordenar** el cambio comercial, y eso ya ocurrió: el cambio de `service_status` disparó el
evento `SERVICE_SUSPENDED` que el orquestador consume. Devolver `false` marcaría el log
como fallido y el reconciliador reintentaría para siempre contra un equipo que nunca va a
responder.

Tampoco se abre registro en `suspension_action_logs`: esa bitácora significa «intentamos
escribir en el RouterBoard», y aquí no se intentó. Un registro exitoso inventado ensuciaría
el panel de failover con intentos que nunca pasaron.

La confirmación de que el corte se aplicó de verdad llega por otro lado — el retorno
técnico del orquestador (contrato 7), que es exactamente el motivo por el que ese contrato
se exige y no se concede.

### 38.4 El reconciliador también

`reconcileSuspensions()` recorre la cartera suspendida y re-corta lo que no esté confirmado
en el RouterBoard. Con la guarda puesta habría contado un `reblocked_ok` por cada cliente de
un router externo **sin haber bloqueado nada**, y ese ruido taparía justamente los cortes
que sí fallaron. Ahora los salta y los cuenta en `skipped_external`.

Los routers externos se resuelven en una sola consulta antes del bucle, no por cliente: ese
bucle recorre toda la cartera suspendida.

### 38.5 Dos campos que faltaban en la API

Al mapear las confirmaciones de CNO aparecieron dos huecos:

- `/customers` exponía el router **sólo por nombre**. El nombre es editable y no sirve como
  llave; ahora también va `router_id` y `router_managed_by_external_aaa`.
- `notify_invoice` no se exponía en ningún lado.

### 38.6 Una premisa equivocada del integrador, corregida

CNO daba por hecho que ISPWatch tiene una opción **por router/grupo** para decidir si se
envía la factura al cliente, y construyó sobre eso toda su sección de facturación
electrónica. No existe:

| Campo | Alcance | Qué decide |
|---|---|---|
| `customer_profile.notify_invoice` | Por cliente | **Si** se avisa (`BillingService`) |
| `billing.notification_type` | Por router | El **canal**: email, WhatsApp o ambos |
| `customer_profile.exclude_from_billing` | Por cliente | Saca del ciclo automático completo |

Lo que se configura a nivel de router es el canal, no el si. Si se quisiera la política por
grupo, es desarrollo nuevo — anotado en `MEJORAS_RECOMENDADAS.md`.

### 38.7 Semántica de estados, para el contrato

CNO pidió cerrar formalmente la precedencia entre `service_status`, `is_enabled` y
`exclude_from_billing`. Queda documentada aquí porque es la clase de cosa que un integrador
infiere mal:

- **`service_status` es la autoridad comercial de conectividad.** `activo`, `gratis` y
  `suspendido` siguen facturando; `retirado` y `cancelado` son bajas definitivas.
- **`is_enabled` (`customer_profile.status`) NO es autoritativo.** El corte automático lo
  deja en `true`, así que no refleja si el cliente está cortado.
- **`exclude_from_billing` precede a todo**: saca del ciclo automático completo (factura,
  recordatorio, aviso y corte).

---

## 39. La suite corrió por primera vez sobre esta rama — 2026-08-16

Al traer `origin/main` para desbloquear el PR (§ 36–38 se escribieron sin poder ejecutar
nada: la máquina no tenía PHP) se instaló PHP 8.2 y se corrió la suite entera. Quedó en
verde —850 pruebas, 2 670 aserciones— pero antes hubo que resolver dos cosas.

### 39.1 Los conflictos eran los tres documentos, no el código

`docs/BASE_DATOS.md`, `docs/BITACORA_TECNICA.md` y `docs/MANUAL_DESARROLLADOR.md`. Las tres
son listas que crecen por el final, así que dos ramas que documentan trabajo distinto
chocan siempre — no porque se contradigan, sino porque las dos escriben en la última línea.
Ninguno de los conflictos era una discrepancia real: se conservaron ambos lados y se
renumeró **sólo lo de esta rama**, para no reescribir números que `main` ya publicó y a los
que otras entradas ya apuntan. Es la regla al resolver este tipo de conflicto: el lado que
ya está en `main` no se toca.

Vale la pena anotar que ninguna de las secciones nuevas ni ninguno de los archivos de
código chocó. Los documentos son el punto de fricción de este repositorio, no el código, y
lo van a seguir siendo mientras las bitácoras se lleven en un archivo lineal.

### 39.2 El bypass de superadmin hacía pasar por buena una prueba de permisos

`TenantSelfServiceApiKeyTest` fallaba en «sin el permiso propio no se alcanza el
autoservicio»: pedía 403 y recibía 200. No era un hueco en la API — era la prueba.

`CheckPermission` trata `role_id == 1` como superadmin de plataforma y salta toda
comprobación. Con `RefreshDatabase`, el primer rol que crea un test se lleva el id 1, así
que el «administrador sin el permiso» que fabricaba el helper **era** el superadmin. La
prueba que debía demostrar que el permiso cierra la puerta estaba demostrando que el bypass
la abre, y las otras doce del archivo corrían con la comprobación de permisos desactivada
sin que nada lo dijera.

El arreglo es reservar el id 1 en `setUp()` con un rol de plataforma que nadie usa, para que
los roles de tenant nazcan del 2 en adelante. Es preferible a quitarle el bypass al test:
así el archivo ejercita el mismo camino que producción.

Esto no lo caza ninguna aserción: una prueba de permisos que pasa por el bypass **pasa**.
Sólo se ve cuando falla la única que espera un 403 — y si esa prueba no existiera, el
archivo entero seguiría verde sin verificar nada. Queda como trampa #50 en
`MANUAL_DESARROLLADOR.md`.

### 39.3 Las 27 fallas restantes eran del entorno

Todas venían de `The PHP GD extension is required`: dompdf necesita GD para incrustar el PNG
de la firma, y el PHP local no la traía. No es código —el CI sí la tiene— pero conviene
saberlo porque el síntoma no siempre nombra a GD: los tests de numeración de contratos
fallaban con `Failed asserting that null is identical to 'CTR-00001'`, que parece un error de
secuencia y es un 500 del render dos capas más abajo. Con `extension=gd` habilitada en
`php.ini`, verde.

---

## 40. El túnel estaba arriba y el router no era él — 2026-08-18

### 40.1 Lo que veía el operador

Modal *Configurar Interfaz WAN* sobre `CORE_SAN_ISIDRO` (tenant 16, `172.16.16.253`,
RouterOS v6 / L2TP). Los dos métodos fallando, cada uno con su propia explicación:

```
1. API directa (puerto 8728): El router aceptó la conexión TCP pero no respondió
   al login API (tiempo de espera agotado).
2. SSH vía CORE: El CORE se quedó esperando al router 172.16.16.253:22 y no
   completó la lectura en 25s.
```

Y el mismo día, el mismo botón funcionando sin un fallo sobre `CORE_TOCAIMA`
(RouterOS 7.23.1 / WireGuard). De ahí la lectura natural —"la v7 funciona, la v6
no"— que es la que había que verificar.

### 40.2 Lo que decía el CORE

Todo lo que se mira normalmente daba **verde**:

| Comprobación | Resultado |
|---|---|
| `/ppp active print` | sesión activa, `address=172.16.16.253`, comment `ISPWatch - CORE_SAN_ISIDRO` |
| `/interface print` | `<l2tp-sSWvc8waUn>` `DR` (dinámica, corriendo), `link-downs=0` |
| `/ip route print` | `DAc 172.16.16.253/32` vía esa interfaz |
| `/interface print stats` | RX 120 KB / TX 117 KB, **contadores subiendo** |
| firewall del CORE | `chain=input action=accept src-address-list=ISPWATCH_VPN_POOLS` cubre el `/24` |

Y sin embargo `/ping 172.16.16.253` desde el CORE: **100 % de pérdida**. Mientras
`172.16.16.254` (el otro router del mismo tenant, por el **mismo** transporte L2TP)
respondía en 73 ms. Eso ya descartaba "L2TP no sirve" y "el firmware v6 no sirve":
el transporte funcionaba; fallaba **ese** equipo.

### 40.3 La causa raíz: el paquete se va, pero no lo consume nadie

Dos observaciones lo cerraron:

1. Una tanda de **20 pings** subió los contadores del túnel en **~2.000 paquetes por
   sentido** — unos 100 por ping. Eso no es un enlace lento, es un paquete rebotando
   hasta agotar el TTL.
2. `/ping 172.16.16.253 count=2 ttl=1` respondió **`TTL exceeded` desde `10.72.103.1`**,
   una dirección que no es del overlay.

Un paquete que se **entrega localmente** no decrementa TTL: el dueño de la dirección
habría contestado normal. Uno que se **reenvía** sí lo decrementa, y el que lo reenvía
se identifica. Conclusión: el equipo al otro lado del túnel **no tiene puesta la
`172.16.16.253`**; la trata como una dirección ajena y la manda hacia su propio
gateway. La sesión PPP existe, el CORE le asignó la dirección, y el router no se quedó
con ella.

Por eso fallaban los dos métodos y por eso ninguno lo decía: la API abría el canal
reenviado y no recibía nada (`ssh -L` acepta el socket local **antes** de saber si el
CORE puede entregar), y el `ssh-exec` se quedaba esperando 25 s a un equipo que nunca
iba a contestar. Ambos síntomas apuntaban a credenciales, puertos y firewalls del
cliente — todos correctos.

**Nada de esto era un fallo de ISPWatch, y ése era exactamente el problema:** el
sistema no sabía decir "no hay nadie en esa dirección", así que cada camino inventaba
su propia explicación equivocada y mandaba a auditar lo que estaba bien.

### 40.4 Lo que se implementó

**`OverlayReachabilityProbe`** (`app/Services/MikroTik/`). Un solo viaje al CORE, ~3 s:

```
:put ("ISP_ROUTE:" . [:len [/ip route find dst-address="<ip>/32"]]);
:put ("ISP_PPP:"   . [:len [/ppp active find address=<ip>]]);
/ping <ip> count=2 ttl=1
```

Cuatro veredictos: `alive` (contesta la IP consultada), `foreign_hop` (contesta otra),
`silent` (no contesta nadie), `unknown` (el CORE no respondió).

**Sólo `foreign_hop` con evidencia de pertenencia al overlay** (ruta `/32` o sesión PPP)
corta el flujo. Las otras dos decisiones son deliberadas:

- **`silent` nunca corta.** El propio script de provisión de ISPWatch abre TCP
  22/8291/8728 desde la red de gestión pero **no abre ICMP**: un cliente bien
  configurado con *drop* por defecto en `input` no contesta ping y se administra
  perfectamente. Cortar ahí habría roto la flota sana para arreglar un caso.
- **`foreign_hop` sin ruta ni sesión tampoco corta.** Al preguntar por una dirección que
  el overlay no administra, el primer salto siempre es el gateway del CORE
  (`198.211.111.7` en producción). Sin la evidencia de pertenencia sería un falso
  positivo garantizado para cualquier router alcanzable por fuera del túnel.

Integrado en `InterfaceReader::getInterfacesViaCoreSsh()` **antes** de las tres variantes
de `ssh-exec`, y como paso `[2/6]` de `router:diagnose-wan`. El caso real pasó de
~75 s de esperas encadenadas y un diagnóstico falso, a 6 s y la instrucción concreta.

**`router:probe-overlay`** (nuevo comando). Sondea la flota entera —o un tenant, o un
router— y responde de una sola pasada qué equipos están de verdad al otro lado. Sobre
producción, el 2026-08-18:

```
| 45 | CORE_TOCAIMA    | wireguard | 7.23.1 | 172.18.16.2   | RESPONDE | el equipo contesta en su dirección
| 62 | CORE_SAN_ISIDRO | l2tp      | v6     | 172.16.16.253 | NO ES ÉL | contesta 10.72.103.1: el equipo no se quedó con la dirección
| 60 | CORE_SAN_ISIDRO | l2tp      | v6     | 172.16.17.248 | SIN RUTA | el CORE no tiene túnel hacia esa IP (router desconectado)
```

### 40.5 Hallazgo colateral: un router marcado v7 recibía el script v6

Buscando diferencias reales entre ramas apareció una que no tiene nada que ver con el
caso anterior pero muerde igual de fuerte. `Router::firmwareSupportsWireguard()` exigía
un patrón `N.N`:

```php
if (!preg_match('/(\d+)\.(\d+)/', (string) $version, $m)) return false;
```

Pero el formulario de routers **no escribe versiones numéricas**: su desplegable ofrece
las filas de `script_version` y guarda su texto, `v6` o `v7`. Y filas antiguas guardaron
el **id** de esa tabla (`2`=v7, `3`=v6). Con cualquiera de esos dos formatos la función
devolvía `false`, así que un equipo marcado **v7 con transporte WireGuard** recibía en
silencio el script L2TP — el operador elegía una cosa en la UI y se llevaba otra, sin un
solo aviso. En la base había 3 routers con `v6`/`2` y sólo `CORE_TOCAIMA` con una versión
numérica (`7.23.1`), que es justamente por qué el fallo no se había visto.

La lectura se centralizó en `App\Support\RouterOsVersion` (etiqueta, familia y soporte de
WireGuard), y `FirewallRulesManager` —que ya interpretaba los tres formatos bien por su
cuenta— pasa por ella: dos interpretaciones distintas del mismo campo significaban poder
emitir reglas para una rama y el túnel para la otra.

### 40.6 Verificación

- 863 pruebas verdes. 18 nuevas aserciones sobre la sonda y el corte anticipado, con
  salidas de `/ping` copiadas literalmente del CORE de producción.
- `router:diagnose-wan 45` (v7/WireGuard) sigue leyendo sus 17 interfaces por
  `CORE_SSH_EXEC`: la sonda da `alive` y no altera el camino. La v7 se quedó quieta.
- `router:diagnose-wan 62` (v6/L2TP) corta en el paso 2 con el diagnóstico correcto.

### 40.7 Lo que sigue abierto

El equipo `CORE_SAN_ISIDRO` **hay que arreglarlo en sitio**: ISPWatch no puede
administrarlo hasta que su `l2tp-client` se quede con la dirección del overlay. La
comprobación de que quedó bien es que `/ping 172.16.16.253 count=2 ttl=1` desde el CORE
lo conteste él y no `10.72.103.1`.

---

## 41. La causa de fondo del § 40: el túnel colgaba del perfil PPP del cliente — 2026-08-18

El § 40 dejó identificado el síntoma —el router no se quedaba con la dirección del overlay—
y abierto el porqué. Con la sonda ya en producción se pudo entrar al equipo y cerrarlo.

### 41.1 Cómo se llegó al equipo sin ir al sitio

El `TTL exceeded` venía de `10.72.103.1`, y eso no era "su gateway": en RouterOS el error se
emite **desde una dirección propia** del equipo que descarta el paquete. Con una ruta
temporal en el CORE (`10.72.103.1/32` por la interfaz del túnel) el equipo respondió al ping
en 88 ms y aceptó `ssh-exec`. Era `CORE_SAN_ISIDRO`, un **hEX con RouterOS 6.47.10**.

De paso quedó descartada una hipótesis que parecía razonable: el `ssh-exec` de un CORE v7.22
contra un cliente v6.47 **funciona sin problema**. La rama de RouterOS no tenía nada que ver.

### 41.2 La causa raíz

```
/ip address print   →  30 D address=10.72.103.1/32 network=172.16.16.1 interface=ISPWatch-VPN-CORE
/ppp profile print  →   0 * name=default local-address=10.72.103.1
```

El equipo es **servidor PPPoE de sus propios abonados**, y su perfil `default` tiene
`local-address=10.72.103.1` — la dirección con la que los atiende. El script de ISPWatch
creaba el túnel con `profile=default`:

```
/interface l2tp-client add name="ISPWatch-VPN-CORE" ... profile=default
```

Así que la interfaz del túnel **heredó esa `local-address`** y el router se quedó con
`10.72.103.1` como dirección propia, ignorando la `172.16.16.253` que el CORE le asignó por
IPCP. El CORE, que sí la tenía anotada, enrutaba `172.16.16.253/32` hacia el túnel; el
router recibía esos paquetes, no los reconocía como suyos y los reenviaba. Cada punta creía
que el túnel estaba perfecto.

**Esto no es un caso raro: es el caso normal.** Cualquier CORE de cliente que termine PPPoE
—la mayoría— tiene `local-address` en su perfil `default`. Y explica de raíz el "la v7
funciona y la v6 no": el script WireGuard **fija** la dirección (`/ip address add`), no la
negocia. Sólo L2TP la negocia, y sólo ahí puede pisarla un perfil.

### 41.3 El arreglo

`VpnService::generateL2tpScript()` deja de usar `default` y crea un perfil propio, sin
direcciones:

```
/interface l2tp-client remove [find name="ISPWatch-VPN-CORE"]
/ppp profile remove [find name="ISPWatch-VPN"]
/ppp profile add name="ISPWatch-VPN" change-tcp-mss=yes
/interface l2tp-client add name="ISPWatch-VPN-CORE" ... profile=ISPWatch-VPN ...
```

El orden importa y está probado: mientras el `l2tp-client` exista, el perfil está en uso y
RouterOS rechaza el `remove`, con lo que el perfil viejo —justo el que se quiere reemplazar—
sobreviviría. Se recrea en cada aplicación en vez de editarse, para que no arrastre una
`local-address` puesta a mano.

`OverlayReachabilityProbe::explain()` nombra ahora esta causa como primer punto a revisar,
con el comando exacto.

**Toda la flota L2TP existente hay que reaprovisionarla** (generar y aplicar el script de
nuevo) — no sólo los equipos que fallan hoy: los que funcionan lo hacen porque su perfil
`default` está limpio, y basta con que alguien le ponga `local-address` para tumbarlos.

### 41.4 Verificación

- `VpnScriptTest` (3 pruebas): el script no puede volver a decir `profile=default`, tiene que
  crear su perfil sin direcciones, y el orden `remove interfaz → remove perfil → add` tiene
  que mantenerse.
- `syncPppSecret()` pasó de `private` a `protected` para poder generar el texto del script en
  la prueba sin abrir SSH contra el CORE de producción.

## 42. Media cuenta cobrada: la factura de instalación salía, la del servicio no — 2026-08-18

### 42.1 Lo que reportó el operador

Un cliente cargado el 18 de agosto (router *PRUEBA OFICINA*, plan de $60.000, prorrateo
activado) recibió su **factura de instalación** pero no la del servicio. El formulario de
alta le había mostrado el prorrateo calculado antes de guardar; esa cifra nunca se
convirtió en factura.

### 42.2 La causa raíz: dos vías distintas, una de ellas condicionada

Las dos facturas no las emite el mismo código:

| Factura | Quién la emite | Cuándo |
|---|---|---|
| Instalación | `InstallationBillingService::upsertInstallationInvoice()` | en el acto, desde el módulo de instalaciones |
| Servicio (mensualidad/prorrateo) | `BillingService::generateMonthlyInvoices()` | sólo el día `create_invoice` del router |

El router del cliente tenía `billing.create_invoice = NULL`. Y la corrida mensual, ante un
router sin día de facturación, hace `continue`:

```php
if ($createDay === null) {
    Log::info("Router ... has no create_invoice day. Skipping.");
    continue;
}
```

No era un fallo del planificador ni de la política de primera factura (resuelta
correctamente como `prorated`): la factura **no iba a existir nunca**, ni con un backfill
manual, porque `billing:generate-monthly` con periodo explícito comprueba el día antes de
resolver el periodo. Peor: `auditMonthlyBilling()` también salta esos routers
(«no es un no-show, no hay nada que auditar»), así que `billing:verify-monthly` guardaba
silencio sobre un router que no factura a **ninguno** de sus clientes.

### 42.3 El arreglo: la primera factura se emite al dar de alta

`BillingService::issueFirstInvoiceOnSignup()` emite la mensualidad del mes en curso dentro
del propio request del alta, después del commit del cliente. No es una segunda forma de
facturar: mismo `invoice_type`, mismo periodo y misma fórmula (`FirstInvoicePolicy`) que la
corrida mensual — sólo adelantada al momento en que el cliente entra al sistema, que es
cuando el operador ya vio el número en la vista previa.

Decisiones que vale la pena dejar escritas:

| Decisión | Por qué |
|---|---|
| Reutiliza `createMonthlyInvoiceFor()` | Arrastre, adicionales, saldo a favor y notificación entran igual que en la corrida. Una copia habría cobrado de menos |
| La idempotencia ya existía (`monthlyInvoiceExists`, por **solape de periodos**) | La corrida ve el mes facturado y lo salta. No hizo falta inventar un candado nuevo |
| **No** se emite en cobro **vencido** | Ahí la primera factura sale cuando el mes ya se consumió; adelantarla sería cambiarle el negocio a quien eligió cobrar vencido. La corrida la emite el mes siguiente, prorrateada |
| **No** se emite en un alta **retroactiva** (servicio iniciado en un mes anterior) | Eso no es "primera factura" sino la mensualidad de siempre: emitirla al cargar el cliente sería un cobro que nadie pidió |
| Nunca tumba el alta | El cliente ya está commiteado; un fallo se registra y queda `billing:first-invoice` para reintentar |
| `resolveDueDate()` se extrajo a un método | Lo usan las dos vías. Duplicado, la misma factura habría vencido en fechas distintas según quién la creó |
| El tenant y el plan se resuelven **sin** el scope global | La relación `user()` y el modelo `Plan` van tenant-scoped: con un superadmin dando de alta a un cliente de otro tenant devolvían `null` y el cliente quedaba sin factura sin decir por qué. El aislamiento se comprueba explícitamente contra el tenant del perfil |

La respuesta del alta incluye `first_invoice` y el toast del formulario dice con qué número
salió, para que el operador no tenga que ir a buscarla.

### 42.4 Lo que NO arregla

Sólo la **primera** factura. Si el router sigue sin `create_invoice`, la mensualidad del mes
siguiente tampoco saldrá: hay que configurarle el día de facturación. Ver **P-28** en
`MEJORAS_RECOMENDADAS.md` — el punto ciego de la auditoría sigue abierto.

Tampoco cambia la notificación: `createMonthlyInvoiceFor()` avisa al cliente por
correo/WhatsApp de forma **síncrona**, así que ese envío ahora ocurre dentro del request del
alta. Es deuda aceptada a conciencia — el cliente debe enterarse de su primera factura en el
momento, y el fallo del aviso ya está aislado en su propio `try/catch` (nunca deshace la
factura). El coste es latencia: un SMTP lento suma segundos al alta.

### 42.5 Verificación

`FirstInvoiceOnSignupTest` (10 pruebas): el alta emite la prorrateada aunque el router no
tenga día de facturación, la corrida posterior no la duplica, el vencimiento respeta
`payment_day`, y `none` / excluido / cortesía / retirado / vencido / alta retroactiva no
facturan. Suite completa: 876 pruebas en verde.

---

## 43. El cliente pagaba y se quedaba cortado para siempre — 2026-08-18

### 43.1 El síntoma

Reporte de operación: *"WINDER VELA, si está suspendido y hacen pago de una factura se debe
activar automáticamente, y avisar si está suspendido al registrar el pago"*.

La reconexión automática al pagar ya existía desde § 20 y sus pruebas pasaban. Pero en
producción había clientes **al día y todavía marcados `suspendido`**:

| Cliente | Último pago | Facturas vencidas | `service_status` |
|---|---|---|---|
| #388 CRISTIAN RAMIREZ | $52.500 el 2026-08-18 | 0 | `suspendido` |
| #394 DEIBY PEREZ | $105.000 el 2026-08-11 | 0 | `suspendido` |
| #639 CRISTINA RAMIREZ | $63.000 el 2026-08-05 | 0 | `suspendido` |
| #755 GABRIEL VALDERRAMA | $52.500 el 2026-07-15 | 0 | `suspendido` |
| #985 MIRIAN STELLA GARCIA | — | 0 | `suspendido` |

### 43.2 La causa raíz

`reactivateIfCleared()` sólo consideraba cortado a un cliente cuyo **último
`suspension_action_logs` fuera `SUSPEND/success`**:

```php
$currentlyCut = $latest
    && $latest->action === SuspensionActionLog::ACTION_SUSPEND
    && $latest->status === SuspensionActionLog::STATUS_SUCCESS;  // ← el agujero
if (!$currentlyCut) return;
```

Los cinco clientes tenían su último log en **`SUSPEND/failed`**: el corte se ordenó, el
router no respondió, pero la BD **sí** quedó en `status = false` / `suspendido`. Resultado:

1. El cliente pagaba → `reactivateIfCleared()` salía por el `return` sin tocar nada.
2. Quedaba marcado `suspendido` en el panel pese a no deber un peso.
3. Y —lo peor— `billing:reconcile-suspensions` barre por `status = false`, así que
   **lo volvía a cortar en la RB** en la siguiente pasada. El sistema peleaba contra el pago.

La única salida era que alguien lo reactivara a mano. Que es exactamente lo que había pasado
con WINDER VELA (#918): sin ningún log de suspensión y sin rastro en `audit_logs`, alguien lo
puso en `activo` por fuera del flujo.

Las pruebas no lo vieron porque el *helper* del test creaba siempre el log en
`STATUS_SUCCESS` — el único camino feliz.

### 43.3 La decisión: dos señales, no una

Un corte ahora se detecta por **BD o router**, y basta con que una diga que sí:

- **BD:** `status = false` **o** `service_status = 'suspendido'`.
- **Router:** último log del par cliente+router es un `SUSPEND` en **cualquier** estado
  (`success`, `failed`, `pending`).

`failed`/`pending` entran a propósito: si el corte quedó a medias el estado real del equipo
es incierto, y quitar la IP de `ISPWATCH_SUSPENDIDOS` es idempotente — sobra intentarlo,
falta no intentarlo.

Se excluyen `retirado` y `cancelado` reusando `CustomerProfile::BILLABLE_SERVICE_STATUSES`:
son bajas deliberadas y pagar una deuda vieja no revive un servicio dado de baja. Antes esto
no hacía falta porque el filtro por `SUSPEND/success` los tapaba de rebote; al ampliar la
detección pasó a ser una condición explícita.

### 43.4 Deuda aceptada: la BD se corrige aunque el router falle

Antes, el estado de la BD sólo se tocaba `if ($ok && ...)`. Ahora se corrige **siempre** que
el saldo quedó en cero. Es la decisión menos mala entre dos daños:

- Dejar `status = false` en un cliente que ya pagó **garantiza** que el reconciliador lo
  re-corte. Daño activo, recurrente y silencioso.
- Mostrar `activo` con el equipo aún bloqueado es un daño pasivo, y no es silencioso: queda
  el `UNSUSPEND/failed` (reintentable desde Acciones masivas) y el cajero lo ve en la
  respuesta del pago.

El coste real está anotado en `MEJORAS_RECOMENDADAS.md` (**P-29**): no existe reconciliador
en sentido inverso, es decir, nada reintenta solo un `UNSUSPEND/failed`.

### 43.5 El aviso al cajero

La segunda mitad del reporte. Antes no había ninguna señal de que el cliente estuviera
cortado en el momento de cobrarle.

- **Antes de cobrar:** `GET /billing/customers/{id}/balance` ahora devuelve `suspension`
  (`suspensionStatusFor()`, que evalúa **las mismas dos señales** para que el aviso y la
  acción no puedan contradecirse). El front pinta un aviso ámbar al elegir al cliente, tanto
  en *Registrar Recaudo* como en la pestaña **Facturación** de la ficha.
- **Al cobrar:** `POST /billing/payments` devuelve la clave `reactivation`
  (`was_suspended` / `reactivated` / `router_ok` / `message`), y la UI distingue tres
  desenlaces: reconectado (verde), activo pero sin confirmación del router (rojo, hay que ir
  a revisarlo) y sigue cortado por vencidas (ámbar, con el conteo).

`reactivation` viaja como propiedad PHP declarada en `Payment`, **no** como atributo
Eloquent: no existe la columna, y si entrara al array de atributos el primer `save()`
posterior intentaría escribirla.

### 43.6 El pasivo acumulado

El arreglo cubre los pagos nuevos, no a los que ya estaban atrapados. Nuevo comando
`billing:repair-paid-suspended` (`--tenant=`, `--apply`; arranca en **dry-run**), que recorre
a los suspendidos en BD y le pasa cada uno por el mismo `reactivateIfCleared()` — mismas
reglas, sin lógica duplicada.

Un candidato debe tener **al menos una factura**. El filtro salió de revisar el dry-run:
MIRIAN STELLA GARCIA (#985) aparecía como "al día" teniendo **cero facturas y cero pagos** —
está marcada *no facturar*, así que nunca estuvo en mora y el barrido no tenía nada que
reparar en ella. El filtro **no** es `exclude_from_billing`: GABRIEL VALDERRAMA (#755)
también lo tiene puesto, pero tiene una factura pagada en su totalidad, y ése sí saldó su
cuenta. La columna *No facturar* se muestra en la tabla para que el operador lea el matiz en
vez de que el comando lo decida por él.

Dry-run en producción (tenant #19 CNO-SEDE CHAGUANI): **4 candidatos, 12 que siguen debiendo
y no se tocan.**

Los cuatro tienen su último corte en `SUSPEND/failed` con motivo `reconcile` y el error
*"Failed to add IP to suspended list"*, con los reintentos agotados. Es decir: **el bloqueo
nunca llegó a aplicarse en el router**, así que lo más probable es que estos clientes
estuvieran navegando con normalidad y el daño fuera sólo el estado falso en el panel — más
el riesgo permanente de que una pasada del reconciliador acertara y los cortara de verdad.

### 43.7 Verificación

`AutoReconnectOnPaymentTest` pasó de 3 a 9 pruebas; las 6 nuevas cubren justo lo que no se
veía: corte con log `failed`, suspendido en BD sin ningún log, fallo del router (la BD se
corrige igual y el resultado lo reporta), retirado que **no** se reactiva, y las dos del
aviso previo.

`RepairPaidSuspendedTest` (7 pruebas) ancla el comando: el dry-run no toca nada, `--apply`
reconecta, el que sigue debiendo se queda cortado, el retirado nunca es candidato, `--tenant`
acota el barrido, y los dos casos que salieron del dry-run real — sin ninguna factura **no**
es candidato (MIRIAN), *no facturar* con factura pagada **sí** lo es (GABRIEL).

Suite completa: **889 pruebas en verde**; build de Vite limpio.

### 41.5 Aplicado en producción — 2026-08-18

Sobre `CORE_SAN_ISIDRO` (hEX 6.47.10), sin desplazamiento al sitio. Se llegó al equipo con
una ruta temporal `10.72.103.1/32` por su túnel en el CORE (borrada al terminar):

```
/ppp profile add name=ISPWatch-VPN change-tcp-mss=yes
/interface l2tp-client set [find name=ISPWatch-VPN-CORE] profile=ISPWatch-VPN
```

El `set` reinicia la interfaz, así que la renegociación fue inmediata; **no hizo falta
tocar el `disable/enable`**, que es lo único que podía dejar el equipo incomunicado.

| | antes | después |
|---|---|---|
| dirección del túnel en el cliente | `10.72.103.1/32` | `172.16.16.253/32` |
| `/ping 172.16.16.253 ttl=1` desde el CORE | `TTL exceeded` de `10.72.103.1` | contesta él, 0 % pérdida |
| `router:probe-overlay 62` | `NO ES ÉL` | `RESPONDE` |
| lectura de interfaces WAN | fallaba por los dos caminos | 5 interfaces por `CORE_SSH_EXEC` |

De paso quedó descartada la última hipótesis que circulaba —"es el usuario"—: el `/user print`
que devolvió `ispwatch group=full` lo ejecutó **ese mismo usuario** con `exit-code: 0`. La
credencial nunca estuvo mal; lo que fallaba era que sus paquetes no llegaban.

---

## 44. Borrar un core dejaba a sus clientes huérfanos — 2026-08-19

### 44.1 El síntoma

Reporte de operación: *"cuando voy a borrar un core me deja sin problema, eso no se puede hacer
si hay clientes que dependen de un core"*.

El `DELETE /api/routers/{id}` devolvía **200** con cualquier cantidad de clientes encima.

### 44.2 La causa raíz

`RouterController::destroy()` era literalmente `$router->delete()`, y la FK creada en
`2026_01_08_003450_add_router_id_to_customer_profile_table` es:

```php
$table->foreign('router_id')->references('id')->on('router')->onDelete('set null');
```

`SET NULL` **no falla**: obedece en silencio. No hay excepción que atrapar ni 500 que
investigar; el borrado "sale bien" y deja el daño repartido por todo el sistema:

| Qué depende de `customer_profile.router_id` | Qué pasa con `router_id = NULL` |
|---|---|
| Facturación mensual | El ciclo se lee del router (§ *billing is router-driven*): sin router, no factura |
| Corte y reconexión por mora | No hay equipo al que mandar la orden |
| Falla masiva | El cliente no entra en la audiencia del aviso |
| Aprovisionamiento / reaprovisionamiento | El botón exige router, plan e IP |
| Recuperación | **Ninguna**: el vínculo original no queda registrado en ninguna parte |

Es la peor forma de pérdida de datos: silenciosa, masiva y sin traza para revertirla.

### 44.3 La decisión: dos niveles, no uno

Bloquear todo borrado con clientes referenciados era la respuesta obvia, y es la equivocada:
un core retirado hace años conserva las filas de sus clientes **dados de baja**, que nunca se
van a reasignar. Ese router quedaría imposible de borrar para siempre.

Se separa por `service_status`, reusando `CustomerProfile::BILLABLE_SERVICE_STATUSES` para no
inventar una definición paralela de "cliente vivo":

| Situación | Respuesta |
|---|---|
| Clientes vivos (`activo`/`gratis`/`suspendido`, o `NULL`) | `409` **incondicional** — `?force=1` no lo salta |
| Sólo bajas (`retirado`/`cancelado`) | `409` con `requires_force`; se borra repitiendo con `?force=1` |
| Sin clientes | `200` |

`suspendido` cuenta como vivo **a propósito**: un cortado por mora sigue facturando y se
reconecta al pagar (§ 20, § 43). Las filas con `service_status = NULL` también: son anteriores
a la columna y en la práctica son clientes normales — el mismo criterio que usa el ciclo
mensual.

`force` sólo perdona la pérdida del *histórico* de a qué core estuvo conectado alguien que ya
no es cliente. Nunca perdona dejar sin servicio a alguien que sí lo es.

### 44.4 Que el usuario no llegue a pulsar el botón

`GET /api/routers` devuelve ahora `active_customers_count` (un `withCount` con el mismo scope
`billableServiceStatus`). `Routers.vue` lo usa para sustituir el "¿Estás seguro?" por el conteo
de clientes y **esconder el botón de borrar**. El rechazo real sigue estando en la API: el
contador de la lista puede venir viejo, la validación del servidor no.

El `catch` del modal distinguía sólo entre éxito y *"Ocurrió un error inesperado"*. Un 409 no
es inesperado — es la respuesta correcta — así que se muestra el mensaje del servidor dentro
del modal, con el contador refrescado con lo que acaba de decir la API.

### 44.5 Lo que queda fuera

La garantía es **de aplicación**, no de base de datos: un `DELETE` por SQL directo sigue
poniendo `router_id` a NULL. Anotado como `P-FK-1` en `MEJORAS_RECOMENDADAS.md`.

`tests/Feature/Router/RouterDeletionTest.php` — 6 pruebas: rechazo con clientes vivos, `force`
que no sobrescribe ese rechazo, fila antigua sin `service_status` contada como viva, camino de
las bajas con y sin `force`, clientes de otro router que no estorban, y el contador de la
lista.

---

## 45. El contrato de la API existía sólo en prosa — 2026-08-19

### 45.1 El hueco

Colombia Net de Occidente pidió formalmente, para arrancar su fase de solo lectura, el
**OpenAPI generado/sanitizado de la API partner**. Al ir a buscarlo apareció que no existe:
toda la especificación vivía en la § 22 de `API_REFERENCE.md`, en prosa y en español.

Un humano la lee bien. El problema es que un integrador no la lee: la **compila**. Con el
archivo, sus herramientas le generan el cliente, le validan las respuestas y le arman las
pruebas. Sin él, cada campo se infiere, y una inferencia equivocada no falla el día que se
escribe — falla semanas después, en el entorno del integrador, y lo primero que se pone en
duda es su código y no nuestra documentación.

### 45.2 Los tipos se verificaron contra la base, no contra el modelo

Escribir el esquema leyendo los controladores habría producido un archivo verosímil y
equivocado. Se consultaron los tipos reales que devuelve producción, y tres no eran lo que
parecían:

| Campo | Lo que parece | Lo que es |
|---|---|---|
| `total`, `amount`, `credit_balance`, `latitude`… | número | **cadena** (`"85000.00"`): PostgreSQL entrega `numeric` como texto |
| `plan.speed_down` / `speed_up` | número de bits | **texto** (`"10M"`): es lo que se aplica literal en el equipo |
| `plan.price` | decimal como los demás | **entero** — la columna es distinta |

Los importes se dejan como cadena a propósito y así queda escrito en el contrato: pasar
dinero por un float binario introduce redondeo justo en cartera.

Apareció además una inconsistencia real que ahora está documentada en vez de escondida:
**`created_at`/`updated_at` de `/customers` salen como `2026-07-03 18:29:20`**, sin `T` ni
`Z`, mientras el resto de la API usa ISO-8601. La causa es que esas columnas se seleccionan
sobre `CustomerProfile`, un modelo que no las declara como fecha —`customer_profile` no
tiene timestamps propios—, así que Eloquent no las castea. Cambiar el formato ahora sería
romperle el contrato a quien ya consume; se documenta y se anota como deuda.

### 45.3 El archivo se sirve, no sólo se envía

`GET /api/v1/partner/openapi.yaml`, dentro del mismo grupo y sin `ability` (como `ping`).

El motivo es concreto: el archivo que tiene el integrador y el código que corre se separan
en cuanto alguien reenvía una versión vieja por correo. Pidiéndolo a la API, lo que recibe
es por definición el del despliegue que le está respondiendo. Sigue exigiendo llave válida,
IP autorizada y HTTPS.

Vive en `docs/openapi/` y no en `public/`: es documentación del proyecto —se revisa en el
mismo PR que el código— y servirla desde ahí evita una segunda copia.

**OpenAPI 3.0.3 y no 3.1** por compatibilidad de generadores de clientes. El precio es
escribir `nullable: true` en vez de `type: [string, "null"]`; a cambio, cualquier
herramienta del integrador lo lee entero.

### 45.4 Lo que impide que se desincronice

`PartnerOpenApiContractTest` compara las rutas reales del grupo `v1/partner` contra las que
declara el YAML, en los dos sentidos —ninguna sin documentar, ninguna fantasma— y verifica
que el `ability` que exige el código sea el que anuncia la extensión `x-ability`. Agregar,
quitar o cambiarle el permiso a un endpoint sin tocar el archivo rompe el CI en el mismo PR.

No se parsea el YAML completo: el proyecto no trae `symfony/yaml` y sumar una dependencia
para leer un archivo en las pruebas es peor negocio que leerlo de forma acotada. El test es
explícito sobre su alcance — verifica la correspondencia ruta ↔ contrato, no la validez del
esquema entero, que se comprobó aparte al escribirlo.

### 45.5 El Centro de Ayuda pasó a índice fijo

Era una rejilla de once tarjetas con el artículo en un modal. Con 41 artículos eso obliga a
barrer la pantalla para encontrar un tema, y el modal tapa el índice justo cuando uno
quiere saltar al siguiente artículo. Ahora es índice a la izquierda —con buscador que
filtra por artículo y por categoría— y lectura en la misma página, con anterior/siguiente y
enlace directo por artículo (`#articulo-12`).

**El contenido no se tocó.** Las 11 categorías y los 41 artículos siguen viniendo de la
base y editándose desde el panel; lo que cambió es la navegación. Cualquier otra decisión
habría implicado borrar contenido que alguien escribió.

De paso se registraron cuatro iconos que se usaban sin estar dados de alta en `app.js`
(`hi-folder`, `bi-shield-exclamation`, `bi-clipboard-check`, `bi-plug`): renderizaban vacío,
y en el diseño anterior casi no se notaba porque el icono de categoría era decorativo.

### 45.6 Contenido nuevo en el Centro de Ayuda: por qué migración y no seeder

Se agregó la categoría **Integraciones y API** con cinco artículos, en lenguaje de usuario:
qué es la API, cómo emitir una llave, qué ve cada permiso, qué revisar cuando el integrador
reporta un error, y qué documentación entregarle.

El problema de fondo es que el Centro de Ayuda se puebla por dos caminos incompatibles:
`HelpCenterSeeder` **borra y vuelve a sembrar todo**, y los seeders sólo corren en
`ispwatch_dev`. Escribir el contenido en el seeder lo habría dejado fuera de producción,
que es el único sitio donde un ISP lo lee; escribirlo sólo en una migración lo habría hecho
desaparecer la próxima vez que alguien re-sembrara en desarrollo.

La salida es un archivo compartido —`database/seeders/content/api_publica_articles.php`—
que alimenta a los dos. La migración es **idempotente por título y no sobrescribe**: si
alguien editó el texto desde el panel, su versión manda. Fijado por
`ApiPublicaHelpContentTest`, que comprueba los dos caminos.

### 45.7 Estado

Suite completa en verde: **894 pruebas, 2 795 aserciones**. Build de Vite limpio.

El host de producción quedó confirmado el mismo día: **`https://ispwatch-crm.app`**. El
ejemplo de la § 22 de `API_REFERENCE.md` decía `app.ispwatch.co` y era falso — el resto del
documento y `.env.production` siempre dijeron lo correcto. Nadie lo notó porque ninguna
prueba mira eso, y es el primer dato que copia un integrador.

Pendiente al desplegar: `migrate:both`, por la migración del Centro de Ayuda.

---

## 46. El producto no estaba versionado: la pantalla decía v1.0.0 desde mayo — 2026-08-19

### 46.1 Lo que había

Tres fuentes, ninguna de acuerdo con las otras:

| Dónde | Qué decía |
|---|---|
| Único tag de git | `v1.0.0-beta`, del 2026-05-18 — con **395 commits** encima |
| `Settings.vue` → Sistema | `v1.0.0`, escrito a mano dentro de un `<p>` |
| `package.json` / `composer.json` | nada |

O sea que a la pregunta con la que empieza cualquier diagnóstico —«¿qué versión tiene este
cliente?»— sólo se podía responder leyendo el log de git y adivinando qué había llegado al
droplet. Un número de versión en el que nadie confía es peor que no tener número: convierte
la primera pregunta de soporte en ruido.

En la misma pantalla, **«Última Actualización» era `new Date()`**: le decía al usuario que
el sistema se actualizó hoy, cualquier día que mirara. Un panel que informa siempre lo mismo
no informa; simula.

### 46.2 Dónde vive el número

`config/version.php` — `number` + `released_at`. No un archivo `VERSION` suelto ni el campo
`version` de `composer.json`: como config, entra en `config:cache` con todo lo demás y se lee
igual desde el controlador, el test y una consola.

El frontend **no lo trae escrito**: lo pide a `GET /api/system/version`. Dos razones, y la
segunda es la que importa: un valor escrito en la plantilla gana sobre el del servidor y
nadie lo nota, porque *parece* bien; y el bundle puede venir cacheado de un despliegue
anterior, o sea que el navegador podría estar mostrando la versión de la semana pasada
mientras el backend ya corre otra.

El endpoint va **sin permiso**. Exigir `view_settings` le negaría la respuesta justamente a
quien está llamando a soporte, que no siempre es administrador.

### 46.3 Qué impide que se quede quieto

El modo de fallo del versionado no es fallar: es **no moverse**. Alguien publica, se olvida
de subir el número, y durante meses todo el mundo cree que corre algo que no corre. Es
exactamente lo que pasó entre mayo y agosto.

`VersionConsistencyTest` ata las tres cosas que se mueven juntas:

- la versión configurada es SemVer válida;
- la **primera entrada del `CHANGELOG.md` es esa misma versión, con esa misma fecha**;
- la API la devuelve a cualquier autenticado, y no sin sesión;
- **no hay ningún `v1.2.3` escrito a mano en `Settings.vue`** — la regresión concreta que
  este archivo existe para impedir.

Lo que ninguna prueba puede atar es el tag de git: vive fuera del repo de trabajo. Queda
como paso manual documentado en el manual del desarrollador.

### 46.4 Dos versionados que no se deben confundir

La versión del producto **no** es la de la API partner. `/api/v1/partner` tiene su propio
contrato y su propio ciclo de vida (§ 45), justamente para que ISPWatch pueda avanzar sin
romperle nada al integrador. Que el producto pase a 2.0.0 no convierte a la API en v2, y una
`v2` de la API no obliga a un mayor del producto.

Está escrito en los tres sitios donde alguien podría asumir lo contrario: el encabezado de
`config/version.php`, el del `CHANGELOG.md` y la sección de publicación del manual del
desarrollador.

### 46.5 Por qué 1.0.0 y no 1.0.0-final o 2.0.0

Porque `v1.0.0-beta` ya existía y la plataforma lleva meses cobrando y cortando en
producción: seguir llamándola beta era la mentira contraria. 1.0.0 es la primera versión
numerada de verdad, y **no "añade" todo lo que lista su entrada del CHANGELOG** — le pone
nombre a lo que ya estaba funcionando y abre el registro de aquí en adelante. Está dicho así
en el propio CHANGELOG para que nadie lo lea como una entrega.

### 46.6 Lo que queda fuera

En la misma pantalla, **«Estado del Sistema: Operativo»** sigue siendo un texto fijo con un
punto verde: no comprueba nada. Se dejó como estaba porque un estado honesto exige
verificaciones reales —y la que de verdad haría falta es si el planificador corrió, que ya
tuvo su propio incidente—. Anotado como P-33.

---

## 47. Las llaves de API y la auditoría se veían rotas en modo oscuro — 2026-08-19

### 47.1 El síntoma

En *Configuración → Llaves API*, los campos del formulario aparecían como **cajas blancas sin
relleno** sobre la tarjeta oscura, con la etiqueta pegada a la izquierda en la misma línea en vez
de encima. La pantalla entera se leía como una cuadrícula de recuadros sueltos. En *Auditoría*,
los filtros salían con el marco fino y el texto pegado al borde que dibuja el navegador por su
cuenta. Y las pestañas *Llaves API* y *Auditoría* no tenían icono, mientras sus vecinas
—*Importar Datos*, *Sistema*— sí.

### 47.2 Tres causas distintas, ninguna con señal

**1. `.input` y `.label` son `scoped`.** `Settings.vue` las define en su propio `<style scoped>`,
así que sólo aplican dentro de esa plantilla. `ApiKeysSection.vue` y `TenantApiKeysSection.vue`
—que salieron de ahí como componentes aparte— las usan en cada campo y **no reciben nada**: un
`class="input"` que no resuelve a ninguna regla deja el control con el estilo por defecto del
navegador, que en un tema oscuro es blanco. No falla el build, no hay warning y en modo claro
apenas se nota. Ese es el motivo de que llegara a producción.

**2. Los filtros de auditoría llevaban `border-gray-300` sin `border`.** En Tailwind el color del
borde no crea el borde; sin `border` ni `px`/`py`, el `<select>` y los `<input type="date">` se
quedan con el estilo nativo. Se veía «casi bien», que es peor que verse mal: nadie lo reporta.

**3. `md-vpnkey`, `md-history` y `md-personadd` nunca se registraron.** `oh-vue-icons` sólo dibuja
los iconos pasados a `addIcons()` en `resources/js/app.js`. Con un nombre no registrado **renderiza
un hueco vacío y no dice nada** — ni error de consola, ni advertencia de build. Las tres pestañas
nuevas se añadieron con nombres de icono correctos y sin el `import` correspondiente.

### 47.3 Qué se hizo

- **Iconos.** `MdVpnkey`, `MdHistory` y `MdPersonadd` importados y registrados; se sumaron
  `MdContentcopy` y `MdRefresh`, que ahora usan los botones de copiar y actualizar.
- **Formularios.** Cada sección declara sus `.label`/`.input` en su propio `<style scoped>`, con
  fondo `gray-900/60` y foco anillado. No se movieron a `app.css` ni se activó
  `@tailwindcss/forms` —que está instalado pero **no** en los `plugins` de la config— porque eso
  normaliza todos los controles nativos de la aplicación de golpe y merece su propio PR. Queda
  anotado como P-36.
- **Menos marcos.** Los recuadros con borde se sustituyeron por superficies con fondo suave
  (`tile`, `panel`): era la acumulación de bordes lo que producía el efecto de cuadrícula.
- **Llaves API.** Los cuatro contadores de cuota llevan barra de progreso; la vigencia tiene
  atajos de 30/60/máximo; los permisos son tarjetas seleccionables en vez de casillas sueltas; las
  IPs escritas se muestran como etiquetas a medida que se teclean; y la columna de vencimiento se
  volvió **Estado** — *Vigente · N d*, *Vence en N d* en ámbar desde una semana antes, *Vencida*,
  *Revocada*—, porque una fecha suelta obliga a hacer la resta mental justo cuando importa.
- **Auditoría.** El buscador filtra solo con 400 ms de espera y los demás filtros se aplican al
  elegirlos; el panel se pliega, pero lo aplicado queda a la vista como fichas que se quitan una
  por una. El detalle de cada movimiento pasó del volcado JSON a una tabla *campo / antes /
  después*.

### 47.4 Lo que esto deja dicho

Un componente que se extrae de una pantalla grande **se lleva las clases y deja atrás los
estilos**. Es una regresión silenciosa por construcción: el marcado sigue siendo válido, el build
pasa y las pruebas —que no miran píxeles— también. Mientras `.input` y `.label` sigan definidas
siete veces en siete archivos, va a volver a pasar; el arreglo de fondo es un `@layer components`
compartido, y está propuesto en `MEJORAS_RECOMENDADAS.md` P-36.

Quedó registrado además como trampa #53 y #54 del manual del desarrollador: los estilos `scoped`
que no bajan al hijo, y el `<v-icon>` con un nombre sin registrar que no se ve y no avisa.

---

## 49. La API era usable y nadie sabía cómo — 2026-08-19

> Numeración fuera de orden a propósito: esta sección y la § 50 se escribieron en una
> rama que partió de antes de que la § 48 (`feat/health-deep-and-db-failure-handling`)
> se fusionara en `main`. Se numeraron después de fusionar, así que quedaron por encima
> de una fecha anterior. El orden real de los hechos es el que dice cada título.

### 49.1 El hueco

Horas después de publicar el contrato OpenAPI (§ 45), el operador emitió su primera llave y
la pregunta fue inmediata: *«no veo una documentación pública en producción que me diga qué
comandos debo usar»*.

Tenía razón, y el hueco era exactamente el que el § 45 no cubría. El OpenAPI resuelve el
problema del **integrador**, que lo compila. No resuelve el del **ISP**, que acaba de pulsar
«emitir» y se queda mirando una cadena de sesenta caracteres sin saber qué hacer con ella.
Lo que había sobre la API estaba en el Centro de Ayuda —cómo emitir, qué ve cada permiso—
pero nada decía cómo hacer la primera llamada.

Diagnóstico del estado real en ese momento: la llave estaba bien configurada (4 permisos
correctos, allowlist puesta, vence en 90 días) y `api_key_request_logs` tenía **cero filas**.
La API no estaba fallando; nadie había podido llamarla.

### 49.2 Dónde va la documentación: donde está el usuario

Un artículo nuevo del Centro de Ayuda —«Probar la API: primeros comandos, Postman y curl»—
con la dirección base, el formato de la llave, la cabecera `Accept`, el orden de prueba, la
importación del contrato en Postman y la tabla de errores en lenguaje de operador.

Pero el artículo por sí solo repite el problema en menor escala: está a tres clics y una
búsqueda de distancia de donde el usuario está parado. Por eso el cambio que de verdad
cierra el hueco es el otro: **al emitir la llave, el panel muestra el comando de prueba ya
armado con esa llave**, con botón de copiar, junto a la advertencia de que no se vuelve a
mostrar. Convierte «ya tengo la llave» en «ya la probé», que es donde se descubre si la IP
quedó bien.

La URL base no está escrita a mano ni viene de una variable del frontend: sale de
`window.location.origin`. El panel se sirve del mismo despliegue que atiende la API, así que
el origen actual **es** la respuesta correcta y no puede quedarse viejo si cambia el dominio.

### 49.3 El consejo que dábamos no funcionaba

La documentación decía —y el propio `ping` está diseñado para eso— que ante un problema de
allowlist el integrador consulte `/ping` para ver con qué IP lo ve el servidor.

**No funciona en el caso para el que existe.** La comprobación de allowlist vive en
`EnsureApiKeyRequest`, o sea en el middleware, *antes* del controlador: con la IP mal, la
respuesta es `403 ip_not_allowed` y nunca se llega a `ping`. El remedio documentado sólo
sirve cuando ya no hace falta.

El camino que sí funciona existía y no estaba dicho: la bitácora de peticiones del panel
(*Ver peticiones*) registra la IP de origen y el motivo del rechazo **también** en las
llamadas denegadas. Queda escrito en el artículo y en el propio panel.

Agravante que lo vuelve caro: **la allowlist de una llave emitida no se puede editar** —no
hay ruta de actualización, sólo crear y revocar—, así que equivocarse de IP cuesta emitir
otra llave. Por eso el aviso ahora aparece antes de que ocurra.

### 49.4 Dos escapes de barra invertida que sí rompieron cosas

Al armar el comando de ejemplo, la misma trampa mordió dos veces en lenguajes distintos:

- en JavaScript, una barra invertida al final de línea **dentro de un template literal** es
  continuación de línea: desaparece, y el comando se copiaba en una sola línea sin las barras
  que curl espera. Se arma por líneas con `join`, que no admite ambigüedad;
- el mismo carácter, escribiendo el artículo con un script de Python, colapsó el bloque
  `<pre>` del HTML por la misma razón.

Nada de esto lo detecta una prueba: el resultado es un comando que *parece* bien y que, en el
primer caso, hasta funciona al pegarlo. Se verificó imprimiendo la cadena final.

### 49.5 Por qué una migración nueva y no editar la del § 45.6

La 2026_08_19_100000 ya había corrido en producción (lote 88, aplicada por el despliegue
automático al fusionar el PR). Laravel no la vuelve a ejecutar, así que agregar el artículo
al archivo compartido no lo habría llevado a ningún sitio donde alguien lo lea.

Editar una migración ya aplicada es peor: funciona en las bases nuevas y deja fuera
exactamente a la que importa. El artículo entra por una migración propia, con el mismo bucle
idempotente. El bucle se duplica a conciencia — una migración es un registro histórico, y
extraerlo a una clase compartida significa que cambiarla dentro de seis meses cambia también
lo que hicieron las migraciones ya ejecutadas.

---

## 48. Caída total: el chequeo de salud decía 200 — 2026-08-20

Quince horas de indisponibilidad completa. Cero alertas. Es el incidente más largo
registrado y el que menos código requirió para producirse: una contraseña.

### 48.1 Qué pasó

La noche del 19 se rotó la contraseña de Supabase como parte de un saneamiento de
credenciales filtradas (estaban en texto plano en `backup/*.rsc` y en el historial de
Git). La rotación fue correcta y necesaria. Lo que no ocurrió fue actualizar
`DB_PASSWORD` en DigitalOcean.

Producción usa la base de datos para tres cosas más allá de los datos:

```
CACHE_STORE=database   SESSION_DRIVER=database   QUEUE_CONNECTION=database
```

Sin base de datos no hay sesión, ni caché, ni cola. No falla una función: fallan todas.

### 48.2 Por qué fue un bucle infinito y no una página de error

El manejador de `QueryException` en `bootstrap/app.php` respondía a las peticiones web
con `redirect()->back()`. `back()` busca el `Referer`; si no hay, busca la URL previa
**en la sesión** — que vivía en la base caída. Cae entonces al último recurso de
`UrlGenerator::previous()`, línea 174: `return $this->to('/')`.

Es decir: la raíz del sitio. El navegador iba a `/`, la petición volvía a reventar,
el manejador volvía a redirigir a `/`. `ERR_TOO_MANY_REDIRECTS`.

El mensaje al usuario tampoco ayudaba: toda `QueryException` devolvía **422** con
«Ocurrió un error al procesar tu solicitud». Un 422 afirma que los datos enviados están
mal. Durante horas el diagnóstico buscó un problema de validación mientras la base de
datos simplemente no respondía.

### 48.3 Por qué nadie se enteró

`GET /up` devolvió **200 durante las quince horas**. Es el chequeo por defecto de
Laravel: comprueba que el proceso PHP está vivo y no toca ninguna dependencia.
DigitalOcean lo consultaba, lo veía sano, y no marcó nada.

Los cinco comandos `Verify*` que auditan invariantes de negocio tampoco podían avisar,
y el motivo es estructural: **la vigilancia vivía dentro de lo vigilado.** El
planificador que los dispara usa la base para sus bloqueos; los comandos consultan la
base para decidir; el correo de alerta sale por una cola que es la base; y Converza lee
los eventos de esa misma base. Todo el aparato de detección murió con lo que debía
detectar.

### 48.4 El círculo vicioso del rollback

El despliegue automático de las 08:27 falló porque `run_command` ejecuta
`php artisan migrate --force` **antes** de levantar Apache, y `migrate` tampoco podía
conectar. App Platform revirtió al despliegue anterior.

Aquí está la trampa: **el rollback revierte también las variables de entorno.** Se podía
corregir `DB_PASSWORD` diez veces seguidas sin efecto alguno, porque el despliegue que
la aplicaba se caía y devolvía el valor viejo.

### 48.5 Y por qué el arreglo pareció no funcionar

Se corrigió la contraseña en el servicio web y el sitio siguió caído. Las variables de
entorno en App Platform son **por componente**: `worker` tiene su propio bloque y no
hereda nada del servicio web. Siguió reiniciándose en bucle, la app siguió en
*Degraded*, y el arreglo correcto pareció equivocado. El servicio se restableció al
aplicar el mismo cambio en el segundo componente.

### 48.6 Qué se hizo

**`app/Support/DatabaseFailure.php`** — distingue un fallo de infraestructura (SQLSTATE
de clase 08, 28, 53, 57, o el texto del driver cuando no hay código utilizable) de un
error de datos. Deliberadamente NO incluye la clase 42: una tabla que falta es un
despliegue incompleto, no una caída, y responder 503 lo escondería detrás de «vuelve
más tarde».

**El manejador de `QueryException`** ahora bifurca. Fallo de infraestructura → **503**
con `Retry-After`, y una vista estática sin sesión ni assets compilados
(`errors/database-unavailable.blade.php`). Nunca una redirección. Error de datos → se
mantiene el 422 y el `redirect()->back()` de siempre, que ahí sí es seguro porque la
sesión existe.

**`GET /health`** — chequeo profundo: base de datos, caché (escribe y relee, porque
un `get` a secas no distingue «funciona» de «devuelve null para todo»), cola
(profundidad y **edad** del trabajo más viejo), latido del planificador y migraciones
pendientes. Devuelve 503 si algo falla, con el detalle por componente.

Va registrado **sin ningún middleware**, desde el callback `then` de `bootstrap/app.php`.
No es descuido: el grupo `web` abre sesión y el grupo `api` aplica throttle, y ambos
dependen de la base de datos. Con cualquiera de los dos, el chequeo se caería junto con
aquello que debe diagnosticar.

**`system:heartbeat`** — el planificador escribe un latido cada minuto y `/health`
alerta cuando deja de llegar. Es un *dead man's switch*, y resuelve la clase de fallo
que ningún verificador interno puede detectar: **que el sistema no haya corrido**. Ya
había pasado con la facturación mensual (§ 26) y volvió a pasar aquí.

**`AuthController::login`** — el `catch (\Exception)` se tragaba las `ValidationException`
y convertía «falta el campo contraseña» en un 500 «Error interno del servidor». Se
relanza antes del catch genérico.

### 48.7 Una trampa que costó encontrar

El catch-all del SPA en `routes/web.php` (`/{any}` con `.*`) se registra **antes** que
las rutas del callback `then`, así que atendía `/health` y devolvía el HTML del
panel con un **200**. Las primeras pruebas del chequeo pasaban en verde siendo falsos
positivos — que es exactamente el fallo que este trabajo intenta eliminar, reproducido
dentro de su propio arreglo. El catch-all excluye ahora el prefijo `health/`.

### 48.8 Lo que esto deja dicho

- Un 200 en el chequeo de salud significa que el chequeo respondió. Nada más.
- Una variable de entorno no existe hasta que un despliegue **aterriza**; si falla, el
  rollback también la revierte.
- Las variables son por componente. Cambiar uno no cambia los demás.
- Rotar un secreto es una operación de dos lados: cambiarlo en el servicio y
  actualizarlo en la plataforma son el mismo paso, no dos tareas.
- Una alarma no puede compartir infraestructura con lo que vigila. Si la base cae y la
  alarma la necesita para avisar, no hay alarma: hay silencio, indistinguible de que
  todo esté bien.

### 48.9 Lo que queda pendiente

Sacar `migrate --force` del `run_command` hacia un job `PRE_DEPLOY`; contratar el
centinela externo que consulte `/health`; activar las alertas `RESTART_COUNT` en
App Platform; y separar desarrollo de producción, que hoy comparten la misma base de
datos de Supabase distinguidas sólo por *schema* — el motivo de fondo por el que las
credenciales de producción viven en el portátil de cada desarrollador y acabaron
circulando por WhatsApp. Ver `MEJORAS_RECOMENDADAS.md` § 7.

### 48.10 El planificador sí existe, y corre de una forma que puede morir en silencio

Durante la fase 1 se revisó la lista de componentes en App Platform y sólo aparecían
`ispwatch` y `worker`. La conclusión inmediata —«no hay planificador, no se está
facturando»— era **falsa**, y conviene dejar registrado por qué, porque el modo real es
más interesante que el imaginado.

El `run_command` del `worker` es:

```bash
composer install --no-dev --optimize-autoloader
mkdir -p storage/keys
if [ -n "$MIKROTIK_CORE_SSH_KEY_B64" ]; then ... fi
php artisan schedule:work --no-interaction &
exec php artisan queue:work --tries=1 --timeout=120 --sleep=3 --max-time=3600
```

O sea que el planificador **sí corre**, de fondo, dentro del contenedor de la cola. La
facturación, los cortes y los recordatorios llevan funcionando todo este tiempo. Funciona,
pero arrastra tres problemas:

**1. Un fallo del planificador es invisible.** `exec` hace que `queue:work` se convierta en
el proceso principal del contenedor. Si el `schedule:work` de fondo muere, el contenedor
sigue vivo, App Platform lo ve sano y no reinicia nada — y deja de ocurrir *todo* el ciclo
automático sin una sola señal. Es exactamente la misma forma del incidente que motivó este
capítulo: un supervisor que informa «sano» mientras lo que importa está muerto.

Esto convierte el latido de `system:heartbeat` (§ 48.6) de conveniencia en **requisito**.
Es el único mecanismo capaz de detectar ese fallo.

**2. `composer install` en el `run_command`.** Sobra: ya está en el `build_command`. Y como
`--max-time=3600` hace que la cola termine cada hora y el contenedor se reinicie, esa
instalación se repite **cada hora**, alargando cada arranque y añadiendo una dependencia de
red en el camino crítico. Si Packagist falla en ese momento, el contenedor no levanta.

**3. Dos procesos en un contenedor con 0,5 GB.** Compiten por memoria, y un pico de la cola
puede llevarse por delante al planificador. La especificación ya define un componente
`scheduler` separado precisamente para esto.

**Decisión:** no se toca ahora. El sistema funciona y separar los procesos en mitad de una
respuesta a incidente añade riesgo sin urgencia. Queda anotado en `MEJORAS_RECOMENDADAS.md`,
y con el latido desplegado el fallo silencioso deja de serlo — que era lo grave.

### 48.11 Un secreto, un sitio

La causa inmediata del incidente fue una contraseña desactualizada. La causa
mecánica —la que hacía el error probable en vez de improbable— era que **cada
componente llevaba su propia copia de las variables compartidas**: 37 claves
duplicadas, 13 de ellas secretos, la mayoría repetidas en los tres componentes.

Con esa estructura, rotar `DB_PASSWORD` exigía tres ediciones y nada impedía
hacer una sola. Se hizo una sola. El servicio web quedó bien, el `worker` se
quedó con la vieja, la aplicación siguió caída y el arreglo correcto pareció
equivocado — que fue lo que más tiempo costó del día.

El runbook ya decía «actualizar en los tres componentes». El paso estaba escrito
y no se siguió. **La conclusión no es escribirlo más grande: es que un
procedimiento que depende de la disciplina para no romper producción es un
procedimiento mal diseñado.** Si el sistema permite quedarse a medias, alguien
se quedará a medias.

App Platform admite un bloque `envs` a nivel de app que heredan todos los
componentes. La plantilla se reestructuró así:

| | Antes | Después |
|---|---|---|
| Variables a nivel de app | 0 | 37 |
| Duplicadas entre componentes | 37 | 0 |
| Sitios donde vive `DB_PASSWORD` | 3 | 1 |
| Sombreadas a propósito | — | 1 (`LOG_LEVEL`, `info` en el planificador) |

**La trampa al aplicarlo**, y es importante: una variable declarada dentro de un
componente **tiene precedencia** sobre la del nivel de app. Añadir el bloque sin
borrar las copias viejas deja las copias mandando, y una rotación aparentemente
correcta no surte ningún efecto, sin un solo mensaje de error. Hay que borrarlas.

De paso salió un fallo latente: **el `worker` no tenía ninguna variable
`MAIL_*`**, y es quien procesa la cola —o sea quien enviaría un correo encolado—.
Sin esas variables, `config/mail.php` cae a su valor por defecto, el canal `log`,
y el mensaje se escribe en el registro en vez de enviarse: sin error y sin rastro.
Hoy no hay ningún mailable encolado en uso (`CustomVerifyEmail`, la que se usa de
verdad, se envía de forma síncrona desde el servicio web; `VerifyEmailNotification`,
que sí lleva `ShouldQueue`, es código muerto), así que era una trampa armada y no
un fallo activo. Subir `MAIL_*` al nivel de app la desarma.

### 48.12 Segundo proveedor: alerta por silencio

`system:heartbeat` ahora, además del latido local, avisa a Healthchecks.io si hay
`HEALTHCHECKS_PING_URL` configurada.

No es redundancia por gusto. UptimeRobot consulta `/health` desde fuera y eso
cubre «la aplicación no responde», pero deja dos huecos: no avisa de su propio
silencio —nadie vigila al vigilante— y sólo puede ver un planificador muerto
mientras el servicio web siga vivo para contarlo.

Healthchecks invierte la dirección: en vez de que alguien pregunte desde fuera,
es el planificador quien avisa, y la alarma salta por **ausencia** de avisos. Dos
proveedores independientes, señales viajando en sentidos opuestos.

Dos decisiones de diseño:

- **El ping va DESPUÉS del latido local.** Si la escritura en caché falla —la base
  de datos es el almacén— la excepción sube, el comando falla y no se envía nada.
  Semántica correcta: el aviso hacia afuera significa «sigo vivo y además
  funciono», no sólo «este proceso existe».
- **Un fallo de red al pingar NO hace fallar el comando.** Si el aviso no sale, el
  propio Healthchecks lo detecta por el silencio; romper la tarea cada minuto por
  un blip de red sólo llenaría el log de errores que no lo son.

---

## 50. El allowlist de la API partner llevaba semanas fallando contra tráfico real, sin que nadie lo notara — 2026-08-21

### 50.1 El síntoma

Se emitió la primera llave read-only real para un integrador (Colombia Net de Occidente):
allowlist correcta, permisos correctos, verificada dos veces contra la IP pública del ISP.
La primera llamada —`GET /ping` desde curl— respondió `403 ip_not_allowed`.

### 50.2 El diagnóstico

`api_key_request_logs` tenía **cero filas en total** antes de este intento. Nunca antes
había llegado una petición real y externa a `/api/v1/partner/*` en producción — toda la
cobertura de pruebas fija `allowed_ips = ['127.0.0.1']` y llama desde el kernel de pruebas
de Laravel, que no pasa por ningún proxy. El mecanismo de allowlist **nunca se había
validado de punta a punta contra tráfico real**.

Con la bitácora de peticiones del panel se vio la IP que había quedado registrada:
`104.22.86.188`, en los cinco intentos, en dos días distintos, sin relación con la IP
pública real del ISP. `104.16.0.0/13` es un rango publicado de **Cloudflare**.

### 50.3 La causa

El sitio está detrás de Cloudflare. `bootstrap/app.php` tiene `trustProxies(at: '*')`
—necesario para DigitalOcean App Platform, según su propio comentario—, que hace que
Symfony recorra la cadena `X-Forwarded-For` confiando en cualquier salto. El problema es
anterior a eso: **DigitalOcean App Platform no conserva la cadena `X-Forwarded-For` que
Cloudflare arma**. Genera la suya propia a partir de con quién habló directamente —
Cloudflare—, y el dato original del visitante se pierde ahí, antes de que Laravel vea la
petición. Ninguna configuración de proxies de confianza del lado de Laravel puede
recuperar un dato que ya no está en la petición que le llega.

### 50.4 El alcance real: no era sólo la API partner

Al buscar `$request->ip()` en toda la aplicación aparecieron **30 usos en 10 archivos**,
todos ciegos al mismo problema:

| Archivo | Qué decidía con la IP equivocada |
|---|---|
| `EnsureApiKeyRequest` | El propio allowlist de la API partner |
| `PartnerMetaController` | `your_ip` en `/ping` — el dato que el integrador copia a su allowlist. Estaba **mintiendo** |
| `AppServiceProvider` | Cubo de rate limit de login, registro y firma de contrato cuando no hay usuario/token resuelto |
| `AuthController` | Bitácora de intentos de login sospechosos/fallidos, clave del throttle de login |
| `RegistrationController` | Bitácora de registro sospechoso, clave del throttle de registro |
| `PublicContractController` | `signerIp` grabado junto a la firma remota del contrato |
| `AuditContext` | La IP que queda en **la auditoría de todo lo que mueve plata** |
| `ApiClientController` / `DenyApiClients` | Bitácora de administración de llaves y de intentos bloqueados |
| `InputSanitizer` | Bitácora de entradas sospechosas |

El más grave de los que no son la API partner: el límite de **5 intentos de verificación**
sobre un enlace de firma remota de contrato (`ContractSignatureLink`) protege por token,
pero el techo de 20/min "por IP" que evita que alguien barra tokens al azar desde un mismo
origen estaba, de hecho, limitando por el borde de Cloudflare — miles de visitantes reales
comparten un puñado de IPs de borde, así que ese límite llevaba tiempo siendo casi inútil
como defensa y, en el sentido contrario, con potencial de agotarse por tráfico legítimo
ajeno que compartiera el mismo borde.

### 50.5 La corrección: una macro, no diez parches

`RequestMacrosServiceProvider` (nuevo, mismo patrón que `SearchMacrosServiceProvider`)
registra `Request::macro('realIp', …)`: usa la cabecera `CF-Connecting-IP` —el visitante
real según Cloudflare, un solo valor, no una lista que recorrer— cuando está presente y es
una IP válida; si no, cae a `$request->ip()`.

Los 30 sitios cambian `->ip()` por `->realIp()`. Una macro centralizada y no diez arreglos
locales, por lo mismo que ya vale para el resto del proyecto: la próxima vez que alguien
necesite la IP del visitante, `grep realIp` encuentra el patrón correcto de una vez, en vez
de que cada archivo nuevo reintroduzca el mismo bug de una forma ligeramente distinta.

### 50.6 Lo que la corrección deja abierto, a propósito

`realIp()` confía en `CF-Connecting-IP` sin comprobar que la petición **de verdad** pasó por
Cloudflare. Quien alcance el origen de DigitalOcean directamente puede mandar esa cabecera
él mismo y suplantar cualquier IP, incluida una que esté en un allowlist.

No se cerró en el mismo cambio porque la corrección completa es de **infraestructura**
—firewallear el origen para que sólo acepte los rangos de Cloudflare, o activar
*Authenticated Origin Pulls*— y no de código de aplicación. Queda anotado como `P-38` en
`MEJORAS_RECOMENDADAS.md`. Mientras tanto, `realIp()` es estrictamente mejor que el estado
anterior: hoy el allowlist fallaba contra el 100 % del tráfico real de Cloudflare; con la
corrección, el riesgo pasa de "nadie puede usar la API" a "alguien que descubra y alcance el
origen sin pasar por Cloudflare podría suplantar una IP" — un ataque más estrecho y que exige
conocer una dirección que hoy no está publicada en ningún sitio del proyecto.

### 50.7 Estado

`RequestRealIpTest` fija el contrato de la macro (con/sin cabecera, cabecera inválida,
IPv6). `PartnerApiCloudflareIpTest` reproduce el incidente exacto —cabecera de Cloudflare
simulada, allowlist real, y el propio `/ping`— y comprueba que acepta la IP real, rechaza
cuando la real no está autorizada, y que `your_ip` deja de mentir. Suite completa corrida
tras el cambio.

Pendiente y fuera del alcance de este cambio: confirmar si el dominio
`.ondigitalocean.app` del despliegue es alcanzable hoy sin pasar por Cloudflare, y
cerrarlo si lo es (P-38).

---

## 51. `DB_URL` mandaba sobre todo lo demás, y una migración sin revisar acabó en producción — 2026-08-21

### Qué pasó

Durante la revisión final del PR #1 (vocabulario de diagnóstico del Anexo A) se quiso
validar la migración contra PostgreSQL real. Se creó una base desechable local
(`ispwatch_pr1_test`), se exportaron `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`… y se lanzó
`php artisan migrate --force`.

La migración **no** corrió contra la base desechable. Corrió contra **Supabase, esquema
`public`** — producción. Quedó registrada como `batch = 90`, insertó las 58 filas del
vocabulario y subió cuatro contadores de `ticket_catalog_version` de 1 a 2.

### Causa raíz

`.env` definía `DB_URL` con la cadena completa de conexión a Supabase.

En Laravel, `config/database.php` pasa la clave `url` al conector, y **`DB_URL` tiene
precedencia sobre `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD`**:
la URL se parsea y sobrescribe todas las demás. Exportar variables en la terminal no tenía
ningún efecto observable — la conexión seguía yendo al mismo sitio, en silencio y sin
ningún aviso.

El riesgo estaba **documentado desde antes** en dos sitios, y aun así se materializó:

- `tests/TestCase.php` lo advierte explícitamente: *«un `DB_URL` perdido puede reescribir
  driver y host de una conexión llamada "sqlite" sin que el nombre cambie»*.
- `.env.testing.example` declara `DB_URL=` vacío justo por esta razón.

La salvaguarda de `TestCase` **no** protegió aquí porque sólo actúa en la suite de pruebas;
`php artisan migrate` no pasa por ella.

#### Aclaración confirmada el 2026-08-21 — el factor decisivo fue `DB_SCHEMA`, no `DB_URL`

La redacción inicial de esta entrada cargaba la culpa en `DB_URL`. Es sólo la mitad, y no la
que importa. Conviene separar los dos efectos, porque llevan a remedios distintos:

| Variable | Qué provocó |
|---|---|
| `DB_URL` | Que las variables exportadas en la terminal (`DB_HOST=127.0.0.1`…) no surtieran efecto y la conexión fuera a **Supabase** en vez de a la base desechable local |
| **`DB_SCHEMA` ausente** | Que dentro de Supabase se escribiera en **`public` — producción** — en lugar de `ispwatch_dev` |

Supabase aloja **los dos esquemas en la misma base**. `DB_HOST` apuntando a Supabase no es,
por sí solo, un problema: es la configuración normal de desarrollo. **Lo único que separa
desarrollo de producción es `DB_SCHEMA`**, y `config/database.php` lo resuelve como
`env('DB_SCHEMA', 'public')`. Al estar la clave comentada, el valor por defecto era
`public`.

Dicho de otro modo: aun sin `DB_URL`, el `migrate` habría acabado igualmente en producción.
Y con `DB_SCHEMA=ispwatch_dev` puesto, el peor caso de `DB_URL` habría sido escribir en
**desarrollo** — molesto, no grave.

Hay un matiz que conviene dejar escrito porque es contraintuitivo: **`DB_URL` no puede
anular `DB_SCHEMA`.** `ConfigurationUrlParser` sólo alimenta `driver`, `host`, `port`,
`database`, `username` y `password`; `schema` es una clave independiente que se lee
directamente de `env('DB_SCHEMA')`. Reactivar `DB_URL` no volvería a romper el esquema.

**Remedio aplicado:** `DB_SCHEMA=ispwatch_dev` descomentado en el `.env` local. Verificado a
tres niveles — `.env`, configuración resuelta y sesión viva (`current_schema()` =
`ispwatch_dev`) — y comprobado en la práctica: las migraciones del PR #1 se aplicaron en
`ispwatch_dev` (58 filas) y `public` siguió en 0 filas, con el PR #1 **sin registrar**.
`DB_URL` queda además comentado, que no estorba.

El valor por defecto `public` en `config/database.php` sigue siendo la trampa de fondo:
omitir la clave no deja el entorno «sin configurar», lo deja apuntando a producción. Anotado
en `MEJORAS_RECOMENDADAS.md` como **P-39**.

### Alcance real

| | |
|---|---|
| Migraciones aplicadas | 1 (`2026_08_21_000001_seed_ticket_diagnostic_catalogs`), batch 90 |
| DDL | **ninguno** — la migración sólo hace INSERT/UPDATE |
| Filas insertadas | 58, todas de plataforma (`tenant_id IS NULL`) |
| Filas existentes modificadas o borradas | **ninguna** (las tablas estaban vacías) |
| Tickets afectados | 0 de 19 — los cuatro FK de diagnóstico seguían en NULL |
| Efecto en la app desplegada | ninguno: el código en producción todavía no lee esos catálogos |

Daño funcional: nulo. El problema fue de **proceso** — se saltó la revisión y el gate de
despliegue— y dejó `public` por delante de `ispwatch_dev`, que `migrate:both` mantiene
alineados justamente para evitar eso.

### La consecuencia que no se ve

Que la migración quedara **registrada** era lo más caro. `migrate --force` la habría
saltado en el despliegue real, así que cualquier cambio posterior al PR durante la revisión
—una etiqueta corregida, o D-06 resolviéndose y entrando las subcausas— **nunca habría
llegado a producción**, y sin ningún error visible.

### Reversión

Se revirtió el mismo día, en una transacción única, con comprobación previa de que ningún
ticket referenciaba el vocabulario (`ON DELETE RESTRICT` habría hecho el borrado imposible
en cuanto un solo ticket lo usara):

1. `DELETE` de las 58 filas, restringido a `tenant_id IS NULL` y a los códigos exactos del
   Anexo A — nunca un `DELETE` a ciegas.
2. Los cuatro contadores de `ticket_catalog_version` devueltos a 1.
3. La fila de `public.migrations` eliminada.
4. Aborto y `ROLLBACK` automáticos si las cifras no eran exactamente 58 / 4 / 1.

Estado verificado tras la reversión: 0 filas de vocabulario, versiones en 1, migración no
registrada, `batch` máximo de vuelta en 89, 19 tickets intactos y los dos esquemas otra vez
alineados en 0 filas.

### Qué se cambió para que no se repita

Dos cambios en el `.env` local, por orden de importancia:

1. **`DB_SCHEMA=ispwatch_dev` descomentado.** Es el arreglo de fondo: separa desarrollo de
   producción dentro de la misma base de Supabase. Junto a la línea queda una nota de que
   **comentarla no deja el entorno sin configurar, lo deja apuntando a producción**.
2. **`DB_URL` comentado**, con la explicación de que anula `DB_HOST`/`DB_DATABASE`/…
   —aunque **no** `DB_SCHEMA`— y de por qué está desactivado.

Comprobación recomendada antes de cualquier comando que escriba:

```bash
php artisan tinker --execute="echo config('database.connections.pgsql.schema');"
```

### Deuda que queda abierta

- **La salvaguarda vive sólo en la suite de pruebas.** No hay ninguna barrera equivalente
  para `php artisan migrate`, `db:seed` ni `tinker`. Anotado en `MEJORAS_RECOMENDADAS.md`
  como **P-39**. Con `DB_SCHEMA=ispwatch_dev` puesto el riesgo baja mucho —el peor caso es
  escribir en desarrollo—, pero sigue dependiendo de que nadie borre esa línea.
- **`config/database.php` acepta `public` por defecto.** Es la trampa de fondo: omitir
  `DB_SCHEMA` no deja el entorno sin configurar, lo deja apuntando a producción.

**Resuelto — antes figuraba aquí como deriva preexistente:** `public` tenía 173 migraciones
e `ispwatch_dev` 172; faltaba `2026_08_19_110000_seed_help_center_api_testing_article` en
desarrollo. El `migrate` sobre `ispwatch_dev` del 2026-08-21 la aplicó y cerró la brecha.
Hoy la única diferencia entre esquemas es
`2026_08_21_000001_seed_ticket_diagnostic_catalogs`, presente sólo en `ispwatch_dev` — que
es exactamente lo que corresponde a un PR sin fusionar.

### Lección

Verificar la configuración *resuelta* antes de escribir, no la que uno cree haber puesto.
`config('database.connections.pgsql')` habría enseñado el host real de Supabase en un
segundo, antes de tocar nada. La variable exportada era una intención; la configuración
resuelta era el hecho.

---

## 52. El cliente decidía quién firmaba la nota, y los adjuntos vivían en un disco que se borra solo — 2026-08-23

Dos fallos que el humo del PR #2 sacó a la luz sobre el ticket #25. Ninguno tenía que ver
con el diagnóstico: los dos llevaban ahí desde antes y comparten la misma raíz — **se
confiaba en el cliente para algo que decide el servidor**.

### A · Guardar una nota devolvía 422

`SupportDetail.vue` mandaba el autor en el cuerpo de la petición:

```js
const userData = JSON.parse(localStorage.getItem('userData')) || {}
const currentUserId = userData.id || 1
await api.support.addMessage(ticketId, noteContent.value, true, currentUserId)
```

Y el controlador lo aceptaba: `'user_id' => 'sometimes|nullable|exists:users,id'`.

**Causa raíz.** `useAuthStore().setUser()` escribe la sesión en `localStorage` **sólo si se
marcó «recordarme»**; si no, la escribe en `sessionStorage`. El store lo sabe y lee de los
dos (`auth.js:43`), pero esta pantalla leía `localStorage` a pelo. En cualquier sesión sin
«recordarme» el valor era `undefined`, caía al `|| 1`, y en producción **el usuario 1 no
existe** — verificado también en `ispwatch_dev`, donde el id más bajo es 34. `exists:users,id`
rechazaba, y salía 422 en cada nota.

Lo interesante es por dónde NO estaba el fallo: la ruta era correcta (`/message`, singular),
el método correcto, y `message` e `is_internal` viajaban bien. Sólo fallaba el campo que la
interfaz no tenía por qué estar mandando.

**Por qué no se arregló leyendo el storage correcto.** Habría tapado el síntoma dejando el
agujero: mientras el autor venga del cliente, cualquiera puede firmar una nota en nombre de
otro cambiando el payload. `user_id` ya no se acepta; el autor sale de `$request->user()`.

Se añadió además una guardia contra reenvíos: la misma nota, del mismo autor, en el mismo
ticket y dentro de 10 segundos devuelve la que ya existe en vez de crear una gemela. La
ventana es corta a propósito — repetir la misma frase pasados unos segundos es una nota
nueva legítima.

### B · La vista previa del adjunto salía rota

`sp1.jpg` aparecía en la lista y la descarga parecía disponible, pero la imagen no cargaba.

**Causa raíz, en dos capas encadenadas:**

1. Los adjuntos se guardaban con `storeAs(..., 'public')` y se servían con
   `asset('storage/'.$file_path)`. El `run_command` del despliegue **no ejecuta
   `storage:link`**, así que `public/storage` no existe y esa ruta devuelve 404.
2. Aunque el enlace existiera, el sistema de archivos de App Platform es **efímero y por
   instancia**. `sp1.jpg` se subió antes de desplegar el PR #2 y se fue con el contenedor.
   Ningún enlace simbólico arregla eso.

Por eso la fila seguía en la base —la lista la pinta desde ahí— mientras el archivo ya no
estaba en ningún sitio.

**Tercer problema, que nadie había reportado:** esa URL era **pública y sin sesión**. Las
rutas son adivinables (`support_attachments/{ticket}/…`), así que cualquiera podía leer la
evidencia de otro ISP. Es el mismo patrón que `CustomerDocument` ya había resuelto —bucket
privado, acceso controlado— y que aquí se había quedado sin migrar.

**Solución.** Los adjuntos pasan al disco `s3`, el mismo que ya usan los documentos de
cliente, y se sirven por `SupportTicketAttachmentController`, que comprueba en cada
petición que el ticket es del tenant de quien pide y que el adjunto cuelga de ese ticket.

Dos detalles que no son evidentes:

- **Vista previa y descarga son endpoints distintos.** Una URL firmada de Supabase habría
  bastado para descargar —es lo que hace `CustomerDocument`— pero no permite decidir el
  `Content-Disposition`, y un `<img>` necesita `inline`. Pasar los bytes por la aplicación
  cuesta algo más y deja las cabeceras donde se pueden razonar.
- **Lista blanca de tipos, no `image/*`.** `mime_type` se guarda al subir y no se
  revalida. Devolver en línea lo que diga esa columna permitiría servir `text/html` desde
  nuestro propio dominio: XSS almacenado. Lo que no esté en la lista se descarga.

El endpoint mira `s3` primero y `public` después, para no romper los adjuntos antiguos que
en desarrollo sí siguen existiendo. En producción ya no existen: se responde 404 con
mensaje, y la interfaz lo explica en vez de mostrar un icono roto.

### Hallazgo colateral · 500 en `/v1/partner` con sesión del panel

Apareció al escribir el test de no regresión del contrato de socios.

`AppServiceProvider::apiKeyThrottleKey()` hacía `$request->user()?->currentAccessToken()->getKey()`.
Con una llave de API eso es un `PersonalAccessToken` y funciona. Pero un usuario del panel
con sesión abierta que pegue una URL de `/v1/partner` en el navegador manda su cookie, y
entonces `currentAccessToken()` devuelve un **`TransientToken`**, que no representa ninguna
fila y **no implementa `getKey()`**. Error fatal → 500 donde correspondía un 401.

Severidad baja —no expone datos— pero es un crash en una ruta pensada para rechazar. Ahora
se comprueba que el token sea un modelo antes de pedirle la clave.

### Deuda que queda abierta

- **`SectorialPhoto` sigue con `asset('storage/…')`**, exactamente el mismo patrón que aquí
  se retiró: URL pública y disco efímero. No se tocó por no ampliar el alcance de un PR de
  corrección, pero está roto por las mismas dos razones.
- **Los adjuntos anteriores no se recuperan.** Sus archivos no existen en ningún disco. Las
  filas se conservan porque son parte del histórico del ticket.
- **F1-11 sigue sin cumplirse.** El acceso está resuelto; el hash de integridad y la
  política de retención no (**D-05** en el seguimiento del cliente).
- **El despliegue sigue sin `storage:link`.** Ya no hace falta para adjuntos de tickets,
  pero cualquier otro uso del disco `public` seguirá fallando en silencio.

### Lección

Las dos causas se leen igual: el servidor delegaba en el cliente algo que sólo él puede
saber —quién eres— o confiaba en una infraestructura que no existe —un disco que persiste—.
El 422 y la imagen rota eran síntomas distintos del mismo hábito.

---

## 53. El ticket cambiaba de manos sin dejar rastro — 2026-08-25

Hasta ahora un ticket podía pasar de abierto a cerrado, cambiar de técnico tres veces y
cambiar de causa confirmada, sin que quedara constancia de quién hizo qué ni cuándo. El
requerimiento del cliente es explícito (`Solicitud_Maestra`, sección 18):

> «Cada cambio debe conservar fecha/hora, usuario o aplicación, estado anterior/nuevo, campo
> modificado y valores anteriores/nuevos. La auditoría no debe ser editable desde la
> operación ordinaria.»

Ese párrafo dicta la forma de la tabla: una fila **por cambio de campo**, con `field`,
`old_value` y `new_value`. No un volcado del ticket.

### Por qué una tabla nueva y no `audit_logs`

`audit_logs` existe desde mayo y funciona, pero resuelve otro problema:

- Guarda `old_values`/`new_values` como **JSON del modelo entero**. Preguntar «¿quién cambió
  la causa confirmada y cuándo?» obliga a recorrer JSON en la aplicación, o a operadores JSON
  de PostgreSQL que SQLite no tiene — y la suite corre en los dos motores.
- Vive detrás de `view_audit_log`, un permiso de administración. El historial del ticket lo
  tiene que ver quien atiende el ticket, que sólo tiene `view_support`. Aflojar `audit_logs`
  para esto abriría de paso la bitácora de facturación y de clientes.
- Su clave es `model_type` + `model_id`: no hay clave foránea que garantice que el evento
  apunta a un ticket real.

Se siguió el patrón de `sectorial_history`, que ya había resuelto esto mismo para
infraestructura y que el módulo de tickets ya usaba al vincular un sectorial.

### Observer, no controlador

La decisión menos obvia y la que más importa.

La pantalla de edición reenvía **el formulario entero** en cada guardado. Si el historial se
escribiera desde el controlador a partir del payload recibido, cada «Actualizar» dejaría un
evento por campo —«el estado cambió de abierto a abierto»— y en tres guardados el historial
sería ilegible.

El observer ve `getChanges()`, es decir el cambio **real** contra la base. Guardar sin
cambiar nada no produce ningún evento, y hay un test que lo fija.

Como efecto secundario, cubre puertas que el controlador no: si mañana un comando o un job
mueve un ticket, queda auditado sin acordarse de nada. Es el mismo razonamiento documentado
en `MoneyAuditObserver` y `PartnerEventObserver`, con el mismo límite conocido — un
`where(...)->update([...])` por query builder no dispara Eloquent y habría que registrar el
evento a mano. Hoy ningún camino de tickets hace eso.

### Un detalle que SQLite no habría enseñado

El observer compara el id anterior con el nuevo para decidir si hubo cambio. En PostgreSQL,
PDO devuelve los enteros como **cadena**: un `status_id` que pasa de `"3"` a `3` cuenta como
cambio para Eloquent y no lo es para nadie más. Sin normalizar a entero, cada guardado sobre
PostgreSQL podía dejar eventos fantasma que la suite en SQLite no reproduce. Se comprobó
contra PostgreSQL 18 real, junto con el JSON de `metadata`, las claves foráneas y los
`ON DELETE`.

### Qué se guarda y qué no

- **Códigos, no ids.** `open`, `S02`, `AC07`. Un id no significa nada fuera de esta
  instalación y dejaría el histórico ilegible si el catálogo se resembrara. La excepción es
  el técnico: la identidad de una persona **es** su id.
- **La etiqueta del momento se congela** en `metadata`. Las etiquetas del catálogo son
  editables por diseño desde la R1, así que resolverlas al leer haría que reetiquetar
  reescribiera el pasado. El historial tiene que decir lo que el operador vio ese día.
- **Referencias, no copias.** De una nota se guarda su id, no el texto: la nota es editable y
  el historial no, así que copiarla dejaría dos versiones que divergen. De un adjunto, el
  nombre visible y **nunca la ruta del bucket** —el historial se pinta en pantalla, y
  publicarla anularía el endpoint autenticado que se acaba de montar—. De un cargo, el número
  de factura y no el importe, que cambia cuando se anula o se paga.

### Inalterabilidad

Se aplica en el modelo: `updating` y `deleting` lanzan. Y en el enrutado: no existen rutas de
edición ni de borrado, y hay un test que lo comprueba verbo por verbo.

No se puso un trigger de PostgreSQL a propósito. La suite corre también sobre SQLite, y una
garantía que sólo existe en un motor da falsa cobertura — el mismo razonamiento que llevó a
sincronizar catálogos en el modelo y no con trigger en la R2.

Corregir un evento equivocado se hace añadiendo otro, como en cualquier libro contable.

### Hallazgo colateral: el catch-all del SPA se traga las rutas de API inexistentes

Apareció al escribir el test de que no hay historial en `/v1/partner`. Se esperaba un 404 y
llegó un **200 con el HTML del SPA**: `routes/web.php` tiene un catch-all
`Route::get('/{any}')` que sólo excluye `/health`, así que cualquier `/api/...` no enrutada
cae ahí.

Para un integrador esto significa que pedir una ruta mal escrita devuelve HTML y código 200
en vez de un 404 en JSON. No se tocó —cambiarlo afecta a toda la API y no es el alcance de
este PR— y el test se reescribió para comprobar sobre el enrutador, que es lo que de verdad
se quiere afirmar. Anotado como **P-41**.

### Lo que este PR no hace

- **No completa F1-17.** El requisito es «Roles, permisos **y** auditoría», y la sección 18
  define cinco roles —Recepción/N1, N2, Técnico de campo, Supervisor, Auditor/gerencia— que
  el sistema no tiene: sólo existe `view_support`, que además hoy habilita lectura y
  escritura por igual. Registrado como **D-09** en el seguimiento del cliente.
- **No reconstruye el pasado.** Los tickets anteriores al despliegue arrancan sin historial,
  y la pantalla lo dice. Inventar eventos retroactivos sería falsificar una auditoría.
- **No expone el historial a socios.** Es del panel; abrirlo es la decisión **D-07**.

### Lección

El párrafo del cliente ya traía el esquema dentro: «campo modificado y valores anteriores/
nuevos» es literalmente `field`, `old_value`, `new_value`. Buena parte del diseño consistió en
leer el requisito con cuidado en vez de inventar un modelo de eventos y después intentar
encajarlo.

---

## 54. Un permiso de lectura autorizaba destruir el expediente y su auditoría — 2026-08-27

Al preparar el flujo de estados salió a la luz que `DELETE /api/support/{id}` llevaba desde
siempre detrás de `permission:view_support` — **el mismo permiso que leer**. Los roles
`Tecnico` y `Staff` de todos los ISP lo tienen. La única barrera era un `confirm()` del
navegador.

Eso ya era grave. Lo que lo volvió urgente fue el PR #3: al colgar `support_ticket_history`
del ticket con `ON DELETE CASCADE`, **borrar un ticket pasó a destruir también su auditoría**.
Es decir, el PR que entregó el «historial inalterable» que pide el cliente le puso al lado un
botón que lo evapora. Lo introduje yo y no lo vi al escribirlo.

### El daño completo, que era mayor de lo que parecía

| # | Qué pasaba |
|---|---|
| H-1 | El borrado estaba tras un permiso de lectura |
| H-2 | `CASCADE` se llevaba la auditoría entera |
| H-3 | Borraba adjuntos de `Storage::disk('public')`, un disco donde ya no viven desde el PR #252: **no** borraba el objeto del bucket y **sí** la fila que decía dónde estaba — lo peor de los dos mundos |
| H-4 | `invoices.ticket_id` es `nullOnDelete()`: el cargo quedaba huérfano, plata facturada sin expediente |

### Por qué se retiró el borrado en vez de arreglarlo

La opción obvia era exigir un permiso propio y arreglar el disco. Se descartó tras releer el
requerimiento, que trata el ticket como un **expediente**:

> «revisión sin alterar el expediente» · «los estados y timestamps se conservan sin
> sobrescritura» · «el cierre no debe borrar la causa sospechada, las intervenciones ni los
> estados anteriores» · «ISPwash será el único expediente y consecutivo oficial»

**El documento no pide borrar tickets en ninguna parte.** Y el proyecto ya tiene su propio
idioma coherente: el dinero no se borra, se anula por estado (`Expense::STATUS_VOID`, facturas
`void`). El `DELETE` era la anomalía, no una funcionalidad a la que le faltara un permiso.

### Tres defensas, deliberadamente independientes

| Capa | Qué cubre | Qué NO cubre |
|---|---|---|
| **Ruta** — 403 sin tocar la base | El endpoint y la interfaz | Cualquier cosa que no pase por HTTP |
| **Modelo** — lanza en `deleting` | Todo camino de Eloquent: controlador, comando, job, acción masiva futura | `where(...)->delete()` |
| **Base de datos** — `ON DELETE RESTRICT` | El borrado por SQL directo | Un ticket que aún no tenga historial |

Cada una se prueba por separado a propósito: si mañana alguien reactiva el endpoint, las otras
dos siguen en pie. Es el mismo criterio que la R1 dejó escrito para los catálogos — «que sea la
base de datos, y no la disciplina de quien esté de turno, la que impida perder el histórico».

Se respondió **403 en vez de quitar la ruta** porque un 405 escueto se lee como un fallo del
servidor. El método no consulta la base siquiera: además de no borrar, no revela si el ticket
existe.

### La migración, y por qué SQLite obligó a reconstruir la tabla

PostgreSQL redefine una constraint con `DROP CONSTRAINT` + `ADD CONSTRAINT`. SQLite no sabe
soltar una clave foránea: viven dentro del `CREATE TABLE`, así que hay que reconstruir la tabla
entera —crear, copiar, soltar, renombrar— con las foráneas desactivadas, o el `DROP` falla por
las filas recién copiadas que apuntan a la vieja. Los índices tampoco sobreviven al renombrado
y se recrean a mano.

Se verificaron los dos motores con datos dentro: `migrate → rollback → migrate`, contenido
intacto en cada paso, `RESTRICT` efectivo y las otras dos claves foráneas sin tocar.

### Hallazgo que queda abierto

**H-6:** `support_ticket_message.user_id` y `support_ticket_attachment.user_id` son
`ON DELETE CASCADE` **sobre `users`**, y `CustomerDeletionService` hace `$user->delete()`.
Es decir: **borrar un cliente destruye las notas y los adjuntos de todos sus tickets**,
mientras el ticket sobrevive con `user_id = NULL` — un expediente vaciado por dentro.

No se corrigió aquí: cambiar esas dos claves foráneas afecta al flujo de baja de clientes, que
tiene su propio servicio y sus propias pruebas, y merece un PR con su análisis. Anotado como
**P-42**.

`support_ticket_history.tenant_id` sigue en `CASCADE`. Dar de baja a un ISP se lleva su
auditoría; probablemente sea lo correcto para una baja, pero es una decisión distinta y no se
tomó aquí.

### Lección

El PR #3 introdujo el `CASCADE` y el PR A tuvo que retirarlo tres semanas después. Lo que
faltó al escribirlo no fue conocimiento del esquema, sino preguntarse **quién puede borrar la
fila padre**. Una clave foránea no se elige mirando la tabla que se está creando: se elige
mirando qué puede pasarle a la tabla de la que cuelga.

---

## 55. Dar de baja a un cliente vaciaba el expediente de sus tickets — 2026-08-29

El PR A cerró el borrado del ticket. Auditando sus caminos alternos apareció otro por la
puerta de al lado: **borrar un cliente destruía las notas y los adjuntos de todos sus
tickets**.

`support_ticket_message.user_id` y `support_ticket_attachment.user_id` se declararon en 2025
con `ON DELETE CASCADE` sobre `users`, y `CustomerDeletionService` termina con
`$user->delete()`. El ticket sobrevivía —su `user_id` es `SET NULL` desde 2024— pero quedaba
vaciado por dentro: un expediente sin bitácora ni evidencia, con el historial del PR #3
señalando filas que ya no existen.

### Por qué afectaba al cliente y no sólo al personal

Parecía un caso de borde: las notas las escribe el personal, no el cliente. Pero al crear un
ticket, `store()` atribuye los adjuntos a `$data['user_id']` — **el cliente** —, mientras que
`update()` los atribuye al usuario autenticado. Esa inconsistencia es la que convertía la baja
de un cliente en una pérdida real de evidencia.

No se corrigió la atribución: cambiar a quién «pertenece» un adjunto es una decisión semántica
que nadie ha pedido. Queda documentada.

### El detalle peor: los archivos ya estaban huérfanos

`CustomerDeletionService::collectFilePaths()` recoge documentos de cliente y firmas de
instalación. **Nunca adjuntos de ticket.** Así que el efecto era el peor de los dos mundos:
desaparecía la fila que decía dónde estaba el archivo, y el objeto se quedaba en S3 para
siempre, ya sin nada que apuntara a él.

Es el mismo patrón que el PR A encontró en el `destroy()` del ticket, que borraba de un disco
donde los adjuntos ya no vivían. Dos sitios distintos, el mismo error de fondo: dar por hecho
dónde están los archivos sin comprobarlo.

### La solución, y por qué hacía falta `author_name`

Las dos claves foráneas pasan a `SET NULL` —alineadas con `support_ticket.user_id` y con
`support_ticket_history.actor_user_id`, que ya lo hacían así— y las columnas a nullable: una
constraint `SET NULL` sobre una columna `NOT NULL` es imposible de satisfacer y el motor la
rechaza.

Pero con `SET NULL` a secas la nota sobrevive y pierde a su autor: la bitácora quedaría llena
de «—». De ahí `author_name`, el nombre visible congelado al escribir.

Congelar es lo correcto para un expediente: refleja quién firmaba **entonces**, no cómo se
llama hoy. Es el mismo criterio que el PR #3 aplica a las etiquetas de catálogo.

**Sólo el nombre.** Ni correo, ni teléfono, ni documento. El expediente necesita saber quién
escribió, no reconstruir la ficha de alguien que pidió su baja; guardar de más sería crear una
copia que sobrevive al borrado solicitado. El hook va en el modelo y no en el controlador para
cubrir todos los caminos de escritura.

### Lo que enseñó el entorno de prueba

Al montar la base PostgreSQL desechable la creé con `references users(id) on delete cascade`
en línea. PostgreSQL nombra esas constraints `{tabla}_{columna}_fkey`; la migración soltaba
`{tabla}_{columna}_foreign` con `IF EXISTS`, no encontraba nada, y **añadía una segunda clave
foránea sobre la misma columna**. La de CASCADE ganó y el borrado se llevó la fila igual, sin
que nada fallara a la vista.

En producción los nombres sí son los de Laravel —comprobado en sólo lectura— así que la
migración habría funcionado. Pero el fallo era demasiado silencioso para dejarlo al azar: ahora
consulta `pg_constraint` y suelta **todas** las foráneas que salgan de `user_id`, sin suponer
cómo se llaman. El test se volvió a montar replicando los nombres reales.

### Inventario completo, porque conviene saber qué más cascadea

Once claves foráneas hacia `users` están en `CASCADE`. Sólo dos eran del expediente del ticket.
De las demás, la que preocupa es **`invoices.customer_id`**: dar de baja a un cliente **borra su
histórico de facturación**, incluidos los cargos de ticket. No se tocó —es contabilidad, no
expediente— y queda como **P-43**.

### Lección

Dos PRs seguidos han encontrado el mismo tipo de fallo: una clave foránea elegida mirando la
tabla que se creaba, sin preguntarse quién puede borrar la fila padre. En 2025 nadie pensó que
borrar un usuario debiera conservar sus notas, porque entonces el ticket no era un expediente.
Cuando el modelo de negocio cambia, las reglas de integridad no se actualizan solas.

---

## 56. Un permiso de edición autorizaba destruir el histórico contable de un abonado — 2026-08-31

La auditoría de P-43 dejó dos hechos incómodos sobre `DELETE /api/customers/{customer}`:

1. Exigía **`edit_internet_service`**. Ese permiso lo tienen 20 roles —`Administrador`,
   `Staff`, `Contabilidad` y `Tecnico` de los cinco tenants—. El rol `Tecnico` tiene siete
   permisos en total, y uno de ellos bastaba para borrar un cliente con sus 3 000 facturas.
2. **No dejaba ninguna traza.** `destroy()` no escribía en `audit_logs`; sólo un `Log::info`
   dentro del servicio, después de borrar. Un abonado podía desaparecer sin que constara quién
   lo hizo ni por qué.

Este cambio no arregla P-43 —facturas y pagos siguen borrándose en cascada— pero convierte una
operación anónima y ampliamente disponible en una privilegiada y auditada.

### Lo que sí estaba bien, y conviene decirlo

A diferencia del `DELETE` de tickets (§54), aquí la interfaz **no engañaba**: exige escribir
«ELIMINAR» y enumera lo que se destruye. Es una función deliberada y divulgada, mal calibrada
en permisos y sin rastro, no una trampa oculta. El diagnóstico correcto cambia el remedio: allí
tocaba retirar la función; aquí, restringirla y registrarla.

### El permiso

`delete_customers`, concedido **sólo a los roles con `code = 'admin'`**. Quince roles pierden
la capacidad.

La tentación era concederlo a todo el que tuviera `edit_internet_service`: cero regresión,
nadie se queja. Pero eso habría dejado exactamente el agujero que el cambio venía a cerrar. La
retirada de la capacidad **es** el objetivo.

Se selecciona por `code` y no por nombre ni id porque los roles son por tenant: el id varía
entre ISP y el nombre es editable. Es el criterio que `CheckStaffProfile` ya dejó escrito —
«never hard-code role_id».

### La auditoría, y por qué va antes y fuera de la transacción

**Antes**, porque después del borrado no hay de dónde sacar el nombre del cliente ni cuántas
facturas tenía. Auditar al final sería auditar lo que se recuerde.

**Fuera de la transacción del borrado**, porque si compartieran transacción un fallo al borrar
revertiría también la constancia de que se intentó. Un intento fallido de destruir el histórico
de un abonado es justo lo que hay que poder revisar.

Y si la auditoría no se puede escribir, **se aborta**. Sin registro no hay borrado.

Guarda **conteos, no contenido**: cuántas facturas, pagos y créditos se van a destruir, y
cuántos tickets, notas y adjuntos sobreviven. Del cliente, sólo nombre y cédula. Ni
contraseñas, ni tokens, ni documentos, ni el texto de las notas — copiarlos convertiría
`audit_logs` en el sitio donde sobreviven precisamente los datos que alguien pidió eliminar.

### Un test que afirma un defecto

`las_facturas_siguen_borrandose_en_cascada_p43_sigue_abierta` comprueba que la factura
**desaparece**. No es un descuido: fija que P-43 sigue abierta, para que nadie lea esa suite
como si el dinero sobreviviera. El día que se corrija, ese test fallará y obligará a
actualizarlo — que es exactamente lo que se quiere.

### Enlaces de firma

`contract_signature_links` no tiene clave foránea y el servicio no la tocaba: al borrar un
cliente quedaban enlaces apuntando a una fila inexistente. No era un agujero —
`PublicContractController::customerOf()` ya respondía 404 con el cliente ausente, y así estaba
comentado desde antes— pero sí un residuo.

Ahora se desvinculan y **además se revocan**, misma estrategia que `prospects.converted_user_id`.
No se borran: un enlace es un token efímero, pero su existencia es rastro de que se pidió una
firma, y este cambio trata de conservar rastro.

### Dos trampas del entorno de pruebas

- `CheckPermission` deja pasar **siempre** a `role_id == 1`. Con `RefreshDatabase` el primer rol
  creado se lleva ese id, así que los tests de permiso pasaban por el bypass y no probaban
  nada. Hay que quemar un rol de entrada.
- Siete tests existentes se rompieron al exigir motivo y confirmación. Es la señal correcta:
  el contrato del endpoint cambió a propósito, y se actualizaron.

### Lo que queda

**P-43 sigue abierta.** Facturas, pagos, créditos y arrastres se siguen borrando. Faltan las
decisiones D-14 a D-18: cuántos años conservar, si el borrado físico debe existir teniendo ya
`retirado`, si se anonimiza o se borra, qué campos son PII, y qué pasa con los contratos
firmados.

Lo que hay hoy es contención: cinco roles en vez de veinte, y constancia escrita de cuánto se
destruyó cada vez.

### Lección

Los permisos envejecen peor que el código. `edit_internet_service` era razonable cuando
gobernaba editar el plan de un abonado; se le fueron colgando operaciones hasta cubrir la
destrucción de su histórico contable. Nadie decidió eso: se acumuló. Conviene revisar
periódicamente **qué autoriza** cada permiso, no sólo quién lo tiene.

---

## 57. Un celular colombiano no cabía en el «Número» de una sucursal — 2026-09-09

**Síntoma reportado.** En el tenant de Chaguaní, guardar una sucursal fallaba. En pantalla
sólo salía «No se pudo guardar», sin más detalle.

**Causa raíz.** `inventory_branch.numero` se creó como `integer` en la migración original
(`2024_01_01_000020`). En PostgreSQL eso es un `int4`, con tope **2.147.483.647**.

Un celular colombiano son diez dígitos que empiezan por 3, así que `3001234567` vale
**3.001.234.567**: por encima del tope. No es que *algunos* números fallaran — **fallan todos
los celulares del país**. La columna nunca pudo guardar uno.

El campo se llama «Número» en la interfaz, con el marcador «Número de sucursal…», y en la
vista móvil se pinta como una insignia `#numero`. Nada de eso dice si es un consecutivo o un
teléfono, así que la gente escribe el teléfono de la sucursal. Era cuestión de tiempo.

**Por qué la validación no lo atrapó.** `InventoryBranchController` validaba
`'numero' => 'nullable|integer'`. En PHP de 64 bits ese valor **es** un entero válido, así que
la regla lo dejaba pasar y el fallo aparecía después, en el `INSERT`, como
`SQLSTATE[22003]: value out of range for type integer`. Laravel lo convertía en 500 y el
frontend lo mostraba como un genérico «No se pudo guardar». El mensaje que veía el usuario no
mencionaba ni el campo ni el motivo.

**Arreglo.** `numero` pasa a `varchar(30)` (migración `2026_09_09_000001`), la validación a
`nullable|string|max:30`, y el campo del formulario de `type="number"` a `type="text"` con
`inputmode="tel"`.

**Por qué texto y no `bigint`.** Un teléfono no es una cantidad. Como texto conserva el
indicativo (`+57`), los separadores, los ceros a la izquierda de un fijo y la extensión —
todo lo que un `bigint` habría seguido perdiendo aunque ya no desbordara. Se verificó antes
de decidirlo: `numero` sólo se lee en `BranchList.vue` para mostrarlo; **nada lo ordena, lo
suma ni lo compara**, así que el cambio de tipo no arrastra a nadie.

**Trampa de la migración.** PostgreSQL no castea `integer` → `varchar` por su cuenta; hay que
darle el `USING`. Y como la suite corre en sqlite, la sentencia va guardada por driver: en
sqlite se usa el constructor de esquema, que recrea la tabla. La vuelta atrás es
necesariamente con pérdida — lo que no quepa en un `int4` se anula en vez de reventar la
migración.

**Lo que estas pruebas NO cubren, y conviene saberlo.** `InventoryBranchNumeroTest` pasa en
sqlite, pero **sqlite es de tipado dinámico y acepta cualquier cosa en una columna `integer`**.
Es decir: en sqlite estas pruebas no habrían detectado el bug original y no detectarían una
regresión del tipo de columna. Lo que sí atrapan en cualquier motor es la regla de validación
(un `+57 601 123 4567` con la regla vieja daba 422). **La verificación real del tipo la hace
el job «PHPUnit (PostgreSQL, motor real)» de CI**, que corre la migración contra un Postgres
de verdad.

**Alcance.** Se revisaron las migraciones buscando el mismo patrón —una columna de teléfono
declarada como entero— y `inventory_branch.numero` era **la única**. No hay deuda equivalente
en otras tablas.

## 58. Dar de baja a un cliente destruía su histórico de facturación — 2026-09-09

**P-43 / KAN-94.** Detectado el 2026-08-29 inventariando las once claves foráneas en
cascada hacia `users` durante el correctivo de H-6; contenido el 2026-08-31 con permiso
propio, motivo obligatorio y auditoría previa; resuelto de fondo aquí.

### Qué pasaba

`invoices.customer_id`, `payments.customer_id` y compañeras estaban en `ON DELETE CASCADE`,
y `CustomerDeletionService` termina con `$user->delete()`. Dar de baja a un cliente borraba
sus facturas y sus pagos — y con ellos, por cascada de segundo nivel, `invoice_items` y
`payment_allocations`: el detalle de qué se cobró y qué pago saldó qué factura. También los
cargos nacidos de un ticket, que desde H-6 dejaban el ticket vivo y el cargo muerto.

### La decisión que faltaba, y que no era técnica

**El histórico se conserva, con nombre y documento.** En Colombia los papeles de comercio se
guardan diez años (Código de Comercio, arts. 28 y 60). Guardar nombre y cédula no crea una
copia nueva de datos personales: son los dos campos que la factura emitida ya lleva impresos,
y sin ellos el histórico conservado sería un montón de cifras que no se pueden atribuir.

### Cinco tablas, no las tres del documento

`docs/MEJORAS_RECOMENDADAS.md` nombraba tres. Al inventariarlas aparecieron
`customer_credits` (saldo a favor: dinero que el cliente entregó) y
`customer_additional_services` (lo que justifica los cargos), con la misma cascada y la misma
naturaleza contable. Arreglar tres y dejar dos habría dado por cerrada una deuda que seguiría
perdiendo dinero por otro lado.

### Congelar al emitir, no al borrar

El trait `FreezesCustomerSnapshot` engancha `creating` en `Invoice` y `Payment`. Se eligió el
hook y no tocar las siete rutas de creación una a una porque una sola olvidada deja una
factura que dentro de tres años no se puede atribuir a nadie — y no habría forma de notarlo.

El snapshot va sólo en esas dos tablas: las demás cuelgan de una factura o un pago, y repetir
el dato personal en cinco sitios no daría ni un informe nuevo.

La aplicación **desvincula explícitamente** además de tener la constraint en `SET NULL`: el
snapshot hay que congelarlo mientras el titular existe, y eso no lo puede hacer una clave
foránea. La constraint queda como red de seguridad para el `DELETE` a mano en una consola.
Mismo reparto que el PR A dejó escrito para los catálogos.

### Bugs que este cambio volvió alcanzables — y que la revisión encontró

Ninguno era hipotético: todos revientan en cuanto existe una fila sin titular, cosa que hasta
ahora era imposible.

| Dónde | Qué pasaba |
|---|---|
| `PaymentReminderController::sendReminder()` | Leía el perfil **antes** de comprobar el nulo: 500 en vez del 404 que ese mismo bloque pretendía |
| `BillingService::auditOrphanPayments()` | El grupo `NULL` entraba como clave `""` y ese `""` acababa en un `whereIn` contra un bigint — 22P02 en PostgreSQL, y el verificador de dinero entero se caía |
| `BillingService::suppressRegeneration()` | Escribía la lápida en `billing_action_logs.customer_id`, que es NOT NULL: 23502 y el borrado de la factura se revertía entero |
| `CustomerCredit::earn()` / `reverseForPayment()` | `(int) null` = cliente 0, que no existe: violación de clave foránea |
| `BillingService::unbilledAdditionalServices()` | `(int) null` otra vez: un servicio adicional sin dueño seguía generando cargos al «cliente 0». Se desactiva al soltar el vínculo |
| API partner | Emitía `customer_id: 0` en vez de `null`, contra su propia convención (`PartnerSupportController`). El partner intentaba resolver un cliente que nunca existió |

### Dos cosas que se hicieron mal por el camino

**El frontend se dio por ausente sin buscarlo bien.** Se buscó en `resources/js/views` y
`src/views` —ninguno existe— y se concluyó que el frontend vivía en otro repositorio. Está en
`resources/js/pages`. Consecuencia: la primera versión pasó la revisión con el snapshot
invisible en pantalla, porque `customerDisplayName()` recibía `null` y devolvía «Desconocido»
justo en la pantalla de contabilidad que mira un operador.

**Se intentó que el PDF prefiriera el snapshot** —para que un documento reimpreso dijera
siempre lo que decía— y rompió cuatro pruebas de plantillas. Fue la decisión equivocada por
dos razones: `PlaceholderResolver` lee en vivo el tenant, la dirección y el plan, así que
congelar sólo el nombre daría un documento incoherente, no uno histórico; y el snapshot es un
solo campo mientras las plantillas usan `{{cliente.nombre}}` y `{{cliente.apellido}}` por
separado. El snapshot queda como respaldo. Lo congelado de verdad es la columna.

### Deuda aceptada a conciencia

El filtro por cliente de los listados busca sobre el cliente vivo, así que **no encuentra** las
facturas de un cliente dado de baja. Se llega a ellas por período, número o rango de fechas.
Darles filtro propio exigiría buscar sobre el snapshot, y no hay caso de uso que hoy lo pida.

La cédula congelada se oculta de la serialización (`$hidden`) porque el listado de pagos
selecciona a propósito sólo `user_id,name,last_name` del perfil: dejarla visible habría metido
por la puerta de atrás justo el dato que esa selección evitaba.

### Y una lección de proceso, que es la más cara

Esto llegó a `main` **sin PR y sin revisión**. La rama se creó con
`git checkout -b … origin/main`, lo que la dejó rastreando `origin/main`; el `push` posterior
fue directo a la rama de producción y la rama nunca llegó a existir en el remoto. Es la
segunda vez que pasa por la misma causa (la primera, en julio, con
`fix/sidebar-soporte-technician`).

Se revirtió con un commit de revert —no con un force-push: los PR #259 y #260 ya se habían
mergeado encima— y volvió partido en dos PR, porque el commit además arrastraba un arreglo de
inventario que no tenía nada que ver. La revisión posterior encontró seis fallos de
correctitud que habrían llegado a producción sin que nadie los mirara.

**La costumbre que lo evita:** empujar siempre con `git push -u origin HEAD`, nunca `git push`
a secas, y confirmar con `git ls-remote --heads origin <rama>` que la rama existe en el remoto.

### Al desplegar

`migrate:both` **primero**. El código escribe `invoices.customer_name`, columna que no existe
hasta que la migración corra: desplegar antes deja el primer `INSERT` de factura fallando, es
decir, deja de facturarse. El backfill actualiza por titular y no por fila justamente porque
lo que tarde esa migración es tiempo sin facturar.
---

## 59. El equipo no se podía editar, y «eliminado correctamente» no eliminaba nada — 2026-09-10

**Síntoma reportado.** Un cliente mandó una foto de la pantalla: *«Error al guardar: Request
failed with status code 422»* al trabajar con equipos del inventario. Reportó tres cosas a la
vez —dar de alta, borrar y editar—, que es justo lo que despista: parecen tres fallos.

**Causa raíz.** Una sola, y en una línea que se ve bien:

```php
Route::get('/inventory/{inventory}', [InventoryDeviceController::class, 'show']);
//                        ^^^^^^^^^
public function show(InventoryDevice $inventoryDevice)   // ← no es el mismo nombre
```

El route-model binding de Laravel empareja **por nombre**: busca un parámetro de ruta que se
llame `inventoryDevice` (o `inventory_device` en snake_case) y encuentra uno llamado
`inventory`. Al no haber pareja no ata el modelo — pero el argumento sigue teniendo type-hint,
así que la resolución de dependencias hace `app()->make(InventoryDevice::class)` y le entrega
al controlador **un modelo recién construido, vacío**.

De ahí salen los tres síntomas, que en realidad son el mismo:

| Endpoint | Lo que hacía |
|---|---|
| `GET /api/inventory/{id}` | **200** con un objeto en blanco → el formulario de edición abría vacío |
| `PUT /api/inventory/{id}` | El `unique` recibía un id a ignorar **vacío** (`…,serial,` + `null`), así que el equipo chocaba **consigo mismo**: 422 «el serial ya está en uso» sobre su propio serial |
| `DELETE /api/inventory/{id}` | `delete()` sobre un modelo con `exists = false` **retorna sin hacer nada**: respuesta 200 «Equipo eliminado correctamente ✅» y la fila intacta |

Y explica el tercer reporte, el del alta: el cliente intentaba borrar un equipo mal cargado
—la app le decía que sí— y al volver a darlo de alta con el mismo serial se topaba con el
equipo viejo, que nunca se había ido. 422 otra vez.

**Por qué no lo cazó nadie.** Tres capas fallaron a la vez:

1. **No hay error.** Ninguna de las tres respuestas es un 500. Un modelo vacío es un objeto
   perfectamente válido; sólo está vacío.
2. **La ruta se ve bien desde fuera.** El nombre del comodín no aparece en la URL, así que ni
   `route:list` ni el frontend delatan nada.
3. **Los tests no llegaban ahí.** Sólo existían pruebas de `index` y `store` (más las de
   autorización), y ninguno de los dos usa binding. El módulo tenía 21 tests en verde.

**Arreglo.** Se igualan los dos nombres. Cabían las dos direcciones —renombrar el comodín o
renombrar el argumento— y se eligió la segunda: `show/update/destroy` reciben ahora
`InventoryDevice $inventory`, con lo que el comodín sigue llamándose `{inventory}` como el
recurso, igual que hace `apiResource`, y la ruta de la baja (`/inventory/{inventory}/retire`)
no queda con un nombre distinto al de sus hermanas.

Se hizo además un escaneo estático de **todas** las rutas explícitas de `routes/api.php`,
comparando cada comodín contra la firma de su controlador: estas tres eran las únicas
descuadradas en toda la API. Las demás vienen de `apiResource`, que nombra el parámetro por el
recurso y por eso nunca se descuadra.

**Dos cosas más que salieron al abrir el archivo.**

*El `unique` no era por tenant.* `unique:inventory_device,serial` mira la tabla entera, así que
el serial registrado por OTRA empresa bloqueaba el alta con un «ya está en uso» imposible de
explicar: ese equipo no aparecía por ningún lado en su inventario. La carga masiva
(`InventoryImport`) ya deduplicaba **dentro del tenant**; el formulario era el que estaba mal.
Ahora ambos usan el mismo criterio.

*Borrar un equipo instalado.* Al arreglar el binding, el `DELETE` empezó a borrar de verdad —
por primera vez. `installation_equipment.device_id` es `SET NULL`, así que el borrado no habría
fallado: habría dejado la instalación del cliente sin equipo y sin forma de saber qué router
quedó puesto en esa casa. Se rechaza con 422 y se remite a la baja
(`POST /api/inventory/{id}/retire`), que sí queda escrita en el kardex. Se comprueba por
`status = installed` **y** por la existencia de la línea de instalación, por si los dos se
desincronizan.

**El mensaje que veía el cliente.** `'Error al guardar: ' + error.message` mostraba el texto de
axios —«Request failed with status code 422»— y tiraba a la basura el detalle que Laravel manda
en `errors`. El código HTTP en crudo no le dice nada a nadie. Ahora se muestra el mensaje del
campo que choca, en español y desde el servidor. El helper quedó en
`resources/js/utils/apiError.js`, compartido por las tres pantallas de inventario (había una
copia local en `InventoryTransfers.vue`).

**Deuda que queda.** El formulario compara seriales de forma **sensible a mayúsculas**
(`unique` usa `=`, y en PostgreSQL `=` distingue) mientras la carga masiva compara en
minúsculas. `SN-001` y `sn-001` conviven si se cargan uno por uno, y el import rechazaría el
segundo. Anotado en `MEJORAS_RECOMENDADAS.md`.

**Prueba de regresión.** `tests/Feature/Inventory/InventoryDeviceCrudTest.php`, 9 casos. Se
verificó que fallan con el bug puesto: **7 de los 9 se caen** al revertir el nombre del
parámetro. Comprueban efecto, no código de estado: `assertJsonPath('id', …)` en el `show` y
`assertDatabaseMissing` tras el `delete` — un `assertOk()` a secas pasaba con el bug.

---

## 60. El arreglo estaba escrito, probado y mergeado — y no llegaba a producción — 2026-09-10

**Síntoma reportado.** El cliente de Chaguaní seguía sin poder editar ni borrar equipos horas
después de dar por cerrado el § 59. Mandó una captura de `/inventory/8/edit` con **todo el
formulario en blanco**: la firma exacta del binding roto que el § 59 daba por arreglado.

**Primera conclusión, equivocada en su alcance.** Que el código estaba bien y «faltaba
desplegar». Cierto, pero incompleto: no era que nadie hubiera lanzado el despliegue. Es que el
despliegue **se lanzaba solo y fallaba solo**, y nadie lo miraba.

**Cómo se comprobó que producción estaba atrasada**, sin acceso a la consola de DigitalOcean ni
a la base (la contraseña del `.env` local estaba caducada tras la rotación):

1. `curl https://ispwatch-crm.app/build/manifest.json` → nombre del chunk de `Inventory`.
2. Descargar ese chunk y buscar el marcador del PR #263: la tarjeta móvil pasó de dos botones
   (`grid-cols-2 gap-2 pt-3`) a tres. Producción servía **dos**.
3. Descartar la caché de Cloudflare: `cf-cache-status: DYNAMIC` / `BYPASS`. Venía del origen.
4. Acotar el atraso: el mismo bundle **sí** traía el PR #257 (`inputmode="tel"` en sucursales),
   de la víspera. Producción estaba clavada en el PR #258.

El bundle compilado es una fuente de verdad honesta sobre qué código está vivo. No hace falta
acceso a la infraestructura para leerlo.

**Causa raíz.** El log del despliegue fallido lo dijo: *«Deploy Error: Health Checks — your
container did not respond to health checks»*, sobre el commit `102d2f1`. El build terminó bien
(1 m 48 s). Lo que falló fue el arranque.

El `run_command` del servicio web era:

```
php artisan migrate --force
heroku-php-apache2 public/
```

Apache no arranca hasta que `migrate` termina. Y ese despliegue arrastraba la migración
`2026_09_09_000002` de P-43, que no es una migración de esquema y ya: rellena `customer_name` y
`customer_document` en `invoices` y `payments` recorriendo las filas en lotes de 500 y mandando
**un UPDATE por titular**, y después cambia cinco claves foráneas a `SET NULL`. Contra el pooler
de Supabase, que está en `us-east-1` mientras la app corre en `atl`, cada ida y vuelta cuesta
~258 ms (lo dice el propio `/health`). Son minutos.

El log de ejecución lo deja sin margen de interpretación — son dos líneas y noventa segundos:

```
Sep 10 18:10:13   INFO  Running migrations.
Sep 10 18:11:45   ERROR failed health checks after 13 attempts with error
                  Readiness probe failed: dial tcp 10.244.36.124:8080: connect: connection refused
```

**Entre las dos no hay nada.** Laravel imprime una línea por migración; aquí no llegó a imprimir
ni la primera. Noventa y dos segundos después de empezar a migrar seguía dentro de
`2026_09_09_000002`, el puerto 8080 nunca se abrió —`connection refused`, no *timeout*: no había
nadie escuchando— y App Platform, tras trece sondeos, dio el contenedor por muerto y revirtió al
anterior.

Cada intento repetía el trabajo y lo perdía: la migración va en una transacción —PostgreSQL
soporta DDL transaccional y Laravel la envuelve— así que al morir el contenedor se deshacía
entera. Sin daño en los datos, y sin avanzar un milímetro.

**Lo peor no es el fallo: es el mensaje.** «El contenedor no respondió a los health checks» no
menciona la base de datos, ni las migraciones, ni el relleno de datos. Manda a mirar el puerto,
el `ingress`, el `run_command`, la memoria. El problema real —una migración lenta— no aparece
por ninguna parte. Eso convirtió un fallo de veinte minutos en horas de cliente parado.

**Arreglo.** Es P-DEPLOY-1, que llevaba pendiente desde el post-mortem de agosto y que la propia
plantilla tenía anotado en un comentario, encima de la línea que lo causó:

```yaml
# `migrate --force` aquí convierte cualquier problema de base de datos en un
# despliegue fallido... Corresponde un job PRE_DEPLOY. Ver P-DEPLOY-1.
```

Se saca `migrate --force` del arranque del web y se mueve a un job `kind: PRE_DEPLOY`, que corre
antes de que arranquen los contenedores nuevos, con su propio resultado y sin health check de por
medio. Si migrar falla, el despliegue se detiene y los contenedores viejos siguen sirviendo —que
es lo que se quiere— y el error que se lee es el de la migración, no un enigma sobre puertos.

De paso desactiva las otras dos consecuencias que ya se habían pagado: el rollback dejaba de
revertir las variables de entorno corregidas (fue lo que alargó la caída del § 48 a quince
horas), y con `instance_count > 1` dejarían de migrar dos contenedores en paralelo sobre la
misma base.

**Y el segundo arreglo, porque el primero no bastaba.** Con el job `PRE_DEPLOY` escrito pero
**sin aplicar** en DigitalOcean, el despliegue volvió a fallar exactamente igual a las 20:38.
La plantilla no manda: manda la especificación viva. Así que había que atacar también la otra
mitad — que la migración quepa en la ventana — y eso sí se arregla sólo con mergear.

El relleno recorría las filas en lotes de 500 mandando **un UPDATE por titular** desde PHP. Lo
que lo hace lento no es el número de filas: es el número de idas y vueltas, a ~258 ms cada una.
En PostgreSQL pasa a ser **un solo `UPDATE ... FROM` por tabla** — dos idas y vueltas en total.
SQLite conserva el bucle, porque no tiene esa sintaxis y es el motor de la suite rápida.

Eso deja el criterio del nombre escrito **dos veces**, que es justo lo que se desincroniza en
silencio. Por eso el cambio viene con `CustomerSnapshotBackfillTest`: ocho casos que vacían el
snapshot de una fila ya creada —el estado exacto en que la migración encuentra lo histórico— y
vuelven a llamar a `up()`. Cubren el orden de preferencia (usuario → perfil → correo), que una
fila ya rellenada no se pisa, que sin nada que congelar la fila se deja intacta, y los recortes
a 160/40. Corren en los dos motores: en el job rápido ejercitan el bucle y en el de «PostgreSQL,
motor real» ejercitan el SQL. Si las dos ramas divergen, falla una.

**Deuda que queda.** La plantilla está arreglada; **la especificación viva no**. Hasta que
alguien aplique `.do/deploy.template.yaml` en DigitalOcean, la próxima migración con relleno de
datos vuelve a tumbar el despliegue exactamente igual. Es el mismo «falta aplicar» de P-SECRET-1,
y esta vez ya se sabe cuánto cuesta dejarlo pendiente.

**Cómo se cerró, y los dos pasos manuales que hicieron falta.** Con el relleno ya en una sola
sentencia, el despliegue completó — pero no solo:

1. **Hubo que forzar el rebuild** desde el panel (*Actions → Force Rebuild and Deploy*). Tras
   varios despliegues fallidos seguidos, App Platform no relanzó por su cuenta; reutiliza capas
   cacheadas y se quedó con la última imagen buena. Si el diagnóstico dice que el código nuevo
   ya debería estar arriba y el bundle en vivo dice que no, el rebuild forzado es el paso que
   falta.
2. **Hubo que limpiar la caché del navegador.** Y esto no es cosa del incidente: los chunks
   llevan hash de contenido, pero el HTML que los referencia no. Un navegador con el documento
   cacheado sigue pidiendo los nombres de chunk VIEJOS y ve la aplicación anterior aunque el
   servidor ya sirva la nueva. Le pasa a cualquier usuario después de cualquier despliegue, y
   nadie le va a decir que pulse Ctrl+F5. Queda anotado como deuda: o cabeceras de no-caché en
   el documento, o un aviso de «hay una versión nueva, recarga» comparando `/api/version`
   contra la compilada. *(Resuelto el 2026-09-21 con las dos cosas: `no-store` en el documento y
   aviso de versión nueva; ver P-46 en `MEJORAS_RECOMENDADAS.md`.)*

Verificación final: `Inventory-DtQ5vjIE.js` en producción con el marcador del arreglo,
`/health` con `migrations.pending = 0` —la prueba de que la migración de P-43 terminó— y el
planificador latiendo.

**Lección.** `DEPLOYMENT_FAILED` ya estaba en el bloque `alerts` de la plantilla. Si la alerta
hubiera llegado a alguien, el diagnóstico habría empezado a las 18:11 y no tres horas después,
buscando en el código un bug que ya estaba arreglado.

---

## 61. `view_support` autorizaba nueve cosas distintas, y siete rutas no pedían nada — 2026-09-11

El módulo de tickets tenía un solo permiso para toda su operación. Quien tenía `view_support`
podía listar, crear, editar, asignar técnico, cambiar prioridad y categoría, diagnosticar,
adjuntar evidencia y leer el historial inalterable. Nueve capacidades detrás de un permiso cuyo
nombre dice «ver».

Y al hacer el mapa apareció algo peor: **siete rutas de ticket no tenían ningún `permission:`**.
Notas, edición y borrado de notas, transiciones de estado, cargos y estadísticas iban sólo con
`staff_profile`, que no comprueba una capacidad sino el **código de rol** (`admin` o `staff`).
El endpoint de catálogos no tenía ni eso: cualquier usuario autenticado del panel leía el
vocabulario completo.

### Lo que acotó el alcance

`view_support` **no es un permiso de tickets**. Gobierna también instalaciones, sectoriales e
inventario — unas 25 rutas. Retirarlo habría roto tres módulos ajenos.

Así que no se sustituye: se conserva, y lo que cambia es que las rutas de ticket dejan de
apoyarse en él.

### Autorización por campo

`PUT /support/{id}` hace seis cosas: edita contenido, asigna técnico, cambia prioridad, cambia
categoría, registra diagnóstico y sube adjuntos. No hay un permiso que le corresponda.

La ruta se queda con `ticket_view` —hay que poder ver un ticket para tocarlo— y el controlador
comprueba campo por campo.

El detalle que decide si esto funciona o estorba: **sólo se exige el permiso si el valor
cambia**. La pantalla de edición reenvía el formulario entero en cada guardado, así que exigir
`ticket_set_priority` porque `priority` viene en la petición —con el mismo valor que ya
tiene— dejaría la pantalla inservible para cualquiera que no tuviera los seis permisos. Es el
mismo razonamiento que llevó al PR #3 a registrar el cambio real y no el payload.

### El backfill: nadie gana ni pierde nada

El reparto no se inventa, se deduce de las dos puertas que gobernaban antes:

- Rol con `view_support` → las 11 capacidades que ese permiso abría.
- Rol con `code` ∈ {`admin`, `staff`} → además las 4 que abría `staff_profile`.
- Rol con `*` → no se toca.
- Ni lo uno ni lo otro → nada.

El segundo paso mira el **código de rol** y no `view_support`, porque son puertas
independientes: un rol `staff` sin `view_support` sí podía anotar.

Resultado medido, idéntico en SQLite y PostgreSQL: `Administrador` y `Staff` reciben 15,
`Tecnico` con `view_support` recibe 11 —nunca pudo anotar ni transicionar—, y los demás cero.

**A nadie se le conceden** `ticket_close_override`, `ticket_reopen`, `ticket_archive`,
`ticket_restore` ni `ticket_manage_catalogs`. Esas acciones no existen todavía en el sistema, y
darlas sería conceder capacidades nuevas — justo lo contrario de una transición compatible.
Los permisos se declaran igualmente para que el cliente pueda repartir roles sobre una matriz
completa.

### Cerrar no es transicionar

`ticket_close` se separó de `ticket_transition` aunque hoy cerrar sea poner `status = closed`.
El requerimiento las distingue —«cierre especial» es potestad del Supervisor— y separarlas
ahora evita tener que volver a tocar la autorización cuando lleguen las reglas de cierre del
PR #4. Se concede a los mismos roles que ya podían cerrar, así que no quita nada.

### Sin respaldo silencioso en la interfaz

Si un rol conserva `view_support` pero le faltan los granulares —backfill no ejecutado, rol
creado a mano después— la interfaz **oculta la acción** y deja constancia en consola. No cae de
vuelta a `view_support`.

Elevar el privilegio en silencio dejaría el panel ofreciendo botones que la API rechaza con
403, que es peor que no ofrecerlos.

### Lo que queda fuera

**Los cargos** siguen con `staff_profile` a secas. Son facturación, no operación del ticket, no
aparecen en la matriz de permisos del requerimiento, y atarlos a `view_billing` se los quitaría
a roles que hoy sí pueden generarlos. Hay un test que fija que son la **única** excepción: si
mañana alguien agrega una ruta de ticket sin permiso, falla.

**Los roles definitivos no se configuran aquí.** La matriz de la sección 18 —Recepción/N1, N2,
Técnico de campo, Supervisor, Auditor— es **D-09** y sigue pendiente del cliente. Por eso
**F1-17 sigue parcial**: tener la herramienta no es tener la configuración.

### Lección

Un permiso llamado `view_support` acabó autorizando nueve capacidades de escritura. Nadie lo
decidió: se fue acumulando, como pasó con `edit_internet_service` y el borrado de clientes
(§56). El nombre de un permiso envejece peor que su implementación, y conviene revisar
periódicamente **qué autoriza** cada uno, no sólo quién lo tiene.

---

## 62. Que la entrada de inventario genere el gasto, sin que nadie lo pida — 2026-09-11

**Pedido:** que ingresar un equipo descuente del balance de finanzas, *sólo si el ISP lo activa*.
Hasta ahora inventario y finanzas no se tocaban: una compra de equipos entraba al balance
únicamente si alguien la escribía a mano como gasto.

### Por qué nace apagada

Muchos ISP ya registran la factura del proveedor como gasto manual. Con esto encendido, esa compra
se contaría **dos veces** y el balance mostraría menos utilidad de la real. Nadie reclama por tener
menos utilidad de la que cree — así que un error en ese sentido puede vivir meses sin que lo
detecten. Por eso `tenant.inventory_entry_creates_expense` nace en `false`, el texto de
Configuración lo dice con todas las letras, y hay una prueba que blinda el default.

### El enganche: un solo punto, no tres

Los dos caminos de entrada del ledger —`recordInitialEntry()` para un equipo serializado y
`transferQuantity()` sin origen para material— terminan los dos en el mismo `record()` privado.
Enganchar ahí cubre ambos, y cubrirá al siguiente que aparezca.

**Pero hay un tercero que no pasa por el ledger.** `InventoryImport` escribe los movimientos con
`DB::table()->insert()` directo. Si el gasto sólo se enganchara en el ledger, importar 200 equipos
no habría generado **ni un gasto**, y el balance no cuadraría sin que nadie se enterara. El ticket
lo señalaba como la trampa y tenía razón: la carga masiva lleva su propia llamada.

### Por qué el servicio es por lotes y no por movimiento

La primera versión recorría los movimientos llamando al recorder uno por uno. Eso es exactamente
lo que ya tumbó el gateway una vez con 200 filas (§ imports masivos): una importación no puede
hacer consultas por fila. `InventoryExpenseRecorder::forMovements()` hace **tres consultas fijas**
—gastos existentes, precios del catálogo, inserción masiva— sin importar si entran 2 equipos o 500.
El método de un solo movimiento delega en el de lotes, no al revés.

Del mismo orden: con el interruptor **apagado** —el caso de todos hoy— `record()` pasaba igual por
el recorder en cada movimiento. Se memoizan los ajustes del tenant por instancia y el servicio se
inyecta por constructor en el ledger, para no pagar una consulta de más por movimiento a cambio de
nada.

### Las dos decisiones que el ticket dejó abiertas

**Un modelo sin precio de catálogo no genera gasto, y se avisa.** Las otras dos opciones eran
peores: un gasto en 0 se lee como «salió gratis», no como «falta el dato», y ensucia el listado;
omitirlo en silencio descuadra el balance sin que nadie lo note. El aviso se agrupa por modelo — en
una carga de 200 equipos iguales, 200 líneas idénticas no informan más que una, sólo esconden las
demás. Y viaja en `warnings`, aparte de `errors`: el equipo **sí** entró, así que marcar la
importación como fallida sería mentir.

**El interruptor exige `view_expenses`; ingresar equipos no.** La ruta de configuración ya pedía
`manage_tenant`, pero encender esto hace que el inventario mueva el balance. La frontera quedó en
la decisión, no en el trabajo diario: el almacenista sigue ingresando equipos con `view_inventory`
y el gasto sale como consecuencia trazable. Exigirle permiso financiero para trabajar habría hecho
que la función se sintiera como que «no deja trabajar».

### Trazabilidad e idempotencia

`expenses.inventory_movement_id` es nullable y **único**. Nullable porque casi todos los gastos se
escriben a mano; único porque es lo que hace que reintentar una entrada no cobre dos veces. Sin esa
columna tampoco habría forma de distinguir un gasto automático de uno manual, ni de anularlo.

Al borrar un equipo, el gasto de su entrada **se anula**, no se borra: precedente firme del
proyecto — destruir un registro de dinero deja el balance cuadrando por arte de magia y sin rastro
de qué pasó (§ borrar factura pagada).

### Pruebas

16 nuevas: `InventoryEntryExpenseTest` (11) cubre las dos ramas del interruptor, el multiplicador
por cantidad, que un traspaso **no** sea una compra, la idempotencia, la anulación, el modelo sin
precio, la paridad de la carga masiva y que el importe quede congelado frente a un cambio de
catálogo. `InventoryExpenseSettingTest` (5) cubre el permiso — incluida la regresión que había que
evitar: que exigir `view_expenses` **no** se derrame sobre el resto de la configuración y deje a un
admin sin poder cambiarle el nombre a su empresa.

**Post-despliegue:** la migración corre sola en el job `migrate` (PRE_DEPLOY). Recordar
`migrate:both` si se aplica en local, para que `ispwatch_dev` no se quede atrás.

---

## 63. Un permiso de lectura vaciaba el inventario — 2026-09-11

**KAN-99.** Los cuatro `destroy` del grupo de inventario —equipos, stock, proveedores y
sucursales— estaban protegidos con `view_inventory`. Un permiso cuyo nombre dice «ver»
autorizaba destruir.

Es la tercera vez que aparece el mismo patrón: tickets (§54), clientes (§56) y ahora inventario.
Y la segunda vez en dos días que un permiso de este producto resulta autorizar mucho más de lo
que su nombre anuncia (§61).

### Por qué importaba ahora y no antes

El defecto era **preexistente e inalcanzable**. Hasta §59 el `DELETE` de equipos ni siquiera
borraba —el binding roto le entregaba un modelo vacío— y ninguna pantalla lo llamaba. Era un
endpoint muerto detrás de un permiso flojo: nadie podía llegar.

Ese mismo arreglo añadió el botón *Eliminar* en la tarjeta de equipo. Con el binding funcionando
y el botón puesto, lo que era teórico pasó a estar **a un clic de cualquiera que pudiera ver el
inventario** — el rol `Staff` incluido, que trae `view_inventory` de fábrica.

No cambió el código vulnerable. Cambió quién podía alcanzarlo.

### El corte

`DELETE_INVENTORY`, con el mismo tratamiento que `delete_customers` (§56): permiso propio,
aplicado **sólo** a los cuatro `destroy`, y concedido **sólo** a los roles con `code = 'admin'`.

`view_inventory` se queda intacto y sigue autorizando ver, crear, editar, entregar, mover y dar
de baja. Son operación diaria del personal de campo y romperlas habría convertido un arreglo de
seguridad en una avería.

Las rutas de `apiResource` se parten en dos grupos: `->only(['store', 'update'])` bajo
`view_inventory` y `->only(['destroy'])` bajo `delete_inventory`. Los nombres de ruta que genera
Laravel no chocan porque son distintos (`inventory-stock.update` vs `inventory-stock.destroy`).

### No se concede por arrastre

Sería más cómodo dárselo a todo rol que hoy tenga `view_inventory`: cero regresiones, nadie se
queja. Pero eso dejaría exactamente el agujero que la tarjeta viene a cerrar. **Retirar la
capacidad es el objetivo, no un efecto colateral** — el mismo razonamiento de §56.

### La migración de relleno, otra vez

Un permiso nuevo **no llega solo** a los roles ya sembrados: el frontend lee `role.permissions`
de la base, no `getPermissionsByRole()`, y no hay bypass de superadministrador. Sin el relleno
los administradores verían el inventario sin poder borrar nada y sin explicación.

Ya pasó con `manage_document_templates`, que dejó a los administradores en 34 permisos de 35 sin
ver la pestaña de Plantillas. Es la trampa nº 6 de `MEJORAS_RECOMENDADAS.md` y ésta es la
tercera migración que existe sólo para esquivarla.

### Por qué las pruebas crean las filas de verdad

Las cuatro rutas usan vinculación implícita de modelo. En el grupo `api`, `SubstituteBindings`
corre **antes** del middleware de permiso: con un id inexistente la respuesta es 404 y el
permiso no se llega a comprobar nunca. Un test que pasara con 404 sería un falso positivo que
no detectaría la regresión.

Por eso cada caso crea el equipo, el stock, el proveedor y la sucursal reales. Y por eso hay una
prueba que, además del 403, verifica que **la fila sigue ahí**: un middleware mal colocado puede
rechazar la respuesta con el registro ya destruido.

### Lo que queda abierto

`view_inventory` sigue autorizando **crear y editar**, que es la misma clase de defecto: un
permiso de lectura que concede escritura. Se deja anotado en **P-45** y no se arregla aquí
porque borrar es lo irreversible, y mezclar las dos cosas habría hecho el cambio mucho más
ancho de lo que la tarjeta pedía.

### Lección

La misma de §61, desde el otro lado: revisar qué autoriza un permiso no basta si no se revisa
**qué lo alcanza**. Este agujero llevaba meses abierto sin riesgo real y se volvió explotable
por un arreglo de usabilidad que no tocó la autorización. Al añadir una pantalla conviene
preguntar qué endpoints deja de proteger la oscuridad.

---

## 64. El técnico veía la instalación pero no cuánto costaba — 2026-09-11

Reporte desde el terreno: los técnicos de Chaguaní abren la orden de instalación y el bloque
**Información de Cartera** —valor, adicionales, descuento, abono, saldo— sencillamente no está.
Y en la pantalla de Roles no hay ninguna casilla que se llame como lo que falta.

### La casilla existía, pero no se llamaba así

El bloque estaba gobernado por `edit_discount`, que en el catálogo aparecía como **«Editar
Descuento»**. Nadie que administre roles va a deducir que la casilla del descuento es la que
muestra el valor de la instalación. El rol Técnico no la trae, así que no veía el apartado, y
no había nada que marcar para que lo viera.

Es el mismo envejecimiento del § 61 y del § 56: un permiso que acaba autorizando cosas que su
nombre no anuncia. Aquí con un agravante — `edit_discount` **no gobierna ninguna otra cosa** en
todo el sistema. Su nombre describe una función que hoy no cumple sola.

### Leer no es escribir

El arreglo no es regalarle `edit_discount` al rol Técnico. Guardar la cartera **emite o
recalcula la factura de instalación** y da por recibido un abono. Un técnico de campo necesita
saber cuánto cobrar; cambiar el precio, aplicar un descuento o dar un pago por recibido es otra
potestad.

Así que se parte en dos:

| | Permiso | Qué abre |
|---|---|---|
| **Lectura** | `view_installation_cost` *(nuevo)* | Los campos de cartera viajan en el JSON; el bloque se pinta en modo consulta |
| **Escritura** | `edit_discount` *(sin cambios)* | `PUT /installations/{id}/billing`, que factura |

La respuesta declara las dos puertas por separado (`can_view_billing`, `can_edit_billing`). En
modo consulta el frontend **no dibuja el formulario**: muestra el resumen y los datos como
texto plano, sin botón de guardar y sin el enlace a la factura —que vive en un módulo con sus
propios permisos—. Deshabilitar inputs habría sido peor: un formulario gris que parece editable
y no lo es.

### A quién se lo da la migración

Sólo a los roles `code = 'admin'` y a los que ya tenían `edit_discount`. A ninguno de ellos le
concede nada nuevo: ya leían la cartera por esa vía. Lo único que cambia es que la casilla
queda marcada y el catálogo del administrador deja de mentir — sin eso, el admin vería una
casilla nueva sin marcar y creería que le falta algo.

**Al rol Técnico no se lo da.** Qué ve un técnico de campo es una decisión de cada ISP: uno
querrá que sepa cuánto cobrar, otro preferirá que no. El objeto del cambio es que la casilla
exista, no tomar la decisión por el cliente. El administrador de Chaguaní la marca en su rol
Técnico y sus técnicos vuelven a entrar.

### Lección

Cuando el único permiso que deja **ver** algo es un permiso de **escritura**, el sistema obliga
a elegir entre no mostrar nada o conceder de más. Casi siempre se concede de más, porque la
presión operativa empuja hacia ahí. El síntoma que lo delata es éste: alguien pregunta «¿cuál
es la casilla?» y no hay ninguna que se llame como lo que falta.

---

## 65. El cliente aprobó el archivado «para Propietarios», y ese rol no existe — 2026-09-11

CNO respondió por chat a las decisiones que llevaban dos semanas abiertas. La respuesta resolvió
menos de lo que parecía y desbloqueó más de lo que decía.

### Lo que quedó decidido

**El archivado existe** (D-10): reversible, auditado, para Administradores y Propietarios. Era
la única decisión bloqueante del PR C, y la que motivó el diseño entero: el PR A había retirado
el borrado físico de tickets y dejado un hueco deliberado —no había forma de sacar de la vista
un ticket abierto por error— a la espera de esta respuesta.

**Las subcausas se quedan como texto** (D-06). El PR #1 sembró las 7 familias del Anexo A y dejó
las 48 subcausas como prosa en `description`, porque el Anexo no les asignaba código y los
códigos son inmutables al sembrarse. El cliente ratificó exactamente eso. Es la primera decisión
del proyecto que se confirma como se había tomado: conviene anotarlo, porque el criterio —**no
fabricar contrato cuando la fuente no lo da**— acaba de demostrar que era el correcto.

**No se purga evidencia.** Sin definir la retención, pero con la instrucción explícita de no
borrar nada automáticamente. Para el PR C eso se traduce en una línea de código que no se
escribe: archivar no toca el bucket.

### Lo que se delegó, que no es lo mismo que resolverse

Roles, permisos, cierre, reapertura e incidentes «según la Solicitud Maestra, buscando
simplicidad y permitiendo cambios posteriores».

Es una respuesta razonable de un cliente que no quiere diseñar software, pero conviene no
traducirla como «D-09, D-11, D-12 y D-13 resueltas». Lo que cambió es **quién decide**, no que
la decisión esté tomada. Siguen en la tabla de decisiones con el estado cambiado, porque
borrarlas dejaría el rastro en falso: dentro de seis meses, la pregunta «¿por qué el cierre
funciona así?» debe poder responderse con algo más que «alguien lo programó así».

### El rol que no estaba

La aprobación dice **«Administradores y Propietarios»**. Antes de conceder nada, se verificó
contra la base cuál es el `code` real de propietario.

No hay ninguno. Los roles de ISPWatch son `admin`, `staff`, `technician`, `accounting` y
`client`, y así están en los cinco tenants sin una sola excepción. La única figura por encima
del administrador es el **superadministrador global** (`role_id == 1`), que no es un rol de
tenant sino un bypass del middleware de permisos.

Las salidas posibles eran tres, y dos eran malas:

1. **Crear un rol `owner`** porque el cliente lo nombró. Sería fabricar un concepto sin respaldo
   en el requerimiento ni en el esquema, con permisos que nadie especificó, y arrastrarlo a
   cinco tenants. El mismo error que se evitó con los códigos de subcausa.
2. **Conceder a `admin` y callar.** Funciona, y deja escrito en ninguna parte que el cliente
   pidió dos roles y se le dieron uno y medio.
3. **Implementarlo como `admin` + superadministrador global, y decirlo.** Es lo que se hizo,
   registrado como supuesto **S-1** en el diseño y como fila propia en el seguimiento.

Si para CNO «Propietario» designa a otra figura —el dueño del ISP frente a un administrador
contratado— eso es un rol nuevo, con su matriz, y entra por el PR E. No se cuela en el PR C
porque la palabra apareciera en un chat.

### Lección

Un cliente que aprueba en prosa nombra los roles que tiene en la cabeza, no los que existen en
la base de datos. **Verificar el `code` antes de conceder el permiso** cuesta una consulta y
evita construir sobre un rol imaginario — que es exactamente el tipo de error que no falla en
los tests, porque el rol inventado se comporta perfectamente: sólo que no es el de nadie.

---

## 66. Archivar no es eliminar, y la diferencia tenía que estar en el código — 2026-09-13

El PR A retiró el borrado físico de tickets y dejó un hueco a conciencia: no había forma de
sacar de la vista un ticket abierto por error. CNO aprobó el 11/09 sustituirlo por archivado
reversible y auditado. Esto lo implementa.

### `deleted_at` frente a un estado nuevo

El proyecto anula el dinero por estado —`void`, `cancelled`, `anulado`— y esa era la primera
opción. Se descartó porque el estado del ticket ya significa otra cosa: dónde está en el flujo
de atención. Añadir «archivado» al catálogo de estados habría obligado a excluirlo a mano en
cada listado, cada estadística y cada consulta del integrador.

Con `SoftDeletes`, la exclusión la aplica el *global scope* en todas partes a la vez, y lo que
queda por auditar es la lista corta de lecturas que **sí** deben ver el archivado. Esa lista son
cuatro: detalle, historial, cargos y adjuntos. Las cuatro se tocaron, y hay un test por cada
una.

El riesgo del soft delete es el contrario —oculta filas en silencio, que es justo el fallo de
la §51— y por eso la exclusión en `/v1/partner` se escribió **además** a mano, con
`whereNull('support_ticket.deleted_at')` redundante y un test que lo fija. El contrato del
integrador está congelado; que dependa de un trait es una garantía más débil de la que merece.

### El vocabulario también es implementación

El requerimiento trata el ticket como un expediente que se revisa «sin alterar». Si la interfaz
dice «Eliminar», el operador cree que eliminó, y se comporta en consecuencia — no vuelve a
buscarlo, no lo menciona, no lo restaura.

Así que la palabra no aparece en ninguna parte: ni en los botones, ni en los mensajes, ni en el
JSON. `deleted_at` va en `$hidden` y el modelo expone `archived_at` e `is_archived`. Es una
columna que no se puede renombrar y un contrato que sí: se renombró el contrato.

### La guardia del modelo cambió de sitio, no desapareció

El PR A bloqueaba `deleting` a secas. Con `SoftDeletes`, `delete()` pasa a ser un `UPDATE` de
`deleted_at` —el archivado— y tiene que pasar; lo que sigue prohibido es `forceDelete()`.

La comprobación se hizo con `isForceDeleting()` **dentro de `deleting`**, y no en el evento
`forceDeleting`, porque Laravel dispara los dos al forzar: el trait marca la bandera y delega en
`delete()`. Un guardia sólo en `forceDeleting` funcionaría igual hoy; comprobar la bandera en el
punto por el que pasan los dos caminos no deja ninguna puerta sin cubrir.

Se añadió el test complementario —archivar por Eloquent **sí** funciona— porque sin él un
guardia demasiado celoso rompería el archivado sin que nada fallara.

### Cuatro barreras, ninguna sólo en el navegador

Motivo de 10 a 500 caracteres; el número del ticket **tecleado**; trabajo vivo bloqueado salvo
duplicado o error de registro y con confirmación adicional; y cargos sin anular bloqueados.

Las cuatro se validan en el servidor. La de teclear el número nació como requisito de interfaz,
y se subió al backend porque una barrera que sólo vive en el navegador no es una barrera: basta
un `curl`. El modal la implementa igual, pero ahora es la puerta, no la cerradura.

La de los cargos es la que más cuesta explicar y la más importante: si el cargo se sigue
cobrando y su expediente desapareció de la operación, la trazabilidad contable se rompe por un
sitio que nadie mira hasta que alguien reclama.

### Dos trampas de PHP y de Laravel

**`Rule::requiredIf(false)` no desactiva las reglas que van a su lado.** Se colapsa a cadena
vacía, y `['acknowledge_active' => [Rule::requiredIf($esActivo), 'accepted']]` seguía exigiendo
la casilla en un ticket cerrado, porque `accepted` se evalúa igual. Se sustituyó por construir
el conjunto de reglas: si el ticket está activo, **se añaden** las dos claves. Más largo y sin
esquinas.

**La unión de arrays conserva la clave de la izquierda.** El helper de los tests hacía
`['status' => 'open', …] + $extra`, así que `ticketCerrado()` devolvía tickets abiertos y veinte
pruebas fallaban por el mismo sitio. No es un fallo de producción, pero habría escondido uno:
un helper que ignora en silencio lo que se le pide es peor que uno que revienta.

### «Propietario», otra vez

La aprobación nombra dos roles y en ISPWatch existe uno (§65). Se concede a `code = 'admin'` en
los cinco tenants, el superadministrador pasa por su propio bypass, y queda escrito como
supuesto S-1 hasta que el cliente lo confirme o lo corrija.

### Lección

Un soft delete es una decisión de vocabulario tanto como de esquema. La columna se llama
`deleted_at` porque así la llama Eloquent, pero lo que el sistema hace es archivar — y en cuanto
esa palabra se filtra a un botón, a un mensaje o a una clave del JSON, deja de ser un detalle de
implementación y se convierte en lo que el operador cree que pasó.

---

## 67. Un aviso detrás del modal, y una factura que se podía borrar — 2026-09-19

Dos hallazgos del humo del PR C en producción. Parecen inconexos y comparten forma: en los dos,
la salvaguarda existía y no llegaba a donde tenía que llegar.

### El aviso que nadie podía leer

Al intentar archivar un ticket con un cargo sin anular, el backend responde 422 con un mensaje
que **nombra la factura a anular**: exactamente el dato que el operador necesita. Salía. Pero
detrás del modal.

El contenedor de notificaciones estaba en `z-[100]` y el modal de archivado en `z-[9999]`.

La tentación era subir el número del toast. Se descartó porque el problema no era el número:
era que **no había escala**. Los modales se declaraban con `z-50` en unos sitios —el
`ConfirmModal` compartido— y `z-[9999]` en otros, `Login.vue` tenía su propio aviso en
`z-[100]`, y cada número se eligió mirando sólo el archivo que se estaba editando. Subir el
toast lo habría tapado hasta el siguiente modal con un número más alto, que es lo que ya había
pasado una vez.

Y había un segundo problema debajo: **37 pantallas montaban cada una su propio
`<NotificationToast>`**, y cada instancia traía su propio contenedor `fixed` con su propia
lista. Treinta y siete contenedores potenciales compitiendo por la misma esquina, ninguno con
forma de saber qué hay pintado encima.

Lo que se hizo:

- Una **escala con nombre** en `app.css` —`z-app-dropdown` 1000, `z-app-modal` 2000,
  `z-app-toast` 3000— y todos los `z-[…]` sueltos migrados a ella. Hay un test que recorre los
  `.vue` y falla si alguien vuelve a escribir un número a mano, porque el número de al lado no
  se ve desde donde se escribe.
- La cola de avisos sale de los componentes y pasa a un **módulo** (`useNotifications.js`).
- **Un solo contenedor**, `NotificationHost`, montado en `App.vue` fuera del `router-view` —si
  viviera dentro, cambiar de página desmontaría el aviso que acaba de aparecer.
- `NotificationToast` se queda como **adaptador**: no pinta nada y expone la misma API. Las 37
  pantallas siguen funcionando sin tocarlas. Son llamadas con `?.`, así que si el adaptador
  dejara de exponer un método no reventarían: simplemente dejarían de avisar. Hay un test.

De paso, los errores duran 8 segundos en vez de 5 y el mensaje ya no se puede truncar. Cinco
segundos no alcanzan para leer un mensaje que menciona un número de factura y decidir qué
hacer con él.

### La factura que se podía borrar

El operador notó que la pantalla financiera ofrece **Eliminar** sobre una factura emitida. La
auditoría encontró tres cosas, y la tercera no la esperaba nadie:

1. **`DELETE /billing/invoices/{id}` destruía cualquier factura**, incluida la que es el cargo
   de un ticket. Se llevaba el número consecutivo, los ítems y el vínculo. Detrás de
   `delete_invoice`, que tienen Administración y Contabilidad en los cinco tenants.

2. **Anular ya se podía, pero por la puerta de atrás.** `PUT /billing/invoices/{id}` aceptaba
   `status: cancelled` detrás de **`view_billing`** — un permiso de **lectura**. Sin motivo, sin
   confirmación y sin una línea en `audit_logs`. El propio aviso del modal de borrado lo
   recomendaba: «edítala y ponla en Cancelada».

3. **La misma validación aceptaba `pending`, que no existe.** El CHECK de `invoices.status`
   admite draft, issued, paid, partial, void, overdue y cancelled. La pantalla de edición
   ofrecía «Pendiente de pago» en el desplegable: en PostgreSQL eso es un 23514, y en SQLite
   pasa — así que ningún test lo veía.

Lo que se hizo: **borrar y anular dejan de compartir puerta.** `delete_invoice` sólo alcanza un
borrador sin número y sin ticket. Anular es `POST .../void` con permiso propio (`invoice_void`),
motivo obligatorio de 10 a 500 caracteres y evento en `audit_logs` con actor, estado
anterior/nuevo, ticket y `correlation_id`.

### El detalle que decidió el diseño: qué pasa con el pago

Anular una factura pagada mueve dinero, y había dos precedentes en el código que hacen cosas
distintas:

- `deleteInvoice()` suelta la asignación y devuelve el importe como saldo a favor,
  **conservando el pago**.
- `markInvoiceUnpaid()` **borra el pago** si sólo financiaba esa factura.

Se copió el primero. El recaudo es un hecho ocurrido —entró plata en la caja ese día— y
destruirlo para corregir un error de facturación es cambiar el histórico de tesorería por un
motivo que no tiene nada que ver con él.

### Lo que NO hizo falta

Anular una mensual **no deja lápida `suppressed`**. Borrarla sí la necesitaba, porque la fila
desaparecía y el periodo quedaba libre para que la corrida mensual lo volviera a llenar.
`monthlyInvoiceExists()` no filtra por estado: la factura anulada sigue ocupando su periodo.
Es una propiedad que salió gratis de no borrar, y conviene tenerla escrita porque el día que
alguien añada un `whereNotIn('status', …)` a esa consulta, la regeneración volverá.

### Lección

Las dos mitades de este PR son el mismo error con dos caras. Una salvaguarda que vive en el
sitio equivocado —un aviso debajo del modal, una comprobación en el botón y no en el endpoint—
no es media salvaguarda: es ninguna, y además da la sensación de que hay una.

---

## 68. Un ticket podía pasar de recién recibido a cerrado de un clic — 2026-09-19

CNO confirmó los estados y transiciones el 11/09 y delegó la definición operativa del cierre.
Esto implementa la §7, la §15 y la parte de la §18 que habla de quién cierra.

### Lo que había

Cuatro estados —`open`, `in_progress`, `resolved`, `closed`— y **ninguna máquina**.
`updateStatus()` comprobaba que el valor estuviera en el catálogo y nada más; el formulario de
edición movía el estado con el mismo `PUT` que cambia el asunto. Es decir: de recién radicado a
cerrado, sin causa confirmada, sin acción y sin resultado, que son las tres primeras reglas
obligatorias del §15.

Dos tests lo dejaban escrito desde la Fase 1, marcados **DEFECTO FIJADO**, con la nota de que
«la Fase 2 debe modelar la reapertura como transición explícita» y que cuando lo hiciera «este
test debe cambiar de forma consciente y no simplemente arreglarse». Es lo que se hizo: los dos
afirman ahora lo contrario, con el porqué al lado.

### Los estados salen del documento, no de la cabeza de nadie

Nueve del diagrama de la §7 y nueve del bloque «Estados auxiliares requeridos» que va debajo.
Dieciocho exactos.

El documento **no asigna código técnico a ninguno**, igual que no se lo asignó a las 48
subcausas del Anexo A. Ahí se decidió no inventarlos (**D-06**, que CNO acabó ratificando). Aquí
no cabía la misma salida: un estado sin código no se puede guardar. Así que se derivan del
nombre en snake_case sin tildes, y la migración los lleva uno a uno con el literal del documento
al lado para que se puedan cotejar. Queda como supuesto **S-7**.

### La decisión que evitó romper el contrato

`radicado` sustituye a `open` como estado inicial: es donde el documento abre el ciclo. Pero
`/v1/partner` lleva desde la R2 con el contrato congelado y una nota que dice, literalmente, que
«el integrador compara contra `open`» y que devolverle otra cosa «no le daría ningún error,
simplemente dejaría de coincidir y sus tickets desaparecerían en silencio».

Renombrar no era opción. Tampoco dejar el flujo a medias. La salida fue una columna:
`ticket_status.legacy_code`, que declara a cuál de los cuatro viejos equivale cada estado nuevo.
El integrador recibe `COALESCE(legacy_code, code)` y sigue viendo `open`; el panel dice «En
clasificación». Y el filtro `?status=open` sigue trayendo lo que traía.

La misma columna salvó las **estadísticas**, que contaban por código exacto. Sin la
equivalencia, el tablero habría marcado cero tickets abiertos el día del despliegue — y ningún
test lo habría visto, porque todos creaban tickets en los estados viejos.

### Por qué las transiciones no están en una tabla

Los catálogos de la R1 viven en base de datos porque son vocabulario: el ISP los reetiqueta y en
tres de ellos añade los suyos. Una transición no es vocabulario, es una regla de negocio. Y
sobre todo: **no hay pantalla para administrarla**, y D-13 —quién administra los catálogos—
sigue delegada sin resolver. Una tabla que nadie puede editar es peor que una constante, porque
aparenta ser configurable.

Está en `TicketWorkflow`, y se expone por `GET /support/{id}/transitions` para que la interfaz
pinte lo que el servidor permite. Sin ese endpoint, el panel habría necesitado su propia copia
de la matriz, y una segunda copia se desincroniza el día que alguien toca la primera.

### Las cuatro operaciones, y por qué son cuatro

La §18 reparte: el Técnico de campo hace «pruebas finales y **propuesta de cierre**»; el
Supervisor tiene «**excepciones**, **cierre especial**». Eso son tres cosas distintas más la
reapertura, y compartir endpoint las volvía indistinguibles en la auditoría.

La **propuesta no cierra**: deja el ticket en «En observación», el estado que el diagrama coloca
justo antes de CERRADO, esperando al supervisor. El documento no nombra un estado de
«propuesto», así que usar ése es una interpretación —supuesto **S-5**— y se prefirió a inventar
vocabulario que el cliente no pidió.

El **cierre especial** rechaza ejecutarse si no falta ningún requisito. Parece una molestia y no
lo es: un «cierre excepcional» sobre un expediente completo es un cierre ordinario hecho con el
permiso más alto, y deja en la bitácora un evento que miente sobre lo que pasó.

La **reapertura no borra `closed_at`**. El §19.5 pide que «los estados y timestamps se conserven
sin sobrescritura», y la fecha de aquel cierre sigue siendo un hecho. Lo que antes era un
defecto anotado —«resolved_at sobrevive a la reapertura y sesga el promedio»— resulta ser el
comportamiento exigido; lo que faltaba no era limpiar la fecha, era que reabrir fuera una
operación y no un efecto colateral de escribir un estado.

### Lo que no se pudo cumplir, y se dice

El §15 tiene **diez** reglas de cierre. Se exigen **tres**. Una cuarta se cumple por
construcción. Las otras seis piden campos que el ticket no captura: pruebas finales,
infraestructura afectada con valor «no aplica», validación del cliente separada de la
restauración técnica.

Se podría haber declarado F1-10 cumplido —las excepciones sí quedan auditadas, que es la mitad
literal del criterio— y nadie lo habría revisado. Queda **parcial**, con la tabla de las seis
reglas y el motivo de cada una, porque decir que se exigen diez cuando se exigen tres es la
clase de afirmación que alguien descubre en una auditoría dentro de un año.

### Lección

Cambiar el estado inicial de un flujo parece una fila de catálogo y es un cambio de contrato: lo
ven el integrador, el tablero de métricas y veintinueve tests. La columna de equivalencia costó
diez minutos y evitó las tres roturas a la vez — pero sólo porque la R2 había dejado escrito,
dos meses antes, **por qué** ese contrato estaba congelado. El comentario que explica el porqué
es lo que permite cambiar el cómo sin romperlo.

---

## 65. Cuatro cosas que fallaban en silencio — 2026-09-21

Cuatro tarjetas de la cola, en una sola rama. No se parecen en el tema, pero sí en la forma:
las cuatro fallaban **sin decir nada**, y en las cuatro el síntoma aparecía lejos de la causa.

### KAN-95 · Un `migrate` desde un portátil podía escribir en producción

`config/database.php` traía `'schema' => env('DB_SCHEMA', 'public')`. Supabase aloja
`ispwatch_dev` y `public` en la MISMA base: lo único que separa desarrollo de producción es esa
clave. Con la línea comentada en el `.env`, el destino por defecto **era producción**. El
2026-08-21 dejó de ser hipotético.

Al empezar se comprobó el `.env` de esta máquina: `APP_ENV=local`, host de Supabase,
`DB_SCHEMA=public`. La trampa estaba armada, no descrita.

Dos salvaguardas, porque son dos fallos distintos —el olvido y el descuido—:

1. **El valor por defecto desaparece.** Fuera de producción, sin `DB_SCHEMA` la aplicación no
   arranca. Dentro de producción se asume `public` con un aviso en el log: allí es el valor
   correcto, y convertir una variable ausente en una caída total del producto sería un remedio
   peor que la enfermedad. Es una desviación consciente de lo que pedía la tarjeta.
2. **`ProductionDatabaseGuard`** frena cualquier comando de consola cuya conexión **ya
   resuelta** apunte al esquema `public` de Supabase mientras `APP_ENV` no sea `production`.
   Con terminal pide teclear el nombre del esquema; sin terminal, se detiene. Escotilla:
   `ISPWATCH_ALLOW_PRODUCTION_DB=true`.

Se mira la configuración resuelta y nunca `env()` —es justo lo que engañó en agosto— y el
esquema destino es el **primero** del `search_path`, así que `ispwatch_dev,public` no cuenta
como producción.

**La lección la dio la propia salvaguarda.** Su primera versión colgó la suite de tests: `php
artisan test` arranca con el `.env` local, cayó en el guardia y se quedó esperando una
confirmación en una terminal que no existía. De ahí salieron dos correcciones que no estaban
previstas: `test` pasa sin preguntar (PHPUnit fuerza sqlite en memoria y tiene su propia
salvaguarda), y preguntar exige **TTY de verdad** —`isInteractive()` vale `true` también
cuando la salida está redirigida—. Una salvaguarda que cuelga es una salvaguarda que alguien
va a desactivar.

### KAN-41 y KAN-97 · La API contestaba como página web

El mismo error visto por dos lados. `redirectGuestsTo('/')` se aplica a todo, así que una
petición a `/api/v1/partner/*` sin llave y sin `Accept: application/json` recibía un **302 al
panel**; el integrador que sigue el redirect ve un 200 con el HTML del login y cree que su
llave sirve. Y una URL `/api/...` inexistente caía en el catch-all del SPA y devolvía **200 con
la aplicación entera**.

P-30 avisaba de una trampa: devolver `null` en `redirectGuestsTo` hace que el handler busque
`route('login')`, que aquí no existe, y un 401 legítimo se volvería un 500. Por eso no se tocó
esa línea: se añadió un renderizador de `AuthenticationException` para `api/*`. El grupo `web`
sigue redirigiendo igual que siempre.

El fallback de la API distingue dos cosas que no son lo mismo: si la URL no existe, **404**; si
existe bajo otro verbo, **405** con `Allow`. La primera versión usaba el helper
`Route::fallback()`, que sólo registra GET, y convertía en 404 el 405 con el que la API pública
declara que es de solo lectura. Lo cazó `ApiKeySecurityTest` —una prueba escrita para otra cosa
hace meses—, que es exactamente para lo que sirve una suite.

### KAN-101 · El arreglo desplegado que el usuario no veía

Los chunks de Vite llevan hash de contenido y nunca se sirven rancios; el documento HTML que
los referencia, sí. Se hicieron las dos mitades:

`Cache-Control: no-store` en toda respuesta HTML, dejando intacta la caché de `/build/assets`
—que no pasa por PHP—, y un aviso de «hay una versión nueva» que **no** recarga solo: hacerlo
por sorpresa a alguien a medio llenar un alta le borra el trabajo.

Lo que se compara **no** es el número de versión. `version` sólo se mueve al publicar y la
mayoría de los despliegues corrigen algo sin tocarlo: el aviso se quedaría mudo justo en los
más frecuentes. `GET /api/system/version` publica ahora `build`, la huella del manifiesto de
Vite, que cambia siempre que cambia un chunk. El frontend guarda la primera que ve al cargar
—en memoria, nunca en `localStorage`, porque un valor persistido haría aparecer el aviso en una
pestaña recién abierta— y compara contra ésa.

El vigilante usa `axios` directo y no `apiClient`: el interceptor de éste manda al login ante
cualquier 401, y una comprobación de fondo no puede echar a nadie de una pantalla a medio
llenar.

### KAN-100 · `SN-001` y `sn-001` eran dos equipos

El formulario usaba la regla `unique`, que en PostgreSQL compara con `=` y distingue
mayúsculas; la carga masiva comparaba en minúsculas. Un inventario cargado uno por uno podía
terminar con el mismo equipo dos veces, y esas dos filas bloqueaban después el archivo entero
de una carga masiva. La primera vez parecía que había funcionado.

Tres capas, porque arreglar una sola deja el agujero abierto por las otras:
`InventoryIdentifier` como única definición de «el mismo serial» (se guarda tal como se
escribió —es lo que dice la etiqueta del equipo—, se compara en minúsculas y sin espacios), la
validación del formulario con `LOWER(columna)` por tenant, y los índices únicos funcionales y
parciales sobre `(tenant_id, LOWER(serial))` y su gemelo de `mac`.

**La migración aborta si encuentra duplicados.** Es deliberado: son equipos reales y decidir
cuál fila se queda con el valor es una decisión de inventario, no de una migración —normalizar
a ciegas puede borrar el rastro del que de verdad está instalado en casa de un cliente—. Para
verlos antes está `php artisan inventory:duplicate-identifiers`, que cuenta con `COUNT(*)` real
y no con `n_live_tup`, que ya produjo dos falsos positivos en la auditoría del 2026-07-30.

**El conteo se hizo el mismo día**, en cuanto se recuperó la credencial: *cero duplicados* de
serial y de MAC sobre los 130 equipos de producción. La migración quedó aplicada en los dos
esquemas y los índices existen en ambos.

Con una sorpresa por el camino que conviene dejar escrita: al conectar, la migración **ya
figuraba aplicada en `public`** (lote 104), y no la había aplicado esta sesión —todos los
intentos anteriores murieron en el fallo de autenticación—. `ispwatch_dev` no la tenía, así
que quien la corrió usó `migrate` y no `migrate:both`. Se completó con `migrate:both`, que en
`public` fue un no-op («Nothing to migrate»). Si aparece código de una rama sin mergear ya
aplicado en producción, lo que hay que averiguar no es si funciona: es quién lo aplicó.

### Lo que se repite en las cuatro

Ninguna de las cuatro producía un error visible. Un 302 que el cliente HTTP sigue, un 200 con
HTML, un equipo duplicado que «se guardó bien», una migración que acierta de esquema por
casualidad. El coste no está en el fallo: está en el tiempo que se pierde buscando la causa en
el sitio equivocado.

---

## 69. El permiso existía, el endpoint existía, y el botón no aparecía — 2026-09-21

El humo del workflow: el ticket #39 se cerró bien, el historial mostraba las transiciones y los
timestamps, y un Administrador no encontraba por ninguna parte el botón «Reabrir».

### Lo que no era

No era la interfaz. El botón está detrás de `workflow.actions.reopen`, que sale de
`GET /support/{id}/transitions`, y el servidor respondía `false`. La pantalla hacía exactamente
lo que el PR B dejó escrito: **no ofrecer lo que la API va a rechazar con 403**.

Tampoco era la matriz. `reopen()` nunca consultó `TRANSICIONES`; usaba `esTerminal()` y
`ESTADO_TRAS_REAPERTURA`, y funcionaba.

### Lo que era

`ticket_reopen` **no lo tenía nadie**. Medido en la base antes de tocar nada:

```
Rol 6 (admin, tenant 16): 17 de 20 permisos ticket_*
FALTAN: ticket_close_override, ticket_manage_catalogs, ticket_reopen
```

Los tres que ninguna migración llegó a repartir. El PR B repartió 15, el PR C añadió
`ticket_archive` y `ticket_restore` — 17 — y el PR #4 activó los endpoints de reapertura y cierre
especial **sin backfill**.

Lo escribí yo mismo en el informe del PR #4, en la sección de riesgos: «`ticket_close_override` y
`ticket_reopen` no los tiene nadie; hay que asignarlos desde la pantalla de roles». Lo que ese
párrafo no decía es que **reabrir no es una capacidad opcional**: «Reabierto» es uno de los nueve
estados auxiliares del §7 y la modalidad STR del Anexo B es «la afectación reaparece después del
cierre». Sin el permiso repartido, el flujo que el documento describe no se puede recorrer
entero. Un riesgo anotado no es lo mismo que una decisión tomada, y aquí lo traté como si lo
fuera.

`Permissions::getPermissionsByRole('admin')` devuelve la lista completa, pero eso sólo se
consulta al **crear** un rol. Los que ya existen conservan su lista guardada — es la regla 5 del
manual del desarrollador, «cada permiso nuevo necesita backfill», que el PR B y el PR C sí
siguieron.

### El bypass que no salva

`CheckPermission` deja pasar a `role_id == 1`. En dev, el rol 1 resultó tener **59 permisos
explícitos, no `*`** — y los administradores de cada ISP son los roles 6, 11, 16 y 21, sin
bypass alguno. El «pero el admin puede todo» no era cierto en ninguno de los dos sentidos.

### La corrección, y la trampa que tenía

Lo obvio era añadir `cerrado => [reabierto]` a la matriz para que quedara explícito. **Habría
abierto un agujero**: `PATCH /support/{id}/status` valida contra esa misma matriz, así que
cualquiera con `ticket_transition` habría reabierto un ticket cerrado sin `ticket_reopen` y sin
motivo — justo lo que la reapertura existe para impedir.

La pareja va en una tabla aparte, `TicketWorkflow::REAPERTURA`, que sólo consulta el endpoint de
reapertura. Y la transición genérica pasó a rechazar los destinos con endpoint propio por tabla
(`DESTINOS_CON_ENDPOINT_PROPIO`) en vez de por dos `if` encadenados, para que añadir una
operación con nombre propio no deje un destino alcanzable por la puerta de atrás.

### Lo que faltaba de verdad

Que la pantalla dijera **por qué**. Un ticket cerrado sin acciones disponibles no pintaba ni la
tarjeta de ciclo de vida: el operador veía un expediente cerrado y nada más, sin forma de
distinguir «me falta un permiso» de «esto está roto».

La interfaz no puede deducirlo —no conoce los permisos efectivos del servidor— así que lo dice
el servidor: `reopen_blocked_by` vale `permission`, `not_closed`, `archived` o `null`. Con eso la
tarjeta se pinta igualmente y explica que hace falta «Tickets · reabrir».

### Lo que se dejó sin repartir

`ticket_close_override` sigue sin concederse a nadie, y es deliberado: autoriza cerrar
**incumpliendo** las reglas del §15. Repartirlo por migración a todos los administradores sería
tomar por el cliente una decisión que el §18 le asigna al Supervisor. Queda como **P-52**, con la
consecuencia escrita: hasta que alguien lo marque en la pantalla de roles, el cierre especial es
inalcanzable — igual que lo era la reapertura.

La diferencia entre los dos casos es la que no supe ver en el PR #4: reabrir es una **operación
ordinaria** del flujo, y el cierre especial es una **potestad de excepción**. La primera se
reparte; la segunda se configura.

### Lección

Un permiso declarado, con su endpoint y su prueba en verde, sigue sin existir para el usuario
hasta que alguien lo tiene. La suite pasaba al 100% porque cada test se fabrica el rol con los
permisos que necesita — que es lo correcto para probar la autorización, y exactamente lo que
impide notar que en la base real no los tiene nadie.

Lo que habría cazado esto es una prueba que parta de los permisos que un rol `admin` tiene **de
verdad** tras las migraciones, y no de los que el test le concede. Es lo que hace ahora
`TicketReopenTest`: reproduce los 17 permisos medidos en la base y comprueba, desde ahí, que la
migración cierra el hueco.

---

## 70. La visita de garantía dependía de que nadie escribiera un precio — 2026-09-22

**Lo que pidió el cliente.** Que se pueda poner un equipo en un mantenimiento sin que eso le
genere un cobro al abonado: el equipo se descuenta de la bodega y es un gasto de la empresa,
pero el cliente no paga. Un botón al crear la orden de trabajo.

**Qué había realmente.** Ninguna de las dos puertas por las que entra una visita tenía cómo
decir «esto no se cobra»:

- **Orden de instalación.** El cobro era manual —alguien escribía el valor en el bloque de
  cartera— así que en teoría bastaba con no escribir nada. En la práctica no había ninguna
  marca: cualquiera podía poner un valor tres semanas después, y el guardado de la cartera
  emitía factura aunque el total fuera $0. La orden de un router cambiado por garantía y la de
  una instalación a la que todavía no le han puesto precio eran **indistinguibles**.
- **Ticket de soporte.** El interruptor «Cargo Asociado» del alta viene apagado, y eso sólo
  significa que ese día no se cobró: `POST /support/{id}/charge` sigue abierto toda la vida del
  ticket. Apagado no es prohibido.

**Lo que se hizo.** Una marca —`no_charge` + `no_charge_reason`— en `customer_installations` y
en `support_ticket`, con los mismos nombres a los dos lados porque es la misma decisión de
negocio. En la orden salta `InstallationBillingService` (no se emite ni se recalcula factura);
en el ticket, el endpoint de cargo responde 422.

**Tres decisiones que conviene no revertir por descuido:**

1. **No es un catálogo de tipos de orden.** «Qué se fue a hacer» y «si se cobra» son preguntas
   distintas: hay mantenimientos que sí se cobran y traslados regalados por retención. Atar el
   cobro al tipo obliga a desdoblar el catálogo en cuanto aparece la primera excepción.
2. **Las cifras no se ponen en cero solas.** Una orden marcada que traiga valor, adicionales,
   descuento o **abono recibido** se rechaza con 422. Con el abono es donde importa: ese dinero
   el cliente lo entregó de verdad, y hacerlo desaparecer con una casilla es exactamente el
   fallo del § «borrar una factura pagada deja el dinero suelto». La pantalla sí limpia sola
   los tres precios de lista, delante de quien marca la casilla; el abono no.
3. **La marca NO se filtra por permiso**, a diferencia del resto de la cartera. El técnico sin
   `view_installation_cost` no ve cifras pero sí ve «no le cobres» — es quien está en la casa
   del cliente decidiendo si le pide plata. No revela ningún importe.

**Puertas.** Marcarla al **crear** no exige permiso de facturación: quien agenda es quien sabe
si va de garantía, y exigir `edit_discount` ahí dejaría el botón inservible justo para quien lo
usa. **Cambiarla después** sí: `edit_discount` en la orden, `ticket_edit` en el ticket, y en el
ticket además queda un evento `no_charge_changed` en el historial inalterable. Y no se puede
marcar una orden que **ya facturó**: primero se anula la factura en Facturación, porque aquí el
dinero se anula y no se destruye.

**Detalle que costó un 403 fantasma en pruebas.** Los formularios reenvían el objeto entero,
marca incluida, y mandan `''` donde la base guarda `NULL`. Sin normalizar ambos lados, corregir
la dirección de una orden le habría dado un 403 a quien no tiene permisos de cartera.

**Gasto: no se crea ninguno nuevo.** El equipo ya se contabiliza al ENTRAR al inventario, si el
ISP encendió `inventory_entry_creates_expense` (§ 62). Crear un gasto al entregarlo duplicaría
el de la compra. Lo que sí se muestra en la orden es el **costo interno** de la visita, sumando
`installation_equipment.unit_price`.

**Pendiente.** `migrate:both` antes de desplegar. Y cuando se mergee KAN-92 (equipos en el
ticket), su pantalla tendrá que respetar la marca igual que la hoja de la instalación.

---

## 71. «No se pudo crear la queue» cuando la queue nunca se intentó — 2026-09-22

**Lo que vio el ISP.** Al guardar un cliente: *«Datos guardados, pero no se pudo cargar al
router: No se pudo crear/actualizar la queue. Detalle del router: failure: authentication
failure (/system/ssh-exec; line 1)»*.

**Lo que pasó de verdad.** El CORE abrió la sesión SSH contra el router del cliente y el
router **rechazó el usuario y la contraseña**. En el router no se ejecutó ni una línea: la
queue no falló, la queue ni se intentó. El mensaje mandaba a revisar la cola, el plan y el
perfil — tres sitios donde no había nada que ver.

**Por qué el mensaje mentía.** `DetectsSshExecFailures` ya distinguía dos desenlaces: «el
CORE no pudo ni conectarse» (con mensaje propio y muy explicativo, § 40-41) y «el cliente
ejecutó y rechazó el comando». El rechazo de credenciales es un TERCER caso y no estaba
contemplado: no hace match con el detector de conexión —el TCP sí se estableció— pero la
palabra «failure» sí coincide con el vocabulario de error genérico, así que caía en el
segundo cajón. Un fallo de autenticación se reportaba con el texto de un fallo de comando.

Ahora hay `isSshExecAuthFailure()` + `sshExecAuthFailureMessage()`, y los **nueve** puntos
que consultan el detector comprueban el caso nuevo antes del genérico: queue, PCQ, hotspot,
lease DHCP, binding IP/MAC, perfil y secret PPPoE, desaprovisionamiento y la verificación
post-intento.

**La trampa que el mensaje nombra explícitamente.** La sesión la abre **el CORE desde su IP
overlay**, no ISPWatch. Un usuario de RouterOS con `address=` apuntando a la IP vieja —o a la
de ISPWatch— rechaza la contraseña CORRECTA, mientras esa misma contraseña entra sin problema
desde el portátil del operador. Desde el panel ese caso es idéntico al de una credencial
cambiada, y por eso el texto pide mirar `/user print detail` antes de dar por buena la clave.

**Y una causa que además se corrigió.** `BuildsCoreSshExec` escapaba sólo las comillas de la
contraseña. Dentro de una cadena de RouterOS `\` también escapa y `$` interpola una variable,
así que una clave con cualquiera de los dos llegaba deformada al cliente y volvía como
`authentication failure` — indistinguible de una credencial equivocada, e imposible de
diagnosticar desde el panel. Se neutralizan los tres caracteres con un único `strtr()`:
encadenar `str_replace()` volvería a escapar las barras que introdujo el reemplazo anterior.
Para una clave sin esos caracteres el comando emitido es byte a byte el de siempre.

**Lo que NO se tocó.** El aviso también recuerda no reintentar en bucle: tras varios fallos
RouterOS bloquea la IP de origen (la del CORE) por *login protection*, y el síntoma cambia a
«no conecta», que es otro problema — y el operador acaba diagnosticando el segundo mientras
el primero sigue ahí.

---

## 72. El cliente pagaba, la pantalla decía «reactivado», y nadie había tocado el router — 2026-09-22

**Lo que vio el ISP.** Un cliente suspendido por mora paga en el mostrador. La pantalla
responde en verde: *«Pago registrado y cliente reactivado»*. El cliente se va. El servicio
sigue cortado. Nadie se entera hasta que el cliente vuelve a llamar.

**Lo que pasó de verdad.** `BillingService::reactivateIfCleared()` arrancaba la variable del
desenlace del equipo en `$routerOk = true` y sólo la sobrescribía si había router **y** IP:

```php
$routerOk = true;
if ($profile->router_id && $profile->ip_user) {
    $routerOk = app(RouterProvisioningService::class)->unsuspendCustomer(...);
}
```

Un cliente **sin router asignado** no entraba nunca en ese `if`. Salía con `router_ok = true`
—el valor por defecto, no una confirmación de nadie— y el frontend pintaba el aviso verde
porque su condición era exactamente `r.reactivated && r.router_ok`. El caso que más falta
hacía avisar era, literalmente, el que devolvía éxito limpio. Reproducido antes de tocar nada:

```
reactivation = {"was_suspended":true,"reactivated":true,"router_ok":true,
                "message":"...quedó reactivado automáticamente..."}
```

**Por qué no lo cazó ninguna prueba.** `AutoReconnectOnPaymentTest` cubría siete escenarios
—corte automático, corte manual, corte en `failed`, sin log, abono parcial, retirado, router
que responde `false`— y ninguno con `router_id` nulo. El camino sin equipo no estaba probado
porque no se veía como un camino: se veía como «no aplica».

**La corrección de fondo: dos hechos, dos nombres.** Pago confirmado ≠ reconexión confirmada.
El resultado viajaba como tres booleanos y un texto libre, y esa forma no permite decir *por
qué* no se reconectó. Ahora hay un vocabulario cerrado, `App\Support\ReconnectionOutcome`, con
ocho desenlaces: `reactivado_automaticamente`, `ya_reactivado`, `no_aplica` y cinco pendientes
(`pendiente_router_no_asignado`, `pendiente_sin_router_configurado`,
`pendiente_router_no_disponible`, `pendiente_configuracion_incompleta`,
`pendiente_error_mikrotik`). Cada uno trae su motivo legible y su acción recomendada.

`router_ok` ya no es un valor por defecto: es `outcome === reactivado_automaticamente`.

**Se comprueba ANTES de intentar, no después.** `App\Services\ReconnectionPreflight` mira la
ficha y el equipo antes de abrir nada: sin router asignado, router que no existe en esta sede,
equipo `inactive`/`maintenance` o con `falla_general`, credenciales del RouterBoard vacías, IP
del cliente vacía, o sin dirección a la que discar. Son condiciones que **no se distinguen
después del hecho**: lanzar un SSH contra una dirección vacía vuelve como un timeout genérico
que el operador lee como «el router está caído» y se va a revisar un equipo que está bien.

**Lo que NO cambió, a propósito.** El estado en la BD se sigue corrigiendo a `activo` aunque el
equipo no confirme. Es la decisión del § anterior sobre `billing:reconcile-suspensions`, que
barre por `status = false` y volvería a cortar a un cliente que ya pagó. Lo que cambia es que
eso ya no se llama «reactivado»: `reactivated` significa «se levantó el corte en la BD» y
`outcome` dice si el servicio está realmente arriba. Los dos viajan juntos y pueden diverger —
cuando divergen, es exactamente el caso que hay que gritar.

El pago tampoco se revierte nunca por un problema de router: se registra en su transacción, la
reconexión corre **después del commit**, y la respuesta sigue siendo `201` con el problema
dentro del cuerpo. Un `500` haría creer al cajero que el pago no entró.

**Dónde vive el estado pendiente.** En `suspension_action_logs`, que ya lleva el ciclo entero
de cortes; no hay tabla nueva. Se le añadió una columna `outcome` (nullable, indexada) porque
`reason` responde otra pregunta —qué *originó* la acción: manual, corte por mora,
reconciliación, pago— y `error_message` es texto libre del equipo, que no se puede filtrar ni
contar ni enseñar. El `router_id` de esa tabla ya era nullable, así que el caso «sin router
asignado» —el que no dejaba ni una línea de rastro— por fin queda registrado.

**La alerta persiste.** El aviso del momento del cobro se lo lleva el cajero al cerrar la
pantalla, pero el cliente sigue sin servicio. `GET /api/billing/customers/{id}/balance` devuelve
ahora `suspension.reconnection`, y la ficha del cliente pinta un banner rojo mientras el caso
siga abierto. Se apaga solo cuando se resuelve: el reintento pisa el motivo anterior, y
`pendingReconnectionFor()` exige además que la fila no esté cerrada en `success` — una alerta
que no se apaga cuando el problema se arregla deja de creerse.

**Reintento.** `POST /api/billing/customers/{customerId}/retry-reconnection`, detrás de
`execute_mass_actions` — el mismo permiso con el que ya se operan los cortes fallidos.
`register_payments` NO alcanza: cobrar en el mostrador y escribir en un RouterBoard son
atribuciones distintas. Dos candados contra reintentos duplicados: un `Cache::lock` por cliente
en el endpoint (devuelve `409` si ya hay uno en curso) y otro dentro del propio intento, porque
dos procesos escribiendo la misma lista del RouterBoard es la carrera que produce falsos
positivos.

**Sin secretos.** Lo que viaja al navegador es el código del desenlace, su motivo y su acción:
ni IP, ni usuario, ni contraseña, ni el `error_message` crudo del MikroTik. El detalle técnico
se queda en el log del servidor. Hay una prueba que lo fija contra fugas.

**Auditoría.** `payment.reconnection` deja pago y desenlace en la MISMA entrada de
`audit_logs`, con `correlation_id`: la pregunta que hay que poder responder meses después no es
«¿entró el pago?» ni «¿se reconectó?» por separado, sino «este cliente pagó el día tal, ¿se le
restableció el servicio, y si no, por qué». Con motivo normalizado esa consulta se cuenta, no
se lee. El reintento manual deja su propia entrada, `reconnection.retried`.

**Deuda que este trabajo deja anotada.** El bloqueo por reintento simultáneo se reporta como
`pendiente_error_mikrotik`, que es el desenlace más cercano del vocabulario pero no es
literalmente cierto (no se llegó a hablar con el equipo). La acción que necesita el operador
—verificar y reintentar— es idéntica, así que se prefirió eso a inventar un noveno estado.
Anotado en MEJORAS_RECOMENDADAS junto con el hallazgo aparte de que `POST /api/billing/payments`
acepta el `tenant_id` que le manda el navegador.

**Pruebas.** `PaymentReconnectionWarningTest`, 19 casos: los cinco motivos pendientes, el
camino feliz, cliente no suspendido, idempotencia, reintento autorizado, reintento sin permiso,
aislamiento por sede, no fuga de secretos, persistencia de la alerta y su apagado al
resolverse. En todos se verifica además que **el pago quedó aplicado y la factura saldada**.
`AutoReconnectOnPaymentTest` y `RepairPaidSuspendedTest` necesitaron routers de prueba
realistas (con credenciales y dirección): antes daba igual qué llevara la fila porque el
servicio iba mockeado entero, y ahora el preflight la lee.

---

## 73. «No enviar notificaciones de factura» no sobrevivía a un envío masivo — 2026-09-23

**Lo que reportó el cliente.** Quiere que el sistema le siga generando sus facturas, pero no
quiere recordatorios por correo ni WhatsApp. Tiene la casilla puesta y los mensajes le siguen
llegando.

**Lo que se auditó primero.** Antes de tocar nada se trazó la preferencia completa
(`customer_profile.notify_invoice`, booleano, `NOT NULL`, default `true`) por todas sus capas:
formulario → `StoreCustomerRequest`/validación de `update` → controlador → modelo → columna, y
de vuelta a la UI. **Todo eso estaba bien**, incluido el detalle que más suele romperse: la
actualización parcial usa `array_key_exists`, así que editar la dirección de un cliente
silenciado no le vuelve a encender el aviso por omisión.

También estaba bien la separación respecto de «No facturar a este cliente»
(`exclude_from_billing`): silenciar el aviso no saca al cliente del ciclo, no toca su estado de
servicio y no altera mora ni corte. La factura se sigue emitiendo con su saldo por cobrar.

**Los cuatro caminos que pueden sacar un mensaje de facturación**, y lo que hacía cada uno:

| Camino | Qué es | ¿Respetaba la preferencia? |
|---|---|---|
| `BillingService::notifyInvoiceCreated()` | Aviso automático de factura nueva | **Sí**, guard dentro del método |
| `PaymentReminderService::sendDueReminders()` | Recordatorio automático (scheduler) | **Sí**, filtrado en la query de perfiles |
| `PaymentReminderController::sendReminder()` | Manual, UNA factura | **No** — excepción deliberada y documentada desde el 2026-08-05 |
| `PaymentReminderController::sendBulkReminders()` | Manual, EN MASA | **No** — y aquí estaba el defecto |

**La causa raíz.** El masivo está implementado llamando al individual en un bucle:

```php
foreach ($request->invoice_ids as $invoiceId) {
    $response = $this->sendReminder($request, $invoiceId);   // ← hereda la exención
```

De modo que heredaba la excepción del envío individual **por delegación, no por decisión**. Y
las dos cosas no se parecen: el individual es un agente que abre UNA factura y decide sobre ESE
caso; el masivo es un operador que marca casillas en el listado —o pulsa «seleccionar todo»— y
dispara sobre el lote. Ahí no hay ninguna decisión por cliente que pueda justificar pasar por
encima de lo que el cliente pidió.

El manual de usuario ya prometía lo contrario sin matices: *«sólo apaga el aviso de
correo/WhatsApp de factura nueva y los recordatorios de pago»*. Frente a lo documentado, esto
era un defecto, no una excepción.

De paso, el masivo tampoco respetaba `exclude_from_billing`: un cliente «no facturar» —que por
definición está fuera de todo el ciclo automático, avisos incluidos— también recibía su
recordatorio si su factura entraba en la selección.

**La corrección, acotada al masivo.** `sendBulkReminders()` consulta ahora las dos banderas
**justo antes de cada envío** (no al armar el lote: entre que el operador marcó la casilla y
pulsó el botón, alguien pudo silenciar al cliente) y se salta al que pidió no recibir nada.

`sendReminder()` **no se tocó**: su excepción sigue siendo intencional y ahora tiene una prueba
que la fija, para que nadie la «arregle» sin enterarse de que era deliberada.

**Un omitido no es un fallo.** Se contabiliza aparte (`summary.skipped`) y nunca como `failed`:
contarlo como fallo mandaría al operador a investigar una avería inexistente, y un lote entero
de clientes silenciados habría pintado un error rojo sobre una operación que hizo exactamente lo
que debía. Por eso `success` es `true` cuando nada falló, aunque todo se haya omitido.

**Trazabilidad sin datos de contacto.** Cada omitido vuelve con `skipped: true` y un `reason`
normalizado (`notify_invoice_disabled` / `excluded_from_billing`), y se registra en el log del
servidor con el id de la factura y el motivo — **sin** correo ni teléfono. La factura omitida
**no** actualiza `last_reminder_sent`: no se envió nada, y marcarla consumiría el ciclo de
recordatorio de ese periodo, de modo que si el cliente vuelve a pedir los mensajes el ciclo
seguiría dado por avisado.

**Lo que se comprobó y NO se cambió.**

- **No hay colas.** Ni `InvoiceCreatedMail` ni `PaymentReminderMail` implementan `ShouldQueue`:
  los envíos son síncronos y la preferencia se lee en el mismo instante del envío. No existe el
  escenario de «un job encolado antes de activar la preferencia»; la comprobación tardía que
  pedía el requisito ya es, de hecho, lo que ocurre.
- **No existen avisos de pago recibido, suspensión ni reconexión.** `WhatsAppService` sólo
  expone `sendPaymentReminder()` y `sendInvoiceCreated()`, y en `app/Mail` no hay ningún
  mailable de esos tipos. No se amplió la preferencia a casos que no existen.
- **Aislamiento por sede.** `Invoice` usa `BelongsToTenant`, así que un id de otra sede no
  resuelve y el masivo no lo alcanza. Queda fijado con una prueba.
- **La casilla sólo existe al EDITAR**, no al crear: `CustomerAdd.vue` no la monta, aunque el
  backend sí acepta `notify_invoice` en el alta. El manual la documentaba bajo «5.2 Crear un
  cliente», que es donde el operador iba a buscarla sin encontrarla. Se corrigió **el manual**,
  no el formulario: que todo cliente nuevo nazca con el aviso encendido es el comportamiento
  registrado (ver P-RADIUS-3), y añadir el control al alta es una decisión de producto, no la
  corrección de un defecto. Anotado como P-53.

**Pruebas.** `NotifyInvoicePreferenceTest`, 19 casos: persistencia (alta, edición, relectura,
actualización parcial que omite el campo), separación respecto de `exclude_from_billing`,
factura que se sigue generando, los cuatro caminos de envío con la preferencia encendida y
apagada, lote mixto, omitido ≠ fallido, ausencia de datos de contacto en la traza, y aislamiento
por sede. Los tres casos del masivo se escribieron **antes** de la corrección y fallaban;
el resto pasaba desde el principio y quedan como red de seguridad.

**Coletilla: el CI de PostgreSQL cazó un fallo que SQLite escondía.** Dos de esos casos
localizaban el perfil recién creado con `CustomerProfile::where('name', …)->latest('id')`.
`customer_profile` **no tiene columna `id`** —su clave primaria es `user_id`—, así que
PostgreSQL rechazó la consulta con *column "id" does not exist* y el job falló.

Lo interesante es por qué pasaba en SQLite. No es que SQLite resolviera `id` a algo: es que un
identificador entrecomillado que no corresponde a ninguna columna **se interpreta como literal
de texto**. Comprobado en el propio esquema de pruebas: `order by "columna_inventada"` también
se acepta. De modo que `order by "id"` ordenaba por la cadena `'id'` — o sea, no ordenaba nada,
y `first()` devolvía una fila arbitraria. El test pasaba sólo porque había una única candidata.

No era, por tanto, un problema exclusivo de portabilidad: en SQLite el `latest()` era un no-op
silencioso. Se corrigió localizando el perfil por `user_id` a partir del correo del alta, que es
único y refleja la relación real del esquema. Verificado compilando ambas consultas con la
gramática de PostgreSQL: la vieja emite `order by "id" desc` (exactamente el SQL del log de CI)
y la nueva no menciona `id` por ningún lado. Queda como trampa #60 del manual de desarrollador.

---

## 74. El mismo 504, en las otras cinco puertas — 2026-09-23

Continuación del § 72, y conviene leerlos juntos: **dos personas atacaron el mismo reporte del
ISP el mismo día, por caminos distintos**. El § 72 resolvió el camino del pago con un preflight
y un vocabulario de desenlaces. Esta entrada cierra lo que quedaba fuera.

**Lo que quedaba fuera.** A empujar algo al router se entra por seis puertas: el panel (activar
y suspender), el reintento manual de un log fallido, el corte automático por mora, el
reconciliador y la reactivación al pagar. El preflight cubre la última. Las otras cinco seguían
marcando a ciegas contra un equipo sin credenciales — y ahí la sesión SSH no falla, **espera**.
Activar a mano a un cliente de ese ISP desde su ficha se habría quedado colgado igual que el
recaudo, con el mismo final: un 504 y un operador repitiendo la operación.

La comprobación va ahora en `RouterProvisioningService::suspendCustomer()` y
`unsuspendCustomer()`, que es por donde pasan las seis, justo detrás de la guarda de RADIUS.
Devuelve `false` con la razón escrita en `suspension_action_logs` y sin abrir nada.

**Una definición, no dos.** `Router::manageabilityIssue()` es el único sitio que sabe qué
necesita un router para ser operable —credenciales, y dirección o identidad de VPN— y
`ReconnectionPreflight` delega ahí esa parte en vez de repetir la lista de campos. Dos
definiciones de lo mismo empiezan iguales y terminan distintas; la que se queda corta es
siempre la que nadie recuerda actualizar. El preflight conserva lo suyo: el estado del cliente,
la disponibilidad del equipo y la traducción al código cerrado que viaja al navegador.

**Lo que enseñaron las pruebas.** Cuatro suites creaban su router con `name`, `tenant_id` y
`status`, nada más. Con la guarda puesta se pusieron en rojo, y lo que enseñaron no fue un fallo
del código sino del fixture: modelaban un equipo que en producción no puede existir, porque no
habría forma de administrarlo. Ahora nacen con IP y credenciales. Es el mismo patrón del § 72 —
«ninguna prueba lo cubría porque todas asumían el caso bueno»— visto desde el otro lado.

**Lo que sigue abierto.** Contra un router **sí** configurado, la reconexión sigue corriendo
dentro de la petición del pago: dos sesiones SSH encadenadas. Si ese equipo está lento vuelve el
504, con otra causa y el mismo daño. Y el recaudo sigue sin idempotencia: dos pagos idénticos,
mismo cliente, mismo monto y mismo comprobante, entran sin una sola advertencia. Anotado como
P-54.

---

## 75. El manual no mencionaba un método de control que el formulario sí ofrecía — 2026-09-22

**Cómo apareció.** Un cliente que está montando su propio FreeRADIUS escribió con ocho
preguntas sobre la opción **RADIUS (AAA)** de la ficha del router: si deja el equipo bajo
gestión externa, qué campos siguen siendo obligatorios, qué deja de ejecutar ISPWatch, y
cómo funciona entonces el corte por mora. Preguntas razonables, todas respondibles.

El problema no era la respuesta. Era que **el manual no contestaba ninguna**. El artículo
del Centro de Ayuda «El método de control del router» listaba **cinco** métodos: RADIUS
(AAA) no aparecía, pese a estar en el formulario desde el § 32 (2026-08-14). Un mes y
medio con una opción visible en la interfaz y ausente de la ayuda.

**Lo que estaba bien en el código.** La revisión confirmó que el comportamiento ya era
correcto y no hubo que tocarlo: `provisionByControlMode()` resuelve RADIUS y retorna antes
de abrir nada, y la compuerta `isExternallyManaged()` de `RouterProvisioningService` cubre
las seis puertas de suspender/reconectar. Lo único que faltaba era contarlo.

**Un error de fondo en `MANUAL_USUARIO.md`.** Decía que con RADIUS «el router pregunta e
**ISPWatch responde**». Eso describe el diseño de `rlm_rest` que se archivó en el § 33,
no el actual: hoy responde el servidor del ISP y ISPWatch se queda con lo comercial. Es la
clase de frase que hace que un integrador diseñe su parte al revés, así que se corrigió.

**Dónde va la documentación.** En el **Centro de Ayuda de la aplicación**, que es donde el
operador la busca — no en un documento de arquitectura. Artículo nuevo «RADIUS (AAA):
cuando otro sistema gestiona la red», ubicado justo detrás del artículo de métodos de
control: quien acaba de leer los seis es exactamente quien necesita este.

**La trampa que casi deja el trabajo sin efecto.** La primera versión de la migración daba
por existente la categoría «Routers y Red» y salía sin hacer nada si faltaba. Pero esa
categoría la crea `HelpCenterSeeder`, **que no corre en producción** — allí el Centro de
Ayuda sólo tiene lo que alguna migración haya sembrado. La migración habría sido un no-op
silencioso justo en el único entorno donde alguien lee el manual. Lo destaparon las pruebas,
no la lectura del código. Ahora la categoría y el artículo de método de control se crean si
faltan, y sus datos viajan en el archivo compartido.

**Reescribir contenido existente, sin pisar al usuario.** Las migraciones del Centro de
Ayuda no sobrescriben por regla: si un superadmin editó un artículo, su versión manda. Pero
aquí había que corregir uno ya publicado. La condición lo resuelve sin excepción a la regla:
se actualiza **sólo si el texto guardado no menciona RADIUS**. Si alguien ya lo documentó por
su cuenta, no se toca. Va con `UPPER(content) NOT LIKE` y no `ILIKE`, que sqlite no conoce y
reventaría la suite entera (§ tests sobre sqlite).

**Deuda que se documentó en vez de esconder.** Con RADIUS activo, el formulario del router
**sigue exigiendo** IP, usuario, contraseña y firmware, que en ese modo no se usan jamás.
Se optó por decirlo en el manual («puedes poner valores de relleno») antes que dejar al
operador descubriéndolo contra un 422. El arreglo real —hacerlos condicionales al modo— está
anotado en `MEJORAS_RECOMENDADAS.md`; el trait `NormalizesRouterControlMode` ya expone
`normalizedControlMode()` precisamente para eso.

**Lo que sigue sin resolverse.** ISPWatch ordena el corte y publica el evento, pero **no puede
verificar que se aplicó**: la Partner API es de sólo lectura y no hay canal de vuelta. El
manual ahora lo dice con todas las letras en vez de dejarlo implícito. Sigue siendo la
contrapartida abierta del § 33.


---

## 76. Un desfase de tres millones, y ninguna forma de saber de quién era la culpa — 2026-09-22

**El detonante.** Chaguaní reportó un descuadre de ~$3.000.000 entre su Excel y la plataforma.
La pregunta operativa no era cuánto habíamos facturado: era **si el error era nuestro o suyo**,
y no teníamos ninguna herramienta para responderla. Sin eso, la única salida es discutir cifras
a ciegas contra una planilla que no controlamos.

No somos un software contable, pero llevamos las cuentas del ISP. Esa distinción no exime de
cuadrar: exime de emitir documentos fiscales, no de que el dinero recibido esté donde dice.

### El modelo de dinero, que estaba sin escribir

Auditar exigió primero **escribir la ecuación** que el módulo cumple sin haberla enunciado
nunca. Una factura se salda por cuatro caminos distintos, y **sólo uno deja fila en
`payment_allocations`**:

| Camino | Dónde queda |
|---|---|
| Pago asignado | `payment_allocations.amount` |
| Saldo a favor aplicado | `customer_credits` (`applied`, negativo) — **no** crea asignación |
| Faltante de un abono parcial | `invoices.carried_out` → `invoice_carryovers` |
| Anulación | `balance_due = 0`, `carried_out = 0` |

De ahí:

```
balance_due == total − asignado − saldo_aplicado − arrastrado_fuera
```

`carried_in` **no** entra: el arrastre que cobra la factura ya se sumó a `total` como un ítem,
y contarlo otra vez lo duplicaría.

### El verificador que teníamos estaba mal planteado

`billing:verify-orphan-payments` comprobaba `recibido == asignado + credit_balance`, contra el
**saldo actual**. Pero `applyCreditToInvoice()` baja `balance_due` y baja `credit_balance` **sin
crear asignación**: a partir de ese momento ese dinero no está en ninguno de los dos términos y
la resta da positivo.

Es decir: **denunciaba a todo cliente que alguna vez hubiera gastado su saldo a favor**, por el
importe exacto que gastó. No era un descuadre — era el saldo a favor funcionando como se
diseñó — y esos falsos positivos enterraban a los de verdad. El término correcto es lo
**ganado** (`earned` − `reversed`), que sí es estable: un peso que entra o se aplica a una
factura, o se vuelve saldo.

Esto obliga a releer con cautela el hallazgo previo de «9 clientes con $1.252.000 fuera del
pipeline»: una parte podía ser saldo a favor legítimamente consumido.

### Lo que se construyó

**`BooksAuditService` + `billing:audit-books`** — catorce invariantes, lector puro, se puede
correr contra producción sin riesgo. `C1` ecuación de la factura · `C2` anuladas con saldo vivo ·
`C3` factura contra sus renglones · `C4` estado vs saldo · `C5` pagos sobre-asignados ·
`C6` caja del cliente · `C7` libro de saldo vs su caché · `C8` **fugas entre empresas** ·
`C9` asignaciones huérfanas · `C10` pagos que el panel no ve · `C11` dinero sin titular ·
`C12` números repetidos · `C13` arrastre incoherente · `C14` posibles duplicados de caja.

Agendado a las 08:30 con `--mail --warnings-ok`: **sólo los críticos mandan correo**. Un aviso
alertando todas las noches acaba silenciando el comando entero, y con él los críticos.

**`BooksStatementService` + `billing:statement`** — el que responde la pregunta de Chaguaní.
En vez de dar una cifra y discutirla, calcula el mes bajo **todos los criterios defendibles** y
**pone precio a cada diferencia**: anuladas incluidas o no, por periodo o por emisión, sólo
mensualidades, por fecha de pago o de digitación, recaudos sin titular. Con `--target=3000000`
señala cuál explica el desfase reclamado.

Si una coincide, es criterio y no defecto, y la discusión termina en un minuto sin tocar la
base. Si ninguna, el problema es nuestro y toca `billing:audit-books`.

### Dos defectos reales encontrados por el camino

**El excedente del cobro de una instalación se perdía.** `syncPayment()` asignaba
`min(recibido, total)` y **la diferencia no iba a ninguna parte**: ni asignada ni acreditada.
El instalador que cobraba $150.000 por una instalación de $100.000 dejaba $50.000 fuera de los
libros. Ahora `syncExcessCredit()` los acredita, y cuadra contra lo ya acreditado para que
corregir el cobro varias veces no sume saldo de nuevo. Bajarlo sólo devuelve lo que ninguna
factura consumió — misma doctrina que `reverseForPayment()` y los arrastres.

**Recalcular el saldo de una instalación borraba el crédito aplicado.** `balance_due = total −
allocated` ignoraba el saldo a favor, que no deja asignación: el cliente volvía a deber algo ya
pagado. Ahora resta también `customer_credits.applied`.

### La trampa que casi vuelve mudo al auditor

`whereRaw('ABS(...) > ?', [0.01])` **no funciona en SQLite**: PDO manda los float como texto y
SQLite ordena todo número por debajo de cualquier texto, así que la comparación da **siempre
falso**. Con `<=`, siempre verdadero.

El auditor no fallaba: **se volvía mudo**, que en un auditor es peor. Las pruebas de libros
sanos pasaban porque la consulta no devolvía nunca nada. La tolerancia va ahora **interpolada**
como literal (`'… > ' . self::TOLERANCIA`), nunca atada. Se revisó el resto del repositorio: los
demás `whereRaw` con binding son de texto (`LOWER(x) = ?`) y no están afectados.

**Regla que queda:** ningún umbral numérico va como binding en SQL crudo.

### Pruebas

29 nuevas. La mitad que más importa es la de **silencio**: un cliente que gastó su saldo, un
abono parcial con arrastre, una factura anulada y una instalación con excedente corregido a la
baja **no producen ni un hallazgo**. Un auditor que grita por movimientos legítimos se acaba
silenciando. Suite completa: 1458 en verde.

`C12` se probó al revés de lo previsto: el número repetido ya lo impide un índice único
`(tenant_id, number)`, así que la prueba verifica **esa** defensa —la que de verdad protege la
identidad fiscal del documento— y `C12` queda como red por si el índice falta en algún esquema.

---

## 77. Una visita que se puede borrar no es evidencia — 2026-09-23

PR F1 del módulo de tickets: intervenciones técnicas (§ 14 de la Solicitud Maestra). La parte
interesante no fue la tabla, sino qué se decidió **no** poder hacer con ella.

### El requisito

> «Un ticket puede tener múltiples intervenciones. Cada una debe registrar fecha/hora, tipo
> remoto o presencial, técnico, diagnóstico encontrado, acción, materiales, equipos
> retirados/instalados, evidencia, resultado y siguiente paso.»

Materiales y equipos quedaron fuera a propósito: son el PR F3 y dependen de una decisión sin
tomar (**D-14**, si mover o no el kardex de inventario). Meterlos aquí habría mezclado una
funcionalidad nueva con el único cambio capaz de desincronizar el inventario físico.

### `SoftDeletes` no era la respuesta, aunque el ticket sí lo use

El primer diseño llevaba `deleted_at`, por simetría con `support_ticket`. El equipo lo vetó, y
tenía razón. La simetría era falsa:

- Archivar un **ticket** es una operación de negocio: reversible, con permiso propio, con
  motivo y auditada (PR C). El expediente sigue existiendo, sólo sale de la bandeja.
- Una **intervención** es la constancia de que alguien fue, miró y actuó. Marcarla como
  borrada la saca del expediente sin que el histórico cuente por qué.

Y eso choca de frente con el § 15.10: «El cierre no debe borrar la causa sospechada, **las
intervenciones** ni los estados anteriores».

Un borrado blando aquí habría sido una puerta trasera con nombre respetable. De ahí que la
tabla no tenga `deleted_at`, que no exista endpoint de borrado, que el cliente de API no tenga
método, que la pantalla no tenga botón, y que el modelo lance una excepción en `deleting` para
que tampoco se pueda desde un comando de consola.

### La inmutabilidad sin salida es inutilizable

Si una visita no se borra ni se edita, un dato mal anotado se queda mal para siempre. Por eso
el cerrojo tiene una llave documentada:

```
finished_at NULL  → en curso, editable
finished_at lleno → cerrada; corregir exige REABRIR con motivo de 10 a 500 caracteres
```

Reabrir deja `intervention_reopened` con actor, fecha, el sello anterior en `old_value` y el
motivo en `metadata`. El mínimo de diez caracteres existe para que «ok» no cuente como
justificación.

El cerrojo vive en **dos** sitios: el controlador, que devuelve 422 explicando qué hacer, y el
hook `saving` del modelo, para que un camino nuevo no se lo salte en silencio. El del modelo
distingue campos de contenido de `finished_at`: cerrar una intervención abierta es legítimo;
tocar el hallazgo de una ya cerrada, no.

### La foránea compuesta, y por qué una simple no bastaba

La evidencia se enlaza a la intervención con tres columnas sobre
`support_ticket_attachment` —no una tabla nueva: el archivo ya está en el bucket privado y ya
se sirve por un endpoint que comprueba tenant y ticket—.

Con `intervention_id` a secas, nada impediría colgar una evidencia del ticket 10 de una
intervención del ticket 77. Y esa tabla es justo donde más duele: **no tiene `tenant_id`**, lo
deriva del ticket. Un enlace cruzado no sólo mezclaría expedientes, podría cruzar ISPs.

```sql
FOREIGN KEY (intervention_id, ticket_id)
REFERENCES ticket_intervention (id, support_ticket_id)
```

Por eso `ticket_intervention` lleva `UNIQUE(id, support_ticket_id)` además del
`UNIQUE(support_ticket_id, sequence)`: sin él la foránea compuesta no se puede declarar.

**Se crea sólo en PostgreSQL.** SQLite no admite añadir foráneas a una tabla existente con
`ALTER TABLE`. El test correspondiente se salta allí con un mensaje explícito, y el CI lo
cubre. Verificado además a mano contra PostgreSQL 18.3 en base desechable: ocho comprobaciones,
incluida la que importa — el enlace cruzado se rechaza.

### Lo que salió al escribir los tests

Tres fallos, todos del test y no del código, y los tres instructivos:

1. **`$a + $b` en PHP conserva las claves de `$a`.** El helper `cuerpo($extra)` devolvía
   `[defaults] + $extra`, así que los valores por defecto ganaban y `$extra` no servía para
   nada. Tres tests pasaban o fallaban por la razón equivocada.
2. **El `UserFactory` sólo llena `name`**, no `user_name`/`user_lastname`. El nombre congelado
   salía vacío y el test lo achacaba al código.
3. **`open → servicio_restablecido` no es una transición válida.** El camino remoto real es
   `open → en_diagnostico_remoto → servicio_restablecido`, que además es justo el indicador de
   «resolución remota» del § 17.

Y un cuarto, ya conocido de PRs anteriores: un test que afirma «la interfaz no menciona X»
falla si el propio comentario que explica por qué no se menciona X escribe X. Van dos veces.

### Decisiones registradas

| ID | Decisión |
|---|---|
| **S-2** | `kind` sólo `remoto` o `presencial`: son los dos que nombra el documento |
| **S-3** | Un acompañante por intervención — la § 14 lo dice en singular |
| **D-14** | F3 registrará equipos y materiales de forma declarativa; **no** moverá el kardex sin decisión posterior |
| **D-15** | El cierre **no** exige intervenciones: ninguna de las diez reglas del § 15 las menciona, y un ticket resuelto en remoto puede no tener visita |

### Deuda que queda

- **El `unique(device_id)` de `installation_equipment`** —«un equipo físico no puede estar
  instalado en dos casas a la vez»— quedará con un agujero si F3 registra equipos instalados
  fuera de esa tabla. Hay que resolverlo **en el diseño de F3**, no al implementarlo.
- **El técnico se sigue eligiendo de una lista filtrada por nombre de rol** en otras pantallas
  (`'técnico' || 'tecnico'`). Aquí se pasa la lista de personal y la validación real la hace el
  backend contra el tenant, pero la heurística del nombre sigue viva en `SupportEdit.vue`.
- **F1-08 queda cumplido; F1-12 y F1-09 no.** Materiales, equipos y pruebas estructuradas son
  F3 y F2.

### Lección

La pregunta útil al añadir una entidad al expediente no es «¿qué campos lleva?» sino «¿puede
desaparecer?». De la respuesta salen el `deleted_at`, el endpoint de borrado, el cerrojo de
edición y la forma de corregir. Empezar por los campos habría dado una tabla correcta y una
garantía inexistente.

---

## 78. En un ticket no se podían asignar equipos, y el retiro no existía en ninguna parte — 2026-09-24

**Lo que se reportó.** «En los tickets no se deja asignar equipos al cliente al cual se le está
creando el ticket».

**Lo que se encontró al auditar el flujo.** No era un permiso mal puesto ni un botón escondido:
**la mitad del módulo no estaba construida.**

| Pieza | Estado antes |
|---|---|
| Tabla que liga equipo ↔ cliente | `installation_equipment`, y cuelga **sólo** de `customer_installations` (FK `installation_id`, CASCADE) |
| Método del ledger que deja un equipo en casa del cliente | `assignDeviceToInstallation()`, y **exige** una `CustomerInstallation` |
| Endpoints | `/api/installations/{id}/equipment*`. Para `/api/support/{id}` había mensajes, adjuntos, transiciones, historial y cargos — ninguno de equipos |
| Desde la ficha del equipo en Inventario | `InventoryDeviceController::update()` sólo mueve custodia entre usuario y sucursal, y se niega explícitamente a tocar un equipo `installed` |

Es decir: **el único camino para que un equipo quedara en casa de un cliente era una orden de
instalación.** En una visita de soporte donde se cambia el router, lo que el técnico podía hacer
era escribir «router nuevo» a mano en el bloque *Cargo Asociado* —cuyos ítems son texto libre:
`description`, `quantity`, `unit_price`— y facturarlo. El equipo **nunca salía del inventario**,
nunca quedaba a nombre del cliente y nunca aparecía en el kardex.

El propio ticket prometía lo contrario. El aviso de «Sin cobro al cliente» dice *«Los equipos que
se entreguen salen igual del inventario y son gasto de la empresa»* — una frase copiada de la
orden de instalación (§ 70) que en un ticket no se cumplía, porque no había por dónde.

**Y había un segundo agujero, más grande, que el primero tapaba.** El **retiro no existía en
ninguna parte del sistema**. Un equipo que llegaba a `status = installed` sólo salía de ahí
borrando la línea de la instalación (`releaseFromInstallation()`), que es una corrección de
captura —«cargué la LDF equivocada»— y no un retiro: borra la historia de la visita en la que el
equipo se entregó. Como en la operación real la visita de soporte casi siempre **cambia** un
equipo por otro, registrar sólo la entrega dejaba el router viejo marcado en casa del cliente
para siempre.

### Lo que se construyó

**`ticket_equipment`, tabla propia y no una columna más.** La razón no es de estilo: una
instalación sólo **entrega** —el cliente empieza sin nada— y una visita de soporte se mueve en
**dos sentidos**. La tabla lleva `direction`:

- `out` → salió del inventario y quedó en casa del cliente.
- `in` → volvió de casa del cliente al inventario (bodega o mochila del técnico).

Un cambio de router son dos líneas del mismo ticket. `source_type`/`source_id` es el custodio
interno del **otro extremo** —de dónde salió si es `out`, a dónde volvió si es `in`—, porque sin
eso deshacer una línea no sabría a quién devolverle la existencia.

**Cuatro métodos nuevos en `InventoryLedger`**, que sigue siendo el único sitio del sistema que
mueve existencias: `assignDeviceToTicket()`, `assignMaterialToTicket()`,
`returnDeviceFromTicket()` y `releaseFromTicket()`. Todo dentro de `DB::transaction`, todo
dejando su línea en `inventory_movements` —que estrena `support_ticket_id`, porque el kardex ya
sabía decir «salió por la instalación #40» y ahora tiene que saber decir «salió por el ticket
#312»—.

**`canTakeFrom()` pasó a aceptar `CustomerInstallation|SupportTicket`.** El «técnico asignado a
la visita» es `technician_id` en una y `staff_id` en el otro; la regla de custodia es la misma y
no se duplicó. Se añadió `assertCanHandOverTo()` para el sentido contrario: quien **recibe** el
equipo retirado responde por él, así que nadie se lo mete en la mochila a otro técnico. Comparte
la comprobación y cambia el mensaje, porque el usuario está haciendo otra cosa.

**La lista de lo retirable sale de `inventory_device`, no de las hojas de instalación.** Lo que
importa es dónde está el equipo **hoy**, no por qué papel llegó ahí — así también aparece un
aparato que entró por carga masiva, que no tiene hoja ninguna.

### El invariante que había que corregir para que el retiro sirviera de algo

`installation_equipment.device_id` era **único**. La restricción decía «un equipo físico no puede
estar instalado en dos casas a la vez» pero la implementaba como «un equipo no puede aparecer en
dos hojas nunca». Mientras la única forma de devolver algo fue borrar la línea, las dos frases
coincidían.

Con el retiro ya no: el equipo se retira en un ticket —y la hoja de la instalación vieja **se
queda**, que es lo correcto, porque ese día sí se entregó— y al reinstalarlo en otro cliente el
INSERT chocaba contra el unique. El aparato quedaba inservible para el resto de su vida útil sin
que nadie entendiera por qué.

Hoy es un índice normal (`2026_09_23_000003`). El invariante real no se perdió: vive en
`inventory_device.status` + `customer_id`, que es **una fila por aparato**, y el ledger se niega
a entregar un equipo que ya esté `installed`. Hay una prueba que instala, retira y reinstala en
otro cliente, precisamente para que nadie reponga el unique sin enterarse.

### Dos decisiones de diseño que conviene no revertir

**Cargar un equipo no lo cobra.** Se consideró facturarlo automáticamente y se descartó: hay
equipos que se entregan por garantía, por retención o por daño propio, y un cobro automático
obligaría a andar borrando facturas —que es justamente lo que el proyecto tiene prohibido
(§ *Anulación de facturas*)—. La línea guarda `unit_price` **congelado del catálogo** y la
interfaz ofrece «+ Cobrar equipo del ticket», que lo precarga **editable** en el formulario de
cargo. Facturar sigue siendo una decisión de quien pulsa *Generar Cargo*, con su bloqueo por
`no_charge` intacto.

Las líneas `in` nacen con `unit_price = null`. No es un olvido: un retiro no se cobra, y dejar
ahí una cifra invitaría a arrastrarla al cargo por descuido. Los retiros tampoco aparecen en el
desplegable de cobro.

**Las rutas NO van en el grupo `staff_profile`.** Ese middleware no comprueba una capacidad:
comprueba que el **código de rol** sea `admin` o `staff`. Todo el resto de `/api/support/*` vive
ahí, y meter los equipos dentro habría dejado fuera justo al **técnico de campo**
(`code = 'technician'`), que es quien carga el equipo en la visita. Van al lado de las de
instalación, que están fuera por el mismo motivo.

**Permiso propio: `ticket_equipment`.** La primera versión reusó los permisos ya existentes
(`view_support` / `ticket_view` / `ticket_edit`) por miedo a que uno nuevo naciera apagado y
dejara a los administradores sin ver la sección — el problema de `manage_document_templates`
del § 69. La auditoría de integración lo tumbó, por dos motivos que se refuerzan:

1. **`CheckPermission` tiene semántica OR.** `permission:view_support,ticket_edit` deja pasar a
   quien tenga **cualquiera** de los dos, y `view_support` lo tiene todo el módulo de soporte.
   Es decir: un permiso de **lectura** autorizaba descontar existencias y cambiar la custodia de
   un bien. No era un matiz de diseño, era un agujero.
2. **Y a la vez la pantalla exigía `ticket_edit`**, que la matriz de la § 3 le **niega** al
   Técnico de campo. Backend y frontend discrepaban en direcciones opuestas: la API dejaba pasar
   a quien no debía, y la interfaz escondía la sección justo a quien la § 18 se la asigna
   («visita, evidencias, **materiales, equipos**…»).

Ahora las cuatro rutas exigen **`ticket_equipment` a secas**, en lectura y en escritura, y la
pantalla se abre con ese mismo permiso — si se abriera con uno más laxo mostraría una sección
que la API va a rechazar en cuanto el técnico pulse algo.

El miedo al permiso apagado se resuelve como lo resolvió el § 77: **con backfill en el mismo
PR**. Se concede a todo rol que ya tenga `ticket_intervene`, que es el conjunto de quien
registra la visita — equipos e intervención salen de la misma frase del requerimiento. A
`client` y a `accounting` no les llega, y no por una exclusión escrita: ninguno de los dos
interviene. Un permiso nuevo sin backfill no es una capacidad nueva, es una función muerta
(**P-52**).

**Y no se reusó `ticket_intervene`**, aunque el backfill salga de él. Relatar la visita y sacar
un aparato de la bodega son capacidades distintas: un ISP puede querer que su técnico cuente lo
que hizo sin autorizarle a mover existencias. El backfill dice *a quién se le da hoy*, no *qué
significa*.

### Deshacer una línea dejó de ser un DELETE

La primera versión revertía el inventario y acto seguido borraba la fila de `ticket_equipment`.
El kardex quedaba entero —el movimiento y su compensación— pero la hoja del ticket perdía la
única prueba **dentro del expediente** de que aquel aparato llegó a moverse. Quien auditara el
ticket veía una visita sin equipos, sin forma de saber que hubo uno, ni quién lo quitó, ni por
qué.

Es exactamente lo que el § 77 acababa de prohibir para las intervenciones —«una visita que se
puede borrar no es evidencia»— y no hay razón para que un aparato que cambió de manos tenga
menos garantías que el relato de la visita. Peor: aquí hay un bien físico de por medio.

`InventoryLedger::releaseFromTicket()` pasó a ser **`reverseTicketLine()`**:

- El inventario vuelve a su sitio igual que antes (la entrega al custodio que la aportó, el
  retiro a casa del cliente, incluida la baja).
- La línea **se queda**, con `reversed_at`, `reversed_by`, `reversed_by_name` congelado y
  `reversal_reason`. El motivo es **obligatorio**, de 10 a 500 caracteres, igual que al reabrir
  una intervención: una corrección sin motivo se puede constatar, pero no auditar.
- El modelo bloquea `deleting` con una excepción, para que tampoco desaparezca por un comando de
  consola o un `delete()` despistado en un test.
- **No se usa `SoftDeletes`**, y es la misma decisión del § 77: un `deleted_at` escondería la
  línea de toda consulta por omisión, que es justo lo contrario de lo que se busca. La línea
  revertida **sigue viéndose** en la hoja, tachada, con su autor y su motivo al lado.
- Lo que sí deja de contar es el dinero: los totales de la visita y la lista de cobrables
  excluyen las revertidas. Se ven, pero no suman.

Una línea ya revertida no se revierte otra vez (422): si hay que rehacer el movimiento se carga
de nuevo, y quedan las tres.

**Cuatro eventos de historial, no dos.** `equipment_added` / `equipment_removed` metían el
sentido en `metadata.direction` y la baja en `metadata.scrapped`, así que «qué se le entregó»,
«qué se le retiró» y «qué se dio de baja» no se podían responder con un `where` sobre
`event_type`, que es el único campo indexado. Y `equipment_removed` **nombraba mal el hecho**: no
se quitó un equipo del ticket, se revirtió un movimiento. Ahora son
`equipment_delivered`, `equipment_returned`, `equipment_scrapped` y `equipment_reversed`, este
último con `of_event` y `reason` en `metadata`.

### Los dos agujeros del borrado de inventario

Relajar el `unique(device_id)` destapó dos fallos en `InventoryDeviceController::destroy()`, un
archivo que este PR no tocaba y que la auditoría encontró por el lado de la consecuencia.

**1. El equipo imposible de eliminar.** El guard rechazaba el borrado si
`InstallationEquipment::where('device_id', …)->exists()`. Eso era un proxy válido de «está
puesto en casa de alguien» **mientras la única forma de devolver un equipo fuera borrar esa
línea**. Desde que el retiro por ticket la conserva —a propósito—, el proxy pasó a mentir: un
aparato ya devuelto a bodega seguía teniéndola y el guard lo rechazaba **para siempre**, con un
mensaje además falso («está instalado en casa de un cliente») y sin salida posible, porque el
operador ya lo había devuelto. El aparato quedaba inservible para el resto de su vida útil sin
que nadie entendiera por qué — que es, palabra por palabra, el mismo daño que este PR decía
estar arreglando por el lado del `INSERT`.

Ahora «dónde está hoy» lo responde sólo `inventory_device.status`, que es quien lo sabe.

**2. El serial que se perdía por el lado nuevo.** El guard no miraba `ticket_equipment`, cuyo
`device_id` es `nullOnDelete`. Un equipo entregado sólo por ticket y luego devuelto a bodega se
podía borrar, y al hacerlo las líneas del ticket se quedaban sin serial. El kardex sobrevive
—`device_serial` va congelado como texto— pero el ticket no, y es el ticket el que se audita
cuando el cliente reclama. Ahora hay una segunda guarda con su propio mensaje: para sacarlo del
inventario está la baja, que sí queda escrita.

**La asimetría que queda anotada, no resuelta:** el mismo argumento de `SET NULL` vale para
`installation_equipment`, y ahí el borrado **sí** se permite. Es una decisión consciente de
alcance —la pide el caso real del equipo devuelto que hay que dar de baja del inventario— y
queda como **P-58**.

### La rama que ya existía, y por qué no se retomó

A mitad del trabajo apareció en `MEJORAS_RECOMENDADAS.md` (P-49) una nota que registraba
`feat/kan92-equipos-en-ticket`: el **backend** de esto mismo, del 2026-09-12, sin mergear, sin
pantalla y sin documentación. Se solapaba casi entero con lo nuevo. Se decidió seguir con la
implementación nueva —que ya tenía pantalla, documentación y suite completa en verde— y **tomar
de la vieja lo que le faltaba**, en vez de descartar cualquiera de las dos a ciegas.

Lo que se recogió: **retirar dando de baja**. Un router que vuelve quemado no es una devolución.
Si entrara a bodega como disponible, alguien lo prometería en la siguiente instalación. Hoy
`source_type: 'scrap'` deja el equipo en `retired`, sin custodio, y escribe `baja` en el kardex
en vez de `devolucion`; el botón se pone rojo y avisa antes de hacerlo.

Lo que se descartó, y por qué: su `retrieveFromCustomer()` **borraba** las líneas de
`installation_equipment` del equipo al retirarlo. El propio comentario lo explicaba —«el índice
único de `device_id` bloquearía volver a cargarlo»—, o sea que destruía el registro de una visita
que sí ocurrió para sortear una restricción mal planteada. Aquí se hizo al revés: se relajó el
unique y la hoja vieja se conserva. También se descartó su endpoint `/equipment/retrieve` aparte,
porque entregar y retirar son la misma operación con el signo cambiado y partirlas en dos rutas
duplica la validación de custodia.

### Lo que se comprobó y NO se cambió

- **`releaseFromInstallation()` sigue igual.** Es la corrección de captura, y borrar la línea es
  lo correcto ahí: nadie entregó nada todavía. El retiro de verdad es otra cosa y ahora tiene su
  propio camino.
- **El bloqueo por `no_charge` del ticket.** Un ticket marcado sin cobro sigue admitiendo equipos
  —salen igual del inventario y son gasto de la empresa, que es lo que la interfaz prometía— y
  sigue respondiendo 422 al intentar facturarlo.
- **El expediente archivado.** Se puede **consultar** su hoja de equipos (los movimientos son
  parte del expediente) pero no escribirla: un archivado está fuera de la operación.

**Cobertura.** `tests/Feature/Support/TicketEquipmentTest.php`, **32 pruebas**: entrega, retiro,
baja por daño, materiales por cantidad, reversa en los tres sentidos, custodia ajena rechazada,
bodega sin `view_inventory`, equipo de otro cliente, `scrap` como origen rechazado, ticket
archivado —también para la reversa—, los cuatro eventos de historial, y la reinstalación tras el
retiro que fija el unique relajado.

Y las que añadió la adaptación: `view_support` a secas no mueve inventario **ni lee la hoja**,
el técnico **sin `ticket_edit`** sí la usa, el backfill llega a quien interviene y no a
contabilidad ni al portal del cliente, el motivo de reversa es obligatorio, la línea revertida
**sigue apareciendo** en el listado, no se revierte dos veces, deshacer un retiro se rechaza si
el aparato ya se instaló en otra casa, el equipo con historial de instalación **sí** se borra
una vez en bodega, el referenciado por un ticket **no**, y el aislamiento por empresa.

En `tests/Feature/Inventory/InventoryDeviceCrudTest.php` cambió de sentido una prueba que
fijaba la regla vieja: ahora comprueba que un equipo devuelto a bodega **sí** se puede eliminar
aunque conserve su línea de instalación. Suite completa en verde.

**Deuda consciente.** El retiro sólo admite equipos con serial: un consumible no vuelve, que es
correcto para el caso real pero deja sin camino la corrección a la baja de una cantidad mal
capturada (P-57). Y la hoja de equipos todavía no muestra la marca `no_charge` del ticket ni el
costo interno acumulado de la visita, que era la costura que P-49 anticipaba.

---

## 79. La única regla de cierre con una «O» — 2026-09-25

PR F2 del módulo de tickets: pruebas técnicas estructuradas (§ 12, § 13 y § 15.5 de la
Solicitud Maestra). Lo interesante no fue la tabla —seis columnas que el documento dicta una a
una— sino la regla de cierre que activa.

### Nueve reglas dicen «exigir X». La quinta dice «exigir X o Y»

El § 15 enumera diez reglas de cierre. Nueve se comprueban igual: ¿está lleno este campo del
ticket? Por eso `TicketWorkflow::REQUISITOS_DE_CIERRE` es un mapa `campo => descripción` y
`requisitosFaltantes()` hace un `blank($ticket->{$campo})`.

La quinta no encaja:

> «Exigir prueba final **o** justificación de por qué no fue posible.»

Se cumple de dos maneras distintas, y ninguna es un campo del ticket: la primera es una
consulta a **otra tabla** («¿existe alguna medición con `phase = final`?»), la segunda es un
par de columnas que tienen que venir **las dos**.

Meterla a la fuerza en `REQUISITOS_DE_CIERRE` habría obligado a que la constante dejara de ser
declarativa. Va aparte, en `faltaPruebaFinal()`, y se suma a `$faltantes` en los tres sitios
que las consultan: `proposeClosure`, `cerrar` y el endpoint `transitions` —que es el que
permite a la pantalla avisar **antes** de abrir el modal—. Es el mismo patrón que ya usaba la
regla 9 (solución temporal), que tampoco es un campo.

### El documento exige una lista cerrada y no la da

§ 13: «Cuando no sea posible obtener la medición final, el usuario deberá **seleccionar una
razón** y escribir la justificación».

«Seleccionar» significa lista cerrada. Pero el documento no la enumera en ninguna sección.

Se compuso con vocabulario que el documento **ya** usa, en vez de inventar conceptos:
`cliente_no_permitio` (A.4 R14 y A.2 NF), `no_fue_posible_contactar` (R15, § 7, NF),
`equipo_sin_energia` (A.1 S09), `pendiente_tercero` (§ 7 y R11) y `otro`, que el § 15.8 exige
que siempre pida explicación. Registrada como **D-16** para que el cliente la confirme o la
sustituya.

La justificación es obligatoria en los cinco casos, no sólo en `otro`: el § 13 pide razón
**y** justificación, con la conjunción. Una razón sin texto no explica por qué no se pudo
medir *este* ticket.

### Dónde viven las dos columnas, y por qué no en la tabla de mediciones

`final_test_waiver_reason` y `final_test_waiver_note` están en `support_ticket`. Describen la
**ausencia** de una medición: una fila en `ticket_measurement` que dijera «aquí no hay
medición» sería una contradicción, y rompería la consulta que sostiene la regla —«¿existe
alguna fila con `phase = final`?» pasaría a tener que distinguir filas reales de
filas-marcador—.

### Dos decisiones de tipo que parecen menores y no lo son

**`value` es texto, no `decimal`.** Los ejemplos del § 13 mezclan los dos tipos en la misma
frase: «PPPoE conectado; RSSI –76 dBm; CCQ 54 %; latencia 104 ms». Un `decimal` habría
obligado a partir la medición en dos tablas o a perder «PPPoE conectado», que es una medición
tan válida como las otras. El documento pide «resultado», no «valor numérico».

**`test_type` es libre, no catálogo.** El § 12 enumera las métricas en prosa y por tecnología
sin asignarles código, igual que el Anexo A.2 con las subcausas — y el cliente cerró ese
criterio el 11/09/2026 (**D-06**). Las listas del documento viajan como sugerencias para un
`<datalist>`; el campo acepta lo que el técnico escriba.

### La foránea compuesta, esta vez en los dos motores

`(intervention_id, support_ticket_id)` → `ticket_intervention (id, support_ticket_id)`, igual
que en el PR F1 para los adjuntos. Con la diferencia de que **aquí sí funciona en SQLite**:
allí hubo que añadirla con `ALTER TABLE` a una tabla que ya existía —cosa que SQLite no
admite— y quedó sólo en PostgreSQL. La tabla de mediciones nace con la restricción, así que
los dos motores la aplican y el test correspondiente ya no se salta.

Verificado además a mano contra PostgreSQL 18.3: trece comprobaciones, incluidas el cruce
entre tickets rechazado, el `RESTRICT` sobre intervención y ticket, la supervivencia a la baja
del técnico y los acentos y el signo menos unicode.

### Ocho tests rotos, y ninguno era un bug

Al correr la suite completa fallaron ocho pruebas de `TicketWorkflowTest` y una de
`TicketInterventionTest`. Todas por la misma razón: cerraban tickets sin medición final, que
hasta hoy era legal.

Es el cambio de comportamiento que el cliente pidió, así que **no se tocó la regla**. Se
actualizó el helper `ticketCerrable()` —un solo sitio— para que registre la medición final, y
se ajustó la prueba que contaba requisitos, que ahora anuncia tres en vez de dos. La medición
se inserta por SQL directo a propósito: ese archivo prueba el *workflow*, y hacerla pasar por
el controlador de mediciones lo acoplaría a los permisos de otro módulo.

### Deuda que queda

- **D-16 sin confirmar.** La lista de razones es nuestra, derivada del vocabulario del
  documento. Si el cliente la cambia es un cambio de lista cerrada, no de código inmutable de
  catálogo, así que no arrastra el coste de la R1.
- **P-50 sigue parcial.** De las diez reglas del § 15 ahora son exigibles cuatro (1, 2, 3 y
  5). Faltan la infraestructura «no aplica», la validación del cliente separada de la
  restauración técnica, y el seguimiento de solución temporal / pendiente de tercero.
- **La comparación del § 13 empareja por `test_type` literal.** «RSSI» y «rssi» son tipos
  distintos. Con texto libre era inevitable sin inventar una normalización que el documento no
  pide; las sugerencias reducen el problema pero no lo eliminan.

### Lección

Antes de meter una regla nueva en la estructura que ya existe, conviene leer si tiene la misma
forma que las demás. Nueve reglas eran «campo lleno»; la décima parecía una más y era una
disyunción entre una tabla y un par de columnas. Forzarla en el mapa declarativo habría
costado más que ponerla aparte.

## 80. Renombrar una forma de pago dejaba sin forma de pago a los pagos anteriores — 2026-09-26

KAN-109. Chaguaní registró pagos bajo una forma de pago, la renombró en el catálogo y esos
pagos «quedaron sin» ella: desaparecían del filtro por método y del CSV, y el modal de edición
los abría con el select vacío.

### Causa raíz

`payments.method` era la **única** referencia a la forma de pago, y es texto: el nombre
copiado del catálogo al registrar. `PaymentMethodController@update` renombra bien la fila del
catálogo —no hay huérfanos de FK ni catálogo duplicado por importaciones—, pero los pagos se
quedan con el nombre anterior congelado. Tres consecuencias:

1. `filteredPaymentsQuery()` filtraba con `where('method', $nombre)`, y el select de la
   pantalla sólo ofrece nombres **vigentes**: lo cobrado antes del renombrado no aparecía
   filtrando por ninguna opción. Lo mismo en el CSV, que comparte la consulta.
2. El select del modal de edición se precargaba con el nombre viejo, que no coincidía con
   ninguna opción. Abría vacío, y elegir cualquier cosa para «arreglarlo» sobrescribía el dato
   real del pago. El riesgo era de pérdida de dato, no de apariencia.
3. El select sólo listaba formas de pago **activas**: desactivar una producía el mismo efecto
   que renombrarla. Esto no estaba en la tarjeta; salió revisando el flujo.

### Diseño

- **`payments.payment_method_id`** (FK nullable, `SET NULL`) es la referencia estable. Filtro,
  CSV y dashboard van por id y muestran el nombre **vigente**.
- **`payments.method` no se reescribe nunca.** Queda como constancia del nombre con que se
  cobró. Sólo cambia cuando alguien elige explícitamente otra forma de pago. Ni un renombrado,
  ni el relleno, ni editar el monto lo tocan: la tarjeta pedía no perder lo histórico, y
  sobreescribirlo con el nombre del catálogo habría sido otra forma de perderlo.
- **Un vacío no borra.** En edición, `payment_method_id` nulo o `method` vacío significan «no
  tocar». Es la defensa del lado servidor; la de la pantalla es que el select siempre incluye
  el método real del pago (renombrado, inactivo o histórico).
- **El criterio de emparejamiento vive en un solo sitio**, `PaymentMethodLinker`: mismo
  tenant, `trim` + `mb_strtolower`, coincidencia **única**. Lo usan la migración, el comando
  `payments:link-methods`, el alta por texto (API vieja) y la facturación de instalaciones.
  Es la lección del § 60: el criterio escrito dos veces es lo que se desincroniza en silencio.
  Se hace en PHP y no con `LOWER()` en SQL porque el `LOWER` de SQLite sólo baja ASCII
  («TRANSACCIÓN» ≠ «transacción») y la suite rápida habría probado otra regla que producción.
- **Compatibilidad.** `method` sigue aceptándose al registrar y al editar, y como filtro de
  texto exacto. La API partner añade `payment_method_id` y `payment_method_name` sin cambiar
  `method`.

### Lo que NO se hizo, a propósito

**No se enlazan los nombres viejos.** Los pagos de Chaguaní que motivaron la tarjeta llevan un
nombre que ya no está en el catálogo, así que el relleno los deja sin enlace. No queda rastro
de qué nombre anterior corresponde a qué forma de pago actual —los renombrados del catálogo no
se auditaban—, y elegirlo cambiaría la contabilidad de esos pagos. Lo mismo con `cash`, el
valor por defecto de la API vieja: traducirlo a «Efectivo» sería una suposición. Queda como
P-63, con el comando en sólo lectura para dimensionarlo por tenant. Ahora al menos no se
pierden: se muestran con su nombre y la marca «histórico», y el modal ya no invita a
sobrescribirlos.

**Duplicados.** El catálogo no impide dos formas de pago con el mismo nombre (P-61). Si un
texto coincide con dos, no se enlaza a ninguna.

### Migración y despliegue

`2026_09_26_000001` añade la columna, su índice (PostgreSQL no indexa solo las foráneas) y la
rellena. El relleno emite **una sentencia por (tenant, forma de pago)**, no por pago, y sólo
escribe la columna nueva donde está vacía: no toca `method` ni `updated_at`. La prueba lo
comprueba comparando las filas antes y después.

Rollback: `down()` quita FK, índice y columna. Como el texto nunca cambió, revertir sólo pierde
los enlaces, y volver a migrar los recalcula. Probado en `PaymentMethodLinkTest`.

### Hallazgo fuera de alcance

`POST /billing/payments` toma `tenant_id` del cuerpo (P-62). No se tocó en esta rama; la forma
de pago, eso sí, no puede cruzar tenants aunque ese dato venga manipulado.

### Lección

Cuando una columna de texto hace de referencia, el bug aparece el día en que el catálogo
cambia, y aparece lejos: el renombrado funciona perfecto y lo que se rompe es un filtro en
otra pantalla. La salida no era sincronizar el texto —eso habría reescrito historia contable—
sino separar las dos cosas que la columna estaba haciendo a la vez: **referencia** (id) y
**constancia** (texto).

---

## 81. El scope de tenant protege lo que se lee, no lo que se escribe — 2026-09-29

**KAN-110.** Un usuario con `view_billing` podía registrar un pago entero en otro operador
cambiando dos campos del cuerpo de la petición.

Salió como hallazgo fuera de alcance al cerrar KAN-109 (forma de pago por id). Allí se blindó
que la *forma de pago* no cruzara de tenant; el `tenant_id` del propio pago se quedó sin
tocar, anotado como **P-62**.

### Causa raíz

Dos fallos que por separado no bastaban y juntos sí.

**Uno.** `BillingController::registerPayment` armaba el payload con `$request->all()` y se lo
pasaba al servicio, que hacía `Payment::create(['tenant_id' => $data['tenant_id'], …])`.

Lo interesante es por qué el *global scope* no lo atrapó. `Payment` **sí** usa
`BelongsToTenant`. Pero ese trait hace dos cosas distintas:

```php
static::addGlobalScope('tenant', …);          // filtra lo que se LEE
static::creating(function ($model) {
    if (empty($model->tenant_id)) { … }       // rellena sólo si viene VACÍO
});
```

El scope filtra lecturas. El hook rellena la columna **cuando falta**. Aquí no faltaba: venía
llena, con el valor que quisiera el cliente. Ninguna de las dos protecciones aplica a una
escritura que trae el dato puesto.

**Dos.** `'customer_id' => 'required|exists:users,id'`, sin acotar por tenant. `exists` es una
comprobación de existencia, no de pertenencia. Y `User` está en la lista de excepciones
deliberadas al scope automático —el login necesita buscar antes de saber de qué tenant es
quien entra—, así que ahí no había red que valiera.

Con `tenant_id` y `customer_id` de otro ISP, el pago se creaba completo y a nombre de un
cliente ajeno.

### Por qué se sella en vez de rechazar

La primera opción era devolver 422 cuando el `tenant_id` del cuerpo no coincidiera con el de
la sesión. Se descartó al mirar el frontend: `RegisterPayment.vue` **sí** manda `tenant_id`,
tomándolo de `user.value.tenant_id`. Es decir, la petición legítima lleva ese campo y siempre
coincide.

Rechazar habría roto el contrato por un valor que el propio sistema envía, y habría convertido
en error casos inocuos —un cliente con el tenant viejo en memoria tras cambiar de sesión—. Se
sobrescribe: el pago queda siempre en el tenant correcto, nadie se rompe, y **una diferencia
entre lo recibido y la sesión se escribe en el log** con ruta, usuario e IP, porque un cliente
legítimo nunca la produce.

Es el mismo criterio que ya aplicaba `index()` unas líneas más arriba: *«Never accept tenant_id
from query params»*.

### La defensa en el servicio

`BillingService::registerPayment` es quien escribe la fila, y hoy tiene un solo llamador. Se le
añadió `exigirClienteDelTenant()`, que lanza `InvalidArgumentException` —el controlador ya la
captura y la convierte en 422, desde KAN-109—.

No es redundancia por gusto: si mañana aparece un segundo llamador —un comando, un job, la API
de socios— el agujero volvería a abrirse sin que nadie lo note. Cuesta una consulta indexada
dentro de una operación que ya hace varias.

### Un test que codificaba el bug

`PaymentMethodLinkTest::un_tenant_id_ajeno_en_el_cuerpo_no_logra_enlazar_formas_de_pago_cruzadas`
empezó a fallar. No era una regresión: ese test afirmaba el **efecto colateral** del propio
fallo. Con el `tenant_id` del cuerpo mandando, una forma de pago propia no resolvía contra el
tenant ajeno y salía 422; el test daba ese 422 por buena señal.

Sellado el tenant, el 422 desaparece: el valor manipulado se ignora y el pago se crea con la
forma de pago propia, en el tenant propio. La **intención** del test —que un `tenant_id`
manipulado no produzca un enlace cruzado— se cumple ahora de forma más fuerte, y así se
reescribió. La corrección no se tocó para que pasara.

### Cómo se comprobó que las pruebas sirven

Escritas las trece, se revirtieron **sólo los dos archivos de código** —dejando el test— y se
volvió a correr: **seis fallaron**, exactamente las que cubren el agujero. Las otras siete
pasaban ya, y debían: cubren protecciones preexistentes y la preservación del contrato. Sin
ese paso, un test de seguridad puede estar pasando por la razón equivocada.

### Hallazgos vecinos, reportados y NO corregidos aquí

Se barrieron los flujos de edición, eliminación y vecinos. Resultado:

- **`updatePayment` y `deletePayment` están bien.** Usan `Payment::findOrFail($id)` y el scope
  global los acota: un pago de otro tenant da 404. Quedó test que lo fija.
- **`POST /billing/invoices` (`BillingController::store`) tiene el patrón idéntico**:
  `'tenant_id' => 'required'` desde el cuerpo, `customer_id` sin acotar, `Invoice::create($data)`.
  Mismo riesgo, distinto recurso. Anotado como **P-65**, prioridad alta. No se tocó para no
  mezclar dos riesgos en un PR de seguridad.
- **`updateCreditBalance` y `getCustomerBalance`** resuelven `CustomerProfile::where('user_id', …)`
  y `CustomerProfile` no lleva scope. Anotado como **P-66**.

### Lección

Un modelo con `BelongsToTenant` da una falsa sensación de estar cubierto. El scope protege el
`SELECT`; el `INSERT` con el `tenant_id` ya puesto pasa de largo. La pregunta al revisar un
endpoint de alta no es «¿el modelo tiene el trait?» sino «¿de dónde sale el `tenant_id` que
acaba en la fila?».

## 82. El inventario aceptaba custodios de otra empresa — 2026-09-29

**P-67.** Salió al diagnosticar la solicitud de elegir consumibles del inventario en
instalaciones y soporte: el retiro de un equipo desde el ticket aceptaba como destino el id de
una bodega de **otro tenant**, y el equipo del cliente quedaba con ese `branch_id`.

### Causa raíz

Tres caminos, un mismo supuesto equivocado: «si el modelo tiene `BelongsToTenant`, el id está
acotado».

- **Retiro desde el ticket.** `InventoryLedger::assertCanHandOverTo()` delega en
  `canTakeFrom()`, que para una bodega sólo pregunta si el actor administra inventario — no de
  quién es la bodega. `placeDeviceWith()` escribía el `branch_id` tal cual. Para una persona,
  el único destino ajeno al actor que se admite es el técnico asignado, y `staff_id` se valida
  con `exists:users,id` sin tenant (P-68).
- **Entregas.** `InventoryMovementController::assertHolderExists()` hacía
  `User::where('id', …)->exists()`. `User` es excepción deliberada al scope (ARQUITECTURA § 9),
  así que una persona de otra empresa pasaba como destino de equipos y de saldos.
- **Alta y edición de equipos.** `exists:inventory_branch,id` (y `stock`, `provider`, `users`).
  La regla `exists` consulta con el query builder, **no con Eloquent**: se salta el scope
  global aunque el modelo tenga el trait. `InventoryBranch` lo tiene y no sirvió de nada.

El consumo de material desde una bodega ajena **no** llegaba a escribir: `decrementBalance()`
busca el saldo con el `tenant_id` del material y fallaba por «no hay suficiente». Se cubre
igual, para que el error diga lo que pasa y no dependa de ese efecto colateral.

### Arreglo

- `InventoryLedger::assertCustodioDelTenant()`: bodega o persona con id tiene que pertenecer
  al tenant de la existencia. Se llama en `transferDevice` (destino), `transferQuantity`
  (destino), `assignMaterialToInstallation` / `assignMaterialToTicket` (origen) y
  `returnDeviceFromTicket` (destino, salvo baja). Va en el ledger porque es la única puerta de
  escritura del inventario.
- **El origen de `transferQuantity` no se comprueba a propósito**: puede ser un custodio ya
  borrado (rescate de saldos huérfanos, P-19), y ahí manda que exista la fila de saldo del
  propio tenant.
- La bodega «sin sucursal» (`id` null) sigue valiendo como destino.
- `assertHolderExists` y `assertOrigenUtilizable` acotan `User` por tenant; las reglas del alta
  de equipos pasan a `Rule::exists(...)->where('tenant_id', …)`.

### Pruebas

`tests/Feature/Inventory/InventoryCrossTenantHolderTest.php`, catorce casos. Revertido sólo el
código de `app/`, **fallaron siete**: los cuatro caminos con escritura real, los dos de
material desde bodega ajena (por el mensaje: antes respondía `quantity` en vez de `source`) y
el consumo de un saldo huérfano (ver abajo). Pasaban ya el control positivo (bodega propia y
«sin sucursal»), el de catálogo ajeno y los cinco del rescate.

### Tipos desconocidos y custodios nulos

Revisión antes de publicar. La primera versión de `assertCustodioDelTenant()` tenía dos
aperturas:

- **`default => true`** para cualquier tipo que no fuera bodega o persona. Por HTTP no llega
  —los requests filtran con `in:branch,user`—, pero el ledger es público y `transferDevice`
  trata como bodega todo lo que no sea persona: `transferDevice($equipo, 'customer', $id)`
  dejaba el equipo en la bodega `$id` **sin comprobar nada**. Ahora la lista es cerrada
  (bodega o persona) y la firma pasa a `string`. La prueba falla con la versión anterior.
- **`holderId === null` se aceptaba para cualquier tipo.** Sólo la bodega «sin sucursal» es
  válida sin id, y sólo llega desde operaciones de equipos (las de material exigen `int` por
  firma: un saldo siempre tiene dueño). La persona sin id ya se rechazaba, pero de rebote: el
  `(int) null` de `canTakeFrom` no coincidía con ningún id. Ahora se rechaza explícitamente.
  Esa prueba pasa también con la versión anterior; queda como guardia de regresión.

Con esto, el archivo de pruebas llega a dieciséis casos.

### La excepción del origen huérfano no abre un cruce de tenant

Se probó en negativo antes de darla por buena, y **ya era segura sin este PR**: las cuatro
pruebas negativas pasan también con el código anterior. La sostienen tres capas
independientes:

- el material se resuelve con `InventoryStock::findOrFail`, acotado por el scope: un
  `stock_id` ajeno es 404;
- la fila de saldo del origen se busca con el `tenant_id` del material (`decrementBalance`) y
  con el scope de `InventoryBalance` (`assertOrigenUtilizable`): un origen que sólo tiene saldo
  en otra empresa no encuentra nada que sacar, y responde 422;
- `/inventory/transfers` exige `view_inventory`: un técnico sin él recibe 403.

Otra empresa tampoco ve nuestros huérfanos en `/inventory/orphan-balances`.

Un caso límite, cubierto con prueba: las filas que P-67 dejó **a nombre de una persona
ajena** son nuestras (nuestro tenant, nuestro material); la persona ajena nunca pudo verlas.
Salen como huérfanas y el rescate las devuelve sin crear ni tocar nada del otro tenant.

**Hallazgo al probarlo:** antes de este PR, un saldo huérfano del propio tenant **sí se podía
gastar directamente** en un ticket o una instalación, con la bodega borrada como origen.
No cruzaba de empresa, pero se saltaba Entregas, que es donde el rescate deja su nota y exige
su permiso. `assertCustodioDelTenant()` en el origen del consumo lo cierra: el rescate va
sólo por Entregas.

`InventoryEntryExpenseTest` creaba sus bodegas con `create(['tenant_id' => …])` sin sesión:
`tenant_id` no es fillable, así que nacían **sin empresa**. La comprobación nueva las rechazó
con razón; se corrigió el fixture, no la regla.

### Fuera de alcance, anotado

- **P-68**: `user_id` / `staff_id` de tickets y `user_id` de gastos con `exists:users,id`.
- **P-69**: borrar una orden de instalación borra en cascada sus líneas sin devolver nada.
- **P-70**: una línea de equipo se puede cobrar dos veces.

## 83. Selector de inventario en instalaciones y soporte (entrega A) — 2026-09-30

**Solicitud del cliente:** elegir equipos **y consumibles** (cable) del inventario en vez de
escribirlos a mano. Se partió en dos entregas; ésta es la A: selectores, visibilidad y
bloqueos preventivos. La B (conciliación, devoluciones parciales y correcciones auditadas
después de la firma) queda fuera a propósito.

### Qué había y qué faltaba

- El consumo real ya existía: `installation_equipment` y `ticket_equipment` descuentan por
  `InventoryLedger`, y «Cobrar equipo…» ya existía en la instalación y en el ticket.
- Planificar era un texto de 255 caracteres (`customer_installations.equipment`). El selector de
  la pantalla de agendar pegaba en ese texto el **serial** de un equipo concreto, cargando todo el
  inventario con `GET /inventory`, y no ofrecía consumibles.
- El bloque de materiales se **ocultaba** cuando no había saldo accesible, sin decir por qué.
- **Hallazgo:** en `SupportDetail.vue` la lista de disponibles se cargaba sólo con `ticket_edit`.
  El técnico de campo (con `ticket_equipment`, sin `ticket_edit`) veía la sección sin nada que
  agregar. Ahora se carga con `ticket_equipment`, el mismo permiso que exige el servidor.
- P-69: borrar una orden arrastraba sus líneas (CASCADE) sin devolver nada; cancelarla no las
  tocaba; tras la firma se podían seguir agregando o quitando líneas.

### Decisiones

- **Tabla propia para el plan** (`installation_planned_items`), no una bandera en
  `installation_equipment`: una fila que no mueve inventario al lado de otras que sí es el tipo
  de dato que alguien acaba sumando mal. Planificar no descuenta, no reserva y admite más de lo
  disponible (con `planning_warnings`): el saldo que manda es el del día de la visita, y el
  ledger lo vuelve a validar al usar.
- **Etiqueta, unidad y tipo congelados** en la línea del plan, y sincronización por `id` en vez
  de borrar y recrear: renombrar o borrar el producto no reescribe lo planificado.
- **Disponibilidad agregada del tenant** en el catálogo; precio y desglose por custodio sólo con
  `view_inventory` (`InventoryLedger::managesInventory()`, ahora pública para no duplicar la regla).
- **El vacío se explica** (`InventoryAvailability::materialsStatus()`): sin productos por
  cantidad, sin saldo, o saldo inaccesible. Es un diagnóstico general; **no** se dedujo la causa
  concreta del cable del cliente, que sigue sin comprobarse contra sus datos.
- **Bloqueos, no conciliación.** Borrar: `409` si hay líneas, firma o factura, y el modelo lanza
  en `deleting` si hay líneas. Cancelar: `422` si hay líneas o firma — el mensaje **no** sugiere
  «devolver» las líneas, porque el consumo es real. Firmada: no se cargan ni quitan líneas ni se
  cambia el plan. Cancelada: no se cargan líneas. Ticket en estado terminal: no se entrega,
  consume, retira ni revierte (`ticket_already_closed`, como las mediciones); hay que reabrirlo
  con motivo. El cobro de lo usado no se bloquea.
- **«Devolver» pasó a llamarse «Quitar»** y se explica como corrección de una captura antes de
  firmar; su semántica (`releaseFromInstallation`) no cambió. No sirve para devolver material
  gastado ni se usa para permitir cancelaciones.
- **Cobrar:** se reutilizan los dos selectores existentes y se añade «Cobrar» en cada línea. Una
  línea ya agregada no se ofrece dos veces **dentro del mismo formulario**; entre cargos distintos
  sigue sin enlace (**P-70 queda pendiente**).

### Verificación

- 44 pruebas nuevas (`InstallationInventorySelectorTest`, `TicketEquipmentClosedTicketTest`):
  aislamiento entre tenants, permisos del catálogo, planificación sin movimientos, consumo sin
  doble descuento, cobro sin movimientos, bloqueos y registros antiguos.
- Suite SQLite local: en este equipo Windows App Control bloquea `php_openssl`, `php_fileinfo` y
  `php_curl` (en Herd y en el PHP de WinGet), y 415 pruebas caen por eso. Se comparó contra
  `origin/main` en un worktree limpio: **el mismo conjunto exacto de 415 falla allí**, y el resto
  pasa en ambos (1666 → 1710 pruebas). PostgreSQL y las suites afectadas por esas extensiones
  quedan para CI.
- Flujo visual: páginas reales montadas con una API simulada (datos ficticios, sin backend ni
  base) y capturadas con Edge headless, porque sin `openssl` el backend no puede servir la sesión.

### Fuera de alcance, anotado

- **P-70** (doble cobro entre cargos) sigue pendiente.
- **P-71**: `CustomerDeletionService` borra las órdenes del cliente con un borrado masivo, que no
  dispara la guarda del modelo y arrastra sus líneas.
- **P-72**: `CustomerInstallations.vue` no está montado en ninguna página; se actualizó igual.
- La entrega B: conciliación, devoluciones parciales y correcciones auditadas después de la firma.

## 84. Unidad concreta por serial: el reporte no era una regresión, era falta de claridad — 2026-09-30

**Reporte del cliente:** «veo cantidades o disponibilidad del modelo, pero necesito asignar una LDF
concreta por serial». Amarres y RJ45 por unidades, cable por su unidad de medida. Había que
mantener los dos flujos: no convertir los serializados en cantidades ni quitar su selector.

### Reproducción (antes de cambiar nada)

Con datos ficticios sobre `origin/main` (`1afa072`, ya con la entrega A): un modelo «LDF» por serial
con cinco unidades de serial distinto (tres del técnico, dos en bodega), amarres por `und` y cable
por `m`. Se probó agendar/editar, registrar en la orden, entregar en el ticket y cobrar.

- El **uso ya era por unidad**: `/equipment/available` devuelve una fila por unidad con serial y
  MAC, y `POST /equipment` con `device_id` guarda **esa** unidad (línea y kardex con su serial).
  Serial y consumibles convivían en la misma orden y el mismo ticket, y cobrar no movía inventario.
- **No hubo regresión.** Lo que el cliente describe coincide con el **plan**, que por diseño es
  por modelo: al agendar se ve «LDF — 4 disponibles» y en el detalle «previsto 1, usado 0». Nada
  decía que el serial se elige después, y la cifra era la de **toda la empresa**, no la del técnico.
- Agravante de claridad: el plan remitía a «Agregar equipo con serial», pero ese selector **se
  ocultaba** si el usuario no tenía ninguna unidad a mano (p. ej. todas en bodega).

Otras causas posibles quedaron **sin verificar** (no se miraron datos reales): que el modelo del
cliente esté creado «por cantidad» o que el técnico no tenga LDF asignadas.

### Qué se cambió (sólo interfaz; lógica de inventario y permisos intactos)

1. **Plan** (`InstallationPlanEditor.vue`): la cifra dice «en la empresa» y cada línea «Para
   planificar: N en la empresa»; los serializados explican que la unidad concreta se elige al
   registrar la entrega.
2. **Previsto frente a usado** (`InstallationDetail.vue`): debajo de cada producto, lo que **tú**
   tienes a tu alcance para registrar (de la misma respuesta de `/available`, que ya viene
   filtrada por fuentes autorizadas). En serializados, **«Elegir serial»** fija el filtro de
   modelo y lleva al selector; **no registra**.
3. **Selector de unidades** (`SerialDevicePicker.vue`, compartido por orden y ticket): modelo ·
   serial · MAC con «sin informar» en lo que falte, filtro por modelo, búsqueda por serial o MAC
   sin separadores ni mayúsculas, y **registro con botón aparte**. Antes el `<select>` registraba
   al cambiar de opción. Vacío, no se oculta: explica el motivo y el siguiente paso sin nombrar
   unidades ni custodios que el usuario no puede consultar.
4. **Líneas registradas**: muestran serial y MAC (antes sólo el serial dentro de la etiqueta).

Pruebas permanentes nuevas: `tests/Feature/Inventory/SerializedUnitsAndConsumablesTest.php`
(8): unidad exacta por `device_id` en orden y ticket (línea y kardex con ese serial, las demás
unidades intactas), serializado rechazado por la vía de cantidad, serial + amarres + cable en la
misma orden y el mismo ticket con saldos exactos y cobro sin movimientos, lista con serial/MAC
sólo de fuentes accesibles, y unidad de bodega registrada sólo por quien administra inventario.

### Verificación visual

En este equipo ya cargan openssl/fileinfo, así que se recorrió con el **backend real**: servidor
local en 127.0.0.1, base SQLite desechable con datos ficticios, build con `VITE_API_URL` vacío y
Edge sin interfaz con todo host no local bloqueado. Técnico: plan con «a tu alcance», «Elegir
serial» de un modelo sin unidades (vacío explicado), búsqueda «c302» → una unidad → «Agregar»
(única escritura: `device_id` 2), amarres y cable con «Preparar»; en el ticket, búsqueda por MAC →
«Entregar» (`device_id` 3) más cable y amarres. Administrador: cobro de las líneas en la cartera y
en un cargo del ticket. En la base: líneas con esos `device_id` y seriales, 6 movimientos antes y
después de cobrar, saldos exactos. `artisan serve` no sirvió para esto: el proceso hijo sólo hereda
`APP_ENV` y cargaba `.env.testing`; se usó `php -S` con las variables.

### Fuera de esta rama

- **P-74**: una orden de prospecto (sin cliente) deja la unidad «instalada» sin cliente.
  Documentado, **no corregido** aquí.
- **P-75**: detalles de interfaz previos (desborde de la cabecera a 390 px, fila «Retirar» del
  ticket, texto del aviso al agregar material en el ticket).

## 85. El feed partner se callaba justo lo que un AAA externo necesita saber — 2026-09-30

**Origen:** dos rondas de preguntas de CNO (2026-09-27 y 2026-09-30) antes de activar su
router piloto. Su integración AAA es *fail-closed*: si no puede demostrar que tiene el estado
completo y vigente, no aplica la decisión. Al contestar punto por punto contra el código
aparecieron huecos reales, y dos de ellos contradecían lo que ya les habíamos dicho. Tarjetas
KAN-111 a KAN-116; contrato OpenAPI 1.0.0 → **1.1.0** (todo aditivo).

### Lo que estaba mal

1. **El cursor podía saltarse eventos (KAN-112).** `partner_events.id` sale de la secuencia al
   INSERTAR, y el evento se inserta dentro de la transacción del cambio. Si A toma el id 100 y
   B el 101 y B confirma primero, quien lee en ese instante avanza a 101 y no ve nunca el 100.
   Parecía teórico hasta que se vio que Laravel Excel envuelve `CustomersUpdateImport` en una
   sola transacción (`config/excel.php`, `transactions.handler = db`): minutos de eventos ya
   numerados e invisibles. Les habíamos dicho que `since = next_since` no se saltaba nada.
2. **La carga masiva de clientes no emitía `SERVICE_CREATED` (KAN-111).** Desde el fix del 504,
   `CustomersSheetImport::flush()` inserta con `insert()` en bloque, que no pasa por el
   observer. El comentario del observer y la trampa #45 del manual afirmaban lo contrario.
3. **Cinco cambios no generaban evento ni movían `revision` (KAN-113, KAN-114):** la baja
   física del cliente (borrado real, 404 sin lápida), el cambio de `router_id`, el cambio de IP
   o de usuario PPPoE, activar/desactivar RADIUS en un router (cambia
   `managed_by_external_aaa` de todos sus clientes sin tocar sus filas) y `is_enabled` cuando
   cambia solo.
4. **Los listados paginados por OFFSET saltaban filas (KAN-115).** Con borrado físico, eliminar
   una fila anterior a la página actual corre todo un lugar; la fila que se salta no cambió, así
   que tampoco la recupera el feed.
5. **El contrato decía cosas falsas o no decía nada (KAN-116):** que `is_enabled` no se mueve
   con el corte (se mueve desde que el auto-corte registra la intención en la ficha); nada sobre
   que los listados no son una foto atómica, ni que `updated_since` no sirve para decisiones de
   acceso (mira `users.updated_at` y `user_services.updated_at`, que no se mueven al cortar).

### Decisiones

- **Bandeja de salida con publicación en serie.** El insert se queda en la transacción de
  negocio (atomicidad) y se agrega `seq`, que `PartnerEventSequencer` asigna **después** del
  commit: lock consultivo en PostgreSQL, sólo filas confirmadas, un único
  `UPDATE ... SET seq = id + desplazamiento` por encima del máximo publicado. El rango se acota
  por abajo con el `id` mínimo pendiente, o una fila de id menor que confirme entre el SELECT y
  el UPDATE recibiría un `seq` por debajo de lo publicado. Hacia afuera `seq` es `event_id`,
  `revision` y `next_since`; el `id` no sale.
- **Se publica al leer.** Los tres controladores que leen el feed o la revisión llaman al
  secuenciador antes de consultar. No depende del planificador (que en producción ya falló una
  vez sin avisar) ni de la cola (sin worker). Sin pendientes cuesta una consulta por índice.
- **Descartado:** escribir el evento en `afterCommit` (pierde "al menos una vez" si el proceso
  cae entre el commit y el insert) y filtrar por `xid`/`pg_snapshot_xmin` (sólo PostgreSQL, y
  obligaba a cambiar el cursor del contrato).
- **Compatibilidad:** la migración publica lo existente con `seq = id`. Ningún cursor ni
  revisión guardados por un integrador cambió de sentido.
- **`CUSTOMER_DELETED` a nivel cliente, en `deleted` del perfil.** `CustomerDeletionService`
  borra el perfil antes que el usuario, así que en ese instante el tenant y los servicios todavía
  existen. Los servicios caen por cascada sin observer: un evento con la lista de `service_ids`,
  el router y su modo AAA. Es la lápida: el recurso ya no existe y el evento trae lo necesario
  para revocar sin consultar.
- **`ROUTER_CHANGED` lleva `from`**: el recurso sólo muestra el router nuevo y el integrador
  necesita el anterior para revocar en ese NAS sin guardar estado propio. El cambio de modo
  RADIUS emite el mismo tipo con `from` = `to`, un evento por cliente en inserciones por bloque.
- **`NETWORK_CHANGED` sin valores:** `partner_events` no se poda, y la IP no tiene por qué
  quedar en ese log. El consumidor re-consulta, igual que con `CUSTOMER_UPDATED`.
- **`after_id` además de `page`**, no en su lugar: quien ya pagina por página sigue igual.
  Mezclarlos responde 422.
- Filtro `router_id` en `/services`, que sólo existía en `/customers`: un AAA sincroniza por NAS.

### Verificación

- `PartnerFeedCoverageTest` (16 pruebas): un evento que confirma después de uno más nuevo
  llega igual; `event_id` estable entre lecturas; la revisión sigue al último publicado; la
  carga masiva publica un `SERVICE_CREATED` por cliente y sólo al tenant dueño; la baja deja
  lápida con servicios y router; los cambios de router, red, modo RADIUS e `is_enabled`; el
  barrido por `after_id` no pierde filas al borrar una anterior.
- `PartnerOpenApiContractTest` compara ahora también el enum `EventType` del YAML con
  `PartnerEvent::TYPES`, en los dos sentidos.
- **Trampa de las pruebas:** el guard cachea la llave de la petición anterior. Una llamada con
  la llave del tenant B dentro del mismo test se resolvía como la A y parecía una fuga entre
  tenants. `forgetGuards()` antes de cada petición, como ya hacen otras suites.
- La importación inserta usuarios con `role_id = 3` fijo (el rol global «Cliente» de
  producción), mientras el alta del panel usa `Role::idByName('Cliente')`. En la base de pruebas
  el rol no existe y la importación fallaba por clave foránea; la prueba lo crea.

### Despliegue

**Migrar antes de desplegar** (`migrate:both`): el código nuevo consulta `seq` y sin la
columna la API partner responde 500. La migración es un `ALTER` + un `UPDATE` sobre una tabla
pequeña.

### Fuera de alcance, anotado

- KAN-117 (`is_enabled` y `service_status` pueden divergir en datos viejos), KAN-118 (índice
  único de IP por router) y KAN-119 (limpieza del router anterior al mudar un cliente) siguen
  abiertas.
- No se construyó retención de eventos. Compromiso con CNO: si se introduce, con aviso previo y
  error explícito de cursor expirado.

## 86. Mudar un cliente de router dejaba al cliente en el router viejo — 2026-09-30

**Origen:** las mismas preguntas de CNO de la § 85, del lado de los datos de red. Tarjetas
KAN-117, KAN-118 y KAN-119; pendientes P-77, P-78 y P-79.

### KAN-119 — limpieza del router anterior

`CustomerProfileController::update()` aprovisiona en el router nuevo y no toca el viejo (no
había una sola lectura de `getOriginal('router_id')` en `app/`). Si el router anterior lo
gestionaba ISPWatch, allí quedaban la cola, el secret o el usuario HotSpot, el lease/ARP y la
entrada en `ISPWATCH_SUSPENDIDOS`: el cliente podía seguir navegando por el equipo viejo y la IP
quedaba ocupada si después se le asignaba a otro. La carga masiva de actualización dejaba el
mismo residuo.

- `CustomerRouterMoveObserver` encola `PurgeCustomerFromPreviousRouterJob` cuando cambia
  `router_id`, `afterCommit`, con la identidad **original** (la que el cliente tenía en el
  router viejo, aunque la misma edición cambie IP o PPPoE). Observer y no controlador: las dos
  puertas dejaban el mismo residuo.
- El job reutiliza `CustomerDeprovisionManager::purge()`, el barrido que ya usaba el borrado de
  clientes. Vuelve a mirar el router al ejecutarse (pudo pasar a RADIUS) y **omite cualquier
  dato que hoy use otro cliente de ese router**: el barrido borra por IP, usuario y MAC, y un
  intercambio en la misma carga masiva se llevaría la configuración del otro.
- El resultado, éxito o fallo, queda en la bitácora de Auditoría del panel. Un router viejo sin
  limpiar no puede ser silencioso.
- En cola y no en el request: cada viaje al CORE cuesta ~15 s. Producción tiene worker
  (`queue:work` en el despliegue), el mismo que ya ejecuta `ProvisionCustomerJob`.
- `CustomerDeletionService::purgeRouter()` ahora salta los routers RADIUS. Antes, borrar un
  cliente del router lógico del piloto (RADIUS, credenciales de relleno) intentaba SSH, esperaba
  el timeout y reportaba un error falso.

### KAN-118 — IP única por router en la base

La regla la validaban `store()`, `update()` y la carga masiva, pero sólo en la aplicación. Índice
parcial `customer_profile_ip_user_router_unique`, espejo del de PPPoE de 2026-07-17: mismo
pre-chequeo que aborta listando los duplicados en vez de fallar con el error crudo. Qué cliente
cambia de IP es decisión del ISP, no de la migración.

**Antes de `migrate:both`** hay que correr en `public` la consulta de duplicados de la propia
migración. Si hay filas, la migración se detiene ahí y las migraciones posteriores no corren.

### KAN-117 — señales de acceso

La tarjeta suponía que el auto-corte cortaba en la RB sin pasar a `suspendido` a un cliente con
`status = false`. **No pasa**: `getEligibleCustomers()` sólo toma `status = true`. El riesgo real
son los datos anteriores a `service_status`:

- `status = false` con `service_status` en `activo`/`gratis`: ISPWatch lo tiene por cortado y el
  reconciliador lo re-corta en la RB, pero un AAA que sólo mire `service_status` le da acceso;
- `status = true` con `retirado`/`cancelado`: el auto-corte lo tomaba y lo pasaba a
  `suspendido`, o sea lo revivía como cliente en mora. **Corregido**: quedan fuera del corte.

`customers:audit-access-flags` cuenta los tres casos con `COUNT(*)` real (las estimaciones de
`pg_stat` ya dieron falsos positivos) y con `--list` los enumera. No corrige nada: qué valor
manda en cada caso lo decide el ISP. Mientras tanto, desde la § 85 el feed avisa cuando
`is_enabled` cambia solo, y a CNO se le recomendó exigir las dos señales.

### Verificación

`NetworkIntegrityTest` (9 pruebas) y un caso nuevo en `AutoCutoffTest`: índice (mismo router
rechaza, otro router y sin IP no), encolado con identidad original, no encola con router RADIUS
o sin credenciales, no borra lo que usa otro cliente, fallo visible en Auditoría, borrado sin
SSH en router RADIUS, y la auditoría cuenta sin modificar.

### Pendiente

- Correr `customers:audit-access-flags` en `public` y decidir la corrección (KAN-117).
- Correr en `public` la consulta de duplicados de IP antes de migrar (KAN-118).

## 87. El manual de la integración AAA, al día con lo desplegado — 2026-10-01

Tras desplegar las §§ 85 y 86 (PR #296 y #298) el Centro de Ayuda decía cosas que ya no eran
ciertas: que en un router RADIUS la IP del cliente es obligatoria (no lo es: ISPWatch no la
usa) y que el listado de cambios sólo trae cortes, reconexiones y cambios de plan. Le faltaba
además lo que el equipo técnico de CNO pidió por escrito: qué campo decide el acceso, qué
garantiza el feed y cómo sincronizar sin perder nada. CNO es un tenant de ISPWatch, así que el
Centro de Ayuda es el canal por el que lo lee.

- **Artículo nuevo** en *Integraciones y API*: «Guía técnica para integradores AAA:
  sincronizar sin perder cambios». Mismo contenido que el contrato OpenAPI 1.1.0, para quien
  no lee YAML.
- **Corregidos**: «RADIUS (AAA): cuando otro sistema gestiona la red» (IP opcional, mover y
  eliminar clientes, tipo de corte, qué avisa el feed), «Qué ve cada permiso de la llave» y
  «Probar la API» (`after_id`).
- **Auditoría de señales de acceso en producción** (KAN-117):
  `customers:audit-access-flags` dio 0 fichas desalineadas en los tres casos. P-77 resuelta.

### Cómo llega a producción sin pisar lo editado

`2026_10_01_100000_update_help_center_integracion_aaa` reescribe cada artículo **sólo si su
texto sigue siendo exactamente el que publicó la migración anterior**, comparando la huella md5
(con los saltos de línea normalizados). Se calcularon las huellas de todas las versiones
históricas de cada artículo en git: cada uno tuvo una sola. Si un superadmin lo editó desde el
panel, la huella no coincide y su versión se respeta. Es más estricto que el criterio de la
migración de RADIUS (`NOT LIKE '%RADIUS%'`), que sólo servía porque buscaba un término que el
texto viejo no tenía.

La prueba usa como fixture el texto exacto publicado el 2026-09-22
(`tests/Fixtures/help_center/radius_aaa_2026-09-22.html`) y verifica su huella: sin eso, la
prueba no distinguiría "sin editar" de "editado".

## 88. Mensualidades faltantes y pagos convertidos en saldo a favor — 2026-10-01

**Incidente urgente, abierto.** Reporte: clientes sin la factura del periodo esperado, algunos
con el pago ya registrado como saldo a favor. Uno de ellos tiene activada «No enviar
notificaciones de factura»; los otros, configuración normal. Esta entrada registra lo que se
pudo establecer **sin datos de producción**: no hubo acceso autorizado de sólo lectura, y el
conector de base de datos disponible no es de sólo lectura, así que no se usó.

### Lo que se descartó en el código

**«No enviar notificaciones» NO excluye de la generación en `main`.** `notify_invoice` sólo
se consulta en `notifyInvoiceCreated()`, después de crear la factura, y en los recordatorios.
La corrida filtra por `exclude_from_billing`, que es la otra casilla («No facturar a este
cliente»). Se reprodujo de punta a punta con datos ficticios —cliente silenciado más
`generateMonthlyInvoices()`— y la factura sale, sin aviso.

La prueba que decía cubrir esto (`the_monthly_invoice_is_still_generated_for_a_silenced_customer`)
**no ejecutaba la corrida**: creaba la factura a mano y comprobaba que existiera. El caso
nunca estuvo probado de verdad; ahora sí.

Si en producción ese cliente no tiene factura, la causa es otra, o producción corre una
versión distinta de `main`. Las dos cosas se resuelven con datos, no con código.

### Lo que sí se encontró y se corrigió

**La mensualidad no era atómica ni exclusiva.** `createMonthlyInvoiceFor()` eran escrituras
sueltas —factura, ítem, arrastre, adicionales, saldo a favor— precedidas de un «¿ya existe?»
que cada llamador hacía por su cuenta y sin bloqueo. Dos ejecuciones a la vez sobre el mismo
cliente emitían **dos mensualidades y aplicaban el saldo a favor dos veces**. Probado: con el
`BillingService` de `main`, el segundo escritor crea la segunda factura.

Arreglo: una sola puerta, `BillingService::withMonthlyInvoiceLock()`. Abre una transacción,
bloquea la fila de `customer_profile` (que es además donde vive `credit_balance`) y vuelve a
buscar la mensualidad del mes **dentro** del bloqueo. Quien llega segundo sale con
`MonthlyInvoiceAlreadyExists` y lo trata como «ya estaba hecha», no como fallo. El aviso al
cliente sale con `DB::afterCommit`: después del commit, nunca de una factura que se deshizo.

### Todos los caminos que crean una mensualidad (revisión del 2026-10-01)

La primera versión de esta entrada decía «cuatro caminos». Estaba incompleta: había un quinto
fuera de la puerta, y hay dos manuales que no entran. Inventario completo, por
`Invoice::create` en `app/`:

| Camino | Disparadores | ¿Bloqueo + comprobación? |
|---|---|---|
| `generateMonthlyInvoices()` | scheduler horario, `POST /billing/run-monthly`, `billing:simulate` | Sí, vía `createMonthlyInvoiceFor()` |
| `retryFailedInvoice()` | `billing:retry-failed` | Sí, ídem |
| `issueFirstInvoiceOnSignup()` | alta de cliente, `billing:first-invoice` | Sí, ídem |
| `applyMissingInvoicePlan()` | `billing:missing-invoices --apply` | Sí, ídem, y bajo el bloqueo del lote |
| `billing:generate-tenant` | manual | **Ahora sí**: escribe dentro de `withMonthlyInvoiceLock()` con su cálculo de siempre. Antes no; probado que duplicaba a un cliente prorrateado (P-82) |
| `POST /billing/invoices` (manual, `monthly` por defecto) | operador | **No** (P-86) |
| Cargo adicional con tipo `monthly` | operador | **No** (P-86) |

**Por lo tanto la unicidad no es global**: cubre todos los caminos automáticos, el comando
one-off y la reparación, pero no una mensualidad creada a mano. Cerrar eso cambia una regla de
facturación —hoy el operador puede emitirla— y queda fuera de este incidente.

**Prueba de concurrencia real.** `MonthlyInvoiceConcurrencyPostgresTest` lanza dos procesos
del sistema operativo con sus propias conexiones. A bloquea al cliente y tarda; B, mientras
tanto, entra por `createMonthlyInvoiceFor`, por `billing:generate-monthly`, por
`billing:generate-tenant` o por `billing:missing-invoices --apply`. B tiene que esperar,
terminar después que A y no duplicar. Sin el bloqueo, B no espera y emite la segunda.

Sólo corre en el job de PostgreSQL del CI (en SQLite se omite) y **todavía no se ha
ejecutado**: aquí no hay PostgreSQL, y el job corre al abrir el PR. No usa `RefreshDatabase`,
porque los hijos tienen que ver datos confirmados, y borra entero su tenant al terminar.

### Herramienta de diagnóstico y reparación

`php artisan billing:missing-invoices --tenant=<id> --period=YYYY-MM`. Por defecto **no
escribe nada**. Pasa a cada cliente del tenant por las mismas puertas que la corrida
(`BillingService::explainMonthlyInvoice()`) y dice si la mensualidad falta, existe (o está
anulada), o no le corresponde y por qué. Para cada faltante muestra el total, el saldo a
favor antes, el que se aplicaría, el saldo de la factura y el crédito restante, y si se
avisaría. Imprime un `plan-hash` (`App\Billing\MissingInvoicePlan`).

**El hash no deja aplicar un plan obsoleto.** Con `--apply`,
`BillingService::applyMissingInvoicePlan()`:

1. bloquea a todos los clientes nombrados;
2. los vuelve a evaluar bajo el bloqueo y recalcula la huella;
3. si cambió algo, lanza `MissingInvoicePlanChanged` y deshace el lote entero.

La huella cubre:

- cliente, router y período;
- emisión, vencimiento e inicio y fin del período;
- plan, arrastre, adicionales y total;
- saldo a favor antes, aplicado y después;
- saldo de la factura y aviso.

Incluye la fecha de emisión a propósito: un plan aprobado otro día no se aplica. Además, tras
emitir cada factura se comprueba que su total y su saldo cuadren con lo aprobado.

Probado:

- un pago posterior a la aprobación aborta el lote entero, también para el cliente que no
  cambió;
- un cambio de precio aborta;
- un día distinto aborta;
- un lote deshecho no envía avisos.

Deja el motivo en la nota de la factura, el origen `console` en `audit_logs` y una línea
`[BILLING-REPAIR]` con la huella en el log.

### Recuperación: anular no es un rollback

Prueba dedicada: `voiding_a_repaired_invoice_returns_credit_and_later_payments_but_not_everything`.

Anular una factura reparada:

- **devuelve** el saldo a favor que consumió, como movimiento `adjusted`, y conserva el
  `applied` original;
- **devuelve** el arrastre a pendiente;
- **también suelta los pagos posteriores** aplicados a esa factura y los convierte en saldo a
  favor. Deshace más de lo que hizo la reparación.

**No** deshace:

- el número consumido;
- el aviso ya enviado;
- lo que la integración del ISP ya leyó por `/invoices` de la API partner;
- los servicios adicionales del mes, que siguen contando como cobrados (P-85);
- la cobertura del mes, que queda «cubierto» por la anulada.

La tabla completa está en el runbook.

### Lo que el sistema no registra (y limita el diagnóstico)

- `notify_invoice` **no se audita**: la bitácora de dinero registra `exclude_from_billing`,
  `service_status` y `service_id`, pero no esa casilla. No hay forma de saber desde la base
  cuándo se activó.
- El latido del scheduler vive en **caché**: no deja rastro histórico de las ejecuciones. La
  evidencia de que la corrida pasó por un router es indirecta: las mensualidades que sí emitió
  a sus demás clientes, y los logs de la aplicación.
- La aplicación corre en **UTC**: la hora de creación del router se interpreta en UTC.

### Causas posibles, sin atribuir

No se atribuye ninguna a un caso sin datos:

- mensualidad anulada (la corrida no la repone);
- router sin día de creación (P-28);
- tope de mora;
- servicio no activo o plan de cortesía;
- mes suprimido por un borrado;
- política de primera factura;
- casilla «No facturar» marcada en lugar de «No enviar notificaciones»;
- fecha: en modo vencido, la factura de septiembre sale en octubre.

### Pendiente

El incidente **no está resuelto**. Alcance confirmado: tenant 19, período 2026-09. Falta:

1. resolver los IDs exactos dentro del tenant 19;
2. que alguien autorizado ejecute las consultas de sólo lectura del runbook;
3. desplegar esta corrección, si se quiere la simulación exacta;
4. aprobar el plan;
5. aplicarlo;
6. conciliar.

> **Actualización 2026-10-02 — cerrado en el § 89.** El alcance de arriba estaba mal: los
> cuatro registros reportados tienen su mensualidad de septiembre (pagada). Lo que faltaba era
> **octubre**, y la causa no estaba en ninguna regla de facturación sino en el planificador. La
> corrida del 2-oct ya emitió todas las faltantes y aplicó solos los saldos a favor; no hubo que
> reparar nada con `billing:missing-invoices`.

---

## 89. La facturación de octubre salió un día tarde: un candado de 24 horas que nadie soltó — 2026-10-02

**Cierra el incidente del § 88.** Diagnóstico con consultas de sólo lectura sobre `public`
(transacción `READ ONLY`). Se citan `user_id`, no nombres.

### Lo que dicen los datos

- Los cuatro registros reportados son del **tenant 19** (`user_id` 834, 990, 1019 y 1069;
  routers 57 y 58). Tienen julio, agosto y septiembre pagados. Les faltaba **octubre**.
- Los routers 57 y 58 facturan el **día 1 a las 09:00 UTC**; el 59, el día 1 a las 08:30.
- **1-oct, 09:00:04 → 09:02:27 UTC:** la corrida emitió 82 mensualidades, todas del router 59, y
  se detuvo a mitad de ese router. Los routers 57 y 58 no se llegaron a recorrer. Ninguna fila en
  `billing_action_logs`: no hubo un fallo por cliente.
- **Nada más en todo el 1-oct** (sólo una factura manual a las 22:50).
- **2-oct, 09:00:16 → 09:12:05 UTC:** 677 mensualidades (40 del router 59, 66 del 57, 571 del
  58). **Veinticuatro horas exactas** después del arranque de la corrida anterior.
- Estado al cerrar: **760 de 760** clientes facturables de los routers 57–59 con su mensualidad
  de octubre, sin duplicados.
- De los 11 pagos registrados el 1-oct, 8 quedaron como saldo a favor porque el cliente aún no
  tenía factura (`customer_credits` tipo `earned`). La corrida del 2-oct los **aplicó sola** a la
  mensualidad nueva (`applied` con `to_invoice_id`) y esas facturas están `paid`. Es el caso del
  990, el de «No enviar notificaciones»: pago #3003 → saldo 60.000 → aplicado a la 00003073.
  `notify_invoice` no tuvo nada que ver.

### La causa

`withoutOverlapping()` sin argumento deja el candado **1440 minutos**. Vive en `cache_locks`
(`CACHE_STORE=database`) y sólo se suelta cuando la tarea **termina**. El planificador corre de
fondo dentro del `worker` (§ 48.10), que se recicla **cada hora** por `--max-time=3600` y en cada
despliegue. Si el reciclaje cae durante una corrida, el proceso muere con el candado tomado, y
cada tick siguiente se **salta en silencio** —`withoutOverlapping` es un `skip`, no un error—
hasta que el candado vence al día siguiente.

La evidencia:

- el corte a las 09:02:27, a mitad de un router, sin excepción registrada;
- ningún reintento a las 10:00, ni en el resto del día;
- la reanudación justo al vencer las 24 h;
- **el mismo patrón en Tocaima** (tenant 16, factura el día 3 a las 14:00). Septiembre no salió
  el 3. El 4 a las 14:00 salieron 114 y la corrida se cortó a las 14:07. El 5 a las 14:00
  salieron las 88 restantes;
- **en vivo, al consultarlo**: `cache_locks` tenía tomado el candado de `traffic:collect` desde
  el 1-oct 21:05 UTC hasta el 2-oct 21:05. La clave `schedule-ea70055e…` es el sha1 de
  `*/5 * * * *php artisan traffic:collect`. Una tarea de cada cinco minutos llevaba 16 horas sin
  correr.

**Lo que se descarta:** una excepción no capturada. El proceso padre (`schedule:run`) sobrevive
a la muerte del hijo y llama a `finish()`, que suelta el candado. La corrida de las 10:00 habría
reintentado.

**Lo que no se puede probar desde la base:** el reinicio exacto del contenedor a las 09:02. Eso
está en los logs de App Platform.

**Cuánto expone:** en un tick ocioso, la corrida dura segundos. El día de facturación dura
~12 minutos, porque los avisos de WhatsApp salen en línea. Con un reciclaje por hora, eso da
**una probabilidad del orden de 1 en 5** de perder el día.

### Por qué nadie se enteró

- **`/health` y el latido** siguieron en verde. `system:heartbeat` no lleva candado (a
  propósito, ver `routes/console.php`): el planificador estaba vivo; era la tarea la que se
  saltaba.
- **`billing:verify-monthly` (06:00 UTC) no podía alertar.** Combinaba la hora de creación con
  la fecha de **hoy**. A las 06:00, un router que factura después de las 05:00 salía `pending`
  **todos los días**, también el día siguiente al fallo. En producción todos facturan entre las
  08:00 y las 14:00: el detector estaba ciego para **todos** los routers. `billing:verify-cuts`
  (07:00) tenía el mismo error con `cut_time`.
- El failover (`billing:retry-failed`) sólo ve fallos **por cliente**: no tenía nada que
  reintentar.

### El arreglo

1. **`routes/console.php`:** cada `withoutOverlapping` lleva un vencimiento **menor que su
   intervalo**:
   - `generate-monthly`: 55;
   - `send-reminders`: 55;
   - `vpn:verify-tunnels`: 25;
   - `traffic:collect`: 4.

   Una corrida muerta cuesta como mucho un tick. Si una corrida legítima pasara del vencimiento
   y la siguiente arrancara encima, no duplica mensualidades: cada una se escribe bajo el
   bloqueo por cliente del § 88.
2. **`auditMonthlyBilling()` y `auditAutomaticCuts()`:** la hora se aplica sobre el **día** de
   creación o de corte. El día mismo, el comportamiento no cambia. A partir del día siguiente,
   el atraso ya es visible a las 06:00 y a las 07:00.
3. **`ScheduledTaskLockExpiryTest`:**
   - fija la invariante para **toda** tarea, también las que se agenden en el futuro: falla si
     alguien usa `withoutOverlapping()` sin vencimiento;
   - reproduce el incidente sobre el almacén `database`: el candado de una corrida muerta a las
     09:00 ya no bloquea el tick de las 10:00.

   Además, una prueba nueva en `BillingEventTimeTest` y dos en `VerifyAutomaticCutsTest` cubren
   el día siguiente. Las nuevas fallan sin el arreglo y pasan con él.

   **Trampa del job de PostgreSQL.** La primera versión de la prueba pedía el candado dos veces.
   `DatabaseLock::acquire()` hace un INSERT y, si la clave ya existe, un UPDATE. En PostgreSQL,
   el INSERT que choca **aborta la transacción** con la que `RefreshDatabase` envuelve cada
   prueba, y el UPDATE revienta con `25P02`. En SQLite no pasa: allí pasó en verde y el CI la
   tumbó. La prueba ahora lee el vencimiento guardado en `cache_locks`, que es lo que falló en
   producción. En producción no hay transacción envolvente, y la toma del candado vencido funciona:
   así arrancó la corrida del 2-oct. **Regla: en pruebas, no volver a pedir un candado de
   base que ya está tomado.**

### Lo que no se hizo

- **No se emitió ni se tocó ninguna factura.** No faltaba ninguna, y `billing:missing-invoices`
  no se aplicó.
- **No se borró a mano el candado de `traffic:collect`:** sería una escritura en producción.
  Vence solo el 2-oct a las 21:05 UTC, y los que se tomen después del despliegue duran 4 minutos.
- **No se separó el planificador del `worker`** (P-PROC-1). Bajaría la frecuencia de los
  asesinatos, pero cada despliegue lo seguiría matando. Por eso el arreglo va en el candado.
- **No se cambió la compuerta horaria de la corrida** en los días siguientes al de creación
  (P-88).
- El router 52 («PRUEBA OFICINA», 6 clientes) no tiene día de creación y **nunca** factura. Es
  P-28. Se deja como está: es una oficina de prueba.

### Pendiente

- **Desplegar antes del 3-oct a las 14:00 UTC**, cuando factura Tocaima.
- Tras desplegar, comprobar que `billing:verify-monthly` devuelve `ok` para todos los routers.

## 94. La vista previa avisa de las celdas de tabla que dompdf puede recortar (KAN-60, P-8) — 2026-10-05

> Numeración: las §§ 90 a 93 (#302, KAN-53, KAN-102 y KAN-96) todavía no están en main.

### El problema

dompdf no parte una celda de tabla entre páginas. Si un `<td>` no cabe, lo empuja entero a la
página siguiente y **descarta en silencio** lo que sobra. Medido en un contrato real, se
perdían ~1.800 caracteres de texto legal (P-8). El sanitizer no puede corregirlo solo, porque
para saber si una celda desborda hay que renderizar. El manual ya advertía la regla, pero el
tenant no tenía cómo enterarse sin comparar el PDF carácter por carácter.

### Lo que se hizo

- `TemplateDiagnostics::inspectLongTableCells()` carga el borrador crudo con `DOMDocument`
  (con el mismo prefijo `<?xml encoding="UTF-8">` del sanitizer, y restaurando el estado de
  `libxml_use_internal_errors`). Mide el texto visible de cada `<td>`/`<th>`, con los
  espacios colapsados, contando caracteres y no bytes, e incluyendo las tablas anidadas. Por
  encima de `LONG_TABLE_CELL_CHARS = 2500` emite `kind: long_table_cell` por
  `X-Template-Warnings`.
  - Reporta como máximo 2 celdas, la más larga primero.
  - `token` es el inicio del texto de la celda, para encontrarla en el editor.
  - Se ordena justo después de `needs_advanced_mode`, porque es texto que desaparece sin dejar
    hueco.
- **Umbral:** una página A4 a 10-11 pt lleva unos 4.500-5.000 caracteres a todo lo ancho, y la
  mitad en una columna de media página. Es una heurística y no mide el desborde real. Se
  prefirió avisar de más.
- **Frontend:** `warningToken()` ya no envuelve ese token en `{{ }}`, porque no es un marcador.

### Lo que no se hizo

- No se toca el render ni se convierten tablas a `<div>`.
- La causa de raíz sigue abierta: es P-15 (cambiar de motor de PDF).

### Pruebas

`TemplateDiagnosticsTest` (7 casos nuevos):

- celda larga detectada;
- celdas cortas y texto largo fuera de una tabla, sin aviso;
- caracteres frente a bytes (1.300 «á»);
- tabla anidada;
- tope de 2 con orden por longitud;
- documento completo en modo avanzado;
- prioridad frente a un marcador con error.

`DocumentTemplateControllerTest` comprueba que la cabecera de la vista previa trae el aviso con
la forma `{kind, token, label, message}`.

## 95. El 403 de allowlist dice desde qué IP llegó la petición (KAN-39, P-37) — 2026-10-05

> Numeración: las §§ 90 a 94 (#302, KAN-53, KAN-102, KAN-96 y KAN-60) todavía no están en main.

### El problema

Una llave usada desde una IP no autorizada recibía `{"error":"ip_not_allowed","message":"…"}`
sin decir **qué** IP había llegado. El remedio documentado, «consulta `/ping`», no servía:
`/ping` pasa por `EnsureApiKeyRequest`, y con la IP mal también responde 403. Todo terminaba en
una llamada telefónica y en una llave nueva.

### Lo que se hizo

- `EnsureApiKeyRequest::deny()` admite un cuarto elemento con campos extra para el cuerpo del
  error. Solo `ip_not_allowed` lo usa, con `your_ip = $request->realIp()`: la misma IP que
  se comparó contra la allowlist y que queda en la bitácora.
- No es una fuga: el integrador ya conoce su propia IP de salida, y el cuerpo no revela la
  allowlist ni nada del ISP.
- **Contrato:** OpenAPI `1.2.0`, con nota en la cabecera de versión. `your_ip` queda en el
  esquema `Error` y en el ejemplo del 403. Es un cambio aditivo: `error` y `message` no
  cambian.
- **Remedio documentado:** el panel (`TenantApiKeysSection.vue`), MANUAL_USUARIO y
  API_REFERENCE ya no mandan a `/ping` cuando la IP está mal. Mandan al `your_ip` del propio
  rechazo, o a *Ver peticiones*.

### Lo que no se hizo

- **Allowlist editable con auditoría:** es una decisión de producto. Queda abierta en P-37.
- El artículo del Centro de Ayuda sobre la API no se tocó: su consejo («mira *Ver peticiones*»)
  sigue siendo correcto. Así se evita una migración de datos por un matiz.

### Pruebas

`ApiKeySecurityTest`, 3 casos nuevos:

- `/ping` desde una IP no autorizada devuelve exactamente `error`, `message` y `your_ip`;
- la allowlist vacía también trae `your_ip`;
- los otros rechazos (401 por llave revocada, 405 por verbo) no lo llevan.

Sin el arreglo fallan las dos primeras.

## 96. Un tenant operador de llaves inexistente ya no desaparece en silencio (KAN-38, P-35, parcial) — 2026-10-05

> Numeración: las §§ 90 a 95 (#302, KAN-53, KAN-102, KAN-96, KAN-60 y KAN-39) todavía no están
> en main.

### El problema

En producción, `API_KEYS_OPERATOR_TENANT_ID` no está definida, así que vale `1`, y el tenant 1
no existe. La emisión centralizada de llaves (`ApiClientController`, la pestaña del operador)
es inalcanzable. Pero no falla: `is_api_key_operator` nunca es `true`, la pestaña no se dibuja
y aparece la de auto-servicio. Un id inexistente y uno válido se veían igual.

### Lo que se hizo (punto 2 de la tarjeta)

- `App\Support\ApiKeyOperator::configurationIssue()` devuelve el motivo si el id es ≤ 0 o si
  el tenant no existe (`withoutGlobalScopes`), y `null` si todo está bien.
- `AuthController` (login y `/auth/me`) envía `api_key_operator_issue` **solo** a usuarios
  `is_superadmin`. A los demás, `null`: la configuración de la plataforma no es asunto de un ISP.
- `Settings.vue` muestra un aviso ámbar sobre las pestañas cuando el campo viene lleno.

### Lo que NO se hizo, y queda pendiente de aprobación

- **Punto 1:** definir `API_KEYS_OPERATOR_TENANT_ID` (la tarjeta sugiere el 17) y redesplegar.
  Es configuración de producción.
- `API_KEYS_SELF_SERVICE_NOTIFY_EMAIL` sigue sin definir.
- No se cambió el valor por defecto `1` del config: hacerlo sin definir la variable no arregla
  nada, y cambia el comportamiento en desarrollo.

### Hallazgo: deriva de esquema

`users.is_superadmin` existe en producción, pero ninguna migración la crea. En el esquema de
pruebas no está. Las pruebas nuevas la fijan en memoria. Queda anotado en P-35 que hace falta
una migración idempotente.

### Pruebas

`tests/Feature/ApiKeys/ApiKeyOperatorVisibilityTest.php` (6 casos):

- tenant inexistente, id 0 y tenant real;
- el superadmin recibe el motivo en `/auth/me`;
- un usuario normal recibe `null`;
- con el operador bien configurado, el superadmin no recibe aviso e `is_api_key_operator` es
  `true`.

## 97. Las credenciales del router ya no salen en la API (KAN-45, P-2) — 2026-10-05

> Numeración: las §§ 90 a 96 todavía no están en main (#302, KAN-53, 102, 96, 60, 39 y 38).

### El problema

`Router` no tenía `$hidden`. Por eso `password_rb`, `vpn_password` y también
`wg_private_key` (la clave privada del túnel WireGuard con el CORE, que no estaba en la tarjeta)
viajaban en `GET /api/routers/{id}` y en las respuestas de alta y edición. Además,
`VpnService::verifyConnection()` devolvía `password_rb` explícitamente. Esas credenciales dan
SSH/API a equipos de red del ISP.

La causa era el formulario: `RouterEdit.vue` prellenaba la contraseña con lo que devolvía la API
y la reenviaba al guardar. Ocultarla sin más habría borrado la credencial en la primera edición.

### Lo que se hizo, en este orden

1. **Formulario:** el campo arranca vacío, con el placeholder «Déjalo en blanco para conservar
   la actual» cuando `has_password_rb` es verdadero, y `password_rb` **solo** se agrega al
   payload si se escribió algo. Tras verificar la VPN ya no lee la contraseña de la respuesta.
2. **Modelo:** `$hidden = [password_rb, vpn_password, wg_private_key]` y `$appends =
   [has_password_rb]`. El servidor sigue leyendo los valores igual: `$hidden` solo afecta a la
   serialización.
3. **`VpnService::verifyConnection()`** deja de devolver `password_rb`.

### Lo que la tarjeta suponía y no era cierto

«El controlador ya ignora el campo si llega vacío.» No es así: `ConvertEmptyStringsToNull` lo
convierte en `null`, y `sometimes|required` responde 422. Por eso el arreglo es **omitir** el
campo, no mandarlo vacío. No se tocó la validación, para no chocar con KAN-102, donde un `null`
en RADIUS significa «vaciar».

### Pruebas

`tests/Feature/Router/RouterCredentialsHiddenTest.php` (6 casos):

- detalle con `has_password_rb`, listado, alta y edición, sin ningún secreto ni su clave;
- editar sin contraseña conserva las dos guardadas;
- escribir una nueva la reemplaza;
- el servidor sigue leyendo los valores.

Sin el arreglo fallan 3. Las demás, como la del listado, ya pasaban y quedan como regresión.
**`verifyConnection()` no tiene prueba automática**, porque instancia `MikroTikSshService` con
`new` y no se puede simular sin reestructurarla. El cambio es una línea borrada del array de
respuesta.

## 98. KAN-44 ya estaba resuelto: solo quedaban dos textos obsoletos (P-1) — 2026-10-05

La tarjeta pedía un permiso `delete_clients` para el borrado de cliente. Ya existía con el
nombre `delete_customers`:

- `Permissions::DELETE_CUSTOMERS`;
- la migración `2026_08_31_000001`, que lo da **solo** a los roles admin;
- la ruta `DELETE /api/customers/{customer}`;
- las pruebas en `CustomerDeletionControlsTest` y `ApiAuthorizationTest`.

Se descartó a propósito darlo también a `staff`, como sugería la recomendación original: el
borrado arrastra facturas y pagos (P-43).

Seguían diciendo lo contrario la entrada P-1 de MEJORAS y un comentario de `routes/api.php`
(«no existe un permiso `delete_clients`… se apoya en `edit_internet_service`»). Ese texto
generó la tarjeta. Se corrigieron los dos. No hay cambio de código ni pruebas nuevas.

## 100. «Estado del Sistema» deja de ser un adorno (KAN-68, P-33) — 2026-10-05

> Numeración: las §§ 90 a 99 todavía no están en main.

### El problema

En Configuración → Sistema, el punto verde «Operativo» era texto fijo. Habría dicho lo mismo
con el planificador caído, que es justo la falla que dejó un mes sin facturas.

### Lo que se hizo

- `GET /api/system/status` (`SettingsController::status`), para cualquier usuario autenticado.
  Lee el latido de `system:heartbeat` con la **misma** clave y el **mismo** umbral que
  `HealthController::checkScheduler()`.
  - Devuelve `ok`, `stale`, `never` o `not_expected`, más los segundos sin latir.
  - No se tocó `HealthController`, para no arriesgar `/health`. Duplicar cinco líneas que
    leen la misma configuración se consideró aceptable.
- **Endpoint aparte de `/system/version` a propósito:** el frontend consulta la versión con
  frecuencia para detectar bundles viejos (KAN-101), y no hace falta cargarle este estado.
- **Recuadro:** verde «Operativo», ámbar «Revisar» con cuántos minutos lleva sin correr, o
  gris «Sin datos» / «No aplica». Si el endpoint falla, **nunca** dice «Operativo».
- **Umbral:** el de `/health` (5 min), no las 2 h que sugería la tarjeta. Si el recuadro y el
  centinela externo usaran umbrales distintos, se contradirían. A cambio, el recuadro se puede
  ver ámbar unos minutos durante un despliegue, y así lo dice el manual.

### Pruebas

`tests/Feature/SystemStatusTest.php` (6 casos):

- `ok`, `stale` (con los segundos), `never` y `not_expected`;
- exige sesión;
- la plantilla ya no tiene el «Operativo» fijo junto al punto verde.
## 93. Las fotos de sectorial ya no son públicas ni se pierden en cada despliegue (KAN-96, P-40) — 2026-10-05

> Numeración: las §§ 90 (#302), 91 (KAN-53) y 92 (KAN-102) todavía no están en main.

### El problema

`SectorialPhoto::getUrlAttribute()` devolvía `asset('storage/…')`, y la subida iba al disco
`public`. Es el patrón que los adjuntos de ticket ya habían retirado:

- **404:** el despliegue no ejecuta `storage:link`.
- **Pérdida:** el disco de App Platform es efímero y se vacía en cada despliegue.
- **Fuga:** mientras el archivo existía, cualquiera que adivinara la ruta lo leía sin sesión.

### Lo que se hizo

Se siguió el patrón de `SupportTicketAttachmentController`:

- La subida va al disco `s3`. Como ese disco tiene `throw => false`, una subida fallida
  devuelve 502 y no crea una fila huérfana.
- `url` apunta a `GET /api/sectorials/{sectorial}/photos/{photo}`, con el mismo permiso que el
  listado (`view_sectorials` o `view_support`):
  - el sectorial se busca en el tenant de quien pide; si es de otro ISP, 404;
  - la foto se busca **dentro** de ese sectorial;
  - se busca el archivo primero en `s3` y después en `public` (filas antiguas en desarrollo);
    si no está, 404 con mensaje;
  - la lista blanca de tipos en línea contiene solo las cuatro imágenes; el resto va como
    descarga `octet-stream`;
  - las cabeceras son `Cache-Control: private, no-store` y `nosniff`.
- El borrado elimina el archivo de los dos discos.
- El frontend no cambia: `<img :src="p.url">` envía la cookie de sesión de Sanctum, porque la
  petición es al mismo origen.

### Lo que no se hizo

- **No se recuperan las fotos antiguas:** se fueron con el contenedor.
- **Los logos de tenant siguen en `public`.** Es el último uso de escritura de ese disco y tiene
  el mismo fallo. Queda anotado bajo P-40 en MEJORAS como tarjeta pendiente, junto con la
  decisión `storage:link` frente a prohibir `public`, que es un cambio de despliegue que
  requiere aprobación.

### Pruebas

`tests/Feature/Sectorial/SectorialPhotoDeliveryTest.php` (11 casos):

- subida a `s3` con `url` autenticada;
- entrega en línea con sus cabeceras;
- acceso con `view_support`;
- negativos: sin sesión (401), sin permiso (403), otro ISP (404), foto ajena colgada de un
  sectorial propio (404), `text/html` servido como descarga;
- respaldo al disco `public`;
- archivo perdido (404 con mensaje);
- el borrado quita el archivo de `s3`.

Sin el arreglo fallan las 11. Una trampa de las pruebas: `CheckPermission` deja pasar a
`role_id = 1`. En una base nueva, el primer `Role::create` recibe ese id, así que el `setUp`
lo ocupa antes con un rol administrador. Sin eso, la prueba «sin permiso» daba 200.

## 105. Alternar una capa del mapa ya no saca al usuario de donde estaba mirando (KAN-78, P-25) — 2026-10-05

> Numeración: las §§ 90 a 104 todavía no están en main.

### El problema

Un único `watch([filteredCustomers, layers])` llamaba a `applyLayers()`, que siempre terminaba
en `fitBounds`. Encender «Zonas de cobertura» para mirar una antena devolvía la cámara al
encuadre de todo el tenant.

### Lo que se hizo

- `applyLayers({ refit })`: el `fitBounds` solo ocurre con `refit` en verdadero.
- Hay dos vigilantes:
  - `filteredCustomers` reencuadra;
  - `layers` redibuja con `refit: false`.
- La carga inicial (`initMap`) sigue reencuadrando.
- Las banderas del buscador (`suppressNextFit`, `locateGuardUntil`) se mantienen. Para las
  capas ya no son necesarias, pero siguen cubriendo el vuelo hacia un cliente.

### Pendiente

Punto 2 de P-25: al cambiar un filtro, los `bounds` incluyen cobertura y nodos visibles que el
filtro no acota.

### Pruebas

`tests/Feature/Ui/CustomerMapRefitTest.php` (4 casos) son guardas sobre la fuente, porque la
suite no tiene navegador. Comprueban los dos vigilantes con su `refit`, que ya no existe el
vigilante conjunto, y que el `fitBounds` depende de `refit`. Sin el cambio fallan los cuatro.
**El comportamiento en el navegador no se probó**: no hay un entorno con Google Maps.

## 91. Reconciliar reconexiones: el cliente que pagó ya no queda bloqueado en silencio (KAN-53, P-29) — 2026-10-05

> Numeración: la § 90 la usa el PR #302 (corrida mensual resiliente), que aún no está en main.

### El problema

Desde el § 43, cuando un cliente paga y el router no confirma la reconexión, la BD se corrige
igual (`status = true`). Así `billing:reconcile-suspensions` no lo vuelve a cortar. A cambio, el
cliente queda **activo en el panel y bloqueado en el equipo**. Solo lo delataban la fila
`UNSUSPEND/failed` de Acciones masivas y el aviso rojo del cajero, y los dos dependían de que
alguien mirara. Nada lo reintentaba solo.

### Lo que se hizo

- `OverdueSuspensionService::reconcileReconnections()`, espejo de `reconcileSuspensions()`, y
  el comando `billing:reconcile-reconnections` (`--router`, `--dry-run`, `--force`), agendado
  **cada hora** justo después del reconciliador de cortes.
- **Candidato:** `customer_profile.status = true`, con router, y cuya **última** fila en
  `suspension_action_logs`, de **cualquier** acción, es un `UNSUSPEND` sin éxito. Se mira la
  última de cualquier acción a propósito: si después hubo un `SUSPEND`, el cliente se volvió a
  cortar, y reabrirlo desharía ese corte.
- **El intento** pasa por `BillingService::attemptReconnection()`, el mismo camino del pago y
  del reintento manual por cliente. Hereda el preflight, el candado `reconnect-customer-{id}` y
  el desenlace estampado en la fila. La alerta de la ficha se apaga sola cuando el equipo
  confirma.
- **Se omiten:**
  - los routers RADIUS: ahí ISPWatch ordena y no ejecuta, y contarlos sería un falso positivo;
  - las fichas que se contradicen (`status = true` con `service_status` en
    `suspendido`/`retirado`/`cancelado`);
  - las filas en backoff y las agotadas (`MAX_ATTEMPTS`). Las dos se pueden forzar con
    `--force`;
  - las filas `pending` de menos de 15 minutos: son un intento **en curso**, porque `openLogFor`
    las deja así antes de escribir en la RB. Esto no se salta ni con `--force`.

### Decisiones

- **Sin tabla ni migración nuevas.** El backoff y los intentos los lleva la misma fila, a través
  de `RouterProvisioningService::openLogFor()`/`markLogFailed()`.
- **Si el preflight frena el intento** (router inactivo, sin credenciales), no se suma ningún
  intento: el equipo no se tocó. El reconciliador lo vuelve a mirar cada hora sin costo, y en
  cuanto alguien arregla la ficha reconecta solo.
- **Sin `withoutOverlapping`**, igual que `reconcile-suspensions`: el candado por cliente ya
  impide dos escrituras sobre el mismo servicio.

### Pruebas

`tests/Feature/Billing/ReconcileReconnectionsTest.php` (13 casos):

- reintento con éxito, con la alerta apagada;
- equipo que sigue sin responder;
- `pending` abandonada;
- casos negativos: un nuevo corte posterior, una reconexión posterior exitosa, un cliente
  suspendido en la BD, una ficha que se contradice, backoff, agotados (que `--force` sí
  reintenta), un intento en curso aun con `--force`, RADIUS y `--dry-run`;
- aislamiento por tenant;
- el comando y su expresión de agenda.

Suite completa en SQLite: verde. PostgreSQL: pendiente del CI del PR, porque no hay motor local.

### Despliegue

No hay migración. Al desplegar, la primera corrida horaria reintentará **todas** las
reconexiones abiertas con backoff vencido. Conviene correr antes
`php artisan billing:reconcile-reconnections --dry-run` para ver cuántas son.

## 102. El script de provisión abre ICMP solo desde la red de gestión (KAN-56, P-26) — 2026-10-05

> Numeración: las §§ 90 a 101 todavía no están en main.

### El problema

La regla `ISPWatch-CORE-MGMT` solo aceptaba TCP (22, 8291, 8728). Un equipo con *drop* por
defecto en `input` quedaba administrable pero mudo al ping, y `OverlayReachabilityProbe` se
quedaba en `silent` justo donde más falta hacía saber si filtra ICMP o si no hay nadie.

### Lo que se hizo

`generateL2tpScript()` y `generateWireguardScript()` añaden una segunda regla con el mismo
comentario:

`/ip firewall filter add chain=input action=accept protocol=icmp src-address={$mgmtNet} comment="ISPWatch-CORE-MGMT" place-before=0`

- Está acotada a la red de gestión y no expone nada a internet.
- El `remove [find comment="ISPWatch-CORE-MGMT"]` que ya precedía a la regla TCP borra las
  dos, así que re-aplicar el script es idempotente.

### Lo que no se hizo

No se re-aplicó el script en la flota y no se programó una pasada. Siguiendo la
recomendación, la regla llega a cada router la próxima vez que se le aplique el script por
otro motivo.

### Pruebas

`VpnScriptTest`, 2 casos nuevos:

- en el script L2TP generado: la regla ICMP con `src-address`, ningún ICMP sin origen, y el
  `remove` antes de las dos reglas;
- una guarda sobre el código fuente que exige la regla en los **dos** generadores. El de
  WireGuard no se puede generar en pruebas: instancia `WireguardManager`, que habla con el
  CORE.

Sin el arreglo, las dos fallan.

## 103. Trinquete de frontera de MikroTik para los controladores (KAN-16, parcial) — 2026-10-05

> Numeración: las §§ 90 a 102 todavía no están en main.

### El problema

KAN-16 pide un test de arquitectura que impida a un controlador usar la capa de red de
MikroTik. Pero la fachada que debería ser el único camino (paso 1 de la secuencia) no existe.
Hoy tres controladores llaman directamente a esa capa:

- `RouterController`: `MikroTikSshService`, `RouterEndpointResolver` y `SshTunnelManager`;
- `PlanController`: `MikroTikSshService` y `RouterEndpointResolver`;
- `CustomerProfileController`: `MikroTikSshService`.

Un test con la regla completa fallaría desde el primer día.

### Lo que se hizo

`tests/Unit/Architecture/MikroTikBoundaryTest.php` funciona como un **trinquete**:

- La deuda medida queda en `BASELINE` y se tolera.
- Cualquier referencia nueva a `App\Services\MikroTik\*` o a `MikroTikSshService` desde
  `app/Http/Controllers` hace fallar el test, con el controlador y la clase en el mensaje.
  Eso incluye otro controlador u otra clase en uno de los tres.
- Si una entrada de `BASELINE` deja de usarse, el test también falla y pide borrarla. La
  lista solo puede encoger.
- Un tercer caso comprueba que el patrón reconoce las dos formas de nombrar la clase: con
  `use` y con el nombre completo en línea.

Se comprobó a mano que, al inyectar `use App\Services\MikroTik\QueueManager;` en
`CustomerProfileController`, el test falla y nombra la violación.

### Lo que no se hizo

Faltan dos de las tres reglas de la tarjeta, porque sin fachada ni módulos definidos no hay
contra qué medirlas:

- que ningún módulo importe las clases internas de otro;
- que nadie hable con un RouterBoard fuera de `Services/MikroTik/`. Hoy `MikroTikSshService`
  vive fuera de esa carpeta y lo usan siete servicios, tres comandos y un job.

No se agregó Pest ni Deptrac: el test es PHPUnit puro, sin dependencias nuevas.

## 104. El seeder del Centro de Ayuda deja de borrar lo escrito desde la UI (KAN-75, P-12) — 2026-10-05

> Numeración: las §§ 90 a 103 todavía no están en main.

### El problema

`HelpCenterSeeder::run()` empezaba con `HelpArticle::query()->delete()` y
`HelpCategory::query()->delete()`. Al re-sembrar se perdía cualquier artículo creado por un
superadmin desde el editor.

La otra mitad de P-12, que no hubiera un camino sancionado para publicar en producción, ya
estaba resuelta desde el 2026-08-19: las migraciones de datos con huella md5 cumplen esa función.

### Lo que se hizo

- El seeder hace un upsert: `updateOrCreate` de la categoría por `name` y del artículo por
  (`category_id`, `title`), todo dentro de una transacción.
  - Lo que el seeder define se crea o se pone al día.
  - Lo creado desde la UI no se toca.
  - Sembrar dos veces no duplica.
- Se verificó que el contenido actual no repite nombres de categoría ni títulos dentro de una
  categoría: 12 categorías, 49 artículos.

### Límite aceptado

Si se renombra un artículo en el seeder, el viejo se queda, porque ya no se distingue de uno
escrito a mano. Para retirar contenido, el camino es una migración de datos.

### Pruebas

`HelpCenterSeederIdempotencyTest` (3 casos):

- sembrar dos veces no duplica;
- un artículo y una categoría creados en la UI sobreviven;
- el contenido del seeder se pone al día.

Sin el arreglo fallan 2. El de no duplicar ya pasaba, porque borrar y recrear tampoco
duplica. Las 13 pruebas existentes del Centro de Ayuda siguen en verde.

## 107. El portal de pago deja de mostrar un teléfono inventado (KAN-81, parcial) — 2026-10-05

> Numeración: las §§ 90 a 106 todavía no están en main.

### El problema

`payment-portal.blade.php` mostraba «Llamar a Soporte» y «WhatsApp» con `+573001234567` fijo en
el código, igual para todos los ISP. El abonado moroso que quería pagar llamaba a un número que
no era de nadie.

### Lo que se hizo

- Se retiraron los dos enlaces.
- En su lugar, un recuadro remite al teléfono o WhatsApp de la factura o el contrato. No se
  añadió script: la CSP sigue igual.

### Por qué no se usó `tenant.billing_phone`

El portal no tiene tenant. Los routers redirigen al abonado suspendido por `dst-nat` a una única
`PORTAL_IP` de la plataforma, y esa redirección no puede llevar parámetros: en 443 ni siquiera
coincide el TLS. Identificar al ISP exige una decisión:

- una `PORTAL_IP` o un subdominio por tenant;
- un parámetro en los enlaces que el ISP comparte, que expone nombre y teléfono a quien enumere
  ids;
- resolverlo por IP de origen. No es viable detrás de NAT.

Queda en MEJORAS y en la tarjeta.

### Pruebas

`tests/Feature/Ui/PaymentPortalContactTest.php` (2 casos): el portal no contiene el número, ni
`tel:+57`, ni `wa.me/`, y sí muestra la indicación nueva. Sin el arreglo fallan los dos.

## 92. Un router RADIUS ya no obliga a inventar IP, usuario y contraseña (KAN-102, P-RADIUS-4) — 2026-10-05

> Numeración: la § 90 (PR #302) y la § 91 (KAN-53, rama `fix/kan-53-reconciliar-reconexiones`)
> todavía no están en main.

### El problema

CNO quiere dejar en ISPWatch dos routers *lógicos* (facturación electrónica y cuentas de
cobro) sin MikroTik detrás, porque su FreeRADIUS autentica y aprovisiona. El modo RADIUS ya
lo soportaba: `provisionByControlMode()` sale antes de resolver el endpoint. Pero
`StoreRouterRequest`/`UpdateRouterRequest` exigían `ip` (válida), `user_rb`, `password_rb` y
`firmware_version` sin excepción, y en la edición tampoco dejaban **vaciarlos**. Era
justamente el caso de la migración de CNO. El Centro de Ayuda tapaba el síntoma recomendando
«valores de relleno».

### Lo que se hizo

- **Alta:** si el modo normalizado es RADIUS (`normalizedControlMode()`, después de
  `prepareForValidation()`), esos cuatro campos son `nullable`. Una IP que sí venga se sigue
  validando.
- **Edición** (`UpdateRouterRequest::equipmentRule()`): el modo que cuenta es el que el router
  tendrá al terminar. Si el request no toca los flags de modo, cuenta el `radius` guardado.
  - Si queda en RADIUS: `sometimes|nullable`, es decir, se pueden omitir y vaciar.
  - Si **sale** de RADIUS y la base no tiene el dato: `required` en ese mismo request. Sin
    esto, el router volvería a un modo clásico sin con qué operar el equipo.
  - En cualquier otro caso: `sometimes|required`, igual que antes.
- **`status` sigue siendo obligatorio:** `ReconnectionPreflight` lo lee también en RADIUS.
- **Centro de Ayuda:** se corrigió el párrafo en `database/seeders/content/radius_aaa_articles.php`
  y se añadió la migración de datos `2026_10_05_100000_update_help_center_radius_router_fields`.
  Esa migración reescribe el artículo solo si su md5 coincide con el texto anterior, con el
  mismo criterio que `2026_10_01_100000`: lo editado por un superadmin no se pisa.

### Pruebas

- `tests/Feature/Router/RadiusRouterCredentialsTest.php`, 10 casos:
  - alta en RADIUS sin datos y con cadenas vacías;
  - IP inválida en RADIUS;
  - sin RADIUS, las reglas de siempre;
  - `status` obligatorio;
  - paso a RADIUS vaciando;
  - vaciar un router que ya es RADIUS;
  - el router clásico sigue sin poder vaciarse;
  - salida de RADIUS sin datos (422) y con datos (200);
  - el aprovisionamiento en RADIUS sin datos no llama a `RouterEndpointResolver::resolve()`.
- Sin el arreglo, los 5 casos de comportamiento fallan y los 5 de regresión pasan.
- `tests/Feature/HelpCenter/RadiusRouterFieldsHelpMigrationTest.php`: la huella del texto
  anterior, una base nueva sin «relleno», la reescritura de un artículo intacto (incluso con
  `\r\n`) y el respeto de lo editado.

### Despliegue

La migración de datos solo toca `help_articles`. El despliegue de `main` ejecuta `php artisan migrate --force` en el job `migrate`
(`kind: PRE_DEPLOY`) de `.do/deploy.template.yaml`. Si la spec viva coincide con la plantilla
(no está confirmado: KAN-11 sigue abierta), **la migración se aplica sola al mergear**. Por eso
el merge mismo requiere aprobación. Si no llegara a correr, el código funciona igual y solo el Centro de Ayuda sigue diciendo lo viejo.

## 99. Aviso de llaves de API por vencer (KAN-43, P-KEYS-1 punto 4) — 2026-10-05

> Numeración: las §§ 90 a 98 todavía no están en main.

### El problema

El vencimiento obligatorio de 90 días tumba la integración el día que se cumple, y nada lo
anticipaba. Ya hay una llave de CNO con ese vencimiento y sin ninguna alarma.

### Lo que se hizo

- Comando `api-keys:expiring` (`--days=7`, `--dry-run`), agendado a diario a las 08:30.
- **Candidatas:** tokens de `ApiClient` sin revocar, no vencidos, que vencen dentro del
  margen y cuyo cliente está activo.
- **Se omite** la llave de una integración que ya tiene otra viva que dura más allá del
  margen, porque ya rotó.
- **Destinatarios:** `api_clients.contact_email` y `api_keys.self_service.notify_email`, sin
  duplicados ni distinción de mayúsculas.
- **Un aviso por llave:** se marca la columna nueva `personal_access_tokens.expiry_notified_at`
  (migración `2026_10_05_110000`, idempotente). Se prefirió esa marca a una ventana fija de un
  día porque así un día sin planificador no hace perder el aviso.
  - Si no hay destinatario, la llave **no** se marca y queda un warning: el aviso sale cuando
    se configure uno.
  - Si el envío falla, tampoco se marca, y se reintenta al día siguiente.
- `ApiKeyExpiringMail` es un correo de texto. No lleva el token, que el servidor ni conoce, ni
  la allowlist. Se usó un Mailable y no `Mail::raw()`, porque `MailFake::raw()` no registra
  nada y el envío no se podría comprobar.

### Pendiente

- El aviso de llaves que llevan 60 días sin usarse (la otra mitad del punto 4).
- Los puntos 1 a 3 de P-KEYS-1.
- Definir `API_KEYS_SELF_SERVICE_NOTIFY_EMAIL` en producción, que necesita aprobación.

### Pruebas

`tests/Feature/ApiKeys/NotifyExpiringApiKeysTest.php` (9 casos):

- aviso y marca;
- un solo aviso en corridas repetidas;
- destinatarios sin duplicados;
- negativos: llave lejos de vencer, sin vencimiento, vencida, revocada, de un cliente
  desactivado;
- integración ya rotada;
- sin destinatario no marca y avisa cuando aparece uno;
- `--dry-run`;
- el correo no lleva el token ni la allowlist;
- la expresión de agenda.

### Despliegue

El despliegue de `main` ejecuta `php artisan migrate --force` en el job `migrate`
(`kind: PRE_DEPLOY`) de `.do/deploy.template.yaml`. Si la spec viva coincide con la plantilla
(no está confirmado: KAN-11 sigue abierta), **la migración se aplica sola al mergear**. Por eso
el merge mismo requiere aprobación.

**Ojo:** tras desplegar, la primera corrida avisará de **todas**
las llaves vivas que venzan en los próximos 7 días, y eso son correos reales a integradores.
Antes de activarlo conviene ejecutar `php artisan api-keys:expiring --dry-run`.

## 106. La base rechaza borrar un router con clientes (KAN-55, P-FK-1) — 2026-10-05

> Numeración: las §§ 90 a 105 todavía no están en main.

### El problema

`RouterController::destroy()` devolvía 409 si el router tenía clientes vivos. Pero la FK
`customer_profile.router_id → router(id)` era `ON DELETE SET NULL`, así que un
`DELETE FROM router` por SQL directo los dejaba huérfanos, sin que nada lo impidiera.

### Lo que se hizo

- **Controlador:** el camino `force`, que borra un router referenciado solo por bajas, ahora
  ejecuta `UPDATE customer_profile SET router_id = NULL` y luego el `DELETE`, ambos en la misma
  transacción. Ya no depende de la acción de la FK.
- **Migración `2026_10_05_120000`, solo en PostgreSQL:**
  - busca en `pg_constraint` **todas** las FK de `customer_profile(router_id)` hacia `router`.
    El nombre no se supone, porque el esquema de producción tiene deriva;
  - las elimina y crea una sola, `customer_profile_router_id_foreign`, con `ON DELETE RESTRICT`;
  - `down()` vuelve a `SET NULL`;
  - corre dentro de una transacción: si hubiera huérfanos, el `ADD CONSTRAINT` falla y no se
    aplica nada a medias.
- **En SQLite no se toca.** Cambiar una FK obliga a reconstruir la tabla, y eso pondría en
  riesgo los índices parciales de `customer_profile`.

### Decidido en el mismo cambio, sin tocar

- `suspension_action_logs` y `billing_action_logs` siguen en `SET NULL`: son historial.
- `ip_assignment` sigue en `SET NULL`. Con `RESTRICT`, los routers con asignaciones dejarían de
  poder borrarse, porque la aplicación no las limpia.

### Pruebas

`RouterDeletionTest`, 3 casos nuevos:

- `force` suelta a las bajas y borra el router (SQLite y PostgreSQL);
- **solo en PostgreSQL:** un `DELETE` directo con un cliente vinculado se rechaza. Va dentro de
  un savepoint para no repetir la trampa 25P02;
- **solo en PostgreSQL:** queda exactamente una FK, con `confdeltype = 'r'`.

En SQLite se omiten los dos de PostgreSQL. **Su validación depende del job de PostgreSQL del
CI.**

### Despliegue

La migración cambia el esquema de producción. El despliegue de `main` ejecuta `php artisan migrate --force` en el job `migrate`
(`kind: PRE_DEPLOY`) de `.do/deploy.template.yaml`. Si la spec viva coincide con la plantilla
(no está confirmado: KAN-11 sigue abierta), **la migración se aplica sola al mergear**. Por eso
el merge mismo requiere aprobación. La comprobación de huérfanos tiene que
correrse **antes de mergear**:

`SELECT count(*) FROM customer_profile cp LEFT JOIN router r ON r.id = cp.router_id WHERE cp.router_id IS NOT NULL AND r.id IS NULL;`

Si el resultado no es 0, la migración falla, y no hace nada.

## 108. Las descargas del panel ya no retienen el archivo en memoria (KAN-52, P-9 de Finanzas, punto 3) — 2026-10-05

> Numeración: las §§ 90 a 107 todavía no están en main.

### El problema

El patrón «`createObjectURL`, crear un `<a>`, `click()` y olvidarlo» estaba copiado en 13
sitios. Casi ninguno llamaba a `revokeObjectURL`, y algunos ni quitaban el `<a>` del DOM: cada
PDF o plantilla descargada quedaba en memoria hasta recargar la página.

### Lo que se hizo

- **9 sitios migrados a `downloadBlob()` de `@/utils/download`**, cada uno con su MIME. Hacía
  falta indicarlo: la utilidad usa `text/csv` por defecto, y antes el blob iba sin tipo.
  - Facturas en PDF: `CustomerBilling`, `InvoiceDetail` e `InvoicesList`.
  - Plantillas Excel de importación: `CustomersUpdateSection`, `ImportSection` e
    `InventoryImportSection`.
  - Exportaciones CSV de `Routers`, `Sectorial` y `Staff`.
- **La vista previa de plantillas** (`DocumentTemplatesSection`) abre el PDF en otra pestaña,
  así que no puede revocar en el acto. Revoca a los 60 s.
- `ErrorsModal` y `Customers` ya limpiaban: no se tocaron.
- **Guarda:** `tests/Feature/Ui/BlobDownloadLeakTest.php`. Solo los archivos de su lista pueden
  crear object URLs, y todo el que lo haga debe revocarlos. Sin la migración fallan las dos
  pruebas.

### Pendiente

- Punto 1: búsqueda sin índice aprovechable (`pg_trgm`).
- Punto 2: adoptar o borrar `SearchBar`, `StatusBadge` y `LoadingSkeleton`.

### Verificación

`npm run build` OK. Las descargas no se probaron en un navegador.

## 101. Auditoría de documentos sin archivo en S3 (KAN-62, P-9, parcial) — 2026-10-05

> Numeración: las §§ 90 a 100 todavía no están en main.

### El problema

Hasta el 29-jul-2026 los documentos de cliente se guardaban en el disco `public`, que es
efímero, y en cada despliegue los bytes se iban. `file_path` usa la misma convención antes y
después del paso a S3. Por eso una fila perdida y una buena se ven idénticas, y el enlace de la
perdida devuelve un error del proveedor.

### Lo que se hizo

`documents:audit-storage` (`--tenant`, `--show`) es **de solo lectura**. Recorre
`customer_documents` por lotes y pregunta a S3 por cada `file_path`. Reporta cuatro cosas:

- los encontrados;
- los perdidos;
- de los perdidos, cuáles son **anteriores al 2026-07-29**;
- los **no consultables** (error), que se cuentan aparte: con S3 caído, todo saldría
  «perdido».

Además, avisa en dos casos:

- si hubo errores, el resultado no es concluyente;
- si hay perdidos **posteriores** al paso a S3, eso no lo explica la migración y hay que
  investigarlo.

No toca ninguna fila.

### Lo que no se hizo

- **No se ejecutó contra producción.** Requiere autorización y acceso.
- **Queda por decidir** qué hacer con los perdidos: purgarlos, o marcarlos con una columna
  para que la interfaz los distinga. Elegir entre las dos es decisión de producto.

### Pruebas

`tests/Feature/Documents/AuditCustomerDocumentStorageTest.php` (4 casos):

- recuento de encontrados y perdidos, con la separación anterior/posterior al paso a S3 y el
  aviso de los posteriores;
- no modifica ninguna fila;
- filtro por tenant;
- un error de almacenamiento se cuenta como error, no como perdido, con su aviso.

## 109. Un solo doble de dompdf para toda la suite (KAN-65, P-14) — 2026-10-05

> Numeración: las §§ 90 a 108 todavía no están en main.

### El problema

`Barryvdh\DomPDF\PDF` resuelve su API fluida por `__call()`, así que un `Mockery::mock(PDF::class)`
no conoce `setPaper()` y compañía. El arreglo, `shouldIgnoreMissing(\Mockery::self())`, estaba
copiado en 26 sitios de 8 archivos. La trampa volvía en cuanto alguien escribía un mock nuevo
sin él.

### Lo que se hizo

- `Tests\TestCase::fakePdf()` construye el doble y explica el porqué **una sola vez**.
- Las 26 copias se reemplazaron por `$this->fakePdf()`. Las expectativas propias de cada prueba
  (`stream`, `output`…) siguen declarándose sobre el doble.
- `tests/Unit/Architecture/FakePdfHelperTest.php` falla si algún test vuelve a mockear
  `PDF::class` a mano. Con los archivos viejos, falla.

### Pruebas

Las 109 pruebas afectadas pasan, y la suite completa también. No hay cambios de código de
producción.

## 110. /billing/configs ya no cruza tenants (KAN-121) — 2026-10-06

> Numeración: las §§ 90 a 109 están en PR abiertos (#302 y #303 a #321), todavía fuera de main.

### El problema

Se detectó al revisar el alcance de KAN-45. `Billing` no tiene scope de tenant (P-RLS-2), y
`BillingController` lo consultaba sin acotar en dos endpoints:

- `getBillingConfigs()` hacía `Billing::with(...)->get()`, así que listaba **todos** los ISP.
- `updateBillingConfig()` hacía `Billing::findOrFail($id)`, así que un usuario con
  `view_billing` podía modificar la configuración de **otro** ISP: días de facturación, de corte
  y número de facturas vencidas.

Se reprodujo con una prueba temporal: el `PUT` cruzado respondió 200 y el campo cambió. Las
credenciales de routers ajenos **no** salían, porque `Router` sí tiene scope y la relación llega
vacía. No se revisaron logs de producción, así que **no hay evidencia** de uso indebido.

### Lo que se hizo

`tenantBillingConfigs()` acota las dos consultas a dos casos:

- `tenant_id` igual al de la sesión;
- `tenant_id` NULL, cuando la fila está ligada a un router del propio tenant. Son las filas
  anteriores a que `RouterController` poblara la columna, y siguen en uso.

Una configuración de otro tenant responde 404, igual que un id inexistente. El scope global de
P-RLS-2 sigue pendiente, a la espera de verificar el backfill.

### Pruebas

`tests/Feature/Billing/BillingConfigTenantIsolationTest.php` (4 casos):

- `PUT` sobre una configuración ajena, con tenant y sin tenant, responde 404 y no modifica nada;
- la configuración propia, incluida la fila antigua sin tenant, se sigue modificando;
- el listado trae solo las del tenant.

Sin el arreglo fallan 3. El del uso legítimo pasa en ambos casos, como debe.

## 111. Consumo de materiales por cantidad: precisión, reenvío y sin cable paralelo — 2026-10-10

> Numeración: sigue a § 110; las §§ 90 a 109 siguen en PR abiertos, fuera de main.

**Solicitud:** que equipos y materiales usados en una instalación o ticket salgan del
inventario real, con su unidad, descontando una sola vez, sin un registro manual paralelo.
Caso de aceptación: «Fibra óptica», unidad *metro*, 9830 m de existencia.

### Qué ya estaba (validado, no reconstruido)

Revisado sobre `origin/main` (PR #272, #293, #294, #295; KAN-92 llegó a main por § 78 y el PR
#275 quedó como borrador obsoleto). Probado de punta a punta en una SQLite aislada y en el
navegador, no sólo por CI:

- Serializados: se elige la unidad exacta; marca, modelo, serial y MAC salen del inventario.
- Materiales por cantidad en orden y ticket, con unidad del producto, descontados por
  `InventoryLedger` con `lockForUpdate`, kardex con `installation_id`/`support_ticket_id`.
- Custodia: cada quien toma lo suyo y lo del técnico asignado; bodegas sólo con inventario.
- Tenant: orden, ticket, producto y custodio ajenos responden 404/422.
- Bloqueos de § 83: firmada no cambia, cancelar con consumo no se puede, ticket cerrado no mueve.

### El mensaje de la captura: datos, no código

«No hay materiales… Ningún producto por cantidad tiene saldo registrado» es
`materials_status.code = no_stock`: en ese tenant **ningún** producto *por cantidad* tiene una
fila con saldo positivo en `inventory_balances`. No mira permisos (eso sería `not_accessible`).
El saldo sólo nace de una **entrada** (Entregas y traspasos → Entrada de material, o un
traspaso). Causas posibles, por orden de probabilidad:

1. «Fibra óptica» está en el catálogo pero nunca se registró su entrada: los 9830 m viven fuera
   del sistema (hoja de cálculo, factura del proveedor). Crear el producto no crea existencia.
2. Se creó **por serial** (es el valor por defecto del formulario): entonces no es consumible y
   sus «existencias» serían filas de `inventory_device`, no metros.
3. Hubo saldo y se consumió o traspasó entero.

No se consultó producción (fuera de alcance de la instrucción). Consulta de solo lectura para
confirmarlo, a correr por quien tenga acceso:

```sql
SELECT s.id, s.brand, s.model, s.is_serialized, s.unit,
       (SELECT COALESCE(SUM(b.quantity),0) FROM inventory_balances b WHERE b.stock_id = s.id) AS saldo,
       (SELECT COUNT(*) FROM inventory_device d WHERE d.stock_id = s.id) AS equipos,
       (SELECT COUNT(*) FROM inventory_movements m WHERE m.stock_id = s.id) AS movimientos
FROM inventory_stock s
WHERE s.tenant_id = :tenant AND s.model ILIKE '%fibra%';
```

Si los 9830 m están en bodega y el técnico no administra inventario, **no debe** verlos: el
flujo es entregarle lo que va a usar (bodega → técnico) en Entregas y traspasos, o que quien
administra inventario registre el consumo desde la bodega. No se aflojó esa regla.

### Lo que faltaba y se hizo

- **Precisión por producto** (`inventory_stock.quantity_decimals`, 0–2). Antes `unit` era sólo
  etiqueta y un conector aceptaba 0,37. El ledger la exige en entradas, traspasos y consumos.
  Backfill conservador: 2 por defecto; 0 sólo para unidades de pieza sin fracciones registradas.
  Bajar la precisión con saldos fraccionarios se rechaza.
- **Reenvío**: `client_request_id` único por tenant en `installation_equipment` y
  `ticket_equipment`; `InventoryLedger::once()` devuelve la línea existente (200 + `replayed`) y
  resuelve la carrera por el índice. La pantalla conserva la clave sólo si no hubo respuesta o
  hubo 5xx.
- **Concurrencia de seriales y de «Quitar»**: el equipo y la línea se releen bloqueados dentro de
  la transacción (`assertDeviceStillAt`, `releaseFromInstallation`).
- **«Cable utilizado» deja de ser fuente**: el servidor ignora `sheet.cable_meters` y conserva el
  histórico; la pantalla muestra el resumen calculado de las líneas en metros (P-73). El PDF
  rotula el histórico como «registro manual anterior». «Materiales adicionales» pasa a «Otros
  insumos no inventariados (nota)» y dice que no descuenta.
- **Visibilidad**: Stock muestra precisión y existencia (sólo a quien administra inventario),
  con aviso «Sin entrada» en los por cantidad en 0; el kardex enlaza también el ticket.
- Mensaje de éxito correcto para material (parte de P-75).

### Devolución y anulación (sin cambios de regla)

- Orden: «Quitar» es **corrección de captura antes de firmar** y devuelve a la fuente; firmada,
  no se toca; con consumo no se cancela ni se borra. No hay devolución parcial de material
  gastado: es la conciliación de la entrega B (P-69).
- Ticket: deshacer una línea exige motivo, la deja visible y devuelve a la fuente; cerrado, no se
  mueve. Material consumido **nunca** vuelve solo al inventario.

### Pruebas

- `tests/Feature/Inventory/MaterialConsumptionByQuantityTest.php` (17): fibra 9830 m por la API
  real (alta, entrada, entrega); técnico sin acceso a bodega (no la ve ni la puede forzar);
  120 m en orden y 120,5 m en ticket descontados una vez, con kardex e historial; consumo directo
  de bodega con inventario; más de lo disponible, cero y negativo; enteros vs. decimales en
  orden, ticket y entrega; tres decimales; bajar precisión; otro tenant; reenvío en orden, ticket
  y serial; índice único; hoja sin cable y cable histórico conservado.
- `QuantityDecimalsBackfillTest.php`: el backfill de la migración.
- Suite completa SQLite: 1905 pruebas en verde (8 omitidas preexistentes). PostgreSQL: en CI.
- Navegador (SQLite aislada, `php -S`): técnico sin entrega ve el aviso `not_accessible`; Stock
  muestra «metro · hasta 2 decimales · Existencia 9830»; entrega de 500 m deja la bodega en 9330;
  en la orden 600 m se bloquea con «Disponible en Mis equipos: 500 metro», 120 m se registra y el
  cable calculado dice 120 m con el histórico de 80 m aparte; en el ticket 40,255 se bloquea y
  40,5 se registra (saldo 339,5). Se encontró y corrigió en la misma revisión un `v-else-if` roto
  que mostraba «No hay materiales» con la lista llena.

### Pendiente

- Correr la consulta de arriba en producción y registrar la entrada o la entrega que falte.
- Migraciones `2026_10_10_000001`/`_000002`: se aplican con el despliegue, no a mano.
- P-91 (Entregas sin transacción envolvente) y P-92 (unidades en texto libre).

## 112. «El formulario sólo permite crear equipos con serial»: sí era un fallo de pantalla — 2026-10-11

**Reporte:** un compañero no podía crear un material desde la interfaz. Se pidió comprobar el
alta completa **por pantalla** (sin SQL, seeders ni API), con «Fibra drop», unidad metro, 100 m.

### Qué estaba desplegado

`origin/main` incluye #325. Se descargó el bundle **público** de producción
(`/build/manifest.json` y el chunk de `StockList`, sólo GET): ya trae «¿Cómo se controla este
producto?», «Por cantidad» y «Precisión de la cantidad». No se pudo comprobar desde fuera si las
migraciones de § 111 corrieron (requiere sesión); no se escribió nada en producción.

### Reproducción en `main` (SQLite aislada, navegador, sólo pantalla)

- El selector «por serial / por cantidad» **existe y no está oculto**, pero está en un sitio que
  nada señala: el modal «Nuevo Stock» de *Stock / Modelos*, marcado «Por serial» por defecto.
  Requiere `view_inventory` (como todo el menú Inventarios).
- El menú decía **«Agregar equipo»** (pestaña «Agregar Producto») y abría el formulario de
  dispositivos: sólo serial y MAC. Ese es el formulario del reporte. Peor: listaba también los
  materiales y **los aceptaba**. Guardar «Fibra drop» con un serial creó una fila de
  `inventory_device`; Stock pasó de «100 metro» a **«101 metro»**, y el material seguía sin saldo
  para órdenes y tickets.
- Crear el material en Stock y registrar su entrada (*Entregas y traspasos → Entrada de
  material*, al final de la página) sí funcionaban, pero son dos pasos separados y el segundo no
  estaba enlazado desde el primero.

**Se retira la conclusión de § 111 de que era «sólo un problema de datos».** Había datos sin
entrada, sí, pero la interfaz llevaba al formulario equivocado y ese formulario guardaba datos
inconsistentes. La consulta de § 111 (columna `equipos`) detecta si eso pasó en producción.

### Qué se hizo

- Servidor: `POST/PUT /api/inventory` y la carga masiva rechazan un modelo por cantidad; la
  existencia y los selectores de orden y ticket ignoran filas con serial de un material, y Stock
  las informa (`serial_rows`).
- Pantalla: menú «Agregar equipo con serial» y nuevo **«Agregar material»** (abre el alta ya en
  «Por cantidad», metro, 2 decimales); el formulario de equipos sólo lista modelos por serial y
  explica los dos pasos del material; Stock explica catálogo vs. existencia y cada material tiene
  **«Registrar entrada»**, que abre la entrada con el producto elegido; textos de ayuda con los
  nombres reales del menú; errores de validación legibles al guardar en Stock.
- **Precio:** se documentó lo que ya hace, sin reglas nuevas. Es un precio de catálogo por unidad
  de medida, no un total; se usa como precio congelado de la línea consumida (cobro sugerido =
  cantidad × precio, editable, consumir no factura) y, si el tenant activó el gasto automático,
  como costo de la entrada. Que un mismo número haga de costo y de precio de venta queda como
  P-93.
- La orden muestra cantidades con el mismo formato que el ticket (12,5 y no 12,50).

### Pruebas

- `tests/Feature/Inventory/MaterialCatalogEntryFlowTest.php` (7 casos):
  - alta sin serial;
  - existencia 0 hasta la entrada y 100 después;
  - precio por metro en la línea y en el gasto;
  - entrega y consumo en orden y ticket con su historial;
  - el formulario de equipos rechaza un material;
  - una fila antigua sigue editable, pero no cuenta ni se ofrece;
  - la carga masiva la rechaza;
  - la fuente de las pantallas.
- Suite completa SQLite: 1912 en verde (8 omitidas preexistentes). PostgreSQL: CI.
- Navegador: `tests/Browser/material-por-cantidad.mjs`, 12 pasos, en verde contra una base limpia:
  - bodega creada por Sucursales;
  - «Agregar material» y alta de «Fibra drop»;
  - entrada de 100 m y Stock en 100 metro;
  - el formulario de equipos no ofrece el material;
  - entrega de 30 m al técnico;
  - consumo de 12,5 m en la orden y 7,5 m en el ticket;
  - Stock en 80 metro y Movimientos con la orden y el ticket.

  Base final: bodega 70, técnico 10, ninguna fila con serial, y las cuatro líneas de kardex con su
  orden y su ticket.

### Pendiente

- Producción: correr la consulta de § 111. Si hay filas con serial sobre la fibra, darlas de baja
  y registrar la entrada real de su material.
- P-93 (precio único para costo y venta), P-94 (Entregas sigue listando esas filas viejas).

## 113. Acuerdo de pago en cuotas y asunto del ticket desde un catálogo — 2026-10-11

**Pedido** (usuario, con capturas): (1) que el **asunto** del ticket sea seleccionable, para
poder filtrar el listado, con las opciones administrables «en otro apartado de tickets», y que
al cerrar se pueda corregir; (2) que **«Acuerdo de pago»** de la cartera de instalación permita
dividir la instalación en cuotas, «porque en este momento no hace nada».

Decisiones del usuario (2026-10-11): las cuotas se cobran **de las dos formas, a elección del
asesor** en cada orden; y el asunto es **catálogo + «Otro…»** con texto libre.

### Lo que había

- `customer_installations.payment_agreement` (migración del 2026-06-01) no lo leía nadie. La
  factura de instalación se emitía con `due_date = hoy` por el total menos el abono; al día
  siguiente contaba como vencida para el corte (`OverdueSuspensionService`, `overdue_invoices`).
  Es decir: la casilla no sólo no hacía nada, sino que el cliente con acuerdo quedaba expuesto
  al corte por una deuda pactada.
- `support_ticket.subject` era texto libre. «SIN INTERNET», «sin internet» y «no tiene internet»
  eran tres asuntos. `ticket_category` existe pero es de plataforma (4 filas, contrato de socios).
- El permiso `ticket_manage_catalogs` estaba declarado «aún sin uso» (D-13, delegada en el
  equipo el 2026-09-11) y no lo tenía ningún rol.
- El diagnóstico sólo se podía completar desde *Editar*; el modal de cierre pedía únicamente el
  motivo, aunque los requisitos de cierre son justamente causa confirmada, acción y resultado.

### Diseño de las cuotas: arrastres numerados

No se creó un concepto contable nuevo. La factura de instalación («madre») conserva el detalle
y saca lo financiado por `carried_out`, igual que el faltante de un abono parcial; cada cuota es
una fila de `invoice_carryovers` con `installment_number` / `installment_count` y `payment_id`
NULL. Por eso la ecuación de la factura (C1), la coherencia del arrastre (C13), anular, borrar y
«marcar como no pagada» funcionan sin regla nueva, y las pruebas lo comprueban corriendo
`BooksAuditService` (C1, C2, C3, C4, C13) en cada escenario.

| Modo | Cómo vive la cuota | Quién la cobra |
|---|---|---|
| `monthly` | Fila `pending` | La siguiente mensualidad: **una por acuerdo**, la de número más bajo, en un ítem `installment` |
| `separate` | Fila `applied` a su propia factura (`invoice_type = installation`, sin `installation_id`, `carried_in = monto`) | El cliente, al vencimiento (mes a mes desde `installments_first_due_date`, por defecto +1 mes) |

Piezas:

- `InstallationInstallmentPlanner` (nuevo). `sync()` recibe lo que la madre debe **antes** de
  financiar, deja fijo lo ya cobrado y reparte el resto en pesos enteros (la última cuota lleva
  el resto). «Cobrada» = en `monthly`, ya viajó a una mensualidad; en `separate`, su factura ya
  recibió dinero. Las facturas aparte intactas se reescriben en su sitio (no se gastan números)
  y las sobrantes se anulan con `voidInvoice()`. Lo que no cuadra es 422: menos cuotas que las
  cobradas, cambiar de modo con cuotas cobradas, un saldo por debajo de lo cobrado, o acuerdo
  marcado sin número de cuotas cuando queda saldo.
- `BillingService::chargeablePendingCarryovers()` (nuevo): la selección de qué arrastres cobra
  una mensualidad. La usan `applyPendingCarryoversTo()` y la vista previa de `explainMonthlyInvoice()`;
  si cada una filtrara por su lado, la vista previa del runbook de facturas faltantes mentiría.
- `BillingService::pendingInvoiceCount()` (tope de facturación) ya no cuenta las facturas de
  **instalación que todavía no vencen**. Sin esto, un acuerdo de 3 cuotas aparte alcanzaba el
  tope por defecto (`overdue_invoices` 1 + 2) y el cliente se quedaba **sin mensualidad** en
  silencio — exactamente la clase de fallo de § 88/§ 89. Una factura de instalación normal vence
  el día que se emite, así que la condición sólo deja fuera a las cuotas futuras.
- `CustomerInstallationController::updateBilling()`: la orden y su factura se guardan en **una
  transacción**; antes la orden se actualizaba fuera, y un rechazo del plan la habría dejado a
  medias. Sin acuerdo, los tres campos `installments_*` se guardan en NULL.
- Caja: `GET /billing/customers/{id}/balance` separa `carryover_balance` (faltantes, se cobran
  enteros en la próxima) de `installments_balance` / `installments_pending`. Antes de separarlo,
  un acuerdo de 6 cuotas se habría anunciado como «$X para la próxima factura».

### Dos defectos que aparecieron en el camino (corregidos)

1. **`syncPayment()` ignoraba los faltantes ya arrastrados.** Recalculaba
   `balance_due = total − asignado − saldo a favor`. Si la factura de instalación había recibido
   un abono parcial en Facturación (que la cierra y manda el faltante a la mensualidad), volver a
   guardar la cartera le devolvía ese faltante: se debía en dos facturas y C1 dejaba de cuadrar.
   Ahora resta también los arrastres de abono parcial que salieron de ella.
2. **Guardar la cartera resucitaba una factura anulada.** `upsertInstallationInvoice()` buscaba
   la factura por `installation_id` sin mirar el estado y le reescribía ítems y estado. Con
   cuotas, además, habría colgado un plan de una factura sin efecto (C13). Ahora una anulada no
   se toca y la respuesta lo avisa. Volver a facturar queda como P-97.

Y un tercero, de pantalla: el historial pintaba el **motivo** de una transición
(`transition_note`) como «Cambió el estado: sin definir → sin definir», porque el componente no
tenía caso para ese evento. Se vio en el recorrido de navegador y se corrigió.

`syncPayment()` tiene además un defecto que **no** se corrigió aquí (P-95): toma la primera
asignación de la factura como «el pago de la cartera», así que guardar con valor recibido 0 puede
borrar un abono hecho en Facturación. Cambia cómo se identifica un pago y merece su propia prueba.

### Asunto del ticket

- `ticket_subjects` (por tenant, `name` único por tenant, `sort_order`, `is_active`) y
  `support_ticket.subject_id` (FK SET NULL). **El texto `subject` se conserva**: el servidor le
  copia el nombre del asunto elegido (`SupportTicketController::resolverAsunto()`), la API de
  socios no cambia, y renombrar un asunto no reescribe expedientes. «Otro…» = `subject_id` NULL
  con texto; un cliente que sólo manda texto y lo cambia sobre un ticket con asunto de catálogo lo
  pasa a «Otro». Un asunto desactivado no se puede elegir pero un ticket que ya lo tiene se puede
  volver a guardar.
- `TicketSubjectController` (`/support/subjects`): leer con `ticket_view`, administrar con
  `ticket_manage_catalogs`, que por fin gobierna algo y se reparte a `admin` por la migración
  `2026_10_11_000002` (regla 5: sin backfill el botón no le aparecería a ningún administrador).
  Borrar un asunto en uso —archivados incluidos— es 409: se desactiva.
- Filtro: `?subject_id=<id>` y `?subject_id=other` en el listado y en archivados. El filtro de la
  pantalla usa la lista completa (desactivados incluidos); el desplegable de radicar, sólo los
  vigentes (`subjects` en `/catalogs/ticket`).
- Historial: evento nuevo `subject_changed` con el texto viejo y el nuevo.
- Cierre: el modal de *Proponer cierre / Cerrar / Cierre especial* incluye «Revisa antes de
  cerrar» con `TicketSubjectField` y `TicketDiagnosisFields` precargados; al confirmar guarda lo
  que cambió con el `PUT` de siempre y **después** cierra, porque los requisitos se evalúan sobre
  lo guardado. Los campos que el rol no puede cambiar salen bloqueados (prop nueva `bloqueados`).

Se interpretó «cuando el técnico vaya a cerrar la instalación» como el cierre de la **visita del
ticket**: el asunto y el diagnóstico son del ticket, y la orden de instalación no tiene ninguno de
los dos.

### Pruebas

- `tests/Feature/Support/InstallationInstallmentsTest.php` (17): el acuerdo saca lo financiado y
  deja la factura saldada; no cuenta como vencida; una cuota por mensualidad y en orden; la vista
  previa suma sólo la del mes; caja separa cuotas de arrastre; reparto en pesos enteros;
  re-guardar reparte lo no cobrado; lo cobrado queda fijo; acuerdo sin cuotas → 422 sin dejar la
  orden a medias; acuerdo con todo pagado no exige cuotas; quitar el acuerdo devuelve el saldo;
  facturas aparte con vencimientos; las cuotas futuras no frenan la mensualidad con tope estricto;
  una cuota aparte vencida sí cuenta para el corte; reescritura en su sitio y anulación de la
  sobrante; una cuota pagada bloquea el cambio de modo; no se resucita una anulada.
- `tests/Feature/Support/TicketSubjectCatalogTest.php` (14): permisos, duplicados por mayúsculas,
  aislamiento entre ISP (404), 409 en uso / desactivar / borrar libre, copia del nombre al radicar,
  «Otro», asunto ajeno o desactivado → 422, reclasificar con historial, re-guardar un asunto
  desactivado, texto solo saca del catálogo, `ticket_edit` exigido, filtros `id`/`other`/`all`,
  catálogo ordenado, migración de permiso idempotente y reversible.
- Suite completa SQLite: 1943 en verde (8 omitidas preexistentes). PostgreSQL: CI.
- Navegador, contra un backend **aislado** (SQLite en archivo, `APP_ENV=testing`, sólo
  127.0.0.1; bundle con `ASSET_URL= VITE_API_URL=`, porque el build por defecto toma las URLs de
  `.env.production` y carga los chunks desde producción): login → *Asuntos* (tres altas y el
  duplicado rechazado) → filtro «Otro» → alta con desplegable y «Otro…» → cierre reclasificando a
  «Daño en fibra» con diagnóstico completo (ticket `cerrado`) → acuerdo de 3 cuotas en la
  mensualidad → cambio a facturas aparte (facturas 2, 3 y 4 con vencimientos mes a mes).

### Pendiente

- `php artisan migrate:both` (tres migraciones: `ticket_subjects` + `subject_id`, reparto de
  `ticket_manage_catalogs`, columnas de cuotas). Son aditivas y rápidas; correrlas **antes** de
  desplegar el código, que ya las lee.
- P-95 (pago de la cartera identificado por «la primera asignación»), P-96 (cuotas en la hoja de
  instalación), P-97 (re-facturar una instalación anulada), P-98 (estadísticas por asunto), P-99
  (`TicketDiagnosisFields` y dos cambios en el mismo tick).

## 114. La hoja de instalación sólo registra lo que hay en el inventario — 2026-10-11

**Pedido** (usuario, con captura de la *Hoja técnica de instalación*): «este apartado al instalar
o en un ticket debe desaparecer porque todo debe ir anclado a lo que haya en el inventario».

### Qué había

Debajo de *Equipos y materiales usados* —que sí descuenta del inventario— la hoja seguía teniendo
casillas a mano: cable (ya calculado desde § 111), nivel de señal, marca / modelo / MAC del
módem, serial ONU, «otros insumos no inventariados» y observaciones técnicas. Marca, modelo, MAC y
serial se autocompletaban con el primer equipo cargado, pero eran editables, así que el acta podía
decir un serial y el inventario haber descontado otro. «Otros insumos» era precisamente la puerta
para lo que no estaba en el inventario.

El **ticket no tiene un bloque equivalente**: *Equipos de la visita* ya va 100 % contra el
inventario, y sus textos libres son el relato de la visita (hallazgo, acción, resultado) y la
descripción del cargo, que no describen equipos. No se tocó.

### Decisión

Señal y observaciones no son inventario —una medición y una nota— y no tienen otro sitio donde
guardarse. El usuario eligió **moverlas a la tarjeta *Conexión / Red*** y quitar todo lo demás.

### Qué se hizo

- **Pantalla** (`InstallationDetail.vue`): fuera las casillas y el botón *Guardar hoja*; la tarjeta
  queda con la lista del inventario y una línea con el cable sumado de los materiales en metros
  (calculado, `data-testid=cable-summary`, que usa el recorrido de § 112). Señal y observaciones
  van en *Conexión / Red* y se guardan con *Guardar datos técnicos*. Si una orden anterior tenía
  datos a mano, se muestran en un recuadro **Registro manual anterior**, sólo lectura. Se quitó el
  autocompletado de la hoja con el equipo: el equipo *es* el registro.
- **Servidor** (`CustomerInstallationController`): `LEGACY_SHEET_FIELDS` generaliza lo que § 111
  hizo con `cable_meters`. Esos campos se ignoran si llegan (pantalla vieja en caché, integrador) y
  lo guardado **se conserva**, también cuando la petición no los trae — el guardado reemplaza la
  hoja entera. Sin regla de validación, Laravel descarta esas claves de `sheet`; una petición que
  sólo traía campos retirados llegaba sin `sheet` y reventaba con «Undefined array key»: lo
  destapó la prueba de § 111 y se cubrió con `?? []`.
- **MAC del alta de cliente**: al convertir el prospecto, la MAC del lease DHCP venía de
  `sheet.modem_mac`. Sin la casilla se habría perdido. Ahora `GET /api/prospects/{id}` trae por
  orden `installed_device_mac` (`CustomerInstallation::installedDeviceMac()`: primer equipo con
  serial y MAC de la orden) y `CustomerAdd.vue` lo usa, con `modem_mac` sólo como respaldo de
  órdenes anteriores.
- **Acta**: la MAC del módem sólo salía en la hoja firmada desde la casilla manual. Ahora cada
  equipo del inventario se imprime con serial **y MAC**, en las dos vistas Blade y en
  `{{instalacion.equipos}}`. Va aparte de `InstallationEquipment::label()` porque ese texto es
  también la descripción con que se cobra el equipo, y no se quiere la MAC en la factura. De paso,
  el título «Hoja Técnica» del PDF ya no sale solo con la tabla vacía cuando la hoja sólo tiene
  datos de red.

### Pruebas

- `tests/Feature/Support/InstallationSheetInventoryOnlyTest.php` (6): los campos de equipo se
  ignoran y señal/observaciones se guardan; lo digitado en una orden anterior se conserva aunque
  la petición no lo traiga o lo traiga distinto; la vista previa tampoco los acepta; el prospecto
  trae la MAC del primer equipo **con** MAC; el PDF imprime serial y MAC y no el título vacío; el
  placeholder del acta lleva la MAC.
- Ajustadas: `MaterialConsumptionByQuantityTest` (`materials` también es histórico ahora) e
  `InstallationSheetSignTest` (el borrador de la vista previa usa `signal_level`).
- Suite completa SQLite: 1949 en verde (8 omitidas preexistentes). PostgreSQL: CI.
- Navegador contra el backend aislado de § 113: orden nueva sin casillas de equipo, señal y
  observaciones en *Conexión / Red* y guardadas, la ONU listada con serial y MAC; orden anterior
  con su registro manual en sólo lectura.

### Pendiente

Nada que migrar: `sheet` es JSON y los valores viejos se conservan a propósito.

## 115. Converza corta el panel de ISPWatch de un ISP que no pagó (KAN-126) — 2026-10-13

**Pedido** (tarjeta KAN-126): Converza (Core Brain) ya cobra solo la suscripción de cada ISP y,
si una factura vence, corta el panel de **Converza**. El de ISPWatch no lo puede cortar él: lee
nuestra base en solo lectura. Para eso publica `GET /saas/estado/{ispwatch_tenant_id}` con un
token, y el trabajo de este lado era consultarlo y cerrar el panel.

### Qué se hizo

- **`ConverzaServiceStatus`** (`app/Services/Saas/`): pregunta, interpreta y recuerda. Sólo un
  `"suspended": true` literal corta; sin URL o sin token no se consulta nada.
- **Middleware `saas_active`** (`EnsureSaasServiceActive`), en el **grupo** `auth:sanctum` de
  `routes/api.php` junto a `deny_api_clients`: toda ruta del panel responde **423**
  `{code: service_suspended, message, data}` antes de mirar permisos o validar. Excepciones con
  `withoutMiddleware`: `GET /api/auth/me` y la nueva `GET /api/saas/status`.
- **SPA**: el interceptor de `services/api.js` reconoce el 423 por `code`; `DefaultLayout`
  pregunta el estado al montarse y, si está suspendido, pinta `ServiceSuspendedScreen` (mensaje,
  desde cuándo, *Cómo pagar*, «Ya pagué, comprobar de nuevo», cerrar sesión y el botón de
  WhatsApp de soporte) en vez del sidebar y la página.
- **Variables**: `CONVERZA_URL` y `CONVERZA_SAAS_STATUS_TOKEN` (el mismo valor que
  `BRAIN_SAAS_STATUS_TOKEN` en Converza), más dos opcionales de timeout y store. En la plantilla
  de App Platform, en el servicio web.

### Decisiones

**Falla abierto, también ante un 401.** Un token que no coincide apaga el corte. Se pensó en
cortar ante un 401 —«alguien configuró algo mal»— y se descartó: el error sería nuestro, y lo
pagaría un ISP que está al día. Queda en el log con el código de estado; que nadie lo vea es
P-100.

**Tres tiempos de caché, no uno.** La tarjeta pedía «~5 min». Al día: 5 min. Suspendido:
**1 min**, porque Converza levanta el corte en el acto al registrar el pago y el ISP no debería
esperar cinco minutos para volver a entrar; los suspendidos son pocos, preguntar más seguido no
cuesta. Error: **1 min**, porque sin recordarlo un Converza caído haría esperar el timeout
entero a cada petición del panel. Medido contra un servidor que tarda 10 s: la primera petición
tarda 3,0 s y las siguientes, 4 ms.

**Store `file`, no el de la app.** Producción tiene `CACHE_STORE=database`. El middleware corre
en cada petición del panel: leer el estado de ahí sumaba un viaje a Postgres a todas. El store es
configurable (`CONVERZA_SAAS_STATUS_CACHE_STORE`); en pruebas, `array`. Con una caché que no
responde se deja pasar (log de error): preguntarle a Converza en cada petición sería peor.

**En el grupo, no ruta por ruta.** Mismo argumento que `deny_api_clients`: un endpoint nuevo no
puede quedarse sin corte por olvido. Una prueba recorre todas las rutas y lo fija, y fija que la
API partner no lo lleva.

**423 y no 402 ni 403.** Es el código que ya usa Converza para lo mismo, y el motivo puede ser
`manual`, no sólo cobro. El frontend no confía sólo en el número: mira `code`.

**Quién no se corta.** El cliente final que entra con su usuario (rol `client`, o el rol global
«Cliente» sin código, reconocido por tener ficha): enseñarle la pantalla sería contarle que su
proveedor nos debe. La comprobación de ficha sólo corre si el tenant **sí** está suspendido, para
no sumar una consulta a cada petición. Tampoco el superadministrador (`is_superadmin`).

**Avisos ocultos durante la suspensión.** Las páginas que alcanzan a montarse antes de que
llegue el estado fallan con 423 y cada una mostraría su error encima de la pantalla. `App.vue`
no monta `NotificationHost` mientras dure. Va envuelto en un `<template v-if>` para que
`<NotificationHost />` siga siendo literal: `NotificationLayeringTest` lo busca así, y su
intención (una vez, en la raíz, fuera del `router-view`) sigue intacta.

**Cerrar sesión no necesitó excepción**: el logout de la SPA es sólo del navegador
(`stores/auth.js` borra `userData`), nunca llamó al servidor. Eso es anterior a este trabajo y
queda como P-102.

**El Centro de Ayuda no se tocó**, sólo `MANUAL_USUARIO.md`: durante la suspensión el Centro de
Ayuda queda detrás del corte, así que una entrada ahí no la leería nadie cuando hace falta. La
pantalla se explica sola.

### Consecuencia que conviene saber

Durante la suspensión el ISP **no puede registrar pagos** de sus suscriptores, pero el
planificador **sigue cortando** por mora, como pide la tarjeta. Un suscriptor que paga en
efectivo durante la suspensión queda cortado sin forma de reconectarlo desde ISPWatch hasta que
el ISP pague. Es coherente con «el corte es del panel», pero es una decisión de negocio y no se
tomó aquí: P-101.

### Pruebas

- `tests/Feature/Saas/SaasPanelSuspensionTest.php` (24): 423 con mensaje e instrucciones y el
  token en la cabecera; escrituras cortadas antes de validar; mensaje propio si Converza no manda
  uno; `/auth/me` y `/saas/status` abiertas; al día y `known: false` pasan; un tenant suspendido
  no alcanza a otro; timeout, 401/404/429/500/503 y respuestas que no se entienden (sin
  `suspended`, `"true"` en texto, `1`, HTML) pasan; sin URL o token no se envía nada; caché de
  5 min al día, reapertura al minuto de pagar, un error se recuerda un minuto; el cliente final
  (rol `client` y rol global con ficha) y el superadministrador no se cortan; la API partner del
  ISP suspendido responde sin consultar a Converza; toda ruta del panel lleva el corte salvo las
  dos excepciones.
- Mutación: sin `saas_active` en el grupo, la suite falla; restaurado, pasa.
- Contra un Converza falso con `php -S` (Guzzle real, store `file` real): suspendido 196 ms y
  5 ms en caché; servidor que tarda 10 s → pasa a los 3,0 s; token equivocado → pasa; apagado →
  pasa (2 s de connect-timeout).
- Suite completa SQLite: 1973 en verde (8 omitidas preexistentes). Build de Vite limpio.
- La pantalla **no** se revisó en navegador en esta sesión.

### Pendiente para activarlo

1. En App Platform (servicio web): `CONVERZA_URL` y `CONVERZA_SAAS_STATUS_TOKEN`. Sin ellas el
   código queda desplegado e inerte.
2. Del lado Converza: `BRAIN_SAAS_STATUS_TOKEN` con el mismo valor (CON-92) y que cada cuenta del
   Brain tenga `ispwatch_tenant_id`. Una cuenta sin vincular responde `known: false` y nunca se
   corta.

Sin migraciones.


## 116. La cartera ya no borra ni reescribe un abono hecho en Facturación (KAN-124, P-95) — 2026-10-16

**El defecto.** `InstallationBillingService::syncPayment()` tomaba como «su» pago la **primera**
asignación de la factura de instalación (`PaymentAllocation::where('invoice_id', …)->first()`).
Si esa factura se abonaba en Facturación y después se guardaba la cartera:

- con «Valor recibido» en 0, la rama de quitar el pago borraba **el abono de Facturación** (y el
  pago entero si no financiaba otra factura). El dinero que entró por caja dejaba de figurar.
- con otro valor, reescribía el monto de **ese** abono con lo recibido en la cartera. La tarjeta
  sólo nombraba el primer caso; el segundo es la misma causa y se prueba igual.

### Qué se hizo

- **`payments.installation_id`** (FK → `customer_installations.id`, `SET NULL`, indexada;
  migración `2026_10_16_000001`). La pone la cartera al crear su pago. `syncPayment()` busca el
  pago por esa marca y sólo crea, edita o borra ése. Las demás asignaciones de la factura son
  abonos de Facturación y se respetan, aunque siguen contando al recalcular `balance_due`.
- Si el pago marcado perdió su asignación, se **repone sobre el mismo pago**
  (`updateOrCreate`). Antes se creaba un segundo pago.
- **Relleno.** Los pagos anteriores no tenían marca. Sin relleno, el siguiente guardado de la
  cartera no habría encontrado su pago y habría creado **otro** por el mismo dinero. Por cada
  orden con valor recibido > 0 se marca el pago asignado a su factura que vale exactamente ese
  valor. El código viejo lo mantenía igualado, así que es el suyo. Si ninguno coincide, se marca
  el de la primera asignación, el mismo que habría tomado el código viejo: en esos casos el
  comportamiento no cambia. Las órdenes con valor recibido 0 no se marcan, porque no tienen pago
  de cartera. Es idempotente: se salta las órdenes que ya tienen su pago marcado.

### Hallazgos al probar

- La primera versión del relleno **no era idempotente**: al correrla otra vez marcaba el abono de
  Facturación, porque el pago de la cartera ya no era candidato (tenía marca). Lo detectó la
  prueba que lo corre dos veces. Ahora se salta la orden que ya tiene un pago marcado.
- En SQLite, `down()` de esta migración reconstruye `payments`, y la cascada borra
  `payment_allocations`. Por eso la prueba no usa `down()/up()`: quita las marcas y llama a
  `backfill()` (público). En PostgreSQL `DROP COLUMN` no reconstruye la tabla.

### Pruebas

`tests/Feature/Billing/InstallationPaymentOwnershipTest.php` (5 casos): abono + cartera en 0
(con `BooksAuditService` sin hallazgos), abono + cartera con otro valor, la cartera sigue
gestionando su propio pago, el relleno marca el pago correcto y es idempotente, y el relleno no
marca nada en una orden con valor recibido 0. Contra el `syncPayment()` sin corregir fallan 4 de
5. El que pasa (el relleno de una orden sin valor recibido) no depende del servicio.

### Deuda aceptada

P-103: la cartera asigna `min(recibido, total)` sin restar lo que ya abonó Facturación. No es
una regresión (antes ese caso reescribía el abono), pero decidir si se asigna sólo el faltante o
se rechaza el guardado es de producto.

## 123. La contraseña del RouterBoard de un elemento de red ya no sale en la API — 2026-11-07

**Hotfix sobre `main`.** Al validar en navegador el PR #6 de CNO (#336), `GET /api/sectorials`
respondió 500 en local con `DecryptException`: el cast `encrypted` de `Sectorial::pass_rb`
intentaba descifrar al **serializar**. Es decir, en producción —donde la `APP_KEY` sí
coincide— el listado devolvía la contraseña del RouterBoard **en claro**.

### Causa

KAN-45 (§ 97) ocultó las credenciales de `Router` y cifrar en reposo (A-3) cubrió
`sectorial.pass_rb`, pero nadie lo puso en `$hidden`. Las rutas de lectura de sectoriales están
abiertas a `view_sectorials`, `view_support`, `view_clients` y `add_clients`, porque los
selectores de elemento de red de clientes, instalaciones y tickets usan ese listado. Cualquiera
de esos roles podía leer la contraseña de cada equipo del ISP.

### Arreglo

El mismo de `Router`, en el mismo orden de razonamiento:

1. **Formulario.** `SectorialEdit.vue` ya no prellena `pass_rb`: el campo arranca vacío, con el
   aviso «Déjalo en blanco para conservar la actual» cuando `has_pass_rb` es verdadero, y sólo
   envía `pass_rb` si se escribió una nueva.
2. **Backend.** `SectorialController::update()` **ignora** un `pass_rb` vacío. En `Router` el
   blanco lo rechazaba la validación; aquí la regla es `nullable`, así que `""` llegaba como
   `null` y **borraba** la contraseña. Sin esta línea, un `SectorialEdit.vue` viejo en la caché
   del navegador, justo después del despliegue, la borraría en el primer guardado: ya no recibe
   el valor para reenviarlo.
3. **Modelo.** `Sectorial::$hidden = ['pass_rb']` y `has_pass_rb` en `$appends`. El accessor
   mira el valor **cifrado** sin descifrarlo: el listado lo arma por cada fila.

Efecto lateral bueno: como `$hidden` se aplica antes de los casts al serializar, el listado ya no
descifra nada. En local deja de caerse por filas cifradas con otra `APP_KEY`.

### Pruebas

`SectorialCredentialsHiddenTest` (5): el listado con un rol sólo de `view_support`, el detalle
con `has_pass_rb` verdadero y falso, las respuestas de alta y edición, editar con `pass_rb: ""`
conserva la guardada, y escribir una nueva la reemplaza.

### Pendiente

Nada en el código. Si hubo roles de soporte o clientes con acceso a la API mientras estuvo
expuesta, conviene rotar las contraseñas de los RouterBoard registrados en Sectoriales; es
decisión de cada ISP.


## 124. Partner API: tipos exactos de `CUSTOMER_DELETED` y `ROUTER_CHANGED` en el contrato (OpenAPI 1.2.1) — 2026-11-12

### Qué pidió el integrador

CNO, al validar su capa AAA contra OpenAPI 1.2.0, preguntó el esquema exacto —tipo,
obligatoriedad, nulabilidad— de `service_ids`, `router_id`, `managed_by_external_aaa` y los
`from`/`to` de esos dos eventos, para escribir handlers fail-closed. El contrato sólo daba los
nombres (`{service_ids, router_id, managed_by_external_aaa}`), y `changes` era
`additionalProperties: true`.

### Qué se hizo

Sin cambio de comportamiento: se **documentó lo que el código ya hacía**, leyéndolo de
`PartnerEventObserver` y no de memoria. Nuevos esquemas `EventChangesCustomerDeleted` y
`EventChangesRouterChanged` en `docs/openapi/ispwatch-partner-v1.yaml` (versión `1.2.1`), con
`required`, `nullable`, ejemplos y los casos con router ausente.

Lo que quedó fijado como contrato:

- **Las claves siempre están presentes**; lo que varía es el valor. `from`/`to` nunca vienen
  como escalar suelto.
- `service_ids`: `integer[]`, ordenado, **puede ser `[]`, nunca `null`**; incluye todos los
  servicios (también cancelados).
- `router_id` (lápida): `integer | null` (`null` = sin router). En `ROUTER_CHANGED`:
  `{from: int|null, to: int|null}`.
- `managed_by_external_aaa`: `boolean`, **nunca `null`**. `false` es ambiguo a propósito:
  significa «gestionado por ISPWatch», «sin router» o «router inexistente»; para distinguirlos
  se mira `router_id`.
- En el sobre del evento, `service_id` es siempre `null` en ambos tipos; la lista de servicios
  de la baja va en `changes.service_ids`.
- `ROUTER_CHANGED` tiene dos orígenes con la misma forma: cambio de router (`from` ≠ `to`) y
  toggle RADIUS del router (`from` = `to`, un evento por cliente).

### Pruebas

Dos pruebas nuevas en `PartnerFeedCoverageTest` que fijan los casos nulos: `null → router`,
`router → null` y la lápida de un cliente sin router ni servicios
(`['service_ids' => [], 'router_id' => null, 'managed_by_external_aaa' => false]`).

### Deuda conocida (no resuelta, comunicada)

Eliminar un router pone en `null` el `router_id` de las bajas que aún lo referencian con un
`update()` masivo (`RouterController::destroy`), que **no emite `ROUTER_CHANGED`**. Sólo afecta
a clientes ya dados de baja (con vivos el borrado se rechaza con 409), así que no deja a un
cliente con servicio sin invalidar. Ver `MEJORAS_RECOMENDADAS.md`.

---

## 125. Editar ticket como técnico: «Error al cargar los detalles del ticket» — 2026-11-13

### Síntoma

Un usuario con rol de técnico pulsa **Editar** en un ticket y ve el toast «Error al cargar los
detalles del ticket»; la pantalla lo devuelve al listado.

### Causa raíz

`SupportEdit.vue` cargaba el ticket y la lista de personal en un `Promise.all`. La lista sale de
`GET /staff`, que exige `view_staff` (`routes/api.php`, grupo «STAFF»). El técnico no tiene ese
permiso → 403 → el `Promise.all` rechaza → el `catch` muestra el error genérico aunque
`GET /support/{id}` hubiera respondido bien. `Support.vue` y `SupportDetail.vue` ya toleraban ese
403 con su propio `try/catch`; `SupportEdit.vue` era la única que no.

### Cambio

- `api.staff.getAll()` ahora lleva `.catch(() => null)`: sin permiso, la lista queda vacía y el
  resto de la pantalla funciona.
- Si la lista queda sin el técnico ya asignado, se le añade desde `ticket.staff`. Sin esto el
  desplegable caería en «Sin asignar» y el guardado reenviaría `staff_id` vacío, **des-asignando al
  técnico sin que nadie lo pidiera**.

### Pendiente de confirmar

El reporte decía «ver / editar». En el código, **Ver** (`SupportDetail.vue`) sólo depende de
`GET /support/{id}` y ya toleraba el fallo de `/staff`; si Ver también falla en producción la causa
es otra (permiso `ticket_view` del rol, o un 404/500 del ticket) y hay que mirar el status de la
petición en la consola del navegador.

### Seguimiento: cartel global para los 403 de permisos

A raíz de este caso el usuario pidió que **cuando algo falle por permisos se muestre grande en
pantalla**, porque «uno queda perdido». Se añadió `PermissionDeniedAlert` (montado una vez en
`App.vue`), alimentado por el interceptor de `services/api.js` vía
`composables/usePermissionDenied.js`. Ver *«Los 403 de permisos se avisan en grande»* en el manual
del desarrollador.

Decisiones:
- **Sólo 403 de permisos**, no todo 403: los de regla de negocio (borrar ticket, rol en uso) ya los
  explica su pantalla y el cartel los haría pasar por un problema de rol.
- **`silentForbidden: true`** para llamadas accesorias (lista de personal en `Support`,
  `SupportDetail`, `SupportEdit`). Sin ella un técnico vería el cartel en cada carga.
- **Deuda aceptada:** otras pantallas que hoy toleran un 403 en silencio (`try/catch` vacío) ahora
  mostrarán el cartel. Es lo buscado —antes ese permiso faltante era invisible— pero puede destapar
  llamadas accesorias que convenga marcar como `silentForbidden` o cuyo permiso convenga dar al rol.
- El mensaje de los middleware llega en inglés («Forbidden - …»); el cartel muestra como dato
  principal el permiso (`required_permission`) y la acción (`GET /staff`), no ese texto.

### Seguimiento: el cartel dice en qué rol se evaluó

Tras desplegar el cartel, un administrador concedió el permiso que pedía y el 403 siguió: lo había
marcado en **otro** rol (o en uno global, que es de sólo lectura). El 403 era correcto, pero el
cartel sólo decía «falta `view_billing`» y no había forma de verlo. Ahora `CheckPermission` añade
`permission_labels` (el nombre del permiso en la pantalla de Roles) y `role` (`id`, `name`), y el
cartel muestra «Tu rol actual es «X». El permiso tiene que estar marcado en ese rol». No expone
nada nuevo: el usuario ya conoce su rol, y los nombres de permiso son los de su propia pantalla.
Prueba: `ApiAuthorizationTest::el_403_nombra_el_rol_evaluado_y_el_permiso_en_espanol`.
## 126. Inventario en instalaciones: buscador, lo que faltó tras la firma y unidades de medida — 2026-11-13

**Reporte de un cliente** (tres puntos):

1. *Agendar instalación*: «la búsqueda no es fácil; debe ser un buscador en un modal». En amarres
   «aparece *Unidad 1* y al lado *1400 en Chaguaní*».
2. *Hoja de instalación*: igual, búsqueda sencilla para los equipos con serial; «los amarres y los
   equipos de unidad no se están cargando bien; hay órdenes que el técnico ya hizo firmar y no se
   cargaron los equipos».
3. «No hay un apartado donde se agreguen los valores como metros, unidad» en inventario.

### Diagnóstico (desde el código; sin acceso de lectura a producción en esta sesión)

- **«Unidad 1 · 1400 en Chaguaní»** no era un dato erróneo: era la línea del plan con cantidad
  planificada `1`, unidad `unidad`, y la pista «Dónde hay: Chaguaní 1400 unidad». Sin separador de
  miles ni dos puntos, las tres cifras se leían como una sola cosa. Y el selector era un `<select>`
  con todos los productos del tenant.
- **Por qué no se cargaban los amarres.** La hoja sólo ofrece lo que **ese usuario** puede tomar:
  lo suyo, lo del técnico asignado y —sólo con `view_inventory`— las bodegas. Los amarres estaban
  en la bodega Chaguaní, no a nombre del técnico; si el técnico tenía *algún* material a su nombre,
  la lista mostraba ese y nada explicaba por qué faltaban los amarres. El técnico firmaba igual.
- **Por qué no tenía arreglo después.** `assertLinesEditable()` rechazaba toda línea en una orden
  firmada («la corrección auditada es la entrega B»). El equipo quedaba en casa del cliente y el
  inventario lo seguía dando en bodega, sin camino para corregirlo.
- **Unidades:** el campo existía, pero como texto libre dentro del producto (P-92).

### Qué se hizo

- **Registro posterior a la firma** (`InstallationEquipmentController`): quien administra
  inventario puede **agregar** a una orden firmada lo que faltó, con motivo obligatorio. Pasa por el
  ledger de siempre; la línea queda `after_signature` + `late_reason` y el kardex lleva el motivo.
  Se pueden quitar sólo esas líneas tardías (error de captura); lo firmado sigue intocable. El
  técnico sin `view_inventory` sigue bloqueado y la pantalla le dice a quién pedírselo.
- **Prevención:** antes de firmar, la hoja lista lo previsto que no se registró (o avisa si la orden
  no tiene ninguna línea) y pide confirmación. No bloquea: hay órdenes legítimas sin materiales.
- **Buscador en ventana** (`SearchPickerModal`) en el plan, en los materiales de la hoja y en el
  selector de equipos con serial (también el del ticket). Busca por nombre, por sitio («chaguani»),
  por serial o MAC sin separadores. Cantidades con separador de miles en todo `fmtQty`.
- **Catálogo de unidades** (`inventory_units` + básicas del sistema, gestor en *Stock / Modelos*);
  el producto elige su unidad de la lista y la validación está en el servidor.

### Decisiones

- **No se toca el acta firmada.** Es el PDF guardado al firmar; regenerarla con líneas nuevas haría
  decir al cliente algo que no firmó. Las líneas tardías se ven marcadas y no van en el acta (P-115).
- **Sólo agregar, nunca corregir lo firmado.** Corregir cantidades firmadas o devolver material es la
  conciliación de la entrega B, que sigue pendiente; esto no la sustituye.
- **Permiso: el mismo de las bodegas (`managesInventory`).** No se creó un permiso nuevo: quien puede
  sacar de bodega es quien puede responder por lo que salió tarde. Un permiso nuevo además dejaría a
  los admins existentes sin verlo (ver la nota de backfill de permisos).
- **Unidades básicas fuera de la BD**: así existen en toda empresa nueva sin sembrar ni escribir en un
  `GET`. `inventory_stock.unit` sigue siendo texto: ninguna pantalla ni consulta existente cambia.
- **Productos viejos con unidad fuera del catálogo** la conservan mientras no la cambien: editar el
  precio no puede exigir antes ordenar unidades. El backfill además las copió al catálogo.
- **Qué NO se hizo:** consultar producción para listar las órdenes firmadas afectadas (no hubo
  permiso en esta sesión). Las órdenes se corrigen una a una desde la hoja, con el motivo.

### Verificación

- 19 pruebas nuevas (`LateRegistrationAfterSignatureTest`, `InventoryUnitCatalogTest`, incluido el
  backfill y el aislamiento entre tenants). Suite completa en SQLite: 2004 pruebas, verde tras ajustar
  `InventoryDeletionPermissionTest` (cuenta los `can('delete_inventory')` de `StockList.vue`: el
  permiso del gestor de unidades se movió al propio componente).
- Recorrido de navegador contra un backend SQLite aislado (Edge headless): buscador del plan con
  «amarr» y «chaguani», buscador de material y de serial por MAC compacta, avisos antes de firmar,
  registro tardío como admin (línea marcada) y panel ausente para el técnico, gestor de unidades
  (alta, duplicado rechazado con mensaje, selector del producto) y modal a pantalla completa en 390 px
  sin scroll horizontal.

## 127. Partner API 1.3.0: ISPWatch decide el acceso, `/routers` y cabeza del feed — 2026-11-17

### Contexto

CNO (tenant #19) valida su AAA externo contra la Partner API y preguntó tres cosas: cómo
listar routers (buscaba el router lógico `PILOTO-AAA`), cómo fijar el primer cursor de
`/events` sin recorrer el historial y cómo medir el consumo de la llave.

Al responder apareció un problema de fondo: el contrato 1.2.x entregaba los ingredientes
(`service_status`, `is_enabled`) y le explicaba al integrador cómo combinarlos. La regla
quedaba escrita dos veces y, cuando difieren, manda la del AAA, que es la que está frente
al abonado. **Decisión del producto:** ISPWatch es el sistema principal; el AAA ejecuta.

### Qué cambió

- `access: {granted, reason}` en `/customers` y `/services`, calculado por
  `App\Support\PartnerAccessDecision` (una sola clase para ambos endpoints). Fail-closed:
  concede sólo con `activo`/`gratis` **y** ficha habilitada.
- `GET /routers` y `GET /routers/{id}` (`PartnerRouterController`, ability `read:services`):
  `router_id`, `name`, `status`, `managed_by_external_aaa`, `customers_count`.
- `meta.head` en `/events`: `MAX(seq)` publicado del tenant, sin filtros.
- Contrato `docs/openapi/ispwatch-partner-v1.yaml` → **1.3.0** (aditivo): sección
  «Quién decide», esquemas `Access` y `Router`, procedimiento de arranque con `head` y
  cabeceras `X-RateLimit-*`.

### Decisiones

- **`granted` decide; `reason` informa.** Así se pueden agregar motivos en una versión
  menor sin romper a nadie, y el AAA nunca tiene que mapear estados de ISPWatch.
- **`/routers` bajo `read:services` y no una ability nueva.** Es la misma área (red), quien
  filtra servicios por `router_id` necesita los routers, y una ability nueva obligaría a
  re-emitir llaves. Sale por query builder con columnas explícitas, no por el modelo.
- **Qué NO se hizo, a propósito:** endpoint de consumo de la llave (las cabeceras bastan y
  la separación por integración se logra con una llave por integración); autorización por
  `Access-Request` en línea (`rlm_rest`): exige disponibilidad de ISPWatch en cada inicio de
  sesión y el límite de 60/min por llave no lo soporta; si se retoma, es un contrato aparte.
  Tampoco escritura: la API sigue siendo sólo `GET`.

### Verificación

- `PartnerAccessAuthorityTest` (19 pruebas): matriz fail-closed, misma decisión en
  `/customers` y `/services`, modo RADIUS que no cambia la decisión, `/routers` sin
  credenciales ni routers ajenos, 403 sin `read:services`, `head` sin filtros y cursor de
  arranque correcto. `PartnerOpenApiContractTest` sigue verde con las rutas nuevas.


---

## 128. Buscador en los «asignar a» y un solo sitio para ingresar al inventario — 2026-11-23

### Pedido

Dos cosas del mismo operador. (1) Todos los «Asignado a» y «agregar material» de tickets e
instalaciones —y el «Asignado a» del alta de un equipo con serial— eran `<select>` nativos: con
cien usuarios o diecisiete síntomas había que bajar a ojo. (2) El menú de *Inventarios* tenía
ocho entradas y tres «agregar» distintos; dar de alta un material eran dos pantallas (crearlo en
*Stock / Modelos* sin existencia y luego buscar la *Entrada de material* al pie de *Entregas y
traspasos*), y los equipos con serial se cargaban de a uno.

### Qué se hizo

- **`SearchableSelect` como reemplazo del `<select>`** en: *Editar ticket* (asignado y los cinco
  campos de diagnóstico vía `TicketDiagnosisFields`), intervenciones (técnico y acompañante),
  *Equipos de la visita* (material y equipo a retirar con su destino), *Agendar / Editar
  instalación* (técnico), la ficha del equipo (modelo, proveedor, sucursal, asignado), *Entregas
  y traspasos* (origen, destino) y *Movimientos* (filtro de custodio, destino del rescate). La
  hoja de instalación ya tenía buscador en ventana para serial y material (§ 126); *Nuevo
  ticket* ya usaba `SearchableSelect`.
- El componente ganó `disabled`, `invalid`, `clear-value` (emite `null` donde el backend lo
  espera), `item-sublabel`/`item-search`, tamaños, teclado con desplazamiento, y la búsqueda del
  buscador en ventana: sin tildes ni mayúsculas, sin separadores, todas las palabras.
- **Menú de 8 a 5 entradas**: *Equipos y existencias*, **Ingresar al inventario**, *Entregas y
  traspasos*, *Movimientos* y *Catálogo* (Stock / Proveedores / Sucursales con una barra de
  pestañas, `InventoryCatalogNav`).
- **`InventoryIntake.vue`** (`/inventory/ingreso`): material por cantidad con varias líneas a un
  destino en una sola llamada, y equipos con serial con una fila por unidad (Enter del lector de
  código de barras salta de serial a MAC y abre la fila siguiente). Si el material o el modelo
  no existe se crea ahí mismo. Los enlaces viejos redirigen (`/inventory/create`,
  `transfers?entrada=`). *Stock / Modelos* deja un solo «Nuevo producto».
- **Entregas y traspasos**: sin la entrada de material; filtro por serial/MAC/modelo, «Todos» los
  filtrados, «Todo» por material y botón ⇄ para recibir de vuelta.

### Bug encontrado: la entrega de varias líneas no era atómica

`InventoryMovementController::store` llamaba al ledger línea por línea; cada línea tenía su
`DB::transaction`, el ciclo no. Con un `422` en la segunda línea (2,5 conectores en un producto de
enteros), la primera ya estaba grabada y la pantalla decía «error»: el usuario reintentaba y la
duplicaba. Ya pasaba en *Entregas* con equipos y materiales mezclados; el ingreso de varias
líneas lo volvía cotidiano. Ahora el ciclo entero va en una transacción (el gasto automático de
la entrada escribe en la misma BD y se revierte con ella). Igual en `InventoryDeviceController::
store`: equipo y su entrada de kardex juntos.

Prueba: `MaterialCatalogEntryFlowTest::a_multi_line_entry_is_all_or_nothing`. Sin el arreglo falla
con «La primera línea no debe quedar grabada — 100.0 ≠ 0».

### Otros dos hallazgos al verificar en navegador

- La lista de un `SearchableSelect` va teletransportada a `<body>` con `z-app-dropdown` (1000),
  **debajo** de los modales `z-app-modal` (2000): en el modal de intervenciones se habría abierto
  detrás. Capa nueva `z-app-modal-dropdown` (2500), elegida con `closest('.z-app-modal')`, y fijada
  en `NotificationLayeringTest`.
- «wifi» no encontraba «Wi-Fi» en el síntoma: se añadió la comparación sin separadores.

### Decisiones y deuda aceptada

- **Una sola casilla «Queda en»** al ingresar equipos (persona o sucursal), no las dos de la ficha:
  la custodia es una sola (el ledger pone `user_id` o `branch_id`). La ficha conserva ambas.
- **Ingreso de equipos por lotes = una llamada por unidad** (P-117): reusa la validación de serial
  único y la entrada de kardex del alta individual sin endpoint nuevo.
- **No se filtró a personal el «Asignado a» de la ficha** (P-118) para no des-asignar equipos que
  hoy tengan un cliente en `user_id`.
- Sectorial / Core / Plan de la hoja siguen nativos (P-119): no son «asignar a» y usan grupos.
- Los mensajes del backend que mandaban a «Agregar material» o a «Entregas y traspasos → Entrada
  de material» (alta de equipo, carga masiva, disponibilidad de la orden) apuntan ahora a
  *Ingresar al inventario*. El artículo del Centro de ayuda queda para una migración de contenido
  aparte (P-120).
- El recorrido `tests/Browser/material-por-cantidad.mjs` ya estaba desfasado (buscaba un input de
  unidad que es `<select>` desde P-92 y un `<select>` de material en la orden que es ventana desde
  § 126); se reescribió para el flujo nuevo con `choose()` para los desplegables y `WAIT_MS` para
  `php -S`, que atiende una petición a la vez. 12 pasos en verde.

### Verificación

Suite completa por carpetas en verde (Inventario 197, Soporte 514, UI 18 y el resto). Recorrido de
navegador contra backend aislado en SQLite: 12/12.

---

## 129. Soporte: el técnico sin `view_staff` no podía elegir técnico ni registrar la visita, y el ticket aceptaba ids de otro ISP (P-121) — 2026-11-23

### Reporte

Un operador escribió el 2026-11-20: «no me deja colocar acción y no despliega el listado para
elegir al técnico y en registrar intervención no deja colocar qué se hizo». Son tres síntomas
encadenados que vienen de dos causas.

### Causa 1 — la lista de personal salía de `/staff`

Las cuatro pantallas de soporte (lista, Crear, Editar, Detalle) llenaban sus desplegables de
personal con `api.staff.getAll()`. `/staff` es la administración de personal y exige `view_staff`,
que un técnico no tiene. Tres de las cuatro silenciaban el 403 (`silentForbidden`), así que el
técnico veía el desplegable **vacío** sin ningún aviso. En *Registrar intervención* el técnico
responsable es obligatorio (`TicketInterventionRequest`), y sin poder elegirlo no se guarda la
visita: por eso «no deja colocar qué se hizo». El propio `MANUAL_DESARROLLADOR` ponía esta llamada
como ejemplo de `silentForbidden` bien usado, y no lo era: la lista no era accesoria.

Dos agravantes: `/staff` no excluye abonados (a un administrador le ofrecía la cartera entera como
«técnico») y Crear, Editar y el filtro sólo admitían un rol llamado **exactamente** «Técnico» o
«Tecnico» (P-56). Un rol «Técnico de campo» dejaba esas listas vacías incluso para un
administrador.

### Causa 2 — el bloqueo del diagnóstico era invisible

«Acción realizada» es un campo del diagnóstico y exige `ticket_diagnose`. En la revisión al
cerrar se deshabilitaba sin `ticket_diagnose`, pero el motivo sólo estaba en el atributo `title`,
que en el celular no existe: el campo parecía roto. En *Editar ticket* ni siquiera se bloqueaba: el
usuario elegía la acción y el `PUT` volvía con 403 (`PERMISO_POR_CAMPO`).

### Qué se hizo

- `GET /support/staff-options` (`SupportStaffOptionsController`, bajo `ticket_view`, declarado
  antes del `apiResource` para que `support/{support}` no lo capture): personal **activo** del
  tenant, sin abonados, con `id`, nombre, `role_name` y `can_intervene`. El rol se carga con
  `withoutGlobalScope('tenant')`. No trae correo (`email` es el personal), teléfono ni permisos.
- **«Técnico» = `can_intervene`** (`ticket_intervene` efectivo —rol ∪ usuario— o superadmin). Crear,
  Editar y el filtro de la lista filtran por esa bandera; el detalle (técnico y acompañante de la
  intervención) no filtra, porque en la visita puede figurar cualquiera del personal.
- Editar ticket: el subtítulo del técnico pasa de correo a rol, y bloquea los campos del
  diagnóstico igual que la revisión al cerrar.
- `TicketDiagnosisFields`: bajo un campo bloqueado se lee «Tu rol no puede cambiar este campo.
  Falta el permiso «Tickets · registrar diagnóstico»» (o «confirmar causa»).

### P-121 — cliente, técnico y sectorial de otro ISP (corregido en el mismo PR)

Al revisar «Asignado a» apareció que `store` y `update` validaban `user_id`, `staff_id` y
`sectorial_id` con `exists:tabla,id` a secas: quien pudiera crear o asignar tickets mandaba a mano
el id de un cliente, técnico o sectorial de otro operador y el ticket lo guardaba. Es el mismo
patrón de P-62/P-65. Las intervenciones ya lo hacían bien. Primero se anotó como pendiente; el
usuario pidió corregirlo en el mismo PR.

- `existeEnTenant($tabla, $tenant, $actual)` arma el `exists` acotado. En el **alta** acota al
  tenant donde se guarda el ticket: `$tenantDelTicket`, el mismo valor que se escribe en
  `tenant_id`, con su respaldo `?? 1` incluido. Si validación y escritura usaran tenants
  distintos, el acotado no protegería nada.
- En la **edición** acota al tenant del ticket y deja pasar el valor que el ticket **ya tiene**
  (`tenant_id = X OR id = actual`). La pantalla reenvía el formulario entero, y un ticket viejo con
  un id ajeno no debe quedar imposible de guardar por un campo que nadie tocó. Por eso no hizo
  falta revisar los datos de producción antes de desplegar. El `DatabasePresenceVerifier` anida
  el closure entre paréntesis, así que el `OR` sólo deja pasar ese id.
- `bail` delante: sin él, un texto no numérico llega al `exists` y PostgreSQL responde 22P02 en
  vez de 422.
- Mensajes propios: «El cliente / técnico / sectorial seleccionado no pertenece a este operador».

### Lo que NO se hizo

- No se cambiaron permisos de ningún rol. Si el rol del operador no tiene `ticket_diagnose`, la
  acción realizada sigue bloqueada, ahora con el motivo a la vista. Concederlo es decisión del ISP
  en *Roles*.
- Los tickets que ya tengan un técnico o sectorial de otro ISP no se corrigen: se conservan
  mientras nadie los cambie. No se midió si existe alguno (la consulta a producción no estuvo
  disponible en esta sesión).

### Verificación

`SupportStaffOptionsTest` (5): el técnico sin `view_staff` recibe 403 en `/staff` y la lista en
`/support/staff-options`; un rol «Técnico de campo» con la capacidad es técnico y un rol «Técnico»
sin ella no lo es; el permiso individual cuenta; no salen abonados, inactivos ni personal de otro
ISP; las claves de la respuesta son exactamente las seis previstas; sin `ticket_view` es 403.

`TicketTenantScopedReferencesTest` (6): el alta con referencias propias pasa; el alta con
cliente, técnico o sectorial ajeno da 422 en ese campo y no crea nada; la edición rechaza técnico
y sectorial ajenos sin tocar el ticket y reasigna dentro del mismo ISP; un ticket con técnico
ajeno heredado se guarda si se reenvía ese mismo valor, y ese valor no abre la puerta a otro id
del mismo ISP ajeno.

Carpeta `tests/Feature/Support` en verde (525) y el bundle compila.

---

## 130. «No me permite cerrar un ticket»: el cierre funcionaba, la pantalla no decía cómo llegar — 2026-11-25

### Diagnóstico

Reproducido en navegador contra backend aislado, como administrador: el cierre funciona de punta a
punta (causa, acción y resultado elegidos en la ventana de cierre + justificación de la medición
final). Lo que bloqueaba era la **llegada**: «Cerrar ticket» sólo existe en cinco estados
(`PUEDE_CERRAR_DESDE`) y un ticket nuevo nace en «Radicado», a cuatro transiciones. El panel
listaba lo que faltaba al expediente pero no el estado, así que el operador veía requisitos y
ningún botón. Además, sin `ticket_close` el botón desaparecía sin explicación.

### Qué se hizo

- `TicketWorkflow::caminoAlCierre()`: camino más corto hasta «Servicio restablecido» por el
  recorrido normal (clasificar, asignar, intervenir). Excluye los atajos que la matriz permite
  pero que dicen otra cosa: incidente masivo (cerrable en un paso desde Radicado), solución
  temporal (exige cierre especial), pausas, y diagnóstico remoto (contaría como resolución remota
  en el § 17).
- `GET /support/{id}/transitions` devuelve `close_blocked_by`, `close_permission`, `close_path` y
  `can_walk_close_path`.
- La pantalla muestra el camino y el botón **Avanzar hasta «Servicio restablecido»**, que hace un
  `PATCH .../status` por paso (cada uno con su evento); si un paso falla, se detiene y recarga lo
  avanzado. Sin `ticket_close`, explica el permiso y ofrece proponer el cierre.
- Etiquetas de permisos: `ticket_close_override` y `ticket_reopen` decían «(aún sin uso)» aunque
  sus endpoints existen. Ahora «cierre especial (cerrar sin cumplir todos los requisitos)» y
  «reabrir». `ticket_close_override` sigue sin concederse a nadie por migración (decisión del
  § 18, ver migración 2026_09_21_000002): es el ISP quien lo da desde Roles.

### Qué NO se cambió

Las reglas del § 15 y la matriz siguen iguales: no hay cierre directo desde Radicado. El atajo
sólo automatiza transiciones que ya eran válidas.

### Cobros

El cargo del ticket se genera bien (una factura con ítems y vencimiento). **No tiene cuotas**: las
cuotas existen sólo en la cartera de la instalación (`InstallationInstallmentPlanner`, atado a
`CustomerInstallation`). Pendiente de definir con el usuario antes de construirlas.

### Verificación

`TicketClosePathTest` (6): camino normal sin atajos, todo estado activo tiene camino, el camino
devuelto se recorre con los endpoints de siempre hasta cerrar, y los bloqueos por permiso y por
estado terminal. Suite de Soporte en verde (531).

---

## 131. «No puedo borrar ese router»: Eliminar mandaba a «dar de baja» y no había botón — 2026-11-25

### Diagnóstico

Reporte de un ISP (Chaguaní) con captura de «Eliminar Dispositivo #53 · MIKROTIK LDF 5». Eliminar
rechaza —a propósito, § 15.5 del manual— un equipo **instalado** o que **se movió en un ticket**, y
el mensaje dice «dale de baja». Pero *Equipos y existencias* sólo tenía Ver / Editar / Eliminar: el
endpoint `POST /inventory/{id}/retire` existía sin ninguna pantalla que lo usara, así que el
operador quedaba atascado. La lista tampoco mostraba el estado: no había forma de saber que el
equipo estaba instalado antes de intentar borrarlo.

Al revisarlo apareció un hueco del backend: `retireDevice()` no miraba el estado. Un equipo
**instalado** podía darse de baja desde la bodega, dejando al cliente con un equipo «chatarra» y
su instalación apuntándole; y un segundo «dar de baja» duplicaba la línea del kardex.

### Qué se hizo

- `InventoryLedger::retireDevice()` rechaza (422) un equipo instalado —se retira del cliente desde
  el ticket, que ya ofrece «dar de baja» como destino— y uno ya dado de baja.
- Lista: columna **Dónde está** (estado + custodio con `holder_label`, que el backend ya enviaba),
  botón **Dar de baja** con motivo, y la ventana de eliminar: si el equipo está instalado lo
  explica y no ofrece «Eliminar»; si el servidor rechaza, el motivo queda dentro de la ventana con
  **Dar de baja en su lugar**.

### Verificación

`InventoryRetireDeviceTest` (4). Suite de Inventario en verde (201).

---

## 132. Cuotas en los cargos de un ticket, igual que en la instalación — 2026-11-25

### Pedido

«La opción de poner a cuotas los cobros de los tickets, al igual que la instalación; cuota
sumada a la facturación o factura aparte, seleccionable; y que se pueda cambiar después.»

### Qué se hizo

- **Un solo planificador.** `InstallationInstallmentPlanner::sync()` recibe ahora un
  `App\Support\InstallmentPlan` en vez de la orden de instalación (`fromInstallation()` /
  `forTicketCharge()`). La mecánica no cambia: lo financiado sale de la madre por `carried_out`,
  cada cuota es una fila de `invoice_carryovers` con `installment_number`, lo cobrado queda fijo.
  Las suites de cuotas de instalación (17) y de facturación siguen verdes sin tocarlas.
- `TicketChargeInstallments` aplica el plan a la factura `service_charge` de un cargo con la misma
  cuenta de lo debido que la cartera (total − asignado − saldo a favor − faltantes).
- `POST /support/{id}/charge` acepta el plan y lo aplica en la misma transacción (un plan
  inválido no deja un cargo suelto); `PUT /support/{id}/charges/{invoice}/installments` lo
  cambia o lo quita; `GET .../charges` trae el plan de cada cargo.
- Pantalla: «Cobrar en cuotas» en *Nuevo Cargo* y «Cambiar cuotas» en cada cargo, con el
  componente `ChargeInstallmentsFields` (mismos modos y tope de 24 que la instalación).

### Decisiones

- **Sin migración.** El plan vigente se deduce de sus filas de cuota (`summary()`), como ya hacía
  la cartera para mostrarlo. Lo que se pide al guardar viaja en la petición.
- **Las cuotas aparte no llevan `ticket_id`**: la lista de cargos del ticket las sumaría dos
  veces. Son del mismo tipo que la madre, que es lo que el planificador usa para reconocerlas.
- **Tope de facturación**: `pendingInvoiceCount()` dejaba fuera sólo cuotas futuras de tipo
  `installation`; una cuota aparte de ticket habría contado como deuda antes de vencer y podía
  frenar la mensualidad. Ahora excluye cualquier factura futura que sea vehículo de una cuota.
  Mora y corte ya miraban `due_date < now`, así que no cambian.
- El renglón y las notas nombran el origen («Cuota 1 de 3 · ticket #12»), con
  `InstallmentPlan::conceptFor()`.

### Verificación

`TicketChargeInstallmentsTest` (8): sin cuotas igual que antes; mensualidad cobra una cuota por
mes y la nombra; aparte emite una factura por cuota con vencimientos mes a mes y las futuras no
cuentan para el tope; cambiar número/modo/quitar; lo pagado queda fijo; plan inválido no deja
cargo; lista con el plan; cargo de otro ticket → 404. Libros (C1, C2, C3, C4, C13) cierran en
todos. Suites Support (533), Billing (461) y Unit en verde. Navegador: cargo en 3 cuotas aparte
y cambio a 2 dentro de la mensualidad.

## 133. Tickets más fáciles de abrir y de cerrar: cola de trabajo, flujo simple por ISP y «Resolver y cerrar» — 2026-11-25

### Pedido

«Hay que facilitar la vista de tickets y la creación de tickets, tanto para la persona que crea
como para la que los va a cerrar, porque está muy complejo.» Se analizó, se propusieron mejoras
y el usuario pidió hacerlas todas.

### Diagnóstico (lo que lo hacía complejo)

- **La causa de fondo:** el flujo de 22 códigos y las reglas del § 15 salieron de la Solicitud
  Maestra de CNO y se aplicaban a **todos** los ISP. Desde «Radicado» había cuatro transiciones
  obligatorias antes de poder cerrar, más causa confirmada, acción, resultado y medición final.
- **Alta:** el «Nuevo ticket» de la ficha del cliente mandaba `?customer_id=` y la página no lo
  leía; el cliente se buscaba sólo por nombre en `/customers` (exige `view_clients`); se pedían
  los cinco campos de diagnóstico; la prioridad se descartaba en silencio (siempre «Media») y la
  categoría siempre «General»; no avisaba de un ticket abierto del mismo cliente; asignar técnico
  no movía el estado.
- **Lista:** abiertos y cerrados mezclados; los colores sólo conocían los 4 estados viejos y los
  18 nuevos caían al mismo azul; sin «mis tickets», contadores ni antigüedad; no se buscaba por
  `#número` ni teléfono; traía todos los tickets con notas y adjuntos.
- **Detalle:** 8 botones iguales en «Mover a»; requisitos de cierre repartidos en tres bloques;
  ~13 tarjetas apiladas; la ficha del cliente sólo con nombre, correo y teléfono; técnico y
  prioridad sólo desde *Editar*; códigos internos (`AC02`) a la vista; cabecera sin `flex-wrap`.

### Qué se hizo

**Flujo simple por ISP.** `tenant.ticket_workflow_mode` (`formal` por defecto). El simple no tiene
estados propios: reutiliza los códigos y cambia matriz (`destinosSimples`), desde dónde se cierra
(cualquier estado vivo), requisitos (sólo `solution`), y etiquetas (`ETIQUETAS_SIMPLES`). Todos los
métodos de `TicketWorkflow` que deciden algo reciben el modo; `transitions`, `updateStatus`,
`proposeClosure` y `cerrar` lo resuelven del tenant del ticket. Interruptor en *Configuración →
Sistema* (`TicketWorkflowSection.vue`, `manage_tenant`).

**Grupos de estado** (`TicketWorkflow::GRUPOS`: nuevo, en curso, en espera, para cerrar,
cerrado) para pestañas, contadores y colores (`utils/ticketStyles.js`).

**Cola de trabajo** (`App\Support\TicketBoard`): `GET /support?page|tab` pagina en el servidor,
seis pestañas visibles con contador, búsqueda por `#número`/teléfono/cédula/nombre
completo/dirección/IP, orden por urgencia y antigüedad, fila liviana con dirección y estado del
servicio. Sin `page`/`tab` responde el arreglo de siempre.

**Alta en tres pasos** (`SupportCreate.vue`): cliente desde `/support/customer-options` (cédula,
teléfono, dirección, IP, plan, cortado, tickets abiertos), ficha del cliente con aviso de ticket
abierto, asuntos frecuentes como botones (por uso), sólo el síntoma, prioridad con 4 botones
(`priority` aceptada por `store`, distinta de Media exige `ticket_set_priority`), técnico. Lee
`?customer_id=`.

**Asignar es clasificar:** en el formal, recibir el primer técnico estando en
`radicado`/`en_clasificacion`/`open`/`reabierto` lleva a `asignado` con transiciones reales
(`pasosAlAsignar`), al crear y al editar.

**Detalle:** tarjeta «Siguiente paso» con un botón principal (`next_step` del servidor),
«Resolver y cerrar» y «Más acciones» agrupadas; casillas ✓/○ (`checklist`); pestañas Resumen ·
Trabajo · Cobros · Notas y archivos · Historial (con `v-show`, para que intervenciones y
mediciones sigan montadas); ficha técnica del cliente (`TicketCustomerCard.vue` sobre
`/support/customer-context/{user}`); técnico y prioridad editables en «Atención»; sin códigos
internos; cabecera adaptable al celular. La lista y la ficha del cliente en el celular traen
*Llamar* y *WhatsApp*.

**«Resolver y cerrar»:** una ventana que guarda la revisión, recorre el camino, registra la
medición final (o la exención) y cierra — o propone, si el rol no cierra o (formal) no puede
confirmar la causa y está vacía.

### Decisiones

- **Formal por defecto para todos, incluidos los existentes.** Encender el simple relajaría en
  silencio las reglas de un ISP que las exige por contrato. Desplegar no cambia nada: cada ISP lo
  activa. (Pendiente de producto: decidir con cada cliente.)
- **El simple no crea estados.** Así el historial, los reportes, la API de socios y los tickets
  que pasen de un modo a otro siguen hablando el mismo idioma.
- **Los permisos no cambian con el modo.**
- **`statuses` del catálogo intacto.** Dos pruebas fijan su forma (contrato con integradores): el
  nombre mostrado y el grupo viajan aparte, en `status_display`.
- **Contadores en una consulta** agrupada por `(status_id, quién)`. El id de quien pide va escrito
  en el `CASE` (entero de la sesión): con parámetros, PostgreSQL no reconoce iguales las
  expresiones del `SELECT` y del `GROUP BY`.
- **Orden de la cola: urgencia y luego el más viejo**, como una cola; «Recientes primero» queda
  como opción. Los cerrados, por fecha de cierre.
- **«Resolver y cerrar» no es atómico, a propósito:** orquesta los endpoints de siempre; cada paso
  es válido solo y deja su evento. Si uno falla, la ventana queda abierta con lo avanzado guardado.
- **El saldo sólo con `view_billing`/`view_invoices`**; `billing: null` significa «no puedes
  verlo». Nunca credenciales PPPoE/HotSpot.
- **El buscador del alta no exige `view_clients`** (sí `ticket_create` o `ticket_edit`): quien
  radica tickets necesita encontrar al cliente aunque no administre la cartera.
- `SupportTicketModuleTest::la_prioridad_enviada_al_crear_se_ignora_hoy` fijaba el defecto y pedía
  actualizarse «de forma consciente» cuando cambiara: ahora es `…_se_respeta`.

### Verificación

Pruebas nuevas: `TicketSimpleWorkflowTest` (15: el modo, el interruptor, moverse y cerrar en los dos
modos, permisos intactos, `transitions` y catálogo, todo código con grupo y nombre),
`TicketBoardTest` (9), `SupportCustomerContextTest` (5), `TicketQuickCreateTest` (6). Suite de
Soporte completa en verde. Recorrido de navegador `tests/Browser/tickets-simplificados.mjs`
(12 pasos, backend aislado): cola, búsqueda por teléfono, «Resolver y cerrar» formal con medición,
alta desde la ficha con aviso y técnico → Asignado, cambio a simple, cierre simple, celular a
390 px sin desbordar, técnico con «Mis tickets» y «Proponer cierre».

### Deuda aceptada

P-122 (búsqueda sin tildes), P-123 (buscador del alta trae todos los clientes), P-124 (*Editar*
y «Atención» se solapan).

## 134. «Instalado · cliente» sin nombre: equipos en órdenes de prospecto (P-74) — 2026-11-25

### Pedido

Un MIKROTIK LDF 5 (serial `HJ80A5E3779`, Chaguaní) salía en el inventario como *Instalado ·
cliente*, sin nombre. «Hay que poner que está como cliente tal cliente, o que está como
prospecto, porque uno se pierde.»

### Causa raíz

La orden #72 era de un **prospecto** (Javier Manuel Gutiérrez García), no de un cliente.
`InventoryLedger::assignDeviceToInstallation()` copia `installation.customer_id` al equipo y al
kardex, y en una orden de prospecto ese valor es `null`: el equipo quedó `installed` «en casa de
nadie». La etiqueta caía en el genérico *cliente*. Y aunque se convirtiera al prospecto,
`ProspectController::markConverted` le pasaba el cliente a la orden y a sus documentos, **no a
los equipos**: el MikroTik habría seguido sin dueño para siempre, sin salir en la ficha ni poder
retirarse en un ticket. Era P-74, documentado en § 84 y pendiente de decisión.

### Decisión

No se bloquea registrar equipos en la orden de un prospecto (el técnico lo hace en la visita,
antes del alta). En su lugar:

- **Inventario:** `GET /api/inventory` devuelve `installed_for` (`customer`/`prospect`/`unknown`)
  y `holder_label` = *Instalado · Prospecto: Nombre (orden #N)* o *Instalado · Cliente: Nombre*.
  Se resuelve con la relación nueva `InventoryDevice::latestInstallationLine` (la línea de la
  hoja → orden → prospecto). La lista muestra *Aún no es cliente*, el buscador encuentra por
  nombre, y la ventana de eliminar explica qué hacer con un equipo de prospecto.
- **Conversión:** `markConverted` llama a `InventoryLedger::adoptInstallationCustomer()`, que pone
  el cliente de la orden a los equipos de esa hoja que **siguen** `installed` sin cliente (si uno
  ya se movió, su estado actual manda).
- **Kardex:** es append-only, así que **no** se rellena el id. Al leer, un extremo `customer` sin
  id con `installation_id` se nombra con el cliente de la orden (si ya se convirtió) o con el
  prospecto.
- **Pasivo:** `inventory:adopt-converted-prospect-devices` (dry-run; `--apply`) para los prospectos
  convertidos antes del arreglo.

Sin migraciones.

### Detalle técnico

`latestOfMany()` hace un join de la tabla consigo misma: seleccionar `id,device_id` a secas da
*ambiguous column* (sqlite y pgsql). Las columnas del eager load van calificadas con
`installation_equipment.`.

### Pruebas

`tests/Feature/Inventory/ProspectInstalledDeviceTest.php`: etiqueta del prospecto en la lista y
en el kardex, la conversión pasa el equipo al cliente, no se lleva un equipo que ya cambió de
dueño, y el comando de pasivo respeta el dry-run.

### Deuda aceptada

Un equipo de prospecto sigue sin poder retirarse desde un ticket hasta que se convierta (no hay
ticket sin cliente); si el prospecto se rechaza, hay que quitarlo de la hoja antes de firmar.

## 135. Pestaña «Equipos» en la ficha del cliente — 2026-11-26

### Pedido

«Cuando me meto a un cliente me dice qué tickets, documentación, facturación y datos tiene; hay
que agregar una pestaña para ver qué equipos tiene, qué materiales tiene, etc.» Hasta ahora, para
saber qué router tenía un cliente había que ir a Inventario y buscar por su nombre, y los
materiales sólo se veían orden por orden o ticket por ticket.

### Qué se hizo

- **`GET /api/customers/{customer}/equipment`** (`CustomerEquipmentController`, sólo lectura).
  Permiso `view_clients` ∪ `view_support` ∪ `view_inventory`: los tres perfiles necesitan saber
  qué tiene el cliente en casa. Devuelve tres listas:
  - `devices`: equipos con serial `installed` a su nombre, con desde cuándo y en qué orden o
    ticket llegaron (último movimiento `instalacion`, buscado por tipo y no por `to_id`, porque
    los de órdenes de prospecto lo tienen en null; § 134).
  - `materials`: consumibles de sus órdenes y de sus tickets (`out`, sin revertir), sumados por
    producto con el detalle de cada visita.
  - `retired`: equipos que se le retiraron en un ticket, con su estado actual.
- **`CustomerEquipment.vue`** y pestaña **Equipos** en `CustomerEdit.vue`: resumen (equipos en
  casa, valor, materiales distintos), equipos instalados, materiales desplegables y retirados,
  con enlace a la orden o al ticket de origen.

Sin migraciones. Es de consulta a propósito: instalar o retirar sigue pasando por la orden o el
ticket, que es donde queda la firma y el kardex.

### Pruebas

`tests/Feature/Inventory/CustomerEquipmentTabTest.php`: las tres listas (incluye una línea
revertida que no cuenta y un equipo de otro cliente que no sale), cliente sin equipos, cliente
de otro tenant (`404`) y permiso (`403` sin permisos, `200` con `view_support`).

### Versión 1.2.0

Con este cambio se publica **1.2.0** (`config/version.php` + `CHANGELOG.md`). La versión llevaba en
1.1.1 desde el 2026-08-21 con más de 140 PRs encima (§ 52 a § 135) sin numerar, y los tags
`v1.1.0` y `v1.1.1` nunca se crearon en el remoto. La entrada del CHANGELOG resume ese periodo
completo. El tag `v1.2.0` se crea a mano sobre `main` después del merge (P-34).


---

## 136. Reporte de Chaguaní: cuántos hay de un modelo, materiales en Entregas, descontar y buscar instalaciones — 2026-11-26

### Pedido

Cuatro puntos de un mismo cliente (Chaguaní), con captura de *Equipos y existencias* filtrada por
«RG-EW300»:

1. «En instalaciones poner un buscador.»
2. «En Entregas y traspasos deben estar también los materiales de cantidad», y «no veo una forma de
   descontar: mi usuario ingresó mal la cantidad pero no puede quitarlos».
3. «Al filtrar RG-EW300 no me aparece en ningún lado cuántos tengo», y «cuando voy paginando y me
   paso a una página donde ya no hay más, no muestra nada».
4. «Hay más RG-EW300 de los que tengo.»

### Causas

- **(3) El paginador contaba el inventario entero.** En `Inventory.vue`, `totalDevices` y
  `totalPages` salían de `devices` (todo), no de lo filtrado; la página tampoco volvía a 1 al
  buscar. Con 244 equipos y una búsqueda de 25 ofrecía 25 páginas; desde la 4 la tabla quedaba
  vacía y, como el paginador sólo se pinta si hay filas, **sin forma de volver**. Y ninguna cifra
  respondía «cuántos»: las tarjetas contaban **catálogos** (§ 22: *En stock* = modelos, 43), no
  equipos, y no miraban la búsqueda.
- **(4) Probablemente lo mismo, no duplicados.** La lista mezcla los cuatro estados (en bodega, con
  técnicos, instalados, de baja) sin desglose, y el pie decía «de 244 dispositivos» con cualquier
  búsqueda. Duplicados exactos de serial no pueden existir desde el índice único por
  `LOWER(serial)` de KAN-100 (P-44, 2026-09-21). **No se consultó producción** para confirmarlo (las lecturas a `public` se piden
  explícitamente); con el arreglo, las tarjetas dicen cuántos están en bodega, con técnicos,
  instalados y de baja, y la cifra de *disponibles* coincide con la *Existencia* del catálogo.
- **(2a) Entregas abría siempre en «Bodega (sin sucursal)»**, y `holdings()` no devuelve materiales
  para un custodio sin id: un saldo siempre tiene dueño. Antes del PR #344 la página tenía al pie
  la «Entrada de material» con todo el catálogo de materiales; al moverla a *Ingresar al
  inventario*, lo único que quedaba era el panel del origen… que por defecto nunca los tiene.
- **(2b) No existía bajar un saldo de material.** El ledger sólo sabía entrar, traspasar y
  consumir; la baja existía sólo para equipos con serial (`retireDevice`). Un ingreso de 500 m en
  vez de 50 quedaba para siempre (ya anotado para tickets en P-57).
- **(1)** `Installations.vue` sólo filtraba por estado y fechas.

### Qué se hizo

- **Equipos y existencias.** Cinco tarjetas por estado (*Todos/Coinciden*, *En bodega*, *Con
  técnicos*, *Instalados*, *De baja*) calculadas sobre búsqueda + proveedor + sucursal; la primera
  dice cuántos están **disponibles** (bodega + técnicos). Pulsar una filtra la tabla por ese estado.
  Total, páginas y «Mostrando a - b de N (filtrados de M)» salen de lo filtrado; cambiar un filtro
  vuelve a la página 1 y la página nunca queda más allá de la última. Vacío con filtros ofrece
  «Limpiar filtros». Las tarjetas de catálogo (*Proveedores*, *Sucursales*, *En stock*) se quitan:
  esos números viven en *Catálogo* y el menú ya no tiene una sección «Stock» que § 22 usaba de
  argumento. Sustituye la decisión de § 22.
- **Entregas y traspasos.** `GET /api/inventory/holders-summary` (conteo de equipos y materiales
  por custodio). La página abre en la bodega con más existencias, el desplegable *Sale de* dice qué
  tiene cada origen, y si el origen no tiene materiales un aviso lista dónde hay y lleva allá.
- **Descontar material.** `POST /api/inventory/write-offs` → `InventoryLedger::writeOffQuantity()`:
  baja el saldo del custodio hacia `scrap` con motivo obligatorio. **Tipo nuevo `ajuste`** para
  «se ingresó de más»; *dañado / perdido / devuelto* quedan como `baja`. En el kardex el ajuste se
  lee «Corrección de inventario». Botón «Descontar…» en cada material de Entregas, con tope de
  saldo y precisión del producto (`quantityError` de `materialQuantity.js`) y sin perder lo que el
  usuario iba seleccionando para la entrega. **Sin respuesta del servidor** (la petición pudo
  grabarse y perderse la respuesta), la ventana recarga el saldo real y pide revisarlo antes de
  repetir: el kardex no tiene clave de idempotencia y repetir a ciegas descontaría dos veces (el
  mismo riesgo que ya tenía la entrega; P-91 trata su atomicidad, no esto).
- **Instalaciones.** Buscador que filtra lo ya cargado por nombre, cédula, teléfono, correo,
  dirección, técnico, equipo o `#orden`, sin tildes ni separadores, con varias palabras; vive en
  `?q=` para sobrevivir al *Atrás* del navegador.
- `utils/textSearch.js`: la regla de búsqueda que ya tenían copiada `SearchableSelect`,
  `SearchPickerModal` y `InventoryTransfers`, para las páginas de listas (los dos componentes no se
  tocaron).

### Decisiones

| Decisión | Por qué |
|---|---|
| `ajuste` separado de `baja` | Un error de digitación no es una merma. Sumados, cualquier informe de pérdidas mentiría. La columna es `varchar(20)`: **sin migración** |
| El descuento **no** corrige el gasto automático de la entrada (KAN-91) | Descuenta del saldo del custodio, no de una entrada concreta: no sabe cuál fue la equivocada, y adivinar sería mover dinero a ciegas. Si el tenant tiene el gasto activo, la respuesta lo avisa (`warnings`). Queda P-125 |
| Se puede descontar de un custodio borrado | Igual que el traspaso (P-19): lo que manda es la fila de saldo del tenant, que `decrementBalance` ya exige |
| Descontar va en Entregas, no en una pantalla nueva | Lo pidió el cliente «en este mismo apartado», y es la preferencia del usuario: sumar a una pantalla existente antes que agregar menú |
| Búsqueda de Instalaciones en el navegador | La página ya trae todas las órdenes (`GET /installations` sin paginar); buscar en el servidor exigiría paginarla primero. Queda P-126 |
| El enlace «Instalaciones» del detalle no conserva la búsqueda | Sólo el *Atrás* del navegador; llevar `?q=` entre dos pantallas no compensaba |

### Pruebas

- `tests/Feature/Inventory/MaterialWriteOffTest.php` (11): ajuste y baja, tope de saldo, motivo
  obligatorio, precisión, producto por serial, otra empresa (404 / 422 sin tocar su saldo), permiso
  (403 con sólo `view_support`), custodio borrado, gasto automático (avisa y no lo toca) y el
  kardex (`type=ajuste`, «Corrección de inventario»).
- `tests/Feature/Inventory/InventoryHoldersSummaryTest.php` (3): conteos por custodio iguales a
  lo que lista `holdings()`, sin mezclar tenants, permiso.
- `tests/Feature/Ui/InventoryAndInstallationsScreensTest.php` (4): guardas de fuente de las tres
  causas (habrían fallado en `main`) y que Movimientos conozca todos los `InventoryMovement::TYPES`.
- Recorrido de navegador `tests/Browser/inventario-conteos-y-descontar.mjs` (14 pasos, con
  capturas) contra un backend aislado SQLite: los 14 pasaron. La respuesta perdida se simula con
  `Fetch.enable` en etapa *Response* + `Fetch.failRequest`: la petición llega al servidor y se
  graba, y lo que se corta es la respuesta.
- **Lo que encontró el recorrido:** tras un descuento exitoso la ventana se cerraba pero
  `writingOff` seguía en `true` hasta terminar las recargas de saldo; un segundo «Descontar…»
  abierto en ese lapso nacía como «Descontando…» y bloqueado. Ahora se suelta antes de recargar y
  el disponible de la fila se actualiza al instante con `remaining`. El paso lo vigila.

Sin migraciones: se despliega sin `migrate:both`.

### Versión 1.3.0

Función nueva compatible (descontar material, resumen por custodio, buscador): **1.3.0**.

---

## 137. Lo que marca el panel de Roles es lo que vale: técnicos que cierran, cobros con permiso, pruebas opcionales en el simple y administradores como técnicos de instalación — 2026-11-26

### Pedido

Tres puntos del mismo día:

1. «Pruebas técnicas, que sea opcional en el modo fácil.»
2. «En instalaciones, si voy a asignar un técnico sólo me lista los de rol técnico y no también los
   administradores.»
3. «El técnico, si tiene rol técnico, no puede cerrar ni editar un ticket; eso se debe poner en el
   panel de roles.»

### Causas

- **(3) Una segunda puerta que el panel no ve.** Las operaciones de ticket —notas, cambiar estado,
  proponer cierre, cerrar, cierre especial, reabrir, cobros y estadísticas— iban dentro del grupo
  `staff_profile` (`CheckStaffProfile`), que **no miraba permisos**: dejaba pasar los códigos de
  rol `admin`/`staff`. El PR B les había puesto su permiso **encima** (P-45 lo registró como
  deuda). Un técnico con «Tickets · cerrar» marcado veía el botón —la pantalla decide por
  permiso— y la API le respondía 403 «Staff or Admin role required». Editar el contenido
  (`PUT /support/{id}`) nunca estuvo detrás de esa puerta; lo que el técnico no podía era todo lo
  demás, empezando por «Iniciar trabajo».
- **Y al quitarla apareció otro.** El recorrido de navegador con el técnico mostró el cartel rojo
  «No tienes permiso · manage_tenant» al abrir **cualquier** pantalla: `Sidebar.vue` pide
  `GET /tenants/{id}` para la zona horaria del reloj, y desde el cartel global de permisos
  (2026-11-13) ese 403 —que antes se tragaba en silencio— se anunciaba en grande a todo rol sin
  `manage_tenant`.
- **(2)** `CustomerInstallationController::technicians()` y su validación exigían
  `role.code = 'technician'`.
- **(1)** El backend ya no exige medición final en el simple (`exigePruebaFinal()`), pero el
  bloque «Pruebas técnicas» decía siempre «para cerrar hace falta una medición final» y mostraba
  el aviso «sin ella el ticket no se puede cerrar». En el simple eso es falso.

### Qué se hizo

- **Fuera `staff_profile`.** Se eliminó el middleware y su alias; cada ruta queda sólo con su
  `permission:`. Un test (`ninguna_ruta_autoriza_por_codigo_de_rol`) impide reintroducirlo.
- **`ticket_charge`** («Tickets · generar cobros de la visita»), nuevo, en las tres rutas de cobro,
  que eran las únicas sin permiso (P-44). Backfill `2026_11_26_000001` a los roles `admin`/`staff`
  sin comodín —exactamente quien cobraba— y en la matriz por defecto de Staff para las empresas
  nuevas. En pantalla: pestaña *Cobros*, «Cobrar» en las líneas de equipo y el interruptor de cobro
  del alta, con ese permiso (antes, con `ticket_edit`).
- **Técnico de instalación = la regla del técnico de ticket:** superadministrador, permiso
  `ticket_intervene` (los administradores lo tienen) **o** código `technician` (para que ningún
  técnico desaparezca: los roles por defecto de una empresa nueva no traen el permiso). Lista y
  validación usan el mismo método; el desplegable muestra el rol de cada uno.
- **Pruebas técnicas:** el componente recibe del detalle si la final es obligatoria
  (`requires_final_test` del servidor); en el simple dice **Opcional** y no muestra el aviso.
  Mientras el flujo no ha cargado no afirma nada.
- **Reloj del menú:** no pide el tenant sin `manage_tenant` (y va con `silentForbidden`); usa la
  zona por defecto, como ya hacía cuando el 403 era silencioso (P-127).

### Decisiones

| Decisión | Por qué |
|---|---|
| Retirar `staff_profile` en vez de dárselo a los técnicos | Es la decisión D-09 que P-45 esperaba: el usuario pidió que lo gobierne el panel. Dar el código `staff` a los técnicos les habría dado además los cobros |
| Retirarlo **no** amplía el acceso de nadie | El backfill del PR B sólo dio `ticket_note`, `ticket_transition`, `ticket_close` y `ticket_export` a los roles `admin`/`staff`; los demás los reciben sólo si alguien los marca |
| Cobros con permiso propio, no `ticket_edit` ni `view_billing` | Son dinero: `ticket_edit` lo tiene el técnico; `view_billing` se lo quitaría a Staff, que cobra |
| El código `technician` sigue entrando en la lista de técnicos | La regla sólo SUMA: un técnico sin `ticket_intervene` no puede desaparecer de la lista |
| El reloj se queda en la zona por defecto para quien no administra | Ya era así (el 403 era silencioso); hacerlo bien es dar la zona en la sesión (P-127), fuera de este cambio |

### Pruebas

- `tests/Feature/Support/InstallationTechniciansTest.php` (3): quién sale (técnico sin permiso,
  administrador, rol propio con la casilla; no contabilidad, ni abonados, ni inactivos, ni otra
  empresa), el rol en la respuesta, y la validación al asignar (201 / 422).
- `TicketGranularPermissionsTest`: `el_permiso_del_rol_basta_sin_mirar_el_codigo` (reemplaza a la
  que fijaba la puerta vieja), sin rutas de ticket sin permiso, ninguna ruta por código de rol,
  cobros con `ticket_charge`, y el backfill (a quién sí, a quién no, idempotente, reversible).
- `ApiAuthorizationTest`: entran las siete operaciones que esperaban a P-45 (usuario de código
  `custom`).
- `tests/Feature/Ui/TicketRolesAndMeasurementsScreensTest.php` (4): guardas de fuente.
- Suites: `tests/Feature/Support` 580, `Auth` 79, `Ui` 26.
- Recorrido de navegador (sólo en el scratchpad, backend SQLite aislado, flujo simple): un técnico
  de código `technician` con «cerrar» y «notas» agrega una nota y cierra con «Resolver y cerrar»
  sin medición; sin `ticket_charge` no ve *Cobros*; no aparece el cartel de permisos; y el
  desplegable de Instalaciones lista *Admin Demo*, *Ana Sede* (Administrador sede) y *Técnico
  Demo*, sin Contabilidad.

**Despliegue:** `migrate:both` **antes** del código (la migración sólo añade `ticket_charge` al
JSON de roles; el código viejo no lo mira). Al revés, Staff se queda sin cobrar hasta migrar.

### Versión 1.4.0

Cambio de permisos compatible (nadie pierde nada; los ISP ganan control) y permiso nuevo:
**1.4.0**.

---

## 138. El técnico ve sólo sus equipos: en la orden, en el ticket y en «Mis equipos» — 2026-11-26

### Pedido

«Algo súper importante: el rol técnico sólo debe poder ver los equipos que están asignados a él
cuando los vaya a usar para tickets, instalaciones o ver el inventario.»

### Qué veía el técnico hasta hoy

| Dónde | Qué veía |
|---|---|
| Orden o ticket de **otro** técnico | Lo suyo **y lo del técnico asignado**: la excepción pensada para que la secretaria capture en oficina valía para cualquiera que abriera la hoja, y además le dejaba descargarlo |
| Orden o ticket, con «Ver inventario» en su rol | Además, **todas las bodegas** |
| Inventario | Nada propio: la única forma de que viera lo que carga era darle «Ver inventario», que le abría **todo** (bodegas, lo de los demás, entregas, movimientos) |
| API `GET /inventory` y `/inventory/{id}` | Abiertas con `view_support`: cualquiera de soporte podía pedir el inventario entero |

### Qué se hizo

- **`canTakeFrom()`**: lo del técnico asignado a la orden o al ticket, sólo para quien administra
  inventario (`view_inventory`). Lo suyo, siempre; las bodegas, como antes, sólo con
  `view_inventory`. Las dos listas de «disponible» (`allowedSources()`) añaden al técnico asignado
  preguntándole a `canTakeFrom()`, así lo que se ve y lo que se puede tomar no se separan.
- **Permiso nuevo `view_own_inventory`** («Ver sólo mis equipos») y **`GET /inventory/mine`**:
  equipos y materiales del usuario de la sesión, sin precios salvo para quien administra. Pantalla
  **Mis equipos** (`InventoryMine.vue`): cuántos de cada modelo, serial/MAC, materiales con su
  cantidad, buscador; sólo lectura. En el menú, quien no tiene `view_inventory` ve *Inventarios →
  Mis equipos* y nada más; quien administra conserva sus cinco entradas.
- **Backfill `2026_11_26_000002`**: `view_own_inventory` a los roles `technician`, y en la matriz
  por defecto del técnico.
- **`GET /inventory` y `/inventory/{id}`** pasan a `view_inventory` (sólo las usaban las pantallas de
  gestión).
- El router acepta `meta.permission` como arreglo (OR).
- Textos: el aviso de «saldo que no puedes tomar» y los mensajes de custodia ya no mandan al
  técnico a *Entregas y traspasos*, que no puede abrir.

### Decisiones

| Decisión | Por qué |
|---|---|
| La excepción del técnico asignado queda **sólo** para `view_inventory` | Es la captura en oficina (secretaria, administrador), que tiene ese permiso en las matrices por defecto. Un rol de soporte sin inventario pierde la captura de lo del técnico: lo registra el técnico, o se le da el permiso |
| Permiso que **concede** (`view_own_inventory`), no uno que restrinja | Los permisos sólo suman (la unión rol ∪ usuario nunca revoca). Para ver sólo lo suyo, el técnico tiene que tener éste y **no** `view_inventory`: lo ajusta cada ISP en Roles; no se le quitó `view_inventory` a ningún rol |
| «Mis equipos» es una pantalla propia y sólo para quien no administra | Mezclarla en *Equipos y existencias* con modos haría esa pantalla más difícil; y el menú de quien administra sigue en cinco entradas |
| El catálogo de planificación conserva los totales de la empresa | Planificar no es usar y la oficina sin `view_inventory` los necesita; sin serial, custodio ni precio. Queda como P-128 por si el ISP no los quiere |

### Pruebas

- `tests/Feature/Inventory/TechnicianSeesOnlyOwnEquipmentTest.php` (8): en la orden y en el ticket
  de otro técnico, el técnico ve y descarga sólo lo suyo (422 con el equipo ajeno); el asignado no
  ve la bodega; la oficina conserva lo del asignado y la bodega; *Mis equipos* sin precio para el
  técnico y con precio para quien administra; `/inventory` y `/inventory/{id}` 403 con soporte; sin
  ninguno de los dos permisos, 403; y el backfill. Las dos primeras **fallan con el código
  anterior** (comprobado).
- Guarda de pantalla en `InventoryAndInstallationsScreensTest`.
- Suites: `Inventory` 232, `Support` 580, `Auth` 79, `Ui` 26 — ninguna prueba previa dependía de la
  excepción para un técnico.
- Recorrido de navegador (scratchpad, SQLite aislado): el técnico ve *Inventarios → Mis equipos* como
  única entrada, sus 2 ONU y 25 m de cable sin precios, `/inventory` lo devuelve al inicio, y en el
  ticket de otro técnico el buscador dice «2 a tu alcance».

**Para el ISP que lo pidió:** si su rol Técnico tiene «Ver Inventario», hay que desmarcarlo en Roles
(el backfill ya le dio «Ver sólo mis equipos»). Sin eso el técnico sigue viendo todo, porque así lo
dice su rol.

### Versión 1.5.0

Función nueva (Mis equipos) y regla de visibilidad compatible: **1.5.0**.

---

## 139. Un pago reenviado no entra dos veces, y el repetido avisa (KAN-128 · P-54, parte A) — 2026-11-30

### El problema

Registrar un pago sobre un cliente cortado confirma la transacción del pago y **después** abre la
reconexión SSH dentro de la misma petición (`registerPayment` → `reactivateIfCleared`). Si el
router tarda, el gateway devuelve 504 aunque el pago ya entró. El cajero cree que no entró y lo
cobra otra vez, y hasta hoy dos pagos idénticos entraban sin una sola advertencia. P-54 lo
dejó anotado en el § 74 como «la red de seguridad que falta pase lo que pase».

La tarjeta se partió en dos. **Esta es la parte A**: que el reintento no cuente el dinero dos
veces. La parte B, acotar el tiempo del SSH, es otra sesión y sigue pendiente.

### Qué se hizo

- **`payments.client_request_id`** varchar(64), nulable, con **UK `(tenant_id,
  client_request_id)`** (`2026_11_30_000001`, sólo aditiva). Es el patrón de las líneas de
  equipo del § 111, reusado tal cual: columna, índice y nombre de campo.
- **`BillingService::registerPaymentOnce()`**, con la forma de `InventoryLedger::once()`, en este
  orden: (1) si la clave existe en el tenant de la sesión, devuelve ese pago; si llega con otros
  datos, `PaymentRequestKeyMismatchException`. (2) Aviso de duplicado
  (`findPossibleDuplicatePayment`): `PossibleDuplicatePaymentException`. (3) `registerPayment()`
  con `catch (UniqueConstraintViolationException)`, que vuelve a buscar y devuelve el ganador.
- **Controlador.** 201 igual que antes más `replayed: false`; 200 `replayed: true` sin fila
  nueva ni reconexión; 409 `possible_duplicate` con `existing`; 422 `request_key_mismatch`.
- **`reconnectionSnapshotFor()`.** En la repetición, `reactivation` no va vacío: se arma
  **sin red ni SSH** desde la entrada `payment.reconnection` de ese pago en `audit_logs` (que
  lleva el `correlation_id` original), cruzada con `pendingReconnectionFor()` y el perfil.
  `can_retry` sigue la regla del 201.
- **`confirm_duplicate`.** `registerPayment()` recibe el pago anterior como **parámetro**, no
  como clave de `$data`, y escribe `payment.duplicate_confirmed` **dentro de su transacción**.
- **Pantalla.**
  - La clave nace al abrir el formulario.
  - Ante un 504 o un corte de red no se limpia nada y el aviso dice que repetir es seguro.
  - Editar monto, fecha, referencia o forma de pago con la clave ya enviada, o cambiar de
    cliente, cambia la clave.
  - El 409 abre «Posible pago repetido» con monto, fecha, referencia, quién y cuándo, y los
    botones «No registrar» y «Registrar de todas formas».
  - `newRequestKey()` pasa a `utils/requestKey.js` y `materialQuantity.js` lo reexporta.

### Decisiones

| Decisión | Por qué |
|---|---|
| `varchar(64)`, no `uuid` nativo | Es el patrón existente. Además, fuera de un contexto seguro (http en la LAN) `newRequestKey()` no genera un UUID válido, y una columna `uuid` de PostgreSQL lo rechazaría con un 500 |
| Primero la repetición, después el aviso | Si no, el reintento de un pago que sí entró recibiría un 409 **sobre sí mismo**. El aviso además excluye el pago con la misma clave: si se cuela entre las dos consultas, lo resuelve el índice, no un 409 falso |
| La carrera la gana el índice, no la consulta | Dos peticiones con la misma clave pasan las dos la búsqueda; sólo una inserta. La otra revierte su transacción **entera** (también las asignaciones) y responde con la ganadora |
| Clave reusada con otros datos → 422, nunca `replayed` | Devolver el pago viejo como si fuera el que el cajero acaba de digitar le haría creer que entró otra cosa |
| Referencia comparada sin espacios en los extremos y sin mayúsculas; «sin referencia» = ninguno de los dos la tiene | Un comprobante nuevo contra un pago sin comprobante no es el mismo dinero |
| Ventana de 10 min sólo sin referencia (`DUPLICATE_WINDOW_MINUTES`) | El reintento tras un 504 llega en segundos o minutos. Sin comprobante, dos pagos iguales en días distintos suelen ser legítimos |
| La forma de pago no entra en la regla del aviso | Así lo pide la tarjeta. Dos pruebas de `PaymentMethodLinkTest` registraban dos pagos iguales sin referencia que sólo cambiaban la forma de pago, y ahora el segundo lleva su propia referencia; lo que prueban (el enlace) no cambió |
| El estado de reconexión de la repetición sale de `audit_logs` | `suspension_action_logs` no tiene `correlation_id`, y añadírselo tocaba el camino SSH (parte B). La entrada `payment.reconnection` se busca por `model_id` y lleva el `correlation_id` original. Mientras la reconexión original no termine, el resumen dice «sin resultado todavía» y no ofrece reintento, salvo que haya una pendiente vigente |
| La auditoría del duplicado confirmado va dentro de la transacción y sin `try/catch` | Es la única constancia de un duplicado registrado a sabiendas: o entran los dos o ninguno |

### Deuda aceptada a conciencia

- **El aviso de duplicado no es atómico.** Dos pagos idénticos con claves distintas enviados a
  la vez pueden entrar los dos. Es un aviso y no una restricción; la garantía dura la da la
  clave. Anotado en P-54 y en API_REFERENCE.
- **Sin clave no hay protección contra el reenvío**, sólo el aviso. Los clientes de la API que
  no la mandan siguen como antes.

### Pruebas

- `tests/Feature/Billing/PaymentIdempotencyTest.php` (17):
  - repetición: 1 fila, 1 asignación y `reactivateIfCleared` espiado una sola vez;
  - reconexión pendiente leída sin escribir nada, con `can_retry` por la regla del 201;
  - una pendiente ya resuelta se informa como `ya_reactivado`, y un cliente no cortado como `no_aplica`;
  - referencia normalizada al repetir, y el reintento con referencia no recibe 409;
  - reintento de «Registrar de todas formas» sin duplicar la auditoría;
  - clave reusada con otro monto, fecha, cliente, referencia o forma de pago da 422 y 1 fila;
  - la clave de otro tenant no se devuelve;
  - **la carrera perdida**: un `DB::listen` inserta la fila rival justo después de la búsqueda,
    el índice rechaza la escritura y responde el ganador;
  - el índice en el motor;
  - sin clave, como hoy.
- `tests/Feature/Billing/PossibleDuplicatePaymentTest.php` (14): misma referencia (normalizada
  y horas después), ventana sin referencia en 9:59 y 10:01, otro monto, cliente, fecha o
  referencia, pago anulado, otro tenant, sin clave, y `confirm_duplicate` con su auditoría. La
  auditoría no se puede fabricar desde el cuerpo.
- `tests/Feature/Billing/PaymentIdempotencyPostgresTest.php`: la carrera **real** con dos
  procesos sobre PostgreSQL (`tests/Support/Concurrency/payment_writer.php`). A registra y
  retiene la transacción; B queda esperando en el índice y devuelve el pago de A. Sólo corre en
  el job de PostgreSQL del CI.
- Suite completa: **2172 pasan, 9 omitidas** (base: 2141 pasan, 8 omitidas). La omitida nueva
  es la de PostgreSQL, que en SQLite se salta.
- Recorrido de navegador `tests/Browser/pago-repetido.mjs` (9 pasos, backend SQLite aislado):
  pago normal, aviso, «No registrar» sin crear nada, «Registrar de todas formas», respuesta
  perdida (`Fetch.failRequest`) con el botón bloqueado en vuelo y reintento que devuelve «ya
  estaba registrado» (+1, no +2), y el monto corregido tras el 504 que entra como pago nuevo.

### Lo que sigue abierto

La parte B de P-54: con un router lento el 504 sigue ocurriendo. Ahora es inofensivo para el
dinero, pero el cajero sigue sin ver el desenlace de la reconexión en ese momento.
---

## 140. La corrida mensual se cortaba entera por el error de un solo cliente — 2026-10-02

> **Portado a `main` el 2026-11-30 (KAN-129, rescate R1 de `develop`)** desde `c7b8f6a` (PR #302),
> donde era el § 89. Ese número en `main` es el del candado de 24 h (#301); la deuda que abre
> esta entrada se renumeró de P-129…P-132 a P-129…P-132 por el mismo choque.

**Contexto.** Auditoría de sólo lectura en producción, tenant 19, octubre de 2026. Los routers
57 y 58 debían correr el 2026-10-01 a las 09:00 UTC y no tienen ninguna mensualidad de octubre;
el router 59, del mismo tenant, sí emitió 83, repartidas entre las 09:00 y las 22:50 UTC.
`billing_action_logs` no tiene filas de octubre y la configuración de facturación no cambió desde
septiembre. El scheduler corre. **La causa exacta no está declarada**: faltan los logs de
producción de esa ventana.

### Lo que se encontró en el código

Sólo `createMonthlyInvoiceFor()` estaba dentro del `try/catch` de cada cliente. Todo lo de antes
—la factura de sólo adicionales (`issueAdditionalOnlyInvoice`), la primera factura
(`resolveFirstInvoiceCharge`), el tope, las consultas del cliente— y todo lo del router
—día, hora, vencimiento, tope— quedaba **fuera**. Una excepción ahí:

1. salía de `generateMonthlyInvoices()` y cortaba la corrida para **todos** los routers que
   venían después, de cualquier tenant;
2. no escribía nada en `billing_action_logs`;
3. el comando la atrapaba (`catch (\Exception)`) y sólo la imprimía en la consola, que el
   scheduler descarta: **ni siquiera quedaba en `laravel.log`**. Un `\Error` (TypeError…) sí
   llegaba al log por el manejador de Laravel.

Además los routers se recorrían **sin `ORDER BY`**: en PostgreSQL el orden es el físico y cambia
con cada UPDATE, así que el punto donde moría la corrida podía moverse de una hora a otra.

### Corrección (rama `fix/billing-corrida-resiliente`, sobre § 88; sin desplegar)

- Cada cliente va dentro de su propio `try (\Throwable)`: el fallo queda en el log con la traza
  y en `billing_action_logs` como `failed`, y la corrida sigue con el siguiente.
- La ruta de sólo adicionales registra con su propia acción,
  `generate_additional_only_invoice`. `billing:retry-failed` sólo reintenta mensualidades; antes
  habría agotado esas filas con «No active billable service plan» y se perdía el motivo real.
  Las reintenta la corrida horaria, que marca `success` cuando emite.
- Cada router va dentro de su propio `try`: un router roto no frena a los siguientes. No deja
  fila (P-130); lo reintenta la corrida siguiente.
- Routers en orden fijo por id. Se quitó la carga anticipada de `customers` de **todos** los
  routers, que nadie usaba.
- Log por router: `Router N — start: X billable customer(s)` y `Router N — done: … peak memory
  M MB`. Un fatal (memoria, proceso matado) no es atrapable (P-129); estas líneas dicen dónde
  murió.
- `billing:generate-monthly` registra en el log cualquier `\Throwable` y sale con 1 si hubo
  fallos (`lastRunFailures()`), en vez de un «Successfully» engañoso. `POST
  /billing/run-monthly` devuelve el **número** de errores; el detalle no, porque la corrida
  recorre todos los tenants.
- `billing:retry-failed`: un reintento que revienta fuera del `try` de
  `retryFailedInvoice()` suma un intento con su backoff y no frena el lote.
- Defecto de paso: `markActionLogFailed()` / `markActionLogSuccess()` buscaban la fila con
  `where('period_start', 'Y-m-d')` sobre una columna con cast `date`. En SQLite no la
  encontraban: un segundo fallo chocaba con la única y un éxito posterior no la cerraba. Ahora
  `whereDate`, como `isRegenerationSuppressed()`. En PostgreSQL el comportamiento no cambia.

**Pruebas:** `MonthlyRunResilienceTest` (7). Ejecutadas contra el código anterior, las siete
fallan con la excepción escapando de la corrida.

### Deuda aceptada

P-129 (fatales), P-130 (fallo de router sin fila), P-131 (fila de adicionales que no se cierra),
P-132 (avisos sincrónicos dentro de la corrida).

---

## 141. La cartera solo cubre lo que la factura todavía debe (P-103) — 2026-10-16

> **Portado a `main` el 2026-11-30 (KAN-129, rescate R1 de `develop`)** desde `223615b` (PR #332),
> donde era el § 118. Los § 113 y § 116 que cita son los mismos en las dos ramas.

**El caso.** Tras KAN-124 (§ 116), la cartera ya no tocaba los abonos de Facturación, pero
seguía asignando `min(recibido, total)` sin restar lo que ya saldaba la factura por otro lado.
Factura de $100.000 saldada en Facturación + «Valor recibido» $20.000 en la cartera: quedaban
$120.000 asignados sobre un total de $100.000. El saldo se recortaba a 0, el exceso no llegaba
a saldo a favor y la auditoría de libros podía denunciarlo.

**Decisión (dev, 2026-10-16; el usuario la delegó).** Había dos caminos: asignar solo el
faltante y acreditar el resto, o rechazar. Se combinan según **de dónde viene el resto**:

- **Sin abonos de Facturación**, lo que pasa del total es un cobro de más del instalador. Es
  dinero real y se vuelve saldo a favor, como desde § 113. No cambia.
- **Con abonos de Facturación**, el exceso casi siempre es **el mismo dinero anotado dos veces**:
  en caja y en la cartera. Acreditarlo le daría al cliente un saldo que nunca entró, y en
  silencio. Se rechaza con 422 en `payment_received`, con el máximo permitido en el mensaje. Si
  el cliente pagó de más de verdad, el excedente se registra en Facturación, donde ya está la
  factura saldada.

Rechazar es reversible y ruidoso: quien guarda corrige el valor. Acreditar de más es silencioso
y se descubre en una conciliación de caja, meses después.

**Qué se hizo.**

- `disponibleParaCartera()`: total − asignaciones de **otros** pagos − saldo a favor aplicado
  − faltantes de abonos parciales ya arrastrados. Es el mismo cálculo que el recálculo de
  `balance_due`, pero sin el pago de la cartera. La asignación del pago de la cartera es
  `min(recibido, disponible)`.
- `exigirQueNoDupliqueFacturacion()`: si hay abonos ajenos y lo recibido pasa de lo
  disponible, lanza `ValidationException`. El controlador envuelve orden + factura en una
  transacción, así que **la orden tampoco se guarda**. La pantalla ya muestra el error de
  `payment_received` debajo del campo y no hubo que tocar el frontend.
- Un abono **parcial** en Facturación cierra la factura y manda el faltante a la mensualidad
  (`carryOverShortfall`). Desde entonces la cartera no puede subir lo recibido, pero sí volver
  a guardar el mismo valor.

**Pruebas** (`InstallationPaymentOwnershipTest`, ahora 8 casos): factura saldada + valor
recibido → 422 sin efectos y con la auditoría limpia; abono parcial → no se puede subir, sí
repetir; sin abonos, el cobro de más sigue siendo saldo a favor; por la API → 422 y la orden no
queda guardada. Contra el código de § 116, los dos casos nuevos del servicio fallan.

**Efecto en datos viejos.** Una factura de instalación que hoy ya está sobreasignada (por el
defecto anterior) da 422 al volver a guardar su cartera con un valor recibido mayor que el
disponible. Es intencional: obliga a corregir el valor en vez de perpetuar el descuadre.

---

## 142. Rescate R1 de `develop`: la corrida resiliente y la cartera de P-103 llegan a `main` (KAN-129) — 2026-11-30

**Contexto.** Entre octubre y noviembre se trabajó en `develop`, que nunca se integró a `main` y
se borró de GitHub (respaldo: `backup/develop-cno`, 01d8ad3; base común con `main`: b258478,
#337). Esta entrega (R1) porta **solo** dos arreglos de facturación; R2 (tickets/CNO) y R3
(flujo `develop`, Boost, skills) van aparte.

| Commit en `develop` | Qué hace | En `main` |
|---|---|---|
| `c7b8f6a` (PR #302) | La corrida mensual sigue aunque falle un cliente o un router | § 140 |
| `223615b` (PR #332) | La cartera solo cubre lo que la factura todavía debe (P-103) | § 141 |

**Estrategia.** `git cherry-pick -x` de los dos, en orden: el código entró **sin conflictos** y
conserva autoría, fecha y el hash original. Solo chocaron la bitácora y MEJORAS.

**Qué ya estaba en `main`.**

- **#300 no se solapa: es el padre de `c7b8f6a`.** `c7b8f6a^` es el merge de #300 (f97c577):
  `MonthlyInvoiceAlreadyExists`, `withMonthlyInvoiceLock()` y la puerta única de la
  mensualidad ya estaban, y la corrida resiliente se apoya en ellos.
- **#301 es hermano** (salió del mismo #300 el mismo 2-oct). En código toca otras líneas
  (candados del planificador, hora de `auditMonthlyBilling`). Lo que sí chocó fue la
  **numeración**: los dos usaban el § 89 y P-87…P-90.
- **KAN-128** (§ 139) cambia `registerPayment*`; la corrida y `markActionLog*` están en otras
  zonas de `BillingService`. El diff de `registerPayment*` contra `main` es vacío.
- Ninguno de los dos commits trae migración: `billing_action_logs.action` es `varchar(64)` sin
  CHECK, y `generate_additional_only_invoice` entra tal cual.

**Renumeración** (siguiente libre de cada serie en `main`, sin huecos):

| En `develop` | En `main` |
|---|---|
| Bitácora § 89 (corrida resiliente) | § 140 |
| Bitácora § 118 (P-103) | § 141 |
| MEJORAS P-87, P-88, P-89, P-90 de `c7b8f6a` | P-129, P-130, P-131, P-132 |
| Trampa #67 de MANUAL_DESARROLLADOR | #70 |

Del lado de `develop` se descartaron las entradas ajenas a estos commits que venían en el
contexto del conflicto: el § 117 (flujo `develop`), su P-104 y su P-105…P-108 (los mismos
cuatro de `c7b8f6a` renumerados allá).

**Código de salida y planificador.** Desde § 140, `billing:generate-monthly` sale con 1 si
falló un cliente o un router. Se revisó qué cuelga de ese comando en `main`: solo
`hourly()->withoutOverlapping(55)`. No hay `onFailure`, `emailOutputOnFailure` ni
`pingOnFailure`. Con salida 1, el planificador de Laravel:

1. reporta `Scheduled command [...] failed with exit code [1]` al manejador de excepciones,
   o sea, al log;
2. emite `ScheduledTaskFailed`, que nadie escucha;
3. suelta el candado igual que con salida 0.

El latido (`system:heartbeat`, Healthchecks, `/health`) es otro comando y no lee esa salida. Una
corrida parcial **no** se confunde con un planificador caído. Lo que sí hace: un cliente que
falla siempre produce esa línea de error en cada hora (P-134).

**Pruebas.**

- `MonthlyRunResilienceTest` (7) e `InstallationPaymentOwnershipTest` (8) pasan sobre `main`.
- `BillingRescueCoexistenceTest` (2, nuevo):
  - una corrida con un cliente que lanza → los demás, de dos routers, se facturan, queda la
    fila `failed` y el comando sale con 1; la hora siguiente lo recupera sin duplicar;
  - un abono de Facturación **reenviado** por la vía de KAN-128 (`replayed`, sin segunda
    asignación) → la cartera solo cubre su faltante y el exceso da 422 por la API, con la
    orden intacta y la auditoría de libros limpia.

  Contra el código de `main`, los dos fallan.
- Recorrido de navegador `tests/Browser/rescate-facturacion.mjs`. Es autocontenido: SQLite
  desechable, siembra propia y un administrador de prueba con contraseña aleatoria por
  corrida.

**Despliegue.** Sin migraciones. No desplegar en las horas previas a una corrida mensual.

## 143. Tablero con mediana, P90 y P95, y exportación de tickets (PR #7 de CNO) — 2026-11-03

> Portado en KAN-129 desde 704cb65 (`develop`): era el § 121 allí. Las cifras de esta entrada
> describen el port tal cual; el remapeo al modelo de tickets de `main` está en la siguiente sección.

**Por qué.** Era el siguiente PR del seguimiento de CNO (F1-18, F1-19, F1-20). El tablero de soporte
solo mostraba el promedio de resolución en días, y un promedio solo esconde la cola: nueve tickets
de 2 horas y uno de 20 días promedian casi dos días. Además no había forma de exportar tickets, y los cortes
de «este mes» y de la tendencia se hacían en UTC, así que desde las 19:00 del último día el tablero
ya contaba el mes siguiente.

**Qué se hizo.**

- `GET /api/support/statistics` pasa a `SupportReportController`. Conserva todas sus claves y añade
  `resolution_time` y `closure_time` (count, promedio, mediana, P90, P95 en horas y `excluded`),
  `timezone`, `filters` y `filter_options` (routers y sectoriales del ISP).
- `GET /api/support/export` es nuevo: CSV de todos los tickets del filtro, con el diagnóstico en
  código y etiqueta por separado, fechas en America/Bogota y horas hasta resolución y cierre.
- Los dos aceptan los mismos filtros (`TicketReportFilters`), incluido el de infraestructura:
  router de la ficha del cliente y sectorial del ticket.
- `ExportsCsv` gana `csvText()`, que neutraliza la inyección de fórmulas, y `csvDateTime()`.
- La pantalla *Soporte → Estadísticas* tiene filtros, la tabla de tiempos y el botón «Exportar CSV».

**Decisiones.**

- **`PERCENTILE.INC`** (interpolación lineal) y no «rango más cercano», porque es lo que obtiene el
  cliente si recalcula en Excel con la exportación.
- **Solo dos tiempos.** El § 17 pide también primera atención, diagnóstico, asignación y llegada.
  No tienen timestamp propio, y sacarlos del historial sería fijar una definición que nadie dio.
  F1-19 queda cumplido para los tiempos que el modelo registra; el resto del § 17 sigue abierto.
- **Duraciones negativas fuera**, contadas en `excluded`: vienen de datos importados y moverían la
  mediana sin aviso.
- **Permiso `ticket_export` para las dos rutas** (Auditor / gerencia, § 18). Las opciones de
  router y sectorial vienen en la respuesta para no exigirle `manage_routers` ni `view_sectorials`.
- **Archivados fuera**, igual que ya hacía el tablero.

**Pruebas.** `tests/Unit/Support/TicketMetricsTest.php` (7, contra un conjunto conocido y los valores
de Excel) y `tests/Feature/Support/TicketReportsTest.php` (15: percentiles, cierre aparte,
duraciones negativas, mes de Bogotá, filtro por router, opciones solo del ISP, 422 por fechas
invertidas, permiso, contenido del archivo, filtros de infraestructura, corte por día de Bogotá,
aislamiento entre ISP y archivados, fórmula neutralizada, tablero y archivo cuentan lo mismo).

**Deuda anotada.** Los CSV de Finanzas no neutralizan fórmulas (MEJORAS P-135).

## 144. KAN-129 · R2a: las métricas de tickets, remapeadas al flujo de `main` — 2026-11-30

**Por qué.** `develop` nunca se integró a `main`. El § 143 trae el PR #7 (704cb65) con
`cherry-pick -x`; este paso lo hace correcto sobre el modelo de tickets que `main` rehízo después
(#345–#348, #352): modo simple/formal por ISP, 22 estados, reapertura que conserva `closed_at`.

**Lo que estaba mal al llevarlo tal cual.**

- En un ISP **simple** el «tiempo hasta resolución» salía vacío y «Resueltos este mes» en 0: el
  simple cierra desde «En proceso» y nunca pasa por `servicio_restablecido`, que es lo único que
  estampa `resolved_at`.
- Un ticket **reabierto** y todavía vivo entraba en el tiempo de cierre con la fecha de su cierre
  anterior, porque la reapertura no la borra (§ 19.5).
- «Resueltos este mes» exigía estar hoy en un estado «resuelto»: lo ya restablecido **y cerrado**
  no contaba.
- `statistics` sin `tenant_id` devolvía los tickets de todos los ISP a cualquiera con el permiso.

**Qué se hizo.** Ver ARQUITECTURA § 15.9 (tabla de definiciones). En corto: solución =
`resolved_at` o, si no, el cierre vigente (`from_closure` dice cuántos); cierre = sólo tickets hoy
cerrados; «Resueltos este mes» por el momento de solución; `by_status` con etiquetas simples en el
modo simple; filtro `status_group`; `workflow_mode` en la respuesta. El CSV agrega «Solución
medida por», «Horas en espera» (del historial) y «Reaperturas», y sigue por streaming sin tope.

**Decisiones.**

- **Las esperas cuentan** (calendario), igual que en `develop`. Descontarlas exige decidir cuáles
  son imputables al cliente; queda en MEJORAS P-136 con la columna «Horas en espera» como insumo.
- **Asimetría con la reapertura, aceptada y documentada**: en el formal la solución es el primer
  restablecimiento; en el simple, el último cierre.
- **Tenant**: el superadministrador de plataforma (`users.is_superadmin`, columna de producción
  que ninguna migración crea) conserva el tablero sin ISP; cualquier otro usuario sin ISP recibe
  403. La exportación exige ISP siempre: un CSV con clientes de todos los ISP no se genera.
- **Cédula** se conserva en el CSV: `main` la muestra completa en la ficha del ticket
  (`customer-context`, `ticket_view`) y no la enmascara en ningún sitio.

**Trampa encontrada.** `TicketCatalogs::vigentes()` exige `valid_from <= now()`. Un test que fija
`Carbon::setTestNow()` en una fecha anterior a la siembra del catálogo ve todos los estados como
inválidos («The selected status is invalid»). Trampa 72 del MANUAL_DESARROLLADOR.

**Pruebas.** `TicketReportsMainModelTest` (10, transiciones por los endpoints reales con el reloj
fijado): espera que cuenta y su peso en el CSV, espera abierta y filtro por grupo, simple vs
formal, aislamiento del CSV entre ISP, sin ISP / superadmin de plataforma, sin permiso, reabierto
vivo y duplicado, reabierto y vuelto a cerrar en los dos modos. `TicketMetricsTest` +3 (minutos en
espera). `TicketReportsTest` adaptado (el cierre exige ticket cerrado; columna «Horas hasta
solución»). Recorrido de navegador `tests/Browser/metricas-tickets.mjs`.

**Despliegue.** Sin migraciones. Sólo lectura.

---

## 145. «Ya tienes otro equipo registrado con este serial» dice cuál y dónde está — 2026-12-02

**El caso.** Tenant 19, 2026-12-01 por la tarde. Una operadora digitó 56 seriales VSOL en
*Ingresar al inventario → Equipos con serial* y **todas** las filas volvieron con «Ya tienes otro
equipo registrado con este serial». Ella aseguraba haber borrado antes «todos los de ese tipo» y
temía perder el trabajo de la tarde si cerraba la pantalla.

**Lo que había en la base** (consultas de solo lectura que el usuario corrió en el editor SQL):

- 66 VSOL en el tenant: 60 en bodega y 6 instalados. Ninguno huérfano (`stock_id` NULL).
- Los 56 de la pantalla estaban **todos** cargados: 55 en el modelo 45 («ROUTER V2801S-»),
  ingresados el **2026-11-11 entre las 16:55 y las 17:27**, y 1 en el modelo 26 («V2801SC»).
  Ninguno tenía movimientos distintos de la entrada, líneas de ticket ni de instalación.
- **No hubo borrado.** En *Equipos y existencias* se borra de uno en uno y la pantalla muestra el
  rechazo si lo hay; no existe un borrado masivo que pudiera haber fallado en silencio.
- Tres equipos del lote de noviembre siguen en bodega y no estaban en la pantalla de ella
  (`VSOL00239C48`, `VSOL0023A21C`, `VSOL0023AD48`): queda que el ISP los revise físicamente.

**La causa no es un error de datos: es el mensaje.** El 422 era correcto, pero no decía nada que
le permitiera a ella entender que esos equipos ya estaban en el inventario y que podía cerrar la
pantalla sin perder nada. El diagnóstico costó una tarde y cinco consultas en producción.

**Hipótesis descartada en el camino: el modelo borrado.** `InventoryStockController::destroy()`
borra sin comprobar nada y `inventory_device.stock_id` es `SET NULL`, así que borrar un modelo deja
sus equipos **huérfanos con el serial ocupado**. Encaja con «borré todos los de ese tipo», pero
la consulta mostró 0 huérfanos. Es un bug real aunque no fuera este caso, y además
`inventory_balances.stock_id` es `CASCADE` (borrar un material borra los saldos de cada técnico).
Queda como **P-138**, sin resolver en esta entrega.

**Qué se hizo.** `uniqueIgnoringCase()` busca el `id` del equipo que choca en vez de un
`exists()`, y `existingDeviceSummary()` arma la cola del mensaje:

```
Ya tienes otro equipo registrado con este serial: ROUTER V2801S- · en bodega (Bodega Norte) ·
ingresado el 11/11/2026. Ya está en el inventario: no hace falta cargarlo otra vez.
```

- **Dónde está**: reutiliza lo mismo que la lista de equipos (`userName()`, `installedFor()`,
  `installedLabel()`), así que «instalado · Prospecto: … (orden #N)» sale igual que en la lista.
- **De baja** cambia el consejo («conserva su serial para no perder su historial»): ahí decir «ya
  está en el inventario» sería falso.
- **Sin modelo** es el huérfano de P-138: el mensaje al menos lo nombra.
- **Fecha en America/Bogota** (`ZONA_OPERADOR`, la convención de `TicketMetrics::ZONA`). La base
  guarda en UTC: el lote de las 17:27 del 11 en Bogotá son las 22:27 UTC, todavía el 11, pero una
  carga después de las 19:00 saldría con la fecha del día siguiente.
- **Sin fuga entre empresas**: la búsqueda ya filtra por `tenant_id`; el modelo se carga con
  `withoutTenantScope()` por `id` solo después de ese filtro.
- **Sin cambios en el frontend**: *Ingresar al inventario* y la ficha del equipo ya muestran
  `errors.serial[0]` / `errors.mac[0]` tal cual, debajo de la fila.

**Contrato.** El texto exacto anterior desaparece (API_REFERENCE, contrato de `/api/inventory`).
El prefijo se conserva sin el punto final; quien comparaba el texto completo debe mirar el prefijo
o la clave `errors.serial`.

**Lo que NO se hizo, a propósito.**

- **No se cargó nada por SQL.** Desde la sesión de desarrollo no se escribe en producción (KAN-95 y
  la política de la sesión); y aunque se hubiera podido, no hacía falta, porque los equipos ya
  estaban. Transcribir 56 seriales de fotos del celular dio 6 errores de un carácter que solo la
  comparación contra la base reveló: una carga «a mano» habría creado 6 equipos fantasma.
- **No se borró el lote de noviembre.** Estaba intacto y correcto; borrarlo para volver a cargarlo
  habría anulado su gasto de entrada y movido la fecha de ingreso sin ganar nada.
- **Sin botón «quitar los que ya existen»** en la pantalla de ingreso: con el mensaje nuevo la
  operadora ya sabe que puede quitar las filas o cerrar.

**Pruebas.** `InventoryDeviceCrudTest` +6: mensaje completo con la fecha convertida (03:00 UTC del
12 → 11/11), bodega con nombre, asignado a una persona, instalado en casa de un cliente, de baja
(cambia el consejo), sin modelo, y la MAC. Carpeta `tests/Feature/Inventory`: 238 en verde.

**Despliegue.** Sin migraciones. Solo cambia el texto de un 422.

## 146. El usuario de acceso no distingue mayúsculas, y el alta de personal deja de repetir el dominio — 2026-12-02

**El caso.** Mientras se revisaba el § 145, el dueño de la plataforma quiso entrar al tenant 19 con
su propio usuario de personal para ver el inventario con sus ojos, y no pudo. Su usuario guardado
tenía mayúsculas y el dominio dos veces, del estilo `Juan_Perez@mi-isp@mi-isp` (nombre y dominio cambiados aquí).

**Tres causas, todas en el código.**

1. **El login comparaba exacto.** `AuthController::login()` hacía
   `where('email_tenant', $emailTenant)`. En PostgreSQL `=` distingue mayúsculas: `juan_perez@…` no
   encontraba `Juan_Perez@…`. Las pruebas no lo veían porque escribían el usuario igual que estaba
   guardado.
2. **El alta de personal guardaba el usuario tal como llegaba.** `UserController::store()`
   validaba `email_tenant` como `nullable|string`: sin pasarlo a minúsculas (el alta de clientes sí
   usa `User::sanitizeEmail`), sin revisar si otra cuenta lo tenía y sin revisar su forma.
   `StaffNew.vue` arma `${username}${tenant}` pegando «@dominio» al final, así que quien escribía o
   pegaba el correo completo en «Nombre de usuario» lo guardaba con el dominio repetido. Con el
   campo vacío se guardaba `@dominio`.
3. **Editar no lo enviaba nunca.** `EditStaff.vue` mostraba «Nombre de usuario» editable, pero
   `updateData` no incluía `email_tenant`: cambiarlo no hacía nada y el usuario mal escrito no
   tenía arreglo desde la pantalla.

**Qué se hizo.**

- **Login** (`findLoginUser()`): `LOWER(email_tenant) = ?` con la entrada en minúsculas. La
  columna no es única y hay repetidos (P-140: dos clientes «Juan Pérez» autogenerados comparten
  `juan.perez@dominio`), así que con varias cuentas entra **la única cuya contraseña coincide**. Con
  cero o con varias no entra nadie y el log registra «Login ambiguo». Antes entraba la que saliera
  primero, y la otra nunca podía. Se revisan como mucho 5 cuentas, porque cada una cuesta un bcrypt.
  Un hash que no sea bcrypt en otra cuenta se toma como «no coincide» y no tumba el login. La
  clave del límite de intentos ya iba en minúsculas, así que `Juan` y `juan` comparten contador.
- **Alta y edición de personal** (`normalizedFreeLogin()`): minúsculas y ASCII con `sanitizeEmail`,
  una sola @ con algo antes y después, y nadie **activo** con el mismo usuario en ninguna empresa,
  porque el login no mira el tenant. Si lo tenía una cuenta **desactivada**, se le libera con
  `…_deleted_<ts>`, como ya se hacía con su `email`. En `PUT`, un `email_tenant` ausente o vacío
  conserva el actual: guardar el rol nunca deja a nadie sin acceso.
- **Pantallas**: `utils/staffLogin.js` (`soloUsuario()` corta en la primera @, quita espacios y
  pasa a minúsculas mientras se escribe). `StaffNew` exige el usuario. `EditStaff` envía
  `email_tenant` solo si el operador lo cambió o si el guardado está mal formado, y en ese caso lo
  avisa en amarillo. No lo reenvía siempre porque el dominio sale del usuario del administrador:
  alguien con un dominio de antes de renombrar la empresa perdería el acceso solo por guardarle el
  rol.

**Lo que NO se hizo, a propósito.**

- **No se pasaron a minúsculas los usuarios que ya existen.** Con el login sin mayúsculas no hace
  falta, y una migración masiva chocaría con los repetidos de P-140 sin saber a quién dejar cada uno.
- **Sin índice único sobre `LOWER(email_tenant)`**: primero hay que limpiar los repetidos (P-140).
- **No se tocó la desactivación.** Al investigar apareció **P-139**: `destroy()` cambia el `email`
  pero no `email_tenant`, y el login no mira `status`, así que **un empleado desactivado sigue
  entrando**. Es más grave que este caso, pero cerrarlo cambia quién puede entrar (también los
  clientes del portal con `status = false`) y hay que medirlo antes en producción. Va aparte.
- **No se escribió en producción desde aquí.** El usuario del dueño se arregló con un `UPDATE` que
  él corrió en el editor SQL. El hash bcrypt (`$2y$`) se generó y verificó en local. Ojo: el
  `crypt()` de pgcrypto da `$2a$`, y el `BcryptHasher` de Laravel, que verifica el algoritmo, lo
  rechazaría con un 500.

**Pruebas.** `ApiLoginTest` +4: mayúsculas en la entrada, mayúsculas en lo guardado, dos cuentas
con el mismo usuario (entra la de esa contraseña, en los dos sentidos) y dos con el mismo usuario y
la misma contraseña (401). Nuevo `StaffLoginUsernameTest` (9): alta en minúsculas, dominio
repetido, `@dominio` vacío, usuario de otra cuenta activa con otras mayúsculas, liberación del de
una desactivada, edición que corrige el mal formado, la propia cuenta con otras mayúsculas, edición
sin usuario o con usuario vacío que lo conserva, y usuario de otra cuenta activa al editar.

**Despliegue.** Sin migraciones. Va apilado sobre el PR del § 145 (1.6.0): mergear ese primero.

## 147. Filtros por columna en *Equipos y existencias* — 2026-12-02

**El pedido.** Revisando el caso del § 145 desde la cuenta del ISP, el dueño quiso buscar un
serial con precisión y pidió «una minibarra en cada cosa». La barra general ya buscaba por serial,
pero en **todos** los campos a la vez: «carlos» traía lo que Carlos tiene, y un pedazo de serial
podía coincidir con un modelo o un cliente. La recomendación fue no agregarla, por ocupar espacio
en el celular y duplicar la barra; el usuario decidió hacerla igual.

**Qué se hizo** (`Inventory.vue`, sin cambios en el backend):

- Una **fila de cajas en el `<thead>`**, una por columna: ID, Dispositivo, Serial / MAC,
  Proveedor y Dónde está. Precio no tiene caja. En Acciones va «Limpiar columnas».
- **Un índice por columna** (`row._cols`), armado una sola vez al cargar con `searchIndex()`. Cada
  índice tiene lo mismo que la columna muestra: Serial / MAC busca en los dos campos, y Dónde
  está en el estado, el custodio y la bodega. Valen las mismas reglas que la barra general (sin
  tildes, mayúsculas ni separadores; varias palabras = todas).
- **El ID es exacto.** Quien escribe un ID lo está leyendo de algún lado. Con «contiene», «28»
  traería el #28, el #128, el #280…
- **Se combinan** entre sí y con la barra, el proveedor y la sucursal. Entran en
  `matchingDevices`, que es la base de las tarjetas de conteo, así que «Coinciden», *En bodega*
  y el resto cuentan lo filtrado. Cambiar una caja vuelve a la página 1. «Limpiar filtros» también
  las borra.
- **En el celular** no hay `<thead>`: las mismas cajas, generadas desde `columnFilterFields`, van
  plegadas en «Filtrar por columna». El panel se abre solo si hay alguna activa y dice cuántas.

**Lo que NO se hizo, a propósito.**
- **Las cajas no quedan en la URL.** La barra general tampoco queda. Si hace falta compartir
  un filtro, que sea para las dos a la vez.
- **No se tocaron otras listas** (clientes, facturas, tickets). Si la pantalla de inventario
  convence, el patrón (`columnFilterFields` + `_cols`) se puede llevar a otras.

**Hallazgo de datos en el camino.** En el tenant 19 el mismo número de serie está cargado dos
veces: `VSOL00239DF8` (router, en bodega) y `VISOL00239DF8` (ONU, asignado a un técnico), muy
probablemente la misma caja con un error al digitar. La unicidad del serial no lo atrapa, porque
son textos distintos. Se pidió al ISP revisar la etiqueta. No se tocó nada en producción.

**Pruebas.** `tests/Browser/inventario-filtros-columna.mjs` (9 pasos, autocontenido, con
siembra de 17 equipos que reproduce el par `VSOL`/`VISOL`): serial en minúsculas, pedazo de
serial + Dónde está, «Limpiar columnas», MAC con y sin `:`, Dispositivo + Proveedor, ID exacto,
precisión frente a la barra general y «Limpiar filtros», y 390 px plegado sin desborde.

**Despliegue.** Solo frontend; sin migraciones.

## 148. Router RADIUS: el alta ofrece planes PPPoE y «Cargar a RB» deja de pedir una VPN — 2026-12-03

**El reporte.** CNO (tenant 19) armó el piloto `PILOTO-AAA` (router 63: RADIUS activo, sin IP,
sin credenciales, sin rangos ni días de facturación, como se acordó el 2026-11-23) y mandó un PDF
con diez capturas. Dos fallos:

1. **Al crear el cliente, «Plan de Servicio» decía «No hay opciones».**
2. **«Carga masiva a RB» del plan PPPoE `PILOTO-AAA-5M`** respondía «El router no tiene
   credenciales completas: IP VPN (¿VPN conectada?). Genera el script VPN y conéctalo primero».

**Causa raíz.**

- `CustomerAdd.vue` y `CustomerEdit.vue` tenían cada uno su copia del mapa método de control →
  tipo de plan (`pppoe`/`hotspot`/`pcq`/`queue`). **Ninguno conocía `radius`**: en un router RADIUS
  devolvían `[]`. El modo RADIUS se agregó en la fase 1 (2026-08-14) del lado del backend y del
  formulario del router, pero estas dos pantallas nunca se tocaron.
- Detrás había dos bloqueos más que CNO todavía no había visto: la sección de **credenciales
  PPPoE** sólo salía con `router.pppoe`, y `pppoeMismatch` (plan PPPoE en router sin Control
  PPPOE) **deshabilitaba los dos botones de guardar**. Aun arreglando la lista, el cliente no se
  podía guardar; y si se hubiera guardado, habría quedado sin el usuario PPPoE con el que el AAA lo
  autentica (`CustomerProvisioningService::provisionRadius` ya lo exigía, y el Centro de Ayuda
  también).
- `PlanController::syncPppoeProfile/syncHotspotProfile/syncPcqEngine` no miraban `usesRadius()`:
  caían en la comprobación de credenciales. No se escribía nada (bien), pero el mensaje pedía
  montar una VPN hacia un equipo que puede no existir, que es lo contrario del modelo.
- `CustomerProvisioningService::provisionOne` rechazaba «Cliente sin IP asignada» **antes** de
  mirar el modo del router, aunque en RADIUS la IP es opcional.

**Qué se hizo.**

- `resources/js/utils/routerControlMode.js`: **una sola regla** para las dos pantallas
  (`isRadiusRouter`, `planTypeForRouter`, `routerNeedsPppoeCredentials`). RADIUS va primero,
  igual que en `resolveControlMode`, y se resuelve a planes **PPPoE**.
- En un router RADIUS, Alta y Edición de cliente: planes PPPoE; credenciales PPPoE obligatorias
  con un texto propio («lo gestiona tu servidor RADIUS: ISPWatch no escribe nada en el equipo»);
  sin «IP local del secret»; IP marcada como opcional y sin el aviso de rangos IP; **sin el botón
  «Guardar y cargar a RB»**, y `handleSubmit` fuerza `push_to_router = false` (también con Enter).
  No se pierde nada: el job de aprovisionamiento en RADIUS no toca la red y no deja estado en el
  cliente.
- `PlanController::refuseExternallyManaged()`: las tres cargas responden **422** con
  `code: router_managed_by_external_aaa` y un mensaje que dice por qué, **antes** de mirar
  credenciales o resolver el endpoint (no se abre sesión contra el CORE). Vale también para un
  router RADIUS que sí tenga VPN y credenciales.
- `PlanList.vue`: los routers RADIUS salen de la lista de destino de los dos modales, con una
  línea que los nombra y explica por qué no aparecen.
- `provisionOne`: la IP sólo se exige fuera de RADIUS.
- De paso, dos textos que se vieron en las mismas capturas: `RouterEdit.vue` decía «las IP de los
  servidores de **WispHub**» (`RouterAdd.vue` ya estaba corregido) y el resumen «Así queda el
  ciclo» de `BillingPanel.vue` armaba «Se emite **el sin día configurado**»; ahora cada línea
  tiene su frase para el caso sin día.

**Decisión: RADIUS ⇒ planes PPPoE, no «todos los planes».** El backend ya trata RADIUS como
PPPoE autenticado por el AAA (`provisionRadius` valida credenciales PPPoE y el Access-Request
trae el `pppoe_username`), y es el caso de CNO. Un AAA que autentique HotSpot quedaría sin planes:
anotado como P-141.

**Lo que NO se hizo.**
- **No se publica la contraseña PPPoE por la API partner** (está fuera del contrato a propósito).
  El formulario la sigue exigiendo en RADIUS porque así lo dicen el backend y el Centro de Ayuda;
  si el AAA lleva su propia contraseña, el ISP la carga en los dos lados (P-142).
- **No se tocó el ciclo de facturación de PILOTO-AAA.** Sin tipo de corte ni días, el piloto no
  puede probar mora → corte → pago → reconexión. Es configuración del ISP, no código.

**Pruebas.**
- `tests/Feature/Router/RadiusRouterPlanSyncTest.php` (5): las tres cargas se rechazan en RADIUS
  sin pedir VPN y sin tocar la red (mocks con `shouldNotReceive`), también con credenciales; un
  router clásico sin credenciales sigue pidiendo la VPN.
- `RadiusControlModeTest`: +2 (RADIUS sin IP se aprovisiona; fuera de RADIUS la IP sigue siendo
  obligatoria). Contra el código anterior fallan las 5 nuevas que deben fallar.
- `tests/Browser/radius-alta-cliente.mjs` (7 pasos, autocontenido, siembra que reproduce el piloto):
  router clásico sin cambios; PILOTO-AAA con plan PPPoE y sin plan Queue, credenciales, sin
  avisos ni «cargar a RB»; el cliente se guarda con router, plan y usuario PPPoE y sin IP; Editar
  lo abre igual; el modal de Planes no ofrece PILOTO-AAA; Editar Router sin «WispHub» y con el
  ciclo bien redactado.

**Tropiezo al probar.** En PowerShell 5.1, `$env:ASSET_URL=''` **borra** la variable en vez de
dejarla vacía, así que Vite tomó las URL de producción del `.env` y el recorrido vio una página en
blanco. Compilar desde Bash (`ASSET_URL= VITE_API_URL= node node_modules/vite/bin/vite.js build`)
y comprobar que el bundle no contenga el dominio de producción.

**Despliegue.** Sin migraciones. Versión 1.7.1.

## 149. Filtro `managed_by_external_aaa=true` de la API partner y mensaje del corte manual en RADIUS — 2026-12-04

**El reporte.** El correo de CNO que acompañaba las evidencias del § 148 traía dos cosas más:

1. `GET /api/v1/partner/routers?managed_by_external_aaa=true` respondía **422**, mientras que el
   listado sin filtro y `/routers/63` funcionaban.
2. La pregunta de si un cliente con *No facturar a este cliente* podía suspenderse y
   reactivarse a mano y seguir generando los eventos del feed y el cambio de `access.granted`.

**Causa raíz del 422.** `PartnerRouterController::index` validaba el filtro con la regla
`boolean` de Laravel, que compara de forma estricta contra `true, false, 0, 1, '0', '1'`. De una
query string llega el **texto** `'true'`, que no está en la lista. El contrato OpenAPI declara el
parámetro `type: boolean` con la descripción «`true` / `false`», y así lo serializa cualquier
cliente generado: el servidor rechazaba justo la sintaxis documentada. La prueba
`filtra_por_modo_de_gestion` sólo usaba `=1`, y por eso no lo vio. Es el único filtro booleano
de la API partner.

**La pregunta de *No facturar*.** Se verificó en el código, sin cambios: `exclude_from_billing`
sólo lo leen los procesos automáticos (factura, recordatorio, corte por mora). `suspend()` y
`activate()` no lo miran; cambian `service_status`, eso dispara `SERVICE_SUSPENDED` /
`SERVICE_REACTIVATED`, y `PartnerAccessDecision` decide `access` sólo con `service_status` y la
ficha habilitada. En un router RADIUS `RouterProvisioningService` no escribe en el equipo
(`isExternallyManaged`).

Lo que sí estaba mal era el **mensaje**. Un cliente RADIUS no lleva IP (la asigna el pool del
AAA), y sin IP el controlador caía en la rama «Cliente suspendido (sin router asignado)»: falso, y
en una prueba de integración sugería que algo había fallado. Lo mismo para un cliente con router
clásico y sin IP.

**Qué se hizo.**
- El filtro acepta `in:true,false,1,0`; el valor se sigue leyendo con `$request->boolean()`.
  `1`/`0` se conservan porque ya había consumidores. **El YAML del contrato no se tocó**: ya decía
  `true`/`false`, el que estaba mal era el servidor, y el archivo forma parte del paquete
  entregado a CNO con su manifiesto SHA-256.
- `CustomerProfileController::statusChangeWithoutRouterWrite()`: con router RADIUS, «El router X
  usa RADIUS (AAA): ISPWatch no escribe en él y el cambio lo aplica tu servidor RADIUS»; con router
  clásico sin IP, «no tiene IP asignada: en el router X no se cambió nada»; sin router, el texto de
  siempre. `Customers.vue` ya mostraba el `message` del servidor.

**Pruebas.**
- `PartnerAccessAuthorityTest::filtra_por_modo_de_gestion` pasa a tener proveedor de datos
  (`true`, `false`, `1`, `0`), más `un_valor_que_no_es_booleano_sigue_siendo_422`.
- `tests/Feature/Router/RadiusManualSuspensionTest.php` (2): de punta a punta, un cliente de
  PILOTO-AAA sin IP y con *No facturar*: el botón suspende, el feed tiene `SERVICE_SUSPENDED`,
  `/customers/{id}` da `granted: false, reason: suspended`; al activar, `SERVICE_REACTIVATED` y
  `granted: true`; *No facturar* intacto; ningún intento de resolver el endpoint del router. Y el
  mensaje del router clásico sin IP.
- Contra el código anterior fallan las 4 que deben fallar (`true`, `false` y los dos mensajes).

**Visto y no corregido.** `Customers.vue` muestra aviso verde aunque la respuesta traiga
`success: false` (router clásico que no aplicó el corte): P-145.


---

## 150. WireGuard apagado en ISPWatch: Tocaima volvía a gestionarse por un overlay ajeno — 2026-12-07

**El reporte.** Tocaima mandó tres capturas el mismo día:

1. *Pago registrado — el servicio NO quedó reactivado*: «no se pudo completar la comunicación
   con el router del cliente».
2. *Cliente creado con advertencia*: «No se pudo abrir SSH al router 172.18.16.2:22 desde el
   CORE… `<connection failed> 172.18.16.2:22 (47)`».
3. *Verificar VPN*: «⚠️ VPN ACTIVA pero HAY OTRO TÚNEL desde la misma IP pública
   (190.14.255.110): olterra-demo-CORE_VIOTA (198.18.1.1)».

**Causa raíz.** En el CORE, **el WireGuard es de otro aplicativo (Olterra); el de ISPWatch es
L2TP** (dato del usuario). CORE_TOCAIMA (#45) estaba marcado en la base como
`vpn_transport=wireguard`, `wg_address=172.18.16.2` desde que se pasó a WireGuard el 30-jul (así
figura en la tabla de la flota del § 40). `RouterEndpointResolver` no consulta `/ppp active` para un router
WireGuard: usa `wg_address` tal cual. ISPWatch marcaba entonces a un overlay que no era suyo,
mientras su propio túnel L2TP (`mL6b8SjaHa`) estaba vivo y sin usar. Por eso fallaban a la vez
el alta (captura 2) y la reconexión al pagar (captura 1).

La captura 3 engañaba por partida doble:
- *Verificar VPN* (`VpnService::verifyConnection`) **solo mira L2TP**, sin importar el
  transporte. Dijo «VPN ACTIVA» por el túnel que ISPWatch no estaba usando.
- El aviso de túnel duplicado comparaba **solo el `caller-id`**. `olterra-demo-CORE_VIOTA` no es
  un usuario de ISPWatch (ISPWatch los genera con `Str::random(10)`): es una sesión del otro
  aplicativo que entra al mismo CORE desde la misma pública. Solo dos L2TP/IPsec se disputan la
  política IPsec de una pública. Si esa sesión es de otro tipo, el aviso era falso.

No hay selección automática de transporte por versión: solo usa WireGuard un router marcado así
en la base. El manual de usuario decía lo contrario («el sistema elige solo según la versión del
equipo»), y eso también se corrigió.

**Qué se hizo.**
- **Interruptor `services.mikrotik.wireguard_transport`** (`MIKROTIK_WIREGUARD_TRANSPORT`,
  **por defecto `false`**). `Router::vpnTransport()` pasa a ser el **transporte efectivo**:
  devuelve `wireguard` solo si la columna lo dice **y** el interruptor está encendido. Como
  `usesWireguard()` cuelga de él, todos los que deciden a qué dirección marcar quedan cubiertos
  sin tocarlos: `RouterEndpointResolver` (lee la IP viva de `/ppp active` y la escribe en la
  base), `VpnService::generateScript()` (emite el script L2TP) y `vpn:verify-tunnels` (revisa la
  sesión L2TP). El código WireGuard se **apaga, no se borra**: sigue probado y se reenciende el
  día que ISPWatch tenga un CORE donde el WireGuard sea suyo.
- **`PppSecretManager::sessionsSharingCallerId()`** descarta las sesiones cuyo `service` se sabe
  que no es `l2tp`. Sin `service` se tratan como L2TP: callar un choque real cuesta más que un
  aviso de más. La lectura por SSH de `/ppp active` ya solo devolvía filas `l2tp`.
- **Datos de producción**, por SQL que corre el usuario (la base no se toca desde local):
  `UPDATE router SET vpn_transport='l2tp', wg_address=NULL` para CORE_TOCAIMA. Con eso se arregla
  sin esperar al despliegue; el interruptor evita que vuelva a pasar con cualquier otro router.

**Pruebas.**
- `tests/Feature/Router/VpnTransportSwitchTest.php` (5): el interruptor viene apagado; un router
  marcado `wireguard` se gestiona por L2TP; encendido, la columna vuelve a mandar; el caso
  Tocaima completo (resolver con `/ppp active` falso: marca a `172.16.16.254`, no a
  `172.18.16.2`, y la IP viva queda en la base), y `generateScript()` emite `l2tp-client` y no
  `/interface/wireguard`.
- `DuplicateVpnTunnelDetectionTest` (+3): una sesión SSTP desde la misma pública no es duplicado;
  dos L2TP sí; una sesión sin `service` cuenta como L2TP.
- `WireguardTransportTest::test_transport_reads_wireguard_when_set` se movió a la prueba nueva:
  leer el interruptor necesita la app, y esa clase es PHPUnit puro.

**Operación (para el ISP).** Los clientes que pagaron mientras tanto los reconecta solo
`billing:reconcile-reconnections` (cada hora, hasta 4 intentos: ~30 min, 2 h, 6 h). Si se agotan,
*Acciones masivas → reconexiones pendientes*. El alta que no se cargó se reintenta con *Cargar a
RB*.

**Visto y no corregido.**
- P-146: antes de reencender WireGuard hay que hacer que *Verificar VPN* mire el transporte,
  mostrar el transporte en la ficha del router y decidir qué se hace con la interfaz
  `ISPWatch-WG` y sus peers en el CORE (creados en julio).
- P-147: el mensaje de fallo SSH afirma «TCP reset» ante cualquier `<connection failed>`; el
  número entre paréntesis de RouterOS (12, 47, 101, 140) no tiene significado documentado.
- Si `olterra-demo-CORE_VIOTA` resulta ser L2TP, el choque es real y el aviso se va a seguir
  viendo: ese equipo tiene que dejar de usar L2TP contra este CORE. Es del lado del otro
  aplicativo.

---

## 151. *Verificar VPN* por transporte, el túnel en la ficha, retiro de `ISPWatch-WG` y un mensaje de SSH honesto — 2026-12-07

Cierra P-146 y P-147, los dos que dejó abiertos el § 150. Va apilado sobre ese PR.

**P-146.1 · *Verificar VPN* revisa el túnel que se usa.** `VpnService::verifyConnection()` ramifica
por `usesWireguard()`, que es el transporte **efectivo**. En WireGuard lee el `last-handshake` del peer
(`WireguardManager::peers()`, mismo umbral de 15 min que `vpn:verify-tunnels`), distingue «sin peer en
el CORE», «nunca saludó» y «saludo viejo», y **no toca `router.ip`**: el overlay es fijo. Además mira
`/ppp active`: si el router sigue discando por L2TP lo avisa, porque ese túnel no lo usa nadie y, con
otro equipo detrás de la misma pública, se tumban entre sí. Es exactamente lo que se vio en Tocaima.
Toda respuesta trae `transport`; la de WireGuard, `last_handshake` y `leftover_l2tp`. Las fuentes del
CORE salen de dos métodos (`wireguard()`, `pppSessions()`) para poder sustituirlas en pruebas.

**P-146.2 · El transporte en la ficha.** `GET /api/routers/{id}` agrega `vpn_transport_effective`
(accesor del modelo, solo en `show()`: no va en `$appends`). `RouterEdit.vue` muestra «Túnel con el
central: L2TP» junto a *Activar Script* y, si la columna dice otra cosa, un aviso en naranja. El rótulo
del script también sigue al transporte efectivo (`VPN-L2TP-Client.rsc` / `VPN-WireGuard-Client.rsc`).

**P-146.3 · `vpn:wireguard-residue`.** En julio ISPWatch creó en el CORE la interfaz `ISPWatch-WG`, una
dirección `172.18.<tenant>.1/24` por tenant y un peer por router. El CORE es compartido y su WireGuard es
de otro aplicativo, así que las reglas (`App\Support\WireguardResidue`, puro) se equivocan siempre hacia
«dejarlo»:
- Solo es de ISPWatch lo que lleva su marca: la interfaz por nombre, las direcciones con comentario
  `ISPWatch WG tenant N` sobre ella y los peers `ISPWatch - <nombre> (router N)` sobre ella. Lo de otra
  interfaz ni se mira.
- Un peer de ISPWatch que saludó hace menos de `--stale` minutos (60 por defecto), o cuyo saludo no se
  pudo leer, se deja: alguien disca por él.
- La interfaz y sus direcciones se retiran solo si no les queda ningún peer ni dirección ajenos o en uso.

Sin `--apply` solo lista. Con `--apply` borra en orden peers → direcciones → interfaz, y se niega si
`MIKROTIK_WIREGUARD_TRANSPORT` está encendido. No toca la base. **No se corrió contra producción**:
correrlo y decidir el `--apply` le toca a quien opera el CORE.

**P-147 · El mensaje de SSH.** Ante `<connection failed>` ya no dice «TCP reset… casi siempre es el
PUERTO». RouterOS no dice por qué falló y el número entre paréntesis no significa nada documentado. El
mensaje lo reconoce y manda a revisar en orden: (1) que la IP sea la de **este** router, con
`/ppp active print`, que es lo que de verdad falló en Tocaima; (2) el puerto; (3) el `available from`.

**De paso.** La lectura de duraciones de RouterOS (`1m30s`, `2d3h`) salió de `VerifyVpnTunnels` a
`App\Support\RouterOsDuration`, para que la verificación, `vpn:verify-tunnels` y el retiro no puedan
discrepar sobre si un túnel está caído.

**Pruebas.**
- `VerifyVpnByTransportTest` (6): saludo reciente = activo; saludo viejo = caído; sin peer; el caso
  Tocaima (WireGuard + L2TP sobrante: avisa y no pisa la IP); con WireGuard apagado verifica L2TP y
  corrige la IP; `GET /api/routers/{id}` trae `vpn_transport_effective`.
- `WireguardResiduePlanTest` (7) y `CleanWireguardResidueTest` (4): retira lo suyo sin uso; un peer en
  uso, un peer ajeno o una dirección ajena retienen la interfaz; otras interfaces no se miran; un saludo
  ilegible no se da por sin uso; sin `--apply` no borra; con `--apply` borra en orden; con WireGuard
  encendido o el CORE caído no toca nada.
- `CoreSshExecTest` (+1): el mensaje no afirma el reset y revisa la dirección antes que el puerto.
- `RouterOsDurationTest` (7).
- `tests/Unit` (244) y `tests/Feature/Router` (69, 2 omitidas solo-PostgreSQL) en verde; el frontend
  compila. **La pantalla no se recorrió en navegador.**

## 152. Tocaima no suspendía ni activaba, y el aviso mostraba el error de otra operación — 2026-12-07

**Lo que vio el ISP.** Ya con Tocaima de vuelta en L2TP (§ 150), suspender a un cliente respondía en
**verde**: *«Cliente suspendido — Cliente suspendido en BD pero error en router: Failed to remove IP
from suspended list»*. Ese texto es el de una **reconexión**, no de un corte. Activar fallaba igual.

**Tres fallas de ISPWatch, una encima de otra:**

1. **El motivo real no llegaba a ninguna pantalla.** `RouterProvisioningService` escribía en
   `suspension_action_logs.error_message` un genérico (`Failed to add IP to suspended list`) y el
   texto real del CORE (`action timed out`, `authentication failure`…) solo iba al log del servidor.
   El panel de failover (`MassActions.vue`) ya mostraba esa columna, pero lo único que había en ella
   era el genérico.
2. **El motivo que se mostraba era el de otra acción.** `CustomerProfileController::lastRouterError()`
   leía «el log más reciente del cliente» sin filtrar por acción. `openLogFor()` reutiliza la fila
   abierta de **cada** acción, así que un corte reintentado actualiza una fila vieja (id bajo) y la
   más nueva es la de la reconexión fallida anterior. De ahí el «Failed to remove IP» al suspender.
3. **Verde con `success: false`** (P-145): `Customers.vue` no miraba `success`.

**Causa en el router: el router rechaza la clave.** Verificado el mismo día con
`router:probe-overlay 45` y `router:diagnose-wan 45` contra producción (solo lectura):
- El túnel está bien: Tocaima contesta en `172.16.16.248` (ping desde el CORE, `ttl=1`), con ruta y
  sesión L2TP.
- El SSH llega al login y ahí se cae: `failure: authentication failure (/system/ssh-exec; line 1)`.
  El router **rechaza al usuario `ispwatch` con la contraseña que tiene ISPWatch**. No es firewall
  ni dirección: la conexión TCP al 22 se estableció.
- La contraseña de gestión la generó ISPWatch en julio (`Str::random(24)`, solo letras y números, así
  que no es un problema de escape). Desde entonces, o en el router se cambió, o el usuario quedó
  limitado por `address=` a otra red, o no existe. Se corrige en el router y en *Routers → Editar*.

Primero se sospechó del firewall, y eso dejó en el código y en las mejoras una trampa real que **no
fue** la causa aquí: los scripts de L2TP y WireGuard escriben la regla `ISPWatch-CORE-MGMT` con el
mismo comentario y cada uno borra la del otro (P-148). Con este PR desplegado, el aviso de Tocaima
habría dicho directamente «el router RECHAZÓ el usuario y la contraseña».

**Qué cambió.**
- `RouterProvisioningService` guarda en el log el motivo real: «No se pudo agregar la IP a la lista
  de suspendidos. <lo que dijo el CORE>». Expone `lastError()`, el motivo del último intento **de esa
  instancia**, también para los caminos que no abren log (router sin configurar, excepción antes de
  tenerlo).
- El controlador usa `lastError()`; `lastRouterError()` desapareció. El mensaje dice lo que pasa:
  *«Quedó suspendido en ISPWatch, pero el router NO aplicó el corte: el cliente sigue navegando.
  ISPWatch lo reintentará solo. Motivo: …»*. Lo mismo en `update()` (`status_router`).
- `SuspensionManager` traduce el fallo de ssh-exec con `DetectsSshExecFailures`, como ya hacía la
  carga de clientes: clave rechazada y fallo de conexión tienen cada uno su explicación; cualquier
  otro error del router se deja tal cual.
- El mensaje de **timeout** ya no culpa a la deriva de IP «como lo más probable»: el resolver la
  corrige antes de marcar. Ahora manda a revisar primero el firewall de entrada (`ISPWatch-CORE-MGMT`
  con la red del túnel correcto), luego la dirección y luego el servicio SSH. Es un orden de
  revisión, no un diagnóstico: en Tocaima la causa fue otra.
- `Customers.vue`: con `success === false`, aviso amarillo de 15 s con el motivo (cierra P-145).
- `RouterPolicyInstallerService` se pide al contenedor en vez de `new`, para poder sustituirlo en
  pruebas.

**Sobre exponer el texto del router.** `BASE_DATOS.md` decía que `error_message` «no se expone al
navegador». No era cierto: el panel de failover lo muestra y el corte manual ya lo devolvía. La regla
que sí existe es la del § 72: **el flujo de cobro** (cajero) solo ve el desenlace normalizado, nunca
el texto del equipo, y eso no cambia. El corte y la reconexión manuales son del permiso
*Activar y Desactivar Clientes*, el mismo que ve los errores de carga al router, con IP y puerto. El
texto no lleva usuario ni contraseña: el comando de ssh-exec no se incluye.

**Pruebas.**
- `ManualCutShowsRouterReasonTest` (3): con una fila de corte y una de reconexión más nueva abiertas
  (el caso Tocaima), el corte fallido muestra el motivo del router y no «Failed to remove IP», lo
  guarda en su fila y suma el intento; la reconexión, el caso inverso; el corte que entra sigue
  diciendo éxito.
- `SuspensionManagerRunErrorTest` (3): timeout → firewall; clave rechazada → «RECHAZÓ» con el puerto;
  otro error → tal cual.
- `CoreSshExecTest` (+1): el timeout no dice «Lo más probable» y revisa el firewall antes que la
  dirección.

## 153. El pago contesta a tiempo aunque el router no (KAN-128, parte B) — 2026-12-09

**Qué pasaba.** `POST /billing/payments` reconecta al cliente dentro de la misma petición. Son
hasta ocho esperas de red en serie: con el router mudo, 45–80 s; con el CORE mudo, unos 122 s; y
el tope que permitía el código pasaba de 1.000 s (100 lecturas de 10 s). El gateway corta a los
60 s con un 504. La parte A (§ 139) evitó que eso cobrara dos veces; el cajero seguía sin ver el
resultado.

**Qué cambió.**
- **Un plazo para todo el intento** (`App\Support\TimeBudget`): 18 s al pagar, 90 s en segundo
  plano. Medido en el navegador con el CORE y el router mudos: **18,3 s**.
- Si vence: pago guardado, desenlace nuevo `pendiente_en_curso`, y la fila `UNSUSPEND` queda
  `failed` con `next_retry_at` a 2 min. La recoge `billing:reconcile-reconnections`, que pasó de
  cada hora a **cada 5 min**.
- **Un candado por cliente para todas las puertas** (`ReconnectionLock`). Acciones masivas y la
  ficha reconectaban sin candado. Vence a los (plazo + 60 s) en vez de a los 60 s fijos, que
  podían caducar con la sesión viva, y ya no se espera por él.
- **La BD primero.** El cliente queda activo antes del SSH. Antes, `reconcile-suspensions` podía
  volver a cortarlo mientras se hablaba con el router.
- **«Reconexión pendiente»** en la ficha y en el listado mientras el equipo no confirme; si se
  agotan los intentos, también en Acciones masivas y como alerta en `/health`.

**Lo que se encontró por el camino.**
- El enunciado pedía que terminara la reconexión `reconcile-suspensions`. Ese **re-corta**; el que
  reconecta es `reconcile-reconnections`.
- **Un router mudo se leía como éxito**: el protocolo toma la falta de respuesta por «sin error».
  Acortar los timeouts sin más lo habría hecho **más** frecuente, así que al vencer se lanza una
  excepción. En los cortes sigue pasando: P-149.
- `openLogFor()` reutilizaba una fila `UNSUSPEND` vieja aunque después hubiera un corte. Su id
  quedaba por detrás y el reconciliador la daba por superada: esa reconexión no se completaba
  nunca. Ahora se abre una fila nueva.
- `phpseclib` puede esperar `default_socket_timeout` (60 s) leyendo un SSH mudo, sin mirar su
  propio reloj. Con plazo activo se baja a 3 s durante la conexión.

**Decisiones.**
- **En el mismo proceso, no en cola.** Con cola y sin worker, cada pago esperaría el plazo entero
  y nunca lo intentaría.
- **La corrida del reconciliador tiene su propio tope (200 s)**, menor que su candado (4 min), y
  sólo empieza un intento si caben sus 90 s. Sin eso, con varios routers caídos arrancaría otra
  corrida en paralelo: la trampa del § 89. Consecuencia aceptada: P-150.
- **Va la última en `routes/console.php`.** Las tareas de un mismo minuto corren en serie.
- **`/health` avisa con 200, no con 503.** El router apagado de un cliente no es una caída, y un
  centinela en rojo fijo taparía la de verdad.
- **Un `ssh-exec` sano puede pasar de 15 s.** Esos routers saldrán «en curso» y se completarán a
  los 5–7 min.
- **Sin migración y sin variables de entorno**: `outcome` ya era texto libre de 40.

**Pruebas.** `TimeBudgetTest` (6), `SilentRouterTest` (2, sockets reales que nunca contestan) y
`BoundedReconnectionTest` (20, con reloj falso). Se actualizó `ReconcileReconnectionsTest`, que
fijaba la frecuencia horaria. Recorrido de navegador `tests/Browser/reconexion-acotada.mjs`, con
un simulador del protocolo de RouterOS.

## 154. Incidentes masivos, duplicados y afectación, rescatados de `develop` (KAN-129 R2b) — 2026-12-10

**Por qué.** F1-13 a F1-16 de CNO se hicieron en `develop`, que se perdió; quedaron en
`origin/backup/develop-cno` (`cbcd05e`, `0cf6b0d`, `f5bc3d5`). Mientras tanto `main` cambió el flujo
(§ 133), las métricas (§ 144) y las pantallas. El backend se trajo con `cherry-pick -x`; la interfaz
se volvió a hacer sobre la actual. El diseño está en ARQUITECTURA § 15.10.

**Lo que el respaldo habría roto en `main`.**
- **El modo simple.** Arrastraba a los asociados sólo en `servicio_restablecido`, por donde el
  simple nunca pasa: quedaban colgados para siempre. Ahora también en `en_observacion` y `cerrado`.
- **Las métricas de R2a.** Un masivo con 40 asociados sumaba 41 resueltos y 41 tiempos. Duplicados y
  asociados quedan fuera, y sus horas salen en blanco en el CSV.
- **El superadministrador** podía vincular tickets de dos ISP: el scope no lo acota. El objetivo se
  busca por el ISP **del ticket**, con las dos filas bloqueadas.
- **Cobrar un masivo** habría creado una factura sin titular. Ahora es 422.

**Lo que se encontró por el camino.**
- **El CHECK de la afectación no exigía nada** si una columna era `NULL`: PostgreSQL acepta un CHECK
  que da `NULL`. Lo recrea `2026_12_10_000001`; editar la de noviembre no servía, porque
  `ispwatch_dev` ya la corrió. Su limpieza sólo anula esas dos columnas y registra cuántas filas.
- **De un ticket a otro no cambiaba la pantalla.** Vue reutiliza la página y el id se lee una vez.
  Ya pasaba con el aviso de tickets abiertos; con «Relaciones» iba a pasar a diario.
- **Dos fallos ajenos**, anotados sin tocar: la cola desborda en el celular y la prueba que debía
  verlo no mide nada (P-154); y un rol sin historial ve «No tienes permiso» en cada ticket (P-155).

**Decisiones.**
- **Las migraciones de noviembre conservan su nombre.** Con otro se repetirían en `ispwatch_dev`.
  Laravel corre las pendientes aunque su fecha sea anterior, y son idempotentes.
- **Un asociado que resulta ser otra falla se suelta** (`incident_unlinked`) y vuelve a contar.
- **La duración usa el criterio de R2a** (`momentoDeSolucion()`): sin eso, un ISP simple tendría
  siempre cero minutos-cliente.
- **`GET /support/network-elements`** en vez de `/sectorials`, que pide permisos de otros módulos.
- **Ningún permiso nuevo.**
- **F1-20**: historial y estadísticas ya iban en hora de Bogotá; faltaban listado, detalle y ficha.

**Pruebas.** `TicketIncidentsTest` y `TicketAffectedServicesTest` (rescatadas) y
`TicketIncidentsR2bTest` (nueva). De las suites de R2a se tocó **una llamada**:
`TicketReportsMainModelTest` marcaba un duplicado sin decir de cuál, justo lo que ahora se prohíbe;
sus aserciones no cambian. Recorrido de navegador `tests/Browser/incidentes-masivos.mjs`.
Suite completa: 2387 pruebas en verde (base: 2327). Migración de diciembre aplicada en `ispwatch_dev`:
0 filas limpiadas.

## 155. El script del central abre SSH y API, y la ficha sabe si el router ya lo tiene — 2026-12-10

**Qué pasaba.** Tres cosas, reportadas juntas por el usuario tras el caso Tocaima (§ 152):

1. **El script no bastaba con copiar y pegar.** En CORE_TOCAIMA (RouterOS 7.25), el SSH tenía
   *Available From* limitado a siete redes del ISP y ninguna era la del túnel (172.16.16.0/24). El
   firewall aceptaba al central (regla `ISPWatch-CORE-MGMT`), pero RouterOS cortaba la conexión
   antes de pedir la clave: los cortes salían con `<connection failed> 172.16.16.248:22`. El
   operador tuvo que agregar la red a mano.
2. **«Editar router» abría como si el router fuera nuevo.** El interruptor «Activar Script» era
   un campo de pantalla (`form.script_activo`) que nunca se cargaba de la base. Un router con
   meses de túnel abría con el interruptor apagado, y el operador creía que faltaba configurarlo.
3. **Las pantallas Nuevo/Editar router** eran una sola columna de veinte campos sin agrupar, con
   el mismo interruptor copiado once veces en cada archivo.

**Qué cambió.**
- **`VpnService::managementServicesBlock()`**, compartido por los scripts L2TP y WireGuard:
  - Enciende SSH y API **en los puertos de la ficha** (`Router::sshPort()`, `puerto_api`). Antes
    los fijaba a 22 y 8728 y pisaba lo que el ISP hubiera puesto: lo advertían los comentarios de
    `Router::sshPort()`, ARQUITECTURA y BASE_DATOS.
  - Suma la red del túnel a *Available From* de `ssh` y `api` cuando la lista está restringida.
    Conserva lo que había; si la lista está vacía (entra cualquiera), no la toca.
- **`vpn_configured` en `GET /api/routers/{id}`**: `vpn_username` en L2TP, `wg_public_key` en
  WireGuard (`Router::getVpnConfiguredAttribute`).
- **Pantallas.** El interruptor desaparece. Lo reemplaza la tarjeta *Conexión con el central*
  (`components/routers/RouterTunnelPanel.vue`):
  - Dibuja el túnel, dice el estado en palabras y comprueba el túnel al abrir si el script ya se
    generó.
  - Si no, ofrece *Generar script* con tres pasos numerados (copiar, pegar en la terminal,
    comprobar).
  - Las dos páginas quedaron por secciones (*Datos del equipo*, *Acceso al equipo*, *Red de
    clientes*, *Control de clientes*, *Facturación*, *Notas y estado*), con piezas compartidas en
    `components/routers/` y una barra de guardado fija al pie.
  - El método de control se elige con tarjetas tipo radio.
- **Crear un router lleva a su ficha** para generar el script en el acto (salvo RADIUS, que
  vuelve a la lista: puede no tener MikroTik detrás, KAN-102). El usuario viene puesto como
  `ispwatch`, que es el que el script crea.

**Lo que se encontró por el camino.**
- **«Comprobar conexión» borraba lo escrito.** Tras un `verify-vpn` exitoso, `RouterEdit` llamaba
  a `loadRouterData()` y recargaba el formulario entero. Ahora solo se adopta lo que cambió el
  servidor (la IP del túnel), y solo si el operador no lo tocó (`adoptServerValue`).
- **Generar el script y guardar borraba el usuario de gestión.** `generateL2tpScript` deja
  `user_rb = ispwatch` en la base, pero el formulario seguía con el campo vacío. Un «Guardar» a
  continuación mandaba `user_rb: ""`. Hoy la ficha relee el usuario y la marca de contraseña
  guardada al generar. El recorrido lo comprueba.
- **La ayuda de *Failover* prometía una función inexistente** (P-143): ahora dice que no se usa.
- **«Nuevo router» crea la facturación aunque el interruptor esté apagado** (P-157). Se
  documenta y no se toca: un router sin fila de `billing` no es lo mismo que uno con los días
  vacíos.

**Decisiones.**
- **`address=` vs `available-from=`.** RouterOS v6 y los v7 anteriores llaman `address` a la
  propiedad. Los v7 recientes la llaman `available-from`, y no consta que todos acepten el nombre
  viejo. En un `set` literal, un parámetro desconocido es **error de sintaxis del script entero**.
  Por eso se lee la que haya con `print as-value` (una clave ausente no rompe nada) y se escribe
  con `[[:parse …]]`, que evalúa la línea en tiempo de ejecución.
- **Si la lista está vacía no se toca.** Vacía significa «entra cualquiera»: escribir la red del
  túnel la **cerraría** a todo lo demás, incluido el propio ISP.
- **Solo `ssh` y `api`.** Son los que usa el central. Winbox y www son del ISP.
- **La tarjeta comprueba el túnel sola al abrir.** Es una lectura de `/ppp active` en el CORE (o
  de los peers en WireGuard): barata y sin efectos en el router. Como antes, `verify-vpn` corrige
  `router.ip` con la IP del túnel.
- **El script no se pide solo.** `GET …/vpn-script` re-sincroniza el secret en el CORE, así que se
  pide solo al pulsar *Ver script*.

**Pendiente.** El bloque de *Available From* está probado como texto (`VpnScriptTest`), **no en un
RouterOS real**. Hay que verlo en `/log` la primera vez que se pegue en un v6 y en un v7 (P-156).
En Tocaima falta todavía lo operativo del § 152: liberar almacenamiento (*could not save
configuration changes*) y poner la misma contraseña nueva en el router y en ISPWatch.

**Pruebas.** `VpnScriptTest` (+3: *Available From*, puertos de la ficha, el mismo bloque en
WireGuard) y `RouterShowsVpnConfiguredTest` (3). Recorrido de navegador
`tests/Browser/router-script-y-pantallas.mjs` (6 pasos) con el simulador de la API de RouterOS:
- crear y caer en la ficha;
- generar el script y ver la red del túnel y el usuario `ispwatch` en el formulario;
- abrir un router conectado (en tema oscuro y claro);
- un comentario que sobrevive a *Comprobar conexión* y se guarda.

---

## 156. Contexto para agentes de IA: `CLAUDE.md` con mapa del proyecto + Laravel Boost — 2026-12-10

> Portado a `main` en KAN-129 · R3 desde `86be442` (respaldo de `develop`), donde era el § 119 del
> 2026-11-03. Cambios al portarlo: sin el flujo `develop`, y `browser_logs_watcher` apagado (§ 158).

**Por qué.** `CLAUDE.md` —lo único que un agente lee solo al abrir el repositorio— tenía una
regla (la documentación). Todo lo demás vivía en `/docs`, que pesa ~1,8 MB y no se puede
leer entero en cada sesión. Resultado: cada sesión gastaba miles de líneas de lectura en
reorientarse, y un agente que no las leía partía sin saber que el `.env` local ve producción, que
`migrate:both` escribe en ella o que SQLite esconde la mitad de las trampas.

**Qué se hizo.**

- **`CLAUDE.md`** ganó, encima de la regla de documentación: nota de precedencia, contexto rápido
  (stack, mapa «dónde va cada cosa»), las nueve reglas que no se ven leyendo el código, un índice
  de `/docs` por pregunta, el principio «verificar en código y `git log` antes de afirmar» y el
  protocolo de Jira (KAN; *In Review* al abrir PR, *Done* lo marca una persona; qué no se hace
  sin preguntar).
- **Laravel Boost 2.10** (`laravel/boost`, dev). Aporta guías de Laravel 12 / PHPUnit, cuatro
  skills (`laravel-best-practices`, `testing-best-practices`, `tailwindcss-development`,
  `infer-conventions`) y un servidor MCP (`.mcp.json` → `php artisan boost:mcp`) con esquema de
  BD, logs, último error y búsqueda en la documentación oficial según la versión instalada.
- **`config/boost.php`** publicado para recortarlo. Fuera: las herramientas `database-query` y
  `tinker` (el `.env` local apunta a Supabase, donde `public` es producción), y las guías de
  Pint, Livewire/Volt, Laravel Cloud y Herd, que no aplican. `boost.json` registra el agente
  `claude_code` para que `boost:update` funcione.

**Decisiones.**

- **Excluir `database-query` aunque sea de solo lectura.** Corre dentro de una transacción
  `READ ONLY`, así que no puede escribir; pero sí leer `public.customer_profile`, y eso mete
  datos personales de clientes reales en el contexto de un modelo. La estructura —que es lo
  útil para escribir migraciones— la da `database-schema`.
- **Excluir la guía de Pint.** `vendor/bin/pint --test` falla en casi todo `app/`: el código
  nunca se formateó con Pint. La guía obliga a pasarlo por cada archivo tocado, lo que haría que
  un fix de una línea traiga cientos de líneas de formato. Adoptar Pint es una decisión aparte
  (MEJORAS P-158).
- **Precedencia explícita.** La guía `foundation` de Boost dice «solo crea documentación si el
  usuario lo pide», lo contrario de nuestra regla. No se puede excluir esa guía, así que la nota
  de precedencia al inicio de `CLAUDE.md` deja claro cuál manda.

**Verificado.** El servidor MCP responde a `initialize` y `tools/list`; la lista no incluye
`database-query` ni `tinker`. Boost no arranca en tests (`runningUnitTests()`) ni fuera de
`local`/debug.

**Lo que esto no da.** Boost no escribe ni mantiene `/docs` ni sabe nada del negocio: eso sigue
siendo la sección propia de `CLAUDE.md`, que hay que mantener a mano. Ningún archivo evita del
todo que un agente alucine; lo que lo reduce es que sepa dónde verificar.

---

## 157. Migraciones sólo en `ispwatch_dev` desde local, y el panel de failover vuelve a cargar — 2026-12-10

> Portado a `main` en KAN-129 · R3 desde `f556241` (respaldo de `develop`), donde era el § 124 del
> 2026-11-07. `main` seguía con los dos fallos.

### La regla de `migrate:both` estaba al revés

`CLAUDE.md`, `MANUAL_DESARROLLADOR` § 5, `BASE_DATOS` y `ARQUITECTURA` decían «siempre
`migrate:both`». Ese comando aplica la migración también en `public`, es decir, cambia producción
desde una máquina local **antes** de que el código que la usa esté desplegado. El flujo real es
otro: App Platform corre `php artisan migrate --force` en el job `migrate` (*PRE_DEPLOY*) en cada
push a `main`. Desde local sólo se migra `ispwatch_dev`. Lo corrigió el responsable del proyecto
el 2026-11-04 y ahora la documentación lo dice igual. Las entradas antiguas de esta bitácora que
mencionan `migrate:both` se dejan como están: registran lo que se hizo entonces.

Al revisar el texto apareció otra trampa: `db:sync-dev` llama a `migrate:both --force` antes de
copiar, salvo con `--no-migrate`. Los dos comandos se corrigieron en el § 158.

### `GET /api/billing/action-logs` fallaba en PostgreSQL justo cuando había algo que mostrar

El panel de «Acciones masivas → failover de facturación» pedía
`customer.customerProfile:id,user_id,name,last_name,phone`. `customer_profile` **no tiene** `id`
(su clave es `user_id`) **ni** `phone`. Desde el 2026-05-27 (`ce6028f`), en PostgreSQL la carga
del perfil lanza *column does not exist* y la petición responde 500. Con la lista vacía no se
nota, porque el *eager load* no llega a ejecutarse. Por eso sólo fallaba cuando había facturas
fallidas que revisar. El reintento individual (`POST …/{id}/retry`) tenía el mismo `:id`. Es la
misma causa que el `TicketLinkController` (trampa 60 del manual): SQLite toma el
identificador desconocido entre comillas como un literal y los tests no lo ven.

**Corrección.** Las dos cargas piden `customerProfile:user_id,name,last_name`. La pantalla sólo
usa nombre y apellido (`MassActions.vue`, `logCustomerName`), así que quitar `phone` no le quita
nada. `tests/Feature/Billing/BillingActionLogEndpointTest.php` cubre el listado y el reintento
(con `BillingService` simulado). En SQLite pasan con y sin el arreglo; quien los hace fallar es el
job PostgreSQL del CI.

---

## 158. Cierre de KAN-129: agentes, migraciones, `is_superadmin` y por qué no hay `develop` — 2026-12-10

R3, la última parte del rescate de `backup/develop-cno`. Entran `86be442` (§ 156) y `f556241`
(§ 157). Lo demás es nuevo.

### `migrate:both` se niega y `db:sync-dev` sólo migra desarrollo

La salvaguarda de KAN-95 **no frenaba `migrate:both`**: mira el esquema con el que arranca el
comando (`ispwatch_dev`), y éste salta a `public` después. Ahora pregunta por el **host**
(`ProductionDatabaseGuard::isManagedConnection`) y termina con error.

- **Negarse y no avisar**: con `--force`, o lanzado por un agente, nadie lee un aviso.
- **`db:sync-dev` no se niega**: traer datos a desarrollo es legítimo. Sólo deja de migrar `public`,
  y si la migración de `ispwatch_dev` falla se detiene **antes** de borrar.

### `users.is_superadmin` ya tiene migración

Existía en producción sin que ninguna migración la creara. `2026_12_11_000001` la crea si falta y
no toca nada si existe; su `down()` está vacío para no borrar valores reales. `User` gana el cast
`boolean`: sin él, SQLite devuelve `1` y el `!== true` de `SupportReportController` dejaba fuera al
superadministrador. Los lectores de la marca no cambian.

### Decisión: no se usa el flujo `develop`

No se rescatan `ad76edf` ni el PR #331. **Una tarea = una rama desde `main` = un PR contra
`main`.** Con `develop` se acumularon semanas de trabajo que nunca llegaron a `main`, y rescatarlo
costó KAN-129 entero (R1, R2 y R3). Dos ramas largas sólo compensan si alguien hace releases, y
aquí nadie los hacía. Lo que `develop` quería evitar (que cada merge sea un despliegue sin revisar)
se resuelve protegiendo `main` (P-159). `tests.yml` no depende de `develop`.

### Secretos en un repositorio público

`.claude/settings.json` llevaba un token Bearer dentro de comandos autorizados; se quitó. No se
reescribe el historial: lo filtrado se revoca (P-160).

### Boost

`browser_logs_watcher` queda apagado: inyecta un script en las páginas locales. El servicio web de
`.do/deploy.template.yaml` declara ahora `composer install --no-dev`, como los demás componentes;
antes dependía del valor por defecto del buildpack.

**Pruebas.** `SuperadminFlagTest`, `SchemaCommandsStayInDevTest` y `BillingActionLogEndpointTest`.
