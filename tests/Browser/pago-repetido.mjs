#!/usr/bin/env node
/**
 * Recorrido de navegador del pago repetido (KAN-128 · P-54, parte A).
 *
 *   1. Pago normal: entra y el conteo de pagos del cliente sube 1.
 *   2. El mismo pago otra vez (formulario nuevo, misma referencia): aparece el
 *      aviso «Posible pago repetido» con monto, fecha, referencia, quién y cuándo.
 *   3. «No registrar»: el aviso se cierra y no se crea nada.
 *   4. Otra vez y «Registrar de todas formas»: entra.
 *   5. Respuesta perdida (el 504 del mostrador): el servidor graba y el navegador
 *      no se entera (Fetch.failRequest en etapa Response). El botón estaba
 *      deshabilitado mientras la petición iba en curso, el formulario no se
 *      limpia, y volver a pulsar devuelve «Este pago ya estaba registrado».
 *      Conteo: +1, no +2.
 *   6. Otra respuesta perdida, pero el cajero corrige el monto antes de
 *      reintentar: es otro pago, viaja con clave nueva y entra (201), sin el
 *      422 de clave reusada.
 *
 * Sin dependencias: Node ≥ 22 maneja Edge o Chrome por el protocolo DevTools.
 * Se corre a mano contra un backend de PRUEBAS (ver docs/MANUAL_DESARROLLADOR.md,
 * «Recorrido de navegador del pago repetido»), sembrado con un tenant, el
 * administrador `admin_demo` (rol `*`, nombre «Laura Caja») y un cliente activo
 * sin facturas («Rosa Pago Repetido»). Sin facturas, cada pago es «en exceso» y
 * la pantalla pide confirmarlo primero: el recorrido pasa por ese modal también.
 *
 * CREA PAGOS. Se niega a correr contra cualquier host que no sea 127.0.0.1 o
 * localhost. Cada corrida usa referencias únicas, así que se puede repetir.
 *
 * Variables:
 *   BASE_URL         http://127.0.0.1:5186
 *   ADMIN_USER/PASS  usuario con permiso de registrar pagos
 *   ADMIN_NAME       cómo sale en el aviso «Registrado por» (por defecto «Laura Caja»)
 *   CUSTOMER_ID      id (users.id) del cliente (por defecto 2)
 *   CUSTOMER_NAME    su nombre en el desplegable (por defecto «Rosa Pago Repetido»)
 *   BROWSER          ruta de msedge/chrome (por defecto la de Edge en Windows)
 *   OUT_DIR          carpeta de capturas (por defecto el temporal del sistema)
 *   WAIT_MS          espera por paso (con `php -S`, 30000)
 */
import { spawn } from 'node:child_process'
import { mkdtempSync, writeFileSync, mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

const env = (k, d) => process.env[k] ?? d
const BASE = env('BASE_URL', 'http://127.0.0.1:5186').replace(/\/$/, '')
const host = new URL(BASE).hostname
if (!['127.0.0.1', 'localhost'].includes(host)) {
  console.error(`Me niego a registrar pagos de prueba en ${host}: sólo 127.0.0.1 o localhost.`)
  process.exit(2)
}

const ADMIN = [env('ADMIN_USER', 'admin_demo'), env('ADMIN_PASS', 'Secret123!')]
const ADMIN_NAME = env('ADMIN_NAME', 'Laura Caja')
const CUSTOMER_ID = Number(env('CUSTOMER_ID', '2'))
const CUSTOMER_NAME = env('CUSTOMER_NAME', 'Rosa Pago Repetido')
const BROWSER = env('BROWSER', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe')
const OUT = env('OUT_DIR', mkdtempSync(join(tmpdir(), 'ispwatch-pago-repetido-')))
mkdirSync(OUT, { recursive: true })
const WAIT_MS = Number(env('WAIT_MS', 10000))
const PORT = 9300 + Math.floor(Math.random() * 400)

const suffix = Date.now().toString(36).slice(-5).toUpperCase()
const REF_1 = `E2E-${suffix}-1`
const REF_2 = `E2E-${suffix}-2`
const REF_3 = `E2E-${suffix}-3`

// ── CDP mínimo (el mismo de material-por-cantidad.mjs) ───────────────────
const profile = mkdtempSync(join(tmpdir(), 'ispwatch-edge-'))
const browser = spawn(BROWSER, [
  '--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profile}`,
  '--no-first-run', '--window-size=1280,900', 'about:blank',
], { stdio: 'ignore' })

const sleep = (ms) => new Promise(r => setTimeout(r, ms))
let ws, seq = 0
const pending = new Map()
// Eventos del navegador (p. ej. Fetch.requestPaused); null = se ignoran.
let onEvent = null

async function connect() {
  for (let i = 0; i < 50; i++) {
    try {
      const targets = await (await fetch(`http://127.0.0.1:${PORT}/json`)).json()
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
          } else if (msg.method && onEvent) {
            onEvent(msg)
          }
        }
        return
      }
    } catch { /* todavía arrancando */ }
    await sleep(200)
  }
  throw new Error('No se pudo conectar con el navegador.')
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

