#!/usr/bin/env node
/**
 * Recorrido de navegador del rescate R1 de facturación (KAN-129 · P-103).
 *
 * La cartera de una orden de instalación con un abono previo en Facturación:
 *   1. La orden cobró $40.000 en la cartera y Facturación abonó $30.000 por la
 *      vía idempotente de KAN-128. El abono parcial cerró la factura y mandó
 *      los $30.000 que faltaban a la mensualidad.
 *   2. Subir «Valor recibido» a $50.000 → la pantalla lo rechaza bajo el campo
 *      con el máximo permitido («hasta $40.000, no $50.000») y la orden no
 *      cambia en el servidor.
 *   3. Volver a $40.000 (lo que le falta a la cartera) → guarda.
 *
 * AUTOCONTENIDO Y AISLADO. No usa .env ni ninguna base real:
 *   - crea un SQLite desechable en el temporal del sistema y lo migra;
 *   - siembra con tests/Browser/rescate-facturacion.seed.php un tenant, un
 *     administrador de prueba con contraseña ALEATORIA generada aquí y la orden;
 *   - levanta `php -S 127.0.0.1:<puerto>` con APP_ENV=testing;
 *   - maneja Edge/Chrome sin cabeza por el protocolo DevTools (Node ≥ 22).
 *
 * Requiere el frontend compilado SIN las URL de producción:
 *   ASSET_URL= VITE_API_URL= npx vite build
 *
 * Variables (todas opcionales):
 *   BROWSER   ruta de msedge/chrome (por defecto Edge en Windows)
 *   OUT_DIR   capturas (por defecto storage/app/e2e/rescate-facturacion)
 *   WAIT_MS   espera por paso (por defecto 30000: `php -S` es de un hilo)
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
const OUT = env('OUT_DIR', join(ROOT, 'storage', 'app', 'e2e', 'rescate-facturacion'))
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
const work = mkdtempSync(join(tmpdir(), 'ispwatch-rescate-'))
const dbFile = join(work, 'e2e.sqlite')
writeFileSync(dbFile, '')
const ADMIN_USER = 'admin_rescate'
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
const seed = JSON.parse(php(['tests/Browser/rescate-facturacion.seed.php'], 'siembra').trim().split('\n').pop())
console.log(`• Sembrado: orden ${seed.installation_id}, factura #${seed.invoice_number}, abono ${seed.abono_id}`)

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

/** El input de «Valor recibido» de la cartera (por su etiqueta). */
const RECIBIDO = 'input[data-e2e="valor-recibido"]'
const marcarRecibido = () => page(() => {
  const label = [...document.querySelectorAll('label')].find(l => l.innerText.trim().toLowerCase() === 'valor recibido')
  const input = label?.parentElement?.querySelector('input')
  if (!input) throw new Error('No encontré el campo «Valor recibido».')
  input.setAttribute('data-e2e', 'valor-recibido')
  input.scrollIntoView({ block: 'center' })
  return true
})

/** El error que la pantalla muestra bajo «Valor recibido», o null. */
const errorRecibido = () => page(() => {
  const input = document.querySelector('input[data-e2e="valor-recibido"]')
  const p = input?.parentElement?.querySelector('p.text-red-500')
  return p ? p.innerText.trim() : null
})

/** La orden según el servidor, desde la misma sesión de cookie. */
const ordenServidor = (id) => page(async (id) => {
  const r = await fetch(`/api/installations/${id}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
  if (!r.ok) throw new Error(`GET orden → ${r.status}`)
  const j = await r.json()
  return j.data ?? j
}, id)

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

  await step('abrir la cartera de la orden con abono previo en Facturación', async () => {
    await go(`/installations/${seed.installation_id}`)
    await waitText('Guardar cartera')
    await marcarRecibido()
    const v = await page((s) => document.querySelector(s).value, RECIBIDO)
    assert(Number(v) === 40000, `«Valor recibido» debía cargar 40000, cargó ${v}`)
    await shot('01-cartera-con-abono-previo')
  })

  await step('subir lo recibido a $50.000 → rechazo con el máximo bajo el campo', async () => {
    await fill(RECIBIDO, 50000)
    await clickText('Guardar cartera')
    await waitFor(() => {
      const input = document.querySelector('input[data-e2e="valor-recibido"]')
      return !!input?.parentElement?.querySelector('p.text-red-500')
    }, [], 'error bajo «Valor recibido»')
    const msg = await errorRecibido()
    console.log(`\n    mensaje: «${msg}»`)
    assert(msg.includes(`#${seed.invoice_number}`), 'El mensaje no nombra la factura.')
    assert(msg.includes('ya tiene abonos registrados en Facturación'), 'El mensaje no dice por qué.')
    assert(msg.includes('hasta $40.000, no $50.000'), 'El mensaje no da el máximo permitido.')
    assert(msg.includes('registra el excedente desde Facturación'), 'El mensaje no dice qué hacer.')
    await sleep(400)
    await shot('02-rechazo-excede-lo-que-falta')
    const orden = await ordenServidor(seed.installation_id)
    assert(Number(orden.payment_received) === 40000, `La orden cambió en el servidor: ${orden.payment_received}`)
  })

  await step('volver a $40.000 (lo que le falta a la cartera) → guarda', async () => {
    await fill(RECIBIDO, 40000)
    await clickText('Guardar cartera')
    await waitText('Cartera guardada')
    assert(await errorRecibido() === null, 'Siguió el error tras guardar un valor válido.')
    await sleep(400)
    await shot('03-faltante-guardado')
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
