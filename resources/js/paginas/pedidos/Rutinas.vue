<script setup>
import { computed, onMounted, ref } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { numero, plural } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

/**
 * Quién lleva rutina.
 *
 * Las rutinas se escriben en la ficha de cada cliente, que es donde uno
 * las sabe. Esta pantalla es para lo otro: ver de un vistazo a quién le
 * toca mañana, que es lo que se pregunta al cargar los camiones.
 */
const rutinas = ref([])
const cargando = ref(true)
const error = ref('')
const dia = ref('')
const armando = ref(false)
const aviso = ref('')

const DIAS = [
    { numero: 1, corto: 'Lun' },
    { numero: 2, corto: 'Mar' },
    { numero: 3, corto: 'Mié' },
    { numero: 4, corto: 'Jue' },
    { numero: 5, corto: 'Vie' },
    { numero: 6, corto: 'Sáb' },
    { numero: 7, corto: 'Dom' },
]

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/rutinas', {
            params: { dia: dia.value || undefined, incluir_inactivas: 1 },
        })

        rutinas.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar las rutinas.')
    } finally {
        cargando.value = false
    }
}

/**
 * Armar los de hoy sin esperar a mañana. Hace falta el día que se
 * escribe la primera rutina: si no, hay que esperar a las cinco.
 */
async function armarAhora() {
    armando.value = true
    aviso.value = ''

    try {
        const { data } = await api.post('/rutinas/armar')

        aviso.value = data.mensaje
        await cargar()
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron armar los pedidos.')
    } finally {
        armando.value = false
    }
}

function filtrarPor(numeroDeDia) {
    dia.value = dia.value === numeroDeDia ? '' : numeroDeDia
    cargar()
}

const garrafonesDelDia = computed(() =>
    rutinas.value
        .filter((rutina) => rutina.activo)
        .reduce(
            (suma, rutina) => suma + rutina.items.reduce((parcial, item) => parcial + item.cantidad, 0),
            0,
        ),
)

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Pedidos de rutina"
            descripcion="A quién se le deja agua los mismos días cada semana."
        >
            <template #acciones>
                <button
                    type="button"
                    :disabled="armando"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                    @click="armarAhora"
                >
                    {{ armando ? 'Armando…' : 'Armar los de hoy' }}
                </button>
            </template>
        </EncabezadoPagina>

        <p v-if="aviso" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ aviso }}
        </p>

        <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-center gap-2">
                <span class="mr-1 text-sm text-slate-600">Ver el día:</span>
                <button
                    v-for="opcion in DIAS"
                    :key="opcion.numero"
                    type="button"
                    class="rounded-lg border px-3 py-2 text-sm font-medium transition"
                    :class="dia === opcion.numero
                        ? 'border-marca-500 bg-marca-50 text-marca-700'
                        : 'border-slate-200 text-slate-600 hover:border-marca-300'"
                    @click="filtrarPor(opcion.numero)"
                >
                    {{ opcion.corto }}
                </button>
                <button
                    v-if="dia"
                    type="button"
                    class="ml-1 text-sm font-medium text-marca-600"
                    @click="filtrarPor(dia)"
                >
                    Ver todas
                </button>
            </div>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!rutinas.length"
                mensaje-vacio="Todavía nadie tiene rutina. Se pone en la ficha del cliente."
                texto-cargando="Cargando rutinas…"
                @reintentar="cargar"
            >
                <p v-if="dia" class="mb-4 text-sm text-slate-600">
                    {{ plural(rutinas.filter((r) => r.activo).length, 'cliente') }} ese día ·
                    {{ plural(garrafonesDelDia, 'unidad', 'unidades') }} en total
                </p>

                <div class="relative -mx-5 overflow-x-auto px-5">
                    <table class="w-full text-sm md:min-w-[720px]">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-slate-500">
                                <th class="pb-3 pr-3 font-medium">Cliente</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Ruta</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Días</th>
                                <th class="pb-3 pr-3 font-medium">Qué se le deja</th>
                                <th class="pb-3 font-medium"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="rutina in rutinas" :key="rutina.id">
                                <td class="py-3 pr-3">
                                    <RouterLink
                                        :to="`/clientes/${rutina.cliente_id}`"
                                        class="font-semibold text-agua-950 hover:text-marca-700"
                                    >
                                        {{ rutina.cliente?.nombre }}
                                    </RouterLink>
                                    <p v-if="!rutina.activo" class="text-xs font-medium text-amber-700">
                                        Apagada
                                    </p>
                                    <p class="text-xs text-slate-500 md:hidden">
                                        {{ DIAS.filter((d) => rutina.dias.includes(d.numero))
                                            .map((d) => d.corto).join(', ') || 'Ningún día' }}
                                        <template v-if="rutina.cliente?.ruta"> · {{ rutina.cliente.ruta }}</template>
                                    </p>
                                </td>
                                <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">{{ rutina.cliente?.ruta ?? '—' }}</td>
                                <!--
                                    Las siete casillas de los días no caben en un
                                    celular: ahí se dicen en letras los que sí van.
                                -->
                                <td class="hidden py-3 pr-3 md:table-cell">
                                    <span class="flex flex-wrap gap-1">
                                        <span
                                            v-for="opcion in DIAS"
                                            :key="opcion.numero"
                                            class="rounded px-1.5 py-0.5 text-xs font-medium"
                                            :class="rutina.dias.includes(opcion.numero)
                                                ? 'bg-marca-100 text-marca-800'
                                                : 'text-slate-300'"
                                        >
                                            {{ opcion.corto }}
                                        </span>
                                    </span>
                                </td>
                                <td class="py-3 pr-3 text-slate-700">
                                    <span v-for="(item, indice) in rutina.items" :key="item.producto_id">
                                        <template v-if="indice > 0"> · </template>
                                        {{ numero(item.cantidad) }} × {{ item.producto }}
                                    </span>
                                </td>
                                <td class="py-3 text-right whitespace-nowrap">
                                    <RouterLink
                                        :to="`/clientes/${rutina.cliente_id}`"
                                        class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                    >
                                        Cambiar
                                    </RouterLink>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Estado>
        </section>
    </div>
</template>
