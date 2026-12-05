<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { fechaLarga, numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import { RouterLink } from 'vue-router'

/**
 * Quién vino a trabajar y quién no.
 *
 * Se anota solo lo que se sale de lo normal. Obligar a marcar presente
 * a cinco personas todos los días sería la manera más segura de que
 * nadie marque nada, así que el día en blanco quiere decir que vino.
 */
const filas = ref([])
const estados = ref([])
const asuetos = ref([])
const horasExtra = reactive({ data: [], resumen: { horas: 0, monto: 0 } })
const cargando = ref(true)
const error = ref('')

const ahora = new Date()
const mes = ref(`${ahora.getFullYear()}-${String(ahora.getMonth() + 1).padStart(2, '0')}`)

const INICIALES = {
    presente: 'V',
    falta: 'F',
    permiso: 'P',
    vacaciones: 'V.',
    suspension: 'S',
    asueto_trabajado: 'A',
}

const COLORES = {
    falta: 'bg-red-100 text-red-800',
    permiso: 'bg-amber-100 text-amber-800',
    vacaciones: 'bg-sky-100 text-sky-800',
    suspension: 'bg-slate-200 text-slate-700',
    presente: 'bg-emerald-100 text-emerald-800',
    asueto_trabajado: 'bg-violet-100 text-violet-800',
}

// «Ma» y «Mi» y no dos emes seguidas, que nadie distingue.
const DIAS_CORTOS = ['L', 'Ma', 'Mi', 'J', 'V', 'S', 'D']

/** Marcar un día o un bloque de días. */
const marca = reactive({
    abierta: false,
    empleado: null,
    desde: '',
    hasta: '',
    estado: 'falta',
    justificada: false,
    se_paga: false,
    motivo: '',
    hora_entrada: '',
    hora_salida: '',
    guardando: false,
    error: '',
})

const desde = computed(() => `${mes.value}-01`)

const hasta = computed(() => {
    const [ano, numeroDeMes] = mes.value.split('-').map(Number)

    return `${mes.value}-${String(new Date(ano, numeroDeMes, 0).getDate()).padStart(2, '0')}`
})

/** Los días del mes, con su letra, para los encabezados de la tabla. */
const diasDelMes = computed(() => {
    const [ano, numeroDeMes] = mes.value.split('-').map(Number)
    const cuantos = new Date(ano, numeroDeMes, 0).getDate()

    return Array.from({ length: cuantos }, (_, i) => {
        const fecha = new Date(ano, numeroDeMes - 1, i + 1)
        const dia = fecha.getDay() === 0 ? 7 : fecha.getDay()

        return {
            numero: i + 1,
            dia,
            letra: DIAS_CORTOS[dia - 1],
            fecha: `${mes.value}-${String(i + 1).padStart(2, '0')}`,
        }
    })
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/asistencias', {
            params: { desde: desde.value, hasta: hasta.value },
        })

        filas.value = data.data
        estados.value = data.estados
        asuetos.value = data.asuetos ?? []

        const extra = await api.get('/horas-extra', {
            params: { desde: desde.value, hasta: hasta.value },
        })

        horasExtra.data = extra.data.data
        horasExtra.resumen = extra.data.resumen
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la asistencia.')
    } finally {
        cargando.value = false
    }
}

/** El asueto que cae ese día, si hay uno. */
function asuetoDe(fecha) {
    return asuetos.value.find((a) => a.fecha === fecha) ?? null
}

function marcaDe(fila, fecha) {
    return fila.marcas.find((m) => m.fecha === fecha) ?? null
}

function esDiaDeTrabajo(fila, dia) {
    return fila.dias_que_trabaja.includes(dia)
}

function abrirMarca(fila, fecha = null, estado = 'falta') {
    const escogido = estados.value.find((e) => e.estado === estado)

    Object.assign(marca, {
        abierta: true,
        empleado: fila.empleado,
        desde: fecha ?? desde.value,
        hasta: fecha ?? '',
        estado,
        justificada: false,
        se_paga: escogido ? escogido.se_paga : false,
        motivo: '',
        hora_entrada: '',
        hora_salida: '',
        error: '',
    })
}

/** Al cambiar de estado se propone lo normal para ese estado. */
function alCambiarEstado() {
    const escogido = estados.value.find((e) => e.estado === marca.estado)

    marca.se_paga = escogido ? escogido.se_paga : false

    if (marca.estado !== 'falta') {
        marca.justificada = false
    }
}

