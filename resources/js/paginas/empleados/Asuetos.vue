<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { fechaLarga, plural } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

/**
 * El calendario de asuetos de la purificadora.
 *
 * Quien descansa el asueto se le paga igual —eso ya pasa solo, un día
 * sin nada anotado es un día pagado—. Esta lista sirve para que la
 * asistencia sepa qué días la purificadora cerró, y para pagarle el
 * recargo a quien sí vino a trabajarlo.
 */
const asuetos = ref([])
const resumen = ref({ cuantos: 0, ya_pasaron: 0 })
const cargando = ref(true)
const error = ref('')
const trayendo = ref(false)

const anio = ref(new Date().getFullYear())

const anios = computed(() => {
    const actual = new Date().getFullYear()

    return [actual - 1, actual, actual + 1]
})

const porVenir = computed(() => resumen.value.cuantos - resumen.value.ya_pasaron)

const forma = reactive({
    abierta: false,
    id: null,
    fecha: '',
    nombre: '',
    recargo: '2',
    activo: true,
    guardando: false,
    error: '',
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/asuetos', { params: { anio: anio.value } })

        asuetos.value = data.data
        resumen.value = data.resumen
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar el calendario.')
    } finally {
        cargando.value = false
    }
}

/** Traer los de ley de un jalón, para no escribir doce fechas a mano. */
async function traerLosDeGuatemala() {
    trayendo.value = true
    error.value = ''

    try {
        const { data } = await api.post('/asuetos/de-guatemala', { anio: anio.value })

        asuetos.value = data.data
        await cargar()
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron traer los asuetos del año.')
    } finally {
        trayendo.value = false
    }
}

function abrir(asueto = null) {
    Object.assign(forma, {
        abierta: true,
        id: asueto?.id ?? null,
        fecha: asueto?.fecha ?? `${anio.value}-01-01`,
        nombre: asueto?.nombre ?? '',
        recargo: String(asueto?.recargo ?? 2),
        activo: asueto ? asueto.activo : true,
        error: '',
    })
}

async function guardar() {
    forma.guardando = true
    forma.error = ''

    const cuerpo = {
        fecha: forma.fecha,
        nombre: forma.nombre,
        recargo: forma.recargo,
        activo: forma.activo,
    }

    try {
        if (forma.id) {
            await api.put(`/asuetos/${forma.id}`, cuerpo)
        } else {
            await api.post('/asuetos', cuerpo)
        }

        forma.abierta = false
        await cargar()
    } catch (e) {
        forma.error = Object.values(erroresDeValidacion(e))[0]
            ?? mensajeDeError(e, 'No se pudo guardar el asueto.')
    } finally {
        forma.guardando = false
    }
}

async function quitar(asueto) {
    if (!confirm(`¿Quitar «${asueto.nombre}» del calendario?`)) {
        return
    }

    try {
        await api.delete(`/asuetos/${asueto.id}`)
        await cargar()
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo quitar el asueto.')
    }
}

