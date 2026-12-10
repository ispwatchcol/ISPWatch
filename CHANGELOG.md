# Registro de cambios — ISPWatch

Todas las versiones publicadas de la plataforma, la más reciente arriba.

El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y el
número de versión sigue [SemVer](https://semver.org/lang/es/). La política —qué
cambia MAYOR, MENOR o PARCHE— está en [`config/version.php`](config/version.php)
y explicada en el [manual del desarrollador](docs/MANUAL_DESARROLLADOR.md).

> **Esto no es la bitácora técnica.** Aquí va lo que le cambia al usuario, en su
> idioma. El *porqué* de cada decisión, las causas raíz y la deuda aceptada
> viven en [`docs/BITACORA_TECNICA.md`](docs/BITACORA_TECNICA.md), que es un
> documento distinto y mucho más largo a propósito.

> **Esta versión no es la de la API pública.** `/api/v1/partner` tiene su propio
> contrato y su propio ciclo de vida (ver [`docs/openapi/`](docs/openapi/)).

---

## [1.11.0] — 2026-12-10

Conectar un router con ISPWatch es copiar y pegar, y la ficha del router dice si ya está
conectado. Detalle en la bitácora técnica, sección 155.

### Añadido

- **Tarjeta «Conexión con el central» en Editar router.** Muestra el túnel entre ISPWatch y el
  router y dice en palabras si está conectado, con qué IP y desde cuándo. Lo comprueba sola al
  abrir la ficha.
- **Pasos para el script**: copiar, pegar en la terminal del router y comprobar, con un botón
  para cada cosa.
- **Al crear un router, el sistema te lleva a su ficha** para conectarlo en el acto.

### Cambiado

- **Nuevo router y Editar router, por secciones**: datos del equipo, acceso, red de clientes,
  control de clientes, facturación y notas. Los botones de guardar quedan siempre a la vista.
- **El script deja entrar al central por SSH y API aunque esos servicios estén limitados a tus
  redes**: agrega la red del túnel sin quitar las tuyas.
- **El script respeta los puertos SSH y API de la ficha**; antes los devolvía a 22 y 8728.

### Corregido

- **Editar router ya no abre como si el router fuera nuevo** cuando ya tiene el script.
- **«Comprobar conexión» ya no borra lo que estabas escribiendo** en el formulario.
- **Generar el script y guardar ya no deja al router sin usuario de gestión.**

## [1.10.0] — 2026-12-10

Soporte: fallas masivas y tickets repetidos. Detalle en la bitácora técnica, sección 154.

### Añadido

- **Incidentes masivos.** Al crear un ticket se elige **Individual** o **Masivo**. El masivo se
  radica sobre el elemento de red que falló y los tickets de los clientes se le asocian. Cuando
  vuelve el servicio, los asociados pasan con él a *Servicio restablecido*, sin cerrarse solos.
- **Duplicados.** Marcar un ticket como duplicado pide decir de cuál.
- **Aviso al crear** si hay una falla masiva en la red de ese cliente.
- **Relaciones y Afectación** en el detalle: incidente, asociados, duplicados, si la falla se
  repite, cuántos servicios se afectaron y por cuánto tiempo.
- **En la cola**, la etiqueta *Masivo*, un vistazo a sus asociados y un filtro por tipo.
- **En Estadísticas**, incidentes, servicios afectados, minutos-cliente y reincidencia. La
  exportación trae las columnas nuevas.

### Cambiado

- **Los duplicados y los tickets asociados a un masivo ya no cuentan como resueltos** ni en los
  tiempos de atención: los resolvió otro ticket. Si los usabas, esas cifras pueden bajar.

### Corregido

- **Pasar de un ticket a otro** desde un enlace dejaba en pantalla el ticket anterior.
- **Las fechas** de la lista, del detalle y de la ficha del cliente salen siempre en hora de Bogotá.

## [1.9.0] — 2026-12-09

Registrar un pago ya no se queda esperando al router. Detalle en la bitácora técnica, sección 153.

### Añadido

- **«Pago registrado · Reconexión en curso».** Si el router del cliente no contesta en unos 20
  segundos, el pago queda guardado y la reconexión sigue sola. Con **Consultar estado** se ve cómo
  va, sin recargar.
- **«Reconexión pendiente» en la lista y en la ficha** del cliente que pagó y cuyo router todavía
  no confirma, en vez de un *Activo* a secas. La lista se puede filtrar por ese estado.
- **Aviso en Acciones masivas** cuando a un cliente que pagó se le agotaron los reintentos.

### Corregido

- **Se acabó el error de tiempo agotado al cobrar** con un router lento.
- **Las reconexiones pendientes se reintentan cada pocos minutos**, no cada hora.
- **Nunca dos reconexiones a la vez** sobre el mismo cliente, se pidan desde donde se pidan.

## [1.8.1] — 2026-12-07

Suspender y activar dicen la verdad cuando el router no aplica el cambio. Detalle en la bitácora
técnica, sección 152.

### Corregido

- **Aviso amarillo, no verde, cuando el router falla.** Si el corte o la reconexión quedan en
  ISPWatch pero no en el router, el aviso lo dice: el suspendido sigue navegando, o el activado
  sigue sin servicio, e ISPWatch lo reintentará.
- **El aviso trae el motivo que dio el router**, no un texto genérico en inglés, y es el de la
  operación que acabas de hacer. Antes podía mostrar el error de otra (al suspender salía
  «Failed to remove IP from suspended list», que es de una reconexión).
- **El mismo motivo queda en el panel de Failover de Cortes.**
- **«Nadie respondió en esa dirección»** manda a revisar primero el firewall del router, y ya no
  culpa a un cambio de IP que ISPWatch corrige solo.

## [1.8.0] — 2026-12-07

Diagnóstico del túnel con el central más claro. Detalle en la bitácora técnica, sección 151.

### Agregado

- **La ficha del router dice por qué túnel lo gestiona ISPWatch** («Túnel con el central: L2TP»),
  y avisa si la ficha estaba marcada con otro tipo.
- **Comando `vpn:wireguard-residue`** para quien opera el central: lista lo que ISPWatch dejó de
  WireGuard y, solo si se pide, retira lo suyo que ya nadie usa. Nunca toca lo de otro aplicativo.

### Corregido

- **«Verificar VPN» revisa el túnel que de verdad se usa.** Antes podía decir «VPN ACTIVA» por un
  túnel sobrante mientras la gestión del router fallaba.
- **«No se pudo abrir SSH al router»** ya no afirma que el router rechazó la conexión ni culpa al
  puerto. Dice que el equipo no explicó la causa y manda a revisar primero que la dirección sea la
  de ese router.

## [1.7.3] — 2026-12-07

Corrección para routers que el sistema intentaba gestionar por un túnel que no era el suyo.
Detalle en la bitácora técnica, sección 150.

### Corregido

- **Altas que no se cargaban al router y clientes que pagaban y seguían cortados.** Un router
  quedó marcado para gestionarse por WireGuard, pero en el central ese túnel es de otro
  aplicativo: ISPWatch marcaba a una dirección que no era la suya («No se pudo abrir SSH al
  router 172.18.x.x»). Ahora ISPWatch gestiona **todos** los routers por su túnel L2TP.
- **«HAY OTRO TÚNEL desde la misma IP pública»** ya no aparece por un túnel de otro tipo o de
  otro aplicativo. Solo avisa cuando dos túneles L2TP entran desde la misma conexión, que es
  cuando de verdad se tumban entre sí.

## [1.7.2] — 2026-12-04

Dos correcciones para quien integra un servidor RADIUS (AAA). Detalle en la bitácora técnica,
sección 149.

### Corregido

- **API para integradores: `GET /routers?managed_by_external_aaa=true` respondía 422.** El
  contrato publicado documenta `true` / `false`, pero el servidor sólo aceptaba `1` / `0`. Ahora
  acepta las dos formas.
- **Suspender o activar a mano un cliente de un router RADIUS** decía «sin router asignado»,
  como si algo hubiera fallado. Ahora dice que el cambio lo aplica tu servidor RADIUS. Y a un
  cliente con router pero sin IP le dice eso mismo, en vez de que no tiene router.

## [1.7.1] — 2026-12-03

Los routers RADIUS (AAA) por fin se pueden usar para dar de alta clientes. Detalle en la
bitácora técnica, sección 148.

### Corregido

- **Al crear o editar un cliente en un router RADIUS, el plan salía vacío** («No hay
  opciones») y no se podía guardar. Ahora se ofrecen los planes **PPPoE**, se piden usuario y
  contraseña PPPoE (con ese usuario tu servidor RADIUS autentica al cliente), la IP queda como
  opcional y sólo aparece **Guardar**: en ese router no hay nada que cargar.
- **«Cargar a RB» de un plan hacia un router RADIUS** pedía «generar el script VPN». Ahora esos
  routers no aparecen como destino, y si llega una carga, la respuesta explica que ISPWatch no
  escribe en un router RADIUS y que la velocidad la aplica tu servidor.
- **Aprovisionar** a un cliente de un router RADIUS ya no exige IP.
- **Editar Router** mencionaba a otra plataforma en la ayuda del campo *Failover*.
- **Así queda el ciclo** (facturación del router) decía «Se emite el sin día configurado»
  cuando faltaban días. Ahora cada línea dice «sin día configurado» con su propia frase.

## [1.7.0] — 2026-12-02

Inventario con un filtro por columna, para encontrar un serial sin que se mezclen
modelos, técnicos o clientes. Detalle en la bitácora técnica, sección 147.

### Añadido

- **Equipos y existencias** tiene una cajita debajo de cada título de la tabla
  (ID, Dispositivo, Serial / MAC, Proveedor y Dónde está). Cada una busca **solo en
  su columna**: `00239DF8` en *Serial / MAC* trae los equipos con ese pedazo de
  serial, y nada más. Se combinan entre sí y con la búsqueda de arriba, y las
  tarjetas de conteo cuentan lo filtrado. El ID es exacto. Valen las mismas reglas
  que la búsqueda general: sin tildes, sin mayúsculas y sin guiones.
- En el celular, las mismas cajas están en el recuadro de filtros, bajo **Filtrar por
  columna**.

## [1.6.1] — 2026-12-02

Entrar al sistema ya no depende de las mayúsculas, y el alta de personal deja de
crear usuarios con el dominio repetido. Detalle en la bitácora técnica, sección 146.

### Corregido

- **Iniciar sesión no distingue mayúsculas en el usuario.** `Juan.Perez@Mi-ISP`
  entra igual que `juan.perez@mi-isp`. La contraseña sí las sigue distinguiendo.
- **Si dos cuentas tienen el mismo usuario** (por ejemplo, dos clientes «Juan
  Pérez»), entra la que tenga esa contraseña. Antes entraba siempre la misma y la
  otra nunca podía.
- **Personal → Nuevo** guarda el usuario en minúsculas, corta lo que se escriba
  después de la @ (antes quedaba `usuario@empresa@empresa`) y rechaza un usuario
  que ya tenga otro empleado activo.
- **Personal → Editar** por fin guarda el cambio de **Nombre de usuario**. Antes el
  campo se podía editar pero no se guardaba. Si el usuario actual está mal escrito,
  la pantalla lo avisa y lo corrige al guardar.

## [1.6.0] — 2026-12-02

Tiempos de soporte con mediana y percentiles, pagos que no entran dos veces, una
facturación mensual que no se cae por un solo cliente, y un inventario que dice
dónde está el equipo repetido. Detalle en la bitácora técnica, secciones 139 a 145.

### Añadido

- **Soporte → Estadísticas** muestra la **mediana, el P90 y el P95** del tiempo
  hasta la solución y hasta el cierre, no solo el promedio. Tiene filtros
  (incluidos router y sectorial) y el botón **«Exportar CSV»** con todos los
  tickets del filtro. «Este mes» y las fechas del archivo van en hora de
  Colombia. Funciona igual en el flujo simple y en el formal.

### Corregido

- **Un pago reenviado ya no entra dos veces.** Si la pantalla se queda esperando
  mientras reconecta al cliente y se vuelve a enviar, el sistema reconoce el
  mismo pago. Si se registra a mano uno idéntico a uno reciente, avisa.
- **La facturación mensual ya no se corta entera por el error de un solo
  cliente o router**: los demás se facturan y el error queda anotado.
- **La cartera del instalador ya no asigna a una factura más de lo que esta
  todavía debe.**
- **«Ya tienes otro equipo registrado con este serial» dice ahora cuál y dónde
  está**: el modelo, si está en bodega, a quién está asignado o en casa de quién
  está instalado, y la fecha de ingreso. Si ya está en el inventario, lo dice:
  no hace falta cargarlo otra vez. Lo mismo con la MAC.

---

## [1.5.0] — 2026-11-26

El técnico ve sólo sus equipos. Detalle en la bitácora técnica, sección 138.

### Añadido

- **Mis equipos** (*Inventarios → Mis equipos*): el técnico ve lo que tiene
  asignado —cuántos de cada modelo, cada equipo con su serial y su MAC, y los
  materiales con su cantidad—, sin bodegas, sin lo de los demás y sin precios.
  Permiso nuevo **«Ver sólo mis equipos»**, que ya traen los roles Técnico.

### Cambiado

- En una orden o un ticket, **el técnico ve y usa únicamente lo suyo**, aunque
  la orden sea de otro técnico. Lo del técnico asignado y las bodegas los ve
  sólo quien administra el inventario (la captura en oficina).
- La lista de todos los equipos se abre sólo con **«Ver Inventario»** (antes
  también con «Ver Soporte Técnico»).

### Importante para cada ISP

- Si a tu rol Técnico le marcaste **«Ver Inventario»**, desmárcalo en Roles:
  ese permiso abre todo el inventario, y con él el técnico sigue viéndolo.

---

## [1.4.0] — 2026-11-26

Lo que se marca en **Roles** es lo que vale. Detalle en la bitácora técnica,
sección 137.

### Corregido

- **Un técnico puede cambiar el estado, anotar, cerrar y reabrir tickets si su
  rol tiene esas casillas.** Antes esas acciones exigían además que el rol
  fuera Administrador o Staff, y el técnico con «Tickets · cerrar» marcado
  recibía «no tienes permiso». Nadie ganó permisos con el cambio: los técnicos
  tienen lo que se les haya marcado.
- **El aviso rojo «No tienes permiso» ya no aparece al abrir cualquier
  pantalla** a quien no administra la empresa (técnicos, Staff, Contabilidad).
  Lo provocaba el reloj del menú.
- **Pruebas técnicas opcionales en el flujo simple**: el bloque lo dice y ya no
  avisa que sin medición final no se puede cerrar (eso es del flujo formal).

### Cambiado

- **Instalaciones → Técnico** lista también a los administradores y a
  cualquier rol con «Tickets · registrar intervenciones técnicas», con el rol a
  la vista. Antes, sólo el rol Técnico.

### Añadido

- Permiso **«Tickets · generar cobros de la visita»**: cobrar desde un ticket
  ahora se da o se quita en Roles. Lo traen Administrador y Staff, que eran
  quienes cobraban.

---

## [1.3.0] — 2026-11-26

Respuesta a un reporte de un ISP sobre inventario e instalaciones. Detalle en la
bitácora técnica, sección 136.

### Añadido

- **Descontar material** desde *Entregas y traspasos*: si se ingresó de más
  (500 m en vez de 50), o el material se dañó, se perdió o volvió al proveedor,
  el saldo se baja con un motivo obligatorio. Nada se borra: queda en
  *Movimientos* con quién lo hizo. Un error de digitación queda como
  **Ajuste** («Corrección de inventario») y no se cuenta como pérdida.
- **Buscador en Instalaciones**: por nombre, cédula, teléfono, correo,
  dirección, técnico, equipo o número de orden, sin importar tildes. Se
  conserva al volver atrás desde el detalle.
- **Cuántos hay de un modelo**: en *Equipos y existencias* las tarjetas cuentan
  los equipos en bodega, con técnicos, instalados y de baja **de lo que estás
  buscando**, y cuántos están disponibles. Pulsar una tarjeta filtra la lista.

### Corregido

- *Equipos y existencias*: al buscar, el paginador contaba todo el inventario,
  ofrecía páginas que no existían y la lista quedaba en blanco sin forma de
  volver. Ahora cuenta sólo lo encontrado y vuelve a la primera página.
- *Entregas y traspasos* ya muestra los **materiales por cantidad**: abre en la
  bodega que tiene existencias (antes en «Bodega (sin sucursal)», que nunca
  tiene materiales), dice qué tiene cada origen y, si el elegido no tiene
  materiales, indica dónde están.

### Cambiado

- Las tarjetas de *Equipos y existencias* ya no cuentan modelos, proveedores y
  sucursales (eso está en *Catálogo*): «En stock» mostraba el número de
  **modelos** y se leía como equipos en bodega.

---

## [1.2.0] — 2026-11-26

Tres meses de trabajo que no se habían numerado: entre la 1.1.1 y esta versión
se publicaron más de 140 cambios sin subir el número. Esta entrada los resume
por tema; el detalle de cada uno está en la bitácora técnica, secciones 52 a 135.

### Añadido

- **Pestaña «Equipos» en la ficha del cliente.** Muestra qué equipos tiene
  instalados (serial, MAC, desde cuándo y en qué orden o ticket), los
  materiales que se le han usado sumados por producto, y los equipos que se le
  retiraron.
- **Inventario conectado a instalaciones y soporte.** La hoja de instalación y
  los tickets descargan equipos y materiales del inventario de quien los tiene;
  los equipos se pueden retirar del cliente desde un ticket; los consumibles se
  descuentan por cantidad, con unidades de medida; la entrada de inventario
  puede generar el gasto automáticamente; y todo queda en un kardex.
- **Ingresar al inventario** como un solo lugar para las compras, y buscador en
  todas las listas largas de «asignar a», material y diagnóstico.
- **Tickets más fáciles:** cola de trabajo con pestañas, alta en tres pasos,
  «Siguiente paso» y «Resolver y cerrar». Cada ISP puede elegir un flujo simple
  o el formal; el asunto sale de un catálogo.
- **Acuerdo de pago en cuotas** para la instalación y para los cargos de un ticket.
- **Archivado de clientes y expedientes** en lugar de borrado, con su historial
  de facturación y de tickets.
- **Aviso de llaves de API por vencer**, y el «Estado del Sistema» muestra datos reales.
- **Corte del panel por falta de pago del ISP** (a través de Converza).

### Cambiado

- **Permisos revisados en toda la aplicación:** permisos de solo lectura ya no
  permiten borrar ni modificar, y cada pantalla pide el permiso que le corresponde.
- **La hoja de instalación solo registra lo que existe en el inventario**; ya no
  se escriben equipos a mano.
- **Un router RADIUS** ya no obliga a inventar IP, usuario y contraseña.

### Corregido

- **Facturación:** la factura mensual de octubre salió un día tarde por un
  bloqueo del planificador; mensualidades faltantes; pagos convertidos en saldo
  a favor sin querer; formas de pago renombradas que dejaban pagos sin forma de
  pago; la cartera ya no reescribe abonos hechos en Facturación.
- **Cortes y reconexiones:** el cliente que pagaba podía quedar cortado en el
  router aunque la pantalla dijera «reactivado»; mudar un cliente de router lo
  dejaba también en el router viejo.
- **Inventario:** un equipo instalado en la orden de un prospecto salía como
  «Instalado · cliente», sin nombre, y no pasaba al cliente al darlo de alta.
- **Tickets:** el ticket podía cambiar de manos sin rastro o cerrarse de un
  clic; el técnico no podía elegir técnico ni registrar la visita en algunos
  roles; editar un ticket como técnico fallaba.
- Varios errores de pantalla: equipos que no se podían editar, «eliminado
  correctamente» que no eliminaba, avisos escondidos detrás de ventanas, y el
  mapa que se movía al alternar una capa.

### Seguridad

- Las contraseñas de routers y elementos de red ya no se devuelven en la API.
- Ningún listado cruza datos entre ISPs (facturación, inventario, soporte).
- Las fotos de sectoriales ya no son públicas.

---

## [1.1.1] — 2026-08-21

### Corregido

- **La lista de direcciones IP autorizadas de una llave de API no funcionaba
  contra tráfico real.** Cualquier llamada externa a la API pública era
  rechazada con «IP no autorizada», sin importar qué tan bien estuviera
  configurada la llave. La aplicación estaba comparando contra la dirección
  del proveedor que enruta el tráfico, no contra la del que realmente llama.
  Se descubrió al emitir la primera llave real para un integrador y
  confirmarse con la primera llamada de prueba. El mismo arreglo corrige,
  además, el conteo de intentos de inicio de sesión, de registro y de firma
  remota de contrato, y el registro de auditoría: todos dependían del mismo
  dato.

---

## [1.1.0] — 2026-08-20

Versión de resiliencia. El 20 de agosto la plataforma estuvo quince horas
inaccesible y **nadie recibió una alerta**, porque el chequeo de salud respondía
«todo bien» sin comprobar nada. Esto cierra ese hueco.

### Añadido

- **Chequeo de salud real.** `GET /health` verifica de verdad la base de
  datos, el caché, la cola, el planificador y las migraciones pendientes, y
  devuelve el detalle por componente. Está pensado para que lo consulte un
  monitor externo cada minuto: si algo se cae, ahora se sabe en minutos y no al
  día siguiente. El chequeo anterior (`/up`) sigue existiendo, pero sólo dice si
  el proceso está vivo.
- **Aviso por silencio del planificador.** El planificador deja una señal de vida
  cada minuto. Si deja de hacerlo, el chequeo lo reporta como caído. Es la única
  forma de detectar que las tareas automáticas —facturar, cortar, recordar— no se
  están ejecutando, algo que hasta ahora sólo se notaba a fin de mes al ver que
  no había facturas.
- **Segundo vigilante independiente.** Esa misma señal se puede enviar además a un
  servicio externo distinto del que vigila la página. Sirve para lo que ningún
  monitor cubre por su cuenta: enterarse de que el propio monitor dejó de
  funcionar.

### Corregido

- **La página quedaba dando vueltas cuando la base de datos no respondía.** El
  navegador entraba en un bucle infinito de redirecciones y mostraba
  «te ha redirigido demasiadas veces», sin ninguna pista de qué pasaba ni nada que
  el usuario pudiera hacer. Ahora aparece una página clara que explica que el
  servicio no está disponible, que no se perdió nada de lo guardado y que el
  equipo técnico ya fue avisado.
- **Los errores de conexión se reportaban como si fueran datos mal escritos.**
  Cuando la base de datos no respondía, el sistema contestaba «Ocurrió un error al
  procesar tu solicitud», el mismo mensaje que para un campo mal llenado. Ahora
  distingue las dos situaciones.
- **Entrar sin llenar todos los campos daba «Error interno del servidor».** Un
  olvido en el formulario de acceso se mostraba como una falla del sistema en vez
  de indicar qué campo faltaba.

---

## [1.0.0] — 2026-08-19

Primera versión numerada. La plataforma llevaba en producción desde mayo de 2026
bajo el tag `v1.0.0-beta`, con 395 commits encima y sin forma de saber qué había
desplegado: la pantalla de Sistema mostraba `v1.0.0` escrito a mano. Este release
no "añade" todo lo de abajo — **le pone nombre a lo que ya estaba funcionando** y
abre el registro de aquí en adelante.

### Añadido

- **Contrato OpenAPI de la API pública.** `docs/openapi/ispwatch-partner-v1.yaml`,
  descargable desde la propia API (`GET /api/v1/partner/openapi.yaml`). Es lo que
  se le entrega a un integrador para que conecte su sistema.
- **Centro de Ayuda con índice fijo**, buscador, lectura en la misma página y
  enlace directo por artículo.
- **Sección «Integraciones y API»** en el Centro de Ayuda: cómo emitir una llave,
  qué ve cada permiso y qué revisar cuando el integrador reporta un error.
- **Auto-servicio de llaves de API**: el ISP emite las suyas desde
  **Configuración → Llaves API**, con allowlist de IP y vencimiento obligatorios.
- **Firma remota del contrato** por enlace, sin que el cliente tenga que ir a la
  oficina.
- **Plantillas de documentos** editables por el ISP.
- **Historial de tráfico WAN** por router.
- **Carga masiva de inventario**, espejo de la de clientes.
- **Versionado del producto**: este archivo, `config/version.php` y la pantalla de
  Sistema mostrando la versión real.

### Cambiado

- El aviso de factura, el corte por mora y la reconexión al pagar **respetan el
  interruptor de gestión externa** del router: si un orquestador ajeno administra
  ese equipo, ISPWatch ordena el cambio comercial pero ya no le escribe.
- La pantalla de Sistema muestra la **versión y la fecha de publicación reales**.
  Antes el número estaba escrito a mano y la "última actualización" era la fecha
  de hoy, cualquier día que se mirara.

### Corregido

- **Un cliente que pagaba podía quedarse cortado para siempre**: el corte quedaba
  atrapado en un estado intermedio y el reconciliador lo volvía a cortar.
- **La factura del servicio no salía** en altas de mitad de mes cuando el router
  no tenía configurado el día de facturación; sí salía la de instalación.
- **Borrar un router dejaba a sus clientes huérfanos.** Ahora se rechaza mientras
  tenga clientes vivos.
- **`router:probe-overlay` decía «todos responden» con la flota caída**: los
  routers sin túnel no se contaban en ningún estado.
- **El túnel L2TP colgaba del perfil PPP del cliente** y se quedaba con la IP
  equivocada: ISPWatch perdía el equipo sin ningún error visible.
- **Subir varias fotos de instalación fallaba** por el límite del gateway.
- **Un permiso nuevo no llegaba a los roles de administrador ya existentes**, que
  quedaban sin ver la pestaña correspondiente.

---

## [1.0.0-beta] — 2026-05-18

Primer punto estable en producción: clientes, facturación, corte y reconexión
automáticos contra MikroTik, inventario, soporte e instalaciones.

No tiene entrada detallada: el registro empieza formalmente en 1.0.0.
