<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import BuscadorCliente from '../../componentes/BuscadorCliente.vue'
import Campo from '../../componentes/Campo.vue'

const route = useRoute()
const router = useRouter()

const cliente = ref(null)
const cuenta = ref(null)
const cargandoCuenta = ref(false)
const monto = ref('')
const formaPago = ref('efectivo')
const referencia = ref('')
const esAnticipo = ref(false)
const nota = ref('')
const guardando = ref(false)
const error = ref('')
const errores = ref({})
const guardado = ref(null)

const FORMAS = {
    efectivo: 'Efectivo',
    transferencia: 'Transferencia',
    deposito: 'Depósito',
    cheque: 'Cheque',
}

const necesitaReferencia = computed(() => formaPago.value !== 'efectivo')

const deuda = computed(() => Number(cuenta.value?.resumen.saldo ?? 0))

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

async function cargarCuenta() {
    cuenta.value = null

    if (!cliente.value) {
        return
    }

    cargandoCuenta.value = true

    try {
        const { data } = await api.get(`/clientes/${cliente.value.id}/estado-cuenta`)
        cuenta.value = data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la cuenta del cliente.')
    } finally {
        cargandoCuenta.value = false
    }
}

watch(cliente, cargarCuenta)

/** Las facturas pendientes, de la más vieja a la más nueva. */
const pendientes = computed(() => {
    if (!cuenta.value) {
        return []
    }

    return cuenta.value.movimientos
        .filter((m) => m.tipo === 'cargo' && Number(m.saldo_pendiente) > 0)
        .sort((a, b) => new Date(a.fecha_hora) - new Date(b.fecha_hora))
})

/**
 * A qué facturas va a parar el abono. El servidor salda primero lo más
 * viejo, así que la pantalla lo adelanta: quien cobra puede decirle al
 * cliente qué queda saldado.
 */
const reparto = computed(() => {
    let porAplicar = Number(monto.value || 0)

    return pendientes.value
        .map((cargo) => {
            const aplicado = Math.min(porAplicar, Number(cargo.saldo_pendiente))
            porAplicar = Math.max(porAplicar - aplicado, 0)

            return { cargo, aplicado, saldaCompleta: aplicado >= Number(cargo.saldo_pendiente) }
        })
        .filter((fila) => fila.aplicado > 0)
})

const sobra = computed(() => Math.max(Number(monto.value || 0) - deuda.value, 0))

// Cobrar de más tiene que ser una decisión, así que la casilla se apaga
// en cuanto el monto vuelve a caber en la deuda.
watch(sobra, (valor) => {
    if (valor <= 0) {
        esAnticipo.value = false
    }
})

watch(formaPago, () => {
    if (!necesitaReferencia.value) {
        referencia.value = ''
    }
})

function abonarTodo() {
    monto.value = deuda.value.toFixed(2)
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        const { data } = await api.post('/cobros', {
            cliente_id: cliente.value?.id,
            monto: Number(monto.value),
            forma_pago: formaPago.value,
            referencia: referencia.value || null,
            es_anticipo: esAnticipo.value,
            nota: nota.value || null,
        })

        guardado.value = data.data
        await cargarCuenta()
        monto.value = ''
        referencia.value = ''
        nota.value = ''
        esAnticipo.value = false
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo registrar el cobro.')
    } finally {
        guardando.value = false
    }
}

onMounted(async () => {
    const id = route.query.cliente

    if (!id) {
        return
    }

    try {
        const { data } = await api.get(`/clientes/${id}`)
        cliente.value = data.data
    } catch {
        // Si el enlace traía un cliente que ya no existe, se busca a mano.
    }
})

