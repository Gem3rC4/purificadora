<script setup>
defineProps({
    titulo: { type: String, default: 'En construcción' },
})
</script>

<template>
    <div class="flex min-h-[60vh] flex-col items-center justify-center gap-3 text-center">
        <h1 class="text-2xl font-bold text-agua-950">{{ titulo }}</h1>
        <p class="max-w-md text-slate-500">
            Esta parte todavía no tiene pantalla. El sistema ya guarda y calcula
            todo lo de este módulo; falta dibujarlo.
        </p>
        <RouterLink
            to="/"
            class="mt-2 rounded-lg bg-marca-600 px-4 py-2.5 font-semibold text-white transition hover:bg-marca-700"
        >
            Volver al inicio
        </RouterLink>
    </div>
</template>
