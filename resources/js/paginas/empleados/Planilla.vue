<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { comoFecha, fechaLarga, hoy, numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

/**
 * Lo que hay que pagarle a cada quien.
 *
 * El sueldo y la comisión por garrafón ya estaban en la ficha del
 * empleado y los faltantes de los cuadres se anotaban solos, pero el día
 * de pago había que sacarlo todo a mano.
 */
const planilla = ref(null)
const cargando = ref(true)
const error = ref('')

const primeroDelMes = () => {
    const ahora = new Date()

    return comoFecha(new Date(ahora.getFullYear(), ahora.getMonth(), 1))
}

const desde = ref(primeroDelMes())
const hasta = ref(hoy())
const abierto = ref(null)

const descuento = reactive({
    abierto: false,
    empleado_id: '',
    concepto: '',
    monto: '',
    tipo: 'adelanto',
    nota: '',
    guardando: false,
})
const erroresDelDescuento = ref({})

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const TIPOS = {
    adelanto: 'Adelanto',
    prestamo: 'Préstamo',
    faltante_cuadre: 'Faltante del cuadre',
    otro: 'Otro',
}

const empleados = computed(() => planilla.value?.data ?? [])

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/planilla', {
            params: { desde: desde.value, hasta: hasta.value },
        })

        planilla.value = data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la planilla.')
    } finally {
        cargando.value = false
    }
}

function abrirElDescuento(empleadoId) {
    erroresDelDescuento.value = {}

    Object.assign(descuento, {
        abierto: true,
        empleado_id: empleadoId,
        concepto: '',
        monto: '',
        tipo: 'adelanto',
        nota: '',
    })
}

async function guardarElDescuento() {
    descuento.guardando = true
    erroresDelDescuento.value = {}

    try {
        await api.post('/planilla/descuentos', {
            empleado_id: descuento.empleado_id,
            concepto: descuento.concepto,
            monto: Number(descuento.monto),
            tipo: descuento.tipo,
            nota: descuento.nota || null,
        })

        descuento.abierto = false
        await cargar()
    } catch (e) {
        erroresDelDescuento.value = erroresDeValidacion(e)
    } finally {
        descuento.guardando = false
    }
}

onMounted(cargar)

