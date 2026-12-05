<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'
import TarjetaIndicador from '../../componentes/TarjetaIndicador.vue'
import Icono from '../../componentes/Icono.vue'

const resumen = ref(null)
const flujo = ref(null)
const clientes = ref([])
const rutas = ref([])
const pagina = ref(1)
const ultimaPagina = ref(1)
const total = ref(0)
const cargando = ref(true)
const error = ref('')

const buscar = ref('')
const rutaId = ref('')
const diasMinimos = ref('')

const PLAZOS = [
    { valor: '', texto: 'Todos' },
    { valor: '15', texto: 'Más de 15 días quietos' },
    { valor: '30', texto: 'Más de 30 días quietos' },
    { valor: '60', texto: 'Más de 60 días quietos' },
]

/** El formulario que se abre en la fila de un cliente. */
const abierto = ref(null)
const movimiento = reactive({
    tipo: 'devolucion',
    cantidad: '',
    concepto: '',
    cobrar_al_cliente: false,
    precio_envase: '',
    // El dinero del envase: lo que el cliente deja en garantía.
    cobrar_deposito: false,
    devolver_deposito: false,
    usar_deposito: false,
    monto_deposito: '',
})
const guardando = ref(false)
const errores = ref({})
const errorDeAccion = ref('')

const TIPOS = {
    devolucion: 'Devolvió vacíos',
    prestamo: 'Se le dejaron garrafones',
    perdida: 'Se dan por perdidos',
    ajuste: 'Corregir el conteo',
}

const esAjuste = computed(() => movimiento.tipo === 'ajuste')
const esPerdida = computed(() => movimiento.tipo === 'perdida')
const esPrestamo = computed(() => movimiento.tipo === 'prestamo')
const esDevolucion = computed(() => movimiento.tipo === 'devolucion')

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [r, f, p] = await Promise.all([
            api.get('/garrafones/resumen'),
            api.get('/garrafones/flujo'),
            api.get('/garrafones/prestados', {
                params: {
                    buscar: buscar.value || undefined,
                    ruta_id: rutaId.value || undefined,
                    dias_minimos: diasMinimos.value || undefined,
                    page: pagina.value,
                },
            }),
        ])

        resumen.value = r.data.data
        flujo.value = f.data.data
        clientes.value = p.data.data
        ultimaPagina.value = p.data.meta.last_page
        total.value = p.data.meta.total
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los garrafones.')
    } finally {
        cargando.value = false
    }
}

async function cargarRutas() {
    try {
        const { data } = await api.get('/rutas')
        rutas.value = data.data
    } catch {
        // El filtro de ruta es un extra.
    }
}

let temporizador = null

watch(buscar, () => {
    clearTimeout(temporizador)
    temporizador = setTimeout(() => {
        pagina.value = 1
        cargar()
    }, 350)
})

watch([rutaId, diasMinimos], () => {
    pagina.value = 1
    cargar()
})

function abrir(cliente) {
    abierto.value = abierto.value === cliente.id ? null : cliente.id
    Object.assign(movimiento, {
        tipo: 'devolucion',
        cantidad: '',
        concepto: '',
        cobrar_al_cliente: false,
        precio_envase: '',
        cobrar_deposito: false,
        devolver_deposito: false,
        usar_deposito: false,
        monto_deposito: '',
    })
    errores.value = {}
    errorDeAccion.value = ''
}

async function registrar(cliente) {
    guardando.value = true
    errores.value = {}
    errorDeAccion.value = ''

    try {
        await api.post('/garrafones/movimientos', {
            cliente_id: cliente.id,
            tipo: movimiento.tipo,
            cantidad: Number(movimiento.cantidad),
            concepto: movimiento.concepto || null,
            cobrar_al_cliente: esPerdida.value ? movimiento.cobrar_al_cliente : false,
            precio_envase: movimiento.cobrar_al_cliente ? Number(movimiento.precio_envase) : null,
            cobrar_deposito: esPrestamo.value ? movimiento.cobrar_deposito : false,
            devolver_deposito: esDevolucion.value ? movimiento.devolver_deposito : false,
            usar_deposito: esPerdida.value ? movimiento.usar_deposito : false,
            // Si no se dice cuánto, se usa la tarifa de la purificadora.
            monto_deposito: movimiento.monto_deposito ? Number(movimiento.monto_deposito) : null,
        })

        abierto.value = null
        await cargar()
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        errorDeAccion.value = mensajeDeError(e, 'No se pudo registrar el movimiento.')
    } finally {
        guardando.value = false
    }
}

