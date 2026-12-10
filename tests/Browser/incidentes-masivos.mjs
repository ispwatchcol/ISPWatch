#!/usr/bin/env node
/**
 * Recorrido de navegador de los incidentes masivos y los duplicados (KAN-129 · R2b).
 *
 * En el flujo FORMAL:
 *   1. Radicar un masivo en Nodo Centro con 120 servicios estimados.
 *   2. Al radicar para Ana, avisa de su ticket abierto y del masivo de su red.
 *   3. Asociar al masivo los tickets de Ana y de Luis; marcar uno de Marta como
 *      duplicado del otro.
 *   4. Detalle del masivo: Relaciones y Afectación; corregir la cifra. Un
 *      técnico sin `ticket_edit` no la puede corregir.
 *   5. Cola: etiqueta «Masivo · 2», asociados desplegados y filtro.
 *   6. Restablecer el masivo → arrastra a Ana y a Luis, sin cerrarlos.
 *   7. Estadísticas: incidentes, servicios, minutos-cliente; ni los asociados
 *      ni el duplicado entran en «Hasta la solución».
 * En el flujo SIMPLE:
 *   8. Radicar, asociar a Pedro y cerrar el masivo → Pedro queda «Resuelto» y
 *      se cierra desde el botón principal de su pantalla.
 * Y en 390 px, el alta y el detalle de un masivo sin desbordar.
 *
 * AUTOCONTENIDO Y AISLADO. No usa .env ni ninguna base real:
 *   - crea un SQLite desechable en el temporal del sistema y lo migra;
 *   - siembra con tests/Browser/incidentes-masivos.seed.php, con una contraseña
 *     ALEATORIA generada aquí; los correos no salen (MAIL_MAILER=array);
 *   - levanta `php -S 127.0.0.1:<puerto>` con APP_ENV=testing;
 *   - maneja Edge/Chrome sin cabeza por el protocolo DevTools (Node ≥ 22).
 *
 * Requiere el frontend compilado SIN las URL de producción:
 *   ASSET_URL= VITE_API_URL= npx vite build
 *
 * Variables (todas opcionales):
 *   BROWSER   ruta de msedge/chrome (por defecto Edge en Windows)
 *   OUT_DIR   capturas (por defecto storage/app/e2e/incidentes-masivos)
 *   WAIT_MS   espera por paso (por defecto 45000: `php -S` es de un hilo)
 */