const waitText = (t, timeout) => waitFor((t) => document.body.innerText.includes(t), [t], `texto «${t}»`, timeout)

async function go(path) {
  await send('Page.navigate', { url: BASE + path })
  await waitFor(() => document.readyState === 'complete' && !!document.querySelector('#app')?.children.length, [], `cargar ${path}`)
  await sleep(600)
}

async function shot(name) {
  const { data } = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true })
  writeFileSync(join(OUT, `${name}.png`), Buffer.from(data, 'base64'))
}

// Acciones de formulario que Vue entiende (input/change, como el usuario).
const fill = (sel, value) => page((sel, value) => {
  const el = document.querySelector(sel)
  if (!el) throw new Error(`No existe ${sel}`)
  el.value = value
  el.dispatchEvent(new Event('input', { bubbles: true }))
  el.dispatchEvent(new Event('change', { bubbles: true }))
  return true
}, sel, String(value))

/**
 * SearchableSelect: abre el de `rootSel` (su contenedor lleva el data-testid),
 * escribe `query` en el buscador y pulsa la opción cuyo texto incluye `optText`.
 * La lista va teletransportada a <body>, por eso se busca fuera del contenedor.
 */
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
}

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

async function login([user, pass]) {
  await go('/')
  await page(() => { localStorage.clear(); sessionStorage.clear(); return true })
  await go('/')
  await fill('#email_tenant', user)
  await fill('#password', pass)
  await clickText('ENTRAR AL SISTEMA')
  await waitFor(() => location.pathname === '/dashboard', [], `entrar como ${user}`)
}

const steps = []
async function step(name, fn) {
  process.stdout.write(`• ${name} … `)
  await fn()
  steps.push(name)
  console.log('ok')
}

const assert = (cond, msg) => { if (!cond) throw new Error(msg) }

// ── Ayudas de esta pantalla ──────────────────────────────────────────────

/** Pagos del cliente según el servidor (misma sesión de cookie que la pantalla). */
const countPayments = () => page(async (id) => {
  const r = await fetch(`/api/billing/payments?customer_id=${id}&per_page=100`, {
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  })
  if (!r.ok) throw new Error(`GET pagos → ${r.status}`)
  const j = await r.json()
  return j.total ?? j.meta?.total ?? (j.data ?? j).length
}, CUSTOMER_ID)

const visible = (testid) => page((t) => !!document.querySelector(`[data-testid="${t}"]`), testid)
const inputValue = (testid) => page((t) => document.querySelector(`[data-testid="${t}"]`)?.value ?? null, testid)

/** Llena monto y referencia y pulsa «Confirmar Recaudo». Pasa el modal de «pago en exceso». */
async function submit(amount, reference) {
  await fill('[data-testid=payment-amount]', amount)
  await fill('[data-testid=payment-reference]', reference)
  await clickTestId('payment-submit')
  await confirmExcess()
}

