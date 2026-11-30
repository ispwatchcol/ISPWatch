/**
 * Claves de idempotencia para los POST que no pueden entrar dos veces: líneas
 * de equipo y material (orden, ticket) y el recaudo (KAN-128).
 *
 * La pantalla genera una clave por intento y la reenvía igual si el intento se
 * repite sin respuesta (doble clic, red caída, 504). El servidor devuelve lo
 * que ya creó con esa clave en vez de crearlo otra vez.
 */
export const newRequestKey = () => {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID()
  // Fuera de un contexto seguro (http en la LAN) randomUUID no existe. Por eso
  // las columnas son varchar(64) y no uuid: esta clave no es un UUID válido.
  const rnd = () => Math.random().toString(16).slice(2, 10)
  return `${Date.now().toString(16)}-${rnd()}-${rnd()}-${rnd()}`
}

/**
 * ¿Hay que conservar la clave para reintentar? Sólo cuando no se sabe si el
 * servidor la procesó: sin respuesta o con error 5xx. Un 4xx es un rechazo
 * definitivo y el siguiente intento es otro registro.
 */
export const keepKeyAfterError = (e) => !e?.response || e.response.status >= 500
