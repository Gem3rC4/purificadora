<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { fechaLarga, horaCorta, numero, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const sesion = usarSesion()

/** Billetes y monedas que circulan en Guatemala, de mayor a menor. */
const DENOMINACIONES = [200, 100, 50, 20, 10, 5, 1, 0.5, 0.25]

/** Cómo se lee en la oficina lo que el repartidor marcó en la calle. */
const COMO_QUEDO = {
    visitado: 'Se le pasó',
    no_estaba: 'No estaba',
    no_quiso: 'No quiso',
    otro: 'Otro',
}

const jornada = ref(null)
const cargando = ref(true)
const error = ref('')

const guardando = ref(false)
const errorAlGuardar = ref('')

/*
 * Los gastos de la ruta se anotan aquí mismo.
 *
 * Antes había que salirse a Gastos, crearlo y acordarse de elegir la ruta
 * correcta, justo en el momento en que es más fácil equivocarse. Desde
 * aquí la ruta y el repartidor van puestos solos.
 */
/** Las casas por las que pasó y no terminaron en entrega. */
const paradasFallidas = computed(() =>
    (jornada.value?.paradas?.detalle ?? []).filter((parada) => parada.resultado !== 'visitado'),
)

/** Las que ni siquiera se tocaron: ahí es donde se fue el día. */
const sinPasar = computed(() => {
    const paradas = jornada.value?.paradas

    if (! paradas) {
        return 0
    }

    return Math.max((paradas.clientes_en_ruta ?? 0) - paradas.detalle.length, 0)
})

const gastos = ref([])
const categorias = ref([])
const gasto = reactive({
    abierto: false,
    descripcion: '',
    monto: '',
    categoria_gasto_id: '',
    con_comprobante: false,
    numero_comprobante: '',
    guardando: false,
})
const erroresDelGasto = ref({})

const regreso = reactive({})
const conteo = reactive({})
const notaCierre = ref('')
const recontando = ref(false)
const motivoReapertura = ref('')
const pidiendoReapertura = ref(false)

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [{ data }, susGastos] = await Promise.all([
            api.get(`/jornadas/${route.params.id}`),
            api.get('/gastos', { params: { jornada_ruta_id: route.params.id, por_pagina: 50 } }),
        ])

        jornada.value = data.data
        gastos.value = susGastos.data.data

        for (const linea of jornada.value.carga) {
            regreso[linea.producto_id] = linea.regresada || ''
        }

        for (const fila of jornada.value.conteo_efectivo ?? []) {
            conteo[Number(fila.denominacion)] = fila.cantidad
        }

        notaCierre.value = jornada.value.nota_cierre ?? ''
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la ruta.')
    } finally {
        cargando.value = false
    }
}

async function abrirElGasto() {
    erroresDelGasto.value = {}
    gasto.abierto = true

    if (categorias.value.length) {
        return
    }

    try {
        const { data } = await api.get('/categorias-gasto')

        // Las de ruta primero: combustible y viáticos son el 90 % de lo
        // que se anota al cerrar el día.
        categorias.value = [...data.data].sort(
            (a, b) => Number(b.es_de_ruta) - Number(a.es_de_ruta),
        )
        gasto.categoria_gasto_id = categorias.value[0]?.id ?? ''
    } catch (e) {
        erroresDelGasto.value = { categoria_gasto_id: mensajeDeError(e, 'No se pudieron cargar las categorías.') }
    }
}