/**
 * Sin facturas, todo pago es «en exceso» y la pantalla pide confirmarlo. Se
 * espera el BOTÓN del modal: el texto «Pago en exceso» también es la etiqueta
 * bajo el monto y aparece antes de que el modal se abra.
 */
async function confirmExcess() {
  await waitFor(() => [...document.querySelectorAll('button')].some(b => b.offsetParent !== null && b.innerText.trim() === 'Registrar de todos modos'),
    [], 'modal de pago en exceso')
  await clickText('Registrar de todos modos')
}

const waitSuccess = () => waitFor(() => {
  const s = document.querySelector('[data-testid=payment-success]')
  return !!s && !document.querySelector('[data-testid=payment-replayed]') || (s ? 'es una repetición' : 'sin panel de éxito')
}, [], 'pago registrado (nuevo)')

const waitReplayed = () => waitFor(() => !!document.querySelector('[data-testid=payment-replayed]'), [], '«Este pago ya estaba registrado»')

/**
 * La petición LLEGA al servidor (se graba) y se corta la RESPUESTA: el 504 del
 * mostrador. Mientras está pausada se comprueba que el botón esté deshabilitado.
 */
async function withLostResponse(action) {
  let paused = null
  onEvent = (msg) => {
    if (msg.method !== 'Fetch.requestPaused') return
    if (msg.params.request.method === 'POST') {
      paused = msg.params.requestId
    } else {
      send('Fetch.continueRequest', { requestId: msg.params.requestId }).catch(() => {})
    }
  }
  await send('Fetch.enable', { patterns: [{ urlPattern: '*/api/billing/payments*', requestStage: 'Response' }] })
  try {
    await action()
    const end = Date.now() + WAIT_MS
    while (!paused && Date.now() < end) await sleep(100)
    assert(paused, 'El POST del pago no llegó a pausarse en la respuesta.')

    // En vuelo: el servidor ya grabó, la respuesta está retenida.
    const enVuelo = await page(() => {
      const b = document.querySelector('[data-testid=payment-submit]')
      return `${b.innerText.trim()} disabled=${b.disabled}`
    })
    assert(enVuelo.endsWith('disabled=true'), `El botón tenía que estar deshabilitado en vuelo: ${enVuelo}`)

    await send('Fetch.failRequest', { requestId: paused, errorReason: 'ConnectionReset' })
    await waitFor(() => !!document.querySelector('[data-testid=payment-error]')?.innerText.includes('No llegó la confirmación'), [], 'aviso «No llegó la confirmación»')
  } finally {
    await send('Fetch.disable')
    onEvent = null
  }
}

