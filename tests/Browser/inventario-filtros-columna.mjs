#!/usr/bin/env node
/**
 * Recorrido de navegador de los filtros por columna de Inventario (§ 147).
 *
 * En «Equipos y existencias» cada columna de la tabla tiene su propia caja:
 *   1. Serial / MAC sin mayúsculas encuentra un solo equipo, y la tarjeta
 *      «Coinciden» cuenta 1.
 *   2. Un pedazo del serial («00239DF8») trae el par mal cargado de Chaguaní:
 *      VSOL00239DF8 en bodega y VISOL00239DF8 asignado; «bodega» en Dónde está
 *      deja solo el de bodega (las cajas se combinan).
 *   3. La MAC con o sin dos puntos entra por la misma caja.
 *   4. Dispositivo + Proveedor se combinan; ID es exacto.
 *   5. Precisión: «carlos» en la barra general trae el equipo de Carlos; en
 *      Serial / MAC no trae nada, y «Limpiar filtros» borra también las cajas.
 *   6. A 390 px las cajas van plegadas en «Filtrar por columna».
 *
 * AUTOCONTENIDO Y AISLADO, como rescate-facturacion.mjs: SQLite desechable,
 * siembra con tests/Browser/inventario-filtros-columna.seed.php (se niega a
 * correr fuera de ese SQLite), administrador con contraseña ALEATORIA,
 * `php -S 127.0.0.1:<puerto>` y Edge/Chrome sin cabeza por DevTools (Node ≥ 22).
 * No modifica nada: solo lee y filtra.
 *
 * Requiere el frontend compilado SIN las URL de producción:
 *   ASSET_URL= VITE_API_URL= node node_modules/vite/bin/vite.js build
 *
 * Variables (todas opcionales): BROWSER, PHP_BIN, OUT_DIR (por defecto
 * storage/app/e2e/inventario-filtros-columna), WAIT_MS (por defecto 30000).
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
const OUT = env('OUT_DIR', join(ROOT, 'storage', 'app', 'e2e', 'inventario-filtros-columna'))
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
const work = mkdtempSync(join(tmpdir(), 'ispwatch-filtros-'))
const dbFile = join(work, 'e2e.sqlite')
writeFileSync(dbFile, '')
const ADMIN_USER = 'admin_filtros'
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
const seed = JSON.parse(php(['tests/Browser/inventario-filtros-columna.seed.php'], 'siembra').trim().split('\n').pop())
console.log(`• Sembrado: ${seed.total} equipos`)

const server = spawn(PHP, ['-S', `127.0.0.1:${APP_PORT}`,
  join(ROOT, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
  { cwd: join(ROOT, 'public'), env: backendEnv, stdio: 'ignore' })

// ── CDP mínimo (el mismo de pago-repetido.mjs) ───────────────────────────
const profile = mkdtempSync(join(tmpdir(), 'ispwatch-edge-'))
const browser = spawn(BROWSER, [
  '--headless=new', `--remote-debugging-port=${CDP_PORT}`, `--user-data-dir=${profile}`,
  '--no-first-run', '--window-size=1280,900', 'about:blank',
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


const col = (key, value) => fill(`[data-testid="column-filter-${key}"]`, value)

/** Los seriales de la tabla de escritorio, en orden. */
const seriales = () => page(() => [...document.querySelectorAll('table tbody tr')]
  .map(tr => tr.querySelectorAll('td')[2]?.querySelector('div > div')?.innerText.trim())
  .filter(Boolean))


async function esperaCuenta(n, what) {
  await waitFor((n) => document.querySelector('[data-testid="status-count-all"]')?.innerText.trim() === String(n),
    [n], `${what}: la tarjeta debía decir ${n}`)
}

const mismos = (a, b) => JSON.stringify([...a].sort()) === JSON.stringify([...b].sort())

const steps = []
async function step(name, fn) {
  process.stdout.write(`• ${name} … `)
  await fn()
  steps.push(name)
  console.log('ok')
}
const assert = (cond, msg) => { if (!cond) throw new Error(msg) }

