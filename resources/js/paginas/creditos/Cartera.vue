<script setup>
import { onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'
import TarjetaIndicador from '../../componentes/TarjetaIndicador.vue'

const resumen = ref(null)
const morosos = ref([])
const cargando = ref(true)
const error = ref('')
const diasMinimos = ref('0')
const paginacion = ref({ pagina: 1, ultimaPagina: 1, total: 0 })

const PLAZOS = [
    { valor: '0', texto: 'Todos los vencidos' },
    { valor: '15', texto: 'Más de 15 días' },
    { valor: '30', texto: 'Más de 30 días' },
    { valor: '60', texto: 'Más de 60 días' },
]

async function cargar(pagina = 1) {
    cargando.value = true
    error.value = ''

    try {
        const [r, v] = await Promise.all([
            api.get('/creditos/resumen'),
            api.get('/creditos/vencidos', {
                params: { dias_minimos: diasMinimos.value, page: pagina },
            }),
        ])

        resumen.value = r.data.data
        morosos.value = v.data.data

        /*
         * El servidor manda los morosos de a páginas. Sin esto la oficina
         * veía los primeros y no había ninguna señal de que faltaban los
         * demás: con 300 clientes al crédito nunca se llegaba al 51.
         */
        paginacion.value = {
            pagina: v.data.meta.current_page,
            ultimaPagina: v.data.meta.last_page,
            total: v.data.meta.total,
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la cartera.')
    } finally {
        cargando.value = false
    }
}

/*
 * La lista de quién debe, en hoja de cálculo.
 *
 * Es la que se imprime para salir a cobrar: en la calle no se anda
 * abriendo el sistema casa por casa. Va con api y no con un enlace
 * normal porque el archivo necesita la cabecera de la sesión.
 */
const bajando = ref(false)

async function bajarLaCartera() {
    bajando.value = true
    error.value = ''

    try {
        // Todos los que deben, no solo los vencidos: la hoja lleva
        // columna de vencido y en la calle conviene pasar también por
        // el que está por vencer.
        const respuesta = await api.get('/exportar/cartera', { responseType: 'blob' })

        const url = URL.createObjectURL(respuesta.data)
        const enlace = document.createElement('a')

        enlace.href = url
        enlace.download = `cartera-al-${new Date().toISOString().slice(0, 10)}.csv`
        enlace.click()

        URL.revokeObjectURL(url)
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo bajar la cartera.')
    } finally {
        bajando.value = false
    }
}

// Al cambiar el filtro se vuelve a la primera página: la cuarta página de
// «más de 60 días» puede no existir.
watch(diasMinimos, () => cargar(1))

onMounted(() => cargar())
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Créditos y cobros" descripcion="Quién debe, desde cuándo y cuánto está vencido.">
            <template #acciones>
                <button
                    type="button"
                    :disabled="bajando"
                    class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300 hover:text-marca-700 disabled:opacity-60"
                    @click="bajarLaCartera"
                >
                    {{ bajando ? 'Bajando…' : 'Bajar la cartera' }}
                </button>
                <RouterLink
                    to="/creditos/cobros"
                    class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300 hover:text-marca-700"
                >
                    Cobros registrados
                </RouterLink>
                <RouterLink
                    to="/creditos/cobrar"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                >
                    + Registrar cobro
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <Estado :cargando="cargando" :error="error" texto-cargando="Cargando la cartera…" @reintentar="cargar">
            <template v-if="resumen">
                <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <TarjetaIndicador
                        titulo="Por cobrar"
                        :valor="quetzales(resumen.por_cobrar)"
                        :nota="`${plural(resumen.clientes_con_saldo, 'cliente')} con saldo`"
                    />
                    <TarjetaIndicador
                        titulo="Vencido"
                        :valor="quetzales(resumen.vencido)"
                        :nota="resumen.clientes_vencidos
                            ? `${plural(resumen.clientes_vencidos, 'cliente')} con pago atrasado`
                            : 'Nadie atrasado'"
                        :tono="resumen.vencido > 0 ? 'atencion' : 'bien'"
                    />
                    <TarjetaIndicador
                        titulo="Todavía en plazo"
                        :valor="quetzales(resumen.por_vencer)"
                        nota="Aún no se les puede reclamar"
                    />
                    <TarjetaIndicador
                        titulo="Garrafones prestados"
                        :valor="numero(resumen.garrafones_prestados)"
                        nota="En poder de los clientes"
                    />
                </section>

                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <header class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-lg font-semibold text-agua-950">Quién debe y está atrasado</h2>
                        <select
                            v-model="diasMinimos"
                            aria-label="Filtrar por días de atraso"
                            class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                            <option v-for="plazo in PLAZOS" :key="plazo.valor" :value="plazo.valor">
                                {{ plazo.texto }}
                            </option>
                        </select>
                    </header>

                    <p v-if="!morosos.length" class="py-10 text-center text-slate-500">
                        Nadie con pagos atrasados. Buena señal.
                    </p>

                    <div v-else class="relative -mx-5 overflow-x-auto px-5">
                        <table class="w-full text-sm md:min-w-[680px]">
                            <thead>
                                <tr class="border-b border-slate-200 text-left text-slate-500">
                                    <th class="pb-3 pr-3 font-medium">Cliente</th>
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Teléfono</th>
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Ruta</th>
                                    <th class="hidden pb-3 pr-3 text-right font-medium md:table-cell">Debe</th>
                                    <th class="pb-3 pr-3 text-right font-medium">Vencido</th>
                                    <th class="pb-3 font-medium"><span class="sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="cliente in morosos" :key="cliente.id">
                                    <td class="py-3 pr-3">
                                        <RouterLink
                                            :to="`/clientes/${cliente.id}`"
                                            class="font-semibold text-agua-950 hover:text-marca-700"
                                        >
                                            {{ cliente.nombre }}
                                        </RouterLink>
                                        <span class="block text-xs text-slate-500 md:hidden">
                                            Debe {{ quetzales(cliente.credito.saldo) }}
                                            <template v-if="cliente.telefono">
                                                ·
                                                <a :href="`tel:${cliente.telefono}`" class="text-marca-600">
                                                    {{ cliente.telefono }}
                                                </a>
                                            </template>
                                        </span>
                                    </td>
                                    <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">
                                        <a v-if="cliente.telefono" :href="`tel:${cliente.telefono}`" class="hover:text-marca-700">
                                            {{ cliente.telefono }}
                                        </a>
                                        <span v-else>—</span>
                                    </td>
                                    <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">{{ cliente.ruta?.nombre ?? '—' }}</td>
                                    <td class="cifras hidden py-3 pr-3 text-right font-semibold text-agua-950 md:table-cell">
                                        {{ quetzales(cliente.credito.saldo) }}
                                    </td>
                                    <td class="cifras py-3 pr-3 text-right font-semibold whitespace-nowrap text-amber-700">
                                        {{ quetzales(cliente.credito.vencido ?? 0) }}
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap">
                                        <RouterLink
                                            :to="`/creditos/cobrar?cliente=${cliente.id}`"
                                            class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                        >
                                            Cobrar
                                        </RouterLink>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="morosos.length" class="mt-4">
                        <Paginacion
                            :pagina="paginacion.pagina"
                            :ultima-pagina="paginacion.ultimaPagina"
                            :total="paginacion.total"
                            nombre="clientes atrasados"
                            @ir="cargar"
                        />
                    </div>
                </section>
            </template>
        </Estado>
    </div>
</template>
