<script setup>
import { ref } from 'vue'
import MenuLateral from '../componentes/MenuLateral.vue'

const menuAbierto = ref(false)
</script>

<template>
    <div class="min-h-full">
        <MenuLateral :abierto="menuAbierto" @cerrar="menuAbierto = false" />

        <!-- Barra superior, solo en celular: en pantalla grande el menú va fijo. -->
        <header class="no-imprimir sticky top-0 z-20 flex items-center gap-3 bg-agua-950 px-4 py-3 lg:hidden">
            <button
                type="button"
                aria-label="Abrir el menú"
                class="rounded-lg p-2 text-marca-100 hover:bg-agua-800"
                @click="menuAbierto = true"
            >
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                    <path d="M4 7h16M4 12h16M4 17h16" />
                </svg>
            </button>
            <span class="font-semibold text-white">AquaGestión</span>
        </header>

        <main class="lg:pl-72">
            <div class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8">
                <slot />
            </div>
        </main>
    </div>
</template>
