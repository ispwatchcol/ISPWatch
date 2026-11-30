#!/usr/bin/env node
/**
 * Recorrido de navegador del tablero de métricas de tickets (KAN-129 · R2a).
 *
 *   1. Abrir Soporte → Estadísticas con cinco tickets de tiempos conocidos y
 *      comparar mediana, P90, P95 y promedio con lo calculado a mano.
 *   2. Filtrar por el router «Torre Sur» y comprobar que las cifras se
 *      recalculan (2 y 8 h → mediana 5 · P90 7,4).
 *   3. Exportar el CSV con ese filtro: sólo trae los tickets de Torre Sur, con
 *      las horas hasta la solución esperadas.
 *
 * AUTOCONTENIDO Y AISLADO. No usa .env ni ninguna base real:
 *   - crea un SQLite desechable en el temporal del sistema y lo migra;
 *   - siembra con tests/Browser/metricas-tickets.seed.php un ISP, un
 *     administrador de prueba con contraseña ALEATORIA generada aquí y los tickets;
 *   - levanta `php -S 127.0.0.1:<puerto>` con APP_ENV=testing;
 *   - maneja Edge/Chrome sin cabeza por el protocolo DevTools (Node ≥ 22).
 *
 * Requiere el frontend compilado SIN las URL de producción:
 *   ASSET_URL= VITE_API_URL= npx vite build
 *
 * Variables (todas opcionales):
 *   BROWSER   ruta de msedge/chrome (por defecto Edge en Windows)
 *   OUT_DIR   capturas y CSV (por defecto storage/app/e2e/metricas-tickets)
 *   WAIT_MS   espera por paso (por defecto 30000: `php -S` es de un hilo)
 */
