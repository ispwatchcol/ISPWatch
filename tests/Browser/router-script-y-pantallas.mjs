#!/usr/bin/env node
/**
 * Recorrido de navegador de las pantallas de router y del script del central.
 *
 *   1. «Nuevo router»: el formulario por secciones.
 *   2. «Editar router» de un equipo al que NUNCA se le generó el script: lo
 *      dice, y «Generar script» lo muestra con los pasos. El script trae la
 *      red del túnel en «Available From» de SSH y API (caso Tocaima,
 *      2026-12-09: el ISP había restringido el SSH y el central no entraba).
 *   3. «Editar router» de un equipo que YA tiene el script: antes se abría
 *      como si fuera nuevo (interruptor apagado). Ahora dice que está
 *      configurado y comprueba solo el túnel: conectado, con su IP.
 *
 * AUTOCONTENIDO Y AISLADO, como reconexion-acotada.mjs: SQLite desechable,
 * siembra con tests/Browser/router-script-y-pantallas.seed.php (se niega a
 * correr fuera de ese SQLite), administrador con contraseña ALEATORIA,
 * `php -S 127.0.0.1:<puerto>` y Edge/Chrome sin cabeza por DevTools (Node ≥ 22).
 * El central es un simulador en este mismo proceso que habla lo justo de la API
 * de RouterOS; el SSH apunta a un puerto cerrado. Nada sale hacia el CORE real.
 *
 * Requiere el frontend compilado SIN las URL de producción:
 *   ASSET_URL= VITE_API_URL= node node_modules/vite/bin/vite.js build
 *
 * Variables (todas opcionales): BROWSER, PHP_BIN, OUT_DIR (por defecto
 * storage/app/e2e/router-script-y-pantallas), WAIT_MS (por defecto 30000),
 * FASE=antes (solo capturas, sin comprobar la pantalla nueva).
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
const OUT = env('OUT_DIR', join(ROOT, 'storage', 'app', 'e2e', 'router-script-y-pantallas'))
const WAIT_MS = Number(env('WAIT_MS', 30000))
const ANTES = env('FASE', '') === 'antes'
const APP_PORT = 5300 + Math.floor(Math.random() * 400)
const CDP_PORT = 9300 + Math.floor(Math.random() * 400)
const BASE = `http://127.0.0.1:${APP_PORT}`
mkdirSync(OUT, { recursive: true })

if (!existsSync(join(ROOT, 'public', 'build', 'manifest.json'))) {
  console.error('Falta public/build: corre antes «ASSET_URL= VITE_API_URL= node node_modules/vite/bin/vite.js build».')
  process.exit(2)
}

const sleep = (ms) => new Promise(r => setTimeout(r, ms))

// ── Central simulado (API de RouterOS) ───────────────────────────────────
// Palabras con la longitud delante; la frase termina en una palabra vacía.
// Contesta !done a todo y, a /ppp/active/print, la sesión L2TP del router que
// ya tiene script. `vpnUser` y `vpnIp` se completan después de sembrar.
const core = { vpnUser: null, vpnIp: null, comandos: [] }

const word = (w) => {
  const b = Buffer.from(w)
  return Buffer.concat([b.length < 0x80 ? Buffer.from([b.length]) : Buffer.from([0x80 | (b.length >> 8), b.length & 0xff]), b])
}
const sentence = (...ws) => Buffer.concat([...ws.map(word), Buffer.from([0])])

function responder(socket, [cmd]) {
  core.comandos.push(cmd)
  if (cmd === '/ppp/active/print' && core.vpnUser) {
    socket.write(sentence('!re', '=.id=*A1', `=name=${core.vpnUser}`, '=service=l2tp',
      '=caller-id=190.14.255.110', `=address=${core.vpnIp}`, '=uptime=3h12m'))
  }
  socket.write(sentence('!done'))
}

const coreSim = createServer((socket) => {
  socket.on('error', () => {})
  let buf = Buffer.alloc(0)
  let frase = []
  socket.on('data', (d) => {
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

const escuchar = (s) => new Promise(r => s.listen(0, '127.0.0.1', () => r(s.address().port)))
const CORE_PORT = await escuchar(coreSim)
// Un puerto que nadie escucha: el SSH al central falla en el acto.
const cerrado = createServer()
const SSH_PORT = await escuchar(cerrado)
await new Promise(r => cerrado.close(r))

// ── Backend aislado ──────────────────────────────────────────────────────
const work = mkdtempSync(join(tmpdir(), 'ispwatch-routers-'))
const dbFile = join(work, 'e2e.sqlite')
writeFileSync(dbFile, '')
const ADMIN_USER = 'admin_routers'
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
  MIKROTIK_CORE_SSH_PORT: String(SSH_PORT),
  MIKROTIK_CORE_SSH_USER: 'e2e',
  MIKROTIK_CORE_SSH_PASS: 'e2e',
  MIKROTIK_CORE_SSH_KEY_PATH: '',
  MIKROTIK_CORE_VPN_IP: '203.0.113.10',
  MIKROTIK_IPSEC_SECRET: 'e2e-ipsec',
  MIKROTIK_WIREGUARD_TRANSPORT: 'false',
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
const seed = JSON.parse(php(['tests/Browser/router-script-y-pantallas.seed.php'], 'siembra').trim().split('\n').pop())
core.vpnUser = seed.vpn_user
core.vpnIp = `172.16.${seed.tenant_id}.248`
const MGMT_NET = `172.16.${seed.tenant_id}.0/24`
console.log(`• Sembrado: RB NUEVO #${seed.nuevo_id}, CORE_TOCAIMA_E2E #${seed.tocaima_id} (túnel ${core.vpnIp})`)

const server = spawn(PHP, ['-S', `127.0.0.1:${APP_PORT}`,
  join(ROOT, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
  { cwd: join(ROOT, 'public'), env: backendEnv, stdio: 'ignore' })

// ── CDP mínimo (el mismo de pago-repetido.mjs) ───────────────────────────
const profile = mkdtempSync(join(tmpdir(), 'ispwatch-edge-'))
const browser = spawn(BROWSER, [
  '--headless=new', `--remote-debugging-port=${CDP_PORT}`, `--user-data-dir=${profile}`,
  '--no-first-run', '--window-size=1366,900', 'about:blank',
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

const clickTestId = (id) => page((id) => {
  const b = document.querySelector(`[data-testid="${id}"]`)
  if (!b) throw new Error(`No existe [data-testid=${id}]`)
  if (b.disabled) throw new Error(`[data-testid=${id}] está deshabilitado`)
  b.click()
  return true
}, id)

const textOf = (id) => page((id) => document.querySelector(`[data-testid="${id}"]`)?.innerText ?? null, id)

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
    // El login vive en `/`; se entra por /dashboard y se espera el campo,
    // porque el servidor de pruebas atiende de a una petición.
    await send('Page.navigate', { url: BASE + '/dashboard' })
    await waitFor(() => !!document.querySelector('#email_tenant'), [], 'formulario de login')
    await fill('#email_tenant', ADMIN_USER)
    await fill('#password', ADMIN_PASS)
    await clickText('ENTRAR AL SISTEMA')
    await waitFor(() => location.pathname === '/dashboard', [], 'dashboard')
  })

  if (ANTES) {
    await step('capturas de cómo estaban las pantallas', async () => {
      await go('/routers')
      await waitText('CORE_TOCAIMA_E2E')
      await shot('antes-01-lista')
      await go('/routers/add')
      await sleep(1500)
      await shot('antes-02-nuevo')
      await go(`/routers/${seed.tocaima_id}/edit`)
      await sleep(2500)
      await shot('antes-03-editar-con-script')
    })
  } else {
    await step('«Nuevo router» se arma por secciones', async () => {
      await go('/routers/add')
      for (const t of ['Datos del equipo', 'Acceso al equipo', 'Red de clientes', 'Control de clientes', 'Facturación']) {
        await waitText(t)
      }
      await waitFor(() => document.querySelectorAll('#r-version option').length > 1, [], 'versiones de RouterOS')
      await shot('01-nuevo')
    })

    await step('crear un router lleva a su ficha a generar el script', async () => {
      await fill('#r-name', 'RB RECIEN CREADO')
      await fill('#r-ip', '190.14.255.120')
      await fill('#r-pass', 'clave-nueva-e2e-123')
      await page(() => {
        const s = document.querySelector('#r-version')
        s.value = [...s.options].find(o => o.textContent.trim() === 'v7').value
        s.dispatchEvent(new Event('change', { bubbles: true }))
        return true
      })
      await clickTestId('control-pppoe')
      await clickTestId('router-create')
      await waitFor(() => /^\/routers\/\d+\/edit$/.test(location.pathname), [], 'ficha del router nuevo')
      await waitFor(() => /no se le ha generado/i.test(document.querySelector('[data-testid=vpn-state]')?.innerText ?? ''),
        [], 'estado «sin script» del router nuevo')
      assert(await hasText('RB RECIEN CREADO'), 'La ficha no es la del router recién creado.')
    })

    await step('un router sin script lo dice y lo genera con los pasos', async () => {
      await go(`/routers/${seed.nuevo_id}/edit`)
      await waitFor(() => !!document.querySelector('[data-testid=vpn-state]'), [], 'estado de la conexión')
      const estado = await textOf('vpn-state')
      assert(/no se le ha generado/i.test(estado), `Estado de un router sin script: «${estado}»`)
      await clickTestId('vpn-generate')
      await waitFor(() => /available-from/.test(document.querySelector('[data-testid=vpn-script]')?.innerText ?? ''),
        [], 'script con Available From')
      const script = await textOf('vpn-script')
      assert(script.includes(MGMT_NET), `El script no trae la red del túnel ${MGMT_NET}`)
      assert(await hasText('Pégalo en la terminal del router'), 'Faltan los pasos para pegar el script.')
      // Generar el script fija el usuario «ispwatch» en la base: el formulario
      // tiene que reflejarlo, o «Guardar cambios» lo borraría.
      await waitFor(() => document.querySelector('#r-user')?.value === 'ispwatch', [], 'usuario ispwatch en el formulario')
      assert(/Guardada/.test(await page(() => document.querySelector('#r-pass').placeholder)),
        'El formulario no sabe que ya hay contraseña guardada.')
      assert(!(await hasText('Tienes cambios sin guardar')), 'Generar el script dejó el formulario «con cambios».')
      await shot('02-editar-sin-script')
    })

    await step('un router que ya tiene el script abre configurado y conectado', async () => {
      await go(`/routers/${seed.tocaima_id}/edit`)
      await waitFor(() => /Conectado/.test(document.querySelector('[data-testid=vpn-state]')?.innerText ?? ''),
        [], 'túnel conectado')
      const estado = await textOf('vpn-state')
      assert(estado.includes(core.vpnIp), `El estado no dice la IP del túnel: «${estado}»`)
      // El script no se vuelve a pedir solo: abrir la ficha no toca el central
      // más que para leer /ppp active.
      assert(!(await page(() => !!document.querySelector('[data-testid=vpn-script]'))),
        'El script se mostró sin pedirlo.')
      await shot('03-editar-con-script')

      // La misma ficha en tema claro, y de vuelta al oscuro para seguir.
      const conectado = () => /Conectado/.test(document.querySelector('[data-testid=vpn-state]')?.innerText ?? '')
      for (const [tema, captura] of [['light', '03b-editar-tema-claro'], ['dark', null]]) {
        await page((t) => { localStorage.setItem('theme', t); return true }, tema)
        await go(`/routers/${seed.tocaima_id}/edit`)
        await waitFor(conectado, [], `túnel conectado (tema ${tema})`)
        if (captura) await shot(captura)
      }
    })

    await step('lo escrito sobrevive a «Comprobar conexión» y se guarda', async () => {
      // Antes, comprobar la conexión recargaba el formulario entero y se perdía
      // lo que el operador llevaba escrito.
      await fill('[data-testid=router-comments]', 'Revisado en el recorrido')
      await waitText('Tienes cambios sin guardar')
      await clickTestId('vpn-verify')
      await waitFor(() => /Conectado/.test(document.querySelector('[data-testid=vpn-state]')?.innerText ?? ''),
        [], 'túnel conectado otra vez')
      const comentario = await page(() => document.querySelector('[data-testid=router-comments]').value)
      assert(comentario === 'Revisado en el recorrido', `Se perdió el comentario: «${comentario}»`)
      // La IP del túnel ya la guardó verify-vpn: no cuenta como cambio del operador.
      const ip = await page(() => document.querySelector('#r-ip').value)
      assert(ip === core.vpnIp, `La IP de gestión no es la del túnel: ${ip}`)
      await clickTestId('router-save')
      await waitText('Cambios guardados')
      await shot('04-guardado')
    })
  }

  console.log(`\nRecorrido completo (${steps.length} pasos). Capturas en ${OUT}`)
} catch (e) {
  exitCode = 1
  console.error(`\nFALLÓ: ${e.message}`)
  await shot('zz-fallo').catch(() => {})
} finally {
  try { ws?.close() } catch {}
  browser.kill()
  server.kill()
  coreSim.close()
  process.exit(exitCode)
}
