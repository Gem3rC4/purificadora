<script setup>
defineProps({
    clase: { type: String, default: 'size-5' },
})
</script>

<template>
    <svg :class="clase" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <path
            d="M12 2.6c-.3-.4-.9-.4-1.2 0C9.1 4.8 5 10.3 5 14a7 7 0 0 0 14 0c0-3.7-4.1-9.2-5.8-11.4ZM12 19a5 5 0 0 1-5-5c0-2.3 2.6-6.3 5-9.4 2.4 3.1 5 7.1 5 9.4a5 5 0 0 1-5 5Z"
        />
        <path d="M12 16.5a2.5 2.5 0 0 1-2.5-2.5.75.75 0 0 1 1.5 0 1 1 0 0 0 1 1 .75.75 0 0 1 0 1.5Z" />
    </svg>
</template>
