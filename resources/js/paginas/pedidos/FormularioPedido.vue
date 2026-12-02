<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import BuscadorCliente from '../../componentes/BuscadorCliente.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const router = useRouter()

const productos = ref([])
const rutas = ref([])
const cliente = ref(null)
const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})

const cantidades = reactive({})
const fechaEntrega = ref(new Date().toISOString().slice(0, 10))
const origen = ref('whatsapp')
const formaPago = ref('contado')
const rutaId = ref('')
const direccion = ref('')
const notas = ref('')

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [p, r] = await Promise.all([
            api.get('/productos', { params: { solo_vendibles: 1, cliente_id: cliente.value?.id } }),
            api.get('/rutas'),
        ])

        productos.value = p.data.data
        rutas.value = r.data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo preparar el pedido.')
    } finally {
        cargando.value = false
    }
}

// Al elegir cliente se recargan los precios y se propone su ruta habitual.
watch(cliente, async (nuevo) => {
    await cargar()

    if (nuevo?.ruta_id && !rutaId.value) {
        rutaId.value = nuevo.ruta_id
    }

    if (nuevo && !direccion.value) {
        direccion.value = ''
    }
})

const lineas = computed(() =>
    productos.value
        .filter((producto) => Number(cantidades[producto.id]) > 0)
        .map((producto) => ({
            producto,
            cantidad: Number(cantidades[producto.id]),
            importe: Number(producto.precio_para_cliente ?? producto.precio_base) * Number(cantidades[producto.id]),
        })),
)

const totalEstimado = computed(() => lineas.value.reduce((suma, linea) => suma + linea.importe, 0))

const puedeFiar = computed(() => Boolean(cliente.value?.credito.permite))

