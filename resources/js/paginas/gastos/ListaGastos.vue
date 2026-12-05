<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { comoFecha, hoy, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'

const sesion = usarSesion()

const gastos = ref([])
const categorias = ref([])
const pagina = ref(1)
const ultimaPagina = ref(1)
const total = ref(0)
const cargando = ref(true)
const error = ref('')

const ahora = new Date()
const primeroDelMes = comoFecha(new Date(ahora.getFullYear(), ahora.getMonth(), 1))

const desde = ref(primeroDelMes)
const hasta = ref(hoy())
const categoriaId = ref('')
const soloDeRuta = ref(false)
const buscar = ref('')

/*
 * El buscador espera a que la persona termine de escribir: sin esto se
 * manda una consulta por cada letra.
 */
let temporizador = null

const borrandoId = ref(null)
const guardando = ref(false)
const errorAlBorrar = ref('')

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/gastos', {
            params: {
                desde: desde.value || undefined,
                hasta: hasta.value || undefined,
                categoria_gasto_id: categoriaId.value || undefined,
                solo_de_ruta: soloDeRuta.value || undefined,
                buscar: buscar.value.trim() || undefined,
                page: pagina.value,
            },
        })

        gastos.value = data.data
        ultimaPagina.value = data.meta.last_page
        total.value = data.meta.total
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los gastos.')
    } finally {
        cargando.value = false
    }
}

async function cargarCategorias() {
    try {
        const { data } = await api.get('/categorias-gasto')
        categorias.value = data.data
    } catch {
        // El filtro por categoría es un extra.
    }
}

watch([desde, hasta, categoriaId, soloDeRuta], () => {
    pagina.value = 1
    cargar()
})

watch(buscar, () => {
    clearTimeout(temporizador)

    temporizador = setTimeout(() => {
        pagina.value = 1
        cargar()
    }, 300)
})

const sumaEnPantalla = computed(() =>
    gastos.value.reduce((suma, gasto) => suma + Number(gasto.monto), 0),
)

async function borrar(gasto) {
    guardando.value = true
    errorAlBorrar.value = ''

    try {
        await api.delete(`/gastos/${gasto.id}`)
        borrandoId.value = null
        await cargar()
    } catch (e) {
        errorAlBorrar.value = mensajeDeError(e, 'No se pudo borrar el gasto.')
    } finally {
        guardando.value = false
    }
}

function irA(nueva) {
    pagina.value = nueva
    cargar()
}

