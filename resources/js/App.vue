<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import LayoutPrincipal from './layouts/LayoutPrincipal.vue'
import LayoutRepartidor from './layouts/LayoutRepartidor.vue'

const route = useRoute()

// Tres formas de dibujar: el login solo, la app del celular, y el panel
// de oficina con su menú lateral.
const esDelCelular = computed(() => route.meta.repartidor === true)
const conMenu = computed(() => !route.meta.publica && !esDelCelular.value)
</script>

<template>
    <LayoutRepartidor v-if="esDelCelular">
        <RouterView />
    </LayoutRepartidor>

    <LayoutPrincipal v-else-if="conMenu">
        <RouterView />
    </LayoutPrincipal>

    <RouterView v-else />
</template>