// ── Recorrido ────────────────────────────────────────────────────────────
try {
  await connect()
  await send('Page.enable')
  await send('Runtime.enable')

  await step('Entrar como cajero administrador', () => login(ADMIN))

  let base
  await step('Abrir Registrar pago y elegir al cliente', async () => {
    await go('/billing/payments/new')
    await choose('[data-testid=payment-customer]', CUSTOMER_NAME, CUSTOMER_NAME.split(' ')[0])
    // La forma de pago se preselecciona cuando llega el catálogo.
    await waitFor(() => !document.body.innerText.includes('Seleccione forma de pago'), [], 'forma de pago preseleccionada')
    base = await countPayments()
  })

  await step(`Pago normal (${REF_1}): entra`, async () => {
    await submit(50000, REF_1)
    await waitSuccess()
    await waitText('Pago Registrado')
    assert(await countPayments() === base + 1, 'Tenía que haber un pago más.')
    await shot('1-pago-normal')
  })

  await step('El mismo pago otra vez: aparece el aviso con el pago anterior', async () => {
    await submit(50000, REF_1)
    await waitFor(() => !!document.querySelector('[data-testid=duplicate-warning]'), [], 'aviso de pago repetido')
    const aviso = await page(() => Object.fromEntries(['amount', 'date', 'reference', 'creator', 'created-at']
      .map(k => [k, document.querySelector(`[data-testid=duplicate-${k}]`)?.innerText.trim()])))
    assert(aviso.amount === '$50.000', `Monto: ${aviso.amount}`)
    assert(aviso.reference === REF_1, `Referencia: ${aviso.reference}`)
    assert(aviso.creator === ADMIN_NAME, `Registrado por: ${aviso.creator}`)
    assert(aviso.date && aviso.date !== '—', `Fecha: ${aviso.date}`)
    assert(aviso['created-at'] && aviso['created-at'] !== '—', `Registrado el: ${aviso['created-at']}`)
    await waitText('Posible pago repetido')
    assert(await countPayments() === base + 1, 'El aviso no puede crear nada.')
    await shot('2-aviso-pago-repetido')
  })

  await step('«No registrar»: se cierra y no crea nada', async () => {
    await clickText('No registrar')
    await waitFor(() => !document.querySelector('[data-testid=duplicate-warning]'), [], 'aviso cerrado')
    await waitFor(() => !!document.querySelector('[data-testid=payment-notice]')?.innerText.includes('No se registró el pago'), [], 'aviso «No se registró el pago»')
    assert(await countPayments() === base + 1, '«No registrar» no puede crear un pago.')
    assert(Number(await inputValue('payment-amount')) === 0, 'El monto se limpia: ese recaudo ya estaba.')
    await shot('3-no-registrar')
  })

  await step('Otra vez y «Registrar de todas formas»: entra', async () => {
    await submit(50000, REF_1)
    await waitFor(() => !!document.querySelector('[data-testid=duplicate-warning]'), [], 'aviso de pago repetido')
    await clickText('Registrar de todas formas')
    await waitSuccess()
    assert(await countPayments() === base + 2, 'Confirmado, el pago entra.')
    await shot('4-registrar-de-todas-formas')
  })

  await step(`Respuesta perdida (${REF_2}): el servidor graba, la pantalla no se limpia`, async () => {
    await withLostResponse(() => submit(70000, REF_2))
    assert(await inputValue('payment-reference') === REF_2, 'La referencia sigue en el formulario.')
    assert(Number(await inputValue('payment-amount')) === 70000, 'El monto sigue en el formulario.')
    assert(await countPayments() === base + 3, 'El servidor sí lo grabó.')
    assert(!(await visible('payment-success')), 'No puede pintarse un éxito que no llegó.')
    await shot('5-respuesta-perdida')
  })

  await step('Volver a pulsar: «Este pago ya estaba registrado», sin cobrar dos veces', async () => {
    await clickTestId('payment-submit')
    await confirmExcess()
    await waitReplayed()
    await waitText('No se cobró otra vez')
    assert(await countPayments() === base + 3, 'El reintento no puede crear otro pago.')
    await shot('6-reintento-seguro')
  })

  await step(`Otra respuesta perdida (${REF_3}) y el cajero corrige el monto: es otro pago y entra`, async () => {
    await withLostResponse(() => submit(80000, REF_3))
    assert(await countPayments() === base + 4, 'El primero (80.000) se grabó.')
    // Corrige el monto antes de reintentar: la clave cambia, no es un reintento.
    await fill('[data-testid=payment-amount]', 85000)
    await clickTestId('payment-submit')
    await confirmExcess()
    await waitSuccess()
    assert(!(await page(() => document.body.innerText.includes('ya registró un pago con otros datos'))), 'No debía salir el 422 de clave reusada.')
    assert(await countPayments() === base + 5, 'El pago corregido entra como uno nuevo.')
    await shot('7-editar-tras-504')
  })

  console.log(`\n${steps.length} pasos OK. Capturas en ${OUT}`)
} catch (e) {
  console.error(`\nFALLÓ: ${e.message}`)
  await shot('error').catch(() => {})
  console.error(`Captura del fallo en ${OUT}`)
  process.exitCode = 1
} finally {
  try { ws?.close() } catch { /* nada */ }
  browser.kill()
}
