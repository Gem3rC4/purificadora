<script setup>
/**
 * Un número grande con su contexto debajo. Es un dato para leer de un
 * vistazo, no una gráfica: el detalle se ve entrando al módulo.
 */
defineProps({
    titulo: { type: String, required: true },
    valor: { type: String, required: true },
    nota: { type: String, default: null },
    // normal | bien | atencion
    tono: { type: String, default: 'normal' },
})

const TONOS = {
    normal: 'text-slate-500',
    bien: 'text-emerald-600',
    atencion: 'text-amber-700',
}
</script>

<template>
    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
        <p class="text-sm font-medium text-slate-500">{{ titulo }}</p>
        <p class="cifras mt-2 text-3xl font-bold text-agua-950">{{ valor }}</p>
        <p v-if="nota" class="mt-2 text-sm" :class="TONOS[tono]">{{ nota }}</p>
    </div>
</template>
