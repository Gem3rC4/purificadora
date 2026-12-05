<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { hoy, horaCorta, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'

const ventas = ref([])
const pagina = ref(1)
const ultimaPagina = ref(1)
const total = ref(0)
const cargando = ref(true)
const error = ref('')

const desde = ref(hoy())
const hasta = ref(hoy())
const canal = ref('')
const formaPago = ref('')
const incluirAnuladas = ref(false)
const buscar = ref('')

const FORMAS = { contado: 'Contado', credito: 'Crédito', mixto: 'Mixto' }

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/ventas', {
            params: {
                desde: desde.value || undefined,
                hasta: hasta.value || undefined,
                canal: canal.value || undefined,
                forma_pago: formaPago.value || undefined,
                incluir_anuladas: incluirAnuladas.value || undefined,
                buscar: buscar.value.trim() || undefined,
                page: pagina.value,
            },
        })

        ventas.value = data.data
        ultimaPagina.value = data.meta.last_page
        total.value = data.meta.total
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar las ventas.')
    } finally {
        cargando.value = false
    }
}

watch([desde, hasta, canal, formaPago, incluirAnuladas], () => {
    pagina.value = 1
    cargar()
})

/*
 * El buscador espera a que la persona termine de escribir: sin esto se
 * manda una consulta por cada letra.
 */
let temporizador = null

watch(buscar, () => {
    clearTimeout(temporizador)

    temporizador = setTimeout(() => {
        pagina.value = 1
        cargar()
    }, 300)
})

/** Lo vendido en el periodo, sin contar lo anulado. */
const sumaDelPeriodo = computed(() =>
    ventas.value
        .filter((venta) => venta.estado === 'activa')
        .reduce((suma, venta) => suma + Number(venta.total), 0),
)

function irA(nueva) {
    pagina.value = nueva
    cargar()
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Ventas" descripcion="Lo vendido en mostrador y en las rutas.">
            <template #acciones>
                <RouterLink
                    to="/ventas/nueva"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                >
                    + Nueva venta
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-end gap-3">
                <div class="flex flex-col gap-1">
                    <label for="desde" class="text-xs font-medium text-slate-500">Desde</label>
                    <input id="desde" v-model="desde" type="date" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                </div>
                <div class="flex flex-col gap-1">
                    <label for="hasta" class="text-xs font-medium text-slate-500">Hasta</label>
                    <input id="hasta" v-model="hasta" type="date" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                </div>
                <select v-model="canal" aria-label="Filtrar por canal" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                    <option value="">Planta y ruta</option>
                    <option value="planta">Solo mostrador</option>
                    <option value="ruta">Solo ruta</option>
                </select>
                <select v-model="formaPago" aria-label="Filtrar por forma de pago" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                    <option value="">Cualquier pago</option>
                    <option v-for="(texto, clave) in FORMAS" :key="clave" :value="clave">{{ texto }}</option>
                </select>
                <label class="flex items-center gap-2 py-2.5 text-sm">
                    <input v-model="incluirAnuladas" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="text-slate-700">Incluir anuladas</span>
                </label>
                <div class="flex min-w-[14rem] flex-1 flex-col gap-1">
                    <label for="buscar" class="text-xs font-medium text-slate-500">Buscar</label>
                    <input
                        id="buscar"
                        v-model="buscar"
                        type="search"
                        placeholder="Doña Marta, VTA-0012…"
                        class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </div>
            </div>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!ventas.length"
                mensaje-vacio="No hay ventas en esas fechas."
                texto-cargando="Cargando ventas…"
                @reintentar="cargar"
            >
                <p class="mb-4 text-sm text-slate-500">
                    En pantalla: <span class="cifras font-semibold text-agua-950">{{ quetzales(sumaDelPeriodo) }}</span>
                </p>

                <div class="relative -mx-5 overflow-x-auto px-5">
                    <table class="w-full text-sm md:min-w-[720px]">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-slate-500">
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Número</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Hora</th>
                                <th class="pb-3 pr-3 font-medium">Cliente</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Dónde</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Pago</th>
                                <th class="pb-3 pr-3 text-right font-medium">Total</th>
                                <th class="pb-3 font-medium"><span class="sr-only">Ver</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="venta in ventas" :key="venta.id" :class="venta.estado === 'anulada' ? 'text-slate-400' : ''">
                                <td class="hidden py-3 pr-3 font-semibold md:table-cell" :class="venta.estado === 'anulada' ? '' : 'text-agua-950'">
                                    {{ venta.numero }}
                                    <span v-if="venta.estado === 'anulada'" class="block text-xs font-medium text-red-500">Anulada</span>
                                </td>
                                <td class="hidden py-3 pr-3 md:table-cell">{{ horaCorta(venta.fecha_hora) }}</td>
                                <td class="py-3 pr-3">
                                    {{ venta.cliente?.nombre ?? 'Mostrador' }}
                                    <span class="block text-xs text-slate-500 md:hidden">
                                        {{ venta.numero }} · {{ horaCorta(venta.fecha_hora) }} ·
                                        {{ FORMAS[venta.forma_pago] }}
                                        <span v-if="venta.estado === 'anulada'" class="font-medium text-red-500">· anulada</span>
                                    </span>
                                </td>
                                <td class="hidden py-3 pr-3 md:table-cell">{{ venta.canal === 'ruta' ? 'Ruta' : 'Mostrador' }}</td>
                                <td class="hidden py-3 pr-3 md:table-cell">{{ FORMAS[venta.forma_pago] }}</td>
                                <td class="cifras py-3 pr-3 text-right font-semibold whitespace-nowrap" :class="venta.estado === 'anulada' ? 'line-through' : 'text-agua-950'">
                                    {{ quetzales(venta.total) }}
                                </td>
                                <td class="py-3 text-right">
                                    <RouterLink :to="`/ventas/${venta.id}`" class="text-sm font-medium text-marca-600 hover:text-marca-700">
                                        Ver
                                    </RouterLink>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    <Paginacion :pagina="pagina" :ultima-pagina="ultimaPagina" :total="total" nombre="ventas" @ir="irA" />
                </div>
            </Estado>
        </section>
    </div>
</template>
