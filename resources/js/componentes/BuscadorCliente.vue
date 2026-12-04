<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { api } from '../lib/api'
import { plural, quetzales } from '../lib/formato'
import Icono from './Icono.vue'

/**
 * Busca un cliente escribiendo. Enseña su saldo y sus garrafones en la
 * misma lista, porque son los dos datos que deciden si se le fía o no.
 */
const props = defineProps({
    seleccionado: { type: Object, default: null },
    etiquetaVacia: { type: String, default: 'Mostrador (público general)' },
})

const emit = defineEmits(['elegir'])

const contenedor = ref(null)
const termino = ref('')
const resultados = ref([])
const buscando = ref(false)
const abierto = ref(false)

let temporizador = null

watch(termino, (valor) => {
    clearTimeout(temporizador)

    if (valor.trim().length < 2) {
        resultados.value = []

        return
    }

    temporizador = setTimeout(async () => {
        buscando.value = true

        try {
            const { data } = await api.get('/clientes', {
                params: { buscar: valor, por_pagina: 8 },
            })
            resultados.value = data.data
        } catch {
            resultados.value = []
        } finally {
            buscando.value = false
        }
    }, 300)
})

function elegir(cliente) {
    emit('elegir', cliente)
    termino.value = ''
    resultados.value = []
    abierto.value = false
}

function quitar() {
    emit('elegir', null)
    abierto.value = false
}

/**
 * La lista se cierra al tocar fuera. Sin esto quedaba flotando encima de
 * los botones de producto hasta elegir a alguien o recargar.
 */
function cerrarSiEsFuera(evento) {
    if (contenedor.value && ! contenedor.value.contains(evento.target)) {
        abierto.value = false
    }
}

onMounted(() => document.addEventListener('mousedown', cerrarSiEsFuera))
onBeforeUnmount(() => document.removeEventListener('mousedown', cerrarSiEsFuera))
</script>

<template>
    <div ref="contenedor">
        <!-- Cliente ya elegido -->
        <div
            v-if="props.seleccionado"
            class="flex items-center justify-between gap-3 rounded-lg border border-marca-200 bg-marca-50 px-3 py-2.5"
        >
            <div class="min-w-0">
                <p class="truncate font-semibold text-agua-950">{{ props.seleccionado.nombre }}</p>
                <p class="truncate text-sm text-slate-600">
                    <template v-if="Number(props.seleccionado.credito.saldo) > 0">
                        Debe {{ quetzales(props.seleccionado.credito.saldo) }} ·
                    </template>
                    <template v-if="props.seleccionado.credito.permite">
                        Puede fiársele {{ quetzales(props.seleccionado.credito.disponible) }}
                    </template>
                    <template v-else>Sin crédito autorizado</template>
                    <template v-if="props.seleccionado.garrafones_prestados > 0">
                        · {{ plural(props.seleccionado.garrafones_prestados, 'garrafón', 'garrafones') }} sin devolver
                    </template>
                </p>
            </div>
            <button
                type="button"
                class="shrink-0 text-sm font-medium text-marca-700 hover:underline"
                @click="quitar"
            >
                Quitar
            </button>
        </div>

        <!-- Buscador -->
        <div v-else class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                <Icono nombre="lupa" />
            </span>
            <input
                v-model="termino"
                type="search"
                :placeholder="`Buscar cliente… o dejar en blanco para ${etiquetaVacia.toLowerCase()}`"
                aria-label="Buscar cliente"
                class="w-full rounded-lg border border-slate-300 py-2.5 pr-3 pl-10 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                @focus="abierto = true"
                @keydown.escape="abierto = false"
            >

            <ul
                v-if="abierto && (resultados.length || buscando || termino.trim().length >= 2)"
                class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg"
            >
                <li v-if="buscando" class="px-3 py-3 text-sm text-slate-500">Buscando…</li>

                <li v-else-if="!resultados.length" class="px-3 py-3 text-sm text-slate-500">
                    Ningún cliente con ese nombre.
                </li>

                <li v-for="cliente in resultados" :key="cliente.id">
                    <button
                        type="button"
                        class="w-full px-3 py-2.5 text-left transition hover:bg-marca-50"
                        @click="elegir(cliente)"
                    >
                        <span class="block font-medium text-agua-950">{{ cliente.nombre }}</span>
                        <span class="block text-sm text-slate-500">
                            {{ cliente.direccion ?? 'Sin dirección' }}
                            <template v-if="Number(cliente.credito.saldo) > 0">
                                · debe {{ quetzales(cliente.credito.saldo) }}
                            </template>
                        </span>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
