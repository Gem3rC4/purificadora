<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { numero, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'
import Icono from '../../componentes/Icono.vue'

const sesion = usarSesion()

const clientes = ref([])
const rutas = ref([])
const pagina = ref(1)
const ultimaPagina = ref(1)
const total = ref(0)
const cargando = ref(true)
const error = ref('')

const route = useRoute()

// El buscador del inicio manda para acá con el término puesto.
const buscar = ref(route.query.buscar ?? '')
const rutaId = ref('')
const tipo = ref('')
const conSaldo = ref(false)
const conGarrafones = ref(false)
const incluirInactivos = ref(false)

/*
 * «Dejaron de comprar». Llega con el número de días puesto desde la
 * alerta del inicio, para que al tocarla ya aparezca la lista hecha.
 */
const sinComprar = ref(route.query.sin_comprar ? Number(route.query.sin_comprar) : 0)
const DIAS_SIN_COMPRAR = 30

/** Cuándo compró por última vez, dicho como lo diría una persona. */
function ultimaCompra(cliente) {
    const dias = cliente.dias_sin_comprar

    if (dias === null || dias === undefined) {
        return 'Nunca'
    }

    if (dias === 0) {
        return 'Hoy'
    }

    return dias === 1 ? 'Ayer' : `hace ${numero(dias)} días`
}

const TIPOS = {
    casa: 'Casa',
    tienda: 'Tienda',
    empresa: 'Empresa',
    institucion: 'Institución',
}

const hayFiltros = computed(
    () => buscar.value
        || rutaId.value
        || tipo.value
        || conSaldo.value
        || conGarrafones.value
        || incluirInactivos.value
        || sinComprar.value,
)

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/clientes', {
            params: {
                buscar: buscar.value || undefined,
                ruta_id: rutaId.value || undefined,
                tipo: tipo.value || undefined,
                con_saldo: conSaldo.value || undefined,
                con_garrafones: conGarrafones.value || undefined,
                incluir_inactivos: incluirInactivos.value || undefined,
                sin_comprar_dias: sinComprar.value || undefined,
                page: pagina.value,
            },
        })

        clientes.value = data.data
        ultimaPagina.value = data.meta.last_page
        total.value = data.meta.total
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la lista de clientes.')
    } finally {
        cargando.value = false
    }
}

async function cargarRutas() {
    try {
        const { data } = await api.get('/rutas')
        rutas.value = data.data
    } catch {
        // El filtro de ruta es un extra: si falla, la lista igual sirve.
    }
}

// Se espera a que la persona termine de escribir antes de consultar.
let temporizador = null

watch(buscar, () => {
    clearTimeout(temporizador)
    temporizador = setTimeout(() => {
        pagina.value = 1
        cargar()
    }, 350)
})

watch([rutaId, tipo, conSaldo, conGarrafones, incluirInactivos, sinComprar], () => {
    pagina.value = 1
    cargar()
})

function irA(nuevaPagina) {
    pagina.value = nuevaPagina
    cargar()
    window.scrollTo({ top: 0, behavior: 'smooth' })
}

function limpiarFiltros() {
    buscar.value = ''
    rutaId.value = ''
    tipo.value = ''
    conSaldo.value = false
    conGarrafones.value = false
    incluirInactivos.value = false
    sinComprar.value = 0
}