async function guardarMarca() {
    marca.guardando = true
    marca.error = ''

    try {
        await api.post('/asistencias', {
            empleado_id: marca.empleado.id,
            desde: marca.desde,
            hasta: marca.hasta || marca.desde,
            estado: marca.estado,
            se_paga: marca.se_paga,
            justificada: marca.justificada,
            motivo: marca.motivo || null,
            hora_entrada: marca.hora_entrada || null,
            hora_salida: marca.hora_salida || null,
        })

        marca.abierta = false
        await cargar()
    } catch (e) {
        marca.error = Object.values(erroresDeValidacion(e))[0]
            ?? mensajeDeError(e, 'No se pudo marcar.')
    } finally {
        marca.guardando = false
    }
}

async function borrarMarca(id) {
    try {
        await api.delete(`/asistencias/${id}`)
        await cargar()
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo quitar la marca.')
    }
}

/** Anotar las horas que alguien se quedó de más. */
const extra = reactive({
    abierta: false,
    empleado_id: '',
    fecha: '',
    horas: '',
    recargo: '1.5',
    motivo: '',
    guardando: false,
    error: '',
})

const hoy = new Date().toISOString().slice(0, 10)

function abrirExtra(empleadoId = '') {
    Object.assign(extra, {
        abierta: true,
        empleado_id: empleadoId || (filas.value[0]?.empleado.id ?? ''),
        // El mes que se está viendo, pero nunca un día que no ha pasado.
        fecha: hasta.value > hoy ? hoy : hasta.value,
        horas: '',
        recargo: '1.5',
        motivo: '',
        error: '',
    })
}

async function guardarExtra() {
    extra.guardando = true
    extra.error = ''

    try {
        await api.post('/horas-extra', {
            empleado_id: extra.empleado_id,
            fecha: extra.fecha,
            horas: extra.horas,
            recargo: extra.recargo,
            motivo: extra.motivo || null,
        })

        extra.abierta = false
        await cargar()
    } catch (e) {
        extra.error = Object.values(erroresDeValidacion(e))[0]
            ?? mensajeDeError(e, 'No se pudieron anotar las horas.')
    } finally {
        extra.guardando = false
    }
}

