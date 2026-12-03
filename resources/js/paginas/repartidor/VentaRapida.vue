<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { usarRuta } from '../../almacenes/ruta'
import { quetzales } from '../../lib/formato'

/**
 * La venta de la calle: alguien para el camión y compra un garrafón.
 * No hay cliente, no hay crédito y no se prestan envases.
 */
const router = useRouter()
const ruta = usarRuta()

const cantidades = reactive({})
const guardando = ref(false)
const listo = ref(false)

onMounted(async () => {
    if (!ruta.productos.length) {
        await ruta.cargarDeLocal()
    }

    for (const producto of ruta.productos) {
        cantidades[producto.id] = ''
    }
})

const lineas = computed(() =>
    ruta.productos
        .filter((producto) => Number(cantidades[producto.id]) > 0)
        .map((producto) => ({
            producto_id: producto.id,
            nombre: producto.nombre,
            retornable: producto.retornable,
            cantidad: Number(cantidades[producto.id]),
            precio: Number(producto.precio_base),
            precioTocado: false,
        })),
)

const total = computed(() =>
    lineas.value.reduce((suma, linea) => suma + linea.precio * linea.cantidad, 0),
)

const envases = computed(() =>
    lineas.value.filter((l) => l.retornable).reduce((suma, l) => suma + l.cantidad, 0),
)

async function confirmar() {
    guardando.value = true

    // Sin cliente los envases tienen que cuadrar: el que compra en la
    // calle deja su vacío o se lleva el envase pagado.
    await ruta.registrarEntrega({
        cliente: null,
        lineas: lineas.value,
        formaPago: 'contado',
        envasesEntregados: envases.value,
        envasesRecibidos: envases.value,
        notas: null,
    })

    listo.value = true
    guardando.value = false
    setTimeout(() => router.push('/ruta'), 1200)
}

function sumar(producto, cuanto) {
    const actual = Number(cantidades[producto.id] || 0)
    cantidades[producto.id] = Math.max(actual + cuanto, 0) || ''
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <section v-if="listo" class="rounded-2xl bg-emerald-50 p-6 text-center ring-1 ring-emerald-200">
            <p class="text-2xl font-bold text-emerald-900">Venta registrada</p>
            <p class="mt-2 text-emerald-800">{{ quetzales(total) }} de contado</p>
        </section>

        <template v-else>
            <h2 class="text-xl font-bold text-agua-950">Venta rápida</h2>
            <p class="-mt-3 text-sm text-slate-600">
                Para quien para el camión en la calle. De contado y a precio de lista.
            </p>

            <section class="rounded-2xl bg-white p-5 shadow-sm">
                <ul class="flex flex-col gap-3">
                    <li
                        v-for="producto in ruta.productos"
                        :key="producto.id"
                        class="flex items-center justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <p class="truncate font-medium text-agua-950">{{ producto.nombre }}</p>
                            <p class="cifras text-sm text-slate-500">{{ quetzales(producto.precio_base) }}</p>
                        </div>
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

            <section class="rounded-2xl bg-white p-5 shadow-sm">
                <p v-if="envases > 0" class="mb-3 rounded-xl bg-slate-50 px-3 py-2.5 text-sm text-slate-600">
                    Se cuenta como que dejó su vacío. Si se lleva el envase sin dejar
                    ninguno, hay que registrarlo a nombre de un cliente.
                </p>

                <div class="flex items-baseline justify-between gap-3">
                    <span class="font-semibold text-agua-950">Cobrar</span>
                    <span class="cifras text-3xl font-bold text-agua-950">{{ quetzales(total) }}</span>
                </div>

                <button
                    type="button"
                    :disabled="!lineas.length || guardando"
                    class="mt-4 w-full rounded-xl bg-marca-600 py-5 text-xl font-bold text-white transition active:bg-marca-700 disabled:opacity-50"
                    @click="confirmar"
                >
                    {{ guardando ? 'Guardando…' : 'Confirmar venta' }}
                </button>
            </section>
        </template>
    </div>
</template>