/** Qué tan vieja es la deuda de envases, para pintarla distinto. */
function antiguedad(cliente) {
    const dias = cliente.dias_sin_movimiento

    if (dias === null || dias === undefined) {
        return { texto: 'Nunca ha devuelto', clase: 'text-red-700 font-semibold' }
    }

    if (dias >= 60) {
        return { texto: `${plural(dias, 'día')} quieto`, clase: 'text-red-700 font-semibold' }
    }

    if (dias >= 30) {
        return { texto: `${plural(dias, 'día')} quieto`, clase: 'text-amber-700 font-medium' }
    }

    return { texto: dias === 0 ? 'Hoy' : `Hace ${plural(dias, 'día')}`, clase: 'text-slate-500' }
}

function irA(nueva) {
    pagina.value = nueva
    cargar()
    window.scrollTo({ top: 0, behavior: 'smooth' })
}

onMounted(() => {
    cargar()
    cargarRutas()
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Garrafones"
            descripcion="Los envases que andan en la calle, en poder de los clientes."
        />

        <Estado :cargando="cargando && !resumen" :error="error" texto-cargando="Contando garrafones…" @reintentar="cargar">
            <template v-if="resumen">
                <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <TarjetaIndicador
                        titulo="Prestados"
                        :valor="numero(resumen.prestados)"
                        :nota="`En poder de ${plural(resumen.clientes_con_garrafones, 'cliente')}`"
                    />
                    <TarjetaIndicador
                        titulo="Sin movimiento"
                        :valor="numero(resumen.sin_movimiento_hace_mucho)"
                        :nota="resumen.clientes_sin_movimiento
                            ? `${plural(resumen.clientes_sin_movimiento, 'cliente')} hace +${resumen.dias_para_reclamar} días`
                            : 'Todos con movimiento reciente'"
                        :tono="resumen.sin_movimiento_hace_mucho ? 'atencion' : 'bien'"
                    />
                    <TarjetaIndicador
                        titulo="Devueltos este mes"
                        :valor="numero(flujo.devueltos)"
                        :nota="`Salieron ${numero(flujo.prestados)}`"
                        :tono="flujo.devueltos >= flujo.prestados ? 'bien' : 'normal'"
                    />
                    <!--
                        El depósito es dinero de los clientes que está en la
                        caja de uno: si mañana todos entregaran sus envases,
                        esto es lo que habría que devolverles.
                    -->
                    <TarjetaIndicador
                        v-if="Number(resumen.deposito_en_garantia) > 0"
                        titulo="En garantía"
                        :valor="quetzales(resumen.deposito_en_garantia)"
                        nota="Depósitos que habría que devolver"
                    />
                    <TarjetaIndicador
                        titulo="Dados por perdidos"
                        :valor="numero(flujo.perdidos)"
                        :nota="flujo.cobrado_por_perdidos > 0
                            ? `${quetzales(flujo.cobrado_por_perdidos)} cobrados`
                            : 'Este mes'"
                        :tono="flujo.perdidos ? 'atencion' : 'bien'"
                    />
                </section>

                <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="relative min-w-60 flex-1">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                                <Icono nombre="lupa" />
                            </span>
                            <input
                                v-model="buscar"
                                type="search"
                                placeholder="Buscar cliente…"
                                aria-label="Buscar cliente"
                                class="w-full rounded-xl border border-slate-200 py-2.5 pr-3 pl-10 text-sm placeholder:text-slate-400 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                        </div>

                        <select v-model="rutaId" aria-label="Filtrar por ruta" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                            <option value="">Todas las rutas</option>
                            <option v-for="ruta in rutas" :key="ruta.id" :value="ruta.id">{{ ruta.nombre }}</option>
                        </select>

                        <select v-model="diasMinimos" aria-label="Filtrar por antigüedad" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                            <option v-for="plazo in PLAZOS" :key="plazo.valor" :value="plazo.valor">{{ plazo.texto }}</option>
                        </select>
                    </div>
                </section>

                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <header class="mb-4">
                        <h2 class="text-lg font-semibold text-agua-950">Quién tiene garrafones</h2>
                        <p class="text-sm text-slate-500">
                            Primero los que llevan más tiempo sin devolver ninguno.
                        </p>
                    </header>

                    <Estado
                        :cargando="false"
                        :vacio="!clientes.length"
                        mensaje-vacio="Ningún cliente tiene garrafones pendientes."
                    >
                        <div class="relative -mx-5 overflow-x-auto px-5">
                            <table class="w-full text-sm md:min-w-[720px]">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-slate-500">
                                        <th class="pb-3 pr-3 font-medium">Cliente</th>
                                        <th class="hidden pb-3 pr-3 font-medium md:table-cell">Teléfono</th>
                                        <th class="hidden pb-3 pr-3 font-medium md:table-cell">Ruta</th>
                                        <th class="pb-3 pr-3 text-right font-medium">Tiene</th>
                                        <th class="hidden pb-3 pr-3 text-right font-medium md:table-cell">En garantía</th>
                                        <th class="hidden pb-3 pr-3 font-medium md:table-cell">Último movimiento</th>
                                        <th class="pb-3 font-medium"><span class="sr-only">Acciones</span></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <template v-for="cliente in clientes" :key="cliente.id">
                                        <tr>
                                            <td class="py-3 pr-3">
                                                <RouterLink
                                                    :to="`/clientes/${cliente.id}`"
                                                    class="font-semibold text-agua-950 hover:text-marca-700"
                                                >
                                                    {{ cliente.nombre }}
                                                </RouterLink>
                                                <span v-if="cliente.direccion" class="block text-xs text-slate-500">
                                                    {{ cliente.direccion }}
                                                </span>
                                                <span class="block text-xs md:hidden" :class="antiguedad(cliente).clase">
                                                    {{ antiguedad(cliente).texto }}
                                                    <template v-if="cliente.ruta?.nombre">
                                                        <span class="text-slate-500"> · {{ cliente.ruta.nombre }}</span>
                                                    </template>
                                                </span>
                                            </td>
                                            <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">
                                                <a v-if="cliente.telefono" :href="`tel:${cliente.telefono}`" class="hover:text-marca-700">
                                                    {{ cliente.telefono }}
                                                </a>
                                                <span v-else>—</span>
                                            </td>
                                            <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">{{ cliente.ruta?.nombre ?? '—' }}</td>
                                            <td class="cifras py-3 pr-3 text-right text-lg font-bold text-agua-950">
                                                {{ cliente.garrafones_prestados }}
                                            </td>
                                            <td class="cifras hidden py-3 pr-3 text-right whitespace-nowrap text-slate-700 md:table-cell">
                                                {{ Number(cliente.deposito_en_garantia) > 0
                                                    ? quetzales(cliente.deposito_en_garantia)
                                                    : '—' }}
                                            </td>
                                            <td class="hidden py-3 pr-3 md:table-cell">
                                                <span :class="antiguedad(cliente).clase">{{ antiguedad(cliente).texto }}</span>
                                            </td>
                                            <td class="py-3 text-right whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                                    @click="abrir(cliente)"
                                                >
                                                    <span class="md:hidden">Anotar</span>
                                                    <span class="hidden md:inline">Registrar movimiento</span>
                                                </button>
                                            </td>
                                        </tr>

                                        <tr v-if="abierto === cliente.id">
                                            <td colspan="7" class="bg-slate-50 px-3 py-4">
                                                <form class="flex flex-col gap-3" @submit.prevent="registrar(cliente)">
                                                    <div class="flex flex-wrap items-end gap-3">
                                                        <div class="flex flex-col gap-1.5">
                                                            <label :for="`tipo-${cliente.id}`" class="text-sm font-medium text-agua-900">
                                                                ¿Qué pasó?
                                                            </label>
                                                            <select
                                                                :id="`tipo-${cliente.id}`"
                                                                v-model="movimiento.tipo"
                                                                class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                                            >
                                                                <option v-for="(texto, clave) in TIPOS" :key="clave" :value="clave">
                                                                    {{ texto }}
                                                                </option>
                                                            </select>
                                                        </div>

                                                        <div class="flex flex-col gap-1.5">
                                                            <label :for="`cant-${cliente.id}`" class="text-sm font-medium text-agua-900">
                                                                {{ esAjuste ? 'Corrección (+ o −)' : 'Cuántos' }}
                                                            </label>
                                                            <input
                                                                :id="`cant-${cliente.id}`"
                                                                v-model="movimiento.cantidad"
                                                                type="number"
                                                                :min="esAjuste ? undefined : 1"
                                                                :max="esAjuste || esPrestamo ? undefined : cliente.garrafones_prestados"
                                                                required
                                                                class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-right text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                                            >
                                                        </div>

                                                        <div v-if="esPerdida" class="flex items-end gap-3">
                                                            <label class="flex items-center gap-2 py-2 text-sm">
                                                                <input
                                                                    v-model="movimiento.cobrar_al_cliente"
                                                                    type="checkbox"
                                                                    class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                                                                >
                                                                <span class="text-slate-700">Cobrárselos</span>
                                                            </label>
                                                            <div v-if="movimiento.cobrar_al_cliente" class="flex flex-col gap-1.5">
                                                                <label :for="`precio-${cliente.id}`" class="text-sm font-medium text-agua-900">
                                                                    Precio del envase
                                                                </label>
                                                                <input
                                                                    :id="`precio-${cliente.id}`"
                                                                    v-model="movimiento.precio_envase"
                                                                    type="number"
                                                                    min="0.01"
                                                                    step="0.01"
                                                                    required
                                                                    placeholder="45.00"
                                                                    class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-right text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                                                >
                                                            </div>
                                                        </div>

                                                        <!--
                                                            El dinero del envase. Se enseña como una
                                                            casilla porque hay purificadoras que no
                                                            cobran garantía, y entonces nada de esto
                                                            estorba.
                                                        -->
                                                        <div v-if="esPrestamo || esDevolucion || esPerdida" class="flex items-end gap-3">
                                                            <label class="flex items-center gap-2 py-2 text-sm">
                                                                <input
                                                                    v-if="esPrestamo"
                                                                    v-model="movimiento.cobrar_deposito"
                                                                    type="checkbox"
                                                                    class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                                                                >
                                                                <input
                                                                    v-else-if="esDevolucion"
                                                                    v-model="movimiento.devolver_deposito"
                                                                    type="checkbox"
                                                                    class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                                                                >
                                                                <input
                                                                    v-else
                                                                    v-model="movimiento.usar_deposito"
                                                                    type="checkbox"
                                                                    class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                                                                >
                                                                <span class="text-slate-700">
                                                                    {{ esPrestamo ? 'Dejó depósito' : (esDevolucion ? 'Devolverle el depósito' : 'Cubrir con su depósito') }}
                                                                </span>
                                                            </label>

                                                            <div
                                                                v-if="movimiento.cobrar_deposito || movimiento.devolver_deposito || movimiento.usar_deposito"
                                                                class="flex flex-col gap-1.5"
                                                            >
                                                                <label :for="`dep-${cliente.id}`" class="text-sm font-medium text-agua-900">
                                                                    Cuánto
                                                                </label>
                                                                <input
                                                                    :id="`dep-${cliente.id}`"
                                                                    v-model="movimiento.monto_deposito"
                                                                    type="number"
                                                                    min="0.01"
                                                                    step="0.01"
                                                                    placeholder="Lo de siempre"
                                                                    class="w-32 rounded-lg border border-slate-300 px-3 py-2 text-right text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                                                >
                                                            </div>
                                                        </div>

                                                        <div v-if="esAjuste || movimiento.concepto" class="flex min-w-60 flex-1 flex-col gap-1.5">
                                                            <label :for="`nota-${cliente.id}`" class="text-sm font-medium text-agua-900">
                                                                {{ esAjuste ? '¿Por qué se corrige?' : 'Nota' }}
                                                            </label>
                                                            <input
                                                                :id="`nota-${cliente.id}`"
                                                                v-model="movimiento.concepto"
                                                                type="text"
                                                                :required="esAjuste"
                                                                placeholder="Estaban mal contados desde el cuaderno"
                                                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                                            >
                                                        </div>

                                                        <button
                                                            type="submit"
                                                            :disabled="guardando"
                                                            class="rounded-lg bg-marca-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                                                        >
                                                            {{ guardando ? 'Guardando…' : 'Registrar' }}
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900"
                                                            @click="abierto = null"
                                                        >
                                                            Cerrar
                                                        </button>
                                                    </div>

                                                    <p v-if="esPerdida && movimiento.cobrar_al_cliente" class="text-xs text-slate-500">
                                                        Se le carga a su cuenta como deuda por el envase, aunque no tenga
                                                        crédito autorizado: el garrafón ya no está.
                                                    </p>
                                                    <p
                                                        v-for="(mensaje, campo) in errores"
                                                        :key="campo"
                                                        class="text-sm text-red-600"
                                                    >
                                                        {{ mensaje }}
                                                    </p>
                                                    <p
                                                        v-if="errorDeAccion && !Object.keys(errores).length"
                                                        role="alert"
                                                        class="text-sm text-red-600"
                                                    >
                                                        {{ errorDeAccion }}
                                                    </p>
                                                </form>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4">
                            <Paginacion :pagina="pagina" :ultima-pagina="ultimaPagina" :total="total" nombre="clientes" @ir="irA" />
                        </div>
                    </Estado>
                </section>
            </template>
        </Estado>
    </div>
</template>
