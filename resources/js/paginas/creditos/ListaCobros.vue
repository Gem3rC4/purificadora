<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { hoy, horaCorta, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'

const sesion = usarSesion()

const cobros = ref([])
const pagina = ref(1)
const ultimaPagina = ref(1)
const total = ref(0)
const cargando = ref(true)
const error = ref('')

const desde = ref(hoy())
const hasta = ref(hoy())
const formaPago = ref('')
const incluirAnulados = ref(false)

const anulandoId = ref(null)
const motivo = ref('')
const errorAlAnular = ref('')
const guardando = ref(false)

const FORMAS = {
    efectivo: 'Efectivo',
    transferencia: 'Transferencia',
    deposito: 'Depósito',
    cheque: 'Cheque',
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/cobros', {
            params: {
                desde: desde.value || undefined,
                hasta: hasta.value || undefined,
                forma_pago: formaPago.value || undefined,
                incluir_anulados: incluirAnulados.value || undefined,
                page: pagina.value,
            },
        })

        cobros.value = data.data
        ultimaPagina.value = data.meta.last_page
        total.value = data.meta.total
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los cobros.')
    } finally {
        cargando.value = false
    }
}

watch([desde, hasta, formaPago, incluirAnulados], () => {
    pagina.value = 1
    cargar()
})

const sumaEnPantalla = computed(() =>
    cobros.value
        .filter((cobro) => cobro.estado === 'activo')
        .reduce((suma, cobro) => suma + Number(cobro.monto), 0),
)

async function anular(cobro) {
    guardando.value = true
    errorAlAnular.value = ''

    try {
        await api.put(`/cobros/${cobro.id}/anular`, { motivo: motivo.value })
        anulandoId.value = null
        motivo.value = ''
        await cargar()
    } catch (e) {
        errorAlAnular.value = mensajeDeError(e, 'No se pudo anular el abono.')
    } finally {
        guardando.value = false
    }
}

function irA(nueva) {
    pagina.value = nueva
    cargar()
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Cobros registrados" descripcion="Los abonos que han entrado." volver-a="/creditos">
            <template #acciones>
                <RouterLink
                    to="/creditos/cobrar"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                >
                    + Registrar cobro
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
                <select v-model="formaPago" aria-label="Filtrar por forma de pago" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                    <option value="">Cualquier forma</option>
                    <option v-for="(texto, clave) in FORMAS" :key="clave" :value="clave">{{ texto }}</option>
                </select>
                <label class="flex items-center gap-2 py-2.5 text-sm">
                    <input v-model="incluirAnulados" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="text-slate-700">Incluir anulados</span>
                </label>
            </div>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!cobros.length"
                mensaje-vacio="No hay cobros en esas fechas."
                texto-cargando="Cargando cobros…"
                @reintentar="cargar"
            >
                <p class="mb-4 text-sm text-slate-500">
                    En pantalla: <span class="cifras font-semibold text-agua-950">{{ quetzales(sumaEnPantalla) }}</span>
                </p>

                <div class="relative -mx-5 overflow-x-auto px-5">
                    <table class="w-full text-sm md:min-w-[760px]">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-slate-500">
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Número</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Hora</th>
                                <th class="pb-3 pr-3 font-medium">Cliente</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Forma</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Boleta</th>
                                <th class="pb-3 pr-3 text-right font-medium">Monto</th>
                                <th class="pb-3 font-medium"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template v-for="cobro in cobros" :key="cobro.id">
                                <tr :class="cobro.estado === 'anulado' ? 'text-slate-400' : ''">
                                    <td class="hidden py-3 pr-3 font-semibold md:table-cell" :class="cobro.estado === 'anulado' ? '' : 'text-agua-950'">
                                        {{ cobro.numero }}
                                        <span v-if="cobro.estado === 'anulado'" class="block text-xs font-medium text-red-500">
                                            Anulado
                                        </span>
                                    </td>
                                    <td class="hidden py-3 pr-3 md:table-cell">{{ horaCorta(cobro.fecha_hora) }}</td>
                                    <td class="py-3 pr-3">
                                        <RouterLink
                                            :to="`/clientes/${cobro.cliente.id}`"
                                            class="hover:text-marca-700"
                                        >
                                            {{ cobro.cliente.nombre }}
                                        </RouterLink>
                                        <span class="block text-xs text-slate-500 md:hidden">
                                            {{ cobro.numero }} · {{ horaCorta(cobro.fecha_hora) }} ·
                                            {{ FORMAS[cobro.forma_pago] }}
                                            <span v-if="cobro.estado === 'anulado'" class="font-medium text-red-500">
                                                · anulado
                                            </span>
                                        </span>
                                    </td>
                                    <td class="hidden py-3 pr-3 md:table-cell">{{ FORMAS[cobro.forma_pago] }}</td>
                                    <td class="hidden py-3 pr-3 md:table-cell">{{ cobro.referencia ?? '—' }}</td>
                                    <td class="cifras py-3 pr-3 text-right font-semibold whitespace-nowrap" :class="cobro.estado === 'anulado' ? 'line-through' : 'text-agua-950'">
                                        {{ quetzales(cobro.monto) }}
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap">
                                        <button
                                            v-if="cobro.estado === 'activo' && !sesion.esRepartidor"
                                            type="button"
                                            class="text-sm font-medium text-slate-500 hover:text-red-700"
                                            @click="anulandoId = anulandoId === cobro.id ? null : cobro.id; motivo = ''; errorAlAnular = ''"
                                        >
                                            Anular
                                        </button>
                                    </td>
                                </tr>

                                <tr v-if="anulandoId === cobro.id">
                                    <td colspan="7" class="bg-slate-50 px-3 py-4">
                                        <form class="flex flex-wrap items-end gap-3" @submit.prevent="anular(cobro)">
                                            <div class="flex min-w-60 flex-1 flex-col gap-1.5">
                                                <label :for="`motivo-${cobro.id}`" class="text-sm font-medium text-agua-900">
                                                    ¿Por qué se anula este abono?
                                                </label>
                                                <input
                                                    :id="`motivo-${cobro.id}`"
                                                    v-model="motivo"
                                                    type="text"
                                                    required
                                                    minlength="4"
                                                    placeholder="El cheque rebotó"
                                                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                                >
                                            </div>
                                            <button
                                                type="submit"
                                                :disabled="guardando"
                                                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700 disabled:opacity-60"
                                            >
                                                {{ guardando ? 'Anulando…' : 'Sí, anular' }}
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900"
                                                @click="anulandoId = null"
                                            >
                                                No
                                            </button>
                                            <p class="w-full text-xs text-slate-500">
                                                La deuda vuelve a las facturas que este abono había saldado.
                                            </p>
                                            <p v-if="errorAlAnular" role="alert" class="w-full text-sm text-red-600">
                                                {{ errorAlAnular }}
                                            </p>
                                        </form>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    <Paginacion :pagina="pagina" :ultima-pagina="ultimaPagina" :total="total" nombre="cobros" @ir="irA" />
                </div>
            </Estado>
        </section>
    </div>
</template>
