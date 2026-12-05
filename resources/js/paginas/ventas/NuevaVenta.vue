<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import BuscadorCliente from '../../componentes/BuscadorCliente.vue'
import Estado from '../../componentes/Estado.vue'

const router = useRouter()
const ruta = useRoute()

const productos = ref([])
const cliente = ref(null)
const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})

/** Lo que lleva la venta: producto, cantidad y lo que de verdad se cobra. */
const lineas = reactive([])

const formaPago = ref('contado')
const montoContado = ref('')
const envasesRecibidos = ref(0)
const envasesTocados = ref(false)
const notas = ref('')

async function cargarProductos() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/productos', {
            params: { solo_vendibles: 1, cliente_id: cliente.value?.id },
        })
        productos.value = data.data

        // Los precios pactados cambian con el cliente: se reaplican. El
        // precio de lista también, porque si no la pantalla compararía
        // contra el del cliente anterior y anunciaría un descuento que
        // nadie dio.
        for (const linea of lineas) {
            const producto = productos.value.find((p) => p.id === linea.producto_id)

            if (! producto) {
                continue
            }

            linea.precioLista = precioDe(producto)

            if (! linea.precioTocado) {
                linea.precio = linea.precioLista
            }
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los productos.')
    } finally {
        cargando.value = false
    }
}

function precioDe(producto) {
    return Number(producto.precio_para_cliente ?? producto.precio_base)
}

watch(cliente, cargarProductos)

function agregar(producto) {
    const existente = lineas.find((linea) => linea.producto_id === producto.id)

    if (existente) {
        existente.cantidad += 1
    } else {
        lineas.push({
            producto_id: producto.id,
            nombre: producto.nombre,
            retornable: producto.retornable,
            precioLista: precioDe(producto),
            precio: precioDe(producto),
            precioTocado: false,
            cantidad: 1,
        })
    }

    sugerirEnvases()
}

function quitar(indice) {
    lineas.splice(indice, 1)
    sugerirEnvases()
}

const envasesEntregados = computed(() =>
    lineas
        .filter((linea) => linea.retornable)
        .reduce((suma, linea) => suma + Number(linea.cantidad || 0), 0),
)

/**
 * Lo normal en mostrador es que el cliente traiga su vacío. Se propone
 * esa cantidad hasta que alguien la corrija a mano.
 */
function sugerirEnvases() {
    if (!envasesTocados.value) {
        envasesRecibidos.value = envasesEntregados.value
    }
}

watch(() => lineas.map((l) => l.cantidad).join(), sugerirEnvases)

const prestados = computed(() => envasesEntregados.value - Number(envasesRecibidos.value || 0))

const total = computed(() =>
    lineas.reduce((suma, linea) => suma + Number(linea.precio || 0) * Number(linea.cantidad || 0), 0),
)

const descuento = computed(() =>
    lineas.reduce(
        (suma, linea) => suma + (linea.precioLista - Number(linea.precio || 0)) * Number(linea.cantidad || 0),
        0,
    ),
)

const puedeFiar = computed(() => Boolean(cliente.value?.credito.permite))

// Sin cliente no hay a quién fiarle: se vuelve a contado solo.
watch(puedeFiar, (puede) => {
    if (!puede && formaPago.value !== 'contado') {
        formaPago.value = 'contado'
    }
})

const aCredito = computed(() => {
    if (formaPago.value === 'credito') {
        return total.value
    }

    if (formaPago.value === 'mixto') {
        return Math.max(total.value - Number(montoContado.value || 0), 0)
    }

    return 0
})

const avisoDeCredito = computed(() => {
    if (!cliente.value || aCredito.value <= 0) {
        return null
    }

    const disponible = Number(cliente.value.credito.disponible)

    return aCredito.value > disponible
        ? `Se pasa de su crédito: solo puede fiársele ${quetzales(disponible)}.`
        : null
})

const lineaSinCantidad = computed(() => lineas.some((linea) => ! (Number(linea.cantidad) > 0)))

