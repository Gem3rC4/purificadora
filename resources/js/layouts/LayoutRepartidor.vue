<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { usarRuta } from '../almacenes/ruta'
import { usarSincronizacion } from '../almacenes/sincronizacion'
import { numero } from '../lib/formato'
import Icono from '../componentes/Icono.vue'

const route = useRoute()
const ruta = usarRuta()
const sincronizacion = usarSincronizacion()

const SECCIONES = [
    { ruta: '/ruta', nombre: 'Ruta', icono: 'camion' },
    { ruta: '/ruta/venta', nombre: 'Venta rápida', icono: 'mas' },
    { ruta: '/ruta/cobrar', nombre: 'Cobrar', icono: 'cartera' },
    { ruta: '/ruta/cierre', nombre: 'Cierre', icono: 'recibo' },
]

/** El color del aviso dice de un vistazo si hay algo que atender. */
const tonoDelAviso = computed(() => {
    if (sincronizacion.hayProblemas) {
        return 'bg-red-100 text-red-800'
    }

    if (!sincronizacion.enLinea) {
        return 'bg-amber-200 text-amber-900'
    }

    return sincronizacion.pendientes ? 'bg-marca-100 text-marca-700' : 'bg-marca-700/40 text-marca-100'
})
</script>

<template>
    <div class="flex min-h-full flex-col bg-lienzo">
        <!-- Cabecera: la ruta, el repartidor y el estado de la señal -->
        <header class="bg-agua-950 px-4 pt-5 pb-4 text-white">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="truncate text-xl font-bold">
                        {{ ruta.jornada?.ruta.nombre ?? 'Sin ruta asignada' }}
                    </h1>
                    <p class="truncate text-sm text-marca-200">
                        {{ ruta.jornada?.repartidor.nombre }}
                        <template v-if="ruta.jornada">
                            · {{ new Date(`${ruta.jornada.fecha.slice(0, 10)}T12:00`).toLocaleDateString('es-GT', {
                                weekday: 'short', day: 'numeric', month: 'short',
                            }) }}
                        </template>
                    </p>
                </div>

                <RouterLink
                    to="/ruta/pendientes"
                    class="shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold"
                    :class="tonoDelAviso"
                >
                    {{ sincronizacion.leyenda }}
                </RouterLink>
            </div>

            <!-- Los tres números que el repartidor mira todo el día -->
            <dl v-if="ruta.jornada" class="mt-4 grid grid-cols-3 gap-2">
                <div class="rounded-xl bg-agua-800 px-3 py-2.5">
                    <dt class="text-xs text-marca-200">Cargados</dt>
                    <dd class="cifras text-2xl font-bold">{{ numero(ruta.jornada.garrafones.cargados) }}</dd>
                </div>
                <div class="rounded-xl bg-agua-800 px-3 py-2.5">
                    <dt class="text-xs text-marca-200">Vendidos</dt>
                    <dd class="cifras text-2xl font-bold">{{ numero(ruta.garrafonesVendidos) }}</dd>
                </div>
                <div class="rounded-xl bg-agua-800 px-3 py-2.5">
                    <dt class="text-xs text-marca-200">Quedan</dt>
                    <dd class="cifras text-2xl font-bold">{{ numero(ruta.garrafonesQuedan) }}</dd>
                </div>
            </dl>
        </header>

        <main class="flex-1 px-4 py-4 pb-24">
            <slot />
        </main>

        <!-- Barra de abajo: pulgar derecho, botones grandes -->
        <nav class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)]">
            <ul class="mx-auto flex max-w-lg">
                <li v-for="seccion in SECCIONES" :key="seccion.ruta" class="flex-1">
                    <RouterLink
                        :to="seccion.ruta"
                        class="flex flex-col items-center gap-1 py-2.5 text-xs font-medium transition"
                        :class="route.path === seccion.ruta
                            ? 'text-marca-700'
                            : 'text-slate-500 hover:text-agua-900'"
                    >
                        <Icono :nombre="seccion.icono" clase="size-6" />
                        <span>{{ seccion.nombre }}</span>
                    </RouterLink>
                </li>
            </ul>
        </nav>
    </div>
</template>