let exitCode = 0
try {
  await waitServer()
  await connect()
  await send('Page.enable')
  await send('Runtime.enable')

  await step('entrar como el administrador de prueba', async () => {
    await go('/')
    await fill('#email_tenant', ADMIN_USER)
    await fill('#password', ADMIN_PASS)
    await clickText('ENTRAR AL SISTEMA')
    await waitFor(() => location.pathname === '/dashboard', [], 'dashboard')
  })

  await step('Equipos y existencias muestra una caja por columna', async () => {
    await go('/inventory')
    await esperaCuenta(seed.total, 'inventario completo')
    const cajas = await page(() => [...document.querySelectorAll('[data-testid="column-filters"] input')].map(i => i.dataset.testid))
    assert(mismos(cajas, ['column-filter-id', 'column-filter-device', 'column-filter-serial', 'column-filter-provider', 'column-filter-where']),
      `Cajas inesperadas: ${cajas}`)
    await shot('01-cajas-por-columna')
  })

  await step('Serial / MAC sin mayúsculas encuentra un solo equipo', async () => {
    await col('serial', 'vsol0023ab18')
    await esperaCuenta(1, 'serial exacto')
    const s = await seriales()
    assert(mismos(s, ['VSOL0023AB18']), `Filas: ${s}`)
    await shot('02-un-serial')
  })

  await step('un pedazo del serial trae el par mal cargado, y «bodega» deja el de bodega', async () => {
    await col('serial', '00239DF8')
    await esperaCuenta(2, 'pedazo del serial')
    let s = await seriales()
    assert(mismos(s, ['VSOL00239DF8', 'VISOL00239DF8']), `Filas: ${s}`)
    await shot('03-el-par-repetido')
    await col('where', 'bodega')
    await esperaCuenta(1, 'serial + dónde está')
    s = await seriales()
    assert(mismos(s, ['VSOL00239DF8']), `Filas: ${s}`)
    await shot('04-combinado-con-donde-esta')
  })

  await step('«Limpiar columnas» devuelve todo', async () => {
    await clickText('Limpiar columnas')
    await esperaCuenta(seed.total, 'tras limpiar columnas')
  })

  await step('la MAC entra por la misma caja, con o sin dos puntos', async () => {
    await col('serial', 'AA:BB:CC')
    await esperaCuenta(1, 'MAC con dos puntos')
    assert(mismos(await seriales(), ['VSOL0023A4F4']), 'La MAC no trajo su equipo.')
    await col('serial', 'aabbcc0023a1')
    await esperaCuenta(1, 'MAC sin separadores')
    await col('serial', '')
  })

  await step('Dispositivo y Proveedor se combinan; ID es exacto', async () => {
    await col('device', 'onu')
    await esperaCuenta(3, 'solo ONU')
    await col('provider', 'andinas')
    await esperaCuenta(2, 'ONU de REDES ANDINAS')
    assert(mismos(await seriales(), ['VSOL00755BC9', 'VSOL00755E71']), 'Dispositivo + proveedor no se combinaron.')
    await clickText('Limpiar columnas')
    await col('id', `#${seed.id_con_mac}`)
    await esperaCuenta(1, 'ID exacto')
    assert(mismos(await seriales(), ['VSOL0023A4F4']), 'El ID no trajo su equipo.')
    await clickText('Limpiar columnas')
  })

  await step('precisión: «carlos» en la barra general sí, en Serial / MAC no', async () => {
    await fill('[data-testid="inventory-search"]', 'carlos')
    await esperaCuenta(1, 'barra general')
    assert(mismos(await seriales(), ['VISOL00239DF8']), 'La barra general no trajo el equipo de Carlos.')
    await fill('[data-testid="inventory-search"]', '')
    await col('serial', 'carlos')
    await esperaCuenta(0, 'carlos en Serial / MAC')
    await waitText('Ningún equipo coincide con los filtros')
    await shot('05-sin-coincidencias')
    await clickText('Limpiar filtros')
    await esperaCuenta(seed.total, 'tras «Limpiar filtros»')
    const vacias = await page(() => [...document.querySelectorAll('[data-testid="column-filters"] input')].every(i => i.value === ''))
    assert(vacias, '«Limpiar filtros» dejó texto en las cajas por columna.')
  })

  await step('a 390 px las cajas van plegadas y filtran igual', async () => {
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 2, mobile: true })
    await sleep(500)
    const plegado = await page(() => !document.querySelector('[data-testid="column-filters-mobile"]'))
    assert(plegado, 'En celular las cajas debían empezar plegadas.')
    await page(() => { document.querySelector('[data-testid="column-filters-toggle"]').click(); return true })
    await waitFor(() => !!document.querySelector('[data-testid="column-filters-mobile"]'), [], 'cajas desplegadas')
    await page(() => {
      const input = document.querySelectorAll('[data-testid="column-filters-mobile"] input')[2]
      input.value = 'vsol0023a8bc'
      input.dispatchEvent(new Event('input', { bubbles: true }))
      return true
    })
    await esperaCuenta(1, 'serial desde el celular')
    const ancho = await page(() => document.documentElement.scrollWidth <= window.innerWidth + 1)
    assert(ancho, 'A 390 px la página se desborda a lo ancho.')
    await shot('06-celular')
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
