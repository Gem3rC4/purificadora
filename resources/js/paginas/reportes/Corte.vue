<script setup>
import { computed, onMounted, ref } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { comoFecha, fechaLarga, numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

/**
 * El corte que se imprime, se firma y se archiva.
 *
 * Una purificadora cuadra la caja en papel a fin de semana y a fin de
 * mes: cuánto se vendió, cuánto entró y en qué se gastó, gasto por gasto
 * para poder revisarlo contra los recibos.
 */
const corte = ref(null)
const cargando = ref(true)
const error = ref('')

const CLASE_CONTROL =
    'rounded-lg border border-slate-300 px-3 py-2 text-sm text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const desde = ref('')
const hasta = ref('')

/** Los periodos por los que de verdad se corta. */
function periodos() {
    const hoyMismo = new Date()
    const diaDeLaSemana = (hoyMismo.getDay() + 6) % 7   // lunes = 0

    const lunesDeEstaSemana = new Date(hoyMismo)
    lunesDeEstaSemana.setDate(hoyMismo.getDate() - diaDeLaSemana)

    const lunesPasado = new Date(lunesDeEstaSemana)
    lunesPasado.setDate(lunesDeEstaSemana.getDate() - 7)

    const domingoPasado = new Date(lunesDeEstaSemana)
    domingoPasado.setDate(lunesDeEstaSemana.getDate() - 1)

    const primeroDeEsteMes = new Date(hoyMismo.getFullYear(), hoyMismo.getMonth(), 1)
    const primeroDelPasado = new Date(hoyMismo.getFullYear(), hoyMismo.getMonth() - 1, 1)
    const ultimoDelPasado = new Date(hoyMismo.getFullYear(), hoyMismo.getMonth(), 0)

    return [
        { nombre: 'Esta semana', desde: comoFecha(lunesDeEstaSemana), hasta: comoFecha(hoyMismo) },
        { nombre: 'Semana pasada', desde: comoFecha(lunesPasado), hasta: comoFecha(domingoPasado) },
        { nombre: 'Este mes', desde: comoFecha(primeroDeEsteMes), hasta: comoFecha(hoyMismo) },
        { nombre: 'Mes pasado', desde: comoFecha(primeroDelPasado), hasta: comoFecha(ultimoDelPasado) },
    ]
}

const ELEGIBLES = periodos()

const FORMAS_DE_PAGO = {
    efectivo: 'Efectivo',
    transferencia: 'Transferencia',
    deposito: 'Depósito',
    cheque: 'Cheque',
    tarjeta: 'Tarjeta',
}

const elegido = computed(() =>
    ELEGIBLES.find((p) => p.desde === desde.value && p.hasta === hasta.value)?.nombre ?? null,
)

const quedoEnContra = computed(() => corte.value && corte.value.resultado.ganancia < 0)

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/reportes/corte', {
            params: { desde: desde.value, hasta: hasta.value },
        })

        corte.value = data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo armar el corte.')
    } finally {
        cargando.value = false
    }
}

function imprimir() {
    window.print()
}

function elegir(periodo) {
    desde.value = periodo.desde
    hasta.value = periodo.hasta
    cargar()
}

