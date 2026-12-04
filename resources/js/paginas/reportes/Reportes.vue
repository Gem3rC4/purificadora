<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { comoFecha, numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import GraficaBarras from '../../componentes/GraficaBarras.vue'

const hoy = new Date()
const primeroDelMes = new Date(hoy.getFullYear(), hoy.getMonth(), 1)

const desde = ref(comoFecha(primeroDelMes))
const hasta = ref(comoFecha(hoy))
const agrupar = ref('dia')

const ventas = ref(null)
const resultado = ref(null)
const cargando = ref(true)
const error = ref('')

const AGRUPACIONES = {
    dia: 'Por día',
    producto: 'Por producto',
    cliente: 'Por cliente',
    ruta: 'Por ruta',
    forma_pago: 'Por forma de pago',
}

const ATAJOS = [
    { texto: 'Este mes', desde: () => new Date(hoy.getFullYear(), hoy.getMonth(), 1), hasta: () => hoy },
    {
        texto: 'Mes pasado',
        desde: () => new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1),
        hasta: () => new Date(hoy.getFullYear(), hoy.getMonth(), 0),
    },
    { texto: 'Últimos 30 días', desde: () => new Date(Date.now() - 29 * 86400000), hasta: () => hoy },
    { texto: 'Este año', desde: () => new Date(hoy.getFullYear(), 0, 1), hasta: () => hoy },
]

function aplicarAtajo(atajo) {
    desde.value = comoFecha(atajo.desde())
    hasta.value = comoFecha(atajo.hasta())
}

/**
 * Bajar una hoja de cálculo.
 *
 * Se pide con el token de la sesión y se guarda desde el navegador: una
 * descarga normal con un enlace no llevaría la cabecera y el servidor
 * devolvería la pantalla de entrada en vez del archivo.
 */
const bajando = ref('')

async function exportar(que) {
    bajando.value = que
    error.value = ''

    try {
        const respuesta = await api.get(`/exportar/${que}`, {
            params: { desde: desde.value, hasta: hasta.value },
            responseType: 'blob',
        })

        const url = URL.createObjectURL(respuesta.data)
        const enlace = document.createElement('a')

        enlace.href = url
        enlace.download = `${que}-${desde.value}-a-${hasta.value}.csv`
        enlace.click()

        URL.revokeObjectURL(url)
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo bajar el archivo.')
    } finally {
        bajando.value = ''
    }
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const params = { desde: desde.value, hasta: hasta.value }

        const [v, r] = await Promise.all([
            api.get('/reportes/ventas', { params: { ...params, agrupar: agrupar.value } }),
            api.get('/reportes/resultado', { params }),
        ])

        ventas.value = v.data
        resultado.value = r.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los reportes.')
    } finally {
        cargando.value = false
    }
}

watch([desde, hasta, agrupar], cargar)

/** Las filas del reporte, ordenadas como corresponde a lo que miden. */
const filas = computed(() => {
    if (!ventas.value) {
        return []
    }

    const detalle = [...ventas.value.detalle]

    // El tiempo va en orden; lo demás, de lo que más deja a lo que menos.
    if (agrupar.value !== 'dia') {
        detalle.sort((a, b) => b.total - a.total)
    }

    return detalle.map((fila) => ({
        etiqueta: etiquetaDe(fila.etiqueta),
        valor: fila.total,
        nota: agrupar.value === 'producto'
            ? `${plural(fila.cantidad, 'unidad', 'unidades')}`
            : `${plural(fila.cantidad, 'venta')}`,
    }))
})

function etiquetaDe(etiqueta) {
    if (agrupar.value === 'dia') {
        return new Date(`${etiqueta}T12:00`).toLocaleDateString('es-GT', {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
        })
    }

    if (agrupar.value === 'forma_pago') {
        return { contado: 'Contado', credito: 'Crédito', mixto: 'Mixto' }[etiqueta] ?? etiqueta
    }

    return etiqueta
}

