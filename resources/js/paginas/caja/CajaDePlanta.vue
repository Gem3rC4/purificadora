<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { fechaLarga, hoy, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

/**
 * El cuadre de la caja del mostrador.
 *
 * Cada ruta cuadra cuando vuelve el camión; lo que se vendía en planta
 * no lo contaba nadie. Esta pantalla hace lo mismo con la gaveta: dice
 * cuánto debería haber, quien cierra cuenta los billetes, y la
 * diferencia se explica antes de firmar.
 */

/** Billetes y monedas que circulan en Guatemala, de mayor a menor. */
const DENOMINACIONES = [200, 100, 50, 20, 10, 5, 1, 0.5, 0.25]

const sesion = usarSesion()

const corte = ref(null)
const cargando = ref(true)
const error = ref('')

const fecha = ref(hoy())
const conteo = reactive({})
const fondo = ref('')
const guardando = ref(false)
const errorAlGuardar = ref('')
const errores = ref({})
const recontando = ref(false)

const cierre = reactive({
    resolucion_faltante: '',
    responsable_id: '',
    nota_cierre: '',
})
const empleados = ref([])

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const cerrada = computed(() => corte.value?.estado === 'cerrada')

/** Lo que suma el conteo que se está escribiendo, antes de guardarlo. */
const totalContado = computed(() =>
    DENOMINACIONES.reduce((suma, valor) => suma + valor * Number(conteo[valor] || 0), 0),
)

const hayConteoEscrito = computed(() =>
    DENOMINACIONES.some((valor) => Number(conteo[valor]) > 0),
)

/**
 * La diferencia que se enseña: la del servidor cuando el conteo guardado
 * es el que está en pantalla, y la de lo que se va escribiendo mientras
 * se cuenta.
 */
const diferencia = computed(() => {
    if (!corte.value) {
        return 0
    }

    if (!hayConteoEscrito.value) {
        return Number(corte.value.dinero.faltante)
    }

    return Number(corte.value.dinero.debe_haber) - totalContado.value
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/caja', { params: { fecha: fecha.value } })

        corte.value = data.data
        fondo.value = Number(corte.value.dinero.fondo_inicial) || ''
        cierre.nota_cierre = corte.value.nota_cierre ?? ''
        cierre.responsable_id = corte.value.responsable?.id ?? ''

        for (const valor of DENOMINACIONES) {
            conteo[valor] = ''
        }

        for (const linea of corte.value.conteo ?? []) {
            conteo[Number(linea.denominacion)] = linea.cantidad
        }

        recontando.value = false
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la caja.')
    } finally {
        cargando.value = false
    }
}

async function guardarElFondo() {
    guardando.value = true
    errores.value = {}
    errorAlGuardar.value = ''

    try {
        const { data } = await api.put(`/caja/${corte.value.id}/fondo`, {
            fondo_inicial: Number(fondo.value || 0),
        })

        corte.value = data.data
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        errorAlGuardar.value = mensajeDeError(e, 'No se pudo guardar el fondo.')
    } finally {
        guardando.value = false
    }
}

async function guardarElConteo() {
    guardando.value = true
    errores.value = {}
    errorAlGuardar.value = ''

    try {
        const { data } = await api.put(`/caja/${corte.value.id}/conteo`, {
            conteo: DENOMINACIONES
                .filter((valor) => Number(conteo[valor]) > 0)
                .map((valor) => ({ denominacion: valor, cantidad: Number(conteo[valor]) })),
        })

        corte.value = data.data
        recontando.value = false
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        errorAlGuardar.value = mensajeDeError(e, 'No se pudo guardar el conteo.')
    } finally {
        guardando.value = false
    }
}

async function cerrarLaCaja() {
    guardando.value = true
    errores.value = {}
    errorAlGuardar.value = ''

    try {
        const { data } = await api.put(`/caja/${corte.value.id}/cerrar`, {
            resolucion_faltante: cierre.resolucion_faltante || null,
            responsable_id: cierre.responsable_id || null,
            nota_cierre: cierre.nota_cierre || null,
        })

        corte.value = data.data
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        errorAlGuardar.value = mensajeDeError(e, 'No se pudo cerrar la caja.')
    } finally {
        guardando.value = false
    }
}

async function reabrir() {
    guardando.value = true
    errorAlGuardar.value = ''

    try {
        const { data } = await api.put(`/caja/${corte.value.id}/reabrir`)
        corte.value = data.data
        recontando.value = true
    } catch (e) {
        errorAlGuardar.value = mensajeDeError(e, 'No se pudo reabrir la caja.')
    } finally {
        guardando.value = false
    }
}

/** Se vacían las casillas para volver a contar desde cero. */
function recontar() {
    for (const valor of DENOMINACIONES) {
        conteo[valor] = ''
    }

    recontando.value = true
}

async function cargarEmpleados() {
    if (empleados.value.length) {
        return
    }

    try {
        const { data } = await api.get('/empleados')
        empleados.value = data.data
    } catch {
        // Si no se pudieron cargar, el cierre como pérdida sigue estando.
        empleados.value = []
    }
}

onMounted(async () => {
    await cargar()

    if (sesion.esAdmin) {
        cargarEmpleados()
    }
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Caja del mostrador"
            descripcion="Lo que debería haber en la gaveta, contra lo que hay de verdad."
        >
            <template #acciones>
                <label class="flex items-center gap-2 text-sm text-agua-900">
                    <span class="font-medium">Día</span>
                    <input
                        v-model="fecha"
                        type="date"
                        :max="hoy()"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        @change="cargar"
                    >
                </label>
            </template>
        </EncabezadoPagina>

        <Estado :cargando="cargando" :error="error" @reintentar="cargar">
            <div v-if="corte" class="flex flex-col gap-6">
                <p
                    v-if="cerrada"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-emerald-50 px-5 py-4 text-emerald-900 ring-1 ring-emerald-200"
                >
                    <span class="font-semibold">
                        Caja cerrada · {{ fechaLarga(corte.fecha.slice(0, 10)) }}
                        <span v-if="corte.cerrada_por"> · la cerró {{ corte.cerrada_por.nombre }}</span>
                    </span>
                    <button
                        v-if="sesion.esAdmin"
                        type="button"
                        :disabled="guardando"
                        class="rounded-lg border border-emerald-300 px-4 py-2 text-sm font-semibold text-emerald-900 transition hover:bg-emerald-100 disabled:opacity-60"
                        @click="reabrir"
                    >
                        Reabrir
                    </button>
                </p>

                <div class="grid gap-6 lg:grid-cols-2">
                    <!-- 1. Lo que debería haber -->
                    <section class="min-w-0 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">1. Lo que debería haber</h2>

                        <dl class="flex flex-col gap-2 text-sm">
                            <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                                <dt class="text-slate-600">Fondo con el que abrió</dt>
                                <dd class="cifras font-semibold text-agua-950">
                                    {{ quetzales(corte.dinero.fondo_inicial) }}
                                </dd>
                            </div>
                            <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                                <dt class="text-slate-600">Ventas de mostrador al contado</dt>
                                <dd class="cifras font-semibold text-agua-950">
                                    {{ quetzales(corte.dinero.ventas_contado) }}
                                </dd>
                            </div>
                            <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                                <dt class="text-slate-600">Cobros recibidos aquí</dt>
                                <dd class="cifras font-semibold text-agua-950">{{ quetzales(corte.dinero.cobros) }}</dd>
                            </div>
                            <div
                                v-if="Number(corte.dinero.depositos) !== 0"
                                class="flex justify-between border-b border-dotted border-slate-200 py-1.5"
                            >
                                <dt class="text-slate-600">Depósitos de envase</dt>
                                <dd class="cifras font-semibold text-agua-950">
                                    {{ quetzales(corte.dinero.depositos) }}
                                </dd>
                            </div>
                            <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                                <dt class="text-slate-600">Gastos pagados de la gaveta</dt>
                                <dd class="cifras font-semibold text-red-700">
                                    −{{ quetzales(corte.dinero.gastos) }}
                                </dd>
                            </div>
                            <div class="flex justify-between border-t-2 border-agua-950 py-2">
                                <dt class="font-bold text-agua-950">Debería haber</dt>
                                <dd class="cifras text-lg font-bold text-agua-950">
                                    {{ quetzales(corte.dinero.debe_haber) }}
                                </dd>
                            </div>
                        </dl>

                        <form v-if="!cerrada" class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="guardarElFondo">
                            <Campo etiqueta="Fondo con el que abrió" :error="errores.fondo_inicial" class="flex-1">
                                <template #default="{ id }">
                                    <input :id="id" v-model="fondo" type="number" min="0" step="0.01" :class="CLASE_CONTROL">
                                </template>
                            </Campo>
                            <button
                                type="submit"
                                :disabled="guardando"
                                class="rounded-xl border border-slate-200 px-5 py-2.5 font-semibold text-agua-900 transition hover:border-marca-300 disabled:opacity-60"
                            >
                                Guardar el fondo
                            </button>
                        </form>

                        <p class="mt-3 text-xs text-slate-500">
                            Solo entra lo del mostrador. Lo que se vende y se cobra en la ruta lo cuadra
                            el repartidor cuando regresa.
                        </p>
                    </section>

                    <!-- 2. Lo que hay -->
                    <section class="min-w-0 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">2. Cuente la gaveta</h2>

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
                            <span class="font-semibold text-agua-950">Hay en la gaveta</span>
                            <span class="cifras text-xl font-bold text-agua-950">
                                {{ quetzales(hayConteoEscrito ? totalContado : corte.dinero.contado) }}
                            </span>
                        </p>

                        <p
                            class="mt-3 flex items-center justify-between gap-3 rounded-lg px-3 py-3 font-semibold"
                            :class="Math.abs(diferencia) < 0.01
                                ? 'bg-emerald-50 text-emerald-800'
                                : 'bg-amber-50 text-amber-800'"
                        >
                            <span>
                                {{ Math.abs(diferencia) < 0.01 ? 'Cuadra' : (diferencia < 0 ? 'Sobra' : 'Falta') }}
                            </span>
                            <span class="cifras text-xl">{{ quetzales(Math.abs(diferencia)) }}</span>
                        </p>

                        <div v-if="!cerrada" class="mt-4 flex flex-wrap gap-3">
                            <button
                                type="button"
                                :disabled="guardando"
                                class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                                @click="guardarElConteo"
                            >
                                {{ guardando ? 'Guardando…' : 'Guardar el conteo' }}
                            </button>
                            <button
                                type="button"
                                class="rounded-xl border border-slate-200 px-5 py-2.5 font-semibold text-agua-900 transition hover:border-slate-300"
                                @click="recontar"
                            >
                                Contar de nuevo
                            </button>
                        </div>
                    </section>
                </div>

                <!-- 3. Cerrar -->
                <section v-if="!cerrada" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-1 text-lg font-semibold text-agua-950">3. Cerrar la caja</h2>
                    <p class="mb-4 text-sm text-slate-500">
                        Después de cerrar no se puede vender ni anotar gastos de este día sin que el
                        dueño la reabra.
                    </p>

                    <div v-if="Number(corte.dinero.faltante) > 0.009" class="grid gap-4 sm:grid-cols-2">
                        <Campo etiqueta="¿Qué se hace con el faltante?" :error="errores.resolucion_faltante">
                            <template #default="{ id }">
                                <select :id="id" v-model="cierre.resolucion_faltante" :class="CLASE_CONTROL">
                                    <option value="">Elija…</option>
                                    <option value="descontado_empleado">Se le descuenta a quien atendió</option>
                                    <option value="perdida_justificada">Se asume como pérdida</option>
                                </select>
                            </template>
                        </Campo>

                        <Campo
                            v-if="cierre.resolucion_faltante === 'descontado_empleado'"
                            etiqueta="¿A quién?"
                            :error="errores.responsable_id"
                        >
                            <template #default="{ id }">
                                <select :id="id" v-model="cierre.responsable_id" :class="CLASE_CONTROL">
                                    <option value="">Elija…</option>
                                    <option v-for="e in empleados" :key="e.id" :value="e.id">{{ e.nombre }}</option>
                                </select>
                            </template>
                        </Campo>
                    </div>

                    <Campo etiqueta="Nota del cierre" :error="errores.nota_cierre" class="mt-4">
                        <template #default="{ id }">
                            <textarea
                                :id="id"
                                v-model="cierre.nota_cierre"
                                rows="2"
                                placeholder="Qué pasó, si pasó algo."
                                :class="CLASE_CONTROL"
                            />
                        </template>
                    </Campo>

                    <p v-if="errorAlGuardar" role="alert" class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-red-700">
                        {{ errorAlGuardar }}
                    </p>

                    <button
                        type="button"
                        :disabled="guardando"
                        class="mt-4 rounded-xl bg-agua-900 px-6 py-3 font-semibold text-white transition hover:bg-agua-950 disabled:opacity-60"
                        @click="cerrarLaCaja"
                    >
                        {{ guardando ? 'Cerrando…' : 'Cerrar la caja del día' }}
                    </button>
                </section>

                <section v-else-if="corte.nota_cierre || corte.responsable" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-2 text-lg font-semibold text-agua-950">Cómo se cerró</h2>
                    <p v-if="corte.responsable" class="text-sm text-slate-600">
                        El faltante se le descontó a {{ corte.responsable.nombre }}.
                    </p>
                    <p v-if="corte.nota_cierre" class="text-sm text-slate-600">{{ corte.nota_cierre }}</p>
                </section>

                <p v-if="errorAlGuardar && cerrada" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">
                    {{ errorAlGuardar }}
                </p>
            </div>
        </Estado>
    </div>
</template>
