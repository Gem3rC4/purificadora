import { createRouter, createWebHistory } from 'vue-router'
import { usarSesion } from '../almacenes/sesion'
import { cuandoCaduqueLaSesion } from '../lib/api'

const Entrar = () => import('../paginas/Entrar.vue')
const Inicio = () => import('../paginas/Inicio.vue')
const EnConstruccion = () => import('../paginas/EnConstruccion.vue')
const ListaClientes = () => import('../paginas/clientes/ListaClientes.vue')
const FormularioCliente = () => import('../paginas/clientes/FormularioCliente.vue')
const FichaCliente = () => import('../paginas/clientes/FichaCliente.vue')
const ListaVentas = () => import('../paginas/ventas/ListaVentas.vue')
const NuevaVenta = () => import('../paginas/ventas/NuevaVenta.vue')
const FichaVenta = () => import('../paginas/ventas/FichaVenta.vue')
const ListaRutas = () => import('../paginas/rutas/ListaRutas.vue')
const CargarCamion = () => import('../paginas/rutas/CargarCamion.vue')
const CuadreDeRuta = () => import('../paginas/rutas/CuadreDeRuta.vue')
const Cartera = () => import('../paginas/creditos/Cartera.vue')
const RegistrarCobro = () => import('../paginas/creditos/RegistrarCobro.vue')
const ListaCobros = () => import('../paginas/creditos/ListaCobros.vue')
const ListaPedidos = () => import('../paginas/pedidos/ListaPedidos.vue')
const FormularioPedido = () => import('../paginas/pedidos/FormularioPedido.vue')
const ListaGastos = () => import('../paginas/gastos/ListaGastos.vue')
const FormularioGasto = () => import('../paginas/gastos/FormularioGasto.vue')
const CategoriasGasto = () => import('../paginas/gastos/CategoriasGasto.vue')
const ListaEmpleados = () => import('../paginas/empleados/ListaEmpleados.vue')
const FormularioEmpleado = () => import('../paginas/empleados/FormularioEmpleado.vue')
const FichaEmpleado = () => import('../paginas/empleados/FichaEmpleado.vue')
const Reportes = () => import('../paginas/reportes/Reportes.vue')
const Garrafones = () => import('../paginas/garrafones/Garrafones.vue')

// La app del repartidor: su propia estructura, pensada para el celular.
const MiRuta = () => import('../paginas/repartidor/MiRuta.vue')
const RegistrarEntrega = () => import('../paginas/repartidor/RegistrarEntrega.vue')
const VentaRapida = () => import('../paginas/repartidor/VentaRapida.vue')
const CobrarEnRuta = () => import('../paginas/repartidor/CobrarEnRuta.vue')
const CierreEnRuta = () => import('../paginas/repartidor/CierreEnRuta.vue')
const Pendientes = () => import('../paginas/repartidor/Pendientes.vue')

/** Los módulos que todavía no tienen pantalla, pero sí lugar en el menú. */
const modulosPendientes = [
    ['configuracion', 'Configuración'],
]