async function guardarElGasto() {
    gasto.guardando = true
    erroresDelGasto.value = {}

    try {
        await api.post('/gastos', {
            descripcion: gasto.descripcion,
            monto: Number(gasto.monto),
            categoria_gasto_id: Number(gasto.categoria_gasto_id),
            // Lo que evita el error: la ruta y el repartidor no se eligen.
            jornada_ruta_id: jornada.value.id,
            empleado_id: jornada.value.repartidor?.id ?? null,
            con_comprobante: gasto.con_comprobante,
            numero_comprobante: gasto.con_comprobante ? gasto.numero_comprobante : null,
            forma_pago: 'efectivo',
        })

        Object.assign(gasto, {
            abierto: false,
            descripcion: '',
            monto: '',
            con_comprobante: false,
            numero_comprobante: '',
        })

        /*
         * El gasto cambia lo que el repartidor debe entregar, así que hay
         * que volver a traer la jornada. Pero sin recargar la pantalla
         * entera: quien está contando el efectivo ya escribió billetes en
         * el formulario y perdería la cuenta.
         */
        await refrescarElDinero()
    } catch (e) {
        erroresDelGasto.value = erroresDeValidacion(e)
    } finally {
        gasto.guardando = false
    }
}

/**
 * Vuelve a traer la jornada y sus gastos sin tocar lo que haya escrito en
 * el regreso ni en el conteo.
 */
async function refrescarElDinero() {
    const [{ data }, susGastos] = await Promise.all([
        api.get(`/jornadas/${route.params.id}`),
        api.get('/gastos', { params: { jornada_ruta_id: route.params.id, por_pagina: 50 } }),
    ])

    jornada.value = data.data
    gastos.value = susGastos.data.data
}

const enRuta = computed(() => ['cargada', 'en_ruta'].includes(jornada.value?.estado))
const enCuadre = computed(() => jornada.value?.estado === 'en_cuadre')
const cerrada = computed(() => jornada.value?.estado === 'cerrada')

const totalContado = computed(() =>
    DENOMINACIONES.reduce((suma, valor) => suma + valor * Number(conteo[valor] || 0), 0),
)

/** Lo que falta según el conteo que se está escribiendo, antes de guardar. */
const faltanteEnPantalla = computed(() => {
    if (!jornada.value) {
        return 0
    }

    return Number(jornada.value.dinero.debe_entregar) - totalContado.value
})

const faltante = computed(() => Number(jornada.value?.dinero.faltante ?? 0))

/**
 * El número que se enseña: el del servidor cuando el conteo guardado es
 * el bueno, y el de la pantalla mientras alguien está recontando.
 */
const faltanteVisible = computed(() =>
    enRuta.value || recontando.value ? faltanteEnPantalla.value : faltante.value,
)
const cuadra = computed(() => Math.abs(faltante.value) < 0.01)

const situacion = computed(() => {
    if (!jornada.value) {
        return null
    }

    if (enRuta.value) {
        return { texto: 'En ruta', clase: 'bg-blue-100 text-blue-700' }
    }

    if (faltante.value > 0) {
        return { texto: `Faltan ${quetzales(faltante.value)}`, clase: 'bg-amber-100 text-amber-800' }
    }

    if (faltante.value < 0) {
        return { texto: `Sobran ${quetzales(-faltante.value)}`, clase: 'bg-blue-100 text-blue-700' }
    }

    return { texto: cerrada.value ? 'Cerrada y cuadrada' : 'Cuadra', clase: 'bg-emerald-100 text-emerald-700' }
})

async function registrarRegreso() {
    guardando.value = true
    errorAlGuardar.value = ''

    try {
        const { data } = await api.put(`/jornadas/${jornada.value.id}/regreso`, {
            regreso: Object.entries(regreso).map(([productoId, cantidad]) => ({
                producto_id: Number(productoId),
                cantidad: Number(cantidad || 0),
            })),
            conteo: DENOMINACIONES.filter((valor) => Number(conteo[valor]) > 0).map((valor) => ({
                denominacion: valor,
                cantidad: Number(conteo[valor]),
            })),
        })

        jornada.value = data.data
    } catch (e) {
        errorAlGuardar.value = mensajeDeError(e, 'No se pudo registrar el regreso.')
    } finally {
        guardando.value = false
    }
}

