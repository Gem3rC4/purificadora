<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const router = useRouter()
const sesion = usarSesion()

const venta = ref(null)
const cargando = ref(true)
const error = ref('')

const anulando = ref(false)
const motivo = ref('')
const errorAlAnular = ref('')
const pidiendoMotivo = ref(false)

const reciénRegistrada = computed(() => route.query.nueva === '1')

const FORMAS = { contado: 'Contado', credito: 'Al crédito', mixto: 'Mixto' }

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get(`/ventas/${route.params.id}`)
        venta.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la venta.')
    } finally {
        cargando.value = false
    }
}

async function anular(volverACapturar = false) {
    anulando.value = true
    errorAlAnular.value = ''

    try {
        const id = venta.value.id
        const { data } = await api.put(`/ventas/${id}/anular`, { motivo: motivo.value })
        venta.value = data.data
        pidiendoMotivo.value = false
        motivo.value = ''

        /*
         * Una venta no se corrige: se anula y se vuelve a hacer, para que
         * el historial diga lo que de verdad pasó. Lo que sí se puede es
         * no obligar a capturarla otra vez a mano.
         */
        if (volverACapturar) {
            router.push({ path: '/ventas/nueva', query: { copiar: id } })
        }
    } catch (e) {
        errorAlAnular.value = mensajeDeError(e, 'No se pudo anular la venta.')
    } finally {
        anulando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <Estado :cargando="cargando" :error="error" texto-cargando="Cargando la venta…" @reintentar="cargar">
            <template v-if="venta">
                <EncabezadoPagina :titulo="`Venta ${venta.numero}`" volver-a="/ventas">
                    <template #acciones>
                        <RouterLink
                            to="/ventas/nueva"
                            class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                        >
                            + Otra venta
                        </RouterLink>
                    </template>
                </EncabezadoPagina>

                <p
                    v-if="reciénRegistrada && venta.estado === 'activa'"
                    class="rounded-xl bg-emerald-50 px-4 py-3 font-medium text-emerald-800"
                >
                    Venta registrada.
                </p>

                <p v-if="venta.estado === 'anulada'" class="rounded-xl bg-red-50 px-4 py-3 text-red-800">
                    <span class="font-semibold">Venta anulada.</span> {{ venta.motivo_anulacion }}
                </p>

                <div class="grid gap-6 lg:grid-cols-3">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 lg:col-span-2">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Lo que se vendió</h2>

                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 text-left text-slate-500">
                                    <th class="pb-2 pr-3 font-medium">Producto</th>
                                    <th class="pb-2 pr-3 text-right font-medium">Cantidad</th>
                                    <th class="pb-2 pr-3 text-right font-medium">Precio</th>
                                    <th class="pb-2 text-right font-medium">Importe</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="(item, indice) in venta.items" :key="indice">
                                    <td class="py-2.5 pr-3 font-medium text-agua-950">{{ item.producto }}</td>
                                    <td class="cifras py-2.5 pr-3 text-right">{{ numero(item.cantidad) }}</td>
                                    <td class="cifras py-2.5 pr-3 text-right">
                                        {{ quetzales(item.precio_unitario) }}
                                        <span v-if="Number(item.descuento) !== 0" class="block text-xs text-amber-700">
                                            −{{ quetzales(item.descuento) }}
                                        </span>
                                    </td>
                                    <td class="cifras py-2.5 text-right font-semibold text-agua-950">
                                        {{ quetzales(item.importe) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div
                            v-if="venta.envases_entregados || venta.envases_recibidos"
                            class="mt-5 border-t border-slate-100 pt-4 text-sm"
                        >
                            <p class="text-slate-600">
                                Se llevó {{ plural(venta.envases_entregados, 'garrafón', 'garrafones') }} y devolvió
                                {{ venta.envases_recibidos }}.
                                <span v-if="venta.envases_prestados > 0" class="font-medium text-amber-700">
                                    {{ venta.envases_prestados === 1 ? 'Quedó 1 prestado' : `Quedaron ${venta.envases_prestados} prestados` }}.
                                </span>
                            </p>
                        </div>

                        <p v-if="venta.notas" class="mt-4 text-sm text-slate-600">{{ venta.notas }}</p>
                    </section>

                    <aside class="flex flex-col gap-4">
                        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                            <dl class="flex flex-col gap-3 text-sm">
                                <div class="flex justify-between gap-3">
                                    <dt class="text-slate-500">Cliente</dt>
                                    <dd class="text-right font-medium text-agua-950">
                                        <RouterLink
                                            v-if="venta.cliente"
                                            :to="`/clientes/${venta.cliente.id}`"
                                            class="hover:text-marca-700"
                                        >
                                            {{ venta.cliente.nombre }}
                                        </RouterLink>
                                        <span v-else>Mostrador</span>
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-slate-500">Dónde</dt>
                                    <dd class="font-medium text-agua-950">
                                        {{ venta.canal === 'ruta' ? 'En ruta' : 'En planta' }}
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-slate-500">Pago</dt>
                                    <dd class="font-medium text-agua-950">{{ FORMAS[venta.forma_pago] }}</dd>
                                </div>
                                <div v-if="Number(venta.monto_credito) > 0" class="flex justify-between gap-3">
                                    <dt class="text-slate-500">Quedó debiendo</dt>
                                    <dd class="cifras font-medium text-amber-700">{{ quetzales(venta.monto_credito) }}</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-3 border-t border-slate-100 pt-3">
                                    <dt class="font-semibold text-agua-950">Total</dt>
                                    <dd class="cifras text-2xl font-bold text-agua-950">{{ quetzales(venta.total) }}</dd>
                                </div>
                            </dl>
                        </section>

                        <!-- Anular: solo oficina, y siempre con motivo. -->
                        <section
                            v-if="venta.estado === 'activa' && !sesion.esRepartidor"
                            class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70"
                        >
                            <button
                                v-if="!pidiendoMotivo"
                                type="button"
                                class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:border-red-300 hover:text-red-700"
                                @click="pidiendoMotivo = true"
                            >
                                Anular esta venta
                            </button>

                            <form v-else class="flex flex-col gap-3" @submit.prevent="anular">
                                <label for="motivo" class="text-sm font-medium text-agua-900">
                                    ¿Por qué se anula?
                                </label>
                                <textarea
                                    id="motivo"
                                    v-model="motivo"
                                    rows="2"
                                    required
                                    minlength="4"
                                    placeholder="Se equivocó de cliente"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                />
                                <p class="text-xs text-slate-500">
                                    Se devuelve el producto a la bodega, se baja el saldo del cliente y se
                                    recuperan los garrafones prestados. Si se equivocó al capturarla,
                                    anúlela y vuelva a hacerla: así queda constancia de las dos.
                                </p>
                                <p v-if="errorAlAnular" role="alert" class="text-sm text-red-600">{{ errorAlAnular }}</p>
                                <div class="flex gap-2">
                                    <button
                                        type="submit"
                                        :disabled="anulando"
                                        class="flex-1 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-700 disabled:opacity-60"
                                    >
                                        {{ anulando ? 'Anulando…' : 'Sí, anular' }}
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="anulando || motivo.length < 4"
                                        class="flex-1 rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-agua-900 transition hover:border-marca-300 disabled:opacity-60"
                                        @click="anular(true)"
                                    >
                                        Anular y rehacer
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-agua-900"
                                        @click="pidiendoMotivo = false"
                                    >
                                        No
                                    </button>
                                </div>
                            </form>
                        </section>
                    </aside>
                </div>
            </template>
        </Estado>
    </div>
</template>
