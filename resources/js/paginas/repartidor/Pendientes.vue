<script setup>
import { onMounted, ref } from 'vue'
import { usarSincronizacion } from '../../almacenes/sincronizacion'
import { baseLocal, ESTADOS } from '../../lib/baseLocal'
import { quetzales } from '../../lib/formato'

/**
 * Lo que todavía no llegó a la planta, y lo que el servidor rechazó.
 *
 * Esto último es lo importante: si la oficina cerró la ruta mientras el
 * repartidor andaba sin señal, sus entregas rebotan y alguien tiene que
 * enterarse. Reintentar en silencio para siempre sería peor.
 */
const sincronizacion = usarSincronizacion()

const enCola = ref([])
const rechazados = ref([])

const TIPOS = {
    venta: 'Entrega',
    cobro: 'Abono',
    pedido: 'Pedido',
    gasto: 'Gasto',
}

async function cargar() {
    enCola.value = await baseLocal.pendientes
        .where('estado')
        .anyOf(ESTADOS.PENDIENTE, ESTADOS.ENVIANDO)
        .sortBy('orden')

    rechazados.value = await sincronizacion.listarRechazados()
    await sincronizacion.contar()
}

async function reintentar(fila) {
    await sincronizacion.reintentar(fila.orden)
    await cargar()
}

async function descartar(fila) {
    await sincronizacion.descartar(fila.orden)
    await cargar()
}

async function mandarTodo() {
    await sincronizacion.enviar()
    await cargar()
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-4">
        <RouterLink to="/ruta" class="text-sm font-medium text-marca-700">← Volver a la ruta</RouterLink>

        <h2 class="text-xl font-bold text-agua-950">Lo que falta mandar</h2>

        <!-- Rechazados: lo que hay que mirar -->
        <section v-if="rechazados.length" class="rounded-2xl bg-red-50 p-5 ring-1 ring-red-200">
            <h3 class="font-semibold text-red-900">
                {{ rechazados.length }} que el sistema no aceptó
            </h3>
            <p class="mt-1 text-sm text-red-800">
                Reintentar no va a servir si no se arregla primero. Enséñeselo a la planta.
            </p>

            <ul class="mt-4 flex flex-col gap-3">
                <li v-for="fila in rechazados" :key="fila.uuid" class="rounded-xl bg-white p-4">
                    <p class="font-semibold text-agua-950">
                        {{ TIPOS[fila.tipo] ?? fila.tipo }} ·
                        {{ fila.resumen?.cliente ?? 'sin cliente' }}
                        <span v-if="fila.resumen?.total" class="cifras">
                            · {{ quetzales(fila.resumen.total) }}
                        </span>
                    </p>
                    <p class="mt-1 text-sm text-red-700">{{ fila.error }}</p>
                    <p class="mt-1 text-xs text-slate-500">
                        Registrado a las
                        {{ new Date(fila.creadoEn).toLocaleTimeString('es-GT', { hour: 'numeric', minute: '2-digit' }) }}
                    </p>

                    <div class="mt-3 flex gap-2">
                        <button
                            type="button"
                            class="flex-1 rounded-lg border border-slate-200 py-2.5 text-sm font-semibold text-agua-900"
                            @click="reintentar(fila)"
                        >
                            Volver a intentar
                        </button>
                        <button
                            type="button"
                            class="flex-1 rounded-lg border border-red-200 py-2.5 text-sm font-semibold text-red-700"
                            @click="descartar(fila)"
                        >
                            Descartar
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <!-- En cola -->
        <section class="rounded-2xl bg-white p-5 shadow-sm">
            <header class="flex items-center justify-between gap-3">
                <h3 class="font-semibold text-agua-950">
                    En espera
                    <span class="font-normal text-slate-500">({{ enCola.length }})</span>
                </h3>
                <button
                    v-if="enCola.length && sincronizacion.enLinea"
                    type="button"
                    :disabled="sincronizacion.sincronizando"
                    class="rounded-lg bg-marca-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                    @click="mandarTodo"
                >
                    {{ sincronizacion.sincronizando ? 'Mandando…' : 'Mandar ahora' }}
                </button>
            </header>

            <p v-if="!enCola.length" class="py-8 text-center text-slate-500">
                Todo lo de hoy ya llegó a la planta.
            </p>

            <ul v-else class="mt-3 divide-y divide-slate-100">
                <li v-for="fila in enCola" :key="fila.uuid" class="flex items-center justify-between gap-3 py-3">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-agua-950">
                            {{ TIPOS[fila.tipo] ?? fila.tipo }} · {{ fila.resumen?.cliente ?? 'sin cliente' }}
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ new Date(fila.creadoEn).toLocaleTimeString('es-GT', { hour: 'numeric', minute: '2-digit' }) }}
                            <template v-if="fila.intentos > 1"> · {{ fila.intentos }} intentos</template>
                        </p>
                    </div>
                    <span v-if="fila.resumen?.total" class="cifras shrink-0 font-semibold text-agua-950">
                        {{ quetzales(fila.resumen.total) }}
                    </span>
                </li>
            </ul>

            <p v-if="!sincronizacion.enLinea && enCola.length" class="mt-3 text-center text-sm text-amber-700">
                Sin señal. Se manda solo en cuanto vuelva.
            </p>
        </section>
    </div>
</template>
