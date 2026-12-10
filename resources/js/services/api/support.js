import { apiClient } from '../api'

export default {
    getAll(params = {}) {
        return apiClient.get('/support', { params })
    },
    // Cola de trabajo (§ 133): { tab, page, per_page, search, priority,
    // staff_id, subject_id, sort } → { data, counts, current_page, last_page… }.
    // Sin `page` el servidor responde el arreglo de siempre (getAll).
    getBoard(params = {}) {
        return apiClient.get('/support', { params: { page: 1, ...params } })
    },
    // Clientes para el buscador del alta (cédula, teléfono, dirección, IP,
    // plan, tickets abiertos). No exige `view_clients`.
    getCustomerOptions() {
        return apiClient.get('/support/customer-options')
    },
    // Ficha del cliente para el ticket. `exclude`: el ticket desde el que se mira.
    getCustomerContext(userId, params = {}) {
        return apiClient.get(`/support/customer-context/${userId}`, { params })
    },
    getOne(id) {
        return apiClient.get(`/support/${id}`)
    },
    create(data) {
        return apiClient.post('/support', data)
    },
    update(id, data) {
        if (data instanceof FormData) {
            return apiClient.post(`/support/${id}`, data, {
                headers: { 'Content-Type': undefined },
            })
        }
        return apiClient.put(`/support/${id}`, data)
    },
    // `delete(id)` se retiró: los tickets no se eliminan. El backend responde
    // 403 a `DELETE /support/{id}` y el modelo lanza ante cualquier borrado
    // FÍSICO. Lo que sustituye a borrar es archivar, aquí debajo.

    // PR C · Archivado reversible y auditado. Sólo para Administradores.
    //
    // `reason` es obligatorio (10–500) y `confirm_ticket_id` es la doble
    // confirmación: el número del ticket, tecleado. Los dos se validan también
    // en el servidor — una barrera que sólo vive en el navegador no es una
    // barrera. Para un ticket abierto o en progreso hacen falta además
    // `reason_code` y `acknowledge_active`.
    archive(ticketId, data) {
        return apiClient.post(`/support/${ticketId}/archive`, data)
    },
    restore(ticketId, data) {
        return apiClient.post(`/support/${ticketId}/restore`, data)
    },
    getArchived(params = {}) {
        return apiClient.get('/support/archived', { params })
    },
    // PR #7 · Tablero y exportación comparten filtros (`TicketReportFilters`):
    // status, status_group (KAN-129: nuevo, en_curso, en_espera, para_cerrar,
    // cerrado), priority, category, subject_id, staff_id, sectorial_id,
    // router_id, created_from / created_to (día de Bogotá, YYYY-MM-DD), search.
    getStatistics(params = {}) {
        return apiClient.get('/support/statistics', { params })
    },
    // CSV de TODOS los tickets del filtro, no de una página.
    exportTickets(params = {}) {
        return apiClient.get('/support/export', { params, responseType: 'blob' })
    },
    // Asuntos frecuentes del ISP. Leer: `ticket_view`; crear, renombrar,
    // ordenar, desactivar y borrar: `ticket_manage_catalogs`. Un asunto que ya
    // usaron tickets no se borra (409): se desactiva.
    getSubjects(params = {}) {
        return apiClient.get('/support/subjects', { params })
    },
    createSubject(data) {
        return apiClient.post('/support/subjects', data)
    },
    updateSubject(id, data) {
        return apiClient.put(`/support/subjects/${id}`, data)
    },
    deleteSubject(id) {
        return apiClient.delete(`/support/subjects/${id}`)
    },
    // El AUTOR no viaja en el cuerpo. Lo ponía el cliente leyéndolo de
    // localStorage —donde la sesión sólo está si se marcó «recordarme»— y sin
    // ese dato mandaba `user_id: 1`, que no existe: 422 en cada nota. Lo decide
    // el servidor a partir de la sesión, que además impide firmar por otro.
    addMessage(ticketId, message, isInternal = false) {
        return apiClient.post(`/support/${ticketId}/message`, {
            message,
            is_internal: isInternal,
        })
    },
    updateMessage(messageId, message) {
        return apiClient.put(`/support/messages/${messageId}`, { message })
    },
    deleteMessage(messageId) {
        return apiClient.delete(`/support/messages/${messageId}`)
    },
    // ── Workflow formal (Solicitud Maestra §7, §15, §18) ──
    //
    // El estado dejó de moverse por el `PUT` del formulario: una transición
    // valida el ESTADO ORIGEN contra la matriz del servidor. Y cerrar, proponer
    // cerrar y reabrir tienen cada uno su ruta, su permiso y sus requisitos.

    /** Qué puede hacer AHORA este usuario con este ticket. Lo decide el servidor. */
    getTransitions(ticketId) {
        return apiClient.get(`/support/${ticketId}/transitions`)
    },

    // `vinculo` lleva `duplicate_of_id` o `parent_ticket_id` cuando el destino
    // lo exige (KAN-129 R2b): el servidor lo dice en `requires_link` de cada destino.
    updateStatus(ticketId, status, reason = null, vinculo = {}) {
        return apiClient.patch(`/support/${ticketId}/status`, { status, ...(reason ? { reason } : {}), ...vinculo })
    },

    // KAN-129 R2b · Prevención de duplicados (§ 16): abiertos del cliente e
    // incidentes masivos activos sobre su infraestructura.
    openFor(params = {}) {
        return apiClient.get('/support/open-for', { params })
    },

    // KAN-129 R2b · Elementos de red del ISP, para radicar un incidente masivo.
    getNetworkElements() {
        return apiClient.get('/support/network-elements')
    },

    // KAN-129 R2b · Incidente padre, duplicados, asociados, reincidencia y afectación.
    getLinks(ticketId) {
        return apiClient.get(`/support/${ticketId}/links`)
    },

    /** Propuesta de cierre: NO cierra. Deja el ticket en observación. */
    // `extra` lleva, cuando hace falta, la justificacion de por que no hubo
    // medicion final (regla 5 del parrafo 15): `final_test_waiver_reason` y
    // `final_test_waiver_note`. Se manda en el mismo POST que el cierre porque
    // es ahi donde el documento la exige.
    proposeClosure(ticketId, reason, extra = {}) {
        return apiClient.post(`/support/${ticketId}/propose-closure`, { reason, ...extra })
    },

    closeTicket(ticketId, reason = null, extra = {}) {
        return apiClient.post(`/support/${ticketId}/close`, {
            ...(reason ? { reason } : {}),
            ...extra,
        })
    },

    /** Cierre especial: exige motivo y registra qué requisito faltó. */
    closeException(ticketId, reason) {
        return apiClient.post(`/support/${ticketId}/close-exception`, { reason })
    },

    reopen(ticketId, reason) {
        return apiClient.post(`/support/${ticketId}/reopen`, { reason })
    },
    generateCharge(ticketId, data) {
        return apiClient.post(`/support/${ticketId}/charge`, data)
    },
    // PR #3 · Historial inalterable. Sólo lectura: no hay create/update/delete
    // aquí ni en el backend, y el modelo lanza si alguien lo intenta.
    // PR F1 · Intervenciones tecnicas (seccion 14).
    //
    // Aqui NO hay metodo de borrado, y no es un olvido: una intervencion no se
    // borra. Si esta mal se reabre con motivo y se corrige, y la correccion
    // queda en el historial del ticket.
    // Personal para los desplegables de soporte. NO usar `api.staff.getAll()`
    // aquí: exige `view_staff`, que un técnico no tiene, y el desplegable salía
    // vacío. Cada fila trae `can_intervene` para filtrar «técnicos» por
    // capacidad y no por el nombre del rol.
    getStaffOptions() {
        return apiClient.get('/support/staff-options')
    },
    getInterventions(ticketId) {
        return apiClient.get(`/support/${ticketId}/interventions`)
    },
    createIntervention(ticketId, data) {
        return apiClient.post(`/support/${ticketId}/interventions`, data)
    },
    updateIntervention(ticketId, interventionId, data) {
        return apiClient.put(`/support/${ticketId}/interventions/${interventionId}`, data)
    },
    reopenIntervention(ticketId, interventionId, reason) {
        return apiClient.post(`/support/${ticketId}/interventions/${interventionId}/reopen`, { reason })
    },
    linkInterventionEvidence(ticketId, interventionId, data) {
        return apiClient.post(`/support/${ticketId}/interventions/${interventionId}/evidence`, data)
    },
    // PR F2 - mediciones tecnicas (secciones 12 y 13).
    //
    // Aqui tampoco hay metodo de borrado: una medicion es la constancia de lo
    // que se leyo, y el parrafo 15.5 la hace requisito de cierre. Si el valor
    // esta mal se corrige, y la correccion queda en el historial.
    getMeasurements(ticketId) {
        return apiClient.get(`/support/${ticketId}/measurements`)
    },
    createMeasurement(ticketId, data) {
        return apiClient.post(`/support/${ticketId}/measurements`, data)
    },
    updateMeasurement(ticketId, measurementId, data) {
        return apiClient.put(`/support/${ticketId}/measurements/${measurementId}`, data)
    },
    getHistory(ticketId, page = 1) {
        return apiClient.get(`/support/${ticketId}/history`, { params: { page } })
    },
    // Acuerdo de pago de un cargo: { installments_count (0 = quitar), installments_mode, installments_first_due_date }.
    updateChargeInstallments(ticketId, invoiceId, data) {
        return apiClient.put(`/support/${ticketId}/charges/${invoiceId}/installments`, data)
    },
    getCharges(ticketId) {
        return apiClient.get(`/support/${ticketId}/charges`)
    },
}
