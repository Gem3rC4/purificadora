<script setup>
import { computed } from 'vue'
import { quetzales, quetzalesCorto } from '../lib/formato'

/**
 * Ventas de los últimos siete días.
 *
 * Una sola serie, así que no lleva leyenda: el título ya dice qué es.
 * Tampoco lleva eje vertical, porque cada barra trae su cifra encima;
 * poner las dos cosas sería repetir el mismo dato.
 */
const props = defineProps({
    dias: { type: Array, required: true },
})

const total = computed(() => props.dias.reduce((suma, dia) => suma + Number(dia.total), 0))

const maximo = computed(() => Math.max(...props.dias.map((dia) => Number(dia.total)), 1))

function altura(dia) {
    // Un mínimo visible para que un día flojo no desaparezca del todo.
    return `${Math.max((Number(dia.total) / maximo.value) * 100, 2)}%`
}
</script>

<template>
    <section class="flex min-w-0 flex-col rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
        <header class="mb-6 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-lg font-semibold text-agua-950">Ventas de los últimos 7 días</h2>
            <p class="cifras text-sm text-slate-500">Total: {{ quetzales(total) }}</p>
        </header>

        <div class="flex min-h-56 flex-1 items-end gap-2">
            <div
                v-for="(dia, indice) in dias"
                :key="dia.fecha"
                class="group flex h-full flex-1 flex-col items-center justify-end gap-2"
            >
                <p
                    class="cifras text-xs font-medium"
                    :class="indice === dias.length - 1 ? 'text-agua-950' : 'text-slate-500'"
                >
                    {{ quetzalesCorto(dia.total).replace('Q ', '') }}
                </p>

                <div
                    class="w-full rounded-t-[4px] transition-colors"
                    :class="indice === dias.length - 1
                        ? 'bg-marca-600 group-hover:bg-marca-700'
                        : 'bg-marca-200 group-hover:bg-marca-300'"
                    :style="{ height: altura(dia) }"
                    :title="`${dia.dia}: ${quetzales(dia.total)}`"
                />
            </div>
        </div>

        <div class="mt-3 flex gap-2 border-t border-slate-100 pt-3">
            <p
                v-for="(dia, indice) in dias"
                :key="dia.fecha"
                class="flex-1 text-center text-xs capitalize"
                :class="indice === dias.length - 1 ? 'font-semibold text-agua-950' : 'text-slate-500'"
            >
                {{ indice === dias.length - 1 ? 'Hoy' : dia.dia.replace('.', '') }}
            </p>
        </div>
    </section>
</template>
