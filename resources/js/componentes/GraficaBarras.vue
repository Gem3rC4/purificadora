<script setup>
import { computed } from 'vue'
import { quetzales } from '../lib/formato'

/**
 * Barras horizontales de una sola serie.
 *
 * Sin leyenda, porque hay una sola cosa medida y el título ya la nombra;
 * sin eje, porque cada barra lleva su cifra al lado. La etiqueta va a la
 * izquierda y en texto normal: el color de la barra no significa nada
 * más que «esto es lo medido».
 */
const props = defineProps({
    // [{ etiqueta, valor, nota? }]
    filas: { type: Array, required: true },
    formato: { type: Function, default: quetzales },
})

const maximo = computed(() => Math.max(...props.filas.map((fila) => Number(fila.valor)), 1))

function ancho(fila) {
    return `${Math.max((Number(fila.valor) / maximo.value) * 100, 1)}%`
}
</script>

<template>
    <ul class="flex flex-col gap-2.5">
        <li v-for="fila in filas" :key="fila.etiqueta" class="grid grid-cols-[minmax(7rem,14rem)_1fr_auto] items-center gap-3">
            <span class="truncate text-sm text-slate-700" :title="fila.etiqueta">{{ fila.etiqueta }}</span>

            <span class="h-5 rounded-[4px] bg-slate-100">
                <span class="block h-full rounded-[4px] bg-marca-500" :style="{ width: ancho(fila) }" />
            </span>

            <span class="cifras text-right text-sm font-semibold text-agua-950">
                {{ formato(fila.valor) }}
                <span v-if="fila.nota" class="block text-xs font-normal text-slate-500">{{ fila.nota }}</span>
            </span>
        </li>
    </ul>
</template>
