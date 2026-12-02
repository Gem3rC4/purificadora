<script setup>
import { useId } from 'vue'

/**
 * Etiqueta, control y error de un campo. Existe para que todos los
 * formularios enseñen los errores del mismo modo y con el mismo espacio.
 */
defineProps({
    etiqueta: { type: String, required: true },
    error: { type: String, default: null },
    ayuda: { type: String, default: null },
    requerido: { type: Boolean, default: false },
})

const id = useId()
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label :for="id" class="text-sm font-medium text-agua-900">
            {{ etiqueta }}
            <span v-if="requerido" class="text-red-600" aria-hidden="true">*</span>
        </label>

        <slot :id="id" :invalido="Boolean(error)" />

        <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
        <p v-else-if="ayuda" class="text-sm text-slate-500">{{ ayuda }}</p>
    </div>
</template>
