import { createRouter, createWebHistory } from 'vue-router'
import { usarSesion } from '../almacenes/sesion'
import { cuandoCaduqueLaSesion } from '../lib/api'

const Entrar = () => import('../paginas/Entrar.vue')
const Inicio = () => import('../paginas/Inicio.vue')
const EnConstruccion = () => import('../paginas/EnConstruccion.vue')

/** Los módulos que todavía no tienen pantalla, pero sí lugar en el menú. */
const modulosPendientes = [
    ['ventas', 'Ventas'],
    ['pedidos', 'Pedidos'],
    ['rutas', 'Rutas y repartidores'],
    ['clientes', 'Clientes'],
    ['garrafones', 'Garrafones'],
    ['creditos', 'Créditos y cobros'],
    ['empleados', 'Empleados'],
    ['gastos', 'Gastos'],
    ['reportes', 'Reportes'],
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