const listaParaGuardar = computed(
    () => lineas.length > 0 && ! lineaSinCantidad.value && total.value >= 0,
)

/**
 * Al salir de la casilla vacía se vuelve a 1. Borrar el «1» para
 * escribir «12» es lo normal; lo que no puede pasar es que se mande
 * una venta con cantidad cero y la rechace el servidor.
 */
function asegurarCantidad(linea) {
    if (! (Number(linea.cantidad) > 0)) {
        linea.cantidad = 1
    }
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        const { data } = await api.post('/ventas', {
            canal: 'planta',
            forma_pago: formaPago.value,
            cliente_id: cliente.value?.id ?? null,
            monto_contado: formaPago.value === 'mixto' ? Number(montoContado.value || 0) : undefined,
            envases_entregados: envasesEntregados.value,
            envases_recibidos: Number(envasesRecibidos.value || 0),
            notas: notas.value || null,
            items: lineas.map((linea) => ({
                producto_id: linea.producto_id,
                cantidad: Number(linea.cantidad),
                precio_cobrado: linea.precioTocado ? Number(linea.precio) : undefined,
            })),
        })

        await router.push(`/ventas/${data.data.id}?nueva=1`)
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo registrar la venta.')
    } finally {
        guardando.value = false
    }
}

/**
 * Rehacer una venta que se anuló.
 *
 * Las ventas no se corrigen, se anulan: así el historial dice lo que de
 * verdad pasó. Pero volver a capturarla a mano, cliente por producto, es
 * donde se equivoca quien está apurado, así que se copia.
 */
async function copiarLaVenta(id) {
    try {
        const { data } = await api.get(`/ventas/${id}`)
        const venta = data.data

        if (venta.cliente) {
            const { data: suFicha } = await api.get(`/clientes/${venta.cliente.id}`)
            cliente.value = suFicha.data
        }

        await cargarProductos()

        for (const item of venta.items ?? []) {
            const producto = productos.value.find((p) => p.id === item.producto_id)

            if (! producto) {
                continue
            }

            lineas.push({
                producto_id: producto.id,
                nombre: producto.nombre,
                retornable: producto.retornable,
                precioLista: precioDe(producto),
                precio: Number(item.precio_unitario),
                precioTocado: Number(item.precio_unitario) !== precioDe(producto),
                cantidad: Number(item.cantidad),
            })
        }

        formaPago.value = venta.forma_pago
        envasesRecibidos.value = venta.envases_recibidos
        envasesTocados.value = true
        notas.value = venta.notas ?? ''
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo copiar la venta anulada.')
    }
}

