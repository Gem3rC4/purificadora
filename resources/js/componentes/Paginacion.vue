<script setup>
import { numero } from '../lib/formato'

defineProps({
    pagina: { type: Number, required: true },
    ultimaPagina: { type: Number, required: true },
    total: { type: Number, required: true },
    nombre: { type: String, default: 'registros' },
})

const emit = defineEmits(['ir'])
</script>

<template>
    <nav
        v-if="total > 0"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4"
        aria-label="Paginación"
    >
        <p class="text-sm text-slate-500">
            {{ numero(total) }} {{ nombre }}
            <span v-if="ultimaPagina > 1"> · página {{ pagina }} de {{ ultimaPagina }}</span>
        </p>

        <div v-if="ultimaPagina > 1" class="flex gap-2">
            <button
                type="button"
                :disabled="pagina <= 1"
                class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-agua-900 transition hover:border-marca-300 disabled:opacity-40 disabled:hover:border-slate-200"
                @click="emit('ir', pagina - 1)"
            >
                Anterior
            </button>
            <button
                type="button"
                :disabled="pagina >= ultimaPagina"
                class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-agua-900 transition hover:border-marca-300 disabled:opacity-40 disabled:hover:border-slate-200"
                @click="emit('ir', pagina + 1)"
            >
                Siguiente
            </button>
        </div>
    </nav>
</template>