onMounted(() => {
    cargar()
    cargarCategorias()
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Gastos" descripcion="Combustible, insumos, luz y lo que se gasta en la ruta.">
            <template #acciones>
                <RouterLink
                    v-if="!sesion.esRepartidor"
                    to="/gastos/cuentas-por-pagar"
                    class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300 hover:text-marca-700"
                >
                    Cuentas por pagar
                </RouterLink>
                <RouterLink
                    v-if="sesion.esAdmin"
                    to="/gastos/categorias"
                    class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300 hover:text-marca-700"
                >
                    Categorías
                </RouterLink>
                <RouterLink
                    to="/gastos/nuevo"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                >
                    + Registrar gasto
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
                <select v-model="categoriaId" aria-label="Filtrar por categoría" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                    <option value="">Todas las categorías</option>
                    <option v-for="categoria in categorias" :key="categoria.id" :value="categoria.id">
                        {{ categoria.nombre }}
                    </option>
                </select>
                <label class="flex items-center gap-2 py-2.5 text-sm">
                    <input v-model="soloDeRuta" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="text-slate-700">Solo los de ruta</span>
                </label>
                <div class="flex min-w-[14rem] flex-1 flex-col gap-1">
                    <label for="buscar" class="text-xs font-medium text-slate-500">Buscar</label>
                    <input
                        id="buscar"
                        v-model="buscar"
                        type="search"
                        placeholder="El recibo de la gasolinera…"
                        class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </div>
            </div>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!gastos.length"
                mensaje-vacio="No hay gastos en esas fechas."
                texto-cargando="Cargando gastos…"
                @reintentar="cargar"
            >
                <p class="mb-4 text-sm text-slate-500">
                    En pantalla: <span class="cifras font-semibold text-agua-950">{{ quetzales(sumaEnPantalla) }}</span>
                </p>

                <div class="relative -mx-5 overflow-x-auto px-5">
                    <table class="w-full text-sm md:min-w-[720px]">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-slate-500">
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Fecha</th>
                                <th class="pb-3 pr-3 font-medium">Descripción</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Categoría</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Comprobante</th>
                                <th class="pb-3 pr-3 text-right font-medium">Monto</th>
                                <th class="pb-3 font-medium"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template v-for="gasto in gastos" :key="gasto.id">
                                <tr>
                                    <td class="hidden py-3 pr-3 whitespace-nowrap text-slate-600 md:table-cell">
                                        {{ new Date(`${gasto.fecha.slice(0, 10)}T12:00`).toLocaleDateString('es-GT') }}
                                    </td>
                                    <td class="py-3 pr-3">
                                        <p class="font-medium text-agua-950">{{ gasto.descripcion }}</p>
                                        <p class="text-xs text-slate-500 md:hidden">
                                            {{ new Date(`${gasto.fecha.slice(0, 10)}T12:00`).toLocaleDateString('es-GT') }}
                                            <template v-if="gasto.categoria?.nombre"> · {{ gasto.categoria.nombre }}</template>
                                        </p>
                                        <p v-if="gasto.jornada_ruta_id" class="text-xs text-slate-500">
                                            Gasto de ruta
                                            <span v-if="!gasto.con_comprobante" class="text-amber-700">
                                                · sin comprobante, no se le descuenta al repartidor
                                            </span>
                                        </p>
                                        <p v-else-if="gasto.proveedor" class="text-xs text-slate-500">{{ gasto.proveedor.nombre }}</p>
                                    </td>
                                    <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">{{ gasto.categoria?.nombre ?? '—' }}</td>
                                    <td class="hidden py-3 pr-3 text-slate-600 md:table-cell">
                                        {{ gasto.con_comprobante ? gasto.numero_comprobante : 'Sin comprobante' }}
                                    </td>
                                    <td class="cifras py-3 pr-3 text-right font-semibold whitespace-nowrap text-agua-950">
                                        {{ quetzales(gasto.monto) }}
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap">
                                        <RouterLink
                                            v-if="!sesion.esRepartidor"
                                            :to="`/gastos/${gasto.id}/editar`"
                                            class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                        >
                                            Editar
                                        </RouterLink>
                                        <button
                                            v-if="!sesion.esRepartidor"
                                            type="button"
                                            class="ml-3 text-sm font-medium text-slate-400 hover:text-red-600"
                                            @click="borrandoId = borrandoId === gasto.id ? null : gasto.id; errorAlBorrar = ''"
                                        >
                                            Borrar
                                        </button>
                                    </td>
                                </tr>

                                <tr v-if="borrandoId === gasto.id">
                                    <td colspan="6" class="bg-slate-50 px-3 py-4">
                                        <div class="flex flex-wrap items-center gap-3">
                                            <p class="flex-1 text-sm text-agua-900">
                                                ¿Borrar «{{ gasto.descripcion }}» por {{ quetzales(gasto.monto) }}?
                                                <span v-if="gasto.jornada_ruta_id" class="text-slate-500">
                                                    El cuadre de esa ruta se recalcula.
                                                </span>
                                            </p>
                                            <button
                                                type="button"
                                                :disabled="guardando"
                                                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700 disabled:opacity-60"
                                                @click="borrar(gasto)"
                                            >
                                                {{ guardando ? 'Borrando…' : 'Sí, borrar' }}
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900"
                                                @click="borrandoId = null"
                                            >
                                                No
                                            </button>
                                            <p v-if="errorAlBorrar" role="alert" class="w-full text-sm text-red-600">{{ errorAlBorrar }}</p>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    <Paginacion :pagina="pagina" :ultima-pagina="ultimaPagina" :total="total" nombre="gastos" @ir="irA" />
                </div>
            </Estado>
        </section>
    </div>
</template>
