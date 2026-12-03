<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { usarRuta } from '../../almacenes/ruta'
import { quetzales } from '../../lib/formato'

const router = useRouter()
const ruta = usarRuta()

const buscar = ref('')
const cliente = ref(null)
const monto = ref('')
const guardando = ref(false)
const listo = ref(false)

onMounted(async () => {
    if (!ruta.clientes.length) {
        await ruta.cargarDeLocal()
    }
})

/** Los que deben, que son a los que hay que cobrarles. */
const deudores = computed(() => {
    const termino = buscar.value.trim().toLowerCase()

    return ruta.clientes
        .filter((c) => Number(c.credito.saldo) > 0)
        .filter((c) => !termino || c.nombre.toLowerCase().includes(termino))
        .sort((a, b) => Number(b.credito.saldo) - Number(a.credito.saldo))
})

const deuda = computed(() => Number(cliente.value?.credito.saldo ?? 0))
const sobra = computed(() => Math.max(Number(monto.value || 0) - deuda.value, 0))

async function confirmar() {
    guardando.value = true

    await ruta.registrarCobro({
        cliente: cliente.value,
        monto: Number(monto.value),
        formaPago: 'efectivo',
        referencia: null,
        esAnticipo: sobra.value > 0,
    })

    // Se descuenta en el celular, y se guarda: si solo se cambiara en
    // memoria, al reabrir la app volvería a aparecer debiendo todo y se
    // le podría cobrar dos veces.
    const abonado = Number(monto.value)

    await ruta.guardarCliente(cliente.value.id, (guardado) => {
        guardado.credito.saldo = String(Math.max(deuda.value - abonado, 0))
    })

    listo.value = true
    guardando.value = false
    setTimeout(() => router.push('/ruta'), 1200)
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <section v-if="listo" class="rounded-2xl bg-emerald-50 p-6 text-center ring-1 ring-emerald-200">
            <p class="text-2xl font-bold text-emerald-900">Abono registrado</p>
            <p class="mt-2 text-emerald-800">{{ cliente?.nombre }} · {{ quetzales(monto) }}</p>
        </section>

        <template v-else-if="!cliente">
            <h2 class="text-xl font-bold text-agua-950">Cobrar</h2>
            <p class="-mt-3 text-sm text-slate-600">Abonos de clientes que deben.</p>

            <section class="rounded-2xl bg-white p-4 shadow-sm">
                <input
                    v-model="buscar"
                    type="search"
                    placeholder="Buscar cliente…"
                    aria-label="Buscar cliente"
                    class="w-full rounded-xl border border-slate-300 px-4 py-3 text-base focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                >

                <p v-if="!deudores.length" class="py-8 text-center text-slate-500">
                    Nadie de su ruta debe nada.
                </p>

                <ul v-else class="mt-2 divide-y divide-slate-100">
                    <li v-for="deudor in deudores" :key="deudor.id">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-3 py-3.5 text-left"
                            @click="cliente = deudor"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-agua-950">{{ deudor.nombre }}</p>
                                <p class="truncate text-sm text-slate-500">{{ deudor.direccion ?? '' }}</p>
                            </div>
                            <span class="cifras shrink-0 font-bold text-amber-700">
                                {{ quetzales(deudor.credito.saldo) }}
                            </span>
                        </button>
                    </li>
                </ul>
            </section>
        </template>

        <template v-else>
            <button type="button" class="self-start text-sm font-medium text-marca-700" @click="cliente = null">
                ← Elegir otro cliente
            </button>

            <section class="rounded-2xl bg-white p-5 shadow-sm">
                <h2 class="text-xl font-bold text-agua-950">{{ cliente.nombre }}</h2>
                <p class="mt-1 text-slate-600">
                    Debe <span class="cifras font-bold text-amber-700">{{ quetzales(deuda) }}</span>
                </p>

                <label for="monto" class="mt-5 block font-semibold text-agua-950">¿Cuánto abona?</label>
                <div class="mt-2 flex gap-2">
                    <input
                        id="monto"
                        v-model="monto"
                        type="number"
                        inputmode="decimal"
                        min="0.01"
                        step="0.01"
                        placeholder="0.00"
                        class="w-full rounded-xl border border-slate-300 px-4 py-4 text-right text-2xl font-bold focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                    <button
                        type="button"
                        class="shrink-0 rounded-xl border border-slate-300 px-4 font-semibold text-marca-700"
                        @click="monto = deuda.toFixed(2)"
                    >
                        Todo
                    </button>
                </div>

                <p v-if="sobra > 0" class="mt-3 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900">
                    Son {{ quetzales(sobra) }} más de lo que debe: se le quedan a favor.
                </p>

                <button
                    type="button"
                    :disabled="!Number(monto) || guardando"
                    class="mt-5 w-full rounded-xl bg-marca-600 py-5 text-xl font-bold text-white transition active:bg-marca-700 disabled:opacity-50"
                    @click="confirmar"
                >
                    {{ guardando ? 'Guardando…' : 'Registrar abono' }}
                </button>
            </section>
        </template>
    </div>
</template>
