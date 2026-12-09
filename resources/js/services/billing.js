import { apiClient } from './api'

export default {
  // List Invoices
  getInvoices(params = {}) {
    return apiClient.get('/billing/invoices', { params })
  },

  // Single Invoice
  getInvoice(id) {
    return apiClient.get(`/billing/invoices/${id}`)
  },

  // Create Manual (Draft)
  createInvoice(data) {
    return apiClient.post('/billing/invoices', data)
  },

  // Update Invoice
  updateInvoice(id, data) {
    return apiClient.put(`/billing/invoices/${id}`, data)
  },

  // Mark Invoice as unpaid (reverses its payments, restores balance)
  markUnpaid(id) {
    return apiClient.post(`/billing/invoices/${id}/mark-unpaid`)
  },

  // Delete Invoice: SÓLO un borrador sin número y sin ticket. El backend
  // rechaza cualquier otra con 422 y `error: invoice_deletion_blocked`.
  // En la práctica no hay ninguna: toda factura nace con número y en `issued`.
  deleteInvoice(id) {
    return apiClient.delete(`/billing/invoices/${id}`)
  },

  // ANULAR: lo que sustituye al borrado. Conserva número, importes, titular,
  // fechas y el vínculo con el ticket; sólo deja la factura sin efecto.
  // `reason` es obligatorio (10–500) y queda en `audit_logs` con el actor.
  voidInvoice(id, reason) {
    return apiClient.post(`/billing/invoices/${id}/void`, { reason })
  },

  // Add Items
  addItems(id, data) {
    return apiClient.post(`/billing/invoices/${id}/items`, data)
  },

  // Download PDF
  downloadPdf(id) {
    return apiClient.get(`/billing/invoices/${id}/pdf`, {
      responseType: 'blob'
    })
  },

  // Exportación a CSV: mismos filtros que el listado, pero SIN paginar — el
  // archivo cubre todo el filtro, no la página visible.
  exportInvoices(params = {}) {
    return apiClient.get('/billing/invoices/export', { params, responseType: 'blob' })
  },

  exportPayments(params = {}) {
    return apiClient.get('/billing/payments/export', { params, responseType: 'blob' })
  },

  // Register Payment
  registerPayment(data) {
    return apiClient.post('/billing/payments', data)
  },

  // ¿Cómo va la reconexión que disparó este pago? (KAN-128). Sólo lectura.
  getPaymentReconnection(id) {
    return apiClient.get(`/billing/payments/${id}/reconnection`)
  },

  // Update Payment
  updatePayment(id, data) {
    return apiClient.put(`/billing/payments/${id}`, data)
  },

  // Delete Payment
  deletePayment(id) {
    return apiClient.delete(`/billing/payments/${id}`)
  },

  // Customer Balance
  getBalance(customerId) {
    return apiClient.get(`/billing/customers/${customerId}/balance`)
  },

  // Adjust credit balance (manual correction)
  updateCredit(customerId, creditBalance, reason = '') {
    return apiClient.patch(`/billing/customers/${customerId}/credit`, { credit_balance: creditBalance, reason })
  },

  // Extracto del saldo a favor: de dónde salió y en qué facturas se gastó.
  // Devuelve además el contraste entre el libro y el saldo cacheado, para que
  // un descuadre se vea en pantalla y no en el mostrador.
  getCreditMovements(customerId) {
    return apiClient.get(`/billing/customers/${customerId}/credit-movements`)
  },

  // month en formato YYYY-MM; sin él, el backend responde el mes en curso.
  // El tenant NO se envía: lo deduce del usuario autenticado.
  getStats(month = null) {
    return apiClient.get('/billing/stats', { params: month ? { month } : {} })
  },

  // List Payments
  getPayments(params = {}) {
    return apiClient.get('/billing/payments', { params })
  },

  // Admin: Run Monthly
  runMonthly(period) {
    return apiClient.post('/billing/run-monthly', { period })
  },

  // Admin: Run Overdue Process
  runOverdue() {
    return apiClient.post('/billing/run-overdue')
  },

  // Send Payment Reminder
  sendReminder(invoiceId) {
    return apiClient.post(`/billing/invoices/${invoiceId}/send-reminder`)
  },

  // Send Bulk Reminders
  sendBulkReminders(invoiceIds) {
    return apiClient.post('/billing/invoices/bulk-reminders', { invoice_ids: invoiceIds })
  },

  // Check WhatsApp configuration status
  getWhatsAppStatus() {
    return apiClient.get('/billing/whatsapp-status')
  },

  // Create additional charge (not linked to a ticket)
  storeAdditionalCharge(data) {
    return apiClient.post('/billing/additional-charges', data)
  },

  // ── Tipos de factura (catálogo: equipos, TV, reconexión...) ──
  getInvoiceTypes() {
    return apiClient.get('/billing/invoice-types')
  },

  createInvoiceType(data) {
    return apiClient.post('/billing/invoice-types', data)
  },

  updateInvoiceType(id, data) {
    return apiClient.put(`/billing/invoice-types/${id}`, data)
  },

  deleteInvoiceType(id) {
    return apiClient.delete(`/billing/invoice-types/${id}`)
  },

  // ── Failover: billing action logs ─────────────────────
  getActionLogs(params = {}) {
    return apiClient.get('/billing/action-logs', { params })
  },

  getActionLogStats(params = {}) {
    return apiClient.get('/billing/action-logs/stats', { params })
  },

  retryActionLog(id) {
    return apiClient.post(`/billing/action-logs/${id}/retry`)
  },

  retryAllActionLogs(period = null) {
    return apiClient.post('/billing/action-logs/retry-all', period ? { period } : {})
  },

  // ── Failover de cortes: suspension action logs (sync RB) ──
  getSuspensionLogs(params = {}) {
    return apiClient.get('/billing/suspension-logs', { params })
  },

  getSuspensionLogStats(params = {}) {
    return apiClient.get('/billing/suspension-logs/stats', { params })
  },

  retrySuspensionLog(id) {
    return apiClient.post(`/billing/suspension-logs/${id}/retry`)
  },

  reconcileSuspensions(routerId = null) {
    return apiClient.post('/billing/suspension-logs/reconcile', routerId ? { router_id: routerId } : {})
  },
}
