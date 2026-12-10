/**
 * Qué pide el formulario del cliente según el método de control del router.
 *
 * Antes cada pantalla (Alta y Edición de cliente) tenía su propia copia de
 * esta tabla, y ninguna conocía RADIUS (AAA): en un router RADIUS la lista de
 * planes salía vacía, la sección de credenciales PPPoE no aparecía y un plan
 * PPPoE dejaba los botones de guardar deshabilitados («el router no tiene
 * Control PPPOE»). Así, en un router RADIUS no se podía dar de alta a nadie
 * (reporte de CNO, piloto PILOTO-AAA, 2026-12-02).
 *
 * RADIUS va primero, igual que en CustomerProvisioningService::resolveControlMode:
 * si un router quedara con dos banderas, gana la que no escribe en el equipo.
 *
 * En RADIUS el AAA autentica la sesión PPPoE (el User-Name del Access-Request
 * es el usuario PPPoE del cliente), por eso:
 *   - el plan es un plan PPPoE (velocidad y precio; el AAA los lee por la API);
 *   - el usuario y la contraseña PPPoE son obligatorios;
 *   - la IP es opcional e ISPWatch no escribe nada en el router.
 */

/** ¿El router lo gestiona un AAA externo (ISPWatch no escribe en él)? */
export const isRadiusRouter = (router) => !!router?.radius

/** Código de `type_plan` que admite el router, o null si no tiene método de control. */
export const planTypeForRouter = (router) => {
    if (!router) return null
    if (router.radius)       return 'pppoe'
    if (router.pppoe)        return 'pppoe'
    if (router.hotspot)      return 'hotspot'
    if (router.control_pcq)  return 'pcq'
    if (router.simple_queue) return 'queue'
    return null
}

/** ¿El cliente de este router necesita usuario y contraseña PPPoE? */
export const routerNeedsPppoeCredentials = (router) => !!(router?.pppoe || router?.radius)

/**
 * Banderas del método de control en el formulario del router. Son excluyentes:
 * una sola puede estar encendida. El orden espeja el de
 * CustomerProvisioningService::resolveControlMode() y el del trait
 * NormalizesRouterControlMode del backend; si cambia en un lado tiene que
 * cambiar en los tres.
 */
export const CONTROL_MODES = ['radius', 'simple_queue', 'control_pcq', 'hotspot', 'pppoe', 'dhcp_leases']

/**
 * Enciende `mode` y apaga los demás; si ya estaba encendido, lo apaga (un
 * router puede quedar sin método). Al encender PPPoE asegura una limitación.
 */
export const setRouterControlMode = (form, mode) => {
    const enable = !form[mode]
    CONTROL_MODES.forEach((m) => { form[m] = false })
    form[mode] = enable
    if (mode === 'pppoe' && enable && !form.pppoe_limit_mode) {
        form.pppoe_limit_mode = 'dynamic'
    }
}

/** Datos legados con más de un método: se conserva el primero por prioridad. */
export const normalizeRouterControlMode = (form) => {
    const active = CONTROL_MODES.filter((m) => form[m])
    if (active.length > 1) {
        CONTROL_MODES.forEach((m) => { form[m] = false })
        form[active[0]] = true
    }
}
