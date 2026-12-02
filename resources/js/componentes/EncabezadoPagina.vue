<script setup>
defineProps({
    titulo: { type: String, required: true },
    descripcion: { type: String, default: null },
    volverA: { type: [String, Object], default: null },
})
</script>

<template>
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <RouterLink
                v-if="volverA"
                :to="volverA"
                class="mb-1 inline-flex items-center gap-1 text-sm font-medium text-marca-600 hover:text-marca-700"
            >
                <span aria-hidden="true">←</span> Volver
            </RouterLink>
            <h1 class="text-2xl font-bold text-agua-950 sm:text-3xl">{{ titulo }}</h1>
            <p v-if="descripcion" class="mt-1 text-slate-500">{{ descripcion }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <slot name="acciones" />
        </div>
    </header>
</template>