import { spawn, spawnSync } from 'node:child_process'
import { mkdtempSync, writeFileSync, mkdirSync, existsSync } from 'node:fs'
import { randomBytes } from 'node:crypto'
import { tmpdir } from 'node:os'
import { join, dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..')
const env = (k, d) => process.env[k] ?? d
const BROWSER = env('BROWSER', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe')
const OUT = env('OUT_DIR', join(ROOT, 'storage', 'app', 'e2e', 'incidentes-masivos'))
const WAIT_MS = Number(env('WAIT_MS', 45000))
const APP_PORT = 5300 + Math.floor(Math.random() * 400)
const CDP_PORT = 9300 + Math.floor(Math.random() * 400)
const BASE = `http://127.0.0.1:${APP_PORT}`
mkdirSync(OUT, { recursive: true })

if (!existsSync(join(ROOT, 'public', 'build', 'manifest.json'))) {
  console.error('Falta public/build: corre antes «ASSET_URL= VITE_API_URL= npx vite build».')
  process.exit(2)
}
if (existsSync(join(ROOT, 'public', 'hot'))) {
  console.error('Existe public/hot (hay un vite dev encendido): la página saldría en blanco. Apágalo y borra el archivo.')
  process.exit(2)
}

// ── Backend aislado ──────────────────────────────────────────────────────
const work = mkdtempSync(join(tmpdir(), 'ispwatch-masivos-'))
const dbFile = join(work, 'e2e.sqlite')
writeFileSync(dbFile, '')
const ADMIN_USER = 'admin_masivos'
const TECH_USER = 'tecnico_masivos'
const ADMIN_PASS = randomBytes(18).toString('base64url') + 'a1!'

const backendEnv = {
  ...process.env,
  APP_ENV: 'testing',
  APP_DEBUG: 'false',
  APP_URL: BASE,
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: dbFile,
  DB_URL: '',
  SESSION_DRIVER: 'file',
  // En memoria, que con `php -S` dura una petición: así el límite de 120
  // peticiones por minuto de la API, que una persona no alcanza y este robot
  // sí, no corta el recorrido a la mitad.
  CACHE_DRIVER: 'array',
  CACHE_STORE: 'array',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'array',
  SANCTUM_STATEFUL_DOMAINS: `127.0.0.1:${APP_PORT}`,
  SESSION_DOMAIN: '',
  E2E_ADMIN_USER: ADMIN_USER,
  E2E_TECH_USER: TECH_USER,
  E2E_ADMIN_PASS: ADMIN_PASS,
}

// En Windows, el `php` de Herd es un .bat que spawn no lanza sin shell: se
// resuelve una vez el ejecutable real (o PHP_BIN si se da).
const PHP = env('PHP_BIN', spawnSync('php -r "echo PHP_BINARY;"', { shell: true, encoding: 'utf8' }).stdout?.trim())
if (!PHP || !existsSync(PHP)) {
  console.error('No encontré el ejecutable de PHP; pásalo en PHP_BIN.')
  process.exit(2)
}

function php(args, what) {
  const r = spawnSync(PHP, ['-d', 'memory_limit=-1', ...args], { cwd: ROOT, env: backendEnv, encoding: 'utf8' })
  if (r.status !== 0) {
    throw new Error(`${what} falló (${r.status}):\n${r.error ?? ''}\n${r.stdout}\n${r.stderr}`)
  }
  return r.stdout
}

const SEED = 'tests/Browser/incidentes-masivos.seed.php'

console.log(`• SQLite desechable: ${dbFile}`)
php(['artisan', 'migrate', '--force', '--no-interaction'], 'migrate')
const seed = JSON.parse(php([SEED], 'siembra').trim().split('\n').pop())
console.log(`• Sembrado: ${JSON.stringify(seed)}`)

const server = spawn(PHP, ['-S', `127.0.0.1:${APP_PORT}`,
  join(ROOT, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
  { cwd: join(ROOT, 'public'), env: backendEnv, stdio: 'ignore' })

// ── CDP mínimo (el mismo de metricas-tickets.mjs) ────────────────────────
const profile = mkdtempSync(join(tmpdir(), 'ispwatch-edge-'))
const browser = spawn(BROWSER, [
  '--headless=new', `--remote-debugging-port=${CDP_PORT}`, `--user-data-dir=${profile}`,
  '--no-first-run', '--window-size=1366,900', 'about:blank',
], { stdio: 'ignore' })

const sleep = (ms) => new Promise(r => setTimeout(r, ms))
let ws, seq = 0
const pending = new Map()
const erroresDeConsola = []

async function connect() {
  for (let i = 0; i < 50; i++) {
    try {
      const targets = await (await fetch(`http://127.0.0.1:${CDP_PORT}/json`)).json()
      const target = targets.find(t => t.type === 'page')
      if (target) {
        ws = new WebSocket(target.webSocketDebuggerUrl)
        await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej })
        ws.onmessage = (ev) => {
          const msg = JSON.parse(ev.data)
          // Un error de JavaScript sin capturar rompe la pantalla aunque el
          // paso siguiente encuentre lo que busca: se anota y se falla al final.
          if (msg.method === 'Runtime.exceptionThrown') {
            const d = msg.params.exceptionDetails
            erroresDeConsola.push(d.exception?.description || d.text)
          }
          if (msg.id && pending.has(msg.id)) {
            const { res, rej } = pending.get(msg.id)
            pending.delete(msg.id)
            msg.error ? rej(new Error(msg.error.message)) : res(msg.result)
          }
        }
        return
      }
    } catch { /* todavía arrancando */ }
    await sleep(200)
  }
  throw new Error('No se pudo conectar con el navegador.')
}

async function waitServer() {
  for (let i = 0; i < 100; i++) {
    try { if ((await fetch(BASE + '/')).status < 500) return } catch { /* arrancando */ }
    await sleep(200)
  }
  throw new Error('El backend aislado no respondió.')
}

const send = (method, params = {}) => new Promise((res, rej) => {
  const id = ++seq
  pending.set(id, { res, rej })
  ws.send(JSON.stringify({ id, method, params }))
})

/** Evalúa una función en la página. `fn` se serializa: no puede cerrar sobre variables. */
async function page(fn, ...args) {
  const expression = `(${fn})(...${JSON.stringify(args)})`
  const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })
  if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text)
  return r.result.value
}

