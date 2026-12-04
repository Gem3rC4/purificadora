<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { usarSesion } from '../almacenes/sesion'
import { iniciales, plural } from '../lib/formato'
import Gota from './Gota.vue'
import Icono from './Icono.vue'

defineProps({
    abierto: { type: Boolean, default: false },
})

const emit = defineEmits(['cerrar'])

const sesion = usarSesion()
const router = useRouter()

const SECCIONES = [
    { ruta: '/', nombre: 'Inicio', icono: 'casa', roles: ['admin', 'superadmin', 'operador'] },
    { ruta: '/ventas', nombre: 'Ventas', icono: 'recibo' },
    { ruta: '/pedidos', nombre: 'Pedidos', icono: 'lista' },
    { ruta: '/rutas', nombre: 'Rutas y repartidores', icono: 'camion' },
    { ruta: '/clientes', nombre: 'Clientes', icono: 'personas' },
    { ruta: '/garrafones', nombre: 'Garrafones', icono: 'gota' },
    { ruta: '/bodega', nombre: 'Bodega', icono: 'caja', roles: ['admin', 'superadmin', 'operador'] },
    { ruta: '/creditos', nombre: 'Créditos y cobros', icono: 'cartera' },
    { ruta: '/empleados', nombre: 'Empleados', icono: 'credencial', roles: ['admin', 'superadmin'] },
    { ruta: '/gastos', nombre: 'Gastos', icono: 'dinero', roles: ['admin', 'superadmin', 'operador'] },
    { ruta: '/caja', nombre: 'Caja del mostrador', icono: 'caja-fuerte', roles: ['admin', 'superadmin', 'operador'] },
    { ruta: '/reportes', nombre: 'Reportes', icono: 'grafica', roles: ['admin', 'superadmin'] },
    { ruta: '/configuracion', nombre: 'Configuración', icono: 'ajustes', roles: ['admin', 'superadmin'] },
]

// El menú solo enseña lo que el rol puede abrir: nada de puertas cerradas.
const secciones = computed(() =>
    SECCIONES.filter((seccion) => !seccion.roles || seccion.roles.includes(sesion.usuario?.rol)),
)

async function cerrarSesion() {
    const faltan = await sesion.faltaPorEnviar()

    if (faltan > 0) {
        const seguro = window.confirm(
            `Quedan ${plural(faltan, 'registro')} sin mandar a la planta. Si cierra sesión se pierden. ¿Salir de todos modos?`,
        )

        if (! seguro) {
            return
        }
    }

    await sesion.salir()
    router.push('/entrar')
}

const etiquetaDelRol = computed(() => ({
    superadmin: 'Administrador del sistema',
    admin: 'Administrador',
    operador: 'Mostrador',
    repartidor: 'Repartidor',
}[sesion.usuario?.rol] ?? ''))
</script>

<template>
    <!-- Capa oscura en celular, para cerrar tocando fuera del menú. -->
    <div
        v-if="abierto"
        class="no-imprimir fixed inset-0 z-30 bg-agua-950/60 lg:hidden"
        @click="emit('cerrar')"
    />

    <aside
        class="no-imprimir fixed inset-y-0 left-0 z-40 flex w-72 flex-col bg-agua-950 transition-transform duration-200 lg:translate-x-0"
        :class="abierto ? 'translate-x-0' : '-translate-x-full'"
    >
        <div class="flex items-center gap-3 px-6 py-6">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-marca-500 text-white">
                <Gota clase="size-6" />
            </span>
            <div class="min-w-0">
                <p class="truncate text-lg font-bold text-white">AquaGestión</p>
                <p class="truncate text-xs text-marca-200">
                    {{ sesion.empresa?.nombre ?? '—' }}
                </p>
            </div>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 pb-4">
            <ul class="flex flex-col gap-0.5">
                <li v-for="seccion in secciones" :key="seccion.ruta">
                    <RouterLink
                        :to="seccion.ruta"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-marca-100/80 transition hover:bg-agua-800 hover:text-white"
                        active-class="bg-marca-600 text-white hover:bg-marca-600"
                        @click="emit('cerrar')"
                    >
                        <Icono :nombre="seccion.icono" clase="size-5 shrink-0" />
                        <span class="truncate">{{ seccion.nombre }}</span>
                    </RouterLink>
                </li>
            </ul>
        </nav>

        <div class="border-t border-agua-800 p-4">
            <div class="flex items-center gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-agua-700 text-sm font-semibold text-marca-100">
                    {{ iniciales(sesion.usuario?.nombre) }}
                </span>
                <!-- El nombre lleva a su cuenta: ahí cambia su contraseña. -->
                <RouterLink
                    to="/mi-cuenta"
                    class="min-w-0 flex-1 rounded-lg px-1 py-1 transition hover:bg-agua-800"
                    @click="emit('cerrar')"
                >
                    <p class="truncate text-sm font-semibold text-white">{{ sesion.usuario?.nombre }}</p>
                    <p class="truncate text-xs text-marca-200">{{ etiquetaDelRol }}</p>
                </RouterLink>
                <button
                    type="button"
                    title="Cerrar sesión"
                    aria-label="Cerrar sesión"
                    class="rounded-lg p-2 text-marca-200 transition hover:bg-agua-800 hover:text-white"
                    @click="cerrarSesion"
                >
                    <Icono nombre="salir" />
                </button>
            </div>
        </div>
    </aside>
</template>