function terminar() {
    router.push('/creditos')
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Registrar cobro" descripcion="Un abono a la cuenta de un cliente." volver-a="/creditos" />

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="flex flex-col gap-6 lg:col-span-2">
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-3 text-lg font-semibold text-agua-950">¿Quién paga?</h2>
                    <BuscadorCliente :seleccionado="cliente" @elegir="cliente = $event" />
                    <p v-if="errores.cliente_id" class="mt-2 text-sm text-red-600">{{ errores.cliente_id }}</p>
                </section>

                <section v-if="cliente" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Lo que debe</h2>

                    <p v-if="cargandoCuenta" class="py-6 text-center text-slate-500">Cargando su cuenta…</p>

                    <template v-else-if="cuenta">
                        <div class="flex flex-wrap items-baseline gap-x-8 gap-y-3">
                            <div>
                                <p class="text-sm text-slate-500">Debe</p>
                                <p class="cifras text-3xl font-bold text-agua-950">{{ quetzales(deuda) }}</p>
                            </div>
                            <div v-if="cuenta.resumen.vencido > 0">
                                <p class="text-sm text-slate-500">Vencido</p>
                                <p class="cifras text-xl font-semibold text-amber-700">
                                    {{ quetzales(cuenta.resumen.vencido) }}
                                </p>
                            </div>
                            <div v-if="cuenta.resumen.a_favor > 0">
                                <p class="text-sm text-slate-500">A favor</p>
                                <p class="cifras text-xl font-semibold text-blue-700">
                                    {{ quetzales(cuenta.resumen.a_favor) }}
                                </p>
                            </div>
                        </div>

                        <p v-if="!pendientes.length" class="mt-4 text-slate-500">
                            Este cliente no tiene facturas pendientes.
                        </p>

                        <!-- A qué facturas se va a aplicar -->
                        <div v-else class="mt-5">
                            <h3 class="mb-2 text-sm font-semibold text-agua-950">
                                Facturas pendientes, de la más vieja
                            </h3>
                            <ul class="divide-y divide-slate-100">
                                <li
                                    v-for="cargo in pendientes"
                                    :key="cargo.id"
                                    class="flex items-center justify-between gap-3 py-2.5 text-sm"
                                >
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-agua-950">{{ cargo.concepto }}</p>
                                        <p class="text-xs" :class="cargo.vencido ? 'text-red-600' : 'text-slate-500'">
                                            {{ cargo.vencido
                                                ? `Vencida hace ${plural(cargo.dias_de_atraso, 'día')}`
                                                : `Vence el ${new Date(cargo.fecha_vencimiento).toLocaleDateString('es-GT')}` }}
                                        </p>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <p class="cifras font-semibold text-agua-950">
                                            {{ quetzales(cargo.saldo_pendiente) }}
                                        </p>
                                        <p
                                            v-if="reparto.find((f) => f.cargo.id === cargo.id)"
                                            class="text-xs font-medium text-emerald-700"
                                        >
                                            {{ reparto.find((f) => f.cargo.id === cargo.id).saldaCompleta
                                                ? 'Queda saldada'
                                                : `Abona ${quetzales(reparto.find((f) => f.cargo.id === cargo.id).aplicado)}` }}
                                        </p>
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </template>
                </section>
            </div>

            <aside class="flex flex-col gap-4 lg:sticky lg:top-6 lg:self-start">
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">El abono</h2>

                    <form class="flex flex-col gap-4" @submit.prevent="guardar">
                        <Campo etiqueta="Monto (Q)" requerido :error="errores.monto">
                            <template #default="{ id }">
                                <div class="flex gap-2">
                                    <input
                                        :id="id"
                                        v-model="monto"
                                        type="number"
                                        min="0.01"
                                        step="0.01"
                                        required
                                        placeholder="0.00"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-right text-lg font-semibold focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                    >
                                    <button
                                        v-if="deuda > 0"
                                        type="button"
                                        class="shrink-0 rounded-lg border border-slate-200 px-3 text-sm font-medium text-marca-700 transition hover:border-marca-300"
                                        @click="abonarTodo"
                                    >
                                        Todo
                                    </button>
                                </div>
                            </template>
                        </Campo>

                        <Campo etiqueta="Forma de pago" :error="errores.forma_pago">
                            <template #default="{ id }">
                                <select :id="id" v-model="formaPago" :class="CLASE_CONTROL">
                                    <option v-for="(texto, clave) in FORMAS" :key="clave" :value="clave">
                                        {{ texto }}
                                    </option>
                                </select>
                            </template>
                        </Campo>

                        <Campo
                            v-if="necesitaReferencia"
                            etiqueta="Número de boleta"
                            requerido
                            :error="errores.referencia"
                            ayuda="Para poder rastrearlo después con el banco."
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="referencia" type="text" required :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <!-- Cobrar de más tiene que ser deliberado -->
                        <div v-if="sobra > 0" class="rounded-lg bg-amber-50 p-3">
                            <p class="text-sm text-amber-900">
                                Son {{ quetzales(sobra) }} más de lo que debe.
                            </p>
                            <label class="mt-2 flex items-start gap-2">
                                <input
                                    v-model="esAnticipo"
                                    type="checkbox"
                                    class="mt-0.5 size-4 rounded border-amber-300 text-marca-600 focus:ring-marca-300"
                                >
                                <span class="text-sm text-amber-900">
                                    Sí, es un adelanto: déjeselo a favor.
                                </span>
                            </label>
                        </div>

                        <Campo etiqueta="Nota (opcional)" :error="errores.nota">
                            <template #default="{ id }">
                                <textarea :id="id" v-model="nota" rows="2" :class="CLASE_CONTROL" />
                            </template>
                        </Campo>

                        <p v-if="error" role="alert" class="rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                            {{ error }}
                        </p>

                        <button
                            type="submit"
                            :disabled="guardando || !cliente || !Number(monto)"
                            class="w-full rounded-xl bg-marca-600 px-4 py-3.5 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-50"
                        >
                            {{ guardando ? 'Registrando…' : 'Registrar el abono' }}
                        </button>
                    </form>
                </section>

                <section
                    v-if="guardado"
                    class="rounded-2xl bg-emerald-50 p-5 ring-1 ring-emerald-200"
                >
                    <p class="font-semibold text-emerald-900">
                        Abono {{ guardado.numero }} registrado: {{ quetzales(guardado.monto) }}
                    </p>
                    <p class="mt-1 text-sm text-emerald-800">
                        {{ guardado.cliente.nombre }} queda debiendo
                        {{ quetzales(Math.max(Number(guardado.cliente.saldo_credito), 0)) }}.
                    </p>
                    <button
                        type="button"
                        class="mt-3 text-sm font-semibold text-emerald-900 underline"
                        @click="terminar"
                    >
                        Volver a la cartera
                    </button>
                </section>
            </aside>
        </div>
    </div>
</template>