async function waitFor(fn, args = [], what = 'condición', timeout = WAIT_MS) {
  const end = Date.now() + timeout
  let last
  while (Date.now() < end) {
    last = await page(fn, ...args).catch(e => e.message)
    if (last === true) return
    await sleep(150)
  }
  throw new Error(`Tiempo agotado esperando: ${what} (último: ${JSON.stringify(last)})`)
}

const waitText = (t) => waitFor((t) => document.body.innerText.includes(t), [t], `texto «${t}»`)
const waitSel = (sel) => waitFor((s) => !!document.querySelector(s), [sel], sel)
const tid = (id) => `[data-testid="${id}"]`

async function go(path) {
  await send('Page.navigate', { url: BASE + path })
  await waitFor(() => document.readyState === 'complete' && !!document.querySelector('#app')?.children.length, [], `cargar ${path}`)
  await sleep(600)
}

// Sin `mobile: true`: con él, una página que desborda AGRANDA innerWidth, y
// comparar scrollWidth con innerWidth da siempre bien.
async function viewport(w, h) {
  await send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: false })
}

async function shot(name) {
  await sleep(350)
  const { data } = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true })
  writeFileSync(join(OUT, `${name}.png`), Buffer.from(data, 'base64'))
}

const fill = (sel, value) => page((sel, value) => {
  const el = document.querySelector(sel)
  if (!el) throw new Error(`No existe ${sel}`)
  el.value = value
  el.dispatchEvent(new Event('input', { bubbles: true }))
  el.dispatchEvent(new Event('change', { bubbles: true }))
  return true
}, sel, String(value))

const clickTestId = (id) => page((id) => {
  const b = document.querySelector(`[data-testid="${id}"]`)
  if (!b) throw new Error(`No existe [data-testid=${id}]`)
  if (b.disabled) throw new Error(`[data-testid=${id}] está deshabilitado`)
  b.click()
  return true
}, id)

const clickText = (label, scopeSel = 'body') => page((label, scopeSel) => {
  const b = [...document.querySelector(scopeSel).querySelectorAll('button, a')]
    .filter(e => e.offsetParent !== null)
    .find(e => e.innerText.trim() === label)
  if (!b) throw new Error(`No hay botón «${label}»`)
  if (b.disabled) throw new Error(`El botón «${label}» está deshabilitado`)
  b.click()
  return true
}, label, scopeSel)

const LIST = '.z-app-dropdown, .z-app-modal-dropdown'

/** SearchableSelect: abre, busca y elige la opción cuyo texto incluye `optText`. */
async function choose(rootSel, optText) {
  await page((sel) => { document.querySelector(`${sel} button`).click(); return true }, rootSel)
  await waitFor((l) => !!document.querySelector(l)?.querySelector('input'), [LIST], `lista de ${rootSel} abierta`)
  await page((l, q) => {
    const i = document.querySelector(l).querySelector('input')
    i.value = q
    i.dispatchEvent(new Event('input', { bubbles: true }))
    return true
  }, LIST, optText)
  await waitFor((l, t) => {
    const li = [...document.querySelector(l).querySelectorAll('li[data-item-id]')].find(x => x.innerText.includes(t))
    if (!li) return false
    li.click()
    return true
  }, [LIST, optText], `opción «${optText}» en ${rootSel}`)
  await waitFor((l) => !document.querySelector(l), [LIST], 'lista cerrada')
}

