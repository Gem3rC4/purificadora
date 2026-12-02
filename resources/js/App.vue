<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import LayoutPrincipal from './layouts/LayoutPrincipal.vue'

const route = useRoute()

// El login se dibuja solo; el resto va dentro del menú lateral.
const conMenu = computed(() => !route.meta.publica)
</script>

<template>
    <LayoutPrincipal v-if="conMenu">
        <RouterView />
    </LayoutPrincipal>

    <RouterView v-else />
</template>