watch(puedeFiar, (puede) => {
    if (!puede) {
        formaPago.value = 'contado'
    }
})

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        await api.post('/pedidos', {
            cliente_id: cliente.value?.id,
            fecha_entrega: fechaEntrega.value || null,
            origen: origen.value,
            forma_pago_prevista: formaPago.value,
            ruta_id: rutaId.value || null,
            direccion_entrega: direccion.value || null,
            notas: notas.value || null,
            items: lineas.value.map((linea) => ({
                producto_id: linea.producto.id,
                cantidad: linea.cantidad,
            })),
        })

        await router.push('/pedidos')
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo anotar el pedido.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Anotar pedido"
            descripcion="Lo que el cliente pidió por WhatsApp, por teléfono o en el mostrador."
            volver-a="/pedidos"
        />

        <Estado :cargando="cargando && !productos.length" :error="cargando ? error : ''" @reintentar="cargar">
            <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="guardar">
                <div class="flex flex-col gap-6 lg:col-span-2">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-3 text-lg font-semibold text-agua-950">¿Quién pidió?</h2>
                        <BuscadorCliente :seleccionado="cliente" etiqueta-vacia="elegir un cliente" @elegir="cliente = $event" />
                        <p v-if="errores.cliente_id" class="mt-2 text-sm text-red-600">{{ errores.cliente_id }}</p>
                        <p v-else-if="!cliente" class="mt-2 text-sm text-slate-500">
                            Un pedido siempre es de alguien: hay que elegir el cliente.
                        </p>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">¿Qué pidió?</h2>

                        <ul class="divide-y divide-slate-100">
                            <li
                                v-for="producto in productos"
                                :key="producto.id"
                                class="flex items-center justify-between gap-4 py-3"
                            >
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-agua-950">{{ producto.nombre }}</p>
                                    <p class="cifras text-sm text-slate-500">
                                        {{ quetzales(producto.precio_para_cliente ?? producto.precio_base) }} c/u
                                    </p>
                                </div>
                                <input
                                    v-model="cantidades[producto.id]"
                                    type="number"
                                    min="0"
                                    placeholder="0"
                                    :aria-label="`Cantidad de ${producto.nombre}`"
                                    class="w-24 shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-right focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                >
                            </li>
                        </ul>

                        <p v-if="errores.items" class="mt-3 text-sm text-red-600">{{ errores.items }}</p>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Entrega</h2>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <Campo etiqueta="¿Para cuándo?" :error="errores.fecha_entrega">
                                <template #default="{ id }">
                                    <input :id="id" v-model="fechaEntrega" type="date" :class="CLASE_CONTROL">
                                </template>
                            </Campo>

                            <Campo etiqueta="Ruta" :error="errores.ruta_id" ayuda="Si se deja en blanco, queda pendiente de asignar.">
                                <template #default="{ id }">
                                    <select :id="id" v-model="rutaId" :class="CLASE_CONTROL">
                                        <option value="">Asignar después</option>
                                        <option v-for="ruta in rutas" :key="ruta.id" :value="ruta.id">{{ ruta.nombre }}</option>
                                    </select>
                                </template>
                            </Campo>

                            <Campo
                                etiqueta="Dirección de entrega"
                                :error="errores.direccion_entrega"
                                ayuda="Solo si es distinta de la del cliente."
                                class="sm:col-span-2"
                            >
                                <template #default="{ id }">
                                    <input
                                        :id="id"
                                        v-model="direccion"
                                        type="text"
                                        :placeholder="cliente?.direccion ?? ''"
                                        :class="CLASE_CONTROL"
                                    >
                                </template>
                            </Campo>

                            <Campo etiqueta="Nota" :error="errores.notas" class="sm:col-span-2">
                                <template #default="{ id }">
                                    <textarea :id="id" v-model="notas" rows="2" :class="CLASE_CONTROL" />
                                </template>
                            </Campo>
                        </div>
                    </section>
                </div>

                <aside class="lg:sticky lg:top-6 lg:self-start">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Resumen</h2>

                        <Campo etiqueta="¿Cómo lo pidió?" :error="errores.origen">
                            <template #default="{ id }">
                                <select :id="id" v-model="origen" :class="CLASE_CONTROL">
                                    <option value="whatsapp">Por WhatsApp</option>
                                    <option value="llamada">Por teléfono</option>
                                    <option value="mostrador">En el mostrador</option>
                                    <option value="ruta">En la ruta</option>
                                </select>
                            </template>
                        </Campo>

                        <div class="mt-4">
                            <Campo etiqueta="¿Cómo va a pagar?" :error="errores.forma_pago_prevista">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formaPago" :disabled="!puedeFiar" :class="CLASE_CONTROL">
                                        <option value="contado">De contado</option>
                                        <option value="credito">Al crédito</option>
                                    </select>
                                </template>
                            </Campo>
                            <p v-if="cliente && !puedeFiar" class="mt-1 text-sm text-slate-500">
                                Este cliente no tiene crédito autorizado.
                            </p>
                        </div>

                        <ul v-if="lineas.length" class="mt-5 flex flex-col gap-1.5 border-t border-slate-100 pt-4 text-sm">
                            <li v-for="linea in lineas" :key="linea.producto.id" class="flex justify-between gap-3">
                                <span class="text-slate-600">{{ linea.cantidad }} × {{ linea.producto.nombre }}</span>
                                <span class="cifras font-medium text-agua-950">{{ quetzales(linea.importe) }}</span>
                            </li>
                        </ul>

                        <div class="mt-4 flex items-baseline justify-between gap-3 border-t border-slate-100 pt-4">
                            <span class="font-semibold text-agua-950">Total estimado</span>
                            <span class="cifras text-2xl font-bold text-agua-950">{{ quetzales(totalEstimado) }}</span>
                        </div>

                        <p v-if="error && !cargando" role="alert" class="mt-4 rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                            {{ error }}
                        </p>

                        <button
                            type="submit"
                            :disabled="guardando || !cliente || !lineas.length"
                            class="mt-5 w-full rounded-xl bg-marca-600 px-4 py-3.5 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-50"
                        >
                            {{ guardando ? 'Anotando…' : 'Anotar pedido' }}
                        </button>
                    </section>
                </aside>
            </form>
        </Estado>
    </div>
</template>
