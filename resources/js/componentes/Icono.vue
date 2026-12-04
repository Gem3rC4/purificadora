<script setup>
/**
 * Los pocos íconos que usa el menú y las tarjetas, dibujados a mano para
 * no cargar una librería entera por diez figuras.
 */
defineProps({
    nombre: { type: String, required: true },
    clase: { type: String, default: 'size-5' },
})

const TRAZOS = {
    casa: 'M3 10.5 12 3l9 7.5M5.25 9.75V20h13.5V9.75M9.75 20v-5.5h4.5V20',
    recibo: 'M6 3h12v18l-2.5-1.5L13 21l-2.5-1.5L8 21l-2-1.5V3Zm3 5h6M9 12h6',
    lista: 'M8 4h8a1 1 0 0 1 1 1v15l-5-2.5L7 20V5a1 1 0 0 1 1-1Zm2 5h4',
    camion: 'M3 7h11v9H3V7Zm11 3h4l3 3v3h-7v-6ZM7.5 19a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Zm10 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Z',
    personas: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm0 0c-3 0-5.5 2-5.5 4.5V20h11v-4.5C14.5 13 12 11 9 11Zm7.5-7a3 3 0 0 1 0 6m1.5 2c2 .8 3.5 2.5 3.5 4.5V20h-4',
    gota: 'M12 3.5c2 2.6 6 7.6 6 10.5a6 6 0 0 1-12 0c0-2.9 4-7.9 6-10.5Z',
    cartera: 'M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8Zm0 3h18M16 15h2',
    credencial: 'M4 5h16v14H4V5Zm4 4.5a2 2 0 1 0 4 0 2 2 0 0 0-4 0ZM6.5 16c.6-1.8 2-2.8 3.5-2.8s2.9 1 3.5 2.8M15 9.5h3M15 13h3',
    dinero: 'M12 3v18M8 7.5h5.5a2.5 2.5 0 0 1 0 5h-3a2.5 2.5 0 0 0 0 5H16',
    llave: 'm14 7 5 5-2 2-1.5-1.5-2 2L12 13l-6 6-2-2 6-6-1.5-1.5 2-2L12 9l2-2Z',
    grafica: 'M4 20V10m5 10V4m5 16v-7m5 7V8',
    ajustes: 'M4 7h10M18 7h2M4 12h2M10 12h10M4 17h8M16 17h4M14 5v4M6 10v4M12 15v4',
    campana: 'M12 4a5 5 0 0 1 5 5v3l1.5 3h-13L7 12V9a5 5 0 0 1 5-5Zm-2 14a2 2 0 0 0 4 0',
    lupa: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Zm5-2 4 4',
    mas: 'M12 5v14M5 12h14',
    caja: 'M3 7.5 12 4l9 3.5v9L12 20l-9-3.5v-9Zm0 0 9 3.5m0 0 9-3.5m-9 3.5V20',
    'caja-fuerte': 'M4 5h16v14H4V5Zm10.5 7a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0ZM12 9.5V12M17 9v6',
    salir: 'M9 5H5v14h4M14 8l4 4-4 4M18 12H9',
}
</script>

<template>
    <svg
        :class="clase"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.7"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <path :d="TRAZOS[nombre]" />
    </svg>
</template>
