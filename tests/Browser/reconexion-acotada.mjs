#!/usr/bin/env node
/**
 * Recorrido de navegador de la reconexión acotada (KAN-128 · parte B).
 *
 *   1. Un cliente cortado paga mientras el CORE y su router están MUDOS. La
 *      pantalla contesta en menos de 25 s: «Pago registrado · Reconexión en curso».
 *   2. «Consultar estado» no vuelve a hablar con el router.
 *   3. El router vuelve; corre billing:reconcile-reconnections (sin --force, a
 *      la hora que dejó programada el pago) y la MISMA pantalla, sin recargar,
 *      pasa a reactivado.
 *   4. Listado, ficha y panel de failover muestran «Reconexión pendiente» y la
 *      agotada; /health la reporta como alerta.
 *
 * Autocontenido: SQLite desechable, administrador con contraseña aleatoria,
 * `php -S 127.0.0.1` y, en este mismo proceso, un simulador que habla el
 * protocolo API de RouterOS. NINGUNA conexión sale del equipo: las variables
 * MIKROTIK_* del backend apuntan todas a 127.0.0.1. No usa credenciales reales.
 *
 * Tarda unos tres minutos: los 18 s del pago y los 2 min hasta el reintento son
 * los de verdad.
 *
 * Requiere el frontend compilado SIN las URL de producción:
 *   ASSET_URL= VITE_API_URL= npx vite build
 *
 * Variables (todas opcionales):
 *   BROWSER   ruta de msedge/chrome (por defecto Edge en Windows)
 *   OUT_DIR   capturas (por defecto storage/app/e2e/reconexion-acotada)
 *   WAIT_MS   espera por paso (por defecto 30000: `php -S` es de un hilo)
 */
