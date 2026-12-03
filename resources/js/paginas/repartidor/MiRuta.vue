<script setup>
import { computed, onMounted, ref } from 'vue'
import { usarRuta } from '../../almacenes/ruta'
import { usarSincronizacion } from '../../almacenes/sincronizacion'
import { numero, quetzales } from '../../lib/formato'

const ruta = usarRuta()
const sincronizacion = usarSincronizacion()

const buscar = ref('')
const descargando = ref(false)

const clientesOrdenados = computed(() => {
    const termino = buscar.value.trim().toLowerCase()

    return [...ruta.clientes]
        .filter((cliente) => {
            if (!termino) {
                return true
            }

            // Sin tildes: nadie las escribe con una mano en el camión.
            const sinTildes = (texto) =>
                (texto ?? '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')

            return sinTildes(cliente.nombre).includes(sinTildes(termino))
                || (cliente.telefono ?? '').includes(termino)
        })
        .sort((a, b) => (a.orden_en_ruta ?? 999) - (b.orden_en_ruta ?? 999))
})

const siguienteParada = computed(() => clientesOrdenados.value[0] ?? null)

async function descargar() {
    descargando.value = true
    await ruta.descargarElDia()
    descargando.value = false
}

onMounted(() => ruta.iniciar())
</script>

<template>
    <div class="flex flex-col gap-4">
        <p v-if="ruta.cargando" class="py-10 text-center text-slate-500">Abriendo su ruta…</p>

        <!-- Sin jornada: no hay nada que hacer todavía -->
        <section v-else-if="!ruta.hayJornada" class="rounded-2xl bg-white p-6 text-center shadow-sm">
            <p class="font-semibold text-agua-950">Todavía no le han cargado el camión.</p>
            <p class="mt-2 text-sm text-slate-500">
                Cuando en la planta carguen su ruta, aparecerá aquí.
            </p>
            <button
                type="button"
                :disabled="descargando || !sincronizacion.enLinea"
                class="mt-4 rounded-xl bg-marca-600 px-5 py-3 font-semibold text-white disabled:opacity-50"
                @click="descargar"
            >
                {{ descargando ? 'Buscando…' : 'Volver a revisar' }}
            </button>
            <p v-if="!sincronizacion.enLinea" class="mt-2 text-sm text-amber-700">
                Necesita señal para revisar.
            </p>
        </section>

        <template v-else>
            <!-- Aviso de lo que quedó rechazado -->
            <RouterLink
                v-if="sincronizacion.hayProblemas"
                to="/ruta/pendientes"
                class="block rounded-2xl bg-red-50 p-4 ring-1 ring-red-200"
            >
                <p class="font-semibold text-red-900">
                    {{ sincronizacion.rechazados }} registro(s) que el sistema no aceptó
                </p>
                <p class="text-sm text-red-800">Toque para ver qué pasó.</p>
            </RouterLink>

            <!-- Siguiente parada, como en el boceto -->
            <section v-if="siguienteParada && !buscar" class="rounded-2xl bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                    Siguiente parada
                </p>
                <h2 class="mt-1 text-xl font-bold text-agua-950">{{ siguienteParada.nombre }}</h2>
                <p class="text-sm text-slate-600">
                    {{ siguienteParada.direccion ?? 'Sin dirección' }}
                    <template v-if="siguienteParada.referencia">, {{ siguienteParada.referencia }}</template>
                </p>
                <p v-if="siguienteParada.garrafones_prestados > 0" class="mt-1 text-sm text-amber-700">
                    Tiene {{ siguienteParada.garrafones_prestados }} garrafones prestados
                </p>

                <div class="mt-4 flex gap-3">
                    <a
                        v-if="siguienteParada.telefono"
                        :href="`tel:${siguienteParada.telefono}`"
                        class="flex-1 rounded-xl border border-slate-200 py-3 text-center font-semibold text-agua-900"
                    >
                        Llamar
                    </a>
                    <a
                        v-if="siguienteParada.direccion"
                        :href="`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(
                            [siguienteParada.direccion, siguienteParada.municipio].filter(Boolean).join(', '),
                        )}`"
                        target="_blank"
                        rel="noopener"
                        class="flex-1 rounded-xl border border-slate-200 py-3 text-center font-semibold text-agua-900"
                    >
                        Cómo llegar
                    </a>
                </div>

                <RouterLink
                    :to="`/ruta/entrega/${siguienteParada.id}`"
                    class="mt-3 block rounded-xl bg-marca-600 py-4 text-center text-lg font-semibold text-white"
                >
                    Registrar entrega
                </RouterLink>
            </section>

            <!-- Los demás clientes de la ruta -->
            <section class="rounded-2xl bg-white p-4 shadow-sm">
                <input
                    v-model="buscar"
                    type="search"
                    placeholder="Buscar cliente…"
                    aria-label="Buscar cliente"
                    class="w-full rounded-xl border border-slate-300 px-4 py-3 text-base focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                >

                <p v-if="!clientesOrdenados.length" class="py-8 text-center text-slate-500">
                    Ningún cliente con ese nombre.
                </p>

                <ul v-else class="mt-2 divide-y divide-slate-100">
                    <li v-for="cliente in clientesOrdenados" :key="cliente.id">
                        <RouterLink
                            :to="`/ruta/entrega/${cliente.id}`"
                            class="flex items-center justify-between gap-3 py-3.5"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-agua-950">{{ cliente.nombre }}</p>
                                <p class="truncate text-sm text-slate-500">
                                    {{ cliente.direccion ?? 'Sin dirección' }}
                                </p>
                                <p
                                    v-if="Number(cliente.credito.saldo) > 0 || cliente.garrafones_prestados > 0"
                                    class="truncate text-xs"
                                >
                                    <span v-if="Number(cliente.credito.saldo) > 0" class="text-amber-700">
                                        debe {{ quetzales(cliente.credito.saldo) }}
                                    </span>
                                    <span v-if="cliente.garrafones_prestados > 0" class="text-slate-500">
                                        · {{ cliente.garrafones_prestados }} garrafones
                                    </span>
                                </p>
                            </div>
                            <span class="shrink-0 text-marca-600" aria-hidden="true">›</span>
                        </RouterLink>
                    </li>
                </ul>
            </section>

            <p class="pb-2 text-center text-xs text-slate-400">
                {{ numero(ruta.clientes.length) }} clientes en la ruta ·
                descargado
                {{ ruta.descargadoEn
                    ? new Date(ruta.descargadoEn).toLocaleTimeString('es-GT', { hour: 'numeric', minute: '2-digit' })
                    : 'nunca' }}
                <button
                    v-if="sincronizacion.enLinea"
                    type="button"
                    class="font-semibold text-marca-600 underline"
                    @click="descargar"
                >
                    actualizar
                </button>
            </p>
        </template>
    </div>
</template>
