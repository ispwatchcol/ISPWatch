#!/usr/bin/env node
/**
 * Recorrido de navegador del alta de clientes en un router RADIUS (§ 148).
 *
 * Reproduce el reporte de CNO del piloto PILOTO-AAA (2026-12-02):
 *   1. Con un router clásico (Control PPPOE) el alta sigue igual: planes
 *      PPPoE, IP local del secret y «Guardar y cargar a RB».
 *   2. Con PILOTO-AAA (RADIUS) el plan PPPoE SÍ aparece (antes «No hay
 *      opciones»), el plan Queue no, se piden las credenciales PPPoE, no hay
 *      aviso de rangos IP ni de «router sin Control PPPOE», y no se ofrece
 *      «Guardar y cargar a RB».
 *   3. Guardar crea el cliente con router, plan y usuario PPPoE, y sin IP;
 *      Editar Cliente lo abre con el plan y sin «Guardar y cargar a RB».
 *   4. En Planes, el modal «Cargar a RB» no ofrece PILOTO-AAA y dice por qué.
 *   5. En Editar Router: sin «WispHub» y el ciclo de facturación sin días dice
 *      «sin día configurado» (no «Se emite el sin día configurado»).
 *
 * AUTOCONTENIDO Y AISLADO, como inventario-filtros-columna.mjs: SQLite
 * desechable, siembra con tests/Browser/radius-alta-cliente.seed.php (se niega
 * a correr fuera de ese SQLite), administrador con contraseña ALEATORIA,
 * `php -S 127.0.0.1:<puerto>` y Edge/Chrome sin cabeza por DevTools (Node ≥ 22).
 *
 * Requiere el frontend compilado SIN las URL de producción:
 *   ASSET_URL= VITE_API_URL= node node_modules/vite/bin/vite.js build
 *
 * Variables (todas opcionales): BROWSER, PHP_BIN, OUT_DIR (por defecto
 * storage/app/e2e/radius-alta-cliente), WAIT_MS (por defecto 30000).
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
const OUT = env('OUT_DIR', join(ROOT, 'storage', 'app', 'e2e', 'radius-alta-cliente'))
const WAIT_MS = Number(env('WAIT_MS', 30000))
const APP_PORT = 5300 + Math.floor(Math.random() * 400)
const CDP_PORT = 9300 + Math.floor(Math.random() * 400)
const BASE = `http://127.0.0.1:${APP_PORT}`
mkdirSync(OUT, { recursive: true })

if (!existsSync(join(ROOT, 'public', 'build', 'manifest.json'))) {
  console.error('Falta public/build: corre antes «ASSET_URL= VITE_API_URL= npx vite build».')
  process.exit(2)
}

// ── Backend aislado ──────────────────────────────────────────────────────
const work = mkdtempSync(join(tmpdir(), 'ispwatch-radius-'))
const dbFile = join(work, 'e2e.sqlite')
writeFileSync(dbFile, '')
const ADMIN_USER = 'admin_radius'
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
  CACHE_DRIVER: 'file',
  CACHE_STORE: 'file',
  QUEUE_CONNECTION: 'sync',
  SANCTUM_STATEFUL_DOMAINS: `127.0.0.1:${APP_PORT}`,
  SESSION_DOMAIN: '',
  E2E_ADMIN_USER: ADMIN_USER,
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

console.log(`• SQLite desechable: ${dbFile}`)
php(['artisan', 'migrate', '--force', '--no-interaction'], 'migrate')
const seed = JSON.parse(php(['tests/Browser/radius-alta-cliente.seed.php'], 'siembra').trim().split('\n').pop())
console.log(`• Sembrado: PILOTO-AAA #${seed.piloto_id}, RB PPPOE #${seed.clasico_id}, plan #${seed.plan_id}`)

/** Lee del SQLite desechable lo que dejó la pantalla (una línea JSON). */
function leerBase(code) {
  const out = php(['artisan', 'tinker', '--no-interaction', `--execute=${code}`], 'lectura de la base')
  return JSON.parse(out.trim().split('\n').pop())
}

