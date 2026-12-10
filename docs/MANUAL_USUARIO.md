# MANUAL DE USUARIO — ISPWatch

> Guía paso a paso para el uso diario del sistema. Escrita en lenguaje sencillo,
> sin conocimientos técnicos previos.
> Si eres desarrollador, busca [`MANUAL_DESARROLLADOR.md`](MANUAL_DESARROLLADOR.md).
>
> **Este documento es la fuente de verdad del manual.** Lo que el usuario lee dentro de la
> aplicación (**Manual → Centro de Ayuda**) es su espejo, y sale de
> `database/seeders/HelpCenterSeeder.php`. **Si corriges algo aquí, corrígelo también allí**:
> los dos ya se separaron una vez y el de la app acumuló información falsa durante meses.
>
> El contenido nuevo que además debe existir **en producción** no puede ir sólo en el
> seeder: los seeders no corren allí. Va en `database/seeders/content/*.php` —archivo
> compartido— y una migración lo inserta. Ver § 20.

**Última actualización:** 2026-11-26 (el técnico ve sólo sus equipos, «Mis equipos»; roles: lo que marcas es lo que vale, cobros de la visita; pruebas técnicas opcionales en el simple; técnicos de instalación; inventario y buscador de Instalaciones)

---

## Índice

1. [Qué es ISPWatch](#1-qué-es-ispwatch)
2. [Iniciar sesión](#2-iniciar-sesión)
3. [Cómo moverse por el sistema](#3-cómo-moverse-por-el-sistema)
4. [El Panel (Dashboard)](#4-el-panel-dashboard)
5. [Clientes](#5-clientes)
6. [Prospectos e instalaciones](#6-prospectos-e-instalaciones)
7. [Facturación](#7-facturación)
8. [Pagos y recaudos](#8-pagos-y-recaudos)
9. [Corte y reconexión de morosos](#9-corte-y-reconexión-de-morosos)
10. [Gastos](#10-gastos)
11. [Routers y red](#11-routers-y-red)
12. [Sectoriales y fibra óptica](#12-sectoriales-y-fibra-óptica)
13. [Planes de internet](#13-planes-de-internet)
14. [Soporte técnico](#14-soporte-técnico)
15. [Inventario](#15-inventario)
16. [Personal y roles](#16-personal-y-roles)
17. [Configuración de la empresa](#17-configuración-de-la-empresa)
18. [Acciones masivas](#18-acciones-masivas)
19. [Integraciones y API](#19-integraciones-y-api)
20. [Preguntas frecuentes](#20-preguntas-frecuentes)

---

## 1. Qué es ISPWatch

ISPWatch es el sistema donde tu empresa de internet lleva **todo**: los clientes, lo que
cada uno paga, los equipos de la red y el soporte técnico.

Lo que hace diferente a ISPWatch es que **está conectado con los routers de verdad**.
Cuando das de alta a un cliente, el sistema lo configura solo en el equipo. Cuando un
cliente se atrasa en el pago, el sistema le corta el internet solo. Y cuando paga, se lo
devuelve solo. No hay que entrar a ningún equipo a mano.

---

## 2. Iniciar sesión

### Paso a paso

1. Abre el navegador y entra a la dirección de tu empresa (por ejemplo,
   `https://ispwatch-crm.app`).
2. Verás la pantalla de acceso.
3. En **Usuario**, escribe tu **correo de acceso**. Ojo: **no es tu correo personal**.
   Es un correo especial que crea el sistema, con la forma
   `nombre.apellido@nombre-de-tu-empresa`.
   Por ejemplo: `maria.gomez@mi-isp`.
   **No importan las mayúsculas**: `Maria.Gomez@Mi-ISP` también entra (desde la versión 1.6.1).
4. Escribe tu contraseña. Aquí **sí** importan las mayúsculas.
5. Si quieres que el sistema te recuerde en este computador, marca **Recordarme**.
6. Pulsa **Ingresar**.

### Si algo sale mal

| Mensaje | Qué significa | Qué hacer |
|---|---|---|
| *"Credenciales incorrectas"* | El usuario o la contraseña no coinciden | Revisa que uses el correo **de acceso**, no el personal. Si sigue fallando, pide al administrador que te muestre tu usuario exacto en **Personal** |
| *"Por favor verifica tu correo electrónico..."* | Tu cuenta existe pero nunca confirmaste el correo | Busca el correo de confirmación en tu bandeja (revisa también correo no deseado). Si no llegó, usa **Reenviar verificación** |
| *"Demasiados intentos. Espera N segundos"* | Fallaste la contraseña 5 veces en un minuto | Espera el tiempo que indica e inténtalo de nuevo |
| *"Entrada no válida detectada"* | Escribiste caracteres que el sistema bloquea por seguridad (comillas, punto y coma) | Escribe sólo el correo, sin símbolos raros |

### Si te expulsa solo del sistema

Si estabas trabajando y de repente vuelves a la pantalla de acceso, tu sesión caducó.
Vuelve a entrar; no se pierde nada de lo que ya habías guardado.

### Si aparece «Hay una versión nueva de ISPWatch»

Abajo a la derecha puede salirte un aviso azul diciendo que hay una versión nueva. Significa
que se publicó una actualización mientras tenías la pantalla abierta, y que lo que estás
viendo es la versión anterior.

- **Recargar ahora** — la página se vuelve a cargar y pasas a la versión nueva.
- **Más tarde** — el aviso se cierra y puedes terminar lo que estabas haciendo.

El sistema **nunca recarga solo**: si estás a media ficha, no vas a perder lo escrito. Cuando
termines, recarga tú. Si un compañero te dice que un arreglo «ya está» y tú sigues viendo el
problema, este aviso —o simplemente recargar— suele ser la explicación.

### Si aparece «Servicio suspendido»

En vez del panel puede salirte una pantalla que dice **Servicio suspendido**. Significa que
la suscripción de tu empresa a ISPWatch tiene una **factura vencida sin pagar**. La pantalla
dice desde cuándo y, en el recuadro **Cómo pagar**, a dónde hacer el pago.

**Lo que se suspende es el acceso al panel, no el internet de tus clientes.** Mientras dure:

- Tus clientes **siguen navegando**.
- Las tareas automáticas **siguen corriendo**: facturas del mes, recordatorios, cortes por
  mora y reconexiones automáticas.
- Lo que **no** puedes hacer es entrar a trabajar en el panel: registrar pagos a mano, crear
  clientes, atender tickets, reconectar a alguien desde su ficha… Tenlo en cuenta: si un
  cliente te paga en efectivo durante la suspensión, no vas a poder registrarlo hasta que se
  levante.

**Cuando pagues:** el servicio se reactiva solo en cuanto se registra el pago. Pulsa **Ya
pagué, comprobar de nuevo**; puede tardar hasta un minuto en reflejarse. Si el pago ya está
registrado, el panel vuelve a cargarse y sigues donde estabas.

Desde esa pantalla también puedes **cerrar sesión** y escribirle a soporte con el botón verde
de WhatsApp.

> Si la suspensión fue **manual** (no por una factura), el mensaje te pide comunicarte con
> soporte: en ese caso el pago por sí solo no la levanta.

---

## 3. Cómo moverse por el sistema

A la izquierda está el **menú lateral**. Los grupos que ves dependen de tu rol:
**si no ves una sección, es porque tu usuario no tiene permiso para ella.**

| Grupo | Contiene | Se muestra si tienes |
|---|---|---|
| **Dashboard** | Resumen general | Permiso de estadísticas |
| **Usuarios** | Lista de clientes, agregar cliente, estadísticas, mapa | Ver clientes |
| **Soporte** | Tickets, nuevo ticket, instalaciones, estadísticas | Ver soporte |
| **Gestión** | Routers, planes de internet, sectoriales, topología FTTH | Cualquiera de los tres |
| **Inventarios** | Equipos, stock/modelos, proveedores, sucursales | Ver inventario |
| **Finanzas** | Resumen, facturación, pagos, formas de pago, tipos de factura, servicios adicionales, gastos, categorías | Ver facturación **o** ver gastos |
| **Personal** | Empleados y técnicos | Ver personal |
| **Acciones masivas** | Cargas por Excel y paneles de reintentos | Ejecutar acciones masivas |
| **Configuración** | Datos de la empresa, plantillas, ajustes | Ver ajustes |
| **Manual** | Centro de ayuda | Todos |

**El Centro de Ayuda** tiene el índice fijo a la izquierda y el artículo se lee en la
misma página. El buscador de arriba del índice filtra por tema y por categoría, y cada
artículo tiene su propio enlace (`…/manual#articulo-12`), así que se le puede pasar a un
compañero directo al tema. Al final de cada artículo están el anterior y el siguiente.

> **Importante:** si necesitas ver una sección y no aparece, no es un error del sistema.
> Pídele a un administrador que revise tu rol en **Personal → Roles**.

---

## 4. El Panel (Dashboard)

Es la primera pantalla al entrar. Muestra de un vistazo:

| Tarjeta | Qué cuenta exactamente |
|---|---|
| **Clientes** | **Totales**: clientes habilitados en el sistema. **Activos**: los que además tienen el servicio prendido. **Suspendidos**: la resta de los dos |
| **Ingresos del mes** | El **dinero que entró este mes**: la suma de los pagos registrados con fecha de este mes. No es lo facturado |
| **Saldo pendiente** | Lo que el conjunto de clientes debe: suma de los saldos de las facturas emitidas y vencidas, de **todos** los meses, no sólo del actual |
| **Tasa de recaudo** | Qué porcentaje de lo facturado este mes ya se cobró. Si es 0 % puede ser que aún no se haya emitido nada este mes |
| **Tickets** | Abiertos (incluye los que están en progreso) y urgentes |
| **Infraestructura** | Sectoriales y routers registrados |
| **Actividad reciente** | Últimos movimientos del sistema |

> ⚠️ **La alerta más importante del panel son los routers con falla general.** Si un equipo
> está marcado en falla masiva aparece resaltado con su nombre e IP. Ver [11.6](#116-falla-masiva).

Dos cosas que suelen confundir:

- **"Ingresos del mes" cuenta pagos, no facturas.** Un cliente que paga en agosto una factura
  de julio suma a agosto. Si quieres ver lo *facturado*, ve a **Finanzas → Facturación**.
- **"Saldo pendiente" arrastra deuda vieja.** No mide el mes: mide todo lo que está sin pagar.
  Por eso puede subir aunque este mes se haya cobrado bien.

---

## 5. Clientes

### 5.1 Ver la lista de clientes

**Usuarios → Lista de usuarios.**

Verás la tabla con todos tus clientes. Puedes:

- **Buscar** por nombre, cédula, IP o correo usando la barra de búsqueda.
- **Ordenar** haciendo clic en el encabezado de una columna.
- **Pasar de página** con los controles de abajo.

> **La búsqueda ya no distingue mayúsculas.** Buscar `eliud` encuentra a *Eliud*. Antes no era
> así y podía parecer que un cliente no existía; se corrigió en julio de 2026 en todas las
> pantallas (clientes, facturación, prospectos y tickets).

### 5.2 Crear un cliente

**Usuarios → Agregar usuario.**

El formulario está dividido en bloques. Los campos con asterisco son obligatorios.

**Bloque 1 — Datos personales**

| Campo | Qué poner |
|---|---|
| Nombre * | Nombre del cliente. Si es una empresa, marca **Es empresa** y el apellido queda opcional |
| Apellido | Apellido |
| Cédula * | Documento de identidad |
| Teléfono | Celular de contacto |
| Correo personal * | Correo real del cliente. Debe ser único |
| Correo de acceso | El que usará para entrar. **Si lo dejas vacío, el sistema lo crea solo** |
| Contraseña * | Mínimo 6 caracteres |

> **Sobre las tildes y la ñ:** el nombre se guarda tal cual lo escribes (José Muñoz).
> El correo de acceso se convierte automáticamente a letras sin tilde
> (`jose.munoz@...`), porque los equipos de red no aceptan esos caracteres.

**Bloque 2 — Ubicación**

Dirección, ciudad, departamento, estrato (1 a 6) y precinto del equipo.
También puedes marcar la ubicación en el mapa para que aparezca en **Mapa de usuarios**.

**Bloque 3 — Servicio**

| Campo | Qué poner |
|---|---|
| Plan de internet | El plan que contrató |
| Router | El equipo al que se conecta |
| Sectorial | La antena o elemento que lo atiende |
| IP | La dirección IP que se le asigna |
| Fecha de instalación | **Muy importante**: de aquí sale el cobro proporcional |
| Es fibra | Marca si el cliente es FTTH. Si eliges OLT y puerto NAP, se detecta solo |

> **Regla de la IP:** dos clientes del **mismo router** no pueden tener la misma IP.
> La misma IP sí puede repetirse en **otro** router. Si te da error, revisa que no la
> tenga ya otro cliente de ese equipo.

> **Qué planes aparecen.** La lista de planes depende del **método de control del router**
> elegido: un router PPPoE muestra los planes PPPoE; uno HotSpot, los HotSpot; uno PCQ, los
> PCQ; uno Simple Queue, los Queue. Un router **RADIUS (AAA)** muestra los planes **PPPoE**,
> porque el servidor RADIUS autentica sesiones PPPoE. Si la lista sale vacía, el aviso
> debajo del campo dice qué tipo de plan hace falta crear en **Planes**.

**Bloque 4 — Primera factura**

Aquí decides qué se le cobra al cliente que entra a mitad de mes:

| Opción | Qué hace |
|---|---|
| **No facturar** | No se le cobra el mes en curso. Su primera factura sale el mes siguiente |
| **Prorrateado** | Se le cobran sólo los días que faltan del mes |
| **Mes completo** | Se le cobra el mes entero, como a un cliente antiguo |

Y además: **meses de cortesía**, que son meses **posteriores** al de instalación que salen
en cero. Por ejemplo: instalado el 16 de julio con *Prorrateado + 1 mes de cortesía*
⇒ paga del 16 al 31 de julio, **agosto sale gratis**, y septiembre vuelve a la tarifa normal.

Si dejas estas casillas vacías, el cliente **hereda** lo que tenga configurado su plan, y si
el plan tampoco lo define, lo del router.

> **El sistema te muestra el cálculo antes de guardar.** Al llenar la fecha de instalación
> y el plan, aparece una vista previa con el monto exacto. **No cobra nada todavía**, sólo
> te enseña el resultado.

**Bloque 5 — Credenciales del equipo**

Según cómo esté configurado el router, te pedirá:
usuario y contraseña **PPPoE**, o usuario y contraseña **HotSpot**, o la **dirección MAC**.
Si no aplica, el bloque no aparece. Un router **RADIUS (AAA)** pide usuario y contraseña
**PPPoE** (con ese usuario tu servidor autentica al cliente) y no pide la *IP local del
secret*, porque en ese router no se crea ningún secret.

**Bloque 6 — Opciones**

- **No facturar a este cliente**: lo saca de **todo** el ciclo automático. No recibe factura,
  ni recordatorio, ni notificación, ni corte. Úsalo para casos especiales (cortesías
  institucionales, pruebas).
- **No enviar notificaciones de factura** *(sólo al **editar** un cliente, no al crearlo)*: a
  diferencia de la anterior, **no** afecta la facturación — la factura se sigue generando cada
  mes y la mora/corte funcionan igual. Sólo apaga el aviso de correo/WhatsApp de factura nueva
  y los recordatorios de pago. Úsalo para clientes que piden explícitamente no recibir esos
  mensajes.

  > **Dónde está.** Todo cliente nuevo nace con las notificaciones **encendidas**. Para
  > apagarlas, guarda el cliente y luego ábrelo en **Clientes → editar**: la casilla está en el
  > mismo bloque de opciones, debajo de «No facturar a este cliente».

  > **Qué apaga exactamente.** El aviso automático de factura nueva, el recordatorio
  > automático de pago, y los **recordatorios masivos** que se lanzan desde el listado de
  > facturas. En un envío masivo el cliente silenciado aparece como *«omitido por preferencia
  > del cliente»*, que **no** es un error: es la preferencia aplicada.
  >
  > **Lo único que sigue saliendo** es el recordatorio que envías **factura por factura** desde
  > la propia factura. Ahí estás decidiendo tú, sobre ese caso concreto, en ese momento — el
  > sistema no te lo bloquea. Si el cliente pidió silencio absoluto, evita también ese botón.

**Guardar**

Tienes dos botones:

| Botón | Qué hace |
|---|---|
| **Guardar** | Registra al cliente **sólo en el sistema**. No toca el router |
| **Guardar y cargar a la RB** | Registra al cliente **y lo configura en el equipo de red** |

En un router **RADIUS (AAA)** sólo aparece **Guardar**: ISPWatch no escribe en ese equipo, así
que no hay nada que cargar. Pulsar Enter en el formulario también guarda sin cargar.

**Cómo funciona "Guardar y cargar a la RB".** El cliente se guarda **de inmediato** y la carga
al equipo se hace **en segundo plano**. No tienes que esperar con la pantalla abierta ni te va
a salir un "tiempo de espera agotado": son dos cosas separadas. La parte del router tarda
alrededor de medio minuto por cliente.

> ⚠️ **El router tiene que tener activada el alta automática** (*Agregar cliente a MikroTik*,
> en su ficha). **Viene apagada de fábrica.** Si está apagada, el cliente se guarda
> perfectamente pero **nunca se carga al equipo**, y el aviso de esto sólo queda en la bitácora
> del sistema — en pantalla no se ve nada raro. Es la causa más común de "creé el cliente y no
> tiene internet".

Si la carga en segundo plano falla (o el router la tenía apagada), entra a la ficha del cliente
y usa el botón de **aprovisionar**. Ese botón exige que el cliente tenga **router**, **plan** e
**IP** asignados (en un router RADIUS la IP no hace falta); si le falta alguno te lo dice y no
hace nada.

#### Qué significa cada aviso de «no se pudo cargar al router»

El cliente **siempre queda guardado**; lo que falla es la parte del equipo de red. El texto del
aviso dice en qué punto se cortó, y cada punto se arregla en un sitio distinto:

| Si el aviso dice… | Qué pasó | Dónde mirar |
|---|---|---|
| `authentication failure` | El sistema llegó al router y el **router rechazó la clave**. En el equipo no se ejecutó nada | El usuario y la contraseña de ESE router en **Routers → Editar**. Si estás seguro de que son correctos, mira el punto siguiente |
| `<connection failed>` · `action timed out` | No se pudo ni abrir la sesión con el router. El equipo no dice por qué | En este orden: que la IP sea la de **este** router (puede haber cambiado al reconectar el túnel), el **Puerto SSH** y que el servicio SSH acepte al CORE |
| `bad parameter` · `no such item` | El router **sí ejecutó** y rechazó la orden | El plan o el perfil que falta en ese equipo, según diga el detalle |

> 🔐 **La trampa del primer caso.** Quien se conecta al router **es el CORE**, no ISPWatch ni tu
> computador. Si el usuario de RouterOS está limitado a una dirección concreta (`address=` en
> `/user print detail`), rechaza la contraseña **correcta** aunque a ti esa misma clave te
> funcione perfectamente desde tu equipo. Es el caso que más tiempo hace perder, porque todo
> parece estar bien.
>
> **No insistas dándole al botón.** Tras varios intentos fallidos el router bloquea por un rato
> la dirección desde la que se intenta —la del CORE— y el aviso cambia a «no conecta». Entonces
> estarás persiguiendo un problema distinto del que tenías.

### 5.3 Editar un cliente

En la lista, pulsa el icono de **editar**. Verás el mismo formulario con los datos actuales,
más unas pestañas adicionales:

| Pestaña | Contenido |
|---|---|
| **Facturación** | Facturas del cliente, saldo, saldo a favor y sus **servicios adicionales** (ver 5.3.1) |
| **Documentos** | Cédula, contrato y otros archivos |
| **Instalaciones** | Historial de instalaciones |
| **Tickets** | Tickets de soporte del cliente |
| **Equipos** | Qué tiene el cliente en casa: equipos con serial instalados (serial, MAC, desde cuándo y en qué orden o ticket), materiales usados sumados por producto (despliega para ver cada visita) y equipos que se le retiraron. Es sólo de consulta: los equipos se instalan o retiran desde la orden de instalación o desde un ticket |

> **Cambiar a un cliente de router.** Al guardar, ISPWatch retira en segundo plano la
> configuración del cliente del router **anterior** (cola, usuario PPPoE/HotSpot, IP
> bloqueada) para que no siga navegando por ahí. El resultado aparece en la bitácora de
> **Auditoría**: si dice que no se pudo retirar, hay que borrarla a mano en ese equipo. No
> aplica si el router anterior lo gestiona un AAA externo (RADIUS) o no tiene credenciales
> de acceso cargadas.

#### 5.3.1 Servicios adicionales del cliente

Al final de la pestaña **Facturación** está lo que el cliente paga **además de su plan**:
el alquiler de un router extra, un punto de TV, soporte premium… Arriba del listado ves
**cuánto se le suma cada mes** a su factura.

Los servicios salen del catálogo de **Finanzas → Servicios adicionales** ([7.5](#75-servicios-adicionales)).
Para asignar uno pulsa **Asignar servicio** y elige:

| Campo | Qué hace |
|---|---|
| **Precio para este cliente** | Déjalo **vacío** para usar el del catálogo — así, si algún día subes el precio de lista, a este cliente también le sube. Ponle un valor para **congelárselo** (aparece la etiqueta *Precio propio*) |
| **Cantidad** | Para cobrar el mismo servicio más de una vez, por ejemplo dos routers extra |
| **Desde** | A partir de qué fecha se cobra. Si es a mitad de mes, lo que pase depende del *cobro del primer mes* configurado en el catálogo |
| **Hasta** | Opcional: baja programada |

> **Dar de baja vs. eliminar.** *Dar de baja* deja de cobrarlo desde la próxima factura y
> conserva todo el historial — es lo que quieres casi siempre. *Eliminar* sólo funciona si
> el servicio **nunca llegó a cobrarse** (un alta por error); si ya salió en una factura, el
> sistema no deja borrarlo.

Un cliente no puede tener el mismo servicio activo dos veces: si lo intentas, el sistema te
pide subir la **cantidad** en la asignación que ya existe. Así el cobro doble se ve en la
factura en vez de esconderse en dos líneas iguales.

##### Cómo aparece en la factura

El servicio adicional **no genera una factura aparte**: sale como una línea más dentro de
la mensualidad del cliente, junto al plan. Si el cliente paga $50.000 de plan y alquila un
router de $20.000, recibe **una sola factura de $70.000** con las dos líneas.

Se cobra en la factura del mes según el ciclo de su router — el mismo día en que se le
factura todo lo demás.

| Situación | Qué pasa con el adicional |
|---|---|
| El cliente está en un **mes de cortesía** por instalación | Se cobra o no según la casilla *Cobrar en meses de cortesía* del catálogo. Si se cobra, la factura deja de ser de $0 y el cliente **sí** recibe el aviso de pago, por el monto del adicional |
| El servicio se **desactiva en el catálogo** | Los clientes que ya lo tienen **lo siguen pagando**. Desactivar sólo lo quita de la lista al asignar. Para dejar de cobrárselo a alguien, dale de baja *su* asignación |
| Se **da de baja** la asignación | Deja de cobrarse desde la siguiente factura. Las facturas anteriores no cambian |
| Se **borra la factura** del mes | Al regenerarla, el adicional se vuelve a cobrar. No se pierde |
| La generación mensual corre **dos veces** | El adicional se cobra **una sola vez**. No hay riesgo de duplicar |

##### ¿Y si el cliente no paga plan?

Hay clientes que no reciben factura mensual porque no tienen un plan que cobrarles: un
**empleado con plan de cortesía**, o alguien vigente a quien todavía no se le asignó plan. Si
ese cliente tiene servicios adicionales, el sistema le emite **una factura sólo con ellos**,
con el mismo vencimiento que el resto de facturas de su router.

Tiene sentido: no paga internet, pero sí está alquilando el equipo.

> **No confundir con "no facturar".** Si el cliente está marcado como *excluido de
> facturación*, retirado, o **llegó al tope de facturas pendientes**, no se le emite nada —
> tampoco de adicionales. En esos casos alguien ya decidió que a ese cliente no se le cobra, y
> el sistema lo respeta. El tope es el más importante: existe para dejar de acumularle deuda a
> quien ya no está pagando.

##### El aviso de "sin cobrar este mes"

Justo por lo anterior, un servicio puede quedarse **activo pero sin facturarse** durante meses
sin que nadie lo note. Para evitarlo:

- En **Finanzas → Servicios adicionales → Catálogo**, un aviso ámbar arriba te dice cuántos
  servicios activos no se cobraron este mes, por cuánto dinero y a qué clientes.
- En la ficha del cliente, la asignación afectada lleva la etiqueta **Sin cobrar este mes**.

El aviso sólo aparece cuando el cliente **ya recibió su factura del mes** y el servicio no está
en ella. Durante los primeros días, antes de que el router facture, no dice nada — no habría
nada que reportar.

Si aparece, revisa el estado del cliente: casi siempre está excluido de facturación, retirado,
o llegó al tope de facturas pendientes.
**Firmar el contrato.** En la pestaña **Documentos**, abajo, está el contrato de servicio:
se arma solo con los datos del cliente, el cliente firma en pantalla y al guardar se genera
el PDF firmado. Antes de firmar verás **con qué número quedará** (por ejemplo `CTR-00042`);
ese consecutivo va impreso dentro del documento y no se repite nunca. El prefijo lo
configuras en **Configuración → Plantillas** (ver [17.4](#174-plantillas-de-documentos)).

**Que lo firme el cliente desde su celular.** En esa misma zona, arriba del recuadro de
firma, tienes tres botones para mandarle un **enlace personal** y que firme por su cuenta,
sin que nadie tenga que desplazarse:

| Botón | Qué hace |
|---|---|
| **Enviar por correo** | Le llega el enlace al correo de contacto del cliente. El sistema lo envía solo |
| **Enviar por WhatsApp** | Abre WhatsApp con el mensaje ya escrito, listo para enviar desde tu teléfono |
| **Solo copiar enlace** | Genera el enlace y lo copia; lo mandas por donde quieras |

El cliente abre el enlace, le pedimos los **últimos 4 dígitos de su cédula**, lee el
contrato completo en la pantalla, firma con el dedo, marca que acepta y listo: el PDF queda
guardado en su ficha igual que si lo hubiera firmado en la oficina.

Cosas que conviene saber:

- **El enlace vence a las 72 horas y sirve una sola vez.**
- **No se puede reenviar el mismo enlace.** Si el cliente lo perdió, genera uno nuevo — eso
  anula el anterior automáticamente. Por eso, cuando lo generes, **cópialo si lo vas a
  mandar por otro medio**: después no se puede volver a consultar.
- **Puedes ver si ya lo abrió.** Debajo de los botones queda el historial de enlaces
  enviados con su estado (Pendiente, Firmado, Vencido, Anulado) y la marca de *abierto*.
  Sirve para saber si insistir sin tener que llamar.
- **Puedes anularlo** con el botón *Anular*, si te equivocaste de número o el cliente
  cambió de teléfono.
- **A las 24 horas el sistema le manda un recordatorio** por correo, una sola vez, si el
  enlace se envió por correo y sigue sin usarse.
- **El contrato firmado a distancia lleva una constancia** al pie con la fecha, la hora y la
  dirección IP desde la que se firmó. El firmado en la oficina no la lleva: ahí estabas tú.
- Si el cliente **no tiene cédula registrada**, no se le piden los 4 dígitos (si no,
  quedaría sin forma de entrar). Vale la pena registrarla antes de mandar el enlace.

**Un solo contrato firmado por cliente.** Si el cliente ya tiene contrato, la zona de firma
se reemplaza por un aviso: para generar uno nuevo hay que **eliminar primero el anterior**
en *Documentos del cliente*. Es a propósito — así no se acumulan dos contratos casi iguales
sin saber cuál es el que vale. Lo mismo aplica a la hoja de instalación de cada orden.

Los documentos se ven pulsando sobre ellos: se abren en una pestaña nueva. Si alguno no
abre, avísale al soporte técnico — puede ser un archivo de antes de la migración al
almacenamiento actual.

### 5.4 Estados del cliente: suspender, retirar, cancelar

Desde la ficha del cliente, con los botones **Suspender** y **Activar**.
Esto actúa **de verdad sobre el router**: al suspender, el cliente deja de navegar.

> Necesitas el permiso *Activar y Desactivar Clientes*.

**Los estados no son lo mismo, y la diferencia se paga en la facturación.** Esto es lo que
más se confunde:

| Estado | Navega | ¿Se le sigue facturando? |
|---|---|---|
| **Activo** | Sí | Sí |
| **Gratis** | Sí | No — es un plan de cortesía |
| **Suspendido** | No | **Sí.** Es un corte temporal: puede volver pagando, así que esos meses se cobran |
| **Retirado** | No | **No.** Es una baja definitiva |
| **Cancelado** | No | **No.** Es una baja definitiva |

> ⚠️ **Suspender no es dar de baja.** Al suspendido se le siguen emitiendo facturas mes a mes,
> a propósito: si se reconecta, esos meses existen. Lo único que frena la acumulación es el
> tope de *"Dejar de facturar al moroso"* del router (ver [7.1](#71-cómo-funciona-esto-es-lo-más-importante-del-sistema)).
>
> **Al cliente que se fue de verdad hay que ponerlo en Retirado o Cancelado**, no dejarlo
> suspendido. Si lo dejas suspendido, seguirá generando deuda que nadie va a pagar y ensuciará
> tus reportes de cartera.

El corte automático por mora deja al cliente en **Suspendido**, igual que si lo suspendieras a
mano. La diferencia es que del corte por mora el sistema **lo reconecta solo cuando paga**;
del manual, no (ver [8.2](#82-qué-pasa-automáticamente-al-guardar)).

**Si sale un aviso amarillo** (*«El router no aplicó el corte»* o *«El router no reconectó al
cliente»*), el cambio quedó en ISPWatch pero **no en el router**: el suspendido sigue navegando, o el
activado sigue sin servicio. ISPWatch lo reintenta solo, cada vez más espaciado y hasta 4 veces, y el aviso trae el **motivo** que
dio el router. Los dos más comunes:

| El aviso dice | Qué revisar |
|---|---|
| *Nadie respondió en esa dirección* | El firewall del router: debe haber una regla que acepte al central desde la red del túnel (comentario `ISPWatch-CORE-MGMT`). Si el router tuvo alguna vez otro tipo de túnel, esa regla puede haber quedado con la red vieja. Volver a pegar el script (*Editar router → Ver script*) la deja bien |
| *connection failed* en el puerto SSH | Que el SSH del router acepte al central: si en *IP → Services* el SSH tiene **Available From** limitado a tus redes, falta la del túnel. Volver a pegar el script la agrega sola (desde 1.11.0) |
| *el router RECHAZÓ el usuario y la contraseña* | Que el usuario y la contraseña del router en ISPWatch sigan siendo los del equipo |

Mientras no se arregle, el intento queda en **Acciones Masivas → Failover de Cortes / Sincronización RB**, con el mismo
motivo y un botón para reintentar.

**Cliente de un router RADIUS (AAA).** Ahí ISPWatch no escribe en el equipo: al suspender o
activar, el estado cambia en ISPWatch y **tu servidor RADIUS es el que corta o reconecta**,
leyéndolo por la API. El mensaje de confirmación lo dice. *No facturar a este cliente* no impide
suspender ni activar a mano: sólo lo saca del ciclo **automático** (factura, recordatorio y corte
por mora).

### 5.5 Eliminar un cliente

En la lista, icono de **eliminar**. El sistema pedirá confirmación escribiendo `ELIMINAR`.

**Se borra todo, sin dejar rastro** (desde el 2026-08-06):

- Su perfil, facturas, pagos, servicios, tickets e instalaciones.
- Sus **archivos**: contrato firmado, actas y fotos de instalación, documentos subidos. Se
  borran del almacenamiento, no sólo de la pantalla.
- Su **configuración en el router**: usuario PPPoE (cortándole la sesión activa en el momento),
  cola de velocidad, usuario de HotSpot, reserva DHCP, listas de acceso y amarre de IP/MAC.

> ⚠️ **Si el router no responde, el cliente se borra igual pero te avisa.** Verás un mensaje
> naranja diciendo que no se pudo limpiar el equipo. En ese caso **la configuración sigue en el
> router y el cliente sigue navegando**: hay que quitarla a mano. No se hace de otra forma
> porque, si un router caído bloqueara el borrado, tendrías clientes imposibles de eliminar.

> **Piénsalo dos veces.** Si el cliente sólo se retiró, es mejor desactivarlo que borrarlo:
> así conservas su historial de pagos y el sistema deja de facturarle igual. **El borrado es
> definitivo y no se puede deshacer** — incluidas las facturas pagadas, que son historia
> contable.

### 5.6 Ver el mapa y las estadísticas

- **Usuarios → Mapa de usuarios**: cada cliente aparece como un punto. Se ven también las
  antenas con su radio de cobertura.
- **Usuarios → Estadísticas**: totales, distribución por plan y por estado.

#### Buscar un cliente en el mapa

Sobre el mapa hay una casilla **Buscar cliente**. Escribe lo que tengas a mano —nombre,
apellido, **cédula**, dirección, ciudad, IP, precinto o correo— y aparecerá una lista con
las coincidencias, cada una con su estado del servicio.

Al elegir una, **el mapa se acerca hasta ese cliente**, abre su ficha y el pin rebota un
instante para que lo distingas de los que tiene alrededor.

Algunos detalles útiles:

- **No hace falta escribir tildes**: «gomez» encuentra a «Gómez».
- Puedes escribir varias palabras en cualquier orden: «gomez juan» y «juan gomez» dan lo mismo.
- **El buscador no esconde a los demás clientes.** Sólo te lleva hasta el que elegiste; el
  resto del mapa sigue igual, que es lo que te deja ver en qué zona y junto a qué antena está.
- Si el cliente que buscas no aparece, mira los filtros de **nodo** y **estado del servicio**:
  el buscador sólo ofrece clientes que el mapa esté dibujando. Cuando la causa es un filtro, la
  propia lista te avisa («N coincidencias están ocultas por los filtros») y te deja quitarlos
  con un clic.
- Un cliente **sin coordenadas guardadas** no puede aparecer en el mapa ni en el buscador.
  Edítalo y márcale la ubicación (ver § 5.1).
- Con el teclado: **↓** y **↑** recorren la lista, **Enter** la confirma y **Esc** la cierra.

---

## 6. Prospectos e instalaciones

Un **prospecto** es alguien interesado que todavía no es cliente.

> 🔎 **Buscar una orden** (desde noviembre de 2026). En **Soporte → Instalaciones**, el cuadro
> **Buscar** filtra la lista mientras escribes: por nombre, cédula, teléfono, correo, dirección,
> técnico, equipo o número de orden (`#12`). No importan las tildes ni las mayúsculas («nunez»
> encuentra «Núñez») ni los espacios del teléfono («313 888 9900»); con varias palabras tienen
> que aparecer todas. Se combina con los filtros de estado y fechas, y abajo dice cuántas
> coinciden («1 de 9 órdenes»). La búsqueda queda en la dirección de la página: si abres el
> detalle de una orden y vuelves con **Atrás** del navegador, sigue puesta.

### 6.1 Registrar un prospecto y agendar la instalación

1. Ve a **Soporte → Instalaciones**.
2. Pulsa **Agendar instalación**.
3. Llena los datos de la persona (nombre, cédula, teléfono, dirección, estrato).
4. Elige **fecha** y **técnico**. En la lista salen los técnicos y **también los administradores**
   (y cualquier rol al que le marques *Tickets · registrar intervenciones técnicas* en **Roles**);
   debajo de cada nombre se ve su rol. Antes sólo salía el rol Técnico.
5. En **Equipo / Materiales previstos** pulsa **Buscar producto del inventario…**: se abre un
   buscador donde escribes parte del nombre («amarr», «cable», «LDF») o el sitio donde está
   («chaguani»), y puedes filtrar por *Materiales* o *Equipos con serial*. Al elegir uno ves
   cuánto hay y dónde (por ejemplo «Disponible: 1.400 unidad en la empresa · Chaguaní: 1.400
   unidad»), escribes la **Cantidad a llevar** y pulsas **Agregar al plan**. Esas cifras son lo
   que hay **en toda la empresa, para planificar** —no lo que tú o el técnico pueden
   registrar—. Lo que no esté en el inventario va en **Notas de equipo (texto libre)**.
   > **Equipos por serial (LDF, routers, ONU…):** aquí sólo se elige el **modelo y la cantidad**.
   > La unidad concreta —con su serial y su MAC— se elige el día de la instalación, al registrar
   > la entrega en la hoja de la orden. Consumibles como amarres o RJ45 van por unidades y el
   > cable por su unidad de medida (metros).
6. Si la visita **no se le cobra al cliente** —mantenimiento, garantía, cambio de un equipo
   quemado— marca la casilla **Sin cobro al cliente** y, si quieres, escribe el motivo.
7. Guarda.

El prospecto queda en estado **agendado**.

> 📦 **Planificar no descuenta nada** (desde el 30/09/2026)
>
> Lo previsto es una lista para preparar la visita: **no** saca nada de la bodega ni lo aparta
> para esta orden. Puedes planificar más de lo que hay —el sistema te avisa, pero te deja—, porque
> lo que cuenta es el saldo del día de la visita. El inventario se descuenta sólo cuando el
> técnico registra lo que **de verdad usó** en la hoja de la orden (§ 6.2).
>
> - Si tienes permiso de inventario, verás también el precio y **dónde** está cada producto
>   (qué bodega o qué técnico lo tiene). Sin ese permiso ves sólo la cantidad total.
> - Si después se cambia el nombre del producto en el inventario, la orden sigue mostrando el
>   nombre con que se planificó.
> - Una orden ya **firmada** no deja cambiar su plan.
> - Las órdenes antiguas conservan lo que tenían escrito a mano.

> 🔒 **Cuándo una orden ya no se puede eliminar ni cancelar**
>
> - **Eliminar** queda apagado si la orden ya descargó equipos o materiales del inventario, si
>   tiene la hoja firmada o si tiene factura. Pasa el ratón sobre el botón para ver el motivo.
> - **Cancelar** no se puede si la orden ya registra consumo de inventario o está firmada. Lo
>   usado es real: el cable se gastó y el equipo quedó en casa del cliente. Por ahora la orden se
>   queda en su estado actual; la forma de conciliar ese consumo llegará más adelante.
>
> Una orden sin nada usado (aunque tenga plan) se sigue pudiendo cancelar o eliminar como antes.

> 🎁 **Qué hace exactamente «Sin cobro al cliente»** (desde el 21/09/2026)
>
> Es la respuesta a una situación de todos los días: se le quema el router al cliente, el
> técnico va y se lo cambia, y eso **no se le cobra**.
>
> - El equipo **sí** se descuenta de la bodega y **sí** es un gasto de la empresa. Eso no cambia.
> - La orden **no genera factura**, por más que alguien guarde la cartera después.
> - La orden **no admite valores**: ni costo de instalación, ni adicionales, ni descuento, ni
>   abono recibido. Si trae alguno, el sistema no lo borra por su cuenta — te avisa para que
>   decidas tú qué hacer con ese dinero.
> - El técnico ve el aviso **aunque no tenga permiso para ver precios**: es justo él quien
>   está en la casa del cliente decidiendo si le pide plata.
> - En el detalle de la orden ves el **costo interno** de la visita (lo que le costó a la
>   empresa en equipos y materiales), que no se le factura a nadie.
>
> La casilla también está en la pestaña **Instalaciones** de la ficha del cliente, que es por
> donde se agenda un mantenimiento a alguien que ya es cliente.
>
> **Para quitarla después** hace falta el permiso *Editar Descuento y Cartera de Instalación*,
> y **no se puede** marcar una orden que ya emitió factura: primero se anula la factura en
> Facturación.

### 6.2 El día de la instalación

El técnico abre la instalación desde **Soporte → Instalaciones** y allí:

1. **Llena los datos técnicos** en *Conexión / Red*: sectorial, core, plan, la **IP del
   cliente**, el **nivel de señal** medido y las **observaciones técnicas** de la visita. Al
   terminar pulsa **Guardar datos técnicos**. Los equipos y materiales van aparte, en el paso
   2, y se guardan solos al agregarlos.
   > **La IP del cliente no es la IP local del PPPoE.** La primera es la que queda
   > asignada al abonado y es la que viaja al alta cuando conviertes el prospecto en
   > cliente; la *IP local* es la punta del router dentro del secret PPPoE. Cada campo
   > tiene su propio desplegable de **IPs libres** del core, con el título del analizador
   > indicando a cuál de las dos pertenece.
   >
   > En cores con PPPoE la IP del cliente antes ni se pedía ni se guardaba, así que el
   > técnico llenaba la IP local creyendo que era la del abonado y esa parte se perdía.
2. **Carga los equipos y materiales** que usó, en *Equipos y materiales usados*. Puedes cargar
   **todos los que hagan falta**: la LDF, el router, los amarres y el cable.
   - **Equipos con serial (una unidad concreta).** Pulsa **Buscar por serial, MAC o modelo** y
     escribe cualquiera de los tres (sin importar mayúsculas ni los «:»). Cada resultado muestra
     *modelo · serial · MAC* y de quién es; si falta un dato lo dice («MAC sin informar»). Elegir
     no descuenta nada: la unidad se registra al pulsar **Agregar**, y en la línea queda su serial
     y su MAC.
   - **Materiales por cantidad** (amarres y RJ45 por unidades, cable por metros): pulsa **Buscar
     material**, escribe el nombre, elígelo (cada resultado dice de quién sale y cuánto hay),
     escribe la **Cantidad usada** y pulsa **Agregar**. Junto a la cantidad ves
     la **unidad** del producto y cuánto hay disponible en esa fuente. Si escribes más de lo
     disponible, o decimales en un producto que se cuenta entero (un conector), el botón se
     desactiva y te dice por qué. Si la señal se cae y pulsas **Agregar** otra vez, el sistema
     reconoce que es el mismo registro y **no descuenta dos veces**.
   - **Todo lo instalado va anclado al inventario.** La hoja ya **no** tiene casillas para
     escribir a mano marca, modelo o MAC del módem, serial de la ONU, cable ni «otros insumos»:
     esos datos son los del equipo y los materiales que registras aquí, que sí descuentan del
     inventario. El **cable** se ve sumado debajo de la lista (por ejemplo «Cable: 120 m ·
     FIBRA ÓPTICA 120 m»), y la hoja firmada imprime cada equipo con su **serial y su MAC**.
     Si algo que usaste no está en el inventario, hay que ingresarlo allí primero (*Inventarios →
     Ingresar al inventario*, ver 15.1).
   - En órdenes **anteriores** que tenían esos datos escritos a mano, se siguen viendo en un
     recuadro **Registro manual anterior**, sólo de lectura: no se borran, pero tampoco cuentan
     como consumo de inventario.
   > Sólo aparece lo que **tú** puedes registrar: lo tuyo, lo del técnico de esa orden y —si
   > administras inventario— las bodegas. El apartado de equipos con serial **siempre se ve**; si
   > no tienes ninguna unidad a mano, te lo explica y te dice el siguiente paso: pedir que te la
   > entreguen en *Inventarios → Entregas y traspasos*, o que la registre quien la tenga.
   >
   > **Arriba verás lo previsto en la orden** frente a lo usado («Cable: previsto 30 m, usado
   > 20 m») y, debajo de cada producto, cuánto tienes **tú** a tu alcance para registrarlo —que no
   > es lo mismo que lo que hay en la empresa—. En los equipos por serial, **Elegir serial** te
   > lleva al selector ya filtrado por ese modelo; no registra nada, la unidad la eliges tú. En los
   > materiales, **Preparar** deja listo el material y la cantidad que falta; revisa y pulsa
   > **Agregar** para descontarlo. Si no hay saldo a tu alcance, lo dice.
   >
   > **La sección de materiales siempre aparece.** Si no hay nada que puedas usar, un recuadro te
   > explica por qué: que no hay productos creados *por cantidad*, que ninguno tiene saldo, o que
   > el saldo lo tiene una bodega o una persona de la que tú no puedes tomar. Es una explicación
   > general: si un material concreto no aparece, revisa en *Inventarios → Stock* que esté creado
   > **por cantidad** y en qué bodega o persona tiene su saldo.
   >
   > Cada línea **se descuenta del inventario una sola vez** y queda en el historial del equipo.
   > El botón **Quitar** sólo sirve para corregir **una captura equivocada antes de firmar**
   > («cargué el router que no era»): la existencia vuelve a quien la aportó como si nunca se
   > hubiera usado. **No lo uses para devolver material que sí se gastó** — esa corrección todavía
   > no existe en el sistema.
   >
   > Una vez **firmada** la orden, sus equipos y materiales quedan como se firmaron: no se agregan
   > ni se quitan líneas (aunque elimines el PDF para volver a firmar). A una orden **cancelada**
   > no se le cargan equipos.
   >
   > El primer equipo que cargues rellena solo marca, modelo, MAC y serial de la hoja. Ya no hay
   > campo *Modelo de antena*: ese dato sale del equipo que cargaste.
3. **Sube fotos**. Puedes seleccionarlas **todas juntas**: el sistema las comprime en el
   teléfono y las va enviando **una por una** por su cuenta, para que no se caiga la subida.
   Verás el progreso mientras trabaja.
   > Antes había que subirlas de a una a mano porque varias juntas hacían fallar la subida.
   > Eso se corrigió; ya no hace falta.
   >
   > Cada foto puede pesar hasta **10 MB** y ser **JPG, PNG o WEBP**. Si una foto no cumple,
   > el sistema la rechaza y te lo dice.
4. **Registra el cobro**: costo de instalación, cargos adicionales, descuento (con motivo),
   forma de pago y cuánto recibió.
   > Si la orden está marcada **Sin cobro al cliente**, este bloque aparece con los campos de
   > dinero apagados y no se emite factura. La casilla está arriba del bloque, por si hay que
   > quitarla porque al final sí se cobra.
   > El desplegable **Cobrar equipo de la instalación** trae los equipos **y materiales** que ya
   > cargaste, con su precio. También puedes pulsar **Cobrar** en la línea, dentro de la hoja. Sólo
   > ofrece lo que de verdad se descargó, para que la factura y el acta no digan cosas distintas,
   > y **cobrar no vuelve a descontar el inventario**. Una línea ya agregada no se vuelve a ofrecer
   > mientras no guardes; después de guardar, revisa que no la cobres dos veces. Los servicios
   > (visita, mano de obra) se siguen agregando con **+ Agregar adicional**.
   >
   > **Si la factura ya se abonó en Facturación.** El **Valor recibido** de la cartera es solo
   > el dinero que cobró el técnico o el asesor: la cartera nunca borra ni cambia un pago
   > registrado en Facturación. Si la factura de la instalación ya tiene abonos de Facturación,
   > el sistema no deja registrar como recibido más de lo que todavía falta. Te dice el máximo
   > debajo del campo y no guarda nada. Casi siempre es el mismo pago anotado dos veces. Si el
   > cliente de verdad pagó de más, registra el excedente desde Facturación.

   **Acuerdo de pago: la instalación en cuotas.** Si el cliente no paga todo hoy, marca
   **Acuerdo de pago**. Lo que queda debiendo **después del valor recibido** se divide en
   cuotas:

   - **Número de cuotas**: de 1 a 24. Se reparten en pesos enteros y la última lleva el resto
     ($100.000 en 3 cuotas = $33.333 + $33.333 + $33.334). Debajo ves cuánto se financia y de
     cuánto queda cada cuota antes de guardar.
   - **Cómo se cobran**, a elección del asesor:
     - **Dentro de la mensualidad**: cada factura mensual trae la siguiente cuota como un renglón
       más («Cuota 2 de 3 · instalación»). El cliente recibe **una sola factura al mes**.
     - **Facturas aparte**: cada cuota sale como su propia factura, con vencimiento mes a mes desde
       la fecha que indiques en **Vence la 1.ª cuota** (por defecto, dentro de un mes).

   Al guardar, la factura de la instalación queda **Financiada en N cuotas**: ya no cuenta como
   deuda vencida ni provoca corte. Las cuotas **sí**: si el cliente no paga la mensualidad que
   trae su cuota —o una factura de cuota vencida—, aplica la mora de siempre. Debajo del resumen
   aparece la lista **Cuotas del acuerdo** con cada cuota, en qué factura quedó y si está pagada.

   > **Cambiar el acuerdo después.** Puedes cambiar valores o número de cuotas y volver a guardar:
   > se reparte de nuevo **sólo lo que falta**. Las cuotas ya cobradas (las que ya salieron en una
   > mensualidad o cuya factura ya recibió un pago) no cambian, y tampoco se puede cambiar de
   > «mensualidad» a «facturas aparte» si ya hay cuotas cobradas. Si quitas el acuerdo, lo que no
   > se ha cobrado vuelve a la factura de la instalación como saldo pendiente.
   >
   > **Cliente «No facturar».** Con cuotas *dentro de la mensualidad* no se le cobran mientras
   > tenga esa marca, porque no se le generan mensualidades: el sistema te avisa al guardar. Usa
   > *facturas aparte* si las quieres cobrar ya.
   >
   > En **Caja** y en la ficha de facturación del cliente verás aparte las *cuotas de instalación
   > por cobrar*: no se suman todas a la próxima factura, van una por mes.
5. **Muestra la hoja antes de firmar**: en el bloque *Firmas y cierre de orden* está el botón
   **Ver hoja antes de firmar**. Abre el documento tal como va a quedar —todavía sin firmas—
   para que el cliente lea lo que está firmando. Incluye lo que acabas de escribir aunque no
   hayas pulsado *Guardar datos técnicos*, y **no guarda ni cierra nada**: puedes abrirlo las
   veces que necesites.
   > Esto importa sobre todo con un **prospecto**, que aún no es cliente y no tiene ficha
   > donde consultar el documento después.
   >
   > Si tu teléfono no muestra el PDF dentro de la ventana, usa **Abrir en pestaña** o
   > **Descargar**, en la misma barra.
   >
   > La hoja incluye la lista de **equipos y materiales instalados con su serial**: es lo que el
   > cliente firma que recibió, y lo que sirve para reclamar un equipo que no vuelva.
6. **Recoge las firmas**: la del cliente y la del técnico, dibujadas en pantalla.
   > El trazo se ve a medida que se firma. Si al firmar el recuadro se quedara en blanco,
   > vuelve a trazar la firma: el sistema **no deja cerrar la orden con una firma vacía**.

Al firmar, el sistema genera la **hoja de instalación en PDF** y la orden queda cerrada. El
PDF aparece en el bloque **Documentos de la orden**, en esa misma pantalla, con los botones
**Ver PDF** y **Eliminar**; además queda guardado en la pestaña **Documentos** del cliente.

> **Una orden, una hoja firmada.** Una vez firmada, el botón de firmar desaparece. Si la
> hoja quedó mal, **elimínala** en *Documentos de la orden* y vuelve a firmar — así no
> quedan dos hojas casi iguales sin saber cuál vale.
>
> La hoja **no incluye las fotos** de la instalación: esas se consultan en los documentos,
> que es donde se guardan.

> Antes ese PDF no se mostraba en la pantalla de la instalación —sólo en la ficha del
> cliente—, así que después de firmar parecía que no se había generado nada. Ya se ve donde
> se firma.
>
> Si la instalación es de un **prospecto** que todavía no has convertido en cliente, el PDF
> y las fotos se ven aquí, pero no en ninguna ficha de cliente: no existe todavía. Al
> marcar el prospecto como convertido, todo se traslada solo a la ficha del cliente nuevo.

Al completar la instalación se genera automáticamente la **factura de instalación**.

### 6.3 Convertir el prospecto en cliente

1. En la instalación **completada**, pulsa **Convertir prospecto en cliente** (o el botón
   *Convertir a cliente* del listado de instalaciones).
2. Se abre el alta de cliente **ya rellenada** con lo que hay en la orden:
   - datos personales del prospecto (nombre, cédula, teléfono, dirección, estrato);
   - la **fecha de instalación**, que decide el prorrateo de la primera factura;
   - los **datos técnicos** de la orden: core, plan, sectorial (o caja NAP), **IP del
     cliente**, credenciales PPPoE y la **MAC del equipo instalado** (la del primer equipo con
     serial registrado en la orden). Si la caja es una NAP, el alta entra sola en modo
     **fibra** y deduce la OLT.
3. Revisa, completa lo que falte y guarda.

Al guardar, el prospecto queda enlazado al cliente, su estado pasa a **convertido** y sus
instalaciones y documentos (fotos, hoja firmada) se trasladan a la ficha del cliente nuevo.

> **Si algún dato técnico sale vacío**, es que no quedó guardado en la orden: vuelve a la
> instalación, complétalo y pulsa **Guardar datos técnicos**. Antes esos campos no se
> traían y había que digitarlos de nuevo a mano; ahora se cargan solos, y lo que escribas
> tú manda sobre lo que traiga la orden.

---

## 7. Facturación

### 7.1 Cómo funciona (esto es lo más importante del sistema)

**Las facturas se generan solas.** No hay que emitirlas a mano cada mes.

Pero hay algo que sorprende a casi todo el mundo la primera vez:

> ⚠️ **La facturación se configura POR ROUTER, no por empresa ni por cliente.**

Cada router tiene asociada una configuración con:

| Campo en pantalla | Qué significa |
|---|---|
| **Se emite la factura — Día / Hora** | Día y hora del mes en que se *genera* la factura de los clientes de ese router |
| **Vence la factura — Día límite de pago** | Último día para pagar. Pasado ese día la factura queda *vencida*, pero el servicio sigue activo |
| **Recordatorio de pago — Día / Hora** | Cuándo se avisa al cliente de lo que tiene pendiente |
| **Se corta el servicio — Día / Hora** | Desde qué día del mes se empieza a suspender morosos |
| **Suspender tras X facturas vencidas** | Cuántas facturas sin pagar tolera antes de cortar. **Es la condición real del corte** |
| **Dejar de facturar al moroso** | A partir de cuántas facturas pendientes se le deja de emitir la mensualidad. Por defecto: el umbral de corte **+ 2** |
| **Modo de facturación** | *Anticipado* (se cobra el mes que empieza) o *Vencido* (se cobra el mes que terminó) |

Esto significa que **si un cliente no recibe factura, lo primero que hay que mirar es la
configuración de su router**, no la del cliente.

> Si configuras el día 31 y el mes tiene 30 días, el sistema factura el día 30. No se salta.

#### Qué periodo cubre la factura, y por qué el corte no cae el día que uno espera

Los cuatro días se configuran por separado y es fácil confundirlos. Estas son las reglas:

- **El periodo facturado es siempre el mes calendario completo** (del 1 al último día), sin
  importar qué día se emita. Emitir el 1 o el 15 no mueve el periodo; sólo cambia la fecha de
  emisión. La única excepción es el prorrateo de la primera factura de un cliente nuevo, que
  arranca el día de la instalación.
- **La primera factura sale al guardar el cliente**, no el día de facturación del router.
  Es exactamente el prorrateo que el formulario te mostró antes de guardar, y el aviso de
  "Cliente creado" te dice con qué número salió. Si el cliente quedó en **No facturar**,
  con plan de cortesía, con la opción **Sin cobro** o el router cobra **vencido**, no sale
  ninguna: eso es a propósito.
- **Anticipado** = el periodo es el mes en que se emite. **Vencido** = el mes anterior.
- **El día límite de pago no corta nada.** Sólo marca desde cuándo la factura cuenta como
  vencida. Si ese día es anterior al de emisión, el vencimiento se corre al mes siguiente.
- **El día de corte es una ventana, no una fecha exacta.** Desde ese día y hasta fin de mes el
  sistema revisa cada hora; suspende únicamente a quien haya llegado al número de
  **facturas vencidas** configurado. Con el umbral en 2, el cliente arrastra un ciclo entero
  antes de que lo corten: por eso el corte "real" suele caer un mes después del primer impago.
- **El recordatorio** se envía por día del mes, una sola vez por ciclo, sobre las facturas
  pendientes que tenga el cliente en ese momento. Es **un solo mensaje** con todas ellas y el
  total adeudado, no uno por factura.
- **Al cliente cortado se le sigue facturando.** El corte no congela la deuda: puede reconectarse
  pagando y esos meses de servicio existen. Lo que frena la acumulación es el tope
  **«Dejar de facturar al moroso»**: al llegar a ese número de facturas pendientes no se le
  genera ninguna más y la deuda queda quieta. Con corte en 2 y tope +2, el cliente acumula 4
  facturas y ahí para. Los clientes **retirados** o **cancelados** no facturan nunca.

El panel de facturación del router muestra un recuadro **«Así queda el ciclo»** que traduce la
configuración a fechas reales del mes en curso (emisión, periodo cubierto, recordatorio,
vencimiento y corte) y avisa de combinaciones sospechosas — recordatorio después del
vencimiento, o día de corte anterior al vencimiento. Es sólo informativo: no cambia nada.

### 7.1.1 El Panel de Finanzas

**Finanzas → Resumen.** Arriba a la derecha hay un **selector de mes** con flechas: todo lo que
ves debajo es de ese mes. No puedes avanzar más allá del mes actual.

| Tarjeta | Qué cuenta exactamente |
|---|---|
| **Facturado del mes** | Lo emitido en el mes elegido. **No incluye facturas anuladas** |
| **Recaudado del mes** | Todo el dinero que entró en el mes, aunque sea de facturas viejas |
| **Gastos del mes** | Gastos con fecha en el mes, sin los anulados |
| **Balance del mes** | Recaudado **−** gastos. Verde si te sobró, rojo si no |
| **Cartera total** | Lo que te deben **en total**, de todos los meses. Es la única cifra acumulada |
| **Tasa de cobro** | De lo facturado **en ese mes**, qué porcentaje ya está pagado |

Tres cosas que conviene entender para no leer mal los números:

**El balance es de caja, no de papel.** Resta los gastos de lo que *cobraste*, no de lo que
*facturaste*. Una factura emitida que nadie pagó no sirve para pagar la nómina, así que no entra.

**La cartera es la única cifra acumulada, y es a propósito.** Si sólo mostrara la mora del mes,
escondería la deuda vieja — que es justamente la que hay que perseguir.

**La tasa de cobro no compara recaudado contra facturado.** Compara lo pagado *de las facturas de
ese mes* contra lo facturado ese mes. Si cobras mora de hace tres meses, ese dinero suma en
*Recaudado* pero no sube la tasa: pertenece a otro mes.

> **Gastos y Balance sólo se ven con permiso de gastos.** Un rol de sólo facturación ve las otras
> cuatro tarjetas y estas dos no aparecen — no salen en cero, desaparecen.

### 7.2 Ver y buscar facturas

**Finanzas → Facturación.**

Los estados son:

| Estado | Significa |
|---|---|
| **Borrador** | Creada pero no emitida |
| **Emitida** | Enviada al cliente, pendiente de pago |
| **Parcial** | Tiene un abono, falta saldo |
| **Pagada** | Cancelada por completo |
| **Vencida** | Pasó la fecha de pago sin pagarse |
| **Anulada** | Sin efecto |

El buscador de arriba busca a la vez por **número de factura**, **nombre**, **apellido**,
**cédula** y **correo** del cliente. No distingue mayúsculas: `eliud` encuentra a *Eliud*.

**Una casilla debajo de cada título**, igual que en Recaudos, para revisar las emitidas sin
depender del buscador general:

| Columna | Qué acepta |
|---|---|
| Número | Parte del número de factura (`0042` encuentra la `FAC-2026-0042`) |
| Cliente | Nombre, apellido, **nombre completo**, cédula o correo |
| Tipo | Lista con tus tipos de factura (incluye los desactivados: hay facturas viejas con ese tipo) |
| Total | Dos casillas: **mínimo** y **máximo** |
| Saldo | Dos casillas: **mínimo** y **máximo**. Con `Mín. 1` ves sólo las que aún deben algo |
| Estado | Emitidas, parciales, pendientes, vencidas, pagadas, canceladas o anuladas |
| Vencimiento | **Desde** y **hasta**: te deja ver todo lo que vence esta semana |

**Limpiar** (al final de la fila de casillas, o arriba junto al selector de mes) quita todos
los filtros de golpe. El **mes** no se borra con ese botón: tiene su propio selector.

Los títulos **Número, Tipo, Total, Saldo, Estado y Vencimiento** ordenan la tabla: púlsalos
una vez para ordenar y otra para invertir el sentido. La flecha indica por cuál estás
ordenando.

> Al escribir en el buscador, en **Número** o en **Cliente**, el selector de mes se apaga y
> la búsqueda recorre **todos los meses**. Si no, el mes actual escondería las facturas del
> cliente en cualquier otro periodo y la tabla parecería vacía.

En el pie de la tabla eliges cuántas facturas ver por página (20, 50, 100 o 200).

Arriba de la tabla verás dos totales: **Total facturado** y **Saldo pendiente** (lo que falta
por cobrar). Ambos suman **todas** las facturas que cumplen el filtro, no sólo las de la página
que estás viendo, así que puedes filtrar por mes o por estado y leer la cifra directamente sin
sumar a mano. Las facturas **anuladas** no se cuentan en esos totales.

En **Finanzas → Pagos / Recaudos** hay un total equivalente: **Total recaudado** con los filtros
que tengas puestos.

**Exportar a Excel.** El botón **Exportar CSV** (en Facturación, Recaudos y Gastos) descarga
**todo lo que cumple el filtro que tengas puesto**, no sólo la página que estás viendo. Es decir:
filtra primero por mes, estado, cliente o lo que necesites, y luego exporta. El archivo se abre
directamente en Excel con las tildes y los importes bien puestos.

### 7.3 Ver el detalle y descargar el PDF

Pulsa sobre una factura. Verás los ítems, los pagos aplicados y el saldo.
El botón **Descargar PDF** genera la factura con el diseño y los datos de tu empresa.

### 7.4 Crear una factura manual

**Finanzas → Facturación → Nueva factura.** Necesitas indicar cliente, **tipo de
factura**, **concepto**, fecha de emisión, fecha de vencimiento, periodo y total. El número
lo asigna el sistema.

El **concepto** es lo que el cliente verá como línea de detalle en la factura y en el PDF
("Mensualidad agosto con descuento pactado"). Si lo dejas vacío se usa el nombre del tipo de
factura y el mes.

Si el cliente tiene **saldo a favor**, se aplica solo a esta factura, igual que en la
facturación automática: la factura puede quedar como *Pago parcial* o directamente *Pagada*.

### 7.5 Servicios adicionales

**Finanzas → Servicios adicionales.** La pantalla tiene **dos pestañas**, porque hay dos
cosas distintas que se cobran fuera del plan:

| Pestaña | Para qué | Cómo se cobra |
|---|---|---|
| **Catálogo** | Algo que se cobra **todos los meses**: alquiler de un router extra, soporte técnico mensual, un punto de TV adicional | Se suma a la **factura mensual** del cliente. No genera factura aparte |
| **Cargo puntual** | Algo que se cobra **una sola vez**: un traslado, un cambio de equipo, una reconexión | Genera **su propia factura**, con su tipo y su fecha de vencimiento |

#### El catálogo

Es la lista de servicios que puedes asignar a tus clientes. Se crea **una vez** y se le
asigna a todos los que lo tengan, en vez de escribir la misma descripción cliente por
cliente.

Para crear uno pulsa **Nuevo servicio** y llena:

1. **Nombre** y **descripción** (ej. *Alquiler de router extra*).
2. **Precio mensual** — es el precio de lista. Al asignarlo a un cliente concreto puedes
   dejarle otro precio sin afectar a los demás.
3. **Cobro del primer mes** — qué pasa si el servicio se activa a mitad de mes:

   | Opción | Qué hace |
   |---|---|
   | *Mes completo* | Si se activa el 20, se cobra el mes entero. Lo habitual cuando ya entregaste el equipo |
   | *Proporcional a los días* | Si se activa el 20 de un mes de 30, se cobran los 10 días restantes |
   | *No cobrar el primer mes* | Empieza a facturarse en el ciclo siguiente |

4. **Cobrar en meses de cortesía** — si el cliente está en un mes de cortesía por
   instalación, ¿este servicio se cobra igual? Viene activado: lo normal es que la
   promoción cubra el internet, no el alquiler del equipo.

Cada tarjeta muestra a **cuántos clientes** se le está cobrando.

> **Desactivar en vez de eliminar.** Un servicio que ya está asignado a algún cliente no se
> puede borrar — el sistema te pedirá desactivarlo. Es a propósito: las facturas que ya lo
> cobraron tienen que poder seguir explicando qué se cobró. Desactivarlo lo saca de la
> lista al asignar y conserva todo el historial.

#### El cargo puntual

Para cobrar algo que no viene de un ticket. Eliges cliente, **tipo de factura**, ítems y
fecha de vencimiento.

> **¿Dónde veo los cargos que ya generé?** El botón **Ver cargos generados** abre
> Facturación mostrando sólo las facturas de ese tipo, de todos los meses. Un cargo
> puntual es una factura como cualquier otra, así que desde ahí puedes filtrarla, ver sus
> totales y exportarla igual que el resto.

### 7.5.1 Tipos de factura (equipos, TV, reconexión…)

**Finanzas → Tipos de factura.** Aquí decides con qué nombres facturas. No estás limitado
a los cuatro de fábrica: crea "Factura de Equipos", "Factura de TV", "Reconexión", lo que
uses.

Para crear uno:

1. Pulsa **Nuevo tipo**.
2. Escribe el **nombre** (ej. *Factura de Equipos*).
3. Elige un **color** para la etiqueta — es como se verá en el listado de facturas.
4. Guarda. El tipo aparece de inmediato en **Nueva factura** y en **Servicios adicionales**.

| | |
|---|---|
| **Tipos del sistema** | *Plan Mensual*, *Instalación*, *Servicio Adicional* y *Cargo de Ticket*. No se editan ni se borran: la facturación automática depende de ellos |
| **Desactivar un tipo** | Deja de ofrecerse al facturar, pero las facturas que ya lo usan conservan su etiqueta. Es lo que hay que hacer cuando ya no se usa un tipo |
| **Eliminar un tipo** | Sólo si **nunca** se ha emitido una factura con él. Si ya tiene facturas, el sistema no deja borrarlo y te pide desactivarlo |

> El nombre se puede cambiar cuando quieras (las facturas viejas se ven con el nombre
> nuevo). Lo que **no** cambia es el identificador interno que se creó al principio.

### 7.6 Corregir una factura: descuentos, cambios de precio y anulaciones

Es la duda más frecuente del módulo, y la respuesta corta es: **no borres la factura para
crear otra.** Casi nunca es lo que hace falta y es la única acción que no se puede deshacer.

| Lo que quieres | Cómo se hace |
|---|---|
| **Hacer un descuento** | Abre la factura → recuadro *Ajuste manual / Adicional* → concepto (ej. `Descuento acordado`) y monto **en negativo** (`-10000`). El total y el saldo se recalculan solos y el descuento queda **como una línea visible** en el PDF |
| **Cobrar algo extra** | Igual, pero con monto positivo |
| **Cambiarle el precio** | El mismo ajuste: la diferencia, positiva o negativa. Así queda escrito **por qué** cambió |
| **Dejarla sin efecto** | *Editar* → estado **Cancelada**. Sale de los totales y de la mora, conserva su número, y el mes sigue "ocupado" para que la automática no la duplique |
| **Corregir fechas o notas** | *Editar factura* |
| **Deshacer un pago mal registrado** | *Marcar como no pagada*: revierte los pagos y restaura el saldo |

**Qué pasa realmente si eliminas una factura:**

- El mes de esa factura **queda bloqueado**: la facturación automática **no la volverá a
  generar nunca**. Los meses siguientes siguen normales.
- Si tenía pagos, ese dinero **vuelve como saldo a favor** del cliente. El recaudo no se
  borra, pero deja de estar aplicado a nada hasta que alguien lo use.
- El **número se pierde**: el consecutivo salta y no se reutiliza.
- Se borran también los ítems del detalle. **No hay papelera.**

> ⚠️ Antes de confirmar, el aviso te dice **cuánto dinero** tiene esa factura ya aplicado.
> **Si ahí aparece una cifra, párate**: casi siempre significa que estás borrando una factura
> ya pagada — probablemente la de un mes anterior en vez de la del mes en curso.

### 7.7 Recordatorios de pago

Se envían solos en el día y la hora configurados en el router, por correo, por WhatsApp o
por ambos. También puedes enviarlos manualmente:

- **Individual**: desde el detalle de la factura, botón **Enviar recordatorio**.
- **Masivo**: desde la lista, botón **Recordatorios masivos**.

El sistema **no duplica** recordatorios: si ya se envió uno en ese ciclo, no lo repite.

**Un cliente = un mensaje.** Si debe varias facturas recibe **un solo** correo/WhatsApp con el
listado de todas y el total adeudado, no uno por factura. Los recordatorios automáticos van
sólo a clientes **activos**: al que ya está cortado el aviso le llega tarde (el corte fue el
aviso), aunque sus facturas se sigan emitiendo hasta el tope.

### 7.7.1 El aviso de "nueva factura"

Cuando se genera la mensualidad, el cliente recibe el aviso configurado en el router
(correo / WhatsApp / ambos / ninguno). Dos detalles:

- Si el cliente **ya debía facturas anteriores**, el correo lo dice: muestra cuántas tiene
  pendientes, el saldo anterior y la **deuda total**. Antes sólo veía el valor del mes y pagaba
  de menos.
- Si la factura **nace saldada** porque el saldo a favor del cliente la cubrió entera, **no se
  envía ningún aviso**: avisar de una factura ya pagada confunde al cliente.

### 7.8 Clientes que no se facturan

Hay dos formas de dejar a un cliente fuera de la facturación:

| Forma | Efecto |
|---|---|
| **Plan de cortesía** | Se le asigna un plan marcado como cortesía. Su servicio queda en "gratis" y no se factura |
| **No facturar a este cliente** | Casilla en la ficha del cliente. Lo saca de todo: factura, recordatorio, notificación y corte |

Si en cambio lo que quieres es que **la factura se siga generando y cobrando normalmente** pero
el cliente deje de recibir los avisos por correo/WhatsApp, usa la casilla **"No enviar
notificaciones de factura"** (misma ficha del cliente, pestaña **Datos del Cliente**). No afecta
mora ni corte automático.

---

## 8. Pagos y recaudos

### 8.1 Registrar un pago

1. **Finanzas → Pagos / Recaudos → Registrar pago.**
2. Elige el **cliente**.
3. Escribe el **monto**.
4. Elige la **fecha** del pago.
5. Elige la **forma de pago** (Efectivo, Tarjeta, Corresponsal, Transacción, o las que
   hayas creado).
6. Opcional: **referencia** (número de consignación) y **notas**. Anótala siempre que la
   tengas: es lo que permite avisarte si el mismo pago se registra dos veces (ver
   *Aviso «Posible pago repetido»* en 8.2).
7. Pulsa **Confirmar Recaudo**.

### 8.2 Qué pasa automáticamente al guardar

Esto ocurre solo, sin que hagas nada más:

1. El pago se aplica a las facturas pendientes, **empezando por la más antigua**.
2. Si sobra dinero, queda como **saldo a favor** del cliente y se usará en la próxima factura.
3. Si **falta** dinero (abono parcial), la factura **queda pagada igual** y lo que faltó
   pasa a la próxima factura. Ver 8.2.1.
4. **Si el cliente queda al día y estaba cortado, el sistema le devuelve el internet
   automáticamente.**

> Se levanta **cualquier corte vigente**, no sólo los de facturación: también los que
> hiciste a mano. Lo único que no revive con un pago son las **bajas definitivas**
> (*retirado* y *cancelado*) — ésas se reactivan a mano desde la ficha del cliente.

#### Aviso de cliente suspendido

Al elegir un cliente que está cortado, **antes** de cobrarle, aparece un aviso ámbar:

> ⚠ **Este cliente está SUSPENDIDO** — Al registrar el pago se reactivará automáticamente
> si queda sin saldo vencido.

Y al guardar el recaudo te dice cómo terminó:

| Mensaje | Qué significa | Qué hacer |
|---|---|---|
| 🟢 *Pago registrado y cliente reactivado* | Quedó al día y el router **confirmó** la reconexión | Nada |
| 🟡 *Pago registrado · Reconexión en curso* | El dinero entró y el router está tardando. El sistema sigue intentándolo | Nada: no cobres otra vez. Pulsa **Consultar estado** (ver abajo) |
| 🔴 *Pago registrado — el servicio NO quedó reactivado* | El dinero entró, pero el servicio **sigue cortado** | Leer el motivo y hacer lo que indica el aviso (ver abajo) |
| 🟠 *Pago registrado — sigue suspendido* | Le quedan facturas **vencidas** sin pagar | Cobrar el resto; el mensaje dice cuántas faltan |

El mismo aviso sale en la pestaña **Facturación** de la ficha del cliente.

#### «Reconexión en curso»: el router está tardando

Guardar el pago ya no espera más de unos 20 segundos por el router. Si no alcanza a contestar,
verás **«Pago registrado · Reconexión en curso»** en amarillo:

- **El pago ya quedó guardado.** No lo registres otra vez.
- **La reconexión sigue sola.** Normalmente termina en 5 a 7 minutos.
- **La pantalla pregunta sola** cada 20 segundos, y con **Consultar estado** preguntas cuando
  quieras. Cuando el router confirme, pasa a verde sin recargar.

Si el router tampoco responde en ese segundo intento, el aviso pasa a rojo y aplica lo de abajo.

#### «Reconexión pendiente» en la lista y en la ficha

Un cliente que ya pagó figura activo aunque su router no haya confirmado. Para que no parezca que
todo está bien, la **lista de clientes** y la **ficha** muestran **Reconexión pendiente** en vez
de *Activo*:

| Color | Qué significa |
|---|---|
| 🟡 Amarillo | El sistema lo sigue intentando solo |
| 🔴 Rojo | Se agotaron los intentos: alguien tiene que revisarlo. También aparece en **Acciones masivas** |

En la lista puedes filtrar por **Estado → Reconexión pendiente**.

#### ⚠️ «El servicio NO quedó reactivado»: qué es y qué hacer

Es el aviso más importante de esta pantalla. Significa exactamente esto:

> **El pago SÍ se registró.** La factura quedó paga y el dinero está contabilizado. No lo
> vuelvas a cobrar. Lo que no se pudo hacer es **volver a prender el servicio**, y el cliente
> se va a ir creyendo que ya tiene internet.

El aviso es rojo, ocupa su propio recuadro y **no se va solo**: sigue visible en la pestaña
**Facturación** de la ficha del cliente hasta que el problema se resuelva. Siempre dice el
motivo y qué hacer:

| Motivo | Qué pasó | Qué hacer |
|---|---|---|
| **Sin router asignado** | El cliente no tiene ningún router en su ficha de servicio | Asignarle el router en la ficha del cliente y reintentar |
| **Router no configurado** | El router del cliente no está dado de alta en el sistema | Crearlo en **Routers** y volver a asignarlo al cliente |
| **Router no disponible** | El equipo está inactivo, en mantenimiento o con falla general | Revisar el estado del router; reintentar cuando vuelva |
| **Configuración incompleta** | Faltan datos para operar el equipo (acceso del router o IP del cliente) | Completar los datos que falten y reintentar |
| **Error de comunicación** | No se pudo hablar con el router | Reintentar; si sigue fallando, revisar la conexión del equipo |

**Botón «Reintentar reconexión».** Aparece sólo si tu usuario tiene permiso para ejecutar
acciones masivas. Si no lo ves, no es un error: pásale el caso a quien administre los routers,
o reconecta al cliente a mano en el equipo. Mientras un reintento está corriendo el botón se
bloquea; si alguien más lo está intentando a la vez, el sistema avisa en vez de duplicar la
operación.

**El sistema también reintenta solo** las reconexiones pendientes, cada vez con más espacio
entre intentos (30 minutos, 2 horas, 6 horas). Si el router vuelve a responder o
completas el dato que faltaba, el cliente queda reconectado y la alerta desaparece sin que
hagas nada. Tras varios intentos fallidos se detiene y el caso queda marcado como *agotado*
en **Acciones masivas**: ahí sí necesita una persona.

> 💡 **Por qué el pago se guarda igual.** Cobrar y reconectar son dos cosas distintas. Que el
> router no responda no es razón para perder un recaudo ni para hacer que el cliente pague dos
> veces: el dinero queda registrado y el problema del equipo se resuelve aparte.

> ⚠️ **Ojo con el cliente que figura ACTIVO y sigue sin internet.** Cuando el pago cubre la
> deuda, el sistema marca al cliente como activo aunque el router no haya confirmado — si no lo
> hiciera, el proceso automático de cortes volvería a cortarlo por moroso al día siguiente. Por
> eso la lista y la ficha dicen **Reconexión pendiente**: el equipo todavía no se enteró.

#### «No llegó la confirmación del servidor»: vuelve a pulsar, es seguro

Con un cliente cortado, guardar el pago también reconecta su router, y a veces el equipo tarda
tanto que la pantalla se queda sin respuesta. Puede que veas este aviso rojo:

> ⚠ No llegó la confirmación del servidor. Puede que el pago sí haya entrado: vuelve a pulsar
> «Confirmar Recaudo». Es seguro, no se registra dos veces.

Haz exactamente eso: **no recargues la página ni borres nada, y pulsa otra vez «Confirmar
Recaudo»**. El formulario conserva los datos a propósito. Cada formulario lleva una marca
interna, y si el primer intento sí llegó, el sistema la reconoce y te responde:

> ✅ **Este pago ya estaba registrado.** No se cobró otra vez. Se registró el *fecha y hora*:
> *monto* del *fecha del pago*, referencia *…*.

Debajo verás cómo quedó la reconexión del cliente, igual que en un registro normal, con el
botón **Reintentar reconexión** si quedó pendiente y tienes permiso.

- Si **cambias el monto, la fecha, la referencia, la forma de pago o el cliente** antes de
  volver a pulsar, el sistema lo toma como **otro pago**. Hazlo sólo si de verdad lo es (por
  ejemplo, digitaste mal el monto).
- Mientras el sistema está guardando, el botón **Confirmar Recaudo** queda bloqueado: no se
  puede enviar dos veces el mismo pago con un doble clic.

#### Aviso «Posible pago repetido»

Si intentas registrar un pago que se parece demasiado a uno que ya existe, el sistema te
detiene **antes** de guardarlo. «Se parece demasiado» es: mismo cliente, mismo valor, misma
fecha de pago y además

- la **misma referencia** (número de comprobante o consignación), en cualquier momento, o
- **ninguno de los dos tiene referencia** y el anterior se registró **hace menos de 10 minutos**.

La ventana muestra el pago anterior completo: **monto, fecha del pago, referencia, quién lo
registró y cuándo**. Tienes dos botones:

| Botón | Qué hace | Cuándo usarlo |
|---|---|---|
| **No registrar** | No guarda nada y limpia monto, referencia y notas | El pago anterior **es** este mismo dinero: alguien ya lo había registrado, o tú mismo hace un rato |
| **Registrar de todas formas** | Guarda el pago | El cliente **de verdad** pagó dos veces lo mismo (por ejemplo, dos recibos iguales). Queda constancia de quién lo registró pese al aviso |

> 💡 Con referencia, el aviso no tiene límite de tiempo: dos pagos con el mismo comprobante
> son el mismo dinero aunque los registren en turnos distintos. Sin referencia sólo avisa
> durante 10 minutos, porque dos pagos iguales sin comprobante en días distintos suelen ser
> legítimos. **Anotar siempre la referencia es lo que mejor te protege.**

### 8.2.1 Abonos parciales: el saldo pasa a la próxima factura

Cuando el cliente paga **menos** de lo que debe:

- La factura se marca como **Pagada** y su saldo queda en cero.
- Lo que faltó queda como **saldo pendiente** del cliente.
- La **próxima factura mensual** lo cobra automáticamente: sale una línea
  *"Saldo pendiente de facturas anteriores (#…)"* sumada al plan del mes.

**Ejemplo.** El cliente debe $50.000 y abona $30.000. Esa factura queda pagada y quedan
$20.000 pendientes. El mes siguiente, si el plan vale $50.000, su factura será de
**$70.000**.

> ⚠️ **Importante:** al quedar la factura pagada, el cliente **sale de mora**. Si estaba
> cortado, se le devuelve el internet, y **no se le vuelve a cortar hasta que se venza la
> factura nueva** (la que ya trae la deuda vieja sumada). Al registrar un abono parcial el
> sistema te avisa de esto y te pide confirmar.

Dónde ver el saldo arrastrado:

| Dónde | Qué se ve |
|---|---|
| Al registrar un pago | Bloque ámbar *"Saldo pendiente arrastrado"* junto al saldo del cliente |
| Ficha del cliente → Facturación | Aviso ámbar con el total arrastrado |
| Lista de facturas, columna Saldo | *"↷ $X a la próxima"* en la factura que abonó, y *"incluye $Y de saldo anterior"* en la que lo cobra |
| Detalle de la factura | De qué factura vino el saldo y a cuál se fue |

Si registraste el abono por error: **eliminar el pago** o **Marcar como no pagada**
devuelve el saldo a la factura original — siempre que la próxima factura no lo haya
cobrado todavía. Si ya lo cobró, el saldo se queda en esa factura nueva (no se cobra dos
veces).

### 8.3 Buscar en la lista de recaudos

**Finanzas → Pagos / Recaudos** muestra **todos** los recaudos, de más nuevo a más
viejo, repartidos en páginas (los botones de página están al final de la tabla).
No hace falta buscar nada para verlos.

Para acotar la lista:

- **Buscador de arriba:** busca a la vez por **cliente** y por **referencia**.
- **Cada columna tiene su propio buscador**, en la casilla que hay justo debajo del
  título. Se combinan entre sí:

| Columna | Qué acepta |
|---|---|
| Fecha | Dos casillas: **desde** y **hasta** (ambas fechas incluidas). Puedes usar solo una |
| Cliente | Nombre, apellido, nombre completo o cédula |
| Monto | Dos casillas: **mínimo** y **máximo** |
| Método | Lista con tus formas de pago, **incluidas las desactivadas** (salen con «(inactiva)»). Trae también los pagos registrados antes de que le cambiaras el nombre a esa forma de pago |
| Referencia | Parte del número de comprobante |
| Registrado por | Nombre del usuario que lo registró. Escribe `sistema` para ver los pagos automáticos (los de instalación, que no los registró una persona) |
| Facturas afectadas | Número (o parte) de una factura cubierta por el recaudo |

**Limpiar** (al final de la fila de casillas, o arriba junto al buscador) quita todos
los filtros de golpe.

También puedes **ordenar** pulsando en los títulos **Fecha**, **Monto**, **Método** y
**Referencia**; el segundo clic invierte el orden.

**Si le cambias el nombre a una forma de pago** (en *Formas de pago*), los pagos que ya
tenía pasan a mostrarse con el nombre nuevo y siguen saliendo en su filtro: no se pierde
ninguno. Pasando el mouse por encima del método ves con qué nombre se registró cada pago,
si era distinto.

**Pagos con la marca «histórico»:** son pagos cuya forma de pago no está en tu catálogo —
por ejemplo, porque le cambiaste el nombre antes de la actualización del 26/09/2026, o
porque vinieron de una integración con otro nombre. Se muestran con el nombre con que se
registraron, y ese nombre **no se pierde**. Para pasarlos a una forma de pago de tu
catálogo, edita el pago y elígela.

**Los colores de la lista:** cada forma de pago tiene su color fijo, para distinguirlas
de un vistazo. Los números de **Facturas afectadas** usan el mismo código de color que
la columna *Tipo* de Facturación (azul = Plan Mensual, verde = Instalación, morado =
Adicional, ámbar = Cargo Ticket); pasando el mouse por encima sale el tipo y cuánto se
aplicó a esa factura. Si un recaudo no cubrió ninguna factura, dice **Saldo a favor**.

En el pie de la tabla eliges cuántos recaudos ver por página (15, 25, 50, 100 o 200).

> En el celular no hay tabla, así que los mismos filtros salen con el botón
> **Filtros** que aparece al lado del buscador.

### 8.4 Corregir o eliminar un pago

Desde la lista de pagos. Al eliminarlo, las facturas que había cubierto vuelven a quedar
con saldo.

Al **editar** un pago, el campo **Método** abre siempre con la forma de pago que tiene el
pago, aunque le hayas cambiado el nombre, la hayas desactivado o sea un método histórico
(sale como «… (histórico)»). Si sólo corriges el monto, la fecha o la referencia, **la
forma de pago no cambia**. Sólo cambia si eliges otra en la lista.

> **Borrar o desactivar una forma de pago:** si la **desactivas**, ya no se ofrece para
> pagos nuevos pero los que ya tiene siguen enlazados a ella. Si la **borras**, esos pagos
> quedan como «histórico» con su nombre original. Si sólo quieres retirarla, desactívala.

### 8.4.1 Anular una factura

**Una factura emitida no se elimina: se anula.** Tiene número consecutivo y respalda lo que
se cobró; borrarla dejaría un hueco en la contabilidad que nadie nota hasta que alguien
reclama.

Anular la deja **sin efecto conservándolo todo**: el número, el importe, el cliente, las fechas,
el detalle y —si vino de un ticket— el vínculo con ese ticket. Lo que cambia es que deja de
cobrarse: sale de los totales, de los recordatorios y del cálculo de mora.

**Cómo se anula.** Botón **Anular**, en el listado de facturas o en el detalle. Pide dos cosas:

1. Un **motivo** de al menos 10 caracteres. Queda firmado con tu nombre en la bitácora.
2. Escribir **ANULAR** para confirmar.

**Si la factura tenía pagos**, ese dinero vuelve como **saldo a favor** del cliente. El recaudo
**no** se borra —el dinero entró— pero queda suelto hasta que alguien lo aplique a otra factura.
El aviso del modal te dice exactamente cuánto es antes de confirmar.

**Una factura anulada es de sólo lectura.** No se puede editar, ni añadirle ítems, ni marcarla
como no pagada. Sigue viéndose en el listado, con el motivo y quién la anuló.

**Si la factura era el cargo de un ticket**, anularla es lo que permite archivar ese ticket
después (ver 14.3).

> **¿Y el botón «Eliminar»?** Sólo aparece para un borrador que nunca llegó a emitirse — sin
> número y sin ticket. En la práctica no verás ninguno: toda factura nace con su número.
>
> El permiso se llama **Anular Factura** y es distinto de **Eliminar Factura**. Si tu rol tenía
> el de eliminar, recibió el de anular automáticamente.

### 8.5 Saldo a favor

En la ficha del cliente, pestaña **Facturación**, verás su saldo a favor. Un administrador
puede ajustarlo manualmente si hace falta.

No confundir con el **saldo pendiente arrastrado** (8.2.1): el saldo a favor es plata que
el cliente pagó de más y se le descuenta; el arrastrado es plata que le falta por pagar y
se le sumará.

#### 8.5.1 «La factura dice $60.000 pero me cobran $36.000»

Es la pregunta más común en el mostrador y casi siempre tiene la misma respuesta: el cliente
tiene saldo a favor y el sistema se lo está descontando de esa factura.

Pasa sobre todo con clientes que **pagan siempre la misma cifra redonda** aunque su plan valga
otra cosa. Alguien con plan de $60.000 que paga $70.000 todos los meses acumula $10.000 cada mes,
y el monto a cobrar le va bajando: primero $50.000, después $40.000, y así.

Para verlo, botón **Ver movimientos** en el recuadro de Saldo a Favor. El extracto muestra de
dónde salió cada peso y en qué factura se gastó, con fecha y saldo resultante.

Si el extracto muestra un aviso de **descuadre**, no es un tema del mostrador: repórtalo al
administrador. Significa que la suma de los movimientos no coincide con el saldo guardado.

Cuando el cliente lleva meses pagando de más, lo que hay que resolver no es la factura sino el
acuerdo: o el plan tiene el precio equivocado, o hay que devolverle o avisarle.

### 8.6 Formas de pago

**Finanzas → Formas de pago.** Puedes crear las tuyas, editarlas o desactivarlas.
El sistema trae por defecto: Efectivo, Tarjeta, Corresponsal y Transacción.

---

## 9. Corte y reconexión de morosos

### 9.1 Cómo funciona

El sistema revisa **cada hora** si hay que cortar a alguien. Corta a un cliente cuando se
cumplen **todas** estas condiciones:

1. Su router está configurado como **Corte Automático**.
2. Ya llegó el **día de corte** configurado.
3. Ya llegó la **hora de corte** configurada.
4. El cliente acumula al menos **N facturas vencidas** (N lo configuras en el router).

Si el router está en **Corte Manual**, el sistema **no corta**: sólo deja la lista de
pendientes para que alguien decida.

> **Los abonos parciales sacan al cliente de la cuenta de facturas vencidas.** Al abonar,
> esa factura queda pagada y el faltante viaja a la próxima (ver 8.2.1), así que deja de
> contar para el corte hasta que la factura nueva se venza sin pagar.

### 9.2 Qué le pasa al cliente cortado

Deja de navegar, pero **sí puede entrar al portal de pago** de tu empresa. Ese acceso queda
abierto a propósito, para que pueda pagar y reconectarse.

Además, mientras está cortado, **cualquier página que intente abrir lo lleva al portal**. No
ve un "sin conexión" a secas: ve tu página de pago. Es la forma de que entienda por qué se
quedó sin servicio.

> El portal es una dirección que se configura una sola vez al instalar el sistema. **Si esa
> dirección no está configurada, las reglas de bloqueo ni siquiera se pueden aplicar**: el
> sistema te lo dirá al pulsar *Aplicar reglas de bloqueo*. En ese caso es cosa de soporte
> técnico, no algo que se arregle desde las pantallas.

### 9.3 Ver qué se cortó y qué falló

**Acciones masivas** tiene dos paneles:

| Panel | Qué muestra |
|---|---|
| **Bitácora de facturación** | Facturas que no se pudieron crear, con el error y el número de intentos |
| **Bitácora de cortes** | Cortes y reconexiones que fallaron en el equipo. Si hay clientes que pagaron y agotaron los reintentos, un recuadro rojo lo dice arriba, con **Ver reconexiones** |

En ambos puedes pulsar **Reintentar** sobre una fila, o **Reintentar todo**.

Además, en la bitácora de cortes está el botón **Reconciliar**: revisa uno por uno los
clientes que el sistema dio por suspendidos y comprueba que **realmente** estén cortados en
el equipo. Si alguno no lo está, lo vuelve a cortar.

> El sistema hace esta reconciliación solo cada hora. El botón sirve para forzarla.

### 9.4 El cliente aparece cortado pero sigue navegando

Este es **el problema más común del sistema**, y casi siempre es una de tres cosas. El
sistema dice "cortado" porque hizo su parte; lo que falla está en el equipo. Revisa en este
orden — está ordenado de la causa más frecuente a la menos frecuente.

**1. El túnel VPN del router está caído.**

Si el router no tiene túnel contra el equipo central, ISPWatch no puede darle ninguna orden:
ni cortar, ni reconectar, ni cargar clientes nuevos. Y como el corte se registra en la base
de datos antes de llegar al equipo, la pantalla muestra al cliente cortado aunque en la
realidad nunca se tocó nada.

- Entra a **Gestión → Lista de Routers**, abre el equipo y pulsa **Verificar VPN**.
- Si sale caído, el equipo perdió el túnel. Hay que levantarlo desde el router (o volver a
  aplicarle el script con **Generar script VPN**) antes de intentar cualquier otra cosa.
- Señal de alarma: **muchos clientes del mismo router** sin cortar a la vez. Un cliente
  suelto suele ser otra cosa; el router entero es casi siempre la VPN.

> El sistema revisa los túneles solo cada 30 minutos y avisa por correo cuando encuentra uno
> caído. No esperes ese aviso si ya tienes la sospecha: verifica a mano.

**2. Las reglas de bloqueo no están, o quedaron muy abajo en el equipo.**

El router aplica sus reglas **en orden, de arriba hacia abajo**, y se queda con la primera
que coincide. Si las reglas de ISPWatch quedaron por debajo de una regla que deja pasar el
tráfico (muy común: las que trae el equipo de fábrica), nunca llegan a ejecutarse. Para el
router las reglas están ahí; simplemente no se leen nunca.

Esto pasa sobre todo cuando alguien tocó el firewall del equipo a mano después de que
ISPWatch instaló las reglas.

- Pulsa **Verificar reglas de bloqueo** para ver cómo están puestas.
- Pulsa **Aplicar reglas de bloqueo**: además de instalarlas si faltan, **las vuelve a subir
  al primer lugar**. Es la forma normal de arreglar el orden — no hay que borrar nada a mano.
- Puedes pulsarlo las veces que quieras. No duplica reglas ni rompe lo que ya está bien.

> Para poder aplicarlas, el router necesita tener la **interfaz WAN** configurada. Si te dice
> *"Router sin interfaz WAN configurada"*, ve a **Fijar interfaz WAN** primero.

**3. El cliente sigue con conexiones abiertas de antes.**

Un corte solo afecta a las conexiones **nuevas**. Si el cliente estaba con una descarga o un
video ya andando, esa conexión sigue viva por su cuenta. El sistema corta esas conexiones al
suspender, pero si el corte se aplicó tarde (por ejemplo, después de arreglar la VPN) puede
que alguna quede colgada unos minutos.

Espera un par de minutos y vuelve a comprobar antes de seguir buscando.

**Después de arreglar cualquiera de las tres**, entra a **Acciones masivas → Bitácora de
cortes** y pulsa **Reconciliar**. Eso revisa uno por uno a los clientes que figuran como
suspendidos y vuelve a cortar a los que no lo estén de verdad. Sin este paso, los clientes
que ya estaban mal marcados siguen navegando aunque el router ya esté bien configurado.

**Si con esto no se arregla**, revisa lo demás:

| Revisa | Dónde |
|---|---|
| Que el router esté en **Corte Automático**, no Manual | Ficha del router → tipo de corte |
| Que el equipo responda al SSH | Ficha del router → **Probar conexión SSH** |
| Que el cliente no esté marcado **"No facturar"** | Ficha del cliente |
| Que el cliente no haya **abonado** (un abono parcial lo saca de mora, ver [8.2.1](#821-abonos-parciales-el-saldo-pasa-a-la-próxima-factura)) | Ficha del cliente → Facturación |
| El error exacto del intento fallido | **Acciones masivas → Bitácora de cortes** |

> **Antes de estrenar el corte automático en un router nuevo:** verifica la VPN y aplica las
> reglas de bloqueo. Si no lo haces, el primer día de corte el sistema marcará a todos como
> cortados y ninguno lo estará.

---

## 10. Gastos

**Finanzas → Gastos.**

> **¿Quieres que la compra de equipos entre sola al balance?** Se puede activar en
> *Configuración → Sistema → Gasto automático al ingresar inventario*. Con eso, cada vez que
> ingreses equipos o material se crea el gasto solo, por el precio del catálogo × la cantidad.
>
> ⚠️ **No lo actives si ya registras las facturas de compra como gasto**: se contaría dos veces la
> misma compra y el balance mostraría menos utilidad de la real. Viene **apagado** justamente por
> eso.
>
> Detalles que conviene saber: si un modelo no tiene precio en el catálogo no se crea el gasto y
> se te avisa en el momento; el importe queda congelado (cambiar el precio del catálogo después no
> toca los gastos ya creados); y si borras el equipo, el gasto **se anula**, no se borra. Sólo ve
> y cambia esta opción quien tenga permiso de *Lista de Gastos*.

> Las **categorías de gasto** ahora se ven como tarjetas en lugar de una tabla
> (*Finanzas → Categorías de gasto*): cada tarjeta muestra el concepto con sus
> botones de editar y eliminar. Es el mismo formato que *Formas de pago*.

1. Pulsa **Nuevo gasto**.
2. Elige la **categoría** (puedes crearlas en *Categorías de gasto*).
3. Indica **fecha** y **monto**.
4. Opcional: **beneficiario** (el empleado o técnico a cuyo nombre va el gasto; déjalo vacío
   en gastos como arriendo o servicios públicos). La lista muestra **sólo personal del ISP**:
   los clientes no aparecen ahí.
5. Añade descripción y notas.

> **Los gastos no se borran.** Si te equivocaste, edítalo y cámbialo a estado **anulado**.
> Así queda el rastro de la corrección.

**Para encontrar un gasto**, el buscador de arriba busca por **descripción, observaciones y
beneficiario** — útil cuando no recuerdas la fecha exacta. Se combina con los filtros de fecha,
categoría y estado: puedes buscar "energía" *y* acotar a un mes *y* a una categoría a la vez.

La lista viene **paginada** (puedes cambiar cuántos gastos ves por página abajo a la izquierda).
Las tarjetas de **Total del período filtrado** y **Por categoría** siempre suman **todos** los
gastos que cumplen el filtro, no sólo los de la página que estás viendo. Los gastos **anulados**
siguen apareciendo en la lista, pero no se suman en esos totales.

---

## 11. Routers y red

**Gestión → Lista de Routers.**

### 11.1 Agregar un router

En *Routers → Agregar Router* se abre **Nuevo router**, un formulario por secciones:
**Datos del equipo**, **Acceso al equipo**, **Red de clientes**, **Control de clientes**,
**Facturación** y **Notas y estado**. Los botones **Cancelar** y **Crear router** quedan
siempre a la vista al pie de la pantalla.

Los datos mínimos son: nombre, IP, contraseña de administración del equipo y versión de
RouterOS. El usuario ya viene puesto como `ispwatch`: el script del central crea ese usuario
en el router **con la contraseña que escribas aquí**, así que no hace falta crearlo a mano.

**Puertos:** por defecto SSH 22, API 8728 y web 80. **Si el SSH del equipo no está en el 22,
indícalo en el campo de puerto SSH.** Desde la versión 1.11.0 el script deja el router en los
puertos que tenga la ficha; antes los devolvía siempre a 22 y 8728.

**Al crear el router, el sistema te lleva a su ficha** para el paso siguiente: conectarlo con
el central (ver más abajo). Un router RADIUS vuelve a la lista, porque puede no tener un
MikroTik detrás.

**Al editar un router, la contraseña aparece vacía.** No se borró: por seguridad, el sistema
ya no la muestra ni la envía al navegador. El campo dice *«Guardada · déjala en blanco para
conservarla»*. Escribe una solo si quieres cambiarla, y cámbiala también en el router.

#### Conectar el router con el central

En **Editar router**, lo primero que ves es la tarjeta **Conexión con el central**. Dibuja el
túnel entre el central de ISPWatch y tu router, y dice en palabras en qué estado está:

| La tarjeta dice | Qué significa | Qué hacer |
|---|---|---|
| *A este router no se le ha generado el script del central* | Es un router nuevo para ISPWatch | Pulsa **Generar script** y sigue los tres pasos |
| *Comprobando el túnel con el central…* | Se abrió la ficha de un router que ya tiene script | Espera unos segundos |
| *Conectado por L2TP · IP … · lleva …* | Todo bien: el central llega al router | Nada |
| *Sin conexión: el router no está conectado al central* | El túnel no está arriba | Si no pegaste el script, ábrelo con **Ver script**; si ya lo pegaste, revisa que el router tenga internet y pulsa **Comprobar conexión** en un minuto |

Los tres pasos del script son: **1.** Copiar el script (botón **Copiar script**). **2.** Pegarlo
en la terminal del router (Winbox → *New Terminal*) y pulsar Enter. **3.** Esperar unos segundos
y pulsar **Comprobar conexión**.

**No hay que tocar nada más en el router.** El script crea el usuario `ispwatch`, levanta el
túnel y **deja entrar al central por SSH y API aunque hayas limitado esos servicios a tus
propias redes** (*IP → Services → Available From*): agrega la red del túnel a esa lista sin
quitar las que ya tenías. Si la lista está vacía (entra cualquiera), no la toca. Puedes pegarlo
otra vez cuando quieras: no duplica nada.

> **Antes de la versión 1.11.0** la ficha no sabía si un router ya tenía el script: *Editar
> router* abría con el interruptor **Activar Script** apagado aunque el equipo llevara meses
> conectado. Ese interruptor ya no existe; la tarjeta lo dice sola y comprueba el túnel al abrir.
> Tampoco se pierde lo que estabas escribiendo al pulsar **Comprobar conexión**: antes el
> formulario se recargaba entero.

### 11.2 El método de control

Aquí eliges **cómo controla el router a los clientes**. Sólo puede haber **uno activo**:

| Método | Cuándo usarlo |
|---|---|
| **Simple Queue** | Control de velocidad por IP. El más común |
| **PCQ** | Reparto equitativo de ancho de banda |
| **HotSpot** | Clientes que entran con usuario y contraseña en un portal |
| **PPPoE** | Clientes con usuario y contraseña de conexión |
| **DHCP Leases** | Asignación fija por dirección MAC |
| **RADIUS (AAA)** | Tienes tu propio servidor de autenticación y es él quien gestiona la red |

> **RADIUS funciona al revés que los demás.** Con los otros métodos, ISPWatch entra al
> router y escribe la configuración de cada cliente. Con RADIUS es el router el que
> **pregunta a tu servidor**, así que **los clientes ya no se cargan uno por uno en el
> Mikrotik**: dar de alta a alguien es instantáneo y las cargas masivas dejan de fallar
> por demora.
>
> Para usarlo, los clientes de ese router necesitan **usuario y contraseña PPPoE**. La IP
> es opcional: en este modo ISPWatch no la usa. La configuración del servidor (secreto compartido, puertos, perfiles) se
> hace **en ese servidor**, no en ISPWatch: aquí sólo marcas que el router lo usa, para
> que el sistema deje de escribirle configuración por su cuenta.
>
> **Planes en un router RADIUS.** Al crear o editar un cliente de ese router se ofrecen los
> planes **PPPoE**. El plan **no se carga a ningún equipo**: su velocidad la aplica tu
> servidor RADIUS (si se conecta por la API pública, la lee en cada servicio). Por eso, en
> **Planes → Cargar a RB**, los routers RADIUS no aparecen como destino, y el formulario
> del cliente sólo ofrece **Guardar**.

**ISPWatch no responde las consultas RADIUS.** Quien autentica es tu servidor; ISPWatch
se queda con la parte comercial. En un router con este método:

- **Deja de hacer**: cargar clientes en el Mikrotik, crear queues, listas PCQ, usuarios
  de HotSpot, secrets PPPoE o leases DHCP, instalar reglas de bloqueo, y **cortar o
  reconectar** en el equipo.
- **Sigue haciendo**: facturar, calcular la mora, **decidir a quién cortar y cuándo**, y
  reactivar al cliente en cuanto paga.

El corte por mora funciona así: ISPWatch pasa el servicio a **suspendido** y publica el
cambio; **tu sistema lo ejecuta**. Al pagar, lo reactiva y publica la reconexión.
Ten presente que **ISPWatch no puede comprobar que el corte se aplicó**: eso ocurre en tu
servidor. En los otros métodos verifica y reintenta; aquí la verificación es tuya.

Sobre los datos del router: puedes dejar vacíos **interfaz LAN/WAN, rangos de IP, puertos,
datos de VPN, IP, usuario y contraseña del equipo y versión de firmware**. Sólo son
obligatorios el nombre y el estado. Si después pasas el router a otro método de control, el
formulario te pedirá esos datos antes de guardar, porque ahí sí se conecta al equipo. Como ISPWatch no se conecta
a ningún equipo, **un router puede ser sólo un agrupador** y no un Mikrotik real — útil
para separar clientes por criterio propio, ya que la facturación se configura por router.
Cuidado al consolidar: dentro de un mismo router, dos clientes no pueden tener la misma IP
ni el mismo usuario PPPoE.

El corte automático por mora sólo ocurre si el router tiene configuración de facturación y
tipo de corte **Corte Automático**. Al mover un cliente a otro router, toma la facturación
del router nuevo; si el router anterior lo gestionaba ISPWatch, su configuración se retira
de ese equipo en segundo plano (ver 5.3). Al eliminar un cliente de un router RADIUS,
ISPWatch no intenta conectarse al equipo.

Tu servidor AAA se entera de todo esto —cortes, reconexiones, bajas, clientes eliminados,
cambios de router, de IP y de usuario PPPoE— por el listado de cambios de la API (sección 19).

> El método es **por router, no por cliente**. Para probarlo, crea un router aparte, mueve
> un solo cliente y valida el ciclo completo antes de tocar el resto.
>
> Todo esto está también en el Centro de Ayuda de la aplicación, en *Routers y Red →
> «RADIUS (AAA): cuando otro sistema gestiona la red»*.

Y dos opciones **adicionales** que se suman al método elegido:

- **IP Bindings**: fija la relación IP–equipo.
- **Amarre**: bloquea al cliente si cambia de equipo.

### 11.3 Configurar la facturación del router

En la ficha del router eliges la **configuración de facturación** y el **tipo de corte**
(Automático o Manual). **Sin esto, los clientes de ese router no se facturan ni se cortan.**

El bloque *Facturación del Router* lleva los cuatro momentos del ciclo — emisión,
vencimiento, recordatorio y corte — con un recuadro **«Así queda el ciclo»** debajo que los
muestra ya traducidos a fechas del mes en curso. Si algo no cuadra (recordatorio después del
vencimiento, corte antes del vencimiento) aparece un aviso ámbar. El detalle de cada regla
está en [7.1](#71-cómo-funciona-esto-es-lo-más-importante-del-sistema).

### 11.4 Herramientas de diagnóstico

| Botón | Qué hace |
|---|---|
| **Probar conexión SSH** | Comprueba que el sistema llega al equipo |
| **Probar conexión al CORE** | Comprueba el equipo central |
| **Ver interfaces** | Lee las interfaces del router |
| **Fijar interfaz WAN** | Indica cuál es la salida a internet |
| **Aplicar reglas de bloqueo** | Instala en el equipo las reglas necesarias para cortar morosos |
| **Verificar reglas de bloqueo** | Comprueba que las reglas siguen puestas |
| **Generar script** / **Ver script** (en *Editar router*) | Genera el texto para configurar el túnel del equipo |
| **Comprobar conexión** (en *Editar router*) / **Verificar VPN** | Comprueba que el túnel está arriba |

> **"La VPN dice que está conectada y aun así nada funciona en ese router."** Suele ser un
> **túnel duplicado**: dos equipos (o el mismo equipo con una configuración vieja que quedó puesta)
> marcando la VPN desde la **misma conexión a internet**. Se tumban entre sí cada pocos minutos y
> el sistema pierde el control del router aunque lo veas "activo". Ahora **Verificar VPN** te lo
> avisa. La solución es dejar **un solo túnel L2TP** por cada conexión a internet. Un túnel de
> otro tipo (de otro aplicativo) desde la misma conexión no cuenta y no dispara el aviso.

> **Si "Fijar interfaz WAN" no logra leer las interfaces**, la ventana te explica cuál de los dos
> saltos falló (el sistema al equipo central, o el equipo central al router) y **siempre te deja
> escribir el nombre a mano** — `ether1`, `sfp1`, etc. También hay un botón **Reintentar lectura**:
> vale la pena usarlo si el router acaba de reconectar, porque el fallo suele ser pasajero. Un
> mensaje de *tiempo de espera agotado* significa que el router no alcanzó a contestar; **no**
> significa que la contraseña esté mal.

> **"El túnel está levantado pero el equipo no tiene esa dirección."** Es un mensaje nuevo y es el
> más importante de todos: significa que la VPN del router se conectó, pero el equipo **no se quedó
> con la dirección** que el sistema le asignó, así que quien contesta en esa dirección es otro
> aparato de la red del cliente. Mientras eso siga así **ningún** botón de ese router va a
> funcionar, y no sirve de nada revisar contraseñas ni puertos. Se corrige **en el router del
> cliente** (por Winbox, desde su propia red): comprobar que la interfaz `ISPWatch-VPN-CORE` esté
> corriendo, que aparezca la dirección del túnel en su lista de direcciones IP, y que no haya otro
> equipo usando la misma VPN. Apagar y encender esa interfaz suele bastar.
>
> **La causa más común de eso** es que el túnel del router esté usando el perfil PPP `default`. Si el equipo
> también reparte internet por PPPoE a sus abonados, ese perfil tiene una dirección fija metida y el túnel se
> queda con ella. **Se arregla volviendo a generar el script VPN desde ISPWatch y aplicándolo**: los scripts
> nuevos ya crean un perfil propio para el túnel.

> ⚠️ **Antes de usar el corte automático: verifica la VPN y aplica las reglas de bloqueo.**
> Si el túnel está caído o las reglas no están, el sistema marca al cliente como cortado pero
> el cliente sigue navegando. **Aplicar reglas de bloqueo** sirve también cuando las reglas ya
> existen pero quedaron muy abajo en el equipo: las vuelve a subir al primer lugar. Todo el
> diagnóstico está en [9.4](#94-el-cliente-aparece-cortado-pero-sigue-navegando).

### 11.5 Historial de tráfico

Si activas **Historial de tráfico** en el router, el sistema mide el tráfico de su salida a
internet **cada 5 minutos** y lo guarda. Se consulta desde la ficha del router.

- El **detalle de 5 en 5 minutos** se conserva **30 días**. Sirve para ver el pico de ayer o
  la caída de anoche.
- El **consumo diario** se guarda **para siempre**. Sirve para comparar meses o años.

> Empieza a medir **desde que lo activas**. No hay historial de antes; si acabas de prenderlo,
> la gráfica sale vacía hasta la siguiente medición.
>
> Para que mida hace falta tener fijada la **interfaz WAN** del router (11.4).

### 11.6 Falla masiva

Cuando un nodo se cae y afecta a muchos clientes:

1. Entra a **Gestión → Lista de Routers**.
2. Pulsa **Reportar falla masiva** en el router afectado.
3. Cuando se restablezca, pulsa **Marcar como resuelta**.

Al reportarla, el sistema marca el router, lo resalta en el Dashboard y **cuenta cuántos
clientes activos quedan afectados**. Ambos avisos (la falla y la recuperación) quedan
guardados con la hora y el usuario que los reportó; ese registro no se puede editar ni
borrar, sirve como historial de la caída.

> **Sobre el aviso por WhatsApp:** ISPWatch **no envía los mensajes**. Lo que hace es dejar el
> aviso registrado para que el sistema de mensajería conectado lo lea y lo difunda. Si esa
> conexión todavía no está montada en tu empresa, el botón sigue siendo útil (marca el router,
> alerta en el Dashboard y deja el historial), pero **a los clientes no les llega nada**.
> Confírmalo con tu proveedor antes de contar con el aviso automático.

### 11.7 La VPN: cómo llega ISPWatch a tus equipos

Esto explica **por qué** aparece tanto la palabra "VPN" en el manual. No hace falta entenderlo
para el día a día, pero sí para saber a quién llamar cuando algo no responde.

ISPWatch no habla directo con cada router tuyo. Habla con un **equipo central** (el CORE), y
ese equipo central llega a tus routers por un **túnel privado** que se monta una sola vez,
cuando das de alta el equipo. Todo lo que hace el sistema sobre la red —cargar un cliente,
cortarlo, reconectarlo, leer las interfaces, medir el tráfico— pasa por ese túnel.

**Si el túnel se cae, ISPWatch se queda ciego con ese router.** Sigue mostrando sus clientes,
sigue facturándoles y sigue marcando cortes en pantalla, pero **ninguna orden llega al equipo**.
Por eso el primer paso de casi todo diagnóstico de red es **Verificar VPN**.

**ISPWatch usa un solo tipo de túnel: L2TP**, en todos los equipos (v6 y v7). Se sabe que
está vivo por la sesión activa contra el central. No tienes que elegir nada: el script VPN
siempre arma ese túnel. En la ficha del router, en la tarjeta **Conexión con el central**, lo
ves como **«Túnel: L2TP»**. Si la ficha estaba marcada con otro tipo, debajo aparece un aviso en
naranja que te dice por cuál lo gestiona ISPWatch de verdad.

> **Si en el equipo ves también un túnel WireGuard,** no es de ISPWatch: pertenece a otro
> aplicativo. No lo borres pensando que sobra, y no le pidas a ISPWatch que lo use.

> **Routers con dos salidas a internet.** Un router con dos salidas podía mandar media
> conversación del túnel por una y media por la otra, y el túnel se caía en bucle. Pasó de
> verdad: un equipo estuvo **8 días caído con 212 clientes sin gestión** y nadie se dio
> cuenta, porque el sistema sólo avisaba de fallos cliente por cliente, nunca de "este router no
> está". El script VPN ya trae las reglas que lo evitan, y desde entonces hay una revisión
> automática.

**La revisión automática.** Cada 30 minutos el sistema comprueba todos los túneles y **avisa por
correo** los que encuentre caídos. Sólo mira y avisa: no toca nada ni intenta arreglarlo.

> Los routers que nunca se dieron de alta por el central no se revisan (no tienen túnel que
> mirar) y por eso tampoco salen en el aviso. Si un equipo "no aparece nunca en las alertas"
> pero tampoco responde, es probable que sea uno de esos: revísalo con **Probar conexión SSH**.

**Cuándo hay que volver a generar el script VPN:** cuando el equipo se formateó o se reemplazó,
o cuando *Verificar VPN* da caído y el equipo sí tiene internet. Ojo: el script se aplica **en el
router**, no desde ISPWatch — el botón sólo te da el texto para pegarlo.

### 11.8 Eliminar un router

**Un router con clientes encima no se puede eliminar.** Si intentas borrarlo, el sistema te
dice cuántos clientes dependen de él y no te deja seguir.

No es una molestia burocrática: esos clientes quedarían **sin router**, y un cliente sin
router se cae de todo lo que funciona por router — no se le factura, no se le corta, no entra
en los avisos de falla masiva y no se puede volver a cargar al equipo. Y no queda registro de
en qué router estaba, así que tampoco se puede deshacer.

**Qué hacer antes de eliminarlo:** entra a cada cliente y cámbiale el router (o dalo de baja
si ya no es cliente). Cuando no quede ninguno, el botón funciona.

> **Caso aparte: routers viejos con puros clientes retirados.** Si de ese router sólo cuelgan
> clientes **retirados o cancelados**, el sistema te avisa de que vas a perder el dato de a qué
> router estuvieron conectados y te deja confirmar con **Eliminar de todas formas**. Con
> clientes activos, suspendidos o gratis **no hay confirmación que valga**: primero se
> reasignan.

---

## 12. Sectoriales y fibra óptica

**Gestión → Sectoriales.**

Aquí registras los elementos físicos de tu red. Cada uno tiene un tipo:

| Tipo | Qué es |
|---|---|
| **Sectorial** | Antena que da cobertura a una zona |
| **Nodo** | Punto de concentración |
| **Switch** | Conmutador |
| **OLT** | Cabecera de fibra óptica |
| **Splitter** | Divisor óptico |
| **NAP** | Caja de distribución donde se conectan los clientes |
| **Mufa** | Empalme |

### 12.1 Topología de fibra

**Gestión → Topología FTTH** muestra el árbol completo de la red de fibra:
OLT → splitter → NAP → cliente. Cada elemento indica cuántos puertos tiene y cuántos están
ocupados; los ocupados **se calculan solos** a partir de lo que cuelga de él.

Para armar el árbol, al crear un elemento indica cuál es su **elemento padre**.

- En un **splitter** no escribes el número de puertos: lo saca de la **relación de división**
  que le pongas (`1:8` son 8 salidas).
- En el resto de elementos sí indicas el total de puertos a mano.
- Los puertos ocupados **nunca se editan**: si el número no cuadra, lo que está mal es lo que
  cuelga de ese elemento, no el contador.

> **Un cliente de fibra tiene que estar marcado como fibra.** Si le asignas OLT y puerto NAP
> pero la casilla *Es fibra* quedó apagada, al abrir *Editar* verás los campos de fibra vacíos
> y parecerá que se perdió la información. Hoy el formulario **lo detecta solo** al cargar el
> cliente, así que no debería volver a pasar; si ves un cliente así, ábrelo y guárdalo para
> dejarlo consistente.

> **La contraseña del RouterBoard no se vuelve a mostrar.** Al abrir *Editar* en un elemento
> que ya tiene contraseña guardada, el campo aparece **vacío** con el aviso *«Déjalo en blanco
> para conservar la actual»*. Si lo dejas así, la contraseña no cambia; escribe una solo si
> quieres reemplazarla. Es a propósito: la lista de elementos de red también la usan Soporte y
> Clientes, y desde el 2026-11-07 la contraseña ya no sale del servidor (igual que en Routers).

### 12.2 Fotos, notas e historial

Cada elemento tiene tres pestañas: **Fotos** (para documentar la instalación en campo),
**Notas** (observaciones de mantenimiento) e **Historial** (registro automático de cambios).

Las fotos solo las ve quien tiene sesión iniciada en tu empresa, con permiso de sectoriales
o de soporte. Un enlace copiado no sirve fuera de esa sesión. Desde el 2026-10-05 se guardan
en almacenamiento permanente. Las subidas **antes** de esa fecha pueden aparecer sin imagen:
se perdieron en un despliegue y no se pueden recuperar. Vuelve a subirlas si las necesitas.

---

## 13. Planes de internet

**Gestión → Plan de Internet.**

Al crear un plan indicas nombre, velocidad de bajada y subida, precio mensual y tipo.
Según el tipo aparecen campos específicos (pool PPPoE, usuarios compartidos de HotSpot,
tasa PCQ, ráfaga...).

Dos opciones importantes:

| Opción | Qué hace |
|---|---|
| **Plan de cortesía** | Los clientes con este plan **nunca se facturan** |
| **Primera factura** | Define para todos los clientes del plan qué se cobra el mes de instalación y cuántos meses de cortesía siguen |

> **Ejemplo real:** el plan "Hogar 100M — instalación con mes de regalo" se configura como
> *Prorrateado + 1 mes de cortesía*. Todo cliente que lo contrate hereda esa promoción sin
> que haya que configurarlo uno por uno.

> El plan llamado **"Gratis"** está bloqueado para uso exclusivo de cortesía.

---

## 14. Soporte técnico

**Soporte → Tickets.**

### 14.0 La lista: qué hay que atender

La lista de tickets es una **cola de trabajo** (desde 2026-11). Arriba hay pestañas, cada una con
cuántos tickets tiene:

| Pestaña | Qué muestra |
|---|---|
| **Abiertos** | Todo lo que no está cerrado. Es la que se abre por defecto |
| **Mis tickets** | Los abiertos asignados a ti. La que usa el técnico |
| **Sin asignar** | Los abiertos que todavía no tienen técnico |
| **En espera** | Los detenidos por algo ajeno: el cliente, material, un tercero… |
| **Para cerrar** | Los resueltos que esperan su cierre |
| **Cerrados** | Los terminados, el último cerrado arriba |

La pestaña que elijas se recuerda en tu navegador.

- **El color del estado** dice en qué va: azul claro *nuevo*, morado *en curso*, ámbar *en
  espera*, verde *para cerrar*, gris *cerrado*.
- **Antigüedad**: cuánto lleva abierto. A las 24 h se pone ámbar y a las 72 h rojo.
- **Orden**: por defecto, **lo urgente primero** y, a igual urgencia, lo que lleva más tiempo
  esperando. En el último filtro puedes cambiar a *Recientes primero*.
- **Buscar**: escribe `#123` para ir a un ticket por su número, o parte del nombre, el
  teléfono, la cédula, la dirección o la IP del cliente. No importan las mayúsculas (las tildes
  sí: «Garcia» no encuentra «García»).
- **Clic en la fila** abre el ticket. El lápiz de la derecha lleva a *Editar*.
- **Masivo · 12** junto al asunto es una falla masiva con 12 tickets asociados: tócala para verlos
  sin salir de la lista. **Masivo #8** dice que ese ticket es parte del incidente 8. El filtro
  **Tipo** deja sólo los individuales o sólo los masivos (ver 14.7).
- En el **celular**, cada ticket trae la dirección del cliente y los botones **Llamar** y
  **WhatsApp**.

### 14.1 Crear un ticket

El alta tiene tres pasos y lo demás se completa después:

1. **¿Quién es el cliente?** Deja **Individual** si es el problema de un cliente; elige **Masivo**
   si se cayó algo que afecta a muchos (ver 14.7). Busca al cliente por nombre, cédula, teléfono, dirección o IP: la lista
   muestra debajo de cada nombre su cédula, dirección, plan y si está **cortado**. Al elegirlo
   aparece su **ficha** (estado del servicio, dirección, teléfono, IP) y —lo más importante— si
   **ya tiene un ticket abierto**. Si es el mismo problema, abre ese ticket y agrega una nota en
   vez de crear otro. También avisa si hay una **falla masiva** en su red.
   > Si llegas desde **Nuevo ticket** en la ficha del cliente, ya viene elegido.
2. **¿Qué le pasa?** Toca uno de los **asuntos más usados** (botones) o elígelo de la lista; si
   ninguno sirve, **Otro…** y escríbelo. Escribe lo que cuenta el cliente en la descripción. Si
   ya sabes el **síntoma**, elígelo (opcional). La causa y la solución **no** se piden aquí: se
   registran al cerrar.
   > Elegir de la lista es lo que permite después **filtrar los tickets por asunto**: «SIN
   > INTERNET», «sin internet» y «no tiene internet» escritos a mano son tres asuntos distintos
   > para el sistema. Los escritos a mano se agrupan como **Otro** en el filtro.
3. **Prioridad y técnico.** Elige la **prioridad** con los cuatro botones (Baja, Media, Alta,
   Urgente; cambiarla de *Media* exige el permiso *Tickets · cambiar prioridad*) y, si ya lo
   sabes, el **técnico**. Con técnico, el ticket nace directamente **Asignado** (en el flujo
   formal; ver 14.6).
4. **Cobro (opcional).** Si la visita lleva un cobro, actívalo y llena los ítems. Si **no se le
   cobra al cliente**, marca **Sin cobro al cliente**: con eso el ticket no podrá generar cargos
   — ni hoy ni dentro de un mes.
5. **Crear ticket.**

> **Los desplegables largos tienen buscador** (desde 2026-11): el técnico asignado —al crear, en
> *Editar ticket* y en las intervenciones—, los cinco campos del **Diagnóstico técnico** (síntoma,
> causas, acción, resultado) y, en *Equipos de la visita*, el material y el equipo a retirar. Se
> abre el desplegable y se escribe parte del nombre o del código: «S07», «wifi», «perez». No
> importan tildes, mayúsculas ni guiones. Lo mismo vale para el **Técnico** al agendar o editar
> una instalación.
>
> **Quién sale como técnico** en *Asignado a* (al crear y editar) y en el filtro de la lista: quien
> puede **registrar intervenciones** (permiso «Tickets · registrar intervenciones técnicas»), se
> llame como se llame su rol. Si alguien falta, revisa ese permiso en *Roles*.
>
> **Un campo del diagnóstico en gris** dice debajo qué permiso falta: «Tickets · registrar
> diagnóstico» para síntoma, causa sospechada, acción y resultado; «Tickets · confirmar causa» para
> la causa confirmada. Se concede en *Roles*; el usuario tiene que volver a iniciar sesión.

### 14.1.1 Asuntos frecuentes (la lista del desplegable)

**Soporte → botón Asuntos** (arriba, junto a *Nuevo Ticket*). Lo ve quien tiene el permiso
*Tickets · administrar asuntos frecuentes*; los roles **Administrador** lo reciben
automáticamente al actualizar.

- **Agregar**: escribe el nombre y pulsa *Agregar*. No se puede repetir un nombre, aunque cambien
  las mayúsculas.
- **Renombrar**: cambia el texto en la fila. Los tickets que ya lo usaban **conservan el texto con
  que se radicaron**, pero siguen agrupados bajo ese asunto en el filtro.
- **Ordenar**: flechas ▲▼. Es el orden del desplegable.
- **Desactivar**: deja de ofrecerse al radicar, pero sus tickets se siguen pudiendo filtrar.
- **Eliminar** (✕): sólo si **ningún** ticket lo usa. El número junto a cada asunto dice cuántos
  tickets lo tienen.

**Filtrar por asunto:** en la lista de tickets, el primer filtro es **Todos los asuntos**. Elige
uno, o **Otro (escrito a mano)** para ver los que no tienen asunto de la lista (incluidos los
tickets anteriores a este cambio).

### 14.2 Trabajar el ticket

**Cómo está organizado el ticket** (desde 2026-11):

- **Arriba**, el asunto, el estado (con su color), la prioridad y cuánto lleva abierto.
- **Siguiente paso**: un recuadro con **un botón principal** —el paso normal, por ejemplo
  *Iniciar trabajo* o *Pasar a «En clasificación»*, o **Cerrar ticket** cuando ya toca—, el botón
  **Resolver y cerrar** (ver 14.3) y **Más acciones** con el resto: poner en espera, marcar
  duplicado, cierre especial, proponer cierre, reabrir. Debajo, **Para cerrar** muestra cada
  requisito con ✓ (cumplido) o ○ (falta); tocar uno que falta abre la ventana de cierre.
- **Pestañas**: *Resumen* (descripción y diagnóstico) · *Trabajo* (intervenciones, mediciones y
  equipos de la visita) · *Cobros* · *Notas y archivos* (bitácora, adjuntos y subir evidencia) ·
  *Historial*.
- **A la derecha**, la **ficha del cliente** —dirección con enlace al mapa, teléfono con
  *Llamar* y *WhatsApp*, plan, estado del servicio, IP, router y caja/NAP con su puerto, y sus
  otros tickets abiertos— y el recuadro **Atención**, donde se **cambia el técnico y la
  prioridad sin entrar a Editar**. El **saldo y las facturas vencidas** sólo los ve quien tiene
  permiso de facturación.

Dentro del ticket puedes:

- **Añadir mensajes**. Puedes marcarlos como **internos**: esos no los ve el cliente.
- **Mover el ticket por el ciclo de vida** (ver 14.3).
- **Adjuntar archivos**.
- **Generar un cargo**: si la visita se cobra, esto crea una factura ligada al ticket.
  **En cuotas (desde 2026-11):** en *Nuevo Cargo* marca **Cobrar en cuotas**, elige cuántas y
  cómo se cobran —**dentro de la mensualidad** (cada factura mensual trae la siguiente cuota) o
  **facturas aparte** (una por cuota, mes a mes desde la fecha que pongas)—, igual que en la
  cartera de la instalación. El cargo queda *En cuotas* y no cuenta para mora ni corte; cada cuota
  sí, cuando vence. Debajo del cargo se ve cada cuota y su estado, y **Cambiar cuotas** deja
  modificar el número, el modo o la primera fecha, o **Quitar cuotas** para volver a cobrarlo de
  una vez. Lo ya pagado no se toca: con una cuota pagada no se puede cambiar el modo, y si quitas
  el acuerdo, lo que faltaba vuelve al cargo.
  > Si el ticket está marcado **Sin cobro al cliente**, el botón no aparece y el bloque te
  > explica por qué. Para volver a poder cobrarlo, quita la marca en **Editar ticket**: queda
  > registrado en el historial quién la quitó y cuándo.
  >
  > **El interruptor «Cargo Asociado» del alta no bastaba.** Que venga apagado sólo significa
  > que ese día no se cobró; el ticket seguía admitiendo cargos para siempre. La marca es lo
  > otro: una prohibición.
- **Entregar y retirar equipos**, en el bloque **Equipos de la visita** (nuevo el 2026-09-24).

### 14.2.2 Equipos de la visita

Hasta ahora, para dejarle un equipo a un cliente había que abrir una **orden de instalación**.
En una visita de soporte no había forma: el técnico cambiaba el router y sólo podía escribir a
mano «router nuevo» en el cargo, así que **el equipo seguía figurando disponible en la bodega
para siempre** y el viejo se quedaba marcado como instalado en casa del cliente.

Ahora el ticket tiene su propio bloque, y funciona en los dos sentidos:

- **Entregar equipo con serial.** Eliges la unidad exacta —*modelo · serial · MAC*, agrupadas por
  quién las tiene—, con filtro por modelo y búsqueda por serial o MAC, y pulsas **Entregar**.
  Queda a nombre del cliente del ticket y sale de tu inventario. Si no tienes ninguna unidad a
  mano, el apartado sigue visible y explica qué hacer.
- **Retirar equipo del cliente.** Aparece lo que ese cliente tiene instalado hoy. Eliges a dónde
  va —a tu nombre, a una bodega, o **de baja** si volvió inservible— y el equipo deja de figurar
  en su casa.
  > **«Dar de baja» no es lo mismo que devolver.** Un router quemado devuelto a la bodega vuelve
  > a contar como disponible, y alguien lo va a prometer en la siguiente instalación. Si el
  > equipo no sirve, márcalo de baja: el botón se pone rojo y te lo advierte. Si te equivocas,
  > la papelera deshace el movimiento y el equipo vuelve a figurar en casa del cliente.
- **Agregar material** (amarres y RJ45 por unidades, cable por metros) con su cantidad, igual que
  en la instalación. En la misma visita puedes entregar una unidad con serial y gastar materiales.
  El desplegable del material y el del equipo a retirar tienen **buscador**: lo abres y escribes
  «cable», «rj45» o parte del serial en vez de bajar por la lista.

> Sólo ves lo que **tú** tienes asignado, más lo del técnico asignado al ticket. Las bodegas sólo
> si administras inventario. Si no ves nada, pide que te entreguen equipos en
> *Inventarios → Entregas y traspasos*.
>
> Cada línea **mueve el inventario de verdad** y queda en el historial del equipo y del ticket.
>
> **La sección de materiales siempre aparece** (desde el 30/09/2026). Si no hay nada que puedas
> usar, un recuadro explica por qué, igual que en la instalación. Antes, al técnico que no tenía
> permiso para editar el ticket la lista ni siquiera se le cargaba y el bloque quedaba vacío sin
> explicación.

#### Cobrar lo usado

Cada entrega o material usado tiene un botón **Cobrar**: abre el formulario de *Cargos del
Ticket* con esa línea ya cargada (descripción, cantidad y precio). También está el desplegable
**+ Cobrar equipo del ticket** dentro del formulario. **Cobrar no vuelve a descontar el
inventario**: el equipo ya salió cuando se registró la entrega. Los servicios (visita técnica,
mano de obra) se agregan como ítem manual. Una línea ya agregada no se vuelve a ofrecer en el
mismo cargo; entre cargos distintos, revisa que no se cobre dos veces.

#### Ticket cerrado

Con el ticket **cerrado** la hoja de equipos se puede leer y cobrar, pero **no** se entregan,
consumen, retiran ni deshacen equipos. Si falta registrar algo, primero **reabre el ticket**
(pide motivo y queda en el historial) y luego registra el movimiento.

#### ¿Quién puede usar este bloque?

Hace falta el permiso **«Tickets · entregar y retirar equipos en la visita»**
(`ticket_equipment`), en *Configuración → Roles*. Al actualizar, se le concedió solo a los roles
que ya tenían **«Tickets · registrar intervenciones técnicas»**, que son los que atienden en
campo. Si tu técnico no ve el bloque, es esa casilla.

**No hace falta «Editar contenido del ticket».** Es a propósito: el técnico de campo carga el
equipo de su visita sin poder cambiar el asunto, la categoría ni a quién está asignado.

#### Deshacer un movimiento

El botón de la papelera **no borra la línea**: la deshace y la deja escrita.

- Te pide un **motivo** (mínimo 10 caracteres). Es obligatorio.
- El inventario vuelve a su sitio: una entrega vuelve a quien la aportó, un retiro vuelve a
  figurar en casa del cliente.
- La línea **sigue en la hoja**, tachada, con quién la deshizo, cuándo y por qué. No suma al
  total de la visita ni se puede cobrar.

> **Por qué no desaparece.** La hoja de equipos es parte del expediente del ticket. Que un
> aparato haya entrado y salido es un hecho, y borrarlo dejaría al que audita el ticket meses
> después viendo una visita sin equipos, sin forma de saber que hubo uno. Es la misma regla de
> las intervenciones: se corrige, no se borra.
>
> Un movimiento ya deshecho no se vuelve a deshacer. Si hay que mover el equipo otra vez,
> cárgalo de nuevo y quedan las tres líneas.
>
> Un **expediente archivado** no admite ni cargar ni deshacer: restáuralo primero.

**Cargar un equipo no lo cobra.** Son dos cosas separadas a propósito: hay equipos que se
entregan por garantía y no se facturan. Cuando sí haya que cobrarlo, abre **Nuevo Cargo** y usa
el desplegable **«+ Cobrar equipo del ticket»**: trae la descripción y el precio del catálogo ya
puestos, y los puedes cambiar antes de generar la factura.

> Los equipos **retirados** no aparecen en ese desplegable. No se le cobra al cliente lo que se
> le recogió.
>
> Si el ticket está marcado **Sin cobro al cliente**, los equipos se siguen cargando y
> descontando del inventario —son gasto de la empresa—, pero el ticket no admite cargos.

### 14.2.1 El ciclo de vida del ticket

**Ya no se elige el estado de una lista.** Antes se podía pasar de un ticket recién recibido a
«Cerrado» de un clic, sin causa, sin acción y sin resultado. Ahora el ticket **avanza por
pasos**, y en el recuadro **Siguiente paso** sólo aparecen los que caben desde donde está: el normal como botón principal y el resto en **Más acciones**.

Los pasos son los del acuerdo con CNO:

> **Radicado → En clasificación → En diagnóstico remoto → Asignado → Visita programada →
> En intervención → Servicio restablecido → En observación → Cerrado**

La **visita programada** y la **observación** se pueden saltar. Y se puede volver atrás dentro
del trabajo: si el técnico llega y descubre que la falla era remota, el ticket vuelve a
diagnóstico.

Además hay **estados de espera**, para cuando el trabajo se detiene por algo ajeno: *pendiente
del cliente, de material, de tercero, de infraestructura*, *no fue posible contactar*,
*asociado a incidente masivo*, *duplicado* y *solución temporal*. Se entra en ellos desde
cualquier punto del trabajo y se vuelve cuando la espera termina.

> **«Servicio restablecido» no es «Cerrado».** Restablecido es el momento en que vuelve la
> conectividad. Cerrado significa que la causa, la acción y el resultado quedaron documentados.
> Son dos fechas distintas y el sistema guarda las dos.

> **Todo esto es el flujo FORMAL.** Si tu ISP usa el **flujo simple** (ver 14.6), los estados se
> llaman *Abierto → En proceso → En espera → Resuelto → Cerrado* y se puede cerrar desde
> cualquiera de ellos.

### 14.2.2 Registrar una intervención

Una intervención es cada vez que alguien **atiende** el ticket: una visita al domicilio o una
atención remota. Un ticket puede tener las que hagan falta.

En el detalle del ticket, bloque **Intervenciones** → **+ Registrar intervención**:

| Campo | Qué poner |
|---|---|
| **Tipo** | Presencial si hubo desplazamiento; Remota si se atendió desde la oficina |
| **Inicio** | Cuándo empezó la atención |
| **Técnico responsable** | Quien atendió. Aparece el personal activo de tu operador (no los clientes). No hace falta poder ver la sección *Personal* para elegirlo |
| **Acompañante** | Opcional, si fueron dos |
| **Hallazgo** | Qué se encontró al llegar |
| **Acción realizada** | Qué se hizo |
| **Resultado** | Cómo terminó |
| **Próximo paso** | Qué queda pendiente, si algo |

Si la atención ya terminó, marca **«Marcar como finalizada al guardar»** e indica la hora de
fin. Si sigue en curso, déjala abierta y ciérrala después con el botón **Finalizar**.

Las intervenciones se numeran solas: 1, 2, 3… dentro de cada ticket.

### 14.2.3 Corregir una intervención ya finalizada

**Una intervención finalizada no se puede editar.** No es un fallo de la pantalla: es
deliberado. La intervención es la constancia de que alguien fue y actuó, y si pudiera
modificarse sin dejar rastro dejaría de servir como evidencia.

Tampoco se puede **borrar**. No hay botón de eliminar en ninguna parte.

Para corregirla:

1. Pulsa **Reabrir** en la intervención.
2. Escribe el motivo (entre 10 y 500 caracteres). Es obligatorio.
3. La intervención vuelve a quedar editable.
4. Corrige lo que haga falta y vuelve a finalizarla.

Todo eso queda en el **Historial** del ticket: quién reabrió, cuándo y por qué. La versión
anterior no se pierde ni se sobrescribe en silencio.

> **Un ticket archivado no admite intervenciones.** Si necesitas registrar una, restaura el
> expediente primero.

### 14.2.4 Evidencia de la visita

Las fotos y archivos se suben como siempre, desde **Archivos Adjuntos** del ticket. Después
puedes decir de qué intervención salió cada uno, para que el expediente muestre la evidencia
junto a la visita que la produjo.

El archivo **no se duplica**: es el mismo adjunto, sólo que ahora se sabe a qué visita
pertenece.

> **¿No ves el bloque de Intervenciones o no puedes registrar ninguna?** Necesitas el permiso
> *«Tickets · registrar intervenciones técnicas»*. Quien ya podía adjuntar evidencia lo
> recibió automáticamente; si te falta, pídeselo a quien administre los roles.

### 14.2.5 Registrar pruebas técnicas

Las pruebas son las mediciones del servicio: señal, latencia, potencia óptica, estado del
PPPoE… Sirven para dos cosas: dejar por escrito **cómo estaba** el servicio y **cómo quedó**.

En el detalle del ticket, bloque **Pruebas técnicas** → **+ Registrar medición**:

| Campo | Qué poner |
|---|---|
| **Tipo de prueba** | Qué se midió. Campo libre, con sugerencias del documento del cliente |
| **Resultado** | El valor. Admite números (`-76`, `93`) y texto (`conectado`) |
| **Unidad** | `dBm`, `%`, `ms`… Se deja vacía si no aplica |
| **Fecha y hora** | Cuándo se tomó, que no siempre es cuándo se registra |
| **Origen** | De dónde salió: CPE, OLT, RADIUS, medición manual |
| **Fase** | **Inicial**, **Seguimiento** o **Final** |
| **Intervención** | De qué visita salió, si salió de una. Puede quedar en «Ninguna» |

La tabla de arriba del bloque compara **Inicial → Seguimiento → Final** por cada tipo de
prueba, para ver de un vistazo si el servicio mejoró.

> **Sugerencias, no lista cerrada.** El tipo de prueba es un campo libre. Las sugerencias
> salen del documento del cliente y están agrupadas por tecnología (común, radio, FTTH), pero
> puedes escribir cualquier otra.

### 14.2.6 Para cerrar hace falta una prueba final

Desde ahora, **un ticket no se cierra sin medición final** — o sin explicar por qué no fue
posible tomarla. Es una regla del documento del cliente, no una decisión de la herramienta.
Aplica al **flujo formal**; en el simple (ver 14.6) la medición es opcional. La forma más
rápida de cumplirla es registrarla dentro de **Resolver y cerrar** (ver 14.3).

En el **flujo simple** el bloque dice **Opcional** y no muestra el aviso: registra las pruebas si
las tomaste, pero no hacen falta para cerrar.

En el formal, el aviso aparece en dos sitios, siempre **antes** de intentar cerrar:

- En el bloque de Pruebas técnicas, si todavía no hay ninguna final.
- En **Para cerrar**, dentro del recuadro **Siguiente paso** del ticket (casilla «Medición final»).

Si no pudiste medir, al proponer o cerrar el ticket la pantalla te pedirá dos cosas:

1. **Una razón**, de una lista: el cliente no permitió continuar · no fue posible contactarlo ·
   equipo apagado o sin energía · pendiente de un tercero · otro.
2. **Una justificación** escrita, entre 10 y 500 caracteres. Es obligatoria siempre, no sólo
   con «otro»: la razón dice *qué* pasó, la justificación dice *qué pasó en este ticket*.

Las dos quedan en el historial con tu nombre y la fecha.

### 14.2.7 Corregir una medición

Una medición **no se borra**. Si tecleaste mal un valor, pulsa **Corregir** y arréglalo: el
historial guarda el valor anterior y el nuevo.

Sólo se puede mientras el ticket siga abierto. Una vez cerrado, el expediente no se retoca —
si de verdad hace falta, primero hay que reabrir el ticket, y eso también queda registrado.

> **¿No ves el bloque o no puedes registrar?** Necesitas el permiso *«Tickets · registrar
> intervenciones técnicas»*, el mismo que las visitas.

### 14.3 Cerrar y reabrir un ticket

**Resolver y cerrar (desde 2026-11).** Es la forma corta de terminar un ticket, en **una sola
ventana**:

1. Revisas el **asunto** y lo que se hizo (en el flujo formal: causa confirmada, acción y
   resultado; en el simple, basta con **¿Qué se hizo?**).
2. Si el ticket todavía no está en *Servicio restablecido*, la ventana te dice los pasos que va
   a dar (*Radicado → En clasificación → Asignado → En intervención → Servicio restablecido*) y
   los hace por ti, uno por uno, dejando cada uno en el historial.
3. Si falta la **medición final** (flujo formal), la registras ahí mismo —qué se midió, valor,
   unidad y fuente— o marcas **No se pudo medir** con la razón y la justificación.
4. Pulsas **Cerrar ticket**.

Si tu rol no tiene el permiso *Tickets · cerrar* (o, en el flujo formal, no puedes confirmar la
causa y está vacía), el mismo botón dice **Proponer cierre**: el ticket queda *En observación*
y lo cierra un supervisor. En ese caso la observación técnica es obligatoria.

Si algo falla a mitad de camino, la ventana sigue abierta, lo que sí se alcanzó a hacer queda
guardado y el aviso dice qué falta.

> **¿No ves «Resolver y cerrar»?** Hace falta poder mover el estado (*Tickets · cambiar
> estado*) o cerrar. El recuadro *Siguiente paso* te dice qué permiso falta.

**Proponer el cierre.** Cuando el técnico termina, pulsa **Proponer cierre**. Esto **no cierra**
el ticket: lo deja *En observación*, esperando al supervisor, con la acción, el resultado y una
observación técnica obligatoria. Sirve para separar a quien hizo el trabajo de quien acredita
que está bien hecho.

**Cerrar.** Sólo con el permiso *Cerrar ticket*. El sistema exige que el expediente tenga:

1. **Causa confirmada**
2. **Acción o solución registrada**
3. **Resultado técnico**

Si falta algo, **Para cerrar** (en el recuadro **Siguiente paso**) te lo dice **antes** de abrir el cuadro de cierre, con
la lista de lo que falta. Cerrar **no borra nada**: la causa sospechada, las notas, los adjuntos
y los estados anteriores se quedan.

**Revisar el asunto y el diagnóstico al cerrar.** Al pulsar **Proponer cierre**, **Cerrar
ticket** o **Cierre especial**, el cuadro muestra arriba la sección **Revisa antes de cerrar**,
con el **asunto** y el **diagnóstico técnico** ya cargados y editables. Corrígelos ahí mismo si
lo que se encontró en la visita no es lo que se reportó (se radicó como *Sin internet* y era
*Daño en fibra*), y completa la causa confirmada, la acción y el resultado sin tener que salir a
*Editar*. Al confirmar se guardan primero esos cambios y después se cierra; si el cierre falla
(por ejemplo, falta la medición final), lo que corregiste **ya quedó guardado**. Los campos que
tu rol no puede cambiar aparecen bloqueados. El cambio de asunto queda en el historial.

**Cierre especial.** Para cuando hay que cerrar sin uno de esos requisitos. Exige permiso aparte,
un motivo de al menos 10 caracteres, y deja en el historial **cuál requisito faltó** y quién lo
autorizó. No es un cierre normal con otro nombre: se distingue en la bitácora. Si no falta nada,
el sistema lo rechaza y te manda al cierre normal.

**Reabrir.** Si la falla reaparece. Exige permiso propio y un motivo de al menos 10 caracteres.
El ticket vuelve al estado *Reabierto* y sigue el flujo desde ahí. **La fecha del cierre anterior
no se borra**: queda como parte del histórico.

> **¿No ves el botón «Reabrir» en un ticket cerrado?** El recuadro **Siguiente paso** te dice por
> qué. Si dice que hace falta el permiso **«Tickets · reabrir»**, pídeselo a quien administre los
> roles: **Configuración → Roles**, marcar esa casilla en el rol correspondiente.
>
> Los roles **Administrador** lo reciben automáticamente al actualizar. Staff, Técnico y
> Contabilidad **no**: reabrir revierte una decisión de cierre, y esa autoridad está en el
> supervisor. Un ISP que quiera dársela a otro rol lo hace desde esa misma pantalla.

> Un ticket **archivado** no se mueve, ni se cierra, ni se reabre. Primero hay que restaurarlo
> (ver 14.4).

### 14.4 Archivar un ticket

**Un ticket no se puede eliminar.** Es el expediente oficial del caso y su historial tiene que
poder consultarse siempre. Lo que sí puede hacer un **Administrador** es **archivarlo**: el
ticket sale de los listados, de las estadísticas y de la API, pero **no se borra nada** — ni
notas, ni adjuntos, ni cargos, ni el historial. Y se puede restaurar cuando quieras.

**Cómo se archiva.** En el detalle del ticket, botón **Archivar**. Te pedirá dos cosas:

1. Un **motivo** de al menos 10 caracteres. Queda firmado con tu nombre en el historial.
2. **Escribir el número del ticket**. Es a propósito: obliga a mirar cuál estás archivando.

**Un ticket abierto o en progreso pide más.** Tiene trabajo en curso, así que sólo se archiva
si es un **duplicado** o un **error de registro**, y hay que marcar una casilla de confirmación.
Si el trabajo simplemente terminó, **ciérralo** en vez de archivarlo: así sigue contando en las
estadísticas, que es donde debe estar.

**Un ticket con un cargo sin anular no se puede archivar.** Primero hay que anular la factura.
Si el cargo se sigue cobrando, su expediente no puede desaparecer de la vista.

**Cómo se restaura.** En **Soporte → Ver archivados** tienes el listado, con el motivo y quién
archivó cada uno. El botón **Restaurar** pide también un motivo, y el ticket vuelve con el mismo
estado que tenía.

> La vista de archivados y los dos botones **sólo aparecen si tu rol es Administrador**.

### 14.5 Estadísticas

**Soporte → Estadísticas** muestra tickets por estado, por prioridad y por categoría.
Los tickets archivados **no** cuentan en estas cifras.

Los estados nuevos se agrupan con los de siempre: *Radicado* y *En clasificación* cuentan como
**abiertos**; *Asignado*, *En intervención* y las esperas, como **en progreso**.

**Filtros.** Arriba de las cifras puedes acotar por fecha de radicado (desde / hasta), **router**,
**sectorial o nodo**, estado (*Nuevo*, *En curso*, *En espera*, *Para cerrar*, *Cerrado*: los
mismos grupos de la cola, en el flujo simple y en el formal), prioridad y categoría. Pulsa **Aplicar** para recalcular y
**Limpiar** para volver a ver todo. Las fechas son días de **Bogotá**: «hasta el 30 de
septiembre» incluye un ticket radicado ese día a las 10 de la noche.

**Tiempos de atención.** La tabla muestra, en horas y desde el radicado, cuánto se tardó en
llegar a la **solución** y al **cierre**:

- **Solución** es cuando el servicio quedó restablecido. Si el ticket se cerró sin pasar por
  *Servicio restablecido* —siempre pasa en el flujo **simple**—, cuenta el cierre; debajo de la
  tabla verás cuántos se midieron así.
- **Cierre** sólo cuenta tickets que hoy están cerrados. Uno reabierto no cuenta hasta que se
  vuelva a cerrar, y entonces se mide hasta ese último cierre.
- Son horas de **calendario**: el tiempo que el ticket pasó *en espera* (del cliente, de material,
  de un tercero…) **sí cuenta**. En la exportación, la columna «Horas en espera» te dice cuánto fue.
- Si un ticket se reabre, en el flujo formal la solución sigue siendo el **primer**
  restablecimiento; en el simple, el **último** cierre. El enlace **«Cómo se mide»** de la
  pantalla lo resume.


| Columna | Qué te dice |
|---|---|
| **Promedio** | La media. Un solo ticket de varias semanas la sube mucho |
| **Mediana** | La mitad de los tickets tardó menos que esto |
| **P90** | El 90 % tardó menos que esto. Es el número para comprometer un tiempo de respuesta |
| **P95** | El 95 % tardó menos que esto |

Si ves el aviso «… con fecha de resolución o cierre anterior al radicado no se cuentan», hay
tickets con fechas inconsistentes (suele pasar con datos importados). No entran en el cálculo.

**Exportar CSV.** El botón descarga **todos** los tickets que cumplen los filtros activos, no
solo los que ves. Se abre en Excel con columnas separadas e incluye el cliente, su cédula, el
router, el sectorial, el técnico, el diagnóstico (con nombre y código), las fechas en hora de
Bogotá, las horas hasta la solución y hasta el cierre, las horas en espera y cuántas veces se
reabrió cada ticket.

**«Resueltos (este mes)»** cuenta los tickets cuya solución fue en el mes en curso (de Bogotá),
aunque ya estén cerrados. **No** cuenta los duplicados ni los asociados a un incidente masivo: los
resolvió otro ticket. Tampoco entran en los tiempos de atención.

**Incidentes, afectación y reincidencia.** Cuatro tarjetas:

- **Incidentes masivos**: cuántos hubo, con sus tickets asociados y los duplicados.
- **Servicios afectados**: la suma de esos incidentes, separando confirmados de estimados. Dice
  cuántos no tienen cifra.
- **Minutos-cliente**: servicios afectados × minutos sin servicio. Sólo suma los ya restablecidos.
- **Reincidencia**: qué porcentaje de tickets son de un cliente que ya había tenido otro en los 7,
  30 o 90 días anteriores.

El archivo exportado trae también la modalidad, el incidente padre, el ticket original y, en los
masivos, servicios afectados, contactos y minutos-cliente.

> Esta pantalla y la exportación necesitan el permiso **«Tickets · métricas y exportación»** (`ticket_export`).

### 14.6 Flujo simple o formal

**Configuración → Sistema → Flujo de los tickets de soporte.** Lo cambia quien administra la
empresa (permiso *Administrar empresa*).

| | **Simple** | **Formal** |
|---|---|---|
| Estados | Abierto → En proceso → (En espera) → Resuelto → Cerrado | Radicado → Clasificación → Asignado → (Visita) → Intervención → Restablecido → (Observación) → Cerrado |
| Desde dónde se cierra | Desde cualquier estado | Sólo desde *Servicio restablecido* (y los equivalentes); *Resolver y cerrar* recorre los pasos |
| Para cerrar hace falta | Decir **qué se hizo** | Causa confirmada, acción, resultado y **medición final** (o por qué no se pudo) |
| Pruebas técnicas | **Opcionales** (el bloque lo dice) | La **final** es obligatoria |
| Solución temporal | Se cierra normal | Exige *cierre especial* |
| Para quién | La mayoría de los ISP | Mesas de ayuda con proceso formal por contrato o auditoría |

- **Todos los ISP empiezan en Formal**, que es el comportamiento de siempre: actualizar no le
  cambia nada a nadie. Pasar a Simple es una decisión de cada empresa.
- Cambiarlo **no toca los tickets existentes ni su historial**: sólo cambia qué pasos se
  ofrecen y qué se exige para cerrar desde ese momento.
- **Los permisos son los mismos** en los dos: quién cierra, quién reabre, quién archiva.
- En el simple, un ticket que tenía un estado del formal (por ejemplo *En clasificación*) se
  muestra con el nombre corto (*Abierto*) y se puede seguir trabajando o cerrar.

### 14.7 Fallas masivas y tickets repetidos

Cuando se cae un nodo, cada cliente que llama tiene su propio ticket, pero la falla es **una**.

**Crear el incidente masivo.** En **Nuevo ticket**, elige **Masivo**, el **elemento de red** que
falló (nodo, AP, OLT, NAP…) y, si la sabes, cuántos **servicios afectados** hay: **Estimada** (los
clientes de ese nodo) o **Confirmada**. No lleva cliente ni cobro. Si ya hay un masivo abierto en
ese elemento, te avisa.

**Asociar el ticket de un cliente.** Ábrelo → **Más acciones** → **Asociar a un incidente masivo**.
Muestra los incidentes de la red de ese cliente; con **Ver todos los incidentes activos** puedes
elegir otro.

**Cuando vuelve el servicio.** Lleva el masivo a *Servicio restablecido* (o ciérralo, en el flujo
simple). Los tickets que siguen asociados pasan con él: quedan en *Servicio restablecido* —
*Resuelto* en el simple— y en la pestaña **Para cerrar**. **No se cierran solos**, porque hay que
confirmar cliente por cliente. Antes de aceptar, la ventana dice cuántos son. A esos clientes no
les llega correo automático.

> **¿Resultó ser otra falla?** Mueve ese ticket a trabajo o a espera: se suelta del incidente.

**Marcar un duplicado.** El mismo cliente reportó dos veces lo mismo: en el repetido, **Más
acciones → Marcar como duplicado** y elige el original (o escribe su número, si ya está cerrado). Si
son clientes distintos, no es un duplicado: es un masivo. Si te equivocaste, **reábrelo**.

**En el detalle, a la derecha:**

- **Relaciones**: de qué incidente es parte, sus asociados, sus duplicados y la **reincidencia**
  (cuántos tickets anteriores tuvo ese cliente, o ese elemento de red, en 7, 30 y 90 días).
- **Afectación** (sólo en un masivo): servicios afectados, **contactos recibidos** (los tickets
  asociados: un nodo con 120 clientes puede generar 15 llamadas), duración y **minutos-cliente**.
  Mientras sigue abierto son provisionales. **Corregir la cifra** queda en el historial.

| Para… | Permiso |
|---|---|
| Crear un masivo | *Tickets · crear* |
| Asociar o marcar duplicado | *Tickets · cambiar estado* |
| Corregir la cifra de afectados | *Tickets · editar contenido* |

---

## 15. Inventario

**Inventarios.** El menú tiene cinco entradas (antes eran ocho, con tres «agregar» distintos):

| Entrada del menú | Para qué |
|---|---|
| **Equipos y existencias** | **Cada equipo individual**, con su serial y su MAC |
| **Mis equipos** | Sólo para quien **no** administra inventario (el técnico): lo que tiene asignado, y nada más. Ver 15.4 |
| **Ingresar al inventario** | **Todo lo que entra a la empresa**: material por cantidad (cable, fibra, conectores) y equipos con serial (ONU, routers, antenas), varios a la vez. Si el producto no existe, se crea ahí mismo. Ver 15.1 |
| **Entregas y traspasos** | Pasar equipos y material de la bodega a un técnico y recibirlos de vuelta. Ver 15.3 |
| **Movimientos** | El historial: quién recibió cada equipo y en qué instalación se usó |
| **Catálogo** | Tres listas que se tocan poco, con una barra de pestañas arriba para pasar de una a otra: **Stock / Modelos** (marca, modelo, precio por unidad, cómo se cuenta), **Proveedores** (a quién le compras) y **Sucursales** (dónde están físicamente los equipos; el campo **Número** admite un consecutivo, `2`, o el teléfono de la sucursal, `+57 601 123 4567`) |

> **¿Tenías guardado un enlace viejo?** *Agregar equipo con serial* (`/inventory/create`) y la
> *Entrada de material* de Entregas y traspasos te llevan ahora a **Ingresar al inventario**.
>
> **Todos los desplegables largos tienen buscador**: técnico, persona o bodega, material, modelo,
> proveedor. Se abren y se escribe; no importan las tildes ni las mayúsculas («tecnico» encuentra
> «Técnico») ni los guiones («wifi» encuentra «Wi-Fi»).

### 15.0 Unidades de medida

En **Inventarios → Catálogo → Stock / Modelos** pulsa **Unidades de medida**. Ahí está la lista de unidades
con que se miden los materiales:

- Las **básicas** —unidad, metro, rollo, caja, paquete— vienen en todas las empresas y no se
  pueden cambiar.
- Puedes **agregar las tuyas** («bolsa x100», «kilo», «par») y decir si se cuentan en enteros o
  con decimales; eso es lo que se propone al crear un material con esa unidad.
- **Renombrar** una unidad la cambia en todos los productos que la usan: sirve para unificar
  «mts» y «metro».
- Una unidad que usa algún producto **no se puede eliminar**: cámbiale primero la unidad a esos
  productos.

Al crear o editar un material eliges la unidad de esta lista (ya no se escribe a mano). Un
producto antiguo con una unidad escrita a mano la conserva mientras no se la cambies.

### 15.1 Por serial o por cantidad

Cada producto del catálogo se controla de una de dos formas (en **Ingresar al inventario** lo
decide la pestaña que eliges; en **Catálogo → Stock / Modelos → Nuevo producto**, la ventana te
lo pregunta):

- **Por serial** — antenas, routers, ONU. Cada unidad se registra aparte con su serial y su MAC,
  y el sistema sabe en todo momento quién la tiene.
- **Por cantidad** — RJ45, cable, platos, cinta. No se registra uno por uno: se lleva un saldo
  ("a Juan le quedan 37 RJ45"). Ahí eliges también la unidad de medida de la lista de
  *Unidades de medida* (ver 15.0) y
  la **precisión**: *sólo enteros* para piezas que no se parten (conectores, amarres) o *hasta 2
  decimales* para lo que se mide (cable, fibra: 12,5 m). Al escribir una unidad de longitud se
  sugiere 2 decimales. La precisión se exige en entradas, entregas, órdenes y tickets.

#### Ingresar material paso a paso (ej. «Fibra drop», 100 metros, y conectores en la misma compra)

Todo esto lo hace un usuario con permiso **Ver inventario** (`view_inventory`), que es el que abre
el menú *Inventarios*.

1. **Abrir el ingreso.** *Inventarios → Ingresar al inventario* y elige **Material por cantidad**.
2. **¿A dónde entra?** En *Entra a* busca la bodega (o la persona) y elígela. Si tu empresa tiene
   una sola sucursal, ya viene elegida.
3. **Si el material todavía no existe**, pulsa **¿No está en la lista? Crear material**. Escribe
   el nombre (`Fibra drop`), la marca (`GENÉRICO` si la dejas vacía), la unidad (*metro*, que
   propone *hasta 2 decimales*; para conectores, *unidad* y *sólo enteros*) y el **precio por
   metro**. Pulsa **Crear y usar en el ingreso**: queda elegido en la línea. No pide serial ni MAC.
4. **Las cantidades.** Escribe **100** en la línea. Si en la misma compra llegaron RJ45, pulsa
   **Otra línea**, busca «rj45» y escribe cuántos. Puedes agregar una nota («factura 1234»).
5. Pulsa **Registrar ingreso**. **Entra todo o nada**: si una línea tiene un error (por ejemplo
   2,5 conectores), no entra ninguna y la línea se marca en rojo; la corriges y vuelves a pulsar.
   Abajo, en **Últimos ingresos**, ves lo que acaba de entrar.
6. **Comprobar.** En *Catálogo → Stock / Modelos* el material muestra *Existencia: 100 metro*.
   Desde esa lista, el enlace **Registrar entrada** de un material te trae al ingreso con ese
   material ya elegido.
7. **Entregar al técnico.** En *Entregas y traspasos*: *Sale de* = la bodega, *Entra a* = el
   técnico, escribe los metros en la fila del material y pulsa **Registrar entrega**.

> **Crear un producto en el catálogo no le da existencia.** Si lo creas desde *Catálogo → Stock /
> Modelos → Nuevo producto*, queda con *Existencia: 0* hasta que lo ingreses.

#### Ingresar equipos con serial (ej. diez ONU de la misma compra)

En *Ingresar al inventario* elige **Equipos con serial**:

1. **Modelo** (con buscador; si no existe, **¿No está? Crear modelo**: marca, modelo y precio).
   Aquí sólo aparecen los modelos *por serial*: un material por cantidad no se puede ingresar
   como equipo.
2. **Queda en**: la bodega o la persona que lo recibe (vacío = bodega sin sucursal), y el
   **proveedor** si quieres.
3. **Una fila por unidad**, con su serial y su MAC (la MAC se escribe sola con los dos puntos).
   Con lector de código de barras: **Enter** en el serial salta a la MAC, y **Enter** en la MAC
   abre la fila siguiente.
4. Pulsa **Registrar N equipos**. Cada unidad se registra aparte: si una falla —por ejemplo, ese
   serial ya existe en tu inventario— las demás entran, y la que falló se queda en pantalla con el
   motivo para que la corrijas. Un serial o una MAC repetidos **dentro de la misma carga** se
   marcan antes de enviar.

**«Ya tienes otro equipo registrado con este serial»** quiere decir que ese equipo **ya está en
tu inventario**. El mensaje dice cuál es y dónde está, por ejemplo:

> Ya tienes otro equipo registrado con este serial: ROUTER V2801S · en bodega (Bodega Norte) ·
> ingresado el 11/11/2026. Ya está en el inventario: no hace falta cargarlo otra vez.

- **En bodega, asignado a alguien o instalado:** no tienes que volver a cargarlo. Quita la fila con
  la papelera; puedes cerrar la pantalla sin perder nada, porque ese equipo ya estaba guardado.
- **Dado de baja:** el serial sigue ocupado a propósito, para que el equipo conserve su historial.
- **Sin modelo:** alguien borró el modelo de ese equipo en *Stock / Modelos*, pero el equipo sigue
  existiendo. Búscalo por el serial en *Equipos y existencias* y asígnale su modelo con el lápiz.

Si crees haber borrado esos equipos y el mensaje dice que siguen ahí, búscalos por el serial en
*Equipos y existencias*: el borrado es de uno en uno, y si alguno no se pudo borrar, la pantalla lo
avisó en ese momento.

Para **corregir** un equipo ya registrado (serial mal escrito, otro proveedor) usa el lápiz en
*Equipos y existencias*: la ficha tiene los mismos campos, también con buscador.
5. **Consumir.** El técnico lo ve en *Equipos y materiales usados* de su orden y de su ticket
   («Fibra drop — 30 metro en Mis equipos»), escribe los metros y pulsa **Agregar**. Cada consumo
   se descuenta una vez y queda en *Movimientos* con su orden o su ticket.

**Qué significa el precio.** Es **un solo precio de catálogo por unidad de medida** (por metro,
por conector), no un costo total. El sistema lo usa en dos sitios, y sólo en esos:

- al consumir, la línea guarda ese precio y el cobro sugiere *cantidad × precio* (12,5 m ×
  1.500 = 18.750). El cobro lo registra quien tiene permiso de cartera y se puede editar; consumir
  no factura nada;
- si en Configuración activaste **Gasto automático al ingresar inventario**, cada entrada crea un
  gasto de *cantidad × precio* (100 m × 1.500 = 150.000). Apagado, que es lo normal, no hay gasto.

Como es el mismo número para las dos cosas, decide si lo usas como costo de compra o como precio
de venta según cuál de esos dos usos te importe; el sistema no lleva hoy dos precios separados.

Si un material muestra «*N registro(s) con serial sobre este material*», alguien lo guardó por el
formulario de equipos antes de este cambio. Esos registros **no cuentan** como existencia: revisa
en *Equipos y existencias* y dalos de baja; la existencia real se registra en *Ingresar al
inventario*.

Quien administra inventario ve además la **Existencia** de cada modelo. Un material *por
cantidad* que muestra **0** está creado en el catálogo pero **no tiene entrada registrada**: por
eso no aparece en órdenes ni tickets. Regístrala en *Ingresar al inventario* (o con el enlace
**Registrar entrada** de esa fila, que te lleva allí con el material elegido).

**Ejemplo: fibra óptica para los técnicos.** Creas «Fibra óptica», por cantidad, unidad *metro*,
hasta 2 decimales. Registras la entrada de 9830 m a la *Bodega principal*. Un técnico sin permiso
de inventario **no ve la bodega** en su orden —le aparece un aviso de que el saldo está donde él
no puede tomar—: le entregas, por ejemplo, 500 m en *Entregas y traspasos* (sale de la bodega,
entra al técnico). Desde ese momento ve «FIBRA ÓPTICA — 500 metro en Mis equipos» en sus órdenes y
tickets; si usa 120 m, le quedan 380 y el movimiento queda en *Movimientos* con su orden o ticket.
Quien administra inventario sí puede registrar el consumo directamente desde la bodega.

Esto **no se puede cambiar** una vez el modelo tiene existencias, porque las dos formas de contar
no se mezclan. Si lo intentas, el sistema te lo impide y te dice cuántas existencias hay que mover
primero. No es un capricho: al cambiarlo, lo que ya estaba registrado dejaría de contarse en
ningún lado — no se borraría, simplemente nadie lo volvería a ver.

Para cambiarlo, primero deja el modelo en cero (dando de baja o traspasando lo que tenga).

### 15.2 Material sin custodio

Si borras una sucursal o un usuario que tenía material por cantidad, **ese material no se borra**.
Sería peor: desaparecerían existencias sin que nadie se entere.

Lo que pasa es que queda sin dueño, y lo verás en un aviso amarillo arriba de **Movimientos**:
*"Material sin custodio"*, con qué es, cuánto hay y dónde estaba. El botón **Traspasar** te deja
pasárselo a una sucursal o a una persona actual, y con eso vuelve a estar contado.

Vale la pena revisar ese aviso después de borrar una sucursal o dar de baja a un técnico.

### 15.3 Entregar equipos a un técnico

**Inventarios → Entregas y traspasos.** Eliges de dónde sale (una bodega o una persona), marcas
los equipos y escribes las cantidades de material, eliges a quién entra y registras. *Sale de* y
*Entra a* tienen buscador.

- La página **abre en la bodega que tiene existencias** (la que más tiene), y el desplegable
  *Sale de* dice qué tiene cada una: «CHAGUANI · Sucursal / bodega · 43 equipos · 6 materiales».
- **Los materiales por cantidad siempre están a nombre de una bodega o de una persona**, nunca en
  *Bodega (sin sucursal)*. Si eliges un origen sin materiales, un aviso dice dónde hay («Hay
  materiales en: CHAGUANI · 6 materiales») y al pulsarlo te lleva allá.
- Con muchos equipos en la bodega, el **filtro** de arriba de la lista busca por serial, MAC o
  modelo (también sin los dos puntos: «aabb» encuentra «AA:BB»), y la casilla **Todos** marca de
  una vez los que se ven.
- En cada material, **Todo** pone la cantidad completa disponible.
- Sirve en los dos sentidos: recibirle los sobrantes al técnico el viernes es la entrega del lunes
  al revés. El botón **⇄** entre *Sale de* y *Entra a* los intercambia.
- **Se registra todo o nada**: si una de las líneas no se puede mover (un equipo que ya quedó
  instalado, más metros de los disponibles), no se mueve ninguna y el aviso dice por qué.

Esta página ya no da de alta mercancía: lo que llega nuevo va por **Ingresar al inventario**.

**Nada se borra nunca.** Un movimiento equivocado se corrige con el movimiento contrario, y los
dos quedan en el historial.

#### Descontar material (se ingresó de más, se dañó o se perdió)

Si alguien ingresó **500 m** de cable y eran **50**, o un rollo se mojó, el saldo se baja aquí
mismo:

1. En *Sale de* elige la bodega o la persona que tiene el material.
2. En la fila del material, al lado de *Disponible*, pulsa **Descontar…**.
3. Elige el **motivo** (es obligatorio):
   - **Se ingresó de más** — un error al digitar la cantidad. Queda como **Ajuste**: no cuenta
     como pérdida.
   - **Dañado**, **Perdido o faltante** o **Devuelto al proveedor** — quedan como **Baja**.
4. Escribe la **cantidad a descontar** (en el ejemplo, 450). La ventana dice cuánto quedará y no
   deja descontar más de lo que hay. Una nota («se digitó 500 en vez de 50») ayuda a quien revise
   después.
5. Pulsa **Descontar**.

El saldo baja y en **Movimientos** queda la línea con tu nombre, el motivo y la nota; un ajuste se
lee *CHAGUANI → Corrección de inventario*. La entrada original no se borra.

Si se cae la conexión justo al descontar, la ventana trae el saldo real y te pide revisarlo
**antes de repetir**: el descuento pudo quedar registrado aunque no llegara la respuesta.

> **¿Tu empresa tiene activo el gasto automático al ingresar inventario?** El descuento no cambia
> ese gasto (el sistema no sabe cuál de las entradas fue la equivocada): al corregir un ingreso
> de más, la pantalla te avisa para que ajustes el gasto a mano en *Finanzas → Gastos*.
>
> **Equipos con serial** no se descuentan aquí: se dan de baja uno por uno desde *Equipos y
> existencias* (botón ámbar), y uno ingresado por error se elimina desde la misma lista.

### 15.4 Qué equipos puede usar cada quien

Al llenar la hoja de una instalación o los equipos de un ticket, el técnico **sólo ve lo que tiene
asignado**. No puede usar un equipo que carga otro técnico: primero se lo tienen que traspasar.
**Aunque abra la orden o el ticket de otro técnico, ve y usa únicamente lo suyo** (desde noviembre
de 2026; antes veía también lo del técnico asignado). Quien administre inventario ve además las
bodegas y, en una orden o ticket concretos, lo que lleva el técnico asignado — así la secretaria
puede capturar en oficina una visita ya hecha.

**Mis equipos.** El técnico ve su inventario en *Inventarios → Mis equipos*: cuántos tiene de cada
modelo, cada equipo con su serial y su MAC, y los materiales con su cantidad. No ve bodegas, ni lo
de los demás, ni precios.

> **Para que tus técnicos vean sólo lo suyo**, en **Roles** el rol Técnico debe tener **Ver sólo
> mis equipos** y **no** tener **Ver Inventario** (ese abre todo: bodegas, lo de todos, entregas y
> movimientos). Los roles Técnico ya traen *Ver sólo mis equipos*; si a alguno le marcaste *Ver
> Inventario*, desmárcalo. El cambio vale al volver a entrar.

Cada equipo o material que se carga a una instalación **se descuenta de quien lo aportó** y queda
en el historial. Si te equivocaste, el botón **Devolver** lo regresa a su dueño.

Un equipo instalado queda ligado al cliente y ya no aparece como disponible para nadie.

### 15.5 Borrar un equipo de la lista

**Un equipo que está instalado en casa de un cliente no se puede borrar.** Si lo intentas, el
sistema te lo dice y no lo borra: si desapareciera, la instalación de ese cliente se quedaría
sin equipo y nadie podría saber después qué router quedó puesto ahí.

La columna **Dónde está** de *Equipos y existencias* dice el estado de cada equipo: *En bodega*,
*Asignado* (a quién), *Instalado* (en casa de qué cliente) o *De baja*.

Si el equipo se registró en la orden de un **prospecto** (alguien que todavía no es cliente),
dice **Instalado · Prospecto: Nombre (orden #N)** y, debajo, *Aún no es cliente*. Cuando das de
alta a ese prospecto como cliente, el equipo pasa solo a su ficha y la columna cambia a
**Instalado · Cliente: Nombre**. El buscador de la lista también encuentra los equipos por el
nombre del cliente o del prospecto.

Para sacarlo del inventario tienes estos caminos, según lo que haya pasado de verdad:

- **Se dañó, se perdió o se lo devolviste al proveedor** → botón **Dar de baja** (ícono ámbar
  de la fila), con un motivo opcional. El equipo sale de circulación y la baja queda escrita en
  Movimientos, con quién y cuándo. Si al eliminar el sistema te dice que no se puede (por ejemplo,
  porque el equipo se usó en un ticket), la misma ventana ofrece **Dar de baja en su lugar**.
- **Está instalado en un cliente** → no se puede eliminar ni dar de baja desde la lista: retíralo
  desde un **ticket de ese cliente** → *Equipos de la visita* → *Retirar equipo del cliente*,
  eligiendo si vuelve a la bodega o si se da de baja. La ventana de eliminar te lo explica.
  Si es de un **prospecto**, primero hay que darlo de alta como cliente; si se cargó por error y
  la orden no está firmada, quítalo de la hoja de la orden (*Equipos y materiales usados* →
  *Quitar*).
- **Volvió a la bodega** → regístralo en **Entregas y traspasos** (sale de quien lo tenía, entra a
  la bodega). Cuando ya no esté instalado, se puede borrar.

Borrar está pensado para lo que se cargó por error —un serial mal escrito, un equipo duplicado—,
no para dar de baja lo que ya se usó.

**Si al guardar te dice que el serial o la MAC ya están registrados**, es que ya tienes otro
equipo tuyo con ese mismo dato: búscalo en la lista antes de volver a cargarlo. Los seriales de
otras empresas no te bloquean; sólo cuentan los de tu propio inventario.

Desde septiembre de 2026, **las mayúsculas no cuentan**: `SN-001` y `sn-001` son el mismo
equipo para el sistema, y también lo son si sólo se diferencian en un espacio al final —lo
típico al pegar el serial desde una hoja de cálculo—. Antes entraban como dos equipos
distintos, y esas dos filas hacían fallar después la importación masiva sin que se entendiera
por qué. El serial se guarda **tal como lo escribes**, para que coincida con la etiqueta del
equipo; lo único que cambia es cómo se compara.

### 15.6 ¿Cuántos tengo de un modelo?

Las tarjetas de arriba en **Equipos y existencias** cuentan los equipos **por estado** y
**respetan la búsqueda** y los filtros de proveedor y sucursal. Si buscas `RG-EW300`:

| Tarjeta | Qué cuenta |
|---|---|
| **Coinciden** (o *Todos*, sin búsqueda) | Todos los equipos de esa búsqueda, y debajo cuántos están **disponibles** (en bodega + con técnicos): los que puedes entregar |
| **En bodega** | En una bodega, listos para entregar |
| **Con técnicos** | En la mochila de alguien |
| **Instalados** | En casa de clientes (o de prospectos) |
| **De baja** | Dañados, perdidos o devueltos: ya no cuentan |

**Pulsar una tarjeta filtra la lista** por ese estado (pulsarla otra vez quita el filtro). Si te
parece que «hay más de los que tienes», casi siempre es que la lista incluye los **instalados** y
los **de baja**: mira la tarjeta *En bodega* o el número de *disponibles*. Es el mismo número de
*Existencia* que muestra *Catálogo → Stock / Modelos*.

La búsqueda no distingue tildes ni mayúsculas ni guiones («rgew300» encuentra «RG-EW300») y
admite varias palabras («ew300 chaguani»). El paginador cuenta **sólo lo encontrado**
(«Mostrando 1 - 10 de 25 equipos (filtrados de 244)») y al buscar vuelve a la primera página.

**Filtrar por columna (desde la versión 1.7.0).** Debajo de cada título de la tabla hay una cajita
que busca **solo en esa columna**:

| Caja | Busca en | Ejemplo |
|---|---|---|
| **ID** | El número del equipo, **exacto** | `287` trae solo el #287 |
| **Dispositivo** | Marca y modelo | `onu` |
| **Serial / MAC** | El serial y la MAC | `vsol0023ab18`, un pedazo como `00239DF8`, o la MAC con o sin `:` |
| **Proveedor** | El proveedor | `syscom` |
| **Dónde está** | El estado, la bodega, el técnico o el cliente | `bodega`, `chaguani`, `carlos` |

- **Las cajas se combinan** entre sí y con la búsqueda de arriba. Por ejemplo, `00239DF8` en
  *Serial / MAC* más `bodega` en *Dónde está* deja solo ese serial si está en bodega.
- **Son más precisas que la búsqueda general.** «carlos» arriba trae los equipos de Carlos, pero
  en *Serial / MAC* no trae nada, porque ningún serial lo contiene.
- **Valen las mismas reglas que arriba**: sin tildes, sin mayúsculas, sin guiones, y varias
  palabras tienen que aparecer todas.
- **Las tarjetas y el paginador cuentan lo filtrado.**
- **Para quitarlas**, pulsa **Limpiar columnas**, que quita solo estas, o **Limpiar filtros**, que
  quita todo.
- **En el celular**, las cajas están en el recuadro de filtros, bajo **Filtrar por columna**.
  Cuando hay alguna activa, el recuadro queda abierto y dice cuántas.

> **¿El mismo serial aparece dos veces?** Si `00239DF8` en *Serial / MAC* trae dos equipos (por
> ejemplo `VSOL00239DF8` en bodega y `VISOL00239DF8` asignado a un técnico), lo más probable es
> que sea la misma caja cargada dos veces con un error al digitar. Revisa la etiqueta física
> antes de dar de baja o borrar cualquiera de los dos.

> Antes de noviembre de 2026 las tarjetas contaban el catálogo (*En stock* eran **modelos**, no
> equipos) y el paginador contaba todo el inventario aunque hubiera una búsqueda: ofrecía páginas
> que no existían y, al entrar a una, la lista quedaba en blanco.

Para cargar muchos equipos de golpe, ve a **Acciones masivas → Importar inventario**.

---

## 16. Personal y roles

### 16.1 Crear un empleado

**Personal → Nuevo.** Llena nombre, correo, contraseña y **rol**.
El rol es lo que determina qué podrá ver y hacer.

**Nombre de usuario** es con lo que el empleado va a entrar. Escribe **solo el usuario**
(`juan_perez`). El dominio de tu empresa (`@mi-isp`) lo pone el sistema y aparece al lado del
campo. Si escribes o pegas el correo completo, la pantalla corta en la @ para que el dominio no
quede repetido. El usuario se guarda en minúsculas y, al entrar, da igual cómo se escriban las
mayúsculas. Si otro empleado activo ya tiene ese usuario, el sistema lo rechaza y hay que elegir
otro. Si lo tenía un empleado desactivado, se le quita a él y queda libre.

**Cambiar el usuario de un empleado:** **Personal → Editar**, cambia **Nombre de usuario** y
guarda. Antes de la versión 1.6.1 ese campo se podía editar, pero el cambio no se guardaba. Si
el usuario actual está mal escrito (por ejemplo, con el dominio dos veces), la pantalla lo
avisa en amarillo y lo corrige al guardar. Avísale al empleado de su usuario nuevo: el de
antes deja de funcionar.

### 16.2 Roles y permisos

En **Roles** puedes crear roles a medida. Estos son **todos** los permisos, agrupados como
aparecen en pantalla:

| Grupo | Permisos |
|---|---|
| **Clientes** | Lista de Clientes · Agregar Clientes · Editar Servicio Internet · Activar y Desactivar Clientes · Editar Descuento y Cartera de Instalación · Editar Saldo Pendiente · Tráfico Clientes · Eliminar Clientes |
| **Facturas** | Dashboard / Estadísticas · Buscar Facturas · Registrar Pagos · **Anular Factura** · Eliminar Factura (sólo borradores) · Editar Total a Pagar · Agregar Gasto · Promesas de Pago |
| **Contabilidad** | Lista de Gastos · Editar Gasto · Lista de Facturas · Registrar Pagos · Editar Fecha de Pago · Registrar Pago Mayor 3 Días · Agregar Transferencia · Eliminar Transferencia |
| **Infraestructura** | Gestionar Routers · Ver Planes de Internet · Ver Sectoriales |
| **Inventario** | Ver Inventario (todo) · **Ver sólo mis equipos** · **Eliminar de Inventario** |
| **Instalaciones** | Ver Costo de Instalación · Eliminar Instalaciones |
| **Soporte** | Ver Soporte Técnico · los permisos de tickets (ver, crear, editar, asignar, diagnosticar, adjuntar, cambiar estado, cerrar, reabrir, **generar cobros de la visita**…) |
| **Facturación** | Ver Facturación |
| **Sistema** | Ver Personal · Gestionar Roles · Gestionar Configuración de Empresa · Gestionar Plantillas de Documentos · Ver Ajustes del Sistema · Ejecutar Acciones Masivas |

> **Lo que marcas aquí es lo que vale (desde noviembre de 2026).** Antes, cambiar el estado de un
> ticket, cerrarlo, reabrirlo, agregar notas y cobrar la visita exigía además que el rol fuera
> *Administrador* o *Staff*: un **Técnico** con «Tickets · cerrar» marcado veía el botón y el
> sistema le respondía «no tienes permiso». Ya no: si el rol tiene la casilla, puede, sea Técnico,
> Staff o uno que hayas creado. Nadie ganó permisos con el cambio: los técnicos tienen lo que les
> hayas marcado. Cobrar la visita es la casilla nueva **Tickets · generar cobros de la visita**,
> que ya traen Administrador y Staff.

**Los roles que trae el sistema.** Son un punto de partida; puedes editarlos o crear otros:

| Rol | Alcance |
|---|---|
| **Administrador** | Todo, sin excepción |
| **Técnico** | Clientes (verlos, agregarlos, editar su servicio, activar/desactivar, ver su tráfico y eliminar instalaciones) y **sus propios equipos** (*Mis equipos*: sólo lo que tiene asignado). **No ve dinero**: ni facturas, ni pagos, ni gastos. Tampoco el valor de la instalación, salvo que le marques **Ver Costo de Instalación** |
| **Contabilidad** | Todo lo de plata: facturas, pagos, gastos, transferencias y estadísticas. **No gestiona la red** ni el personal |
| **Staff** | El operador de mostrador: clientes, planes, sectoriales, inventario, soporte, ver facturación y registrar pagos. **No borra facturas ni toca configuración** |
| **Cliente** | Sin permisos de gestión. Es el rol de los clientes finales |

> **Si un técnico no ve el valor de la instalación**, la casilla que busca es
> **Instalaciones → Ver Costo de Instalación**. Abre el bloque *Información de Cartera*
> del detalle de la orden —valor, adicionales, descuento, abono y saldo— en **modo
> consulta**: el técnico ve cuánto hay que cobrar y cuánto queda debiendo, pero no puede
> cambiar cifras ni dar por recibido un pago. Para eso hace falta **Editar Descuento y
> Cartera de Instalación**, que es lo que emite o recalcula la factura.
>
> El rol **Técnico** no trae esa casilla de fábrica: cada empresa decide si su gente de
> campo debe conocer el valor. Hay que marcarla a mano y pedirle al técnico que vuelva a
> entrar. Ten en cuenta además que para llegar a la pantalla de *Instalaciones* el rol
> necesita **Ver Soporte Técnico**; sin eso no hay orden que abrir.

> **Ojo con "Activar y Desactivar Clientes":** ese permiso no sólo cambia un estado en pantalla,
> **actúa sobre el router de verdad**. Es también el que habilita cargar clientes al equipo. No
> se lo des a quien no deba tocar la red.

> **"Eliminar de Inventario" se separó de "Ver Inventario".** Hasta ahora el mismo permiso que
> abría la pantalla de inventario permitía **borrar** equipos, stock, proveedores y sucursales.
> Desde la actualización del 11-sep-2026 son dos permisos distintos, y el de borrar sólo lo
> reciben los roles de administrador.
>
> **Qué vas a notar:** a quien tenga «Ver Inventario» pero no el nuevo permiso le desaparece el
> botón **Eliminar** en Inventario, Stock, Proveedores y Sucursales. Todo lo demás sigue igual:
> puede consultar, crear, editar, entregar equipos y dar de baja. Si alguien de tu equipo
> necesita borrar, márcale «Eliminar de Inventario» en **Roles**.
>
> Para sacar un equipo de circulación sin perder su historial, sigue siendo mejor **darlo de
> baja** que borrarlo: la baja queda escrita en el kardex y el borrado no.

> ⚠️ **Muy importante:** cuando el sistema estrena un permiso nuevo, **los roles que ya
> existían no lo reciben solos**. Si tras una actualización una pestaña desaparece para los
> administradores, ve a **Roles**, marca el permiso nuevo, guarda, y pide a los usuarios
> afectados que **cierren sesión y vuelvan a entrar**.

### 16.3 Cuándo hace falta volver a entrar

Si un administrador te acaba de cambiar el rol o de marcarte un permiso, **recarga la página**:
el sistema vuelve a consultar tus permisos y normalmente con eso basta.

Si tras recargar sigues sin ver lo que deberías, cierra sesión y vuelve a entrar. Y si aun así
no aparece, entonces el permiso **no está marcado en tu rol** — no es cosa tuya, hay que
marcarlo en **Roles** (ver el aviso de 16.2).

---

## 17. Configuración de la empresa

**Configuración.**

### 17.1 Datos de la empresa

Razón social, nombre comercial, NIT y dígito de verificación, régimen tributario, actividad
económica, dirección, ciudad, departamento, teléfono y correo de facturación.
**Todo esto aparece en las facturas y contratos**, así que revísalo bien.

### 17.2 Marca

Logo y color corporativo. Se aplican a los documentos que genera el sistema.

### 17.3 Mapas

Clave de Google Maps para el mapa de clientes. La clave se guarda cifrada y nunca se
muestra de vuelta.

### 17.4 Plantillas de documentos

Pestaña **Plantillas**. Puedes editar el contenido de tres documentos:

| Plantilla | Uso |
|---|---|
| **Factura** | Cuerpo de la factura en PDF |
| **Contrato** | Contrato de servicio que firma el cliente |
| **Instalación** | Acta de instalación |

Se editan con un editor de texto enriquecido. Puedes insertar **marcadores** que el sistema
reemplaza por datos reales (nombre del cliente, plan, monto...). Si escribes un marcador que
no existe, o el de otro tipo de documento por error (por ejemplo, uno de factura dentro de la
plantilla de Contrato), simplemente no aparece nada ahí — no da ningún aviso de error, así
que revisa bien el nombre exacto antes de guardar.

**Bloques de contenido.** Además de los marcadores de texto, hay marcadores especiales que
insertan contenido más complejo: la tabla de ítems de la factura, la galería de fotos de la
instalación, las imágenes de firma del cliente y del técnico, y el **logo de la empresa**
(disponible en los tres documentos, incluido el contrato — usa el marcador de logo desde
**Configuración → Marca**). Se insertan con botones aparte (tarjetas más grandes, con ícono) —
al hacer clic, el sistema los coloca automáticamente en su propio párrafo para que no queden a
mitad de una frase. Si por alguna razón uno de estos bloques no se pudo insertar donde lo
pusiste, la **Vista previa** te avisa con un mensaje explícito (a diferencia de los marcadores
de texto simples, que se quedan callados). Si no has subido un logo en **Configuración → Marca**,
el marcador simplemente no muestra nada — no es un error.

**Tamaño y orientación de página.** Arriba del editor eliges el tamaño del papel (A4, Carta
u Oficio) y si el documento sale **Vertical** u **Horizontal**. Cada documento tiene su
propia configuración: puedes dejar la factura en vertical y el contrato en horizontal.

Usa **Horizontal** si tu diseño es a dos columnas. Es el caso típico del contrato de
servicio en Colombia (el formato de la CRC, con las cláusulas repartidas en dos columnas por
página): ese diseño necesita más ancho del que cabe en una hoja vertical, y si lo dejas en
vertical el PDF sale con las columnas aplastadas y el texto descuadrado. Si el documento se
te ve apretado o cortado por los lados, esto es casi siempre la causa.

La vista previa usa lo que tengas seleccionado en ese momento, aunque todavía no hayas
guardado — así puedes probar vertical y horizontal antes de decidir.

**El PDF de verdad, al lado del editor.** A la derecha del editor tienes un panel titulado
**"PDF real"**. No es una aproximación: es el mismo PDF que se le va a enviar al cliente,
generado con datos de ejemplo. Se actualiza solo un par de segundos después de que dejas de
escribir, y también al cambiar el tamaño, la orientación o el modo. Mientras se regenera sigues
viendo el anterior, así que puedes comparar el antes y el después de un cambio.

Ésta es la respuesta definitiva a "en el editor se ve bien pero el PDF sale raro": si algo se ve
distinto entre los dos paneles, **manda el de la derecha**. El editor es una ayuda para escribir
cómodo; el PDF es lo que se imprime. Puedes ocultarlo con **"Ocultar el PDF"** si prefieres el
editor a pantalla completa, y **"Actualizar ahora"** lo regenera sin esperar.

El botón **Abrir el PDF aparte** lo abre en otra pestaña (útil para verlo en grande o
descargarlo), y **Restaurar** vuelve a la plantilla original (tu borrador no se pierde, puedes
reactivarlo guardando de nuevo).

**Empezar desde una plantilla base.** Arriba del editor hay una fila de botones con plantillas
ya armadas: el formato que el sistema usa por defecto para cada documento (factura, contrato,
acta de instalación) y los **formatos regulados de cada país** para el contrato:

| País | Plantilla | Qué trae |
|---|---|---|
| — | Genérico · Contrato básico | Sin formato regulado de ningún país |
| Colombia | Contrato único CRC | Dos columnas, se abre en horizontal |
| México | Contrato de adhesión (IFT) | Carta de Derechos del IFT, velocidad mínima garantizada. Se abre en tamaño Carta |
| Argentina | Servicios TIC (ENACOM) | Baja por el mismo medio de contratación, bonificación automática, aviso de 30 días |
| Perú | Contrato de abonado (OSIPTEL) | Velocidad mínima garantizada del 40 %, apelación ante el TRASU |
| Chile | Suministro de internet (SUBTEL) | Velocidad promedio garantizada, descuento de oficio por indisponibilidad |
| Bolivia | Prestación de internet (ATT) | Derechos del usuario Ley 164, compensación por interrupciones |

Al hacer clic se cargan en el editor con su tamaño y orientación de página correctos,
listas para que las edites. **No se guardan solas**: quedan como borrador hasta que le des a
"Guardar y activar", y si ya tenías contenido escrito te pregunta antes de reemplazarlo.

> Son un punto de partida con la **estructura** del formato, no asesoría jurídica ni una
> certificación de cumplimiento. Revísalas y complétalas con las condiciones de tu empresa
> (tarifas de reconexión, medios de atención, permanencia) antes de usarlas con clientes reales.

**Modo avanzado.** Un interruptor arriba del editor cambia a un modo donde editas el
documento HTML completo (incluyendo el diseño y los colores, no sólo el texto) en un cuadro
de texto plano en vez del editor visual — pensado para quien sabe HTML/CSS y quiere
control total sobre el diseño.

**El editor te muestra la hoja de verdad.** Lo que ves en el editor es una hoja del tamaño y la
orientación que elegiste arriba, sobre fondo gris, con **líneas rojas horizontales donde va a
cortar cada página** del PDF. Si tu diseño es más ancho que la hoja, lo ves salirse ahí mismo y
aparece un aviso en rojo con los números exactos ("necesita 950 px y A4 vertical sólo deja 703
px") y un botón para cambiar a horizontal. Esa es la causa más común de que un PDF salga con
los textos y las cajas montados unos sobre otros: el diseño no cabe a lo ancho y el generador
de PDF, en vez de encogerlo, lo deja desbordarse sobre la columna de al lado.

**El logo se ve puesto en su sitio, no como un marcador.** Si ya subiste un logo en
**Configuración → Marca**, el marcador `{{empresa.logo}}` aparece en el editor como la imagen
real, del mismo tamaño con el que va a salir impresa — así ves si queda demasiado grande, mal
alineado o encima de otra cosa sin tener que abrir el PDF. La plantilla sigue guardando el
marcador, no la imagen: el día que cambies de logo, los documentos salen con el nuevo
automáticamente. Si todavía no has subido ninguno, se queda como texto, que es lo honesto —
en el PDF tampoco saldría nada.

**Las imágenes de internet salen marcadas en rojo.** Si tu plantilla tiene una imagen enlazada
a una dirección `https://`, el editor la muestra semitransparente y con un borde rojo punteado:
es un recordatorio de que **en el PDF no va a aparecer**. Sube el logo en "Marca en los
documentos" y usa `{{empresa.logo}}`. Si necesitas otra imagen (un sello, una firma escaneada),
pégala **incrustada** en el HTML (una imagen `data:` en formato PNG, JPG o GIF): ésas sí se
imprimen.

**Si usas una fuente que el PDF no tiene, te avisa.** El generador de PDF no tiene instaladas
las fuentes de tu computador: sólo conoce unas pocas (Times, Helvetica, Courier, DejaVu Sans,
DejaVu Serif y las genéricas `serif` / `sans-serif` / `monospace`). Una plantilla copiada de
Word suele venir con Calibri o Arial, que en el editor se ven bien y en el PDF se reemplazan
por Times — como es más angosta, el texto ocupa distinto y los cortes de página se mueven. El
arreglo es de una línea: deja tu fuente pero agrega una de las conocidas al final, por ejemplo
`font-family: Calibri, Arial, sans-serif`.

**Si tu plantilla es un diseño propio, el modo avanzado no es opcional.** El editor visual es
un navegador y te muestra tu documento perfecto, pero al generar el PDF el modo normal
**elimina los anchos, los colores, los estilos y las imágenes** y mete lo que queda dentro de la
plantilla base del sistema — sale un PDF con otro diseño. Medido sobre un contrato real: en modo
avanzado sobrevive el 95 % del documento, en modo normal el 51 %, y de ese 51 % se pierde todo lo
que sostiene la maquetación. Por eso, si intentas previsualizar un diseño propio con el modo
avanzado apagado, el sistema te lo advierte y te ofrece activarlo.

> **Cuidado con las llaves de los marcadores.** Tienen que ser exactamente dos a cada lado:
> `{{plan.valor_mensual}}`. Si le falta una (`{{plan.valor_mensual}`) o tiene un espacio raro
> dentro, el sistema no lo reconoce como marcador y **lo imprime tal cual en el PDF** — no sale
> en blanco, sale el texto con las llaves. El editor te lo avisa.

**El interruptor no borra lo que escribiste.** Es la misma plantilla vista de dos formas: en
modo normal la ves como va a quedar en el PDF, en modo avanzado ves su código. Puedes ir y
volver las veces que quieras. Lo que sí cambia es **cómo se guarda**: el modo normal sólo
admite texto con formato básico (negritas, listas, colores, enlaces), porque lo que escribes se
inserta dentro de la plantilla base del sistema; las tablas, imágenes y estilos propios los
elimina al guardar. Si tu contenido los usa, el editor te lo avisa en rojo y te ofrece activar
el modo avanzado para conservarlo tal cual. El sistema sigue revisando el contenido por seguridad (nunca
se guarda código que pueda ejecutar algo en el navegador de quien lo abra), así que no todo lo
que escribas va a sobrevivir tal cual — usa **Vista previa** para confirmar antes de guardar.
Si no sabes HTML/CSS, no actives este modo: no hay ayuda visual todavía, es edición de código.
Admite estilo en línea (`style="..."`) e identificadores (`id="..."`, para selectores CSS del
tipo `#nombre{...}`) en prácticamente cualquier elemento — útil si pegas HTML exportado de otro
sistema. Si vienes de otra plataforma (ej. WispHub), revisa los nombres de marcador: los
marcadores no son compatibles entre sistemas, tienes que reemplazarlos por los de ISPwatch
(los ves en el panel de marcadores disponibles) — un marcador con un nombre que ISPwatch no
reconoce simplemente no muestra nada.

**El sistema te avisa qué marcadores no reconoce.** Al darle a **Vista previa** o a **Guardar
y activar**, si tu plantilla trae marcadores que ISPwatch no entiende aparece un recuadro
amarillo debajo del editor con la lista: cada marcador, por qué no funciona, y cuál es el
equivalente aquí cuando lo hay. No bloquea nada — el documento se genera igual — pero es la
forma rápida de saber por qué un dato sale en blanco. También detecta las imágenes enlazadas
a una dirección de internet, las fuentes que el PDF no tiene y los marcadores de otro tipo de
documento (un `{{factura.…}}` pegado dentro de un contrato, por ejemplo). Con el panel del
**PDF real** abierto se refresca solo cada vez que se regenera, sin que tengas que pulsar nada.

> **Si tu plantilla venía de antes del 6 de agosto de 2026 y se ve con otra letra o con otro
> tamaño de texto:** hasta esa fecha, al guardar se descartaban en silencio las reglas de
> estilo que aplicaban al documento entero (las que empiezan por `body` o `html`), que es donde
> las plantillas exportadas de Word ponen su tipografía base. Ya no pasa, pero lo que se
> descartó entonces no se puede recuperar: vuelve a pegar el HTML original y guarda de nuevo.

**Si pegaste una plantilla de WispHub**, esta es la equivalencia de marcadores. Es el error
más común al migrar: el HTML se ve bien pero los datos salen en blanco, porque los nombres
no coinciden.

| WispHub | ISPwatch |
|---|---|
| `{{ cliente_nombre }}` | `{{cliente.nombre}}` |
| `{{ cliente_apellidos }}` | `{{cliente.apellido}}` |
| `{{ cliente.user.email }}` | `{{cliente.email}}` |
| `{{ plan_internet.nombre }}` | `{{plan.nombre}}` |
| `{{ plan_internet.precio }}` | `{{plan.valor_mensual}}` |
| `{{ fecha_instalacion }}` | `{{contrato.fecha}}` |
| `{{cliente.localidad}}` | `{{cliente.departamento}}` |
| `{{cliente.ciudad}}` | `{{cliente.ciudad}}` (igual) |
| `CO-NUMERO_CONTRATO_TAG` | `{{contrato.numero}}` |
| `<img src="FIRMA_CLIENTE_NO_BORRAR">` | `{{contrato.firma_cliente}}` |
| Logo con una dirección de internet (`https://…`) | `{{empresa.logo}}` |

Dos detalles que no son evidentes:

- **El número de contrato ya trae el prefijo.** `{{contrato.numero}}` incluye el prefijo que
  configuraste en **Configuración → Marca**. Si escribes `CO-{{contrato.numero}}` te va a
  salir el prefijo dos veces.
- **El logo tiene que ser el marcador, no una imagen de internet.** Una imagen enlazada a
  una dirección externa (`https://…`) nunca se descarga al generar el PDF: sale rota. Sube
  el logo en **Configuración → Marca** y usa `{{empresa.logo}}`.

Los espacios dentro de las llaves dan igual en todos los marcadores:
`{{contrato.firma_cliente}}` y `{{ contrato.firma_cliente }}` funcionan igual. (Hasta el
2026-08-06 los bloques —logo y firma— exigían escribirse sin espacios y desaparecían sin
avisar si los tenían; ya no.)

> ⚠️ **Importante si pegas HTML de otro sistema: no metas textos largos dentro de una celda de
> tabla.** El generador de PDF no sabe partir una celda entre dos páginas: si el texto de una
> celda no cabe en una hoja, **lo que sobra no se imprime** — sin ningún aviso. En un contrato
> eso significa perder cláusulas. Para bloques largos (condiciones, tratamiento de datos,
> cláusulas) usa `<div>` en lugar de `<table>`: el texto fluye solo de una página a la siguiente.
> Las tablas están bien para lo que son: filas de datos cortas.
>
> Desde el 2026-10-05 la **vista previa te avisa**: si una celda tiene mucho texto (más de
> unos 2.500 caracteres), aparece en *Revisa…* con el comienzo de esa celda para que la
> encuentres. El aviso no significa que ya se haya cortado. Compara el final de esa sección
> en la vista previa, y si falta texto, pásalo a `<div>`.
>
> Las alturas fijas (`height="..."`) que dejan algunos editores visuales se descartan
> automáticamente, porque en el PDF sólo producen páginas en blanco. Los anchos (`width="..."`)
> sí se respetan.

**Número consecutivo de los contratos.** En el bloque de marca de esa misma pestaña hay un
campo **Prefijo del consecutivo de contratos**. Cada contrato que se firma desde el sistema
recibe un número irrepetible con ese prefijo. Si lo dejas vacío se usa `CTR`.

**Escribe el prefijo que quieras**: letras, números, acentos, barras, puntos, espacios. Estos
son todos válidos:

| Si escribes | Los contratos quedan |
|---|---|
| `CTR` | `CTR-00001` |
| `FIBRAX` | `FIBRAX-00001` |
| `CNO/` | `CNO/00001` |
| `Contrato N° ` | `Contrato N° 00001` |
| `FIBRA_2026.` | `FIBRA_2026.00001` |

El guion lo pone el sistema **solo si tu prefijo termina en letra o número**. Si terminas en
`/`, `.`, `_` o un espacio, se respeta ese separador tuyo y no se agrega nada más. Así puedes
dejar el formato exactamente como lo usas en papel.

Lo único que no se admite son saltos de línea. Y ojo: el **nombre del archivo** que se descarga
sí se simplifica, porque algunos símbolos no son válidos en un nombre de archivo — un contrato
`Contrato N° 00001` se guarda como `contrato_Contrato-N-00001.pdf`, y `CNO/00001` como
`contrato_CNO-00001.pdf`. Lo que ve el cliente **dentro** del documento es tu formato completo,
sin tocar.

Debajo del campo verás cuál es el **próximo número** que se va a asignar. Ese número:

- Se imprime dentro del PDF, en el encabezado (*Contrato No. …*).
- Da nombre al archivo (`contrato_CTR-00001.pdf`) y aparece en la pestaña **Documentos**
  del cliente.
- Es independiente para cada empresa y no se repite nunca.

Cambiar el prefijo **no renumera los contratos ya firmados**: los anteriores conservan el
número con el que se firmaron, y los nuevos siguen la cuenta desde donde iba. Los contratos
que subes tú a mano (un PDF escaneado, por ejemplo) no reciben número, porque el sistema no
puede escribir dentro de un archivo que no generó él.

> Esta pestaña necesita el permiso *Gestionar Plantillas de Documentos*, que es distinto
> del de configuración de empresa. Si no la ves, revisa tu rol.

### 17.5 Llaves de API (integraciones externas)

> **La llave se emite desde la cuenta de la empresa que va a compartir sus datos.** El
> tenant no es un campo del formulario: sale de la sesión. Si necesitas una llave para la
> empresa X, tienes que entrar con un usuario **administrador de X** — no sirve emitirla
> desde otra cuenta y "asignarla" después.

Sirve para que un sistema externo —un CRM, un tablero de indicadores, un proceso de
conciliación contable— pueda **leer** los datos de un ISP sin que nadie tenga que entrar
al panel ni compartir una contraseña.

Hay **dos formas** de conseguir una llave, y la pantalla que ves depende de cuál te
corresponde:

- **Si administras un ISP** → *Configuración → Llaves API* te muestra las integraciones
  de **tu empresa** y puedes emitir tú mismo las llaves, dentro de unos límites. Salta a
  la sección 17.5.1.
- **Si eres del equipo de ISPWatch** (tenant operador) → la misma pestaña te muestra las
  integraciones de **todos los ISP**, sin límites. Es lo que se describe a continuación.

> Si eres superadministrador y en **Configuración** ves el aviso *«La emisión centralizada de
> llaves de API está apagada»*, el tenant operador está mal configurado y esa vista no le
> aparece a nadie. Hasta que se corrija, solo funciona el auto-servicio (17.5.1). Se corrige
> en la configuración del servidor (`API_KEYS_OPERATOR_TENANT_ID`), no desde el panel.

**Qué puede hacer una llave — y qué no**

- Sólo **consultar**. No crea, no modifica y no borra nada.
- Sólo ve **el tenant al que se emitió**. Nunca los datos de otro ISP.
- Nunca devuelve contraseñas PPPoE ni de hotspot, ni las firmas de las actas de instalación.
- No puede tocar los routers.

**Emitir una llave**

1. **Configuración → Llaves API**.
2. En *Nuevo cliente de API*, elige el **tenant**, ponle nombre (por ejemplo «CRM del ISP»)
   y un correo de contacto. Pulsa **Crear cliente**.
3. En la ficha del cliente, pulsa **Emitir llave** y completa:
   - **Nombre de la llave**: para saber cuál es cuál si hay varias (`produccion-crm`).
   - **Vence el**: la fecha en que dejará de funcionar. Déjalo vacío sólo si el
     integrador lo exige; una llave que nadie rota nunca sigue viva cuando el contrato
     ya terminó.
   - **Permisos de lectura**: marca sólo las áreas que la integración necesita
     (Clientes, Facturación, Soporte). Si sólo va a conciliar pagos, no le des Soporte.
   - **IPs autorizadas**: obligatorio. Son las direcciones del servidor desde el que se
     va a consumir la API. Acepta una IP suelta (`190.24.7.10`) o un rango
     (`190.24.8.0/24`), separadas por coma o por líneas. Si la llave se filtra, desde
     cualquier otro sitio no sirve.
4. Pulsa **Emitir**.

> ⚠️ **La llave se muestra una sola vez.** Cópiala en ese momento y entrégala por un
> canal seguro. El sistema no la guarda: sólo guarda una huella para poder verificarla.
> Si se pierde, no hay forma de recuperarla — se revoca y se emite otra.

**Vigilar el uso**

La tabla de cada cliente muestra, por llave: los permisos, las IPs autorizadas, cuándo se
usó por última vez y desde qué dirección. Si ves un último uso desde una IP que no
esperabas, o una llave que lleva meses sin usarse, revócala.

**Revocar**

Pulsa **Revocar** en la llave. El corte es inmediato: la siguiente petición del integrador
falla. La llave sigue apareciendo tachada en el listado, porque el registro de quién
consultó qué tiene que poder seguir nombrándola.

**Apagar todo de golpe**

El botón **Desactivar** del cliente apaga **todas** sus llaves a la vez, sin borrarlas.
Es lo que hay que usar ante una sospecha: se corta primero y se investiga después,
y volver a activarlo restablece las llaves que no se revocaron.

**Qué decirle al integrador**

Que la llave viaja en la cabecera `Authorization: Bearer <llave>` y que empiece probando
con `GET /api/v1/partner/ping`, que le confirma que la llave funciona, desde qué IP lo
está viendo el servidor y qué permisos tiene. La referencia completa está en
`docs/API_REFERENCE.md`, sección 22.

#### 17.5.1 Emitir tus propias llaves (auto-servicio)

Si administras un ISP, **Configuración → Llaves API** te deja crear las llaves de tu
empresa sin pedírselas a nadie. Sólo alcanzan a tus datos: no hay forma de emitir una
llave que vea otra empresa, ni siquiera equivocándose.

Arriba de la pantalla verás cuatro contadores —llaves vigentes, integraciones, vigencia
máxima y rango de IP más amplio—. Están ahí para que sepas los límites **antes** de
llenar el formulario, no después de que te lo rechace. Los dos primeros llevan una barra
que se pone ámbar cuando ya estás en el tope.

**Paso a paso**

1. En *Nueva integración*, ponle nombre (por ejemplo «Bot de WhatsApp») y un correo de
   contacto. Pulsa **Crear integración**.
2. Pulsa **Emitir llave** y completa:
   - **Nombre de la llave**: para distinguirla si tienes varias (`produccion-bot`).
   - **Vence el**: obligatorio, y como máximo 90 días. Viene propuesto con el máximo, y
     debajo tienes atajos (*30 días*, *60 días*, *90 días (máx.)*) para no pelearte con el
     calendario. Cuando venza, emites otra —es un minuto de trabajo y evita que una llave
     siga viva cuando ya cambiaste de proveedor.
   - **Permisos de lectura**: cada permiso es una tarjeta que se marca al pulsarla y queda
     resaltada. Marca sólo lo que la integración necesite.
   - **IPs autorizadas**: la IP pública del servidor donde corre la integración. A medida
     que escribes, debajo aparece cada IP como una etiqueta suelta: si una no aparece, es
     que está mal separada.
3. **Copia la llave en ese momento** con el botón **Copiar**. Sólo se muestra una vez.

En la tabla de llaves, la columna **Estado** te dice de un vistazo si la llave está
*Vigente* (con los días que le quedan), *Vence en N d* —en ámbar, desde una semana antes—,
*Vencida* o *Revocada*, sin que tengas que restar fechas.

**Los límites, y por qué existen**

| Límite | Valor | Motivo |
|---|---|---|
| Vigencia | 90 días máximo | Una llave sin caducidad no la rota nadie |
| Rango de IP | hasta `/24` | Impide dejarla abierta a todo internet |
| Llaves vigentes | 5 | Una llave olvidada se nota al chocar con el tope |
| Integraciones | 3 | Igual que arriba |
| Facturación | no disponible | Ver facturas y pagos se pide al operador |

> **Sobre las IPs.** Es normal pelearse con un `403` al principio, y la tentación es
> ensanchar la lista hasta que funcione. No lo hagas: esa lista es justamente lo que
> hace que una llave filtrada no le sirva a nadie fuera de tu servidor. Si no sabes qué
> IP poner, llama a `GET /api/v1/partner/ping` con la llave. Si la IP es la correcta,
> responde con la IP desde la que te ve el servidor. Si no lo es, responde `403
> ip_not_allowed` y el campo `your_ip` de esa misma respuesta trae la IP que hay que
> autorizar.

**Ver qué está pasando**

El botón **Ver peticiones** de cada integración muestra las últimas llamadas con su
fecha, ruta, IP, código de estado y motivo del rechazo. Casi cualquier problema se
resuelve ahí: `ip_not_allowed` es una IP que falta en la lista, y `key_expired` es una
llave que hay que reemplazar.

**Si necesitas algo fuera de estos límites** —acceso a facturación, una vigencia más
larga o un rango de IP más ancho— pídeselo al equipo de ISPWatch, que emite esa llave
por el otro camino.

### 17.6 Sistema: qué versión tienes

**Configuración → Sistema.** El recuadro **Versión de la Aplicación** dice qué versión de
ISPWatch está corriendo en tu instalación, y **Última Actualización** cuándo se publicó.

Es el primer dato que te va a pedir soporte. Sale del servidor, así que es el número real
—no uno guardado en tu navegador de la última vez que entraste—.

Si dice `—`, es que no se pudo consultar en ese momento; recarga la página.

**Estado del Sistema** (desde el 2026-10-05) comprueba de verdad que las tareas automáticas
estén corriendo: facturas del mes, recordatorios y cortes.

- **Operativo** (verde): están al día.
- **Revisar** (ámbar): llevan varios minutos sin correr o no han arrancado desde la última
  actualización. Durante una actualización puede verse ámbar unos minutos. Si sigue así,
  avísale a soporte: mientras tanto no se generan facturas ni se corta a nadie.
- **Sin datos** (gris): no se pudo consultar.

### 17.7 Auditoría

**Configuración → Auditoría.** Requiere el permiso *Ver Bitácora de Auditoría*.

Registra **todo lo que mueve plata**: precio de un plan, cambio de plan de un cliente, pagos,
exclusión de facturación y configuración de facturación (días y horas de factura, corte y
recordatorio). De cada cambio guarda **quién, cuándo, el valor anterior y el nuevo**.

La columna **Origen** es la que más suele hacer falta:

| Origen | Significa |
|---|---|
| Panel | Alguien lo cambió desde la pantalla |
| Carga masiva | Entró por una importación de Excel |
| Automático | Lo hizo el sistema (facturación, cortes) |
| Consola | Un comando de mantenimiento |

Es la diferencia entre «un operador subió el precio» y «lo cambió un archivo que alguien
importó», que es justo lo que no se podía distinguir antes.

**Los filtros.** El buscador está siempre a la vista y filtra solo, sin pulsar nada: escribe
y espera un instante. El botón **Filtros** despliega el resto —tipo de registro, acción,
origen y rango de fechas—, que se aplican en cuanto los eliges. Debajo queda una ficha por
cada filtro puesto: púlsala para quitar ese y sólo ese, o usa **Limpiar** para quitarlos
todos. El número junto a **Filtros** dice cuántos hay activos aunque el panel esté plegado.

**Ver detalle** muestra los valores exactos antes y después, campo por campo y en columnas
—no el volcado técnico que había antes—.

La bitácora es **solo lectura**: no se puede editar ni borrar desde el sistema, a propósito.
Solo ves lo de tu sede.

---

## 18. Acciones masivas

**Acciones masivas.** Reúne las operaciones que afectan a muchos registros a la vez.

### 18.1 Carga masiva de clientes

1. Pulsa **Descargar plantilla**. Baja un Excel con varias hojas: clientes, planes, routers
   y sectoriales.
2. Llena el Excel. La opción **Ver documentación de campos** explica qué va en cada columna.
3. Súbelo con **Importar**.
4. Si hay errores, el sistema los lista y puedes **descargarlos en Excel** para corregirlos
   y volver a subir sólo lo que falló.

> Los planes, routers y sectoriales se crean **por nombre**: si escribes un nombre que no
> existe, se crea; si ya existe, se reutiliza. **Cuida las mayúsculas y los espacios.**

### 18.2 Actualización masiva de clientes

Mismo flujo, pero con una plantilla que **modifica** clientes existentes en vez de crearlos.

### 18.3 Importar inventario

Igual, para equipos. Cada fila es un equipo con su serial y su MAC.

### 18.4 Aprovisionamiento masivo

Carga a los routers a varios clientes de golpe. Como cada cliente tarda alrededor de medio
minuto, el proceso corre en segundo plano y verás una **barra de progreso**. Puedes cerrar la
pantalla y seguir trabajando: no se cancela.

> Vale lo mismo que en el alta individual (5.2): los routers que tengan **apagada** el alta
> automática se saltan, y los clientes sin router, plan o IP no se pueden aprovisionar.

### 18.5 Paneles de reintentos

Los dos paneles de bitácora explicados en la [sección 9.3](#93-ver-qué-se-cortó-y-qué-falló).

---

## 19. Integraciones y API

Sirve para que **otro sistema** —un CRM, una plataforma de facturación electrónica, el
software de un aliado— lea automáticamente los datos de tu empresa en ISPWatch, sin que
nadie exporte archivos a mano.

### 19.1 Qué puede y qué no puede hacer

| Puede | No puede |
|---|---|
| Leer clientes, servicios, cartera, tickets e instalaciones | **Escribir cualquier cosa**: no crea clientes, no registra pagos, no corta ni reconecta |
| Recibir el listado de cambios (altas, cortes, reconexiones, cambios de plan, bajas, clientes eliminados, cambios de router, de IP y de usuario PPPoE) | Ver contraseñas PPPoE o de hotspot, ni direcciones MAC |
| Ver **sólo** los datos de tu empresa | Ver los datos de otro ISP de la plataforma |

Esto no es una limitación temporal: la API es de solo lectura por diseño. Si un integrador
necesita que ISPWatch ejecute algo, esa conversación es aparte.

### 19.2 Emitir una llave

Necesitas el permiso **Gestionar mis llaves de API**.

1. **Registra la integración** (quién se conecta). Una integración puede tener varias
   llaves: pruebas, producción, y la nueva mientras se rota la vieja.
2. **Pide la IP pública del integrador.** Es el error más común: no es la IP de su oficina
   ni la de su computador, sino la del **servidor** que va a llamar. Si hay dudas, que
   llame al chequeo de la API (`/ping`) con la llave. Si su IP no está autorizada, el
   rechazo (`ip_not_allowed`) trae en `your_ip` la IP con la que lo ve ISPWatch. Esa es la
   que va en la lista.
3. **Elige los permisos**, sólo los que necesite:

   | Permiso | Da acceso a |
   |---|---|
   | Clientes | Ficha del abonado, plan, estado, router y sector |
   | Servicios | Servicios contratados y su configuración de red |
   | Cambios | El feed de novedades para sincronizar |
   | Cartera | Facturas y pagos — **no está en el auto-servicio**, se pide al equipo de ISPWatch |
   | Soporte | Tickets e instalaciones |

4. **Guarda la llave.** Se muestra **una sola vez**; ISPWatch no la almacena en texto. Si
   se pierde, se revoca y se emite otra. Entrégala por un medio seguro.

**Vencimiento obligatorio, máximo 90 días** cuando la emites tú. Antes de que caduque hay
que emitir la nueva y avisarle al integrador: el día del vencimiento su sistema deja de
recibir datos.

Una semana antes, el sistema manda **un correo de aviso** al *correo de contacto* de la
integración. Por eso conviene llenarlo al registrarla. Si ya emitiste la llave nueva, el aviso
de la vieja no llega.

### 19.3 El integrador reporta un error

| Le dice | Qué es | Qué hacer |
|---|---|---|
| «IP no autorizada» | Llama desde una IP que no está en la lista | Que te pase el `your_ip` de esa respuesta de error (o búscala en *Ver peticiones*) |
| «No tengo permiso» | A la llave le falta el ability de esa área | Emitir una llave nueva: **los permisos de una llave existente no se editan** |
| «La llave no vale» | Vencida, revocada o mal copiada | Revisar en el panel si sigue activa y su fecha |
| «Funcionaba y dejó de funcionar» | Casi siempre el vencimiento | Mirar la fecha antes que nada |
| «Me rechaza peticiones» | Chocó contra el tope (60/min, 5.000/hora) | Suele significar que pide toda la base en vez de sólo los cambios |

### 19.4 Probar la llave apenas la emites

Al terminar de emitir una llave, el panel muestra —debajo del token— **el comando de prueba
ya armado con tu llave**. Cópialo, pégalo en una terminal y sabrás en el acto si quedó bien.

Responde tres cosas de una sola vez: si la llave sirve, qué permisos tiene y **desde qué IP
te ve el servidor**. Ese último dato es el que resuelve el error más común.

El paso a paso completo —incluida la importación en Postman— está en
**Manual → Integraciones y API → Probar la API**.

Si el integrador conecta un **servidor de autenticación (RADIUS/AAA)** que decide con estos
datos a quién deja navegar, entrégale además **Manual → Integraciones y API → «Guía técnica
para integradores AAA: sincronizar sin perder cambios»**: qué campo decide el acceso, qué
garantiza el listado de cambios y el procedimiento para sincronizar sin perder nada.

> **Cuidado con dónde pega esa llave.** Si la mandas por chat, correo o un ticket para
> pasársela a alguien, dala por comprometida: revócala y emite otra. Se muestra una sola vez
> justamente para que no ande circulando.

### 19.5 La documentación técnica que le tienes que entregar

Te la va a pedir como «el OpenAPI». **No es una inteligencia artificial** —la confusión con
OpenAI es constante—: es una **ficha técnica** en formato estándar que describe la API
entera, para que las herramientas del integrador generen la conexión solas en vez de que
alguien la adivine campo por campo.

Se descarga desde la propia API una vez que tiene su llave
(`GET /api/v1/partner/openapi.yaml`), así que siempre recibe la versión que está corriendo
de verdad y no una copia vieja reenviada por correo.

Antes de que empiece, acuerden cuatro cosas: qué áreas necesita leer, desde qué IP va a
llamar, cada cuánto va a sincronizar, y quién avisa cuando la llave esté por vencer.

---

## 20. Preguntas frecuentes

**En vez del panel me sale «Servicio suspendido».**
La suscripción de tu empresa a ISPWatch tiene una factura vencida. Tus clientes siguen
navegando; lo que se bloquea es el panel. Paga con los datos que muestra la pantalla y pulsa
**Ya pagué, comprobar de nuevo**. Ver [Si aparece «Servicio suspendido»](#si-aparece-servicio-suspendido).

**Me sale un cartel rojo grande: «No tienes permiso para hacer esto».**
No es una falla del sistema: tu rol no tiene el permiso que esa acción necesita. El cartel dice
**qué permiso falta** y **qué acción se bloqueó**. Pulsa **Entendido**, pídele a un administrador
que lo active en **Roles** (diciéndole el permiso que aparece en el cartel) y, cuando lo haga,
cierra sesión y vuelve a entrar. Si dice «Tu usuario no tiene un rol asignado», el administrador
tiene que asignarte uno.

**No veo una sección del menú.**
Tu rol no tiene el permiso. Pide a un administrador que lo revise en **Roles**.
Si es un permiso recién creado, además tendrás que cerrar sesión y volver a entrar.

**Un cliente no recibió su factura este mes.**
Revisa en este orden:
1. ¿El **router** del cliente tiene configuración de facturación asignada?
2. ¿Ya pasó el **día y la hora de creación** configurados en ese router?
3. ¿El cliente tiene un **servicio activo** con un plan que no sea de cortesía?
4. ¿Está marcado como **"No facturar a este cliente"**?
5. ¿Está **retirado** o **cancelado**? A esos no se les factura nunca (al *suspendido* sí).
6. ¿Ya llegó al tope de **"Dejar de facturar al moroso"**? Al alcanzarlo la deuda se congela
   y no se emiten facturas nuevas. Ver [7.1](#71-cómo-funciona-esto-es-lo-más-importante-del-sistema).
7. ¿Es su **primer mes** y quedó en *No facturar* o con **meses de cortesía**? Ver [5.2](#52-crear-un-cliente).
8. ¿Alguien **eliminó** esa factura? Si es así, no se regenera.

**No se generó ninguna factura de ningún cliente.**
Eso ya no es configuración, es que el proceso automático no corrió. El sistema tiene una
revisión diaria que detecta exactamente eso y avisa por correo. Es cosa de soporte técnico.

**Guardé el cliente pero no se cargó al router.**
Revisa, en este orden: (1) que el router tenga activada el **alta automática**, (2) que el
cliente tenga **router, plan e IP**, (3) que el **túnel VPN** del equipo esté arriba. Después
entra a la ficha del cliente y usa el botón de **aprovisionar**. Si insiste, pide a soporte
técnico que pruebe la conexión (ficha del router → *Probar conexión SSH*).

**Corté a un cliente pero sigue navegando.**
Es el problema más común y tiene tres causas típicas: el **túnel VPN del router está caído**,
las **reglas de bloqueo no están o quedaron muy abajo** en el equipo, o el cliente tenía
conexiones abiertas de antes. Ve a **Gestión → Lista de Routers**, entra al equipo, pulsa
**Verificar VPN** y luego **Aplicar reglas de bloqueo** (esto último también las vuelve a
subir al primer lugar). Después, en **Acciones masivas**, pulsa **Reconciliar**.
El procedimiento completo está en [9.4](#94-el-cliente-aparece-cortado-pero-sigue-navegando).

**No se cortó ningún cliente de un router entero.**
Sospecha del **túnel VPN** antes que de nada. Sin túnel, ISPWatch no le puede dar órdenes al
equipo, pero igual marca a los clientes como cortados. Ficha del router → **Verificar VPN**.

**Las reglas de bloqueo están instaladas y aun así no bloquean.**
El router lee sus reglas de arriba hacia abajo y se queda con la primera que coincide: si las
de ISPWatch quedaron debajo de una que deja pasar el tráfico, nunca se ejecutan. Pulsa
**Aplicar reglas de bloqueo** — las sube de nuevo al primer lugar. Es seguro repetirlo.

**El cliente pagó y sigue cortado.**
La reconexión automática exige que el cliente quede **completamente** al día: si aún debe una
factura vencida anterior, sigue cortado — y el mensaje que sale al guardar el recaudo te dice
cuántas le faltan. Revisa su saldo en la pestaña **Facturación** de su ficha.

Si quedó al día y **aun así** aparece suspendido, mira el mensaje que salió al registrar el
pago: si fue el rojo (*revisar reconexión*), el sistema ya lo dio por activo pero el router no
confirmó — reintenta desde **Acciones masivas → reconexiones fallidas**.

> Hasta agosto de 2026 existía un caso en el que esto fallaba solo: si el corte original no
> había podido confirmarse en el router, el cliente pagaba y se quedaba marcado como
> suspendido para siempre. Ya está corregido. Para los clientes que quedaron atrapados por
> ese error, el técnico puede correr una reparación de una sola pasada
> (`billing:repair-paid-suspended`).

**No encuentro un cliente al buscarlo.**
Ya no es problema de mayúsculas: eso se corrigió. Revisa que estés buscando por un campo que
esa pantalla mire (nombre, cédula, IP o correo en la lista de clientes) y que el cliente no
esté filtrado por estado. Si lo borraron, no aparece: los clientes eliminados no se recuperan.

**No puedo subir varias fotos de instalación.**
Ya puedes seleccionarlas todas juntas; el sistema las comprime y las sube una por una solo.
Si aun así falla, casi siempre es una foto que se pasa de **10 MB** o que no es JPG/PNG/WEBP.

**Creé el cliente y no tiene internet.**
Lo más probable: el router tiene **apagada el alta automática** (*Agregar cliente a MikroTik*),
así que el cliente se guardó pero nunca se cargó al equipo. Revísalo en la ficha del router y
después usa el botón de **aprovisionar** en la ficha del cliente. Ver [5.2](#52-crear-un-cliente).

**Borré un cliente y sigue navegando.**
Eliminarlo del sistema **no lo borra del router**. Hay que sacarlo del equipo aparte. Para la
próxima: suspéndelo primero, confirma que quedó cortado, y después bórralo. Ver [5.5](#55-eliminar-un-cliente).

**El sistema me dice que espere / que hay demasiadas peticiones.**
Las operaciones que tocan los routers están limitadas a propósito (unas diez por minuto, y
menos para las cargas masivas) para no tumbar los equipos. Espera un minuto y sigue.

**Borré una factura por error.**
Tendrás que crearla manualmente. El sistema **no la regenera** a propósito, para no
resucitar facturas que un administrador decidió eliminar.

**¿Puedo cobrar medio mes al cliente que entra a mitad de mes?**
Sí: en su ficha, opción de primera factura **Prorrateado**. También puedes configurarlo en
el plan para que aplique a todos los clientes que lo contraten.

**Cargué al cliente y salió la factura de instalación, pero no la del servicio.**
Le pasaba a los clientes creados antes de agosto de 2026: la del servicio esperaba al día
de facturación del router, y si el router no tenía ese día configurado no llegaba nunca.
Hoy la factura del servicio sale al guardar el cliente. Para los que quedaron sin ella,
pídele a soporte que la emita (`billing:first-invoice`), y **revisa que el router tenga
configurado el día de facturación**: sin él, ninguno de sus clientes recibirá la
mensualidad del mes siguiente.