onMounted(() => {
    cargar()
    cargarRutas()
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Clientes"
            descripcion="Casas, tiendas y empresas a las que les surte agua."
        >
            <template #acciones>
                <RouterLink
                    v-if="!sesion.esRepartidor"
                    to="/clientes/nuevo"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                >
                    + Nuevo cliente
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <!-- Filtros -->
        <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-center gap-3">
                <div class="relative min-w-60 flex-1">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                        <Icono nombre="lupa" />
                    </span>
                    <input
                        v-model="buscar"
                        type="search"
                        placeholder="Buscar por nombre, teléfono o dirección…"
                        aria-label="Buscar clientes"
                        class="w-full rounded-xl border border-slate-200 py-2.5 pr-3 pl-10 text-sm placeholder:text-slate-400 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </div>

                <select
                    v-model="rutaId"
                    aria-label="Filtrar por ruta"
                    class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                >
                    <option value="">Todas las rutas</option>
                    <option v-for="ruta in rutas" :key="ruta.id" :value="ruta.id">{{ ruta.nombre }}</option>
                </select>

                <select
                    v-model="tipo"
                    aria-label="Filtrar por tipo de cliente"
                    class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                >
                    <option value="">Todos los tipos</option>
                    <option v-for="(texto, clave) in TIPOS" :key="clave" :value="clave">{{ texto }}</option>
                </select>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                <label class="flex items-center gap-2">
                    <input v-model="conSaldo" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="text-slate-700">Solo los que deben</span>
                </label>
                <label class="flex items-center gap-2">
                    <input v-model="conGarrafones" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="text-slate-700">Con garrafones prestados</span>
                </label>
                <label class="flex items-center gap-2">
                    <input v-model="incluirInactivos" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="text-slate-700">Incluir dados de baja</span>
                </label>
                <label class="flex items-center gap-2">
                    <input
                        :checked="Boolean(sinComprar)"
                        type="checkbox"
                        class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                        @change="sinComprar = $event.target.checked ? DIAS_SIN_COMPRAR : 0"
                    >
                    <span class="text-slate-700">Dejaron de comprar (+{{ DIAS_SIN_COMPRAR }} días)</span>
                </label>

                <button
                    v-if="hayFiltros"
                    type="button"
                    class="font-medium text-marca-600 hover:text-marca-700"
                    @click="limpiarFiltros"
                >
                    Limpiar filtros
                </button>
            </div>
        </section>

        <!-- Listado -->
        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!clientes.length"
                :mensaje-vacio="hayFiltros
                    ? 'Ningún cliente coincide con lo que buscó.'
                    : 'Todavía no hay clientes registrados.'"
                texto-cargando="Cargando clientes…"
                @reintentar="cargar"
            >
                <template #accion-vacio>
                    <RouterLink
                        v-if="!hayFiltros && !sesion.esRepartidor"
                        to="/clientes/nuevo"
                        class="rounded-lg bg-marca-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-marca-700"
                    >
                        Registrar el primero
                    </RouterLink>
                    <button
                        v-else-if="hayFiltros"
                        type="button"
                        class="font-medium text-marca-600 hover:text-marca-700"
                        @click="limpiarFiltros"
                    >
                        Limpiar filtros
                    </button>
                </template>

                <!--
                    En el celular la tabla no cabe: siete columnas en 390
                    píxeles se leen con lupa y de lado. Cada cliente va en
                    su propia tarjeta, y la tabla vuelve en pantalla grande.
                -->
                <ul class="divide-y divide-slate-100 md:hidden">
                    <li v-for="cliente in clientes" :key="cliente.id">
                        <RouterLink :to="`/clientes/${cliente.id}`" class="block py-3">
                            <div class="flex items-baseline justify-between gap-3">
                                <p class="font-semibold text-agua-950">{{ cliente.nombre }}</p>
                                <span
                                    v-if="Number(cliente.credito.saldo) > 0"
                                    class="cifras shrink-0 text-sm font-semibold text-amber-700"
                                >{{ quetzales(cliente.credito.saldo) }}</span>
                            </div>
                            <p class="text-xs text-slate-500">
                                {{ TIPOS[cliente.tipo] }}
                                <template v-if="cliente.direccion"> · {{ cliente.direccion }}</template>
                                <span v-if="!cliente.activo" class="font-medium text-amber-700"> · dado de baja</span>
                            </p>
                            <p class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-slate-500">
                                <span v-if="cliente.telefono">{{ cliente.telefono }}</span>
                                <span v-if="cliente.ruta?.nombre">{{ cliente.ruta.nombre }}</span>
                                <span v-if="cliente.garrafones_prestados > 0">
                                    {{ numero(cliente.garrafones_prestados) }} garrafones prestados
                                </span>
                                <span
                                    :class="cliente.dias_sin_comprar === null
                                        || cliente.dias_sin_comprar === undefined
                                        || cliente.dias_sin_comprar >= DIAS_SIN_COMPRAR
                                        ? 'font-semibold text-amber-700'
                                        : ''"
                                >{{ ultimaCompra(cliente) }}</span>
                            </p>
                        </RouterLink>
                    </li>
                </ul>

                <div class="relative -mx-5 hidden overflow-x-auto px-5 md:block">
                    <table class="w-full min-w-[880px] text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-slate-500">
                                <th class="pb-3 pr-3 font-medium">Cliente</th>
                                <th class="pb-3 pr-3 font-medium">Teléfono</th>
                                <th class="pb-3 pr-3 font-medium">Ruta</th>
                                <th class="pb-3 pr-3 text-right font-medium">Debe</th>
                                <th class="pb-3 pr-3 text-right font-medium">Garrafones</th>
                                <th class="pb-3 pr-3 font-medium">Última compra</th>
                                <th class="pb-3 font-medium"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="cliente in clientes" :key="cliente.id">
                                <td class="py-3 pr-3">
                                    <RouterLink
                                        :to="`/clientes/${cliente.id}`"
                                        class="font-semibold text-agua-950 hover:text-marca-700"
                                    >
                                        {{ cliente.nombre }}
                                    </RouterLink>
                                    <p class="text-xs text-slate-500">
                                        {{ TIPOS[cliente.tipo] }}
                                        <template v-if="cliente.direccion"> · {{ cliente.direccion }}</template>
                                        <span v-if="!cliente.activo" class="ml-1 font-medium text-amber-700">· dado de baja</span>
                                    </p>
                                </td>
                                <td class="py-3 pr-3 text-slate-700">{{ cliente.telefono ?? '—' }}</td>
                                <td class="py-3 pr-3 text-slate-700">{{ cliente.ruta?.nombre ?? '—' }}</td>
                                <td class="cifras py-3 pr-3 text-right">
                                    <span :class="Number(cliente.credito.saldo) > 0 ? 'font-semibold text-amber-700' : 'text-slate-400'">
                                        {{ Number(cliente.credito.saldo) > 0 ? quetzales(cliente.credito.saldo) : '—' }}
                                    </span>
                                </td>
                                <td class="cifras py-3 pr-3 text-right">
                                    <span :class="cliente.garrafones_prestados > 0 ? 'font-semibold text-agua-950' : 'text-slate-400'">
                                        {{ cliente.garrafones_prestados > 0 ? numero(cliente.garrafones_prestados) : '—' }}
                                    </span>
                                </td>
                                <td class="py-3 pr-3 whitespace-nowrap">
                                    <span
                                        :class="cliente.dias_sin_comprar === null
                                            || cliente.dias_sin_comprar === undefined
                                            || cliente.dias_sin_comprar >= DIAS_SIN_COMPRAR
                                            ? 'font-semibold text-amber-700'
                                            : 'text-slate-600'"
                                    >
                                        {{ ultimaCompra(cliente) }}
                                    </span>
                                </td>
                                <td class="py-3 text-right whitespace-nowrap">
                                    <RouterLink
                                        :to="`/clientes/${cliente.id}`"
                                        class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                    >
                                        Ver
                                    </RouterLink>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    <Paginacion
                        :pagina="pagina"
                        :ultima-pagina="ultimaPagina"
                        :total="total"
                        nombre="clientes"
                        @ir="irA"
                    />
                </div>
            </Estado>
        </section>
    </div>
</template>