/** Cómo se le paga a quien viene a trabajar ese día. */
function comoSePaga(recargo) {
    if (recargo <= 1) {
        return 'Se paga como día corriente'
    }

    if (recargo === 2) {
        return 'Doble a quien lo trabaje'
    }

    return `${recargo}× a quien lo trabaje`
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Asuetos"
            descripcion="Los días que la purificadora cierra, y cómo se le paga a quien viene a trabajarlos."
            volver-a="/empleados/asistencia"
        >
            <template #acciones>
                <select
                    v-model.number="anio"
                    aria-label="Año"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    @change="cargar"
                >
                    <option v-for="uno in anios" :key="uno" :value="uno">{{ uno }}</option>
                </select>
                <button
                    type="button"
                    class="rounded-xl bg-marca-600 px-4 py-3 text-sm font-semibold text-white"
                    @click="abrir()"
                >
                    Agregar un día
                </button>
            </template>
        </EncabezadoPagina>

        <Estado
            :cargando="cargando"
            :error="error"
            :vacio="false"
            texto-cargando="Cargando el calendario…"
            @reintentar="cargar"
        >
            <div class="flex flex-col gap-6">
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <p class="text-sm text-slate-600">
                        <span v-if="resumen.cuantos === 0">
                            El {{ anio }} no tiene asuetos puestos todavía.
                        </span>
                        <span v-else>
                            {{ plural(resumen.cuantos, 'asueto') }} en el {{ anio }} ·
                            {{ porVenir > 0 ? `${plural(porVenir, 'día')} por venir` : 'ya pasaron todos' }}
                        </span>
                    </p>
                    <p class="mt-2 text-sm text-slate-500">
                        El domingo no entra aquí: se descansa entre semana y se reparte el
                        domingo, así que el domingo se paga como un día corriente.
                    </p>
                    <button
                        type="button"
                        :disabled="trayendo"
                        class="mt-4 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-marca-600 ring-1 ring-slate-200 hover:bg-slate-50 disabled:opacity-60"
                        @click="traerLosDeGuatemala"
                    >
                        {{ trayendo ? 'Trayendo…' : `Traer los de ley del ${anio}` }}
                    </button>
                    <p class="mt-2 text-xs text-slate-500">
                        Los que ya estén puestos no se tocan. La fiesta del pueblo se agrega a mano.
                    </p>
                </section>

                <section
                    v-if="asuetos.length"
                    class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70"
                >
                    <ul class="divide-y divide-slate-100">
                        <li
                            v-for="asueto in asuetos"
                            :key="asueto.id"
                            class="flex flex-wrap items-baseline justify-between gap-3 px-5 py-3.5"
                            :class="asueto.activo ? '' : 'opacity-60'"
                        >
                            <div>
                                <p class="font-medium text-agua-950">
                                    {{ asueto.nombre }}
                                    <span
                                        v-if="!asueto.activo"
                                        class="ml-2 rounded bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600"
                                    >Este año no</span>
                                </p>
                                <p class="text-xs text-slate-500">
                                    {{ fechaLarga(asueto.fecha) }} ·
                                    {{ comoSePaga(asueto.recargo) }}
                                </p>
                            </div>
                            <div class="flex items-baseline gap-3">
                                <button
                                    type="button"
                                    class="text-xs font-semibold text-marca-600 hover:text-marca-700"
                                    @click="abrir(asueto)"
                                >
                                    Cambiar
                                </button>
                                <button
                                    type="button"
                                    class="text-xs font-semibold text-slate-400 hover:text-red-700"
                                    @click="quitar(asueto)"
                                >
                                    Quitar
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>
            </div>
        </Estado>

        <div
            v-if="forma.abierta"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            @click.self="forma.abierta = false"
        >
            <form
                class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl"
                @submit.prevent="guardar"
            >
                <h2 class="text-lg font-semibold text-agua-950">
                    {{ forma.id ? 'Cambiar el asueto' : 'Agregar un asueto' }}
                </h2>
                <p class="mt-1 mb-5 text-sm text-slate-600">
                    La fiesta del pueblo, el día de la empresa, lo que sea que se cierre.
                </p>

                <div class="flex flex-col gap-4">
                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Qué día</span>
                        <input
                            v-model="forma.fecha"
                            type="date"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                    </label>

                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Cómo se llama</span>
                        <input
                            v-model="forma.nombre"
                            type="text"
                            required
                            maxlength="120"
                            placeholder="Feria de Santa Rosa, Día de la empresa…"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                    </label>

                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">
                            A quien venga a trabajarlo
                        </span>
                        <select
                            v-model="forma.recargo"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                            <option value="1">Se le paga como día corriente (1×)</option>
                            <option value="1.5">Día y medio (1.5×)</option>
                            <option value="2">Doble, como la ley (2×)</option>
                            <option value="3">Triple (3×)</option>
                        </select>
                        <span class="mt-1 block text-xs text-slate-500">
                            Quien descansa el asueto se le paga igual, sin tocar nada.
                        </span>
                    </label>

                    <label class="flex items-start gap-3">
                        <input
                            v-model="forma.activo"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                        >
                        <span>
                            <span class="font-medium text-agua-900">Este año sí se guarda</span>
                            <span class="block text-sm text-slate-500">
                                Desmárquelo para dejarlo en la lista sin que cuente.
                            </span>
                        </span>
                    </label>

                    <p v-if="forma.error" role="alert" class="rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                        {{ forma.error }}
                    </p>

                    <div class="flex flex-wrap gap-3">
                        <button
                            type="submit"
                            :disabled="forma.guardando"
                            class="rounded-xl bg-marca-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            {{ forma.guardando ? 'Guardando…' : 'Guardar' }}
                        </button>
                        <button
                            type="button"
                            class="text-sm font-medium text-slate-500"
                            @click="forma.abierta = false"
                        >
                            Cancelar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>
