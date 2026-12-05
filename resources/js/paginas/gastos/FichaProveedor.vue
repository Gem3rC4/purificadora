<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api, mensajeDeError } from '../../lib/api'
import { hoy, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import TarjetaIndicador from '../../componentes/TarjetaIndicador.vue'

/**
 * Todo lo que se le ha comprado a un proveedor.
 *
 * Saber cuánto se le debe no alcanza. Antes de pedirle rebaja o de
 * cambiarse a otro conviene ver cuánto se le compra al año y en qué,
 * que es lo que da con qué negociar.
 */
const ruta = useRoute()

const proveedor = ref(null)
const resumen = ref(null)
const porCategoria = ref([])
const compras = ref([])
const cargando = ref(true)
const error = ref('')

const unAnoAtras = () => {
    const fecha = new Date()

    fecha.setFullYear(fecha.getFullYear() - 1)

    return fecha.toISOString().slice(0, 10)
}

const desde = ref(unAnoAtras())
const hasta = ref(hoy())

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get(`/proveedores/${ruta.params.id}`, {
            params: { desde: desde.value, hasta: hasta.value },
        })

        proveedor.value = data.data
        resumen.value = data.resumen
        porCategoria.value = data.por_categoria
        compras.value = data.compras
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar el proveedor.')
    } finally {
        cargando.value = false
    }
}

/** Lo que se le compra al mes, para comparar con otro proveedor. */
const porMes = computed(() => {
    if (! resumen.value?.compras) {
        return 0
    }

    const dias = Math.max(
        (new Date(hasta.value) - new Date(desde.value)) / 86400000,
        1,
    )

    return (resumen.value.total / dias) * 30
})

function fecha(valor) {
    return new Date(`${valor.slice(0, 10)}T12:00`).toLocaleDateString('es-GT')
}