/** Marca el contenedor del campo cuyo <label> empieza por `labelText`, para poder abrir su desplegable. */
const markByLabel = (scopeSel, labelText, mark) => page((scopeSel, labelText, mark) => {
  const scopes = [...document.querySelectorAll(scopeSel)]
  const scope = scopes[scopes.length - 1] || document
  const lab = [...scope.querySelectorAll('label, p')].find(l => l.innerText.trim().replace(/\s*\*$/, '').startsWith(labelText))
  if (!lab) throw new Error(`sin label «${labelText}»`)
  let root = lab.parentElement
  while (root && !root.querySelector('button')) root = root.parentElement
  root.setAttribute('data-e2e', mark)
  return true
}, scopeSel, labelText, mark)

async function chooseFirst(rootSel) {
  await page((sel) => { document.querySelector(`${sel} button`).click(); return true }, rootSel)
  await waitFor((l) => document.querySelector(l)?.querySelectorAll('li[data-item-id]').length > 0, [LIST], `opciones de ${rootSel}`)
  await page((l) => {
    [...document.querySelector(l).querySelectorAll('li[data-item-id]')]
      .find(x => !/Sin definir|Sin asignar|Ninguno/.test(x.innerText)).click()
    return true
  }, LIST)
  await waitFor((l) => !document.querySelector(l), [LIST], 'lista cerrada')
  await sleep(450)
}

const textOf = (sel) => page((sel) => document.querySelector(sel)?.innerText.replace(/\s+/g, ' ').trim() ?? null, sel)
const assert = (cond, msg) => { if (!cond) throw new Error(msg) }
const MODAL = '.z-app-modal'

async function login(user) {
  await go('/')
  await page(() => { localStorage.clear(); sessionStorage.clear(); return true })
  await go('/')
  await fill('#email_tenant', user)
  await fill('#password', ADMIN_PASS)
  await clickText('ENTRAR AL SISTEMA')
  await waitFor(() => location.pathname === '/dashboard', [], `entrar como ${user}`)
}

/** Abre un ticket y espera a que estén sus botones. */
async function abrirTicket(id) {
  await go(`/support/${id}`)
  await waitFor((id) => document.body.innerText.includes(`Ticket #${id}`), [String(id)], `ticket ${id}`)
  await waitSel(tid('next-step-card'))
  await waitSel(tid('relations-card'))
}

const estadoEs = (texto) => waitFor((t) => document.querySelector('[data-testid="ticket-status-badge"]')?.innerText.trim() === t,
  [texto], `estado «${texto}»`)

async function masAcciones(etiqueta) {
  await waitSel(tid('more-actions'))
  await clickTestId('more-actions')
  await clickText(etiqueta)
  await waitSel(MODAL)
}

/** Pulsa el botón del modal cuando se habilita. */
async function confirmar(etiqueta) {
  await waitFor((m, t) => {
    const b = [...document.querySelectorAll(`${m} button`)].find(x => x.innerText.trim() === t)
    return !!b && !b.disabled
  }, [MODAL, etiqueta], `«${etiqueta}» habilitado`)
  await clickText(etiqueta, MODAL)
  await waitFor((m) => !document.querySelector(m), [MODAL], 'ventana cerrada')
}

/** Radica un masivo desde la pantalla y devuelve su id. */
async function radicarMasivo(nodo, asunto, afectados) {
  await go('/support/create')
  await waitSel(tid('modality-masivo'))
  await clickTestId('modality-masivo')
  await waitSel(tid('network-element'))
  await choose(tid('network-element'), nodo)
  if (afectados !== null) await fill(`input${tid('affected-services')}`, afectados)
  await fill("input[placeholder^='Ej: Problema']", asunto)
}

async function enviarAlta() {
  await clickTestId('create-ticket-submit')
  await waitFor(() => /^\/support\/\d+$/.test(location.pathname), [], 'ticket creado')
  await waitSel(tid('relations-card'))
  return Number(await page(() => location.pathname.split('/').pop()))
}