import { spawn, spawnSync } from 'node:child_process'
import { mkdtempSync, writeFileSync, mkdirSync, existsSync } from 'node:fs'
import { createServer } from 'node:net'
import { randomBytes } from 'node:crypto'
import { tmpdir } from 'node:os'
import { join, dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..')
const env = (k, d) => process.env[k] ?? d
const BROWSER = env('BROWSER', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe')
const OUT = env('OUT_DIR', join(ROOT, 'storage', 'app', 'e2e', 'reconexion-acotada'))
const WAIT_MS = Number(env('WAIT_MS', 30000))
const APP_PORT = 5300 + Math.floor(Math.random() * 400)
const CDP_PORT = 9300 + Math.floor(Math.random() * 400)
const BASE = `http://127.0.0.1:${APP_PORT}`
const LIMITE_MS = 25_000 // lo que promete la tarjeta
mkdirSync(OUT, { recursive: true })

if (!existsSync(join(ROOT, 'public', 'build', 'manifest.json'))) {
  console.error('Falta public/build: corre antes «ASSET_URL= VITE_API_URL= npx vite build».')
  process.exit(2)
}

const sleep = (ms) => new Promise(r => setTimeout(r, ms))

// ── Simulador de RouterOS ────────────────────────────────────────────────
// `mudo`: acepta la conexión y no contesta nunca. Si no, habla lo justo del
// protocolo API (palabras con longitud delante, frase terminada en palabra vacía).
const sim = { mudo: true, sesiones: 0, vivas: 0, maxVivas: 0, removidas: 0 }

const word = (w) => {
  const b = Buffer.from(w)
  return Buffer.concat([b.length < 0x80 ? Buffer.from([b.length]) : Buffer.from([0x80 | (b.length >> 8), b.length & 0xff]), b])
}
const sentence = (...ws) => Buffer.concat([...ws.map(word), Buffer.from([0])])

function responder(socket, [cmd]) {
  if (cmd === '/ip/firewall/address-list/print' && sim.removidas === 0) {
    socket.write(sentence('!re', '=.id=*1', '=address=10.77.0.5'))
  }
  if (cmd === '/ip/firewall/address-list/remove') sim.removidas++
  socket.write(sentence('!done'))
}

const routerSim = createServer((socket) => {
  sim.sesiones++
  sim.maxVivas = Math.max(sim.maxVivas, ++sim.vivas)
  socket.on('close', () => sim.vivas--)
  socket.on('error', () => {})

  let buf = Buffer.alloc(0)
  let frase = []
  socket.on('data', (d) => {
    if (sim.mudo) return
    buf = Buffer.concat([buf, d])
    while (buf.length) {
      const largo = buf[0] < 0x80
      const len = largo ? buf[0] : ((buf[0] & 0x3f) << 8) + buf[1]
      const head = largo ? 1 : 2
      if (buf.length < head + len) return
      const w = buf.subarray(head, head + len).toString()
      buf = buf.subarray(head + len)
      if (w !== '') { frase.push(w); continue }
      if (frase.length) responder(socket, frase)
      frase = []
    }
  })
})

/** El CORE: siempre mudo, por la API y por SSH. */
const coreSim = createServer((socket) => { socket.on('error', () => {}) })

const escuchar = (s) => new Promise(r => s.listen(0, '127.0.0.1', () => r(s.address().port)))
const ROUTER_PORT = await escuchar(routerSim)
const CORE_PORT = await escuchar(coreSim)

// ── Backend aislado ──────────────────────────────────────────────────────
const work = mkdtempSync(join(tmpdir(), 'ispwatch-reconexion-'))
const dbFile = join(work, 'e2e.sqlite')
writeFileSync(dbFile, '')
const ADMIN_USER = 'admin_reconexion'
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
  MAIL_MAILER: 'array',
  SANCTUM_STATEFUL_DOMAINS: `127.0.0.1:${APP_PORT}`,
  SESSION_DOMAIN: '',
  // Todo lo de MikroTik, a este proceso. Nada puede salir hacia el CORE real.
  MIKROTIK_USE_CORE_TUNNEL: 'false',
  MIKROTIK_CORE_API_HOST: '127.0.0.1',
  MIKROTIK_CORE_API_PORT: String(CORE_PORT),
  MIKROTIK_CORE_API_USER: 'e2e',
  MIKROTIK_CORE_API_PASS: 'e2e',
  MIKROTIK_CORE_SSH_HOST: '127.0.0.1',
  MIKROTIK_CORE_SSH_PORT: String(CORE_PORT),
  MIKROTIK_CORE_SSH_USER: 'e2e',
  MIKROTIK_CORE_SSH_PASS: 'e2e',
  E2E_ADMIN_USER: ADMIN_USER,
  E2E_ADMIN_PASS: ADMIN_PASS,
  E2E_ROUTER_PORT: String(ROUTER_PORT),
}

// En Windows, el `php` de Herd es un .bat que spawn no lanza sin shell: se
// resuelve una vez el ejecutable real (o PHP_BIN si se da).
const PHP = env('PHP_BIN', spawnSync('php -r "echo PHP_BINARY;"', { shell: true, encoding: 'utf8' }).stdout?.trim())
if (!PHP || !existsSync(PHP)) {
  console.error('No encontré el ejecutable de PHP; pásalo en PHP_BIN.')
  process.exit(2)
}

// Asíncrono a propósito: con spawnSync este proceso se congelaría y el
// simulador no podría contestarle al comando que lo está llamando.
function php(args, what) {
  return new Promise((res, rej) => {
    const p = spawn(PHP, ['-d', 'memory_limit=-1', ...args], { cwd: ROOT, env: backendEnv })
    let out = ''
    let err = ''
    p.stdout.on('data', d => { out += d })
    p.stderr.on('data', d => { err += d })
    p.on('error', rej)
    p.on('close', code => code === 0 ? res(out) : rej(new Error(`${what} falló (${code}):\n${out}\n${err}`)))
  })
}

console.log('• preparar la base desechable')
await php(['artisan', 'migrate', '--force', '--no-interaction'], 'migrate')
const seed = JSON.parse((await php(['tests/Browser/reconexion-acotada.seed.php'], 'la siembra')).trim().split('\n').pop())

const server = spawn(PHP,
  ['-d', 'memory_limit=-1', '-S', `127.0.0.1:${APP_PORT}`,
    join(ROOT, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
  { cwd: join(ROOT, 'public'), env: backendEnv, stdio: 'ignore' })

// ── CDP mínimo (el mismo de rescate-facturacion.mjs) ─────────────────────
const profile = mkdtempSync(join(tmpdir(), 'ispwatch-edge-'))
const browser = spawn(BROWSER, [
  '--headless=new', `--remote-debugging-port=${CDP_PORT}`, `--user-data-dir=${profile}`,
  '--no-first-run', '--window-size=1400,950', 'about:blank',
], { stdio: 'ignore' })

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

const waitText = (t, timeout) => waitFor((t) => document.body.innerText.includes(t), [t], `texto «${t}»`, timeout)

async function go(path) {
  await send('Page.navigate', { url: BASE + path })
  await waitFor(() => document.readyState === 'complete' && !!document.querySelector('#app')?.children.length, [], `cargar ${path}`)
  await sleep(600)
}

async function shot(name) {
  const { data } = await send('Page.captureScreenshot', { format: 'png' })
  writeFileSync(join(OUT, `${name}.png`), Buffer.from(data, 'base64'))
}

const ver = (sel) => page((sel) => { document.querySelector(sel)?.scrollIntoView({ block: 'center' }); return true }, sel)

const fill = (sel, value) => page((sel, value) => {
  const el = document.querySelector(sel)
  if (!el) throw new Error(`No existe ${sel}`)
  el.value = value
  el.dispatchEvent(new Event('input', { bubbles: true }))
  el.dispatchEvent(new Event('change', { bubbles: true }))
  return true
}, sel, String(value))

const click = (sel) => page((sel) => {
  const b = document.querySelector(sel)
  if (!b) throw new Error(`No existe ${sel}`)
  if (b.disabled) throw new Error(`${sel} está deshabilitado`)
  b.click()
  return true
}, sel)

const clickText = (label) => page((label) => {
  const b = [...document.querySelectorAll('button, a')]
    .filter(e => e.offsetParent !== null)
    .find(e => e.innerText.trim() === label)
  if (!b) throw new Error(`No hay botón «${label}»`)
  b.click()
  return true
}, label)

const LIST = '.z-app-dropdown, .z-app-modal-dropdown'
async function choose(rootSel, optText) {
  await waitFor((s) => !!document.querySelector(`${s} button`), [rootSel], rootSel)
  await click(`${rootSel} button`)
  await waitFor((l) => !!document.querySelector(l)?.querySelector('input'), [LIST], `lista de ${rootSel}`)
  await page((l, q) => {
    const i = document.querySelector(l).querySelector('input')
    i.value = q
    i.dispatchEvent(new Event('input', { bubbles: true }))
    return true
  }, LIST, optText)
  await waitFor((l, t) => {
    const li = [...document.querySelector(l).querySelectorAll('li[data-item-id]')].find(x => x.innerText.includes(t))
    if (!li) return 'sin la opción'
    li.click()
    return true
  }, [LIST, optText], `opción «${optText}»`)
}

const api = (path) => page(async (path) => {
  const r = await fetch(path, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
  return await r.json()
}, path)

/** Texto de la etiqueta de estado en la fila de un cliente del listado. */
const estadoEnListado = (apellido) => page((apellido) => {
  const fila = [...document.querySelectorAll('tbody tr')].find(tr => tr.innerText.includes(apellido))
  return fila ? [...fila.querySelectorAll('span.rounded-full')].map(s => s.innerText.trim()).join(' | ') : null
}, apellido)

let paso = 0
async function step(name, fn) {
  process.stdout.write(`• ${name} … `)
  await fn()
  paso++
  console.log('ok')
}
const assert = (cond, msg) => { if (!cond) throw new Error(msg) }

let exitCode = 0
try {
  await waitServer()
  await connect()
  await send('Page.enable')
  await send('Runtime.enable')
  await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false })

  let programada

  await step('entrar como el administrador de prueba', async () => {
    await go('/')
    await fill('#email_tenant', ADMIN_USER)
    await fill('#password', ADMIN_PASS)
    await clickText('ENTRAR AL SISTEMA')
    await waitFor(() => location.pathname === '/dashboard', [], 'dashboard')
  })

  await step('pagar un cliente cortado con el CORE y el router mudos', async () => {
    await go('/billing/payments/new')
    await choose('[data-testid=payment-customer]', 'Marta Cortada')
    await waitText('Este cliente está SUSPENDIDO')
    await fill('[data-testid=payment-amount]', 25000)
    await fill('[data-testid=payment-reference]', 'E2E-RECONEXION')
    await shot('01-cliente-cortado-antes-de-pagar')

    const t0 = Date.now()
    await click('[data-testid=payment-submit]')
    await waitText('Pago registrado · Reconexión en curso', LIMITE_MS + 20_000)
    const ms = Date.now() - t0

    console.log(`\n    la pantalla contestó en ${(ms / 1000).toFixed(1)} s`)
    assert(ms < LIMITE_MS, `Tardó ${ms} ms: más de los 25 s prometidos.`)
    assert(sim.sesiones === 1, `Se abrieron ${sim.sesiones} sesiones contra el router; debía ser 1.`)
    await ver('[data-testid=payment-success]')
    await sleep(400)
    await shot('02-pago-registrado-reconexion-en-curso')
  })

  await step('«Consultar estado» no abre otra sesión contra el router', async () => {
    await click('[data-testid=payment-reconnection-check]')
    await sleep(2500)
    await waitText('Pago registrado · Reconexión en curso')
    assert(sim.sesiones === 1, `Consultar abrió otra sesión (${sim.sesiones}).`)

    const pagos = await api(`/api/billing/payments?customer_id=${seed.cortado_id}`)
    assert((pagos.total ?? pagos.data.length) === 1, 'Debía haber un solo pago.')

    const marta = (await api('/api/customers')).find(c => c.user_id === seed.cortado_id)
    assert(marta.status && marta.reconnection?.in_progress, 'El cliente debía figurar activo con la reconexión en curso.')

    programada = new Date((await api(`/api/billing/payments/${pagos.data[0].id}/reconnection`)).next_check_at).getTime()
    assert(programada > Date.now(), 'No quedó programado el reintento.')
  })

  await step('el router vuelve y el reconciliador termina la reconexión', async () => {
    sim.mudo = false
    await sleep(Math.max(0, programada - Date.now()) + 1500)
    const out = await php(['artisan', 'billing:reconcile-reconnections', `--router=${seed.router_id}`], 'el reconciliador')
    assert(sim.removidas === 1, `El router no recibió la orden de quitar el corte:\n${out}`)
    assert(sim.maxVivas === 1, `Hubo ${sim.maxVivas} sesiones a la vez contra el router.`)
  })

  await step('la misma pantalla, sin recargar, pasa a reactivado', async () => {
    // Puede haberse enterado sola (consulta cada 20 s); si no, se pulsa.
    await page(() => { document.querySelector('[data-testid=payment-reconnection-check]')?.click(); return true })
    await waitFor(() => {
      const t = document.body.innerText
      return !t.includes('Reconexión en curso') && t.includes('Pago Registrado')
    }, [], 'pantalla reactivada')
    const panel = await page(() => document.querySelector('[data-testid=payment-reconnection]').innerText)
    console.log(`\n    «${panel.trim()}»`)
    await ver('[data-testid=payment-success]')
    await sleep(400)
    await shot('03-reactivado-sin-recargar')
  })

  await step('listado: «Reconexión pendiente» en vez de un «Activo» limpio', async () => {
    await go('/customers')
    await waitText('Al Día')
    const estados = {
      marta: await estadoEnListado('Cortada'), pedro: await estadoEnListado('En Curso'),
      rosa: await estadoEnListado('Agotada'), luis: await estadoEnListado('Al Día'),
    }
    console.log('\n   ', JSON.stringify(estados))
    assert(estados.pedro.includes('Reconexión pendiente') && estados.rosa.includes('Reconexión pendiente'), 'Falta el aviso en el listado.')
    assert(estados.marta.includes('Activo') && estados.luis.includes('Activo'), 'Los que están bien debían decir Activo.')
    await shot('04-listado')
  })

  await step('ficha: en curso y agotada', async () => {
    for (const [id, nombre, texto] of [
      [seed.en_curso_id, '05-ficha-en-curso', 'Reconexión pendiente'],
      [seed.agotado_id, '06-ficha-agotada', 'se agotaron los reintentos automáticos'],
    ]) {
      await go(`/customers/${id}/edit`)
      await waitFor((t) => (document.querySelector('[data-testid=customer-reconnection]')?.innerText ?? '').includes(t), [texto], `aviso «${texto}»`)
      await ver('[data-testid=customer-reconnection]')
      await sleep(300)
      await shot(nombre)
    }
    await clickText('Facturación')
    await waitText('Se agotaron los reintentos automáticos')
    await sleep(400)
    await shot('07-ficha-facturacion-agotada')
  })

  await step('failover: la agotada aparece en Acciones masivas', async () => {
    await go('/mass-actions')
    await waitText('1 cliente(s) pagaron y siguen sin reconectar.')
    await clickText('Ver reconexiones')
    await waitText('Rosa Agotada')
    await ver('[data-testid=failover-reconnections]')
    await sleep(500)
    await shot('08-failover')
  })

  await step('/health la reporta como alerta, sin darse por caído', async () => {
    const salud = await api('/health')
    assert(salud.alerts.includes('reconnections'), 'Falta la alerta.')
    assert(!salud.failing.includes('reconnections'), 'No debía tumbar /health.')
    assert(salud.checks.reconnections.needs_manual === 1, 'El número no cuadra.')
  })

  console.log(`\nRecorrido completo (${paso} pasos). Capturas en ${OUT}`)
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
