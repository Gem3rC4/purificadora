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
const Rutinas = () => import('../paginas/pedidos/Rutinas.vue')
const FormularioPedido = () => import('../paginas/pedidos/FormularioPedido.vue')
const ListaGastos = () => import('../paginas/gastos/ListaGastos.vue')
const FormularioGasto = () => import('../paginas/gastos/FormularioGasto.vue')
const CategoriasGasto = () => import('../paginas/gastos/CategoriasGasto.vue')
const CuentasPorPagar = () => import('../paginas/gastos/CuentasPorPagar.vue')
const FichaProveedor = () => import('../paginas/gastos/FichaProveedor.vue')
const ListaEmpleados = () => import('../paginas/empleados/ListaEmpleados.vue')
const FormularioEmpleado = () => import('../paginas/empleados/FormularioEmpleado.vue')
const FichaEmpleado = () => import('../paginas/empleados/FichaEmpleado.vue')
const Reportes = () => import('../paginas/reportes/Reportes.vue')
const Corte = () => import('../paginas/reportes/Corte.vue')
const Garrafones = () => import('../paginas/garrafones/Garrafones.vue')
const Bodega = () => import('../paginas/inventario/Bodega.vue')
const Kardex = () => import('../paginas/inventario/Kardex.vue')
const MiCuenta = () => import('../paginas/MiCuenta.vue')
const CajaDePlanta = () => import('../paginas/caja/CajaDePlanta.vue')
const Planilla = () => import('../paginas/empleados/Planilla.vue')
const Asistencia = () => import('../paginas/empleados/Asistencia.vue')
const Asuetos = () => import('../paginas/empleados/Asuetos.vue')
const Bitacora = () => import('../paginas/configuracion/Bitacora.vue')
const Configuracion = () => import('../paginas/configuracion/Configuracion.vue')
const MiEmpresa = () => import('../paginas/configuracion/MiEmpresa.vue')
const ListaProductos = () => import('../paginas/configuracion/ListaProductos.vue')
const FormularioProducto = () => import('../paginas/configuracion/FormularioProducto.vue')
const CatalogoRutas = () => import('../paginas/configuracion/CatalogoRutas.vue')
const FormularioRuta = () => import('../paginas/configuracion/FormularioRuta.vue')
const Vehiculos = () => import('../paginas/configuracion/Vehiculos.vue')
const ListaUsuarios = () => import('../paginas/configuracion/ListaUsuarios.vue')
const FormularioUsuario = () => import('../paginas/configuracion/FormularioUsuario.vue')

// La app del repartidor: su propia estructura, pensada para el celular.
const MiRuta = () => import('../paginas/repartidor/MiRuta.vue')
const RegistrarEntrega = () => import('../paginas/repartidor/RegistrarEntrega.vue')
const VentaRapida = () => import('../paginas/repartidor/VentaRapida.vue')
const CobrarEnRuta = () => import('../paginas/repartidor/CobrarEnRuta.vue')
const CierreEnRuta = () => import('../paginas/repartidor/CierreEnRuta.vue')
const Pendientes = () => import('../paginas/repartidor/Pendientes.vue')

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
        {
            // Cada quien ve y cambia lo suyo, sea del puesto que sea.
            path: '/mi-cuenta',
            name: 'mi-cuenta',
            component: MiCuenta,
        },
        {
            path: '/caja',
            name: 'caja',
            component: CajaDePlanta,
            meta: { soloOficina: true },
        },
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
            path: '/pedidos/rutinas',
            name: 'rutinas',
            component: Rutinas,
            meta: { soloOficina: true },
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
            path: '/gastos/cuentas-por-pagar',
            name: 'cuentas-por-pagar',
            component: CuentasPorPagar,
            meta: { soloOficina: true },
        },
        {
            path: '/gastos/proveedores/:id(\\d+)',
            name: 'proveedor',
            component: FichaProveedor,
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
            path: '/empleados/planilla',
            name: 'planilla',
            component: Planilla,
            meta: { soloAdmin: true },
        },
        {
            path: '/empleados/asistencia',
            name: 'asistencia',
            component: Asistencia,
            meta: { soloAdmin: true },
        },
        {
            path: '/empleados/asuetos',
            name: 'asuetos',
            component: Asuetos,
            meta: { soloAdmin: true },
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
            path: '/reportes/corte',
            name: 'corte',
            component: Corte,
            meta: { soloOficina: true },
        },
        {
            path: '/garrafones',
            name: 'garrafones',
            component: Garrafones,
        },
        {
            path: '/bodega',
            name: 'bodega',
            component: Bodega,
            meta: { soloOficina: true },
        },
        {
            path: '/bodega/movimientos',
            name: 'movimientos-bodega',
            component: Kardex,
            meta: { soloOficina: true },
        },
        /*
         * La configuración es cosa del dueño: aquí se pone lo que hace que
         * el sistema sea de esta purificadora y no de otra.
         */
        {
            path: '/configuracion',
            name: 'configuracion',
            component: Configuracion,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/empresa',
            name: 'mi-empresa',
            component: MiEmpresa,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/productos',
            name: 'productos',
            component: ListaProductos,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/productos/nuevo',
            name: 'producto-nuevo',
            component: FormularioProducto,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/productos/:id(\\d+)/editar',
            name: 'producto-editar',
            component: FormularioProducto,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/rutas',
            name: 'catalogo-rutas',
            component: CatalogoRutas,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/rutas/nueva',
            name: 'ruta-nueva',
            component: FormularioRuta,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/rutas/:id(\\d+)/editar',
            name: 'ruta-editar',
            component: FormularioRuta,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/vehiculos',
            name: 'vehiculos',
            component: Vehiculos,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/usuarios',
            name: 'usuarios',
            component: ListaUsuarios,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/usuarios/nuevo',
            name: 'usuario-nuevo',
            component: FormularioUsuario,
            meta: { soloAdmin: true },
        },
        {
            path: '/configuracion/usuarios/:id(\\d+)/editar',
            name: 'usuario-editar',
            component: FormularioUsuario,
            meta: { soloAdmin: true },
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
            path: '/configuracion/bitacora',
            name: 'bitacora',
            component: Bitacora,
            meta: { soloAdmin: true },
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

    /*
     * Configurar la purificadora —precios, cuentas, sus datos— es del
     * dueño. Sin esto, quien atiende el mostrador podría cambiarse el rol
     * escribiendo la dirección a mano.
     */
    if (destino.meta.soloAdmin && !sesion.esAdmin) {
        return { name: sesion.esRepartidor ? 'mi-ruta' : 'inicio' }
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