const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: '/entrar',
            name: 'entrar',
            component: Entrar,
            meta: { publica: true },
        },
        {
            path: '/',
            name: 'inicio',
            component: Inicio,
        },
        ...modulosPendientes.map(([ruta, titulo]) => ({
            path: `/${ruta}`,
            name: ruta,
            component: EnConstruccion,
            props: { titulo },
        })),
        {
            path: '/clientes',
            name: 'clientes',
            component: ListaClientes,
        },
        {
            path: '/clientes/nuevo',
            name: 'cliente-nuevo',
            component: FormularioCliente,
            meta: { soloOficina: true },
        },
        {
            path: '/clientes/:id(\\d+)',
            name: 'cliente',
            component: FichaCliente,
        },
        {
            path: '/clientes/:id(\\d+)/editar',
            name: 'cliente-editar',
            component: FormularioCliente,
            meta: { soloOficina: true },
        },
        {
            path: '/ventas',
            name: 'ventas',
            component: ListaVentas,
        },
        {
            path: '/ventas/nueva',
            name: 'venta-nueva',
            component: NuevaVenta,
        },
        {
            path: '/ventas/:id(\\d+)',
            name: 'venta',
            component: FichaVenta,
        },
        {
            path: '/rutas',
            name: 'rutas',
            component: ListaRutas,
        },
        {
            path: '/rutas/cargar',
            name: 'cargar-camion',
            component: CargarCamion,
            meta: { soloOficina: true },
        },
        {
            path: '/rutas/jornada/:id(\\d+)',
            name: 'cuadre',
            component: CuadreDeRuta,
        },
        {
            path: '/creditos',
            name: 'creditos',
            component: Cartera,
            meta: { soloOficina: true },
        },
        {
            path: '/creditos/cobrar',
            name: 'cobrar',
            component: RegistrarCobro,
        },
        {
            path: '/creditos/cobros',
            name: 'cobros',
            component: ListaCobros,
        },
        {
            path: '/pedidos',
            name: 'pedidos',
            component: ListaPedidos,
        },
        {
            path: '/pedidos/nuevo',
            name: 'pedido-nuevo',
            component: FormularioPedido,
        },
        {
            path: '/gastos',
            name: 'gastos',
            component: ListaGastos,
        },
        {
            path: '/gastos/nuevo',
            name: 'gasto-nuevo',
            component: FormularioGasto,
        },
        {
            path: '/gastos/:id(\\d+)/editar',
            name: 'gasto-editar',
            component: FormularioGasto,
            meta: { soloOficina: true },
        },
        {
            path: '/gastos/categorias',
            name: 'categorias-gasto',
            component: CategoriasGasto,
            meta: { soloOficina: true },
        },
        {
            path: '/empleados',
            name: 'empleados',
            component: ListaEmpleados,
        },
        {
            path: '/empleados/nuevo',
            name: 'empleado-nuevo',
            component: FormularioEmpleado,
            meta: { soloOficina: true },
        },
        {
            path: '/empleados/:id(\\d+)',
            name: 'empleado',
            component: FichaEmpleado,
        },
        {
            path: '/empleados/:id(\\d+)/editar',
            name: 'empleado-editar',
            component: FormularioEmpleado,
            meta: { soloOficina: true },
        },
        {
            path: '/reportes',
            name: 'reportes',
            component: Reportes,
        },
        {
            path: '/garrafones',
            name: 'garrafones',
            component: Garrafones,
        },
        /*
         * Todo lo que cuelga de /ruta usa la estructura del celular. El
         * repartidor entra aquí y no sale.
         */
        {
            path: '/ruta',
            name: 'mi-ruta',
            component: MiRuta,
            meta: { repartidor: true },
        },
        {
            path: '/ruta/entrega/:cliente(\\d+)',
            name: 'entrega',
            component: RegistrarEntrega,
            meta: { repartidor: true },
        },
        {
            path: '/ruta/venta',
            name: 'venta-rapida',
            component: VentaRapida,
            meta: { repartidor: true },
        },
        {
            path: '/ruta/cobrar',
            name: 'cobrar-en-ruta',
            component: CobrarEnRuta,
            meta: { repartidor: true },
        },
        {
            path: '/ruta/cierre',
            name: 'cierre-en-ruta',
            component: CierreEnRuta,
            meta: { repartidor: true },
        },
        {
            path: '/ruta/pendientes',
            name: 'pendientes',
            component: Pendientes,
            meta: { repartidor: true },
        },
        {
            path: '/:pathMatch(.*)*',
            name: 'no-encontrada',
            component: EnConstruccion,
            props: { titulo: 'Página no encontrada' },
        },
    ],
})

router.beforeEach(async (destino) => {
    const sesion = usarSesion()

    if (destino.meta.publica) {
        return sesion.autenticado ? { name: 'inicio' } : true
    }

    if (!sesion.autenticado) {
        return { name: 'entrar', query: { volver: destino.fullPath } }
    }

    try {
        await sesion.cargarPerfil()
    } catch {
        sesion.olvidar()

        return { name: 'entrar' }
    }

    // Dar de alta y corregir es trabajo de oficina, no de ruta.
    if (destino.meta.soloOficina && sesion.esRepartidor) {
        return { name: 'clientes' }
    }

    return true
})

// Si el servidor rechaza el token a media sesión, se vuelve al login.
cuandoCaduqueLaSesion(() => {
    const sesion = usarSesion()
    sesion.olvidar()

    if (router.currentRoute.value.name !== 'entrar') {
        router.push({ name: 'entrar' })
    }
})

export default router
