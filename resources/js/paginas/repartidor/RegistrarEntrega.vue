<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usarRuta } from '../../almacenes/ruta'
import { plural, quetzales } from '../../lib/formato'

const route = useRoute()
const router = useRouter()
const ruta = usarRuta()

const cliente = ref(null)
const formaPago = ref('contado')
const envasesRecibidos = ref(0)
const envasesTocados = ref(false)
const notas = ref('')
const guardando = ref(false)
const listo = ref(false)

/** Cantidad por producto; el garrafón arranca en el pedido habitual. */
const cantidades = reactive({})

onMounted(async () => {
    if (!ruta.clientes.length) {
        await ruta.cargarDeLocal()
    }

    cliente.value = ruta.clientes.find((c) => c.id === Number(route.params.cliente)) ?? null

    for (const producto of ruta.productos) {
        cantidades[producto.id] = ''
    }

    // El garrafón es lo que se vende casi siempre: arranca en 1 para que
    // la entrega más común sea un toque y confirmar.
    if (ruta.garrafon) {
        cantidades[ruta.garrafon.id] = 1
    }
})

const lineas = computed(() =>
    ruta.productos
        .filter((producto) => Number(cantidades[producto.id]) > 0)
        .map((producto) => {
            const precio = ruta.precioPara(producto, cliente.value)

            return {
                producto_id: producto.id,
                nombre: producto.nombre,
                retornable: producto.retornable,
                cantidad: Number(cantidades[producto.id]),
                precio,
                precioTocado: false,
                importe: precio * Number(cantidades[producto.id]),
            }
        }),
)

const envasesEntregados = computed(() =>
    lineas.value
        .filter((linea) => linea.retornable)
        .reduce((suma, linea) => suma + linea.cantidad, 0),
)

// Lo normal es que entregue el vacío a cambio del lleno.
watch(envasesEntregados, (cuantos) => {
    if (!envasesTocados.value) {
        envasesRecibidos.value = cuantos
    }
}, { immediate: true })

const prestados = computed(() => envasesEntregados.value - Number(envasesRecibidos.value || 0))

const total = computed(() => lineas.value.reduce((suma, linea) => suma + linea.importe, 0))

const puedeFiar = computed(() => Boolean(cliente.value?.credito.permite))

watch(puedeFiar, (puede) => {
    if (!puede) {
        formaPago.value = 'contado'
    }
})

const disponible = computed(() => Number(cliente.value?.credito.disponible ?? 0))

const sePasaDelCredito = computed(
    () => formaPago.value === 'credito' && total.value > disponible.value,
)

const puedeGuardar = computed(
    () => lineas.value.length > 0 && (cliente.value || prestados.value === 0),
)

async function confirmar() {
    guardando.value = true

    await ruta.registrarEntrega({
        cliente: cliente.value,
        lineas: lineas.value,
        formaPago: formaPago.value,
        envasesEntregados: envasesEntregados.value,
        envasesRecibidos: Number(envasesRecibidos.value || 0),
        notas: notas.value,
    })

    listo.value = true
    guardando.value = false

    // Un respiro para que vea la confirmación y de vuelta a la ruta.
    setTimeout(() => router.push('/ruta'), 1200)
}