import { spawn, spawnSync } from 'node:child_process'
import { mkdtempSync, writeFileSync, mkdirSync, existsSync, readdirSync, readFileSync, rmSync } from 'node:fs'
import { randomBytes } from 'node:crypto'
import { tmpdir } from 'node:os'
import { join, dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..')
const env = (k, d) => process.env[k] ?? d
const BROWSER = env('BROWSER', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe')
const OUT = env('OUT_DIR', join(ROOT, 'storage', 'app', 'e2e', 'metricas-tickets'))
const WAIT_MS = Number(env('WAIT_MS', 30000))
const APP_PORT = 5300 + Math.floor(Math.random() * 400)
const CDP_PORT = 9300 + Math.floor(Math.random() * 400)
const BASE = `http://127.0.0.1:${APP_PORT}`
mkdirSync(OUT, { recursive: true })
const DESCARGAS = join(OUT, 'descargas')
rmSync(DESCARGAS, { recursive: true, force: true })
mkdirSync(DESCARGAS, { recursive: true })

if (!existsSync(join(ROOT, 'public', 'build', 'manifest.json'))) {
  console.error('Falta public/build: corre antes «ASSET_URL= VITE_API_URL= npx vite build».')
  process.exit(2)
}

// ── Backend aislado ──────────────────────────────────────────────────────
const work = mkdtempSync(join(tmpdir(), 'ispwatch-metricas-'))
const dbFile = join(work, 'e2e.sqlite')
writeFileSync(dbFile, '')
const ADMIN_USER = 'admin_metricas'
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
const seed = JSON.parse(php(['tests/Browser/metricas-tickets.seed.php'], 'siembra').trim().split('\n').pop())
console.log(`• Sembrado: tickets ${seed.tickets.join(', ')} y abierto ${seed.abierto}`)

const server = spawn(PHP, ['-S', `127.0.0.1:${APP_PORT}`,
  join(ROOT, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
  { cwd: join(ROOT, 'public'), env: backendEnv, stdio: 'ignore' })

// ── CDP mínimo (el mismo de rescate-facturacion.mjs) ──────────────────────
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

/** Elige una opción por su TEXTO en el <select> de la etiqueta dada. */
const elegir = (etiqueta, texto) => page((etiqueta, texto) => {
  const label = [...document.querySelectorAll('label')].find(l => l.innerText.trim().startsWith(etiqueta))
  const select = label?.querySelector('select')
  if (!select) throw new Error(`No encontré el filtro «${etiqueta}».`)
  const opcion = [...select.options].find(o => o.text.trim() === texto)
  if (!opcion) throw new Error(`«${etiqueta}» no ofrece «${texto}».`)
  select.value = opcion.value
  select.dispatchEvent(new Event('change', { bubbles: true }))
  return true
}, etiqueta, texto)

/** La fila «Hasta la solución» de la tabla de tiempos, como números. */
const filaSolucion = () => page(() => {
  const tr = [...document.querySelectorAll('tr')].find(r => r.cells[0]?.innerText.trim() === 'Hasta la solución')
  if (!tr) throw new Error('No hay fila «Hasta la solución».')
  const n = (td) => td.innerText.trim() === '—' ? null : Number(td.innerText.trim().replace(/\./g, '').replace(',', '.'))
  const [, tickets, promedio, mediana, p90, p95] = [...tr.cells]
  return { tickets: n(tickets), promedio: n(promedio), mediana: n(mediana), p90: n(p90), p95: n(p95) }
})

const iguales = (real, esperado, que) => {
  for (const [k, v] of Object.entries(esperado)) {
    if (Math.abs((real[k] ?? NaN) - v) > 0.001) {
      throw new Error(`${que}: ${k} = ${real[k]}, calculado a mano ${v}`)
    }
  }
}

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
  // Las descargas van a una carpeta conocida para leer el CSV que bajó la pantalla.
  await send('Page.setDownloadBehavior', { behavior: 'allow', downloadPath: DESCARGAS })

  await step('entrar como el administrador de prueba', async () => {
    await go('/')
    await fill('#email_tenant', ADMIN_USER)
    await fill('#password', ADMIN_PASS)
    await clickText('ENTRAR AL SISTEMA')
    await waitFor(() => location.pathname === '/dashboard', [], 'dashboard')
  })

  await step('abrir el tablero: cifras = las calculadas a mano (1, 2, 4, 8, 20 h)', async () => {
    await go('/support/statistics')
    await waitText('Hasta la solución')
    await waitFor(() => [...document.querySelectorAll('tr')]
      .some(r => r.cells[0]?.innerText.trim() === 'Hasta la solución' && r.cells[1]?.innerText.trim() === '5'),
    [], 'cinco tickets en la fila de solución')
    const f = await filaSolucion()
    console.log(`\n    tablero: ${JSON.stringify(f)}`)
    iguales(f, { tickets: 5, mediana: 4, p90: 15.2, p95: 17.6, promedio: 7 }, 'Todos')
    await page(() => { document.querySelector('[data-testid="nota-metodo"]').open = true; return true })
    await waitText('Horas de calendario')
    await shot('01-tablero-todos')
  })

  await step('filtrar por router «Torre Sur» → 2 y 8 h: mediana 5 · P90 7,4', async () => {
    await elegir('Router', 'Torre Sur')
    await clickText('Aplicar')
    await waitFor(() => [...document.querySelectorAll('tr')]
      .some(r => r.cells[0]?.innerText.trim() === 'Hasta la solución' && r.cells[1]?.innerText.trim() === '2'),
    [], 'dos tickets tras filtrar')
    const f = await filaSolucion()
    console.log(`\n    filtrado: ${JSON.stringify(f)}`)
    iguales(f, { tickets: 2, mediana: 5, p90: 7.4, p95: 7.7, promedio: 5 }, 'Torre Sur')
    await shot('02-tablero-torre-sur')
  })

  await step('exportar el CSV con el filtro → sólo Torre Sur, con sus horas', async () => {
    await clickText('Exportar CSV')
    let archivo
    const fin = Date.now() + WAIT_MS
    while (Date.now() < fin && !archivo) {
      archivo = readdirSync(DESCARGAS).find(n => n.endsWith('.csv'))
      await sleep(250)
    }
    assert(archivo, 'No se descargó ningún CSV.')
    const csv = readFileSync(join(DESCARGAS, archivo), 'utf8').replace(/^\uFEFF/, '')
    const filas = csv.split(/\r?\n/).filter(Boolean).map(l => l.split(';').map(c => c.replace(/^"|"$/g, '')))
    const [cab, ...datos] = filas
    const col = (n) => cab.indexOf(n)
    console.log(`\n    ${archivo}: ${datos.length} fila(s)`)
    const routers = new Set(datos.map(d => d[col('Router')]))
    assert(routers.size === 1 && routers.has('Torre Sur'), `El CSV trae otros routers: ${[...routers]}`)
    assert(datos.length === 3, `Torre Sur tiene 3 tickets (2 resueltos + 1 abierto); el CSV trae ${datos.length}`)
    const horas = datos.map(d => d[col('Horas hasta solución')]).filter(Boolean).sort()
    assert(JSON.stringify(horas) === JSON.stringify(['2,00', '8,00']), `Horas hasta solución: ${horas}`)
    for (const n of ['Solución medida por', 'Horas en espera', 'Reaperturas']) {
      assert(col(n) >= 0, `Falta la columna «${n}»`)
    }
    await shot('03-exportado')
  })

  console.log(`\nRecorrido completo (${steps.length} pasos). Capturas y CSV en ${OUT}`)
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