const server = spawn(PHP, ['-S', `127.0.0.1:${APP_PORT}`,
  join(ROOT, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
  { cwd: join(ROOT, 'public'), env: backendEnv, stdio: 'ignore' })

// ── CDP mínimo (el mismo de pago-repetido.mjs) ───────────────────────────
const profile = mkdtempSync(join(tmpdir(), 'ispwatch-edge-'))
const browser = spawn(BROWSER, [
  '--headless=new', `--remote-debugging-port=${CDP_PORT}`, `--user-data-dir=${profile}`,
  '--no-first-run', '--window-size=1366,900', 'about:blank',
], { stdio: 'ignore' })

const sleep = (ms) => new Promise(r => setTimeout(r, ms))
let ws, seq = 0
const pending = new Map()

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
const hasText = (t) => page((t) => document.body.innerText.includes(t), t)

async function go(path) {
  await send('Page.navigate', { url: BASE + path })
  await waitFor(() => document.readyState === 'complete' && !!document.querySelector('#app')?.children.length, [], `cargar ${path}`)
  await sleep(600)
}

async function shot(name) {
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

const clickText = (label) => page((label) => {
  const b = [...document.querySelectorAll('button, a')]
    .filter(e => e.offsetParent !== null)
    .find(e => e.innerText.trim() === label)
  if (!b) throw new Error(`No hay botón «${label}»`)
  if (b.disabled) throw new Error(`El botón «${label}» está deshabilitado`)
  b.click()
  return true
}, label)

/** ¿Hay un botón visible con exactamente ese texto? */
const hasButton = (label) => page((label) => [...document.querySelectorAll('button')]
  .filter(e => e.offsetParent !== null)
  .some(e => e.innerText.trim() === label), label)

// SearchableSelect teletransporta su lista a <body>.
const LIST = '.z-app-dropdown, .z-app-modal-dropdown'

async function choose(rootSel, optText, query = optText) {
  await page((sel) => {
    const b = document.querySelector(`${sel} button`)
    if (!b) throw new Error(`No hay desplegable ${sel}`)
    if (b.disabled) throw new Error(`El desplegable ${sel} está deshabilitado`)
    b.click()
    return true
  }, rootSel)
  await waitFor((l) => !!document.querySelector(l)?.querySelector('input'), [LIST], `lista de ${rootSel} abierta`)
  await page((l, q) => {
    const i = document.querySelector(l).querySelector('input')
    i.value = q
    i.dispatchEvent(new Event('input', { bubbles: true }))
    return true
  }, LIST, query)
  await waitFor((l, t) => {
    const items = [...document.querySelector(l).querySelectorAll('li[data-item-id]')]
    const li = items.find(x => x.innerText.includes(t))
    if (!li) return `sin «${t}» en: ${items.map(x => x.innerText.replace(/\s+/g, ' ')).join(' | ') || '(vacía)'}`
    li.click()
    return true
  }, [LIST, optText], `opción «${optText}» en ${rootSel}`)
  await waitFor((l) => !document.querySelector(l), [LIST], 'lista cerrada')
  await sleep(300)
}

/** Las opciones que ofrece un SearchableSelect (sin elegir ninguna). */
async function optionsFor(rootSel) {
  await page((sel) => { document.querySelector(`${sel} button`).click(); return true }, rootSel)
  await waitFor((l) => !!document.querySelector(l)?.querySelector('input'), [LIST], `lista de ${rootSel} abierta`)
  await sleep(300)
  const texts = await page((l) => [...document.querySelector(l).querySelectorAll('li[data-item-id]')].map(x => x.innerText.trim()), LIST)
  await page(() => { document.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })); return true })
  await waitFor((l) => !document.querySelector(l), [LIST], 'lista cerrada')
  return texts
}

const steps = []
async function step(name, fn) {
  process.stdout.write(`• ${name} … `)
  await fn()
  steps.push(name)
  console.log('ok')
}
const assert = (cond, msg) => { if (!cond) throw new Error(msg) }

const PLAN = 'PILOTO-AAA-5M'
const PLAN_QUEUE = '10 MEGAS RADIO'
let clienteId = null