/** Marcar un descuento como ya cobrado, o perdonarlo. */
async function cambiarEstado(linea, estado) {
    let nota = linea.nota

    if (estado === 'perdonado') {
        nota = window.prompt('¿Por qué se le perdona?', linea.nota ?? '')

        if (!nota) {
            return
        }
    }

    try {
        await api.put(`/planilla/descuentos/${linea.id}`, { estado, nota })
        await cargar()
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cambiar el descuento.')
    }
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Planilla"
            descripcion="Sueldo por días trabajados, comisión por garrafón y lo que se le descuenta a cada quien."
            volver-a="/empleados"
        >
            <template #acciones>
                <RouterLink
                    to="/empleados/asistencia"
                    class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300 hover:text-marca-700"
                >
                    Asistencia
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <section class="flex flex-wrap items-end gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Desde</span>
                <input v-model="desde" type="date" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Hasta</span>
                <input v-model="hasta" type="date" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <button
                type="button"
                class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900 transition hover:border-marca-300"
                @click="cargar"
            >
                Armar la planilla
            </button>
        </section>

        <Estado :cargando="cargando" :error="error" :vacio="!empleados.length" mensaje-vacio="No hay empleados activos." @reintentar="cargar">
            <div class="flex flex-col gap-6">
                <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <p class="text-sm text-slate-500">Sueldos</p>
                        <p class="cifras text-2xl font-bold text-agua-950">{{ quetzales(planilla.totales.salarios) }}</p>
                    </div>
                    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <p class="text-sm text-slate-500">Comisiones</p>
                        <p class="cifras text-2xl font-bold text-agua-950">{{ quetzales(planilla.totales.comisiones) }}</p>
                        <p v-if="planilla.totales.recargos > 0" class="mt-2 text-sm text-slate-500">
                            Más {{ quetzales(planilla.totales.recargos) }} de asuetos y horas extra.
                        </p>
                    </div>
                    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <p class="text-sm text-slate-500">Descuentos</p>
                        <p class="cifras text-2xl font-bold text-red-700">−{{ quetzales(planilla.totales.descuentos) }}</p>
                        <p v-if="planilla.totales.descontado_por_faltas > 0" class="mt-2 text-sm text-slate-500">
                            Aparte, {{ quetzales(planilla.totales.descontado_por_faltas) }} de días no trabajados.
                        </p>
                    </div>
                    <div class="rounded-2xl bg-marca-600 p-5 text-white shadow-sm">
                        <p class="text-sm text-white/80">A pagar</p>
                        <p class="cifras text-2xl font-bold">{{ quetzales(planilla.totales.a_pagar) }}</p>
                    </div>
                </section>

                <section class="relative overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
                    <table class="w-full text-left text-sm md:min-w-[720px]">
                        <thead class="bg-slate-50 text-xs tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3 font-semibold">Empleado</th>
                                <th class="hidden px-4 py-3 text-right font-semibold md:table-cell">Días</th>
                                <th class="hidden px-4 py-3 text-right font-semibold md:table-cell">Sueldo</th>
                                <th class="hidden px-4 py-3 text-right font-semibold md:table-cell">Garrafones</th>
                                <th class="hidden px-4 py-3 text-right font-semibold md:table-cell">Casas</th>
                                <th class="hidden px-4 py-3 text-right font-semibold md:table-cell">Comisión</th>
                                <th class="hidden px-4 py-3 text-right font-semibold md:table-cell">Extras</th>
                                <th class="hidden px-4 py-3 text-right font-semibold md:table-cell">Descuentos</th>
                                <th class="px-4 py-3 text-right font-semibold">A pagar</th>
                                <th class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template v-for="fila in empleados" :key="fila.empleado.id">
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-agua-950">{{ fila.empleado.nombre }}</p>
                                        <p class="text-xs text-slate-500">{{ fila.empleado.puesto }}</p>
                                        <p class="text-xs text-slate-500 md:hidden">
                                            {{ numero(fila.dias.dias_pagados) }} de {{ numero(fila.dias.dias) }} días ·
                                            sueldo {{ quetzales(fila.sueldo) }}
                                            <template v-if="fila.comision > 0"> · comisión {{ quetzales(fila.comision) }}</template>
                                            <template v-if="fila.recargos > 0"> · extras {{ quetzales(fila.recargos) }}</template>
                                            <span v-if="fila.descuentos > 0" class="text-red-700">
                                                · −{{ quetzales(fila.descuentos) }}
                                            </span>
                                        </p>
                                    </td>
                                    <!-- Cómo se repartió el mes: lo primero que se
                                         pregunta cuando el sueldo no sale redondo -->
                                    <td class="cifras hidden px-4 py-3 text-right md:table-cell">
                                        <span class="font-medium text-agua-950">{{ numero(fila.dias.dias_pagados) }}</span>
                                        <span class="text-slate-400"> de {{ numero(fila.dias.dias) }}</span>
                                        <p v-if="fila.dias.no_pagados > 0" class="text-xs text-red-700">
                                            {{ numero(fila.dias.no_pagados) }} sin pagar
                                        </p>
                                    </td>
                                    <td class="cifras hidden px-4 py-3 text-right text-slate-700 md:table-cell">
                                        {{ quetzales(fila.sueldo) }}
                                        <p
                                            v-if="fila.descontado_por_faltas > 0"
                                            class="text-xs text-slate-500"
                                            :title="`Sueldo del periodo completo: ${quetzales(fila.salario_base)}`"
                                        >
                                            −{{ quetzales(fila.descontado_por_faltas) }}
                                        </p>
                                    </td>
                                    <td class="cifras hidden px-4 py-3 text-right text-slate-700 md:table-cell">{{ numero(fila.garrafones_entregados) }}</td>
                                    <!-- Casas atendidas de las que tocó: dice quién recorrió y quién no. -->
                                    <td class="cifras hidden px-4 py-3 text-right text-slate-700 md:table-cell">
                                        <template v-if="fila.paradas > 0">
                                            {{ numero(fila.casas_atendidas) }}
                                            <span class="text-xs text-slate-400">de {{ numero(fila.paradas) }}</span>
                                        </template>
                                        <span v-else class="text-slate-400">—</span>
                                    </td>
                                    <td class="cifras hidden px-4 py-3 text-right text-slate-700 md:table-cell">{{ quetzales(fila.comision) }}</td>
                                    <!-- El asueto que vino a trabajar y las horas que se quedó -->
                                    <td class="cifras hidden px-4 py-3 text-right md:table-cell" :class="fila.recargos > 0 ? 'text-violet-700' : 'text-slate-400'">
                                        <template v-if="fila.recargos > 0">
                                            {{ quetzales(fila.recargos) }}
                                            <p class="text-xs text-slate-500">
                                                <template v-if="fila.asuetos.dias > 0">
                                                    {{ plural(fila.asuetos.dias, 'asueto') }}
                                                </template>
                                                <template v-if="fila.asuetos.dias > 0 && fila.horas_extra.horas > 0"> · </template>
                                                <template v-if="fila.horas_extra.horas > 0">
                                                    {{ numero(fila.horas_extra.horas) }} h
                                                </template>
                                            </p>
                                        </template>
                                        <span v-else>—</span>
                                    </td>
                                    <td class="cifras hidden px-4 py-3 text-right md:table-cell" :class="fila.descuentos > 0 ? 'text-red-700' : 'text-slate-400'">
                                        {{ fila.descuentos > 0 ? `−${quetzales(fila.descuentos)}` : '—' }}
                                    </td>
                                    <td class="cifras px-4 py-3 text-right font-semibold whitespace-nowrap text-agua-950">{{ quetzales(fila.a_pagar) }}</td>
                                    <!-- Los dos botones no caben uno al lado del otro en el celular. -->
                                    <td class="px-4 py-3 text-right align-top md:whitespace-nowrap">
                                        <button
                                            v-if="fila.detalle_descuentos.length || fila.recargos > 0 || fila.dias_marcados.length"
                                            type="button"
                                            class="block w-full text-right text-sm font-medium whitespace-nowrap text-marca-600 hover:text-marca-700 md:inline md:w-auto"
                                            @click="abierto = abierto === fila.empleado.id ? null : fila.empleado.id"
                                        >
                                            {{ abierto === fila.empleado.id ? 'Ocultar' : 'Ver detalle' }}
                                        </button>
                                        <button
                                            type="button"
                                            class="mt-1 block w-full text-right text-sm font-medium whitespace-nowrap text-marca-600 hover:text-marca-700 md:mt-0 md:ml-3 md:inline md:w-auto"
                                            @click="abrirElDescuento(fila.empleado.id)"
                                        >
                                            Anotar
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="abierto === fila.empleado.id" class="bg-slate-50/70">
                                    <td colspan="10" class="px-4 py-3">
                                        <!-- Los días que no se trabajaron normal -->
                                        <div v-if="fila.dias_marcados.length" class="mb-3">
                                            <p class="mb-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                                Días marcados
                                            </p>
                                            <ul class="flex flex-wrap gap-2">
                                                <li
                                                    v-for="dia in fila.dias_marcados"
                                                    :key="dia.fecha"
                                                    class="rounded-lg bg-white px-3 py-1.5 text-xs ring-1 ring-slate-200/70"
                                                >
                                                    <span class="font-medium text-agua-950">
                                                        {{ fechaLarga(dia.fecha) }}
                                                    </span>
                                                    · {{ dia.texto }}<template v-if="dia.justificada"> (justificada)</template>
                                                    <span :class="dia.se_paga ? 'text-emerald-700' : 'text-red-700'">
                                                        · {{ dia.se_paga ? 'se paga' : 'no se paga' }}
                                                    </span>
                                                    <span v-if="dia.motivo" class="text-slate-500"> · {{ dia.motivo }}</span>
                                                </li>
                                            </ul>
                                        </div>

                                        <!-- Lo que se le paga de más, renglón por renglón -->
                                        <div v-if="fila.recargos > 0" class="mb-3">
                                            <p class="mb-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                                Asuetos y horas extra
                                            </p>
                                            <ul class="flex flex-wrap gap-2">
                                                <li
                                                    v-for="dia in fila.asuetos.detalle"
                                                    :key="`asueto-${dia.fecha}`"
                                                    class="rounded-lg bg-white px-3 py-1.5 text-xs ring-1 ring-slate-200/70"
                                                >
                                                    <span class="font-medium text-agua-950">{{ dia.nombre }}</span>
                                                    · {{ fechaLarga(dia.fecha) }}
                                                    · trabajado al {{ numero(dia.recargo) }}×
                                                    <span class="font-semibold text-violet-700">
                                                        · {{ quetzales(dia.monto) }}
                                                    </span>
                                                </li>
                                                <li
                                                    v-for="hora in fila.horas_extra.detalle"
                                                    :key="`hora-${hora.id}`"
                                                    class="rounded-lg bg-white px-3 py-1.5 text-xs ring-1 ring-slate-200/70"
                                                >
                                                    <span class="font-medium text-agua-950">
                                                        {{ numero(hora.horas) }} h extra
                                                    </span>
                                                    · {{ fechaLarga(hora.fecha) }}
                                                    · al {{ numero(hora.recargo) }}×
                                                    <span class="font-semibold text-violet-700">
                                                        · {{ quetzales(hora.monto) }}
                                                    </span>
                                                    <span v-if="hora.motivo" class="text-slate-500"> · {{ hora.motivo }}</span>
                                                </li>
                                            </ul>
                                        </div>

                                        <ul class="flex flex-col gap-2">
                                            <li
                                                v-for="linea in fila.detalle_descuentos"
                                                :key="linea.id"
                                                class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white px-3 py-2 ring-1 ring-slate-200/70"
                                            >
                                                <div class="min-w-0">
                                                    <p class="text-sm font-medium text-agua-950">
                                                        {{ linea.concepto }}
                                                        <span class="text-xs font-normal text-slate-500">
                                                            · {{ TIPOS[linea.tipo] ?? linea.tipo }}
                                                            · {{ fechaLarga(linea.fecha.slice(0, 10)) }}
                                                        </span>
                                                    </p>
                                                    <p v-if="linea.nota" class="text-xs text-slate-500">{{ linea.nota }}</p>
                                                </div>
                                                <div class="flex items-center gap-3">
                                                    <span class="cifras font-semibold" :class="linea.estado === 'pendiente' ? 'text-red-700' : 'text-slate-400'">
                                                        {{ quetzales(linea.monto) }}
                                                    </span>
                                                    <span
                                                        class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                                        :class="{
                                                            'bg-amber-100 text-amber-800': linea.estado === 'pendiente',
                                                            'bg-emerald-100 text-emerald-700': linea.estado === 'aplicado',
                                                            'bg-slate-100 text-slate-600': linea.estado === 'perdonado',
                                                        }"
                                                    >
                                                        {{ linea.estado }}
                                                    </span>
                                                    <template v-if="linea.estado === 'pendiente'">
                                                        <button
                                                            type="button"
                                                            class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                                            @click="cambiarEstado(linea, 'aplicado')"
                                                        >
                                                            Ya se le cobró
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="text-sm font-medium text-slate-500 hover:text-slate-700"
                                                            @click="cambiarEstado(linea, 'perdonado')"
                                                        >
                                                            Perdonar
                                                        </button>
                                                    </template>
                                                </div>
                                            </li>
                                        </ul>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </section>
            </div>
        </Estado>

        <section v-if="descuento.abierto" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-marca-200">
            <h2 class="mb-4 text-lg font-semibold text-agua-950">Anotar un descuento</h2>

            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="guardarElDescuento">
                <Campo etiqueta="Qué es" :error="erroresDelDescuento.tipo">
                    <template #default="{ id }">
                        <select :id="id" v-model="descuento.tipo" :class="CLASE_CONTROL">
                            <option v-for="(etiqueta, valor) in TIPOS" :key="valor" :value="valor">{{ etiqueta }}</option>
                        </select>
                    </template>
                </Campo>

                <Campo etiqueta="Monto" requerido :error="erroresDelDescuento.monto">
                    <template #default="{ id }">
                        <input :id="id" v-model="descuento.monto" type="number" min="0.01" step="0.01" required :class="CLASE_CONTROL">
                    </template>
                </Campo>

                <Campo etiqueta="Concepto" requerido :error="erroresDelDescuento.concepto" class="sm:col-span-2">
                    <template #default="{ id }">
                        <input :id="id" v-model="descuento.concepto" type="text" required placeholder="Adelanto de quincena" :class="CLASE_CONTROL">
                    </template>
                </Campo>

                <Campo etiqueta="Nota" :error="erroresDelDescuento.nota" class="sm:col-span-2">
                    <template #default="{ id }">
                        <textarea :id="id" v-model="descuento.nota" rows="2" :class="CLASE_CONTROL" />
                    </template>
                </Campo>

                <div class="flex flex-wrap gap-3 sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="descuento.guardando"
                        class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                    >
                        {{ descuento.guardando ? 'Guardando…' : 'Guardar' }}
                    </button>
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                        @click="descuento.abierto = false"
                    >
                        Cancelar
                    </button>
                </div>
            </form>
        </section>
    </div>
</template>
