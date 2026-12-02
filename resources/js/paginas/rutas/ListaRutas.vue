<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { horaCorta, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const sesion = usarSesion()

const jornadas = ref([])
const cargando = ref(true)
const error = ref('')
const fecha = ref(new Date().toISOString().slice(0, 10))

const ESTADOS = {
    cargada: { texto: 'Cargada', clase: 'bg-slate-100 text-slate-700' },
    en_ruta: { texto: 'En ruta', clase: 'bg-blue-100 text-blue-700' },
    en_cuadre: { texto: 'En cuadre', clase: 'bg-amber-100 text-amber-800' },
    cerrada: { texto: 'Cerrada', clase: 'bg-emerald-100 text-emerald-700' },
    anulada: { texto: 'Anulada', clase: 'bg-slate-100 text-slate-500' },
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/jornadas', { params: { fecha: fecha.value } })
        jornadas.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar las rutas.')
    } finally {
        cargando.value = false
    }
}

watch(fecha, cargar)

/** El estado que de verdad importa: si falta dinero, eso es lo que se dice. */
function situacion(jornada) {
    const faltante = Number(jornada.dinero.faltante)

    if (jornada.estado === 'en_ruta' || jornada.estado === 'cargada') {
        return ESTADOS[jornada.estado]
    }

    if (faltante > 0) {
        return { texto: `Faltan ${quetzales(faltante)}`, clase: 'bg-amber-100 text-amber-800' }
    }

    if (faltante < 0) {
        return { texto: `Sobran ${quetzales(-faltante)}`, clase: 'bg-blue-100 text-blue-700' }
    }

    return jornada.estado === 'cerrada'
        ? { texto: 'Cuadrada', clase: 'bg-emerald-100 text-emerald-700' }
        : ESTADOS[jornada.estado]
}

const totalPorEntregar = computed(() =>
    jornadas.value
        .filter((j) => j.estado !== 'anulada')
        .reduce((suma, j) => suma + Number(j.dinero.debe_entregar), 0),
)

const esHoy = computed(() => fecha.value === new Date().toISOString().slice(0, 10))

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Rutas y repartidores"
            descripcion="Qué salió en cada camión y cuánto trae de vuelta."
        >
            <template #acciones>
                <input
                    v-model="fecha"
                    type="date"
                    aria-label="Ver otro día"
                    class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                >
                <RouterLink
                    v-if="!sesion.esRepartidor && esHoy"
                    to="/rutas/cargar"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                >
                    + Cargar camión
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <Estado
            :cargando="cargando"
            :error="error"
            :vacio="!jornadas.length"
            :mensaje-vacio="esHoy ? 'Todavía no ha salido ninguna ruta hoy.' : 'Ese día no salió ninguna ruta.'"
            texto-cargando="Cargando rutas…"
            @reintentar="cargar"
        >
            <template #accion-vacio>
                <RouterLink
                    v-if="!sesion.esRepartidor && esHoy"
                    to="/rutas/cargar"
                    class="rounded-lg bg-marca-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-marca-700"
                >
                    Cargar el primer camión
                </RouterLink>
            </template>

            <p v-if="!sesion.esRepartidor" class="text-sm text-slate-500">
                Por entregar hoy:
                <span class="cifras font-semibold text-agua-950">{{ quetzales(totalPorEntregar) }}</span>
            </p>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <RouterLink
                    v-for="jornada in jornadas"
                    :key="jornada.id"
                    :to="`/rutas/jornada/${jornada.id}`"
                    class="flex flex-col gap-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 transition hover:ring-marca-300"
                >
                    <header class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-agua-950">{{ jornada.ruta.nombre }}</p>
                            <p class="truncate text-sm text-slate-500">{{ jornada.repartidor.nombre }}</p>
                        </div>
                        <span
                            class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap"
                            :class="situacion(jornada).clase"
                        >
                            {{ situacion(jornada).texto }}
                        </span>
                    </header>

                    <dl class="grid grid-cols-3 gap-3 text-sm">
                        <div>
                            <dt class="text-slate-500">Salieron</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ jornada.garrafones.cargados }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Vendidos</dt>
                            <dd class="cifras font-semibold text-agua-950">
                                {{ jornada.garrafones.vendidos_contado + jornada.garrafones.vendidos_credito }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Volvieron</dt>
                            <dd class="cifras font-semibold" :class="jornada.garrafones.cuadra ? 'text-agua-950' : 'text-amber-700'">
                                {{ jornada.garrafones.regresados }}
                            </dd>
                        </div>
                    </dl>

                    <div class="flex items-baseline justify-between gap-3 border-t border-slate-100 pt-3">
                        <span class="text-sm text-slate-500">
                            {{ Number(jornada.dinero.debe_entregar) < 0 ? 'Se le debe' : 'Debe entregar' }}
                        </span>
                        <span class="cifras text-xl font-bold text-agua-950">
                            {{ quetzales(Math.abs(Number(jornada.dinero.debe_entregar))) }}
                        </span>
                    </div>

                    <p class="text-xs text-slate-400">
                        Salió {{ horaCorta(jornada.hora_salida) ?? '—' }}
                        <template v-if="jornada.hora_regreso"> · volvió {{ horaCorta(jornada.hora_regreso) }}</template>
                    </p>
                </RouterLink>
            </div>
        </Estado>
    </div>
</template>