onMounted(async () => {
    if (ruta.query.copiar) {
        await copiarLaVenta(ruta.query.copiar)

        return
    }

    await cargarProductos()
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Nueva venta" descripcion="Venta de mostrador, en la planta." volver-a="/ventas" />

        <Estado :cargando="cargando" :error="cargando ? error : ''" @reintentar="cargarProductos">
            <div class="grid gap-6 lg:grid-cols-3">
                <!-- Productos y detalle -->
                <div class="flex flex-col gap-6 lg:col-span-2">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-3 text-lg font-semibold text-agua-950">Cliente</h2>
                        <BuscadorCliente :seleccionado="cliente" @elegir="cliente = $event" />
                        <p v-if="errores.cliente_id" class="mt-2 text-sm text-red-600">{{ errores.cliente_id }}</p>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-3 text-lg font-semibold text-agua-950">¿Qué lleva?</h2>

                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="producto in productos"
                                :key="producto.id"
                                type="button"
                                class="rounded-xl border border-slate-200 px-4 py-3 text-left transition hover:border-marca-400 hover:bg-marca-50"
                                @click="agregar(producto)"
                            >
                                <span class="block text-sm font-semibold text-agua-950">{{ producto.nombre }}</span>
                                <span class="cifras block text-sm text-marca-700">
                                    {{ quetzales(producto.precio_para_cliente ?? producto.precio_base) }}
                                </span>
                            </button>
                        </div>

                        <p v-if="errores.items" class="mt-3 text-sm text-red-600">{{ errores.items }}</p>

                        <!-- Líneas -->
                        <div v-if="lineas.length" class="mt-5 -mx-5 overflow-x-auto px-5">
                            <table class="w-full text-sm md:min-w-[520px]">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-slate-500">
                                        <th class="pb-2 pr-3 font-medium">Producto</th>
                                        <th class="pb-2 pr-3 font-medium">Cantidad</th>
                                        <th class="pb-2 pr-3 font-medium">Precio</th>
                                        <th class="hidden pb-2 pr-3 text-right font-medium md:table-cell">Importe</th>
                                        <th class="pb-2"><span class="sr-only">Quitar</span></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="(linea, indice) in lineas" :key="linea.producto_id">
                                        <td class="py-2.5 pr-3 align-top font-medium text-agua-950">
                                            {{ linea.nombre }}
                                            <span class="cifras block text-xs font-semibold text-slate-500 md:hidden">
                                                {{ quetzales(linea.precio * linea.cantidad) }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <input
                                                v-model.number="linea.cantidad"
                                                type="number"
                                                min="1"
                                                :aria-label="`Cantidad de ${linea.nombre}`"
                                                class="w-14 rounded-lg border px-2 py-1.5 text-right focus:ring-2 focus:ring-marca-200 focus:outline-none md:w-20"
                                                :class="Number(linea.cantidad) > 0
                                                    ? 'border-slate-300 focus:border-marca-500'
                                                    : 'border-amber-400'"
                                                @blur="asegurarCantidad(linea)"
                                            >
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <input
                                                v-model.number="linea.precio"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                :aria-label="`Precio de ${linea.nombre}`"
                                                class="w-16 rounded-lg border border-slate-300 px-2 py-1.5 text-right focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none md:w-24"
                                                @input="linea.precioTocado = true"
                                            >
                                            <span
                                                v-if="linea.precio !== linea.precioLista"
                                                class="ml-1 block text-xs text-amber-700"
                                            >
                                                lista {{ quetzales(linea.precioLista) }}
                                            </span>
                                        </td>
                                        <td class="cifras hidden py-2.5 pr-3 text-right font-semibold whitespace-nowrap text-agua-950 md:table-cell">
                                            {{ quetzales(linea.precio * linea.cantidad) }}
                                        </td>
                                        <td class="py-2.5 text-right">
                                            <button
                                                type="button"
                                                class="text-sm font-medium text-slate-400 hover:text-red-600"
                                                :aria-label="`Quitar ${linea.nombre}`"
                                                @click="quitar(indice)"
                                            >
                                                Quitar
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <p v-else class="mt-5 rounded-xl bg-slate-50 py-8 text-center text-slate-500">
                            Toque un producto para agregarlo.
                        </p>
                    </section>

                    <!-- Garrafones -->
                    <section
                        v-if="envasesEntregados > 0"
                        class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70"
                    >
                        <h2 class="mb-3 text-lg font-semibold text-agua-950">Garrafones</h2>

                        <div class="flex flex-wrap items-end gap-6">
                            <div>
                                <p class="text-sm text-slate-500">Se lleva</p>
                                <p class="cifras text-2xl font-bold text-agua-950">{{ numero(envasesEntregados) }}</p>
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <label for="vacios" class="text-sm font-medium text-agua-900">Vacíos que trajo</label>
                                <input
                                    id="vacios"
                                    v-model.number="envasesRecibidos"
                                    type="number"
                                    min="0"
                                    class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-right focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                    @input="envasesTocados = true"
                                >
                            </div>
                        </div>

                        <p
                            v-if="prestados > 0"
                            class="mt-3 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-800"
                        >
                            {{ prestados === 1 ? 'Queda 1 garrafón prestado' : `Quedan ${prestados} garrafones prestados` }}.
                            <template v-if="!cliente">
                                <strong>Hay que indicar el cliente</strong> para saber a quién reclamárselos.
                            </template>
                        </p>
                        <p
                            v-else-if="prestados < 0"
                            class="mt-3 rounded-lg bg-blue-50 px-3 py-2.5 text-sm text-blue-800"
                        >
                            Devuelve {{ plural(-prestados, 'garrafón', 'garrafones') }} de más: se le descuentan de los que tenía prestados.
                        </p>
                    </section>
                </div>

                <!-- Cobro -->
                <aside class="flex flex-col gap-4 lg:sticky lg:top-6 lg:self-start">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Cobro</h2>

                        <div class="flex flex-col gap-2">
                            <label
                                v-for="forma in ['contado', 'credito', 'mixto']"
                                :key="forma"
                                class="flex items-center gap-3 rounded-lg border px-3 py-2.5 transition"
                                :class="[
                                    formaPago === forma ? 'border-marca-500 bg-marca-50' : 'border-slate-200',
                                    forma !== 'contado' && !puedeFiar ? 'opacity-50' : 'cursor-pointer',
                                ]"
                            >
                                <input
                                    v-model="formaPago"
                                    type="radio"
                                    :value="forma"
                                    :disabled="forma !== 'contado' && !puedeFiar"
                                    class="size-4 text-marca-600 focus:ring-marca-300"
                                >
                                <span class="font-medium text-agua-950">
                                    {{ { contado: 'Contado', credito: 'Al crédito', mixto: 'Una parte y el resto fiado' }[forma] }}
                                </span>
                            </label>
                        </div>

                        <p v-if="!puedeFiar" class="mt-2 text-sm text-slate-500">
                            {{ cliente
                                ? 'Este cliente no tiene crédito autorizado.'
                                : 'Para fiar hay que elegir un cliente.' }}
                        </p>

                        <div v-if="formaPago === 'mixto'" class="mt-4 flex flex-col gap-1.5">
                            <label for="contado" class="text-sm font-medium text-agua-900">¿Cuánto paga hoy?</label>
                            <input
                                id="contado"
                                v-model="montoContado"
                                type="number"
                                min="0"
                                step="0.01"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-right focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                            <p v-if="errores.monto_contado" class="text-sm text-red-600">{{ errores.monto_contado }}</p>
                        </div>

                        <dl class="mt-5 flex flex-col gap-2 border-t border-slate-100 pt-4 text-sm">
                            <div v-if="descuento !== 0" class="flex justify-between gap-3">
                                <dt class="text-slate-500">Descuento</dt>
                                <dd class="cifras font-medium text-amber-700">{{ quetzales(descuento) }}</dd>
                            </div>
                            <div v-if="aCredito > 0" class="flex justify-between gap-3">
                                <dt class="text-slate-500">Queda al crédito</dt>
                                <dd class="cifras font-medium text-amber-700">{{ quetzales(aCredito) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="font-semibold text-agua-950">Total</dt>
                                <dd class="cifras text-3xl font-bold text-agua-950">{{ quetzales(total) }}</dd>
                            </div>
                        </dl>

                        <p v-if="avisoDeCredito" class="mt-3 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-800">
                            {{ avisoDeCredito }}
                        </p>
                        <p v-if="errores.forma_pago" class="mt-3 text-sm text-red-600">{{ errores.forma_pago }}</p>
                        <p v-if="error && !cargando" role="alert" class="mt-3 rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                            {{ error }}
                        </p>

                        <button
                            type="button"
                            :disabled="!listaParaGuardar || guardando"
                            class="mt-5 w-full rounded-xl bg-marca-600 px-4 py-3.5 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-50"
                            @click="guardar"
                        >
                            {{ guardando ? 'Registrando…' : 'Registrar venta' }}
                        </button>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <label for="notas" class="text-sm font-medium text-agua-900">Nota (opcional)</label>
                        <textarea
                            id="notas"
                            v-model="notas"
                            rows="2"
                            class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        />
                    </section>
                </aside>
            </div>
        </Estado>
    </div>
</template>