const ganancia = computed(() => Number(resultado.value?.resultado.ganancia ?? 0))

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Reportes" descripcion="Cuánto se vendió y cuánto quedó.">
            <template #acciones>
                <RouterLink
                    to="/reportes/corte"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700"
                >
                    Corte para imprimir
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <section class="flex flex-wrap items-center gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
            <p class="text-sm text-slate-600">
                Para el contador, del {{ desde }} al {{ hasta }}:
            </p>
            <button
                v-for="que in ['ventas', 'gastos', 'cobros']"
                :key="que"
                type="button"
                :disabled="bajando === que"
                class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900 transition hover:border-marca-300 disabled:opacity-60"
                @click="exportar(que)"
            >
                {{ bajando === que ? 'Bajando…' : `Bajar ${que}` }}
            </button>
            <span class="text-xs text-slate-500">Se abre con Excel.</span>
        </section>

        <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-end gap-3">
                <div class="flex flex-col gap-1">
                    <label for="desde" class="text-xs font-medium text-slate-500">Desde</label>
                    <input id="desde" v-model="desde" type="date" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                </div>
                <div class="flex flex-col gap-1">
                    <label for="hasta" class="text-xs font-medium text-slate-500">Hasta</label>
                    <input id="hasta" v-model="hasta" type="date" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none">
                </div>

                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="atajo in ATAJOS"
                        :key="atajo.texto"
                        type="button"
                        class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-agua-900 transition hover:border-marca-300 hover:text-marca-700"
                        @click="aplicarAtajo(atajo)"
                    >
                        {{ atajo.texto }}
                    </button>
                </div>
            </div>
        </section>

        <Estado :cargando="cargando" :error="error" texto-cargando="Calculando…" @reintentar="cargar">
            <template v-if="resultado && ventas">
                <!-- Estado de resultados -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-1 text-lg font-semibold text-agua-950">Cuánto quedó</h2>
                    <p class="mb-5 text-sm text-slate-500">
                        Del {{ new Date(`${resultado.periodo.desde}T12:00`).toLocaleDateString('es-GT') }}
                        al {{ new Date(`${resultado.periodo.hasta}T12:00`).toLocaleDateString('es-GT') }}.
                    </p>

                    <div class="grid gap-6 lg:grid-cols-2">
                        <dl class="flex flex-col gap-3 text-sm">
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Vendido</dt>
                                <dd class="cifras font-bold text-agua-950">{{ quetzales(resultado.resultado.ingresos) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Costo del producto</dt>
                                <dd class="cifras font-bold text-agua-950">−{{ quetzales(resultado.resultado.costo_del_producto) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Margen bruto</dt>
                                <dd class="cifras font-bold text-agua-950">{{ quetzales(resultado.resultado.margen_bruto) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-b border-slate-100 pb-3">
                                <dt class="text-slate-600">Gastos</dt>
                                <dd class="cifras font-bold text-agua-950">−{{ quetzales(resultado.resultado.gastos) }}</dd>
                            </div>
                            <div
                                class="flex items-baseline justify-between gap-3 rounded-lg px-3 py-3"
                                :class="ganancia >= 0 ? 'bg-emerald-50' : 'bg-red-50'"
                            >
                                <dt class="font-semibold" :class="ganancia >= 0 ? 'text-emerald-900' : 'text-red-900'">
                                    Ganancia
                                </dt>
                                <dd class="cifras text-2xl font-bold" :class="ganancia >= 0 ? 'text-emerald-900' : 'text-red-900'">
                                    {{ quetzales(ganancia) }}
                                </dd>
                            </div>

                            <!-- La ganancia en papel no es el dinero en la caja. -->
                            <p
                                v-if="Number(resultado.resultado.quedo_al_credito) > 0"
                                class="mt-1 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-900"
                            >
                                De lo vendido, {{ quetzales(resultado.resultado.quedo_al_credito) }} quedaron
                                fiados y todavía no entran a la caja.
                            </p>
                        </dl>

                        <div>
                            <h3 class="mb-3 text-sm font-semibold text-agua-950">En qué se fue el gasto</h3>
                            <p v-if="!resultado.gastos_por_categoria.length" class="text-sm text-slate-500">
                                No se registraron gastos en este periodo.
                            </p>
                            <GraficaBarras
                                v-else
                                :filas="resultado.gastos_por_categoria.map((g) => ({ etiqueta: g.categoria, valor: g.total }))"
                            />
                        </div>
                    </div>
                </section>

                <!-- Ventas -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <header class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-semibold text-agua-950">Cuánto se vendió</h2>
                            <p class="text-sm text-slate-500">
                                {{ quetzales(ventas.totales.ventas) }} en
                                {{ plural(ventas.totales.numero_de_ventas, 'venta') }} ·
                                {{ quetzales(ventas.totales.contado) }} de contado y
                                {{ quetzales(ventas.totales.credito) }} al crédito
                            </p>
                        </div>

                        <select
                            v-model="agrupar"
                            aria-label="Cómo agrupar las ventas"
                            class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                            <option v-for="(texto, clave) in AGRUPACIONES" :key="clave" :value="clave">
                                {{ texto }}
                            </option>
                        </select>
                    </header>

                    <p v-if="!filas.length" class="py-10 text-center text-slate-500">
                        No hubo ventas en este periodo.
                    </p>

                    <GraficaBarras v-else :filas="filas" />

                    <p v-if="Number(ventas.totales.descuentos) > 0" class="mt-5 text-sm text-slate-500">
                        Se dieron {{ quetzales(ventas.totales.descuentos) }} en rebajas sobre el precio de lista.
                    </p>
                </section>
            </template>
        </Estado>
    </div>
</template>
