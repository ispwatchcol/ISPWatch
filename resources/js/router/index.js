import { createRouter, createWebHistory } from 'vue-router';

// All page imports are lazy-loaded for optimal code-splitting
const routes = [
  // ─── PUBLIC ROUTES ───
  {
    path: '/',
    name: 'Login',
    component: () => import('@/pages/Login.vue'),
    meta: { title: 'Acceso' },
  },
  {
    path: '/register',
    name: 'Register',
    component: () => import('@/pages/Register.vue'),
    meta: { title: 'Registro' },
  },
  {
    path: '/resend-verification',
    name: 'ResendVerification',
    component: () => import('@/pages/ResendVerification.vue'),
    meta: { title: 'Verificación' },
  },
  {
    // Firma remota del contrato. Sin layout y sin requiresAuth a propósito: la
    // abre el CLIENTE FINAL desde un WhatsApp o un correo, no tiene cuenta en
    // el panel y no debe ver ni el sidebar ni nada del ISP.
    path: '/firmar/:token',
    name: 'PublicContractSign',
    component: () => import('@/pages/PublicContractSign.vue'),
    meta: { title: 'Firmar contrato' },
  },

  // ─── DASHBOARD ───
  {
    path: '/dashboard',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'Dashboard',
        component: () => import('@/pages/Dashboard.vue'),
        meta: { title: 'Panel' },
      },
    ],
  },

  // ─── STAFF ───
  {
    path: '/staff',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_staff' },
    children: [
      {
        path: '',
        name: 'Staff',
        component: () => import('@/pages/Staff.vue'),
        meta: { title: 'Personal', permission: 'view_staff' },
      },
      {
        path: 'create',
        name: 'StaffNew',
        component: () => import('@/pages/StaffNew.vue'),
        meta: { title: 'Nuevo Personal', permission: 'view_staff' },
      },
      {
        path: ':id/edit',
        name: 'StaffEdit',
        component: () => import('@/pages/EditStaff.vue'),
        meta: { title: 'Editar Personal', permission: 'view_staff' },
      },
    ],
  },

  // ─── ROLES ───
  {
    path: '/roles',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'RolesManagement',
        component: () => import('@/pages/RolesManagement.vue'),
        meta: { title: 'Administración de Roles' },
      },
    ],
  },

  // ─── ROUTERS ───
  {
    path: '/routers',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'manage_routers' },
    children: [
      {
        path: '',
        name: 'Routers',
        component: () => import('@/pages/Routers.vue'),
        meta: { title: 'Routers', permission: 'manage_routers' },
      },
      {
        path: 'add',
        name: 'RouterAdd',
        component: () => import('@/pages/RouterAdd.vue'),
        meta: { title: 'Nuevo Router', permission: 'manage_routers' },
      },
      {
        path: ':id/edit',
        name: 'RouterEdit',
        component: () => import('@/pages/RouterEdit.vue'),
        meta: { title: 'Editar Router', permission: 'manage_routers' },
      },
    ],
  },

  // ─── PLANS ───
  {
    path: '/planes',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_plans' },
    children: [
      {
        path: '',
        name: 'PlanList',
        component: () => import('@/pages/PlanList.vue'),
        meta: { title: 'Planes', permission: 'view_plans' },
      },
      {
        path: 'create',
        name: 'PlanCreate',
        component: () => import('@/pages/PlanCreate.vue'),
        meta: { title: 'Nuevo Plan', permission: 'view_plans' },
      },
      {
        path: ':id/edit',
        name: 'plan-edit',
        component: () => import('@/pages/PlanEdit.vue'),
        props: true,
        meta: { title: 'Editar Plan', permission: 'view_plans' },
      },
    ],
  },

  // ─── CUSTOMERS ───
  {
    path: '/customers',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_clients' },
    children: [
      {
        path: '',
        name: 'Customers',
        component: () => import('@/pages/Customers.vue'),
        meta: { title: 'Clientes', permission: 'view_clients' },
      },
      {
        path: 'create',
        name: 'CustomerAdd',
        component: () => import('@/pages/CustomerAdd.vue'),
        meta: { title: 'Nuevo Cliente', permission: 'add_clients' },
      },
      {
        path: ':id/edit',
        name: 'CustomerEdit',
        component: () => import('@/pages/CustomerEdit.vue'),
        meta: { title: 'Editar Cliente', permission: 'view_clients' },
      },
      {
        path: 'statistics',
        name: 'CustomerStatistics',
        component: () => import('@/pages/CustomerStatistics.vue'),
        meta: { title: 'Estadísticas', permission: 'view_clients' },
      },
      {
        path: 'map',
        name: 'CustomerMap',
        component: () => import('@/pages/CustomerMap.vue'),
        meta: { title: 'Mapa', permission: 'view_clients' },
      },
    ],
  },

  // ─── SECTORIALS ───
  {
    path: '/sectorials',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_sectorials' },
    children: [
      {
        path: '',
        name: 'Sectorials',
        component: () => import('@/pages/Sectorial.vue'),
        meta: { title: 'Sectoriales', permission: 'view_sectorials' },
      },
      {
        path: 'create',
        name: 'SectorialAdd',
        component: () => import('@/pages/SectorialAdd.vue'),
        meta: { title: 'Nueva Sectorial', permission: 'view_sectorials' },
      },
      {
        path: 'topology',
        name: 'FiberTopology',
        component: () => import('@/pages/FiberTopology.vue'),
        meta: { title: 'Topología FTTH', permission: 'view_sectorials' },
      },
      {
        path: ':id/edit',
        name: 'SectorialEdit',
        component: () => import('@/pages/SectorialEdit.vue'),
        meta: { title: 'Editar Sectorial', permission: 'view_sectorials' },
      },
      {
        path: ':id',
        name: 'SectorialDetail',
        component: () => import('@/pages/SectorialDetail.vue'),
        meta: { title: 'Detalle de Elemento', permission: 'view_sectorials' },
      },
    ],
  },

  // ─── INSTALLATIONS ───
  {
    path: '/installations',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_support' },
    children: [
      {
        path: '',
        name: 'Installations',
        component: () => import('@/pages/Installations.vue'),
        meta: { title: 'Instalaciones', permission: 'view_support' },
      },
      {
        path: ':id',
        name: 'InstallationDetail',
        component: () => import('@/pages/InstallationDetail.vue'),
        meta: { title: 'Detalle de instalación', permission: 'view_support' },
      },
    ],
  },

  // ─── SUPPORT ───
  {
    // PR B · Cada pantalla exige su capacidad concreta en vez del `view_support`
    // paraguas. El router sólo decide qué se PINTA; quien autoriza de verdad es
    // el backend, que exige el mismo permiso en cada ruta de la API.
    path: '/support',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'ticket_view' },
    children: [
      {
        path: '',
        name: 'Support',
        component: () => import('@/pages/Support.vue'),
        meta: { permission: 'ticket_view', title: 'Soporte' },
      },
      {
        path: 'create',
        name: 'SupportCreate',
        component: () => import('@/pages/SupportCreate.vue'),
        meta: { permission: 'ticket_create', title: 'Nuevo Ticket' },
      },
      {
        path: ':id',
        name: 'SupportDetail',
        component: () => import('@/pages/SupportDetail.vue'),
        meta: { title: 'Ticket', permission: 'ticket_view', remountOnChange: true },
      },
      {
        path: ':id/edit',
        name: 'SupportEdit',
        component: () => import('@/pages/SupportEdit.vue'),
        meta: { permission: 'ticket_edit', title: 'Editar Ticket' },
      },
      {
        path: 'statistics',
        name: 'SupportStatistics',
        component: () => import('@/pages/SupportStatistics.vue'),
        meta: { permission: 'ticket_export', title: 'Estadísticas Soporte' },
      },
    ],
  },

  // ─── BILLING ───
  {
    path: '/billing',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_billing' },
    children: [
      {
        path: '',
        name: 'BillingDashboard',
        component: () => import('@/pages/Billing/BillingDashboard.vue'),
        meta: { title: 'Facturación', permission: 'view_billing' },
      },
      {
        path: 'dashboard',
        redirect: { name: 'BillingDashboard' },
      },
      {
        path: 'invoices',
        name: 'InvoicesList',
        component: () => import('@/pages/Billing/InvoicesList.vue'),
        meta: { title: 'Facturas', permission: 'view_billing' },
      },
      {
        path: 'invoices/:id',
        name: 'InvoiceDetail',
        component: () => import('@/pages/Billing/InvoiceDetail.vue'),
        meta: { title: 'Factura', permission: 'view_billing' },
      },
      {
        path: 'invoices/:id/edit',
        name: 'InvoiceEdit',
        component: () => import('@/pages/Billing/InvoiceEdit.vue'),
        meta: { title: 'Editar Factura', permission: 'view_billing' },
      },
      {
        path: 'payments',
        name: 'PaymentsList',
        component: () => import('@/pages/Billing/PaymentsList.vue'),
        meta: { title: 'Pagos', permission: 'view_billing' },
      },
      {
        path: 'payments/new',
        name: 'RegisterPayment',
        component: () => import('@/pages/Billing/RegisterPayment.vue'),
        meta: { title: 'Registrar Pago', permission: 'register_payments' },
      },
      {
        path: 'payment-methods',
        name: 'PaymentMethods',
        component: () => import('@/pages/Billing/PaymentMethods.vue'),
        meta: { title: 'Formas de Pago', permission: 'view_billing' },
      },
      {
        path: 'invoice-types',
        name: 'InvoiceTypes',
        component: () => import('@/pages/Billing/InvoiceTypes.vue'),
        meta: { title: 'Tipos de Factura', permission: 'view_billing' },
      },
      {
        path: 'additional-charges',
        name: 'AdditionalCharges',
        component: () => import('@/pages/Billing/AdditionalCharges.vue'),
        meta: { title: 'Servicios Adicionales', permission: 'view_billing' },
      },
    ],
  },

  // ─── MASS ACTIONS ───
  {
    path: '/mass-actions',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'execute_mass_actions' },
    children: [
      {
        path: '',
        name: 'MassActions',
        component: () => import('@/pages/MassActions.vue'),
        meta: { title: 'Acciones Masivas', permission: 'execute_mass_actions' },
      },
    ],
  },

  {
    path: '/inventory',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_inventory' },
    children: [
      {
        path: '',
        name: 'Inventory',
        component: () => import('@/pages/Inventory.vue'),
        meta: { title: 'Inventario', permission: 'view_inventory' },
      },
      // Lo que tiene asignado el usuario, y nada más (§ 138). El técnico entra
      // con `view_own_inventory`, sin ver bodegas ni lo de los demás.
      {
        path: 'mine',
        name: 'InventoryMine',
        component: () => import('@/pages/InventoryMine.vue'),
        meta: { title: 'Mis equipos', permission: ['view_own_inventory', 'view_inventory'] },
      },
      // Un solo sitio por donde entra mercancía: equipos con serial y material
      // por cantidad, varios a la vez. Reemplaza «Agregar equipo con serial»,
      // «Agregar material» y la «Entrada de material» de Entregas y traspasos.
      {
        path: 'ingreso',
        name: 'InventoryIntake',
        component: () => import('@/pages/InventoryIntake.vue'),
        meta: { title: 'Ingresar al inventario', permission: 'view_inventory' },
      },
      // Enlaces y marcadores viejos del alta de un equipo.
      {
        path: 'create',
        name: 'InventoryCreate',
        redirect: { name: 'InventoryIntake', query: { tipo: 'equipo' } },
      },
      {
        path: ':id/edit',
        name: 'InventoryEdit',
        component: () => import('@/pages/InventoryForm.vue'),
        meta: { title: 'Editar equipo', permission: 'view_inventory' },
      },
      {
        path: 'stocks',
        name: 'InventoryStocks',
        component: () => import('@/pages/StockList.vue'),
        meta: { title: 'Stocks', permission: 'view_inventory' },
      },
      {
        path: 'providers',
        name: 'InventoryProviders',
        component: () => import('@/pages/ProviderList.vue'),
        meta: { title: 'Proveedores', permission: 'view_inventory' },
      },
      {
        path: 'branches',
        name: 'InventoryBranches',
        component: () => import('@/pages/BranchList.vue'),
        meta: { title: 'Sucursales', permission: 'view_inventory' },
      },
      {
        path: 'transfers',
        name: 'InventoryTransfers',
        component: () => import('@/pages/InventoryTransfers.vue'),
        meta: { title: 'Entregas y traspasos', permission: 'view_inventory' },
        // La «Entrada de material» se mudó a Ingresar al inventario: los enlaces
        // viejos (?entrada=<id> o #entrada) llegan allá con el material elegido.
        beforeEnter: (to) => {
          if (to.query.entrada || to.hash === '#entrada') {
            return {
              name: 'InventoryIntake',
              query: { tipo: 'material', ...(to.query.entrada ? { material: to.query.entrada } : {}) },
            }
          }
          return true
        },
      },
      {
        path: 'movements',
        name: 'InventoryMovements',
        component: () => import('@/pages/InventoryMovements.vue'),
        meta: { title: 'Movimientos', permission: 'view_inventory' },
      },
    ],
  },

  {
    path: '/expenses',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_expenses' },
    children: [
      {
        path: '',
        name: 'Expenses',
        component: () => import('@/pages/Expenses.vue'),
        meta: { title: 'Gastos', permission: 'view_expenses' },
      },
      {
        path: 'categories',
        name: 'ExpenseCategories',
        component: () => import('@/pages/ExpenseCategories.vue'),
        meta: { title: 'Categorías de Gasto', permission: 'view_expenses' },
      },
    ],
  },

  // ─── SETTINGS ───
  {
    path: '/settings',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true, permission: 'view_settings' },
    children: [
      {
        path: '',
        name: 'Settings',
        component: () => import('@/pages/Settings.vue'),
        meta: { title: 'Configuración', permission: 'view_settings' },
      },
    ],
  },

  // ─── MANUAL ───
  {
    path: '/manual',
    component: () => import('@/layouts/DefaultLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'Manual',
        component: () => import('@/pages/Manual.vue'),
        meta: { title: 'Manual' },
      },
    ],
  },

  // ─── 404 ───
  {
    path: '/:pathMatch(.*)*',
    name: 'NotFound',
    component: () => import('@/pages/NotFound.vue'),
    meta: { title: 'Página no encontrada' },
  },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

// ─── NAVIGATION GUARD ───
// Uses Pinia auth store for centralized session validation
import { useAuthStore } from '@/stores/auth';

router.beforeEach((to, _from, next) => {
  const auth = useAuthStore();

  if (!auth.user) {
    auth.loadFromStorage();
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return next({ name: 'Login' });
  }

  if (to.name === 'Login' && auth.isAuthenticated) {
    return next({ name: 'Dashboard' });
  }

  if (to.meta.requiresStaff && !auth.isStaffOrAdmin) {
    return next({ name: 'Dashboard' });
  }

  // `permission` admite uno o varios (semántica OR, como CheckPermission):
  // «Mis equipos» se abre con `view_own_inventory` o con `view_inventory`.
  if (to.meta.permission && ![].concat(to.meta.permission).some((p) => auth.hasPermission(p))) {
    return next({ name: 'Dashboard' });
  }

  const pageTitle = to.meta.title;
  document.title = pageTitle ? `ISPWatch | ${pageTitle}` : 'ISPWatch';

  next();
});

export default router;