onMounted(() => {
    // Arranca en el mes en curso, que es el corte que más se pide.
    elegir(ELEGIBLES[2])
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="no-imprimir flex flex-col gap-4">
            <EncabezadoPagina
                titulo="Corte de ventas y gastos"
                descripcion="Para imprimir, firmar y archivar. Trae cada gasto, uno por uno."
                volver-a="/reportes"
            >
                <template #acciones>
                    <button
                        type="button"
                        :disabled="cargando || !corte"
                        class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                        @click="imprimir"
                    >
                        Imprimir
                    </button>
                </template>
            </EncabezadoPagina>

            <section class="flex flex-wrap items-end gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="periodo in ELEGIBLES"
                        :key="periodo.nombre"
                        type="button"
                        class="rounded-lg border px-4 py-2 text-sm font-medium transition"
                        :class="elegido === periodo.nombre
                            ? 'border-marca-500 bg-marca-50 text-marca-700'
                            : 'border-slate-200 text-agua-900 hover:border-marca-300'"
                        @click="elegir(periodo)"
                    >
                        {{ periodo.nombre }}
                    </button>
                </div>

                <span class="hidden h-9 w-px bg-slate-200 sm:block" />

                <label class="flex flex-col gap-1.5">
                    <span class="text-sm font-medium text-agua-900">Desde</span>
                    <input v-model="desde" type="date" :class="CLASE_CONTROL">
                </label>

                <label class="flex flex-col gap-1.5">
                    <span class="text-sm font-medium text-agua-900">Hasta</span>
                    <input v-model="hasta" type="date" :class="CLASE_CONTROL">
                </label>

                <button
                    type="button"
                    class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900 transition hover:border-marca-300"
                    @click="cargar"
                >
                    Armar el corte
                </button>
            </section>
        </div>

        <Estado :cargando="cargando" :error="error" @reintentar="cargar">
            <article v-if="corte" class="papel flex flex-col gap-6 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70 sm:p-8 print:rounded-none print:p-0 print:ring-0">
                <!-- Encabezado de la hoja -->
                <header class="no-cortar flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-5">
                    <div>
                        <h2 class="text-xl font-bold text-agua-950">
                            {{ corte.empresa.nombre_comercial || corte.empresa.nombre }}
                        </h2>
                        <p class="text-sm text-slate-500">
                            <span v-if="corte.empresa.nit">NIT {{ corte.empresa.nit }}</span>
                            <span v-if="corte.empresa.nit && corte.empresa.municipio"> · </span>
                            <span v-if="corte.empresa.municipio">{{ corte.empresa.municipio }}</span>
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="font-semibold text-agua-950">Corte de ventas y gastos</p>
                        <p class="text-sm text-slate-600">
                            Del {{ fechaLarga(corte.periodo.desde) }}
                        </p>
                        <p class="text-sm text-slate-600">
                            al {{ fechaLarga(corte.periodo.hasta) }}
                        </p>
                        <p class="text-xs text-slate-400">{{ plural(corte.periodo.dias, 'día') }}</p>
                    </div>
                </header>

                <!-- El resumen de la caja -->
                <section class="no-cortar">
                    <h3 class="mb-3 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                        La caja
                    </h3>
                    <dl class="flex flex-col gap-2 sm:w-2/3">
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Entró de ventas al contado</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ quetzales(corte.dinero.entro_de_contado) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Entró de cobros de crédito</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ quetzales(corte.dinero.entro_de_cobros) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-slate-300 py-1.5">
                            <dt class="font-medium text-agua-900">Entró en total</dt>
                            <dd class="cifras font-bold text-agua-950">{{ quetzales(corte.dinero.entro_en_total) }}</dd>
                        </div>
                        <div
                            v-if="Number(corte.dinero.entro_de_depositos) > 0"
                            class="flex justify-between border-b border-dotted border-slate-200 py-1.5"
                        >
                            <dt class="text-slate-600">Entró de depósitos de envase</dt>
                            <dd class="cifras font-semibold text-agua-950">
                                {{ quetzales(corte.dinero.entro_de_depositos) }}
                            </dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Salió en gastos</dt>
                            <dd class="cifras font-semibold text-red-700">−{{ quetzales(corte.dinero.salio_en_gastos) }}</dd>
                        </div>
                        <div
                            v-if="Number(corte.dinero.salio_en_depositos) > 0"
                            class="flex justify-between border-b border-dotted border-slate-200 py-1.5"
                        >
                            <dt class="text-slate-600">Salió en depósitos devueltos</dt>
                            <dd class="cifras font-semibold text-red-700">
                                −{{ quetzales(corte.dinero.salio_en_depositos) }}
                            </dd>
                        </div>
                        <div class="flex justify-between border-t-2 border-agua-950 py-2">
                            <dt class="font-bold text-agua-950">Quedó en caja</dt>
                            <dd class="cifras text-lg font-bold text-agua-950">{{ quetzales(corte.dinero.quedo_en_caja) }}</dd>
                        </div>
                    </dl>
                    <p v-if="Number(corte.depositos.en_garantia) > 0" class="mt-2 text-xs text-slate-500">
                        De lo que hay en caja, {{ quetzales(corte.depositos.en_garantia) }} son depósitos de
                        envase: dinero de los clientes que habría que devolverles si entregaran sus
                        garrafones. No es ganancia.
                    </p>
                    <p class="mt-2 text-xs text-slate-500">
                        No incluye lo que quedó al crédito ({{ quetzales(corte.ventas.totales.credito) }}):
                        eso se vendió pero todavía no se ha cobrado.
                    </p>
                    <p v-if="Number(corte.gastos.al_credito_pendiente) > 0" class="mt-2 text-xs text-slate-500">
                        Tampoco descuenta {{ quetzales(corte.gastos.al_credito_pendiente) }} que se compró
                        al crédito y todavía no se paga: ese dinero sigue en la caja, pero se debe.
                    </p>
                </section>

                <!-- Lo que se vendió -->
                <section class="no-cortar">
                    <h3 class="mb-3 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                        Lo que se vendió
                    </h3>
                    <dl class="mb-4 grid gap-x-8 gap-y-2 sm:grid-cols-2">
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Ventas del periodo</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ quetzales(corte.ventas.totales.ventas) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Número de ventas</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ numero(corte.ventas.totales.numero_de_ventas) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Al contado</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ quetzales(corte.ventas.totales.contado) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Quedó al crédito</dt>
                            <dd class="cifras font-semibold text-amber-700">{{ quetzales(corte.ventas.totales.credito) }}</dd>
                        </div>
                        <div v-if="Number(corte.ventas.totales.descuentos) > 0" class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Descuentos dados</dt>
                            <dd class="cifras font-semibold text-slate-600">{{ quetzales(corte.ventas.totales.descuentos) }}</dd>
                        </div>
                    </dl>

                    <div class="grid gap-6 sm:grid-cols-2">
                        <div v-if="corte.ventas.por_producto.length">
                            <h4 class="mb-2 text-sm font-semibold text-agua-950">Por producto</h4>
                            <div class="-mx-1 overflow-x-auto px-1 print:overflow-visible">
                            <table class="w-full min-w-[300px] text-sm print:min-w-0">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-xs text-slate-500 uppercase">
                                        <th class="pb-2 font-semibold">Producto</th>
                                        <th class="pb-2 text-right font-semibold">Cantidad</th>
                                        <th class="pb-2 text-right font-semibold">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="fila in corte.ventas.por_producto" :key="fila.etiqueta">
                                        <td class="py-1.5 text-agua-900">{{ fila.etiqueta }}</td>
                                        <td class="cifras py-1.5 text-right text-slate-600">{{ numero(fila.cantidad) }}</td>
                                        <td class="cifras py-1.5 text-right font-medium text-agua-950">{{ quetzales(fila.total) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            </div>
                        </div>

                        <div v-if="corte.ventas.por_ruta.length">
                            <h4 class="mb-2 text-sm font-semibold text-agua-950">Por ruta</h4>
                            <div class="-mx-1 overflow-x-auto px-1 print:overflow-visible">
                            <table class="w-full min-w-[300px] text-sm print:min-w-0">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-xs text-slate-500 uppercase">
                                        <th class="pb-2 font-semibold">Ruta</th>
                                        <th class="pb-2 text-right font-semibold">Ventas</th>
                                        <th class="pb-2 text-right font-semibold">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="fila in corte.ventas.por_ruta" :key="fila.etiqueta">
                                        <td class="py-1.5 text-agua-900">{{ fila.etiqueta }}</td>
                                        <td class="cifras py-1.5 text-right text-slate-600">{{ numero(fila.cantidad) }}</td>
                                        <td class="cifras py-1.5 text-right font-medium text-agua-950">{{ quetzales(fila.total) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Las paradas: por qué un día fue flojo -->
                <section v-if="corte.paradas && corte.paradas.total > 0" class="no-cortar">
                    <h3 class="mb-3 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                        Las casas por las que se pasó
                    </h3>

                    <dl class="mb-4 grid gap-x-8 gap-y-2 sm:grid-cols-2">
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Paradas registradas</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ numero(corte.paradas.total) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Se atendieron</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ numero(corte.paradas.atendidas) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">No estaba el cliente</dt>
                            <dd class="cifras font-semibold text-slate-600">{{ numero(corte.paradas.no_estaba) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">No quiso ese día</dt>
                            <dd class="cifras font-semibold text-slate-600">{{ numero(corte.paradas.no_quiso) }}</dd>
                        </div>
                        <div v-if="corte.paradas.otro > 0" class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Otro motivo</dt>
                            <dd class="cifras font-semibold text-slate-600">{{ numero(corte.paradas.otro) }}</dd>
                        </div>
                    </dl>

                    <div v-if="corte.paradas.por_ruta.length" class="-mx-1 overflow-x-auto px-1 print:overflow-visible">
                        <table class="w-full min-w-[300px] text-sm print:min-w-0">
                            <thead>
                                <tr class="border-b border-slate-200 text-left text-xs text-slate-500 uppercase">
                                    <th class="pb-2 font-semibold">Ruta</th>
                                    <th class="pb-2 text-right font-semibold">Paradas</th>
                                    <th class="pb-2 text-right font-semibold">Atendidas</th>
                                    <th class="pb-2 text-right font-semibold">Sin atender</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="fila in corte.paradas.por_ruta" :key="fila.ruta">
                                    <td class="py-1.5 text-agua-900">{{ fila.ruta }}</td>
                                    <td class="cifras py-1.5 text-right text-slate-600">{{ numero(fila.paradas) }}</td>
                                    <td class="cifras py-1.5 text-right font-medium text-agua-950">{{ numero(fila.atendidas) }}</td>
                                    <td class="cifras py-1.5 text-right text-slate-600">{{ numero(fila.sin_atender) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Los gastos, uno por uno -->
                <section>
                    <h3 class="mb-3 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                        En qué se gastó
                    </h3>

                    <div v-if="corte.gastos.por_categoria.length" class="no-cortar mb-5">
                        <table class="w-full text-sm sm:w-2/3">
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="fila in corte.gastos.por_categoria" :key="fila.categoria">
                                    <td class="py-1.5 text-agua-900">{{ fila.categoria }}</td>
                                    <td class="py-1.5 text-right text-xs text-slate-500">
                                        {{ fila.cuantos }} {{ fila.cuantos === 1 ? 'gasto' : 'gastos' }}
                                    </td>
                                    <td class="cifras py-1.5 text-right font-medium text-agua-950">{{ quetzales(fila.total) }}</td>
                                </tr>
                                <tr class="border-t-2 border-agua-950">
                                    <td class="py-2 font-bold text-agua-950" colspan="2">Total gastado</td>
                                    <td class="cifras py-2 text-right font-bold whitespace-nowrap text-agua-950">{{ quetzales(corte.gastos.total) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p v-if="!corte.gastos.detalle.length" class="py-6 text-center text-slate-500">
                        No se registró ningún gasto en este periodo.
                    </p>

                    <!--
                        En el celular cinco columnas no caben: sin esto la
                        tabla empujaba la hoja entera y cortaba los montos.
                        Al imprimir no hace falta, que ahí sobra el ancho.
                    -->
                    <div v-else class="-mx-1 overflow-x-auto px-1 print:overflow-visible">
                    <table class="w-full text-sm md:min-w-[620px] print:min-w-0">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-xs text-slate-500 uppercase">
                                <th class="hidden pb-2 pr-4 font-semibold md:table-cell print:table-cell">Fecha</th>
                                <th class="pb-2 pr-4 font-semibold">Descripción</th>
                                <th class="hidden pb-2 pr-4 font-semibold md:table-cell print:table-cell">Categoría</th>
                                <th class="hidden pb-2 pr-4 font-semibold md:table-cell print:table-cell">Comprobante</th>
                                <th class="pb-2 text-right font-semibold">Monto</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="gasto in corte.gastos.detalle" :key="gasto.id">
                                <td class="hidden py-1.5 pr-4 align-top whitespace-nowrap text-slate-600 md:table-cell print:table-cell">
                                    {{ new Date(`${gasto.fecha.slice(0, 10)}T12:00`).toLocaleDateString('es-GT') }}
                                </td>
                                <td class="py-1.5 pr-4 align-top text-agua-900">
                                    {{ gasto.descripcion }}
                                    <span v-if="gasto.proveedor" class="text-slate-500">· {{ gasto.proveedor.nombre }}</span>
                                    <span class="block text-xs text-slate-500 md:hidden print:hidden">
                                        {{ new Date(`${gasto.fecha.slice(0, 10)}T12:00`).toLocaleDateString('es-GT') }}
                                        · {{ gasto.categoria?.nombre ?? 'Sin categoría' }}
                                        <span v-if="!gasto.con_comprobante" class="text-amber-700">· sin comprobante</span>
                                    </span>
                                </td>
                                <td class="hidden py-1.5 pr-4 align-top text-slate-600 md:table-cell print:table-cell">{{ gasto.categoria?.nombre ?? 'Sin categoría' }}</td>
                                <td class="hidden py-1.5 pr-4 align-top text-slate-600 md:table-cell print:table-cell">
                                    <template v-if="gasto.con_comprobante">
                                        {{ gasto.numero_comprobante || 'Sí' }}
                                    </template>
                                    <span v-else class="text-amber-700">Sin comprobante</span>
                                </td>
                                <td class="cifras py-1.5 align-top text-right font-medium whitespace-nowrap text-agua-950">{{ quetzales(gasto.monto) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-agua-950">
                                <td class="py-2 pr-4 font-bold text-agua-950 md:hidden print:hidden">Total gastado</td>
                                <td class="hidden py-2 pr-4 font-bold text-agua-950 md:table-cell print:table-cell" colspan="4">Total gastado</td>
                                <td class="cifras py-2 text-right font-bold whitespace-nowrap text-agua-950">{{ quetzales(corte.gastos.total) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                    </div>
                </section>

                <!-- Cómo quedó el negocio -->
                <section class="no-cortar border-t border-slate-200 pt-5">
                    <h3 class="mb-3 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                        Cómo quedó el negocio
                    </h3>
                    <dl class="flex flex-col gap-2 sm:w-2/3">
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Vendido</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ quetzales(corte.resultado.ingresos) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Costo de lo vendido</dt>
                            <dd class="cifras font-semibold text-slate-600">−{{ quetzales(corte.resultado.costo_del_producto) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="font-medium text-agua-900">Deja el producto</dt>
                            <dd class="cifras font-semibold text-agua-950">{{ quetzales(corte.resultado.margen_bruto) }}</dd>
                        </div>
                        <div class="flex justify-between border-b border-dotted border-slate-200 py-1.5">
                            <dt class="text-slate-600">Gastos</dt>
                            <dd class="cifras font-semibold text-red-700">−{{ quetzales(corte.resultado.gastos) }}</dd>
                        </div>
                        <div class="flex justify-between border-t-2 border-agua-950 py-2">
                            <dt class="font-bold text-agua-950">
                                {{ quedoEnContra ? 'Pérdida del periodo' : 'Ganancia del periodo' }}
                            </dt>
                            <dd
                                class="cifras text-lg font-bold"
                                :class="quedoEnContra ? 'text-red-700' : 'text-emerald-700'"
                            >
                                <!-- Con la etiqueta «Pérdida», el signo menos estorba. -->
                                {{ quetzales(Math.abs(Number(corte.resultado.ganancia))) }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <!-- Las firmas: por eso se imprime -->
                <footer class="no-cortar mt-4 grid gap-10 border-t border-slate-200 pt-10 sm:grid-cols-2">
                    <div class="border-t border-slate-400 pt-2 text-center text-sm text-slate-600">
                        Quien hizo el corte
                    </div>
                    <div class="border-t border-slate-400 pt-2 text-center text-sm text-slate-600">
                        Quien lo revisó
                    </div>
                </footer>
            </article>
        </Estado>
    </div>
</template>