let exitCode = 0
try {
  await waitServer()
  await connect()
  await send('Page.enable')
  await send('Runtime.enable')

  await step('entrar como el administrador de prueba', async () => {
    // El login vive en `/`; se entra por /dashboard y se espera el campo,
    // porque el servidor de pruebas atiende de a una petición.
    await send('Page.navigate', { url: BASE + '/dashboard' })
    await waitFor(() => !!document.querySelector('#email_tenant'), [], 'formulario de login')
    await fill('#email_tenant', ADMIN_USER)
    await fill('#password', ADMIN_PASS)
    await clickText('ENTRAR AL SISTEMA')
    await waitFor(() => location.pathname === '/dashboard', [], 'dashboard')
  })

  await step('con un router clásico (Control PPPOE) el alta sigue igual', async () => {
    await go('/customers/create')
    await waitText('Configuración del Servicio')
    await fill("input[placeholder='Ej: Juan']", 'Piloto')
    await fill("input[placeholder='Ej: Pérez']", 'Aaa Uno')
    await choose('[data-testid=customer-router]', 'RB PPPOE', 'RB')
    const planes = await optionsFor('[data-testid=customer-plan]')
    assert(planes.some(p => p.includes(PLAN)) && !planes.some(p => p.includes(PLAN_QUEUE)),
      `Planes del router clásico: ${planes.join(' | ')}`)
    await waitText('(requerido — el router usa Control PPPOE)')
    assert(await hasText('IP local del secret PPPoE'), 'Falta «IP local del secret PPPoE» en el router clásico.')
    assert(await hasButton('Guardar y cargar a RB'), 'Falta «Guardar y cargar a RB» en el router clásico.')
    await shot('01-router-clasico')
  })

  await step('con PILOTO-AAA (RADIUS) aparece el plan PPPoE y se piden las credenciales', async () => {
    await choose('[data-testid=customer-router]', 'PILOTO-AAA', 'PILOTO')
    const planes = await optionsFor('[data-testid=customer-plan]')
    assert(planes.some(p => p.includes(PLAN)), `El plan PPPoE no aparece en PILOTO-AAA: ${planes.join(' | ') || '(vacío)'}`)
    assert(!planes.some(p => p.includes(PLAN_QUEUE)), `PILOTO-AAA ofrece un plan Queue: ${planes.join(' | ')}`)
    await waitText('(requerido — el router usa RADIUS)')
    await waitText('ISPWatch no escribe')
    const usuario = await page(() => document.querySelector("input[placeholder='juan.perez']")?.value)
    assert(usuario === 'piloto.aaauno', `El usuario PPPoE no se autocompletó: «${usuario}»`)
    assert(!(await hasText('IP local del secret PPPoE')), 'En RADIUS no debe pedirse la IP local del secret.')
    assert(!(await hasText('no tiene rangos IP configurados')), 'En RADIUS sobra el aviso de rangos IP.')
    assert(!(await hasText('no tiene habilitado el')), 'Aparece el aviso «router sin Control PPPOE».')
    assert(!(await hasButton('Guardar y cargar a RB')), 'En RADIUS no debe ofrecerse «Guardar y cargar a RB».')
    assert(await hasText('Opcional'), 'La IP debía marcarse como opcional en RADIUS.')
    await shot('02-piloto-aaa')
  })

  await step('Guardar crea el cliente con router, plan y usuario PPPoE, sin IP', async () => {
    await choose('[data-testid=customer-plan]', PLAN, 'PILOTO')
    await fill("input[placeholder='ejemplo@empresa.com']", 'piloto.aaa@example.com')
    await fill("input[type=password][required]", 'clave-e2e-123')
    await fill("input[placeholder='Ej: 1234567890']", '900000001')
    await fill("input[placeholder='Contraseña del servicio PPPoE']", 'pppoe-e2e-1')
    await shot('03-antes-de-guardar')
    await clickText('Guardar')
    await waitFor(() => location.pathname === '/customers', [], 'vuelta a la lista de clientes')
    const fila = leerBase(
      "echo json_encode(DB::table('customer_profile')->where('pppoe_username','piloto.aaauno')"
      + "->first(['user_id','router_id','service_id','ip_user','pppoe_username']));")
    assert(fila, 'No se creó el cliente.')
    clienteId = fila.user_id
    assert(fila.router_id === seed.piloto_id, `router_id ${fila.router_id}, esperaba ${seed.piloto_id}`)
    assert(fila.service_id === seed.plan_id, `service_id ${fila.service_id}, esperaba ${seed.plan_id}`)
    assert(fila.ip_user === null || fila.ip_user === '', `ip_user debía quedar vacía: ${fila.ip_user}`)
  })

  await step('Editar Cliente conserva el plan PPPoE en PILOTO-AAA y tampoco ofrece «cargar a RB»', async () => {
    await go(`/customers/${clienteId}/edit`)
    await waitFor((p) => document.querySelector('[data-testid=customer-plan] button')?.innerText.includes(p)
      || [...document.querySelectorAll('button')].some(b => b.innerText.trim() === p), [PLAN], 'plan del cliente cargado')
    await waitText('(requerido — el router usa RADIUS)')
    const usuario = await page(() => document.querySelector("input[placeholder='juan.perez']")?.value)
    assert(usuario === 'piloto.aaauno', `Editar no trae el usuario PPPoE: «${usuario}»`)
    assert(!(await hasText('IP local del secret PPPoE')), 'En RADIUS no debe pedirse la IP local del secret.')
    assert(!(await hasText('no tiene habilitado el')), 'Aparece el aviso «router sin Control PPPOE».')
    assert(!(await hasButton('Guardar y cargar a RB')), 'En RADIUS no debe ofrecerse «Guardar y cargar a RB».')
    await shot('04-editar-cliente')
  })

  await step('en Planes, «Cargar a RB» no ofrece PILOTO-AAA y dice por qué', async () => {
    await go('/planes')
    await clickText('Planes PPPoE')
    await waitText(PLAN)
    await page(() => {
      const b = [...document.querySelectorAll('button[title="Cargar a RB"]')].find(e => e.offsetParent !== null)
      if (!b) throw new Error('No hay botón «Cargar a RB» en la fila del plan')
      b.click()
      return true
    })
    await waitFor(() => [...document.querySelectorAll('select option')].some(o => o.textContent.includes('RB PPPOE')),
      [], 'routers del modal')
    const opciones = await page(() => [...document.querySelectorAll('select option')].map(o => o.textContent.trim()))
    assert(!opciones.some(o => o.includes('PILOTO-AAA')), `El modal ofrece PILOTO-AAA: ${opciones.join(' | ')}`)
    await waitText('No aparecen PILOTO-AAA')
    await shot('05-modal-cargar-a-rb')
  })

  await step('Editar Router: sin «WispHub» y el ciclo sin días dice «sin día configurado»', async () => {
    await go(`/routers/${seed.piloto_id}/edit`)
    await waitText('Facturación del Router')
    // Esperar los datos del router, no sólo el esqueleto del formulario: sin
    // esto la captura salía con el formulario vacío y RADIUS apagado.
    await waitFor(() => [...document.querySelectorAll('input')].some(i => i.value === 'PILOTO-AAA'),
      [], 'nombre del router cargado')
    await waitFor(() => {
      // Desde el rótulo «RADIUS (AAA)» se sube hasta la tarjeta que tiene el interruptor.
      let el = [...document.querySelectorAll('div')].find(d => d.children.length === 0 && d.innerText.trim() === 'RADIUS (AAA)')
      while (el && !el.querySelector('input[type=checkbox]')) el = el.parentElement
      return !!el?.querySelector('input[type=checkbox]')?.checked
    }, [], 'RADIUS encendido en PILOTO-AAA')
    assert(!(await hasText('WispHub')), 'Editar Router todavía menciona «WispHub».')
    await waitText('agregar las IP de tus servidores')
    const activa = await page(() => {
      const rotulo = [...document.querySelectorAll('span')].find(s => s.innerText.trim() === 'Facturación del Router')
      const i = rotulo?.parentElement?.querySelector('input[type=checkbox]')
      if (!i) throw new Error('No encontré el interruptor de facturación')
      if (!i.checked) i.click()
      return true
    })
    assert(activa, 'No se pudo activar la facturación.')
    await waitText('Así queda el ciclo')
    assert(!(await hasText('el sin día')), 'El resumen todavía dice «el sin día configurado».')
    await waitText('Emisión: sin día configurado')
    await waitText('Corte: sin día configurado')
    await shot('06-ciclo-sin-dias')
  })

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