const numero = (t) => Number(String(t).replace(/[^\d]/g, ''))

const steps = []
async function step(name, fn) {
  process.stdout.write(`• ${name} … `)
  await fn()
  steps.push(name)
  console.log('ok')
}

let exitCode = 0
try {
  await waitServer()
  await connect()
  await send('Page.enable')
  await send('Runtime.enable')
  await viewport(1366, 900)

  let masivo

  await step('entrar como el administrador de prueba', () => login(ADMIN_USER))

  await step('radicar un masivo: elemento de red, 120 servicios estimados, sin cliente ni cobro', async () => {
    await radicarMasivo('Nodo Centro', 'Caída de Nodo Centro', 120)
    const cuerpo = await page(() => document.body.innerText)
    assert(!cuerpo.includes('¿Quién es el cliente?'), 'El alta de un masivo sigue pidiendo cliente.')
    assert(!cuerpo.includes('Sin cobro al cliente'), 'El alta de un masivo sigue ofreciendo cobro.')
    await shot('01-alta-masivo')
    masivo = await enviarAlta()
    await waitSel(tid('mass-incident-badge'))
    await waitFor(() => document.querySelector('[data-testid="impact-services"]')?.innerText.includes('120'), [], '120 servicios')
    assert((await textOf(tid('impact-services'))).includes('estimado'), 'La cifra debía nacer estimada.')
    assert(!(await page(() => document.body.innerText)).includes('Cliente eliminado'), 'El masivo dice «Cliente eliminado».')
    assert(!(await page(() => !!document.querySelector('[data-testid="detail-tab-cobros"]'))), 'El masivo muestra la pestaña Cobros.')
    // Hora y media abierto, para que la duración se pueda comprobar.
    php([SEED, 'atrasar', String(masivo), '90'], 'atrasar')
    await shot('02-masivo-recien-radicado')
  })

  await step('sin elemento de red no deja radicar el masivo', async () => {
    await go('/support/create')
    await waitSel(tid('modality-masivo'))
    await clickTestId('modality-masivo')
    await fill("input[placeholder^='Ej: Problema']", 'Sin elemento')
    await clickTestId('create-ticket-submit')
    await waitText('Elige el elemento de red que falló')
  })

  await step('al radicar para Ana: avisa de su ticket abierto y de la falla masiva de su red', async () => {
    await go(`/support/create?customer_id=${seed.cliente_ana}`)
    await waitSel(tid('open-tickets-warning'))
    await waitSel(tid('active-incidents-warning'))
    const aviso = await textOf(tid('active-incidents-warning'))
    assert(aviso.includes(`#${masivo}`), `El aviso no nombra el masivo: ${aviso}`)
    await shot('03-aviso-al-radicar')
  })

  for (const quien of ['ana', 'luis']) {
    await step(`asociar al masivo el ticket de ${quien}`, async () => {
      await abrirTicket(seed[quien])
      await masAcciones('Asociar a un incidente masivo')
      await waitSel(tid(`link-option-${masivo}`))
      if (quien === 'ana') await shot('04-asociar')
      await confirmar('Asociar')
      await estadoEs('Asociado a incidente masivo')
      await waitSel(tid('relation-parent'))
      assert((await textOf(tid('relation-parent'))).includes(`#${masivo}`), 'Relaciones no muestra el incidente padre.')
      await waitText('Sigue al incidente masivo')
      if (quien === 'ana') await shot('05-asociado')
    })
  }

  await step('marcar como duplicado el segundo ticket de Marta (sin elegir el original no deja)', async () => {
    await abrirTicket(seed.marta_repetido)
    await masAcciones('Marcar como duplicado')
    await waitSel(tid(`link-option-${seed.marta_original}`))
    const apagado = await page((m) => [...document.querySelectorAll(`${m} button`)]
      .find(x => x.innerText.trim() === 'Marcar como duplicado').disabled, MODAL)
    assert(apagado, 'Deja marcar como duplicado sin decir de cuál.')
    await page((s) => { document.querySelector(`${s} input`).click(); return true }, tid(`link-option-${seed.marta_original}`))
    await shot('06-duplicado')
    await confirmar('Marcar como duplicado')
    await estadoEs('Duplicado')
    await waitSel(tid('relation-duplicate-of'))
  })

  await step('detalle del masivo: Relaciones con sus dos asociados; de uno a otro sin recargar', async () => {
    await abrirTicket(masivo)
    await waitSel(tid(`relation-child-${seed.ana}`))
    await waitSel(tid(`relation-child-${seed.luis}`))
    await waitFor(() => /^1 h 3\d min$/.test(document.querySelector('[data-testid="impact-duration"]')?.innerText.trim()), [], 'duración de hora y media')
    assert((await textOf(tid('impact-contacts'))) === '2', `Contactos: ${await textOf(tid('impact-contacts'))}`)
    await waitSel(tid('impact-ongoing'))
    await shot('07-masivo-relaciones-afectacion')
    // Navegar entre dos tickets tiene que cambiar el contenido, no sólo la URL.
    await clickTestId(`relation-child-${seed.ana}`)
    await waitFor((id) => location.pathname === `/support/${id}` && document.body.innerText.includes(`Ticket #${id}`), [String(seed.ana)], 'el ticket de Ana en pantalla')
    await waitFor(() => document.body.innerText.includes('Ana sin internet'), [], 'asunto de Ana')
  })

  await step('corregir la cifra: 118, confirmada; queda en el historial', async () => {
    await abrirTicket(masivo)
    await clickTestId('impact-edit')
    await fill(`${tid('impact-form')} input`, 118)
    await clickTestId('affected-basis-confirmado')
    await clickTestId('impact-save')
    await waitFor(() => /118 \(confirmado\)/.test(document.querySelector('[data-testid="impact-services"]')?.innerText.replace(/\s+/g, ' ')), [], '118 confirmados')
    await clickTestId('detail-tab-historial')
    await waitText('Cambió los servicios afectados: 120 (estimado) → 118 (confirmado)')
    await shot('08-cifra-corregida')
  })

  await step('cola: «Masivo · 2», asociados desplegados y filtro por modalidad', async () => {
    await go('/support')
    await waitSel(tid(`ticket-row-${masivo}`))
    const fila = await textOf(tid(`ticket-row-${masivo}`))
    assert(/Masivo · 2/i.test(fila), `Fila del masivo: ${fila}`)
    assert(fila.includes('Nodo Centro'), `La fila no dice qué elemento cayó: ${fila}`)
    await clickTestId(`incident-toggle-${masivo}`)
    await waitFor((id) => document.querySelector(`[data-testid="incident-children-${id}"]`)?.querySelectorAll('li').length === 2, [String(masivo)], 'dos asociados desplegados')
    await shot('09-cola-desplegada')
    await page((s) => {
      const el = document.querySelector(s)
      el.value = 'masivo'
      el.dispatchEvent(new Event('change', { bubbles: true }))
      return true
    }, tid('filter-modality'))
    await waitFor((ana) => !document.querySelector(`[data-testid="ticket-row-${ana}"]`), [String(seed.ana)], 'sólo masivos')
    await waitSel(tid(`ticket-row-${masivo}`))
    await shot('10-cola-sólo-masivos')
  })

  await step('restablecer el masivo → arrastra a Ana y a Luis, y no los cierra', async () => {
    await abrirTicket(masivo)
    await masAcciones('Avanzar hasta «Servicio restablecido» sin cerrar')
    await waitSel(tid('links-notice'))
    assert((await textOf(tid('links-notice'))).includes('Los 2 tickets asociados'), 'No avisa de los asociados antes de restablecer.')
    await shot('11-aviso-arrastre')
    await confirmar('Avanzar')
    await estadoEs('Servicio restablecido')
    for (const id of [seed.ana, seed.luis]) {
      await waitFor((id) => document.querySelector(`[data-testid="relation-child-${id}"]`)?.innerText.includes('Servicio restablecido'), [String(id)], `#${id} restablecido`)
    }
    await shot('12-masivo-restablecido')
    await abrirTicket(seed.ana)
    await estadoEs('Servicio restablecido')
    await clickTestId('detail-tab-historial')
    await waitText(`Volvió el servicio con el incidente masivo #${masivo}`)
    await waitText(`Se asoció al incidente masivo #${masivo}`)
    await shot('13-asociado-historial')
  })

  await step('estadísticas: 2 incidentes, 158 servicios, minutos-cliente, y sólo 2 tiempos de solución', async () => {
    await abrirTicket(masivo)
    await waitSel(tid('impact-customer-minutes'))
    const minutosDelNuevo = numero(await textOf(tid('impact-customer-minutes')))
    assert(minutosDelNuevo % 118 === 0 && minutosDelNuevo / 118 >= 90, `Minutos-cliente del masivo: ${minutosDelNuevo}`)

    await go('/support/statistics')
    await waitSel(tid('stat-incidents'))
    const cifra = (id) => page((id) => document.querySelector(`[data-testid="${id}"] p`).innerText.trim(), id)
    const incidentes = await textOf(tid('stat-incidents'))
    console.log(`\n    ${incidentes} | ${await textOf(tid('stat-affected'))} | ${await textOf(tid('stat-customer-minutes'))} | ${await textOf(tid('stat-recurrence'))}`)
    assert(await cifra('stat-incidents') === '2', `Incidentes: ${incidentes}`)
    assert(incidentes.includes('3 tickets asociados') && incidentes.includes('1 duplicado'), incidentes)
    assert(await cifra('stat-affected') === '158', 'Servicios afectados: 118 + 40 = 158')
    // Viejo: 40 × 120 = 4.800. Nuevo: los que dice su tarjeta de Afectación.
    const total = numero(await cifra('stat-customer-minutes'))
    assert(total === 4800 + minutosDelNuevo, `Minutos-cliente: ${total}, esperado ${4800 + minutosDelNuevo}`)
    assert((await cifra('stat-recurrence')).includes('%'), 'Falta la tasa de reincidencia.')
    // Cinco tickets están restablecidos o duplicados; cuentan los DOS masivos.
    const tiempos = await page(() => [...document.querySelectorAll('tr')]
      .find(r => r.cells[0]?.innerText.trim() === 'Hasta la solución').cells[1].innerText.trim())
    assert(tiempos === '2', `Tiempos de solución: ${tiempos} (los asociados no cuentan)`)
    await page(() => { document.querySelector('[data-testid="nota-metodo"]').open = true; return true })
    await shot('14-estadisticas')
  })

  await step('un técnico sin «ticket_edit» ve la afectación pero no la corrige', async () => {
    await login(TECH_USER)
    await abrirTicket(masivo)
    await waitSel(tid('impact-card'))
    assert(!(await page(() => !!document.querySelector('[data-testid="impact-edit"]'))), 'El técnico ve «Corregir la cifra».')
    await shot('15-tecnico-sin-corregir')
  })

  // La cola y las estadísticas no se comprueban: ya desbordaban a 390 px antes
  // de esto, por el layout (MEJORAS P-154).
  await step('celular (390 px): detalle y alta de un masivo sin desbordar', async () => {
    const cabe = async (que) => {
      const ancho = await page(() => document.documentElement.scrollWidth)
      assert(ancho <= 390, `${que} desborda: ${ancho} px`)
    }
    await viewport(390, 844)
    await abrirTicket(masivo)
    await waitSel(tid('impact-card'))
    await cabe('el detalle')
    await shot('16-movil-masivo')
    await login(ADMIN_USER)
    await radicarMasivo('Nodo Centro', 'Alta desde el celular', 15)
    await cabe('el alta')
    await shot('17-movil-alta')
    await viewport(1366, 900)
  })

  // ── Flujo simple ─────────────────────────────────────────────────────

  let masivoSimple

  await step('Configuración: pasar el ISP al flujo simple', async () => {
    await go('/settings')
    await waitFor(() => {
      const b = [...document.querySelectorAll('button')].find(x => x.innerText.includes('Sistema'))
      if (!b) return false
      b.click()
      return true
    }, [], 'pestaña Sistema')
    await waitSel(tid('ticket-workflow-section'))
    // Si se elige antes de que la sección cargue lo guardado, la carga lo pisa:
    // se insiste hasta que la pantalla confirma.
    await waitFor(() => {
      if (document.body.innerText.includes('Los tickets usan ahora el flujo simple')) return true
      const seccion = document.querySelector('[data-testid="ticket-workflow-section"]')
      const simple = seccion.querySelector('input[value="simple"]')
      const guardar = [...seccion.querySelectorAll('button')].find(b => b.innerText.trim() === 'Guardar')
      if (!simple.checked) simple.click()
      else if (guardar && !guardar.disabled) guardar.click()
      return false
    }, [], 'flujo simple guardado')
  })

  await step('simple: radicar un masivo en Nodo Norte y asociarle a Pedro', async () => {
    await radicarMasivo('Nodo Norte', 'Caída de Nodo Norte', null)
    await waitSel(tid('active-incidents-warning')).catch(() => { throw new Error('No avisa del masivo que sigue sin cerrar en Nodo Norte.') })
    masivoSimple = await enviarAlta()
    await abrirTicket(seed.pedro)
    await masAcciones('Asociar a un incidente masivo')
    await waitSel(tid(`link-option-${masivoSimple}`))
    await page((s) => { document.querySelector(`${s} input`).click(); return true }, tid(`link-option-${masivoSimple}`))
    await confirmar('Asociar')
    await estadoEs('En proceso · falla masiva')
    await shot('18-simple-asociado')
  })

  await step('simple: cerrar el masivo diciendo qué se hizo → Pedro queda «Resuelto»', async () => {
    await abrirTicket(masivoSimple)
    await waitSel(tid('resolve-and-close'))
    await clickTestId('resolve-and-close')
    await waitFor((m) => !!document.querySelector(m)?.innerText.includes('¿Qué se hizo?'), [MODAL], 'ventana simple')
    await waitSel(tid('links-notice'))
    await markByLabel(MODAL, '¿Qué se hizo?', 'qh')
    await chooseFirst('[data-e2e="qh"]')
    await shot('19-simple-cerrar-masivo')
    await confirmar('Cerrar ticket')
    await estadoEs('Cerrado')
    await waitFor((id) => document.querySelector(`[data-testid="relation-child-${id}"]`)?.innerText.includes('Resuelto'), [String(seed.pedro)], 'Pedro resuelto')
    await shot('20-simple-masivo-cerrado')
  })

  await step('simple: el asociado se cierra desde el botón principal de su pantalla', async () => {
    await abrirTicket(seed.pedro)
    await estadoEs('Resuelto')
    const principal = await textOf(tid('primary-action'))
    assert(principal === 'Cerrar ticket', `El botón principal dice «${principal}».`)
    await shot('21-simple-asociado-por-cerrar')
    await clickTestId('primary-action')
    await waitFor((m) => !!document.querySelector(m)?.innerText.includes('¿Qué se hizo?'), [MODAL], 'ventana simple')
    await markByLabel(MODAL, '¿Qué se hizo?', 'qh2')
    await chooseFirst('[data-e2e="qh2"]')
    await confirmar('Cerrar ticket')
    await estadoEs('Cerrado')
    await shot('22-simple-asociado-cerrado')
  })

  if (erroresDeConsola.length) throw new Error(`Errores de JavaScript en la página:\n${erroresDeConsola.join('\n')}`)

  console.log(`\nRecorrido completo (${steps.length} pasos). Capturas en ${OUT}`)
} catch (e) {
  exitCode = 1
  console.error(`\nFALLÓ: ${e.message}`)
  await shot('zz-fallo').catch(() => {})
} finally {
  try { ws?.close() } catch {}
  browser.kill()
  server.kill()
  process.exit(exitCode)
}