async function borrarExtra(id) {
    try {
        await api.delete(`/horas-extra/${id}`)
        await cargar()
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron quitar las horas.')
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Asistencia"
            descripcion="Quién vino a trabajar. El día en blanco quiere decir que vino."
            volver-a="/empleados"
        >
            <template #acciones>
                <RouterLink
                    to="/empleados/asuetos"
                    class="rounded-xl bg-white px-4 py-3 text-sm font-semibold text-marca-600 ring-1 ring-slate-200 hover:bg-slate-50"
                >
                    Asuetos
                </RouterLink>
                <input
                    v-model="mes"
                    type="month"
                    aria-label="Mes"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    @change="cargar"
                >
            </template>
        </EncabezadoPagina>

        <Estado
            :cargando="cargando"
            :error="error"
            :vacio="!filas.length"
            mensaje-vacio="No hay empleados activos."
            texto-cargando="Cargando la asistencia…"
            @reintentar="cargar"
        >
            <div class="flex flex-col gap-6">
                <!-- El mes de un vistazo -->
                <section class="relative overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs text-slate-500">
                            <tr>
                                <th class="sticky left-0 z-10 bg-slate-50 px-4 py-3 font-semibold">Empleado</th>
                                <th
                                    v-for="dia in diasDelMes"
                                    :key="dia.numero"
                                    class="w-8 px-0 py-2 text-center font-semibold"
                                    :class="asuetoDe(dia.fecha)
                                        ? 'bg-violet-50 text-violet-700'
                                        : (dia.dia >= 6 ? 'text-slate-400' : '')"
                                    :title="asuetoDe(dia.fecha)
                                        ? `${asuetoDe(dia.fecha).nombre} · asueto`
                                        : null"
                                >
                                    <span class="block">{{ dia.letra }}</span>
                                    <span class="block font-normal">{{ dia.numero }}</span>
                                </th>
                                <th class="px-3 py-3 text-right font-semibold whitespace-nowrap">Faltas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="fila in filas" :key="fila.empleado.id">
                                <td class="sticky left-0 z-10 bg-white px-4 py-3">
                                    <p class="font-medium whitespace-nowrap text-agua-950">
                                        {{ fila.empleado.nombre }}
                                    </p>
                                    <button
                                        type="button"
                                        class="text-xs font-semibold text-marca-600 hover:text-marca-700"
                                        @click="abrirMarca(fila)"
                                    >
                                        Marcar días
                                    </button>
                                </td>

                                <td
                                    v-for="dia in diasDelMes"
                                    :key="dia.numero"
                                    class="px-0 py-2 text-center"
                                >
                                    <!--
                                        Lo marcado se ve siempre, aunque después se
                                        le haya cambiado el horario y ese día ahora
                                        descanse: si no, quedaría una marca invisible
                                        que nadie puede quitar.
                                    -->
                                    <button
                                        v-if="marcaDe(fila, dia.fecha)"
                                        type="button"
                                        class="mx-auto block size-6 rounded text-xs font-bold"
                                        :class="[
                                            COLORES[marcaDe(fila, dia.fecha).estado],
                                            esDiaDeTrabajo(fila, dia.dia) ? '' : 'opacity-50',
                                        ]"
                                        :title="`${marcaDe(fila, dia.fecha).texto}${marcaDe(fila, dia.fecha).motivo ? ' · ' + marcaDe(fila, dia.fecha).motivo : ''}${esDiaDeTrabajo(fila, dia.dia) ? '' : ' · este día descansa, no cuenta'} · toque para quitar`"
                                        @click="borrarMarca(marcaDe(fila, dia.fecha).id)"
                                    >
                                        {{ INICIALES[marcaDe(fila, dia.fecha).estado] }}
                                    </button>
                                    <!--
                                        El asueto se le paga aunque descanse, así que
                                        aquí no hay nada que marcar; el botón es para
                                        decir que sí vino, que es lo que se paga aparte.
                                    -->
                                    <button
                                        v-else-if="asuetoDe(dia.fecha)"
                                        type="button"
                                        class="mx-auto block size-6 rounded bg-violet-50 text-xs font-bold text-violet-400 hover:bg-violet-100 hover:text-violet-700"
                                        :title="`${asuetoDe(dia.fecha).nombre} · descansa y se le paga. Toque si vino a trabajarlo.`"
                                        @click="abrirMarca(fila, dia.fecha, 'asueto_trabajado')"
                                    >
                                        ·
                                    </button>
                                    <!-- El día que descansa no es un día en blanco -->
                                    <span
                                        v-else-if="!esDiaDeTrabajo(fila, dia.dia)"
                                        class="block text-slate-300"
                                        :title="`${fila.empleado.nombre} descansa este día`"
                                    >·</span>
                                    <button
                                        v-else
                                        type="button"
                                        class="mx-auto block size-6 rounded text-slate-200 hover:bg-slate-100 hover:text-slate-500"
                                        :title="`Marcar el ${dia.numero}`"
                                        @click="abrirMarca(fila, dia.fecha)"
                                    >
                                        ·
                                    </button>
                                </td>

                                <td class="px-3 py-3 text-right whitespace-nowrap">
                                    <span
                                        class="cifras font-semibold"
                                        :class="fila.faltas > 0 ? 'text-red-700' : 'text-slate-400'"
                                    >{{ numero(fila.faltas) }}</span>
                                    <p v-if="fila.faltas_justificadas > 0" class="text-xs text-slate-500">
                                        {{ numero(fila.faltas_justificadas) }} justificada(s)
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <p class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-slate-500">
                    <span><span class="mr-1 inline-block size-3 rounded bg-red-100 align-middle" />Faltó</span>
                    <span><span class="mr-1 inline-block size-3 rounded bg-amber-100 align-middle" />Permiso</span>
                    <span><span class="mr-1 inline-block size-3 rounded bg-sky-100 align-middle" />Vacaciones</span>
                    <span><span class="mr-1 inline-block size-3 rounded bg-slate-200 align-middle" />Suspensión del IGSS</span>
                    <span><span class="mr-1 inline-block size-3 rounded bg-violet-100 align-middle" />Trabajó el asueto</span>
                    <span>· el punto gris es su día de descanso</span>
                </p>

                <!-- Lo que se le descuenta a cada quien -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Cómo queda el mes</h2>

                    <ul class="divide-y divide-slate-100">
                        <li
                            v-for="fila in filas"
                            :key="fila.empleado.id"
                            class="flex flex-wrap items-baseline justify-between gap-3 py-2.5"
                        >
                            <p class="font-medium text-agua-950">{{ fila.empleado.nombre }}</p>
                            <p class="text-sm text-slate-600">
                                {{ plural(fila.dias.dias_de_trabajo, 'día') }} de trabajo ·
                                <span :class="fila.dias.no_pagados > 0 ? 'font-semibold text-red-700' : ''">
                                    {{ fila.dias.no_pagados === 0
                                        ? 'se le paga el mes completo'
                                        : `${plural(fila.dias.no_pagados, 'día')} sin pagar` }}
                                </span>
                                <span v-if="fila.dias.dias_de_asueto > 0" class="text-slate-500">
                                    · {{ plural(fila.dias.dias_de_asueto, 'asueto') }}
                                </span>
                                <span v-if="fila.asuetos_trabajados > 0" class="font-semibold text-violet-700">
                                    · trabajó {{ plural(fila.asuetos_trabajados, 'asueto') }}
                                </span>
                            </p>
                        </li>
                    </ul>
                </section>

                <!-- Las horas que alguien se quedó de más -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-semibold text-agua-950">Horas extra</h2>
                            <p class="text-sm text-slate-500">
                                Anótelas el día que pasan: a fin de mes nadie se acuerda.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-xl bg-marca-600 px-4 py-2.5 text-sm font-semibold text-white"
                            @click="abrirExtra()"
                        >
                            Anotar horas
                        </button>
                    </div>

                    <p v-if="horasExtra.data.length" class="mb-3 text-sm text-slate-600">
                        {{ numero(horasExtra.resumen.horas) }} horas en el mes ·
                        <span class="cifras font-semibold text-agua-950">
                            {{ quetzales(horasExtra.resumen.monto) }}
                        </span>
                    </p>

                    <p v-else class="text-sm text-slate-500">Este mes nadie se quedó de más.</p>

                    <ul v-if="horasExtra.data.length" class="divide-y divide-slate-100">
                        <li
                            v-for="hora in horasExtra.data"
                            :key="hora.id"
                            class="flex flex-wrap items-baseline justify-between gap-3 py-2.5"
                        >
                            <div>
                                <p class="font-medium text-agua-950">{{ hora.empleado.nombre }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ fechaLarga(hora.fecha) }} · {{ numero(hora.horas) }} h al
                                    {{ numero(hora.recargo) }}×{{ hora.motivo ? ` · ${hora.motivo}` : '' }}
                                </p>
                            </div>
                            <div class="flex items-baseline gap-3">
                                <span class="cifras font-semibold text-agua-950">
                                    {{ quetzales(hora.monto) }}
                                </span>
                                <button
                                    type="button"
                                    class="text-xs font-semibold text-slate-400 hover:text-red-700"
                                    @click="borrarExtra(hora.id)"
                                >
                                    Quitar
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>
            </div>
        </Estado>

        <!-- Anotar horas extra -->
        <div
            v-if="extra.abierta"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            @click.self="extra.abierta = false"
        >
            <form
                class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl"
                @submit.prevent="guardarExtra"
            >
                <h2 class="text-lg font-semibold text-agua-950">Horas extra</h2>
                <p class="mt-1 mb-5 text-sm text-slate-600">
                    La hora se saca sobre la jornada de ocho horas.
                </p>

                <div class="flex flex-col gap-4">
                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Quién</span>
                        <select
                            v-model="extra.empleado_id"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                            <option v-for="fila in filas" :key="fila.empleado.id" :value="fila.empleado.id">
                                {{ fila.empleado.nombre }}
                            </option>
                        </select>
                    </label>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <label class="sm:col-span-2">
                            <span class="mb-1 block text-sm font-medium text-agua-950">Qué día</span>
                            <input
                                v-model="extra.fecha"
                                type="date"
                                required
                                :max="hoy"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                        </label>
                        <label>
                            <span class="mb-1 block text-sm font-medium text-agua-950">Horas</span>
                            <input
                                v-model="extra.horas"
                                type="number"
                                step="0.25"
                                min="0.25"
                                max="12"
                                required
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                        </label>
                    </div>

                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Cómo se le paga la hora</span>
                        <select
                            v-model="extra.recargo"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                            <option value="1">Igual que una hora corriente (1×)</option>
                            <option value="1.5">Hora y media, como la ley (1.5×)</option>
                            <option value="2">Doble (2×)</option>
                        </select>
                    </label>

                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Por qué (opcional)</span>
                        <input
                            v-model="extra.motivo"
                            type="text"
                            maxlength="255"
                            placeholder="La ruta regresó tarde, se quedó lavando garrafones…"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                    </label>

                    <p v-if="extra.error" role="alert" class="rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                        {{ extra.error }}
                    </p>

                    <div class="flex flex-wrap gap-3">
                        <button
                            type="submit"
                            :disabled="extra.guardando"
                            class="rounded-xl bg-marca-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            {{ extra.guardando ? 'Guardando…' : 'Anotar' }}
                        </button>
                        <button
                            type="button"
                            class="text-sm font-medium text-slate-500"
                            @click="extra.abierta = false"
                        >
                            Cancelar
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Marcar días -->
        <div
            v-if="marca.abierta"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            @click.self="marca.abierta = false"
        >
            <form
                class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl"
                @submit.prevent="guardarMarca"
            >
                <h2 class="text-lg font-semibold text-agua-950">{{ marca.empleado.nombre }}</h2>
                <p class="mt-1 mb-5 text-sm text-slate-600">
                    {{ marca.estado === 'asueto_trabajado'
                        ? 'El día se le paga igual; aparte se le agrega el recargo del asueto.'
                        : 'Los días de descanso se saltan solos.' }}
                </p>

                <div class="flex flex-col gap-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label>
                            <span class="mb-1 block text-sm font-medium text-agua-950">Del día</span>
                            <input
                                v-model="marca.desde"
                                type="date"
                                required
                                :min="desde"
                                :max="hasta"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                        </label>
                        <label>
                            <span class="mb-1 block text-sm font-medium text-agua-950">Al día</span>
                            <input
                                v-model="marca.hasta"
                                type="date"
                                :min="marca.desde"
                                :max="hasta"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                            <span class="mt-1 block text-xs text-slate-500">Déjelo vacío para un solo día.</span>
                        </label>
                    </div>

                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Qué pasó</span>
                        <select
                            v-model="marca.estado"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            @change="alCambiarEstado"
                        >
                            <option v-for="estado in estados" :key="estado.estado" :value="estado.estado">
                                {{ estado.texto }}
                            </option>
                        </select>
                    </label>

                    <label v-if="marca.estado === 'falta'" class="flex items-start gap-3">
                        <input
                            v-model="marca.justificada"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                        >
                        <span>
                            <span class="font-medium text-agua-900">La falta queda justificada</span>
                            <span class="block text-sm text-slate-500">
                                Avisó y tenía razón. Hay que escribir el motivo.
                            </span>
                        </span>
                    </label>

                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">
                            Motivo{{ marca.justificada ? '' : ' (opcional)' }}
                        </span>
                        <input
                            v-model="marca.motivo"
                            type="text"
                            maxlength="255"
                            :required="marca.justificada"
                            placeholder="Se le enfermó el niño, fue al IGSS…"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                    </label>

                    <label v-if="marca.estado !== 'asueto_trabajado'" class="flex items-start gap-3">
                        <input
                            v-model="marca.se_paga"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                        >
                        <span>
                            <span class="font-medium text-agua-900">Ese día se le paga igual</span>
                            <span class="block text-sm text-slate-500">
                                Si no se marca, se le descuenta del sueldo del mes.
                            </span>
                        </span>
                    </label>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <label>
                            <span class="mb-1 block text-sm font-medium text-agua-950">Llegó (opcional)</span>
                            <input
                                v-model="marca.hora_entrada"
                                type="time"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                        </label>
                        <label>
                            <span class="mb-1 block text-sm font-medium text-agua-950">Salió (opcional)</span>
                            <input
                                v-model="marca.hora_salida"
                                type="time"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                        </label>
                    </div>

                    <p v-if="marca.error" role="alert" class="rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                        {{ marca.error }}
                    </p>

                    <div class="flex flex-wrap gap-3">
                        <button
                            type="submit"
                            :disabled="marca.guardando"
                            class="rounded-xl bg-marca-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            {{ marca.guardando ? 'Guardando…' : 'Marcar' }}
                        </button>
                        <button
                            type="button"
                            class="text-sm font-medium text-slate-500"
                            @click="marca.abierta = false"
                        >
                            Cancelar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>