watch([desde, hasta], cargar)

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            :titulo="proveedor?.nombre ?? 'Proveedor'"
            descripcion="Lo que se le compra y lo que se le debe."
            volver-a="/gastos/cuentas-por-pagar"
        />

        <Estado :cargando="cargando" :error="error" texto-cargando="Cargando el proveedor…" @reintentar="cargar">
            <div v-if="proveedor" class="flex flex-col gap-6">
                <section class="grid gap-4 sm:grid-cols-4">
                    <TarjetaIndicador
                        titulo="Se le debe"
                        :valor="quetzales(resumen.por_pagar)"
                        :nota="resumen.por_pagar > 0 ? 'Sin pagar' : 'Al día'"
                        :tono="resumen.por_pagar > 0 ? 'atencion' : 'bien'"
                    />
                    <TarjetaIndicador
                        titulo="Se le compró"
                        :valor="quetzales(resumen.total)"
                        :nota="plural(resumen.compras, 'compra')"
                    />
                    <TarjetaIndicador
                        titulo="Al mes"
                        :valor="quetzales(porMes)"
                        nota="promedio del periodo"
                    />
                    <TarjetaIndicador
                        titulo="Última compra"
                        :valor="resumen.ultima_compra ? fecha(resumen.ultima_compra) : '—'"
                        :nota="proveedor.dias_credito > 0
                            ? `${plural(proveedor.dias_credito, 'día')} de plazo`
                            : 'Al contado'"
                    />
                </section>

                <!-- Los datos de contacto, que es a lo que se entra cuando urge -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <dl class="grid gap-4 sm:grid-cols-4">
                        <div>
                            <dt class="text-sm text-slate-500">Teléfono</dt>
                            <dd class="font-medium text-agua-950">
                                <a v-if="proveedor.telefono" :href="`tel:${proveedor.telefono}`" class="text-marca-700">
                                    {{ proveedor.telefono }}
                                </a>
                                <span v-else>—</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-slate-500">Con quién se habla</dt>
                            <dd class="font-medium text-agua-950">{{ proveedor.contacto ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-slate-500">NIT</dt>
                            <dd class="font-medium text-agua-950">{{ proveedor.nit ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-slate-500">Dirección</dt>
                            <dd class="font-medium text-agua-950">{{ proveedor.direccion ?? '—' }}</dd>
                        </div>
                    </dl>
                    <p v-if="proveedor.notas" class="mt-4 border-t border-slate-100 pt-4 text-sm text-slate-600">
                        {{ proveedor.notas }}
                    </p>
                </section>

                <!-- En qué se le compra -->
                <section
                    v-if="porCategoria.length"
                    class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70"
                >
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">En qué se le compra</h2>

                    <ul class="divide-y divide-slate-100">
                        <li
                            v-for="fila in porCategoria"
                            :key="fila.categoria"
                            class="flex items-baseline justify-between gap-3 py-2.5"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium text-agua-950">{{ fila.categoria }}</p>
                                <p class="text-sm text-slate-500">{{ plural(fila.compras, 'compra') }}</p>
                            </div>
                            <p class="cifras shrink-0 font-bold text-agua-950">{{ quetzales(fila.total) }}</p>
                        </li>
                    </ul>
                </section>

                <!-- Cada compra -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <header class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <h2 class="text-lg font-semibold text-agua-950">Lo que se le ha comprado</h2>
                        <div class="flex flex-wrap items-end gap-3">
                            <label class="flex flex-col gap-1">
                                <span class="text-xs font-medium text-slate-500">Desde</span>
                                <input
                                    v-model="desde"
                                    type="date"
                                    class="rounded-xl border border-slate-200 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                >
                            </label>
                            <label class="flex flex-col gap-1">
                                <span class="text-xs font-medium text-slate-500">Hasta</span>
                                <input
                                    v-model="hasta"
                                    type="date"
                                    class="rounded-xl border border-slate-200 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                >
                            </label>
                        </div>
                    </header>

                    <p v-if="!compras.length" class="py-10 text-center text-slate-500">
                        No se le compró nada en esas fechas.
                    </p>

                    <div v-else class="relative -mx-5 overflow-x-auto px-5">
                        <table class="w-full text-sm md:min-w-[720px]">
                            <thead>
                                <tr class="border-b border-slate-200 text-left text-slate-500">
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Fecha</th>
                                    <th class="pb-3 pr-3 font-medium">Qué se compró</th>
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Comprobante</th>
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Cómo quedó</th>
                                    <th class="pb-3 text-right font-medium">Monto</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="compra in compras" :key="compra.id">
                                    <td class="hidden py-3 pr-3 whitespace-nowrap text-slate-600 md:table-cell">
                                        {{ fecha(compra.fecha) }}
                                    </td>
                                    <td class="py-3 pr-3">
                                        <p class="font-medium text-agua-950">{{ compra.descripcion }}</p>
                                        <p v-if="compra.categoria" class="text-xs text-slate-500">
                                            {{ compra.categoria.nombre }}
                                        </p>
                                        <p class="text-xs md:hidden">
                                            <span class="text-slate-500">{{ fecha(compra.fecha) }} · </span>
                                            <span v-if="!compra.al_credito" class="text-slate-500">pagada</span>
                                            <span v-else-if="compra.fecha_pago" class="text-slate-500">
                                                saldada el {{ fecha(compra.fecha_pago) }}
                                            </span>
                                            <span v-else-if="compra.vencido" class="font-semibold text-red-700">
                                                debe {{ quetzales(compra.saldo) }} · vencida
                                            </span>
                                            <span v-else class="font-medium text-amber-700">
                                                debe {{ quetzales(compra.saldo) }}
                                            </span>
                                        </p>
                                    </td>
                                    <td class="hidden py-3 pr-3 text-slate-600 md:table-cell">
                                        {{ compra.numero_comprobante ?? '—' }}
                                    </td>
                                    <td class="hidden py-3 pr-3 md:table-cell">
                                        <span v-if="!compra.al_credito" class="text-slate-500">Pagada</span>
                                        <span v-else-if="compra.fecha_pago" class="text-slate-500">
                                            Saldada el {{ fecha(compra.fecha_pago) }}
                                        </span>
                                        <span v-else-if="compra.vencido" class="font-semibold text-red-700">
                                            Debe {{ quetzales(compra.saldo) }} · vencida
                                        </span>
                                        <span v-else class="font-medium text-amber-700">
                                            Debe {{ quetzales(compra.saldo) }}
                                        </span>
                                    </td>
                                    <td class="cifras py-3 text-right font-semibold whitespace-nowrap text-agua-950">
                                        {{ quetzales(compra.monto) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="mt-4 border-t border-slate-100 pt-4 text-right text-sm text-slate-600">
                        {{ plural(resumen.compras, 'compra') }} ·
                        <span class="cifras font-bold text-agua-950">{{ quetzales(resumen.total) }}</span>
                    </p>
                </section>
            </div>
        </Estado>
    </div>
</template>