function sumar(producto, cuanto) {
    const actual = Number(cantidades[producto.id] || 0)
    cantidades[producto.id] = Math.max(actual + cuanto, 0) || ''
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <!-- Confirmación: ocupa la pantalla para que no haya duda -->
        <section v-if="listo" class="rounded-2xl bg-emerald-50 p-6 text-center ring-1 ring-emerald-200">
            <p class="text-2xl font-bold text-emerald-900">Entrega registrada</p>
            <p class="mt-2 text-emerald-800">
                {{ cliente?.nombre ?? 'Venta suelta' }} · {{ quetzales(total) }}
            </p>
            <p class="mt-1 text-sm text-emerald-700">
                Queda guardada en el celular y se manda sola cuando haya señal.
            </p>
        </section>

        <template v-else>
            <RouterLink to="/ruta" class="text-sm font-medium text-marca-700">← Volver a la ruta</RouterLink>

            <section class="rounded-2xl bg-white p-5 shadow-sm">
                <h2 class="text-xl font-bold text-agua-950">{{ cliente?.nombre ?? 'Venta suelta' }}</h2>
                <p v-if="cliente" class="text-sm text-slate-600">
                    {{ cliente.direccion ?? 'Sin dirección' }}
                </p>
                <p v-if="cliente?.garrafones_prestados > 0" class="mt-1 text-sm text-amber-700">
                    Tiene {{ plural(cliente.garrafones_prestados, 'garrafón', 'garrafones') }} sin devolver
                </p>
                <p v-if="cliente && Number(cliente.credito.saldo) > 0" class="text-sm text-amber-700">
                    Debe {{ quetzales(cliente.credito.saldo) }}
                </p>
            </section>

            <!-- Cuánto lleva -->
            <section class="rounded-2xl bg-white p-5 shadow-sm">
                <h3 class="mb-3 font-semibold text-agua-950">¿Qué lleva?</h3>

                <ul class="flex flex-col gap-3">
                    <li
                        v-for="producto in ruta.productos"
                        :key="producto.id"
                        class="flex items-center justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <p class="truncate font-medium text-agua-950">{{ producto.nombre }}</p>
                            <p class="cifras text-sm text-slate-500">
                                {{ quetzales(ruta.precioPara(producto, cliente)) }}
                            </p>
                        </div>

                        <!-- Botones grandes: se usan con una sola mano -->
                        <div class="flex shrink-0 items-center gap-2">
                            <button
                                type="button"
                                :aria-label="`Quitar uno de ${producto.nombre}`"
                                class="size-12 rounded-xl border border-slate-300 text-2xl font-semibold text-agua-900 active:bg-slate-100"
                                @click="sumar(producto, -1)"
                            >
                                −
                            </button>
                            <input
                                v-model="cantidades[producto.id]"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                :aria-label="`Cantidad de ${producto.nombre}`"
                                class="w-16 rounded-xl border border-slate-300 py-2.5 text-center text-xl font-bold focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                            <button
                                type="button"
                                :aria-label="`Agregar uno de ${producto.nombre}`"
                                class="size-12 rounded-xl border border-slate-300 text-2xl font-semibold text-agua-900 active:bg-slate-100"
                                @click="sumar(producto, 1)"
                            >
                                +
                            </button>
                        </div>
                    </li>
                </ul>
            </section>

            <!-- Vacíos -->
            <section v-if="envasesEntregados > 0" class="rounded-2xl bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="font-semibold text-agua-950">Vacíos recibidos</h3>
                        <p class="text-sm text-slate-500">Se lleva {{ envasesEntregados }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            aria-label="Un vacío menos"
                            class="size-12 rounded-xl border border-slate-300 text-2xl font-semibold text-agua-900 active:bg-slate-100"
                            @click="envasesTocados = true; envasesRecibidos = Math.max(Number(envasesRecibidos) - 1, 0)"
                        >
                            −
                        </button>
                        <input
                            v-model="envasesRecibidos"
                            type="number"
                            inputmode="numeric"
                            min="0"
                            aria-label="Vacíos recibidos"
                            class="w-16 rounded-xl border border-slate-300 py-2.5 text-center text-xl font-bold focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            @input="envasesTocados = true"
                        >
                        <button
                            type="button"
                            aria-label="Un vacío más"
                            class="size-12 rounded-xl border border-slate-300 text-2xl font-semibold text-agua-900 active:bg-slate-100"
                            @click="envasesTocados = true; envasesRecibidos = Number(envasesRecibidos) + 1"
                        >
                            +
                        </button>
                    </div>
                </div>

                <p v-if="prestados > 0" class="mt-3 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900">
                    Queda{{ prestados === 1 ? '' : 'n' }} {{ prestados }} garrafón{{ prestados === 1 ? '' : 'es' }}
                    más prestado{{ prestados === 1 ? '' : 's' }} al cliente.
                    <strong v-if="!cliente">Hay que elegir el cliente para poder anotarlo.</strong>
                </p>
                <p v-else-if="prestados < 0" class="mt-3 rounded-xl bg-blue-50 px-3 py-2.5 text-sm text-blue-900">
                    Devuelve {{ -prestados }} de más: se le descuentan de los que tenía.
                </p>
            </section>

            <!-- Forma de pago -->
            <section class="rounded-2xl bg-white p-5 shadow-sm">
                <h3 class="mb-3 font-semibold text-agua-950">Forma de pago</h3>

                <div class="grid grid-cols-2 gap-3">
                    <button
                        v-for="forma in ['contado', 'credito']"
                        :key="forma"
                        type="button"
                        :disabled="forma === 'credito' && !puedeFiar"
                        class="rounded-xl border-2 py-4 text-lg font-semibold transition disabled:opacity-40"
                        :class="formaPago === forma
                            ? 'border-marca-500 bg-marca-50 text-marca-700'
                            : 'border-slate-200 text-agua-900'"
                        @click="formaPago = forma"
                    >
                        {{ forma === 'contado' ? 'Contado' : 'Crédito' }}
                    </button>
                </div>

                <p v-if="cliente && !puedeFiar" class="mt-2 text-sm text-slate-500">
                    A este cliente no se le fía.
                </p>
                <p v-else-if="formaPago === 'credito'" class="mt-2 text-sm" :class="sePasaDelCredito ? 'text-red-700' : 'text-slate-600'">
                    <template v-if="sePasaDelCredito">
                        Se pasa de su crédito: solo se le puede fiar {{ quetzales(disponible) }}.
                    </template>
                    <template v-else>
                        Se suma a su crédito. Le quedarían
                        {{ quetzales(disponible - total) }} disponibles.
                    </template>
                </p>
            </section>

            <!-- Total y confirmar: lo último y lo más grande -->
            <section class="rounded-2xl bg-white p-5 shadow-sm">
                <div class="flex items-baseline justify-between gap-3">
                    <span class="font-semibold text-agua-950">
                        {{ formaPago === 'credito' ? 'Se suma a su crédito' : 'Cobrar' }}
                    </span>
                    <span class="cifras text-3xl font-bold text-agua-950">{{ quetzales(total) }}</span>
                </div>

                <button
                    type="button"
                    :disabled="!puedeGuardar || guardando"
                    class="mt-4 w-full rounded-xl bg-marca-600 py-5 text-xl font-bold text-white transition active:bg-marca-700 disabled:opacity-50"
                    @click="confirmar"
                >
                    {{ guardando ? 'Guardando…' : 'Confirmar entrega' }}
                </button>

                <p v-if="!puedeGuardar && lineas.length" class="mt-2 text-center text-sm text-amber-700">
                    Para prestar garrafones hay que entregarle a un cliente.
                </p>
            </section>
        </template>
    </div>
</template>
