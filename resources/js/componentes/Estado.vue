<script setup>
/**
 * Los tres estados de una pantalla que trae datos: cargando, con error o
 * sin nada que enseñar. Juntos para que se vean igual en todo el sistema.
 */
defineProps({
    cargando: { type: Boolean, default: false },
    error: { type: String, default: '' },
    vacio: { type: Boolean, default: false },
    mensajeVacio: { type: String, default: 'No hay nada que mostrar.' },
    textoCargando: { type: String, default: 'Cargando…' },
})

const emit = defineEmits(['reintentar'])
</script>

<template>
    <p v-if="cargando" class="py-10 text-center text-slate-500">{{ textoCargando }}</p>

    <p v-else-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">
        {{ error }}
        <button type="button" class="ml-2 font-semibold underline" @click="emit('reintentar')">
            Reintentar
        </button>
    </p>

    <div v-else-if="vacio" class="py-12 text-center">
        <p class="text-slate-500">{{ mensajeVacio }}</p>
        <div class="mt-3"><slot name="accion-vacio" /></div>
    </div>

    <slot v-else />
</template>
