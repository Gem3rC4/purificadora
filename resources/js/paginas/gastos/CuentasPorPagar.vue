<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { hoy, numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import TarjetaIndicador from '../../componentes/TarjetaIndicador.vue'

/**
 * Lo que la purificadora debe.
 *
 * Antes se anotaba lo que se gastó pero no a quién se le debía: la
 * compra de tapones al crédito desaparecía del sistema hasta que
 * llegaba el proveedor a cobrar.
 */
const cuentas = ref([])
const totales = ref(null)
const porProveedor = ref([])
const proveedores = ref([])
const cargando = ref(true)
const error = ref('')
const soloVencidas = ref(false)

/** El pago que se está registrando, si hay alguno abierto. */
const pago = reactive({
    gasto: null,
    fecha_pago: hoy(),
    monto: '',
    forma_pago: 'efectivo',
    pagado_de_caja: false,
    guardando: false,
    error: '',
})

/** El proveedor que se está dando de alta o cambiando. */
const alta = reactive({
    abierta: false,
    id: null,
    nombre: '',
    telefono: '',
    contacto: '',
    dias_credito: '',
    guardando: false,
    error: '',
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [deudas, lista] = await Promise.all([
            api.get('/cuentas-por-pagar', {
                params: { solo_vencidas: soloVencidas.value || undefined },
            }),
            api.get('/proveedores', { params: { incluir_inactivos: 1 } }),
        ])

        cuentas.value = deudas.data.data
        totales.value = deudas.data.totales
        porProveedor.value = deudas.data.por_proveedor
        proveedores.value = lista.data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar las cuentas.')
    } finally {
        cargando.value = false
    }
}

function abrirPago(gasto) {
    Object.assign(pago, {
        gasto,
        fecha_pago: hoy(),
        // Lo normal es saldarla entera; si se le abona menos, se cambia.
        monto: Number(gasto.saldo).toFixed(2),
        forma_pago: 'efectivo',
        pagado_de_caja: false,
        error: '',
    })
}

/** Lo que quedaría debiendo después de este abono. */
const quedaDebiendo = computed(() => {
    if (! pago.gasto) {
        return 0
    }

    return Math.max(Number(pago.gasto.saldo) - Number(pago.monto || 0), 0)
})

async function registrarPago() {
    pago.guardando = true
    pago.error = ''

    try {
        await api.put(`/cuentas-por-pagar/${pago.gasto.id}/pagar`, {
            fecha_pago: pago.fecha_pago,
            monto: Number(pago.monto),
            forma_pago: pago.forma_pago,
            pagado_de_caja: pago.forma_pago === 'efectivo' && pago.pagado_de_caja,
        })

        pago.gasto = null
        await cargar()
    } catch (e) {
        pago.error = Object.values(erroresDeValidacion(e))[0]
            ?? mensajeDeError(e, 'No se pudo registrar el pago.')
    } finally {
        pago.guardando = false
    }
}

function abrirAlta(proveedor = null) {
    Object.assign(alta, {
        abierta: true,
        id: proveedor?.id ?? null,
        nombre: proveedor?.nombre ?? '',
        telefono: proveedor?.telefono ?? '',
        contacto: proveedor?.contacto ?? '',
        dias_credito: proveedor?.dias_credito ?? '',
        error: '',
    })
}

async function guardarProveedor() {
    alta.guardando = true
    alta.error = ''

    const cuerpo = {
        nombre: alta.nombre,
        telefono: alta.telefono || null,
        contacto: alta.contacto || null,
        dias_credito: alta.dias_credito === '' ? 0 : Number(alta.dias_credito),
    }

    try {
        if (alta.id) {
            await api.put(`/proveedores/${alta.id}`, cuerpo)
        } else {
            await api.post('/proveedores', cuerpo)
        }

        alta.abierta = false
        await cargar()
    } catch (e) {
        alta.error = Object.values(erroresDeValidacion(e))[0]
            ?? mensajeDeError(e, 'No se pudo guardar el proveedor.')
    } finally {
        alta.guardando = false
    }
}

function diasPara(cuenta) {
    if (! cuenta.fecha_vencimiento) {
        return null
    }

    const vence = new Date(`${cuenta.fecha_vencimiento.slice(0, 10)}T12:00`)
    const hoyMismo = new Date()

    hoyMismo.setHours(12, 0, 0, 0)

    return Math.round((vence - hoyMismo) / 86400000)
}

/** «Vencida hace 3 días», «Vence mañana», «Sin plazo». */
function plazo(cuenta) {
    const dias = diasPara(cuenta)

    if (dias === null) {
        return { texto: 'Sin plazo', clase: 'text-slate-500' }
    }

    if (dias < 0) {
        return { texto: `Vencida hace ${plural(-dias, 'día')}`, clase: 'font-semibold text-red-700' }
    }

    if (dias === 0) {
        return { texto: 'Vence hoy', clase: 'font-semibold text-amber-700' }
    }

    if (dias === 1) {
        return { texto: 'Vence mañana', clase: 'text-amber-700' }
    }

    return { texto: `Vence en ${plural(dias, 'día')}`, clase: 'text-slate-600' }
}

const sinProveedores = computed(() => proveedores.value.length === 0)

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Cuentas por pagar"
            descripcion="A quién se le compra y cuánto se le debe."
            volver-a="/gastos"
        >
            <template #acciones>
                <button
                    type="button"
                    class="rounded-xl border border-slate-200 px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300"
                    @click="abrirAlta()"
                >
                    + Nuevo proveedor
                </button>
            </template>
        </EncabezadoPagina>

        <!-- Alta de proveedor -->
        <section v-if="alta.abierta" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <h2 class="mb-4 text-lg font-semibold text-agua-950">
                {{ alta.id ? 'Cambiar el proveedor' : 'Nuevo proveedor' }}
            </h2>

            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="guardarProveedor">
                <label class="sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-agua-950">Nombre</span>
                    <input
                        v-model="alta.nombre"
                        type="text"
                        required
                        maxlength="255"
                        placeholder="Distribuidora El Sol"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </label>
                <label>
                    <span class="mb-1 block text-sm font-medium text-agua-950">Teléfono</span>
                    <input
                        v-model="alta.telefono"
                        type="tel"
                        maxlength="30"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </label>
                <label>
                    <span class="mb-1 block text-sm font-medium text-agua-950">Con quién se habla</span>
                    <input
                        v-model="alta.contacto"
                        type="text"
                        maxlength="255"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </label>
                <label>
                    <span class="mb-1 block text-sm font-medium text-agua-950">Días de plazo que da</span>
                    <input
                        v-model="alta.dias_credito"
                        type="number"
                        min="0"
                        max="365"
                        placeholder="0"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                    <span class="mt-1 block text-sm text-slate-500">
                        Se usa para proponer el vencimiento al anotar la compra.
                    </span>
                </label>

                <p v-if="alta.error" role="alert" class="text-sm text-red-700 sm:col-span-2">{{ alta.error }}</p>

                <div class="flex flex-wrap gap-3 sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="alta.guardando"
                        class="rounded-xl bg-marca-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"
                    >
                        {{ alta.guardando ? 'Guardando…' : 'Guardar' }}
                    </button>
                    <button
                        type="button"
                        class="text-sm font-medium text-slate-500"
                        @click="alta.abierta = false"
                    >
                        Cancelar
                    </button>
                </div>
            </form>
        </section>

        <Estado :cargando="cargando" :error="error" texto-cargando="Cargando cuentas…" @reintentar="cargar">
            <div class="flex flex-col gap-6">
                <section v-if="totales" class="grid gap-4 sm:grid-cols-3">
                    <TarjetaIndicador
                        titulo="Se debe"
                        :valor="quetzales(totales.por_pagar)"
                        :nota="plural(totales.cuentas, 'cuenta')"
                    />
                    <TarjetaIndicador
                        titulo="Ya vencido"
                        :valor="quetzales(totales.vencido)"
                        :nota="totales.vencido > 0 ? 'Págelo antes de que le corten el crédito' : 'Nada atrasado'"
                        :tono="totales.vencido > 0 ? 'atencion' : 'bien'"
                    />
                    <TarjetaIndicador
                        titulo="Proveedores"
                        :valor="numero(totales.proveedores)"
                        nota="con saldo pendiente"
                    />
                </section>

                <!-- A quién se le debe -->
                <section
                    v-if="porProveedor.length"
                    class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70"
                >
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">A quién se le debe</h2>

                    <ul class="divide-y divide-slate-100">
                        <li
                            v-for="fila in porProveedor"
                            :key="fila.proveedor_id ?? 'sin'"
                            class="flex items-baseline justify-between gap-3 py-2.5"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium text-agua-950">{{ fila.proveedor }}</p>
                                <p class="text-sm text-slate-500">{{ plural(fila.cuentas, 'cuenta') }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="cifras font-bold text-agua-950">{{ quetzales(fila.total) }}</p>
                                <p v-if="fila.vencido > 0" class="cifras text-sm font-semibold text-red-700">
                                    {{ quetzales(fila.vencido) }} vencido
                                </p>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- El catálogo -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Proveedores</h2>

                    <p v-if="sinProveedores" class="py-6 text-center text-slate-500">
                        Todavía no hay ninguno. Dé de alta a quien le vende garrafones, tapones o diésel.
                    </p>

                    <ul v-else class="divide-y divide-slate-100">
                        <li
                            v-for="proveedor in proveedores"
                            :key="proveedor.id"
                            class="flex items-center justify-between gap-3 py-2.5"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium" :class="proveedor.activo ? 'text-agua-950' : 'text-slate-400'">
                                    {{ proveedor.nombre }}
                                    <span v-if="!proveedor.activo" class="text-xs font-normal">(dado de baja)</span>
                                </p>
                                <p class="text-sm text-slate-500">
                                    <template v-if="proveedor.telefono">{{ proveedor.telefono }} · </template>
                                    <template v-if="proveedor.dias_credito > 0">
                                        {{ plural(proveedor.dias_credito, 'día') }} de plazo
                                    </template>
                                    <template v-else>Al contado</template>
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-4">
                                <span v-if="proveedor.saldo > 0" class="cifras font-semibold text-agua-950">
                                    {{ quetzales(proveedor.saldo) }}
                                </span>
                                <RouterLink
                                    :to="`/gastos/proveedores/${proveedor.id}`"
                                    class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                >
                                    Ver
                                </RouterLink>
                                <button
                                    type="button"
                                    class="text-sm font-medium text-slate-500 hover:text-agua-900"
                                    @click="abrirAlta(proveedor)"
                                >
                                    Cambiar
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Cada cuenta -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <header class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-lg font-semibold text-agua-950">Lo que falta pagar</h2>
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                v-model="soloVencidas"
                                type="checkbox"
                                class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                                @change="cargar"
                            >
                            <span class="text-slate-700">Solo lo vencido</span>
                        </label>
                    </header>

                    <p v-if="!cuentas.length" class="py-10 text-center text-slate-500">
                        <template v-if="sinProveedores">
                            Todavía no hay proveedores. Dé de alta uno y, al anotar un gasto, escoja
                            «Al crédito» para que la deuda aparezca aquí.
                        </template>
                        <template v-else>
                            No se le debe nada a nadie.
                        </template>
                    </p>

                    <div v-else class="relative -mx-5 overflow-x-auto px-5">
                        <table class="w-full text-sm md:min-w-[760px]">
                            <thead>
                                <tr class="border-b border-slate-200 text-left text-slate-500">
                                    <th class="pb-3 pr-3 font-medium">Compra</th>
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Proveedor</th>
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Plazo</th>
                                    <th class="pb-3 pr-3 text-right font-medium">Se debe</th>
                                    <th class="pb-3 font-medium"><span class="sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="cuenta in cuentas" :key="cuenta.id">
                                    <td class="py-3 pr-3">
                                        <p class="font-medium text-agua-950">{{ cuenta.descripcion }}</p>
                                        <p class="text-xs text-slate-500">
                                            {{ new Date(`${cuenta.fecha.slice(0, 10)}T12:00`).toLocaleDateString('es-GT') }}
                                            <template v-if="cuenta.categoria"> · {{ cuenta.categoria.nombre }}</template>
                                        </p>
                                        <p class="text-xs md:hidden" :class="plazo(cuenta).clase">
                                            <template v-if="cuenta.proveedor">{{ cuenta.proveedor.nombre }} · </template>
                                            {{ plazo(cuenta).texto }}
                                        </p>
                                        <p v-if="cuenta.abonos?.length" class="text-xs text-slate-500">
                                            {{ plural(cuenta.abonos.length, 'abono') }}:
                                            <span v-for="(abono, i) in cuenta.abonos" :key="abono.id">
                                                <template v-if="i > 0">, </template>
                                                {{ quetzales(abono.monto) }} el
                                                {{ new Date(`${abono.fecha.slice(0, 10)}T12:00`).toLocaleDateString('es-GT') }}
                                            </span>
                                        </p>
                                    </td>
                                    <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">
                                        {{ cuenta.proveedor?.nombre ?? '—' }}
                                    </td>
                                    <td class="hidden py-3 pr-3 md:table-cell" :class="plazo(cuenta).clase">
                                        {{ plazo(cuenta).texto }}
                                    </td>
                                    <td class="cifras py-3 pr-3 text-right whitespace-nowrap">
                                        <p class="font-semibold text-agua-950">{{ quetzales(cuenta.saldo) }}</p>
                                        <p v-if="cuenta.abonado > 0" class="text-xs text-slate-500">
                                            de {{ quetzales(cuenta.monto) }}
                                        </p>
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap">
                                        <button
                                            type="button"
                                            class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                            @click="abrirPago(cuenta)"
                                        >
                                            Pagar
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </Estado>

        <!-- Registrar el pago -->
        <div
            v-if="pago.gasto"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            @click.self="pago.gasto = null"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                <h2 class="text-lg font-semibold text-agua-950">Pagar la cuenta</h2>
                <p class="mt-1 mb-5 text-sm text-slate-600">
                    {{ pago.gasto.descripcion }}<template v-if="pago.gasto.proveedor">, a
                    {{ pago.gasto.proveedor.nombre }}</template>. Se le deben
                    <span class="font-semibold text-agua-950">{{ quetzales(pago.gasto.saldo) }}</span>
                    <template v-if="pago.gasto.abonado > 0">
                        (de {{ quetzales(pago.gasto.monto) }}, ya abonó {{ quetzales(pago.gasto.abonado) }})
                    </template>.
                </p>

                <form class="flex flex-col gap-4" @submit.prevent="registrarPago">
                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Cuándo se pagó</span>
                        <input
                            v-model="pago.fecha_pago"
                            type="date"
                            :max="hoy()"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                    </label>

                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Cuánto se le dio</span>
                        <input
                            v-model="pago.monto"
                            type="number"
                            step="0.01"
                            min="0.01"
                            :max="pago.gasto.saldo"
                            required
                            class="cifras w-full rounded-lg border border-slate-300 px-3 py-2.5 text-right focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                        <span v-if="quedaDebiendo > 0" class="mt-1 block text-sm text-amber-700">
                            Le quedaría debiendo {{ quetzales(quedaDebiendo) }}.
                        </span>
                        <span v-else class="mt-1 block text-sm text-slate-500">
                            Con esto la cuenta queda saldada.
                        </span>
                    </label>

                    <label>
                        <span class="mb-1 block text-sm font-medium text-agua-950">Cómo se pagó</span>
                        <select
                            v-model="pago.forma_pago"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                        </select>
                    </label>

                    <label v-if="pago.forma_pago === 'efectivo'" class="flex items-start gap-3">
                        <input
                            v-model="pago.pagado_de_caja"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                        >
                        <span>
                            <span class="font-medium text-agua-900">Salió de la caja del mostrador</span>
                            <span class="block text-sm text-slate-500">
                                Se descuenta del corte del día en que se pagó, no del día de la compra.
                            </span>
                        </span>
                    </label>

                    <p v-if="pago.error" role="alert" class="rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                        {{ pago.error }}
                    </p>

                    <div class="flex flex-wrap gap-3">
                        <button
                            type="submit"
                            :disabled="pago.guardando"
                            class="rounded-xl bg-marca-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            {{ pago.guardando ? 'Guardando…' : 'Registrar el pago' }}
                        </button>
                        <button
                            type="button"
                            class="text-sm font-medium text-slate-500"
                            @click="pago.gasto = null"
                        >
                            Cancelar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