async function cerrar(resolucion = null) {
    guardando.value = true
    errorAlGuardar.value = ''

    try {
        const { data } = await api.put(`/jornadas/${jornada.value.id}/cerrar`, {
            resolucion_faltante: resolucion,
            nota_cierre: notaCierre.value || null,
        })

        jornada.value = data.data
    } catch (e) {
        errorAlGuardar.value = mensajeDeError(e, 'No se pudo cerrar la ruta.')
    } finally {
        guardando.value = false
    }
}

async function reabrir() {
    guardando.value = true
    errorAlGuardar.value = ''

    try {
        const { data } = await api.put(`/jornadas/${jornada.value.id}/reabrir`, {
            motivo: motivoReapertura.value,
        })

        jornada.value = data.data
        pidiendoReapertura.value = false
        motivoReapertura.value = ''
    } catch (e) {
        errorAlGuardar.value = mensajeDeError(e, 'No se pudo reabrir la ruta.')
    } finally {
        guardando.value = false
    }
}

/** Se vacían las casillas y se habilita guardar el nuevo conteo. */
function volverAContar() {
    for (const valor of DENOMINACIONES) {
        conteo[valor] = ''
    }

    recontando.value = true
    errorAlGuardar.value = ''
}

async function guardarElRecuento() {
    await registrarRegreso()

    if (! errorAlGuardar.value) {
        recontando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <Estado :cargando="cargando" :error="error" texto-cargando="Cargando la ruta…" @reintentar="cargar">
            <template v-if="jornada">
                <EncabezadoPagina titulo="Cierre y cuadre de ruta" volver-a="/rutas">
                    <template #acciones>
                        <span class="rounded-full px-3 py-1.5 text-sm font-semibold" :class="situacion.clase">
                            {{ situacion.texto }}
                        </span>
                    </template>
                </EncabezadoPagina>

                <p class="-mt-4 text-sm text-slate-500">
                    {{ jornada.ruta.nombre }} · {{ jornada.repartidor.nombre }} ·
                    {{ fechaLarga(jornada.fecha.slice(0, 10)) }}
                    <template v-if="jornada.hora_salida"> · salió {{ horaCorta(jornada.hora_salida) }}</template>
                    <template v-if="jornada.hora_regreso"> · regresó {{ horaCorta(jornada.hora_regreso) }}</template>
                </p>

                <div class="grid gap-6 lg:grid-cols-3">
                    <!-- 1. Garrafones -->
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">1. Garrafones</h2>

                        <dl class="flex flex-col gap-3 text-sm">
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Salieron llenos</dt>
                                <dd class="cifras font-bold text-agua-950">{{ jornada.garrafones.cargados }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Vendidos al contado</dt>
                                <dd class="cifras font-bold text-agua-950">{{ jornada.garrafones.vendidos_contado }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Vendidos al crédito</dt>
                                <dd class="cifras font-bold text-agua-950">{{ jornada.garrafones.vendidos_credito }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Regresaron llenos</dt>
                                <dd class="cifras font-bold text-agua-950">{{ jornada.garrafones.regresados }}</dd>
                            </div>
                        </dl>

                        <p
                            class="mt-3 flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold"
                            :class="jornada.garrafones.cuadra
                                ? 'bg-emerald-50 text-emerald-800'
                                : 'bg-amber-50 text-amber-800'"
                        >
                            <span>Diferencia</span>
                            <span class="cifras">
                                {{ jornada.garrafones.diferencia }} ·
                                {{ jornada.garrafones.cuadra ? 'cuadra' : 'no cuadra' }}
                            </span>
                        </p>

                        <p class="mt-3 text-sm text-slate-500">
                            Vacíos recibidos: {{ jornada.garrafones.vacios_recibidos }} de
                            {{ jornada.garrafones.vacios_esperados }}.
                            <template v-if="jornada.garrafones.vacios_esperados > jornada.garrafones.vacios_recibidos">
                                Los
                                {{ jornada.garrafones.vacios_esperados - jornada.garrafones.vacios_recibidos }}
                                que faltan quedaron prestados a los clientes.
                            </template>
                        </p>
                    </section>

                    <!-- 2. Dinero -->
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">2. Dinero que debe entregar</h2>

                        <dl class="flex flex-col gap-3 text-sm">
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Ventas al contado</dt>
                                <dd class="cifras font-bold text-agua-950">{{ quetzales(jornada.dinero.ventas_contado) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Cobros de créditos anteriores</dt>
                                <dd class="cifras font-bold text-agua-950">{{ quetzales(jornada.dinero.cobros) }}</dd>
                            </div>
                            <div
                                v-if="Number(jornada.dinero.depositos) !== 0"
                                class="flex justify-between gap-3 border-b border-slate-100 pb-3"
                            >
                                <dt class="text-slate-600">Depósitos de envase cobrados</dt>
                                <dd class="cifras font-bold text-agua-950">{{ quetzales(jornada.dinero.depositos) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Gastos en ruta con comprobante</dt>
                                <dd class="cifras font-bold text-agua-950">−{{ quetzales(jornada.dinero.gastos) }}</dd>
                            </div>
                        </dl>

                        <!-- Los gastos de la ruta, y cómo anotar uno más -->
                        <div class="mt-4 border-t border-slate-100 pt-4">
                            <ul v-if="gastos.length" class="mb-3 flex flex-col gap-1.5 text-sm">
                                <li
                                    v-for="suGasto in gastos"
                                    :key="suGasto.id"
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <span class="min-w-0 text-slate-600">
                                        <span class="truncate">{{ suGasto.descripcion }}</span>
                                        <span class="text-xs text-slate-400">
                                            · {{ suGasto.categoria?.nombre ?? 'Sin categoría' }}
                                            <template v-if="!suGasto.con_comprobante"> · sin comprobante</template>
                                        </span>
                                    </span>
                                    <span class="cifras shrink-0 font-medium text-agua-900">
                                        {{ quetzales(suGasto.monto) }}
                                    </span>
                                </li>
                            </ul>

                            <button
                                v-if="!gasto.abierto && !cerrada"
                                type="button"
                                class="text-sm font-semibold text-marca-600 hover:text-marca-700"
                                @click="abrirElGasto"
                            >
                                + Anotar un gasto de esta ruta
                            </button>

                            <form
                                v-else-if="gasto.abierto"
                                class="flex flex-col gap-3 rounded-xl bg-slate-50 p-3"
                                @submit.prevent="guardarElGasto"
                            >
                                <p class="text-xs text-slate-500">
                                    Se anota a {{ jornada.ruta?.nombre }}
                                    <template v-if="jornada.repartidor"> y a {{ jornada.repartidor.nombre }}</template>.
                                </p>

                                <Campo etiqueta="En qué se gastó" requerido :error="erroresDelGasto.descripcion">
                                    <template #default="{ id }">
                                        <input
                                            :id="id"
                                            v-model="gasto.descripcion"
                                            type="text"
                                            required
                                            autofocus
                                            placeholder="Diésel del camión"
                                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                        >
                                    </template>
                                </Campo>

                                <div class="grid gap-3 sm:grid-cols-2">
                                    <Campo etiqueta="Cuánto (Q)" requerido :error="erroresDelGasto.monto">
                                        <template #default="{ id }">
                                            <input
                                                :id="id"
                                                v-model="gasto.monto"
                                                type="number"
                                                min="0.01"
                                                step="0.01"
                                                required
                                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                            >
                                        </template>
                                    </Campo>

                                    <Campo etiqueta="Categoría" requerido :error="erroresDelGasto.categoria_gasto_id">
                                        <template #default="{ id }">
                                            <select
                                                :id="id"
                                                v-model="gasto.categoria_gasto_id"
                                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                            >
                                                <option v-for="categoria in categorias" :key="categoria.id" :value="categoria.id">
                                                    {{ categoria.nombre }}
                                                </option>
                                            </select>
                                        </template>
                                    </Campo>
                                </div>

                                <label class="flex items-center gap-2 text-sm">
                                    <input
                                        v-model="gasto.con_comprobante"
                                        type="checkbox"
                                        class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                                    >
                                    <span class="text-slate-700">Trae comprobante</span>
                                </label>

                                <Campo
                                    v-if="gasto.con_comprobante"
                                    etiqueta="Número del comprobante"
                                    requerido
                                    :error="erroresDelGasto.numero_comprobante"
                                >
                                    <template #default="{ id }">
                                        <input
                                            :id="id"
                                            v-model="gasto.numero_comprobante"
                                            type="text"
                                            required
                                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                        >
                                    </template>
                                </Campo>

                                <div class="flex gap-2">
                                    <button
                                        type="submit"
                                        :disabled="gasto.guardando"
                                        class="rounded-lg bg-marca-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                                    >
                                        {{ gasto.guardando ? 'Guardando…' : 'Anotar el gasto' }}
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-agua-900"
                                        @click="gasto.abierto = false"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Si gastó más de lo que cobró, el dinero va al revés. -->
                        <p class="mt-3 flex items-center justify-between gap-3 rounded-lg bg-slate-100 px-3 py-3">
                            <span class="font-semibold text-agua-950">
                                {{ Number(jornada.dinero.debe_entregar) < 0 ? 'Se le debe al repartidor' : 'Debe entregar' }}
                            </span>
                            <span class="cifras text-xl font-bold text-agua-950">
                                {{ quetzales(Math.abs(Number(jornada.dinero.debe_entregar))) }}
                            </span>
                        </p>

                        <p class="mt-3 flex justify-between gap-3 text-sm text-slate-500">
                            <span>Vendido al crédito hoy (no es efectivo)</span>
                            <span class="cifras">{{ quetzales(jornada.dinero.ventas_credito) }}</span>
                        </p>
                    </section>

                    <!-- 3. Conteo de efectivo -->
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">3. Conteo de efectivo</h2>

                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 text-left text-slate-500">
                                    <th class="pb-2 pr-2 font-medium">Billete</th>
                                    <th class="pb-2 pr-2 text-center font-medium">Cantidad</th>
                                    <th class="pb-2 text-right font-medium">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="valor in DENOMINACIONES" :key="valor">
                                    <td class="cifras py-1.5 pr-2 text-slate-700">{{ quetzales(valor) }}</td>
                                    <td class="py-1.5 pr-2 text-center">
                                        <input
                                            v-model="conteo[valor]"
                                            type="number"
                                            min="0"
                                            :disabled="cerrada"
                                            :aria-label="`Cuántos billetes de ${valor}`"
                                            class="w-16 rounded-lg border border-slate-300 px-2 py-1 text-right disabled:bg-slate-50 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                        >
                                    </td>
                                    <td class="cifras py-1.5 text-right text-slate-700">
                                        {{ Number(conteo[valor]) > 0 ? quetzales(valor * Number(conteo[valor])) : '—' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <p class="mt-3 flex items-center justify-between gap-3 rounded-lg bg-slate-100 px-3 py-3">
                            <span class="font-semibold text-agua-950">Entregó</span>
                            <span class="cifras text-xl font-bold text-agua-950">{{ quetzales(totalContado) }}</span>
                        </p>

                        <p
                            v-if="!enRuta || totalContado > 0"
                            class="mt-3 flex items-center justify-between gap-3 rounded-lg px-3 py-3 font-semibold"
                            :class="Math.abs(faltanteVisible) < 0.01
                                ? 'bg-emerald-50 text-emerald-800'
                                : 'bg-amber-50 text-amber-800'"
                        >
                            <span>{{ faltanteVisible < 0 ? 'Sobrante' : 'Faltante' }}</span>
                            <span class="cifras text-xl">{{ quetzales(Math.abs(faltanteVisible)) }}</span>
                        </p>
                    </section>
                </div>

                <!-- Qué hacer -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <!-- Todavía en ruta: se registra el regreso -->
                    <template v-if="enRuta">
                        <h2 class="mb-1 text-lg font-semibold text-agua-950">4. Cuando regrese el camión</h2>
                        <p class="mb-4 text-sm text-slate-500">
                            Cuente lo que trae de vuelta y el efectivo. Lo que no se cuente se da por no regresado.
                        </p>

                        <div class="grid gap-4 sm:grid-cols-2 lg:w-2/3">
                            <div v-for="linea in jornada.carga" :key="linea.producto_id" class="flex flex-col gap-1.5">
                                <label class="text-sm font-medium text-agua-900">
                                    {{ linea.producto }} de vuelta
                                    <span class="font-normal text-slate-500">(a lo sumo {{ linea.esperada }})</span>
                                </label>
                                <input
                                    v-model="regreso[linea.producto_id]"
                                    type="number"
                                    min="0"
                                    :max="linea.esperada"
                                    class="w-32 rounded-lg border border-slate-300 px-3 py-2 text-right focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                >
                            </div>
                        </div>

                        <p v-if="errorAlGuardar" role="alert" class="mt-4 rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                            {{ errorAlGuardar }}
                        </p>

                        <button
                            type="button"
                            :disabled="guardando"
                            class="mt-5 rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                            @click="registrarRegreso"
                        >
                            {{ guardando ? 'Guardando…' : 'Registrar el regreso' }}
                        </button>
                    </template>

                    <!-- Ya contado: se decide el faltante -->
                    <template v-else-if="enCuadre">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">
                            {{ cuadra ? '4. Cerrar la ruta' : '4. ¿Qué hacer con el faltante?' }}
                        </h2>

                        <div class="flex flex-col gap-1.5 lg:w-2/3">
                            <label for="nota" class="text-sm font-medium text-agua-900">Nota del cierre</label>
                            <textarea
                                id="nota"
                                v-model="notaCierre"
                                rows="2"
                                placeholder="Ej.: el repartidor indica que un cliente pagó de menos"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            />
                        </div>

                        <p v-if="errorAlGuardar" role="alert" class="mt-4 rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                            {{ errorAlGuardar }}
                        </p>

                        <!-- Mientras se recuenta, lo único que toca es guardar. -->
                        <div v-if="recontando" class="mt-5 flex flex-wrap items-center gap-3">
                            <button
                                type="button"
                                :disabled="guardando"
                                class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                                @click="guardarElRecuento"
                            >
                                {{ guardando ? 'Guardando…' : 'Guardar el nuevo conteo' }}
                            </button>
                            <button
                                type="button"
                                class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                                @click="cargar(); recontando = false"
                            >
                                Dejarlo como estaba
                            </button>
                            <p class="w-full text-sm text-slate-500">
                                Teclee de nuevo los billetes: el faltante se va calculando arriba.
                            </p>
                        </div>

                        <div v-else class="mt-5 flex flex-wrap gap-3">
                            <template v-if="faltante > 0">
                                <button
                                    type="button"
                                    :disabled="guardando"
                                    class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                                    @click="cerrar('descontado_repartidor')"
                                >
                                    Descontar {{ quetzales(faltante) }} al repartidor y cerrar
                                </button>
                                <button
                                    type="button"
                                    :disabled="guardando"
                                    class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300 disabled:opacity-60"
                                    @click="cerrar('perdida_justificada')"
                                >
                                    Cerrar como pérdida justificada
                                </button>
                            </template>

                            <button
                                v-else
                                type="button"
                                :disabled="guardando"
                                class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                                @click="cerrar()"
                            >
                                {{ guardando ? 'Cerrando…' : 'Cerrar la ruta' }}
                            </button>

                            <button
                                type="button"
                                class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                                @click="volverAContar"
                            >
                                Volver a contar
                            </button>
                        </div>

                        <p v-if="faltante > 0" class="mt-3 text-sm text-slate-500">
                            El descuento queda registrado en Empleados y aparece en la planilla de la semana.
                            La pérdida justificada necesita explicación en la nota.
                        </p>
                    </template>

                    <!-- Cerrada -->
                    <template v-else-if="cerrada">
                        <h2 class="mb-2 text-lg font-semibold text-agua-950">Ruta cerrada</h2>
                        <p class="text-slate-600">
                            <template v-if="jornada.resolucion_faltante === 'descontado_repartidor'">
                                El faltante de {{ quetzales(faltante) }} se le descontó a
                                {{ jornada.repartidor.nombre }}.
                            </template>
                            <template v-else-if="jornada.resolucion_faltante === 'perdida_justificada'">
                                El faltante de {{ quetzales(faltante) }} se asumió como pérdida.
                            </template>
                            <template v-else>La ruta cerró sin faltante.</template>
                        </p>
                        <p v-if="jornada.nota_cierre" class="mt-2 whitespace-pre-line text-sm text-slate-500">
                            {{ jornada.nota_cierre }}
                        </p>

                        <div v-if="sesion.esAdmin" class="mt-5">
                            <button
                                v-if="!pidiendoReapertura"
                                type="button"
                                class="rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-semibold text-slate-600 transition hover:border-amber-300 hover:text-amber-800"
                                @click="pidiendoReapertura = true"
                            >
                                Reabrir el cuadre
                            </button>

                            <form v-else class="flex flex-col gap-3 lg:w-2/3" @submit.prevent="reabrir">
                                <label for="motivo" class="text-sm font-medium text-agua-900">
                                    ¿Por qué se reabre?
                                </label>
                                <textarea
                                    id="motivo"
                                    v-model="motivoReapertura"
                                    rows="2"
                                    required
                                    minlength="4"
                                    placeholder="Apareció el dinero"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                />
                                <p class="text-xs text-slate-500">
                                    Se deshace el descuento al repartidor y el producto vuelve al camión.
                                    Queda escrito quién lo reabrió y por qué.
                                </p>
                                <p v-if="errorAlGuardar" role="alert" class="text-sm text-red-600">{{ errorAlGuardar }}</p>
                                <div class="flex gap-2">
                                    <button
                                        type="submit"
                                        :disabled="guardando"
                                        class="rounded-lg bg-amber-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-amber-700 disabled:opacity-60"
                                    >
                                        {{ guardando ? 'Reabriendo…' : 'Sí, reabrir' }}
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-slate-200 px-5 py-2.5 text-sm font-semibold text-agua-900"
                                        @click="pidiendoReapertura = false"
                                    >
                                        No
                                    </button>
                                </div>
                            </form>
                        </div>
                    </template>
                </section>

                <!-- Paradas -->
                <section
                    v-if="jornada.paradas"
                    class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70"
                >
                    <header class="mb-4">
                        <h2 class="text-lg font-semibold text-agua-950">
                            Paradas del día
                            <span class="font-normal text-slate-500">
                                ({{ numero(jornada.paradas.detalle.length) }} de
                                {{ numero(jornada.paradas.clientes_en_ruta ?? 0) }} casas)
                            </span>
                        </h2>
                        <p class="text-sm text-slate-500">
                            Un día flojo se explica aquí: si el camión no salió, o si salió y no
                            encontró a nadie.
                        </p>
                    </header>

                    <div class="mb-5 grid gap-3 sm:grid-cols-4">
                        <div class="rounded-xl bg-emerald-50 px-4 py-3">
                            <p class="text-xs text-emerald-900">Atendidas</p>
                            <p class="cifras text-xl font-bold text-emerald-900">
                                {{ numero(jornada.paradas.atendidas) }}
                            </p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3">
                            <p class="text-xs text-slate-600">No estaba</p>
                            <p class="cifras text-xl font-bold text-agua-950">
                                {{ numero(jornada.paradas.no_estaba) }}
                            </p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3">
                            <p class="text-xs text-slate-600">No quiso</p>
                            <p class="cifras text-xl font-bold text-agua-950">
                                {{ numero(jornada.paradas.no_quiso) }}
                            </p>
                        </div>
                        <div class="rounded-xl bg-amber-50 px-4 py-3">
                            <p class="text-xs text-amber-900">Sin pasar</p>
                            <p class="cifras text-xl font-bold text-amber-900">
                                {{ numero(sinPasar) }}
                            </p>
                        </div>
                    </div>

                    <p v-if="!paradasFallidas.length" class="text-sm text-slate-500">
                        Todas las casas por las que pasó terminaron en entrega.
                    </p>

                    <ul v-else class="divide-y divide-slate-100 text-sm">
                        <li
                            v-for="parada in paradasFallidas"
                            :key="parada.id"
                            class="flex items-baseline justify-between gap-3 py-2.5"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium text-agua-950">
                                    {{ parada.cliente?.nombre ?? 'Cliente' }}
                                </p>
                                <p v-if="parada.nota" class="truncate text-slate-500">{{ parada.nota }}</p>
                            </div>
                            <span class="shrink-0 text-slate-600">
                                {{ COMO_QUEDO[parada.resultado] ?? parada.resultado }} ·
                                {{ horaCorta(parada.hora) }}
                            </span>
                        </li>
                    </ul>
                </section>

                <!-- Entregas -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <header class="mb-4 flex items-baseline justify-between gap-3">
                        <h2 class="text-lg font-semibold text-agua-950">
                            Entregas de la ruta
                            <span class="font-normal text-slate-500">({{ jornada.ventas?.length ?? 0 }})</span>
                        </h2>
                    </header>

                    <p v-if="!jornada.ventas?.length" class="py-8 text-center text-slate-500">
                        Todavía no hay entregas registradas.
                    </p>

                    <div v-else class="relative -mx-5 overflow-x-auto px-5">
                        <table class="w-full text-sm md:min-w-[640px]">
                            <thead>
                                <tr class="border-b border-slate-200 text-left text-slate-500">
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Hora</th>
                                    <th class="pb-3 pr-3 font-medium">Cliente</th>
                                    <th class="pb-3 pr-3 text-right font-medium">Entregados</th>
                                    <th class="hidden pb-3 pr-3 text-right font-medium md:table-cell">Vacíos</th>
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Pago</th>
                                    <th class="pb-3 text-right font-medium">Monto</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="venta in jornada.ventas" :key="venta.id">
                                    <td class="hidden py-3 pr-3 text-slate-600 md:table-cell">{{ horaCorta(venta.fecha_hora) }}</td>
                                    <td class="py-3 pr-3 font-medium text-agua-950">
                                        {{ venta.cliente?.nombre ?? 'Venta suelta' }}
                                        <span class="block text-xs font-normal text-slate-500 capitalize md:hidden">
                                            {{ horaCorta(venta.fecha_hora) }} · {{ venta.forma_pago }}
                                            · {{ venta.envases_recibidos }} vacíos
                                        </span>
                                    </td>
                                    <td class="cifras py-3 pr-3 text-right">
                                        {{ numero(venta.items.reduce((suma, i) => suma + i.cantidad, 0)) }}
                                    </td>
                                    <td class="cifras hidden py-3 pr-3 text-right md:table-cell">{{ venta.envases_recibidos }}</td>
                                    <td class="hidden py-3 pr-3 capitalize md:table-cell">{{ venta.forma_pago }}</td>
                                    <td class="cifras py-3 text-right font-semibold whitespace-nowrap text-agua-950">
                                        {{ quetzales(venta.total) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </Estado>
    </div>
</template>
