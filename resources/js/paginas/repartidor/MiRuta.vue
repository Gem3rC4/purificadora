<script setup>
import { computed, onMounted, ref } from 'vue'
import { usarRuta } from '../../almacenes/ruta'
import { usarSincronizacion } from '../../almacenes/sincronizacion'
import { RESULTADOS } from '../../lib/baseLocal'
import { enlaceDeMapa } from '../../lib/ubicacion'
import { numero, plural, quetzales } from '../../lib/formato'

const ruta = usarRuta()
const sincronizacion = usarSincronizacion()

const buscar = ref('')
const descargando = ref(false)
const verHechas = ref(false)

/** Lo que se le enseña al repartidor de cada parada ya resuelta. */
const COMO_QUEDO = {
    [RESULTADOS.VISITADO]: { texto: 'Ya se le pasó', clase: 'text-emerald-700' },
    [RESULTADOS.NO_ESTABA]: { texto: 'No estaba', clase: 'text-slate-500' },
    [RESULTADOS.NO_QUISO]: { texto: 'No quiso hoy', clase: 'text-slate-500' },
    [RESULTADOS.OTRO]: { texto: 'Otro', clase: 'text-slate-500' },
}

/** Los motivos que se pueden marcar a mano, con el dedo, en la calle. */
const MOTIVOS = [
    { resultado: RESULTADOS.NO_ESTABA, texto: 'No estaba' },
    { resultado: RESULTADOS.NO_QUISO, texto: 'No quiso hoy' },
    { resultado: RESULTADOS.VISITADO, texto: 'Le pasé, sin venta' },
    { resultado: RESULTADOS.OTRO, texto: 'Otra cosa…' },
]

// Sin tildes: nadie las escribe con una mano en el camión.
const sinTildes = (texto) =>
    (texto ?? '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')

function coincide(cliente) {
    const termino = buscar.value.trim().toLowerCase()

    if (! termino) {
        return true
    }

    return sinTildes(cliente.nombre).includes(sinTildes(termino))
        || (cliente.telefono ?? '').includes(termino)
}

const porOrden = (lista) =>
    [...lista].sort((a, b) => (a.orden_en_ruta ?? 999) - (b.orden_en_ruta ?? 999))

/** Las casas que todavía faltan, en el orden en que se recorre la ruta. */
const pendientes = computed(() => porOrden(ruta.paradasPendientes.filter(coincide)))

const hechas = computed(() => porOrden(ruta.paradasHechas.filter(coincide)))

const siguienteParada = computed(() => pendientes.value[0] ?? null)

const avance = computed(() => ruta.avance)

const porcentaje = computed(() =>
    avance.value.total ? Math.round((avance.value.hechas / avance.value.total) * 100) : 0,
)

async function descargar() {
    descargando.value = true
    await ruta.descargarElDia()
    descargando.value = false
}

/*
 * Marcar una casa que no terminó en venta.
 *
 * Se abre una hoja con los motivos en vez de poner tres botones en cada
 * fila: en un celular, dentro del camión, lo que no se toca con el
 * pulgar no se usa.
 */
const marcando = ref(null)
const nota = ref('')
const guardando = ref(false)

function abrirMotivos(cliente) {
    marcando.value = cliente
    nota.value = ''
}

function cerrarMotivos() {
    marcando.value = null
    nota.value = ''
}

async function marcar(resultado) {
    if (resultado === RESULTADOS.OTRO && ! nota.value.trim()) {
        return
    }

    guardando.value = true

    try {
        await ruta.anotarVisita({
            cliente: marcando.value,
            resultado,
            nota: nota.value.trim(),
        })

        cerrarMotivos()
    } finally {
        guardando.value = false
    }
}

/** Se tocó por error, o al final sí se le vendió. */
async function deshacer(cliente) {
    await ruta.borrarVisita(cliente.id)
}

function comoQuedo(cliente) {
    return COMO_QUEDO[ruta.visitas[cliente.id]?.resultado] ?? COMO_QUEDO[RESULTADOS.OTRO]
}

/** La venta cierra la parada sola: esa no se deshace desde aquí. */
function vinoDeUnaVenta(cliente) {
    return Boolean(ruta.visitas[cliente.id]?.por_venta)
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

            <!-- Por dónde va el día -->
            <section class="rounded-2xl bg-white p-4 shadow-sm">
                <div class="flex items-baseline justify-between gap-3">
                    <p class="font-semibold text-agua-950">
                        {{ numero(avance.hechas) }} de {{ numero(avance.total) }} paradas
                    </p>
                    <p class="text-sm text-slate-500">
                        {{ numero(avance.total - avance.hechas) }} por pasar
                    </p>
                </div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100">
                    <div
                        class="h-full rounded-full bg-marca-500 transition-all"
                        :style="{ width: `${porcentaje}%` }"
                    />
                </div>
            </section>

            <!-- Siguiente parada -->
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
                    Tiene {{ plural(siguienteParada.garrafones_prestados, 'garrafón', 'garrafones') }} sin devolver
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
                        v-if="enlaceDeMapa(siguienteParada)"
                        :href="enlaceDeMapa(siguienteParada)"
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

                <button
                    type="button"
                    class="mt-2 w-full rounded-xl border border-slate-200 py-3 font-semibold text-slate-600"
                    @click="abrirMotivos(siguienteParada)"
                >
                    No se le pudo pasar
                </button>
            </section>

            <!-- Todo lo que falta -->
            <section class="rounded-2xl bg-white p-4 shadow-sm">
                <input
                    v-model="buscar"
                    type="search"
                    placeholder="Buscar cliente…"
                    aria-label="Buscar cliente"
                    class="w-full rounded-xl border border-slate-300 px-4 py-3 text-base focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                >

                <p v-if="!pendientes.length && !hechas.length" class="py-8 text-center text-slate-500">
                    Ningún cliente con ese nombre.
                </p>

                <p v-else-if="!pendientes.length" class="py-8 text-center font-semibold text-emerald-700">
                    Ya pasó por todas las casas de la ruta.
                </p>

                <ul v-else class="mt-2 divide-y divide-slate-100">
                    <li v-for="cliente in pendientes" :key="cliente.id" class="flex items-center gap-2">
                        <RouterLink
                            :to="`/ruta/entrega/${cliente.id}`"
                            class="flex min-w-0 flex-1 items-center justify-between gap-3 py-3.5"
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
                                        · {{ plural(cliente.garrafones_prestados, 'garrafón', 'garrafones') }}
                                    </span>
                                </p>
                            </div>
                            <span class="shrink-0 text-marca-600" aria-hidden="true">›</span>
                        </RouterLink>

                        <button
                            type="button"
                            class="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600"
                            :aria-label="`Marcar qué pasó con ${cliente.nombre}`"
                            @click="abrirMotivos(cliente)"
                        >
                            Marcar
                        </button>
                    </li>
                </ul>
            </section>

            <!-- Lo que ya está resuelto, guardado para no estorbar -->
            <section v-if="hechas.length" class="rounded-2xl bg-white p-4 shadow-sm">
                <button
                    type="button"
                    class="flex w-full items-center justify-between gap-3 text-left"
                    @click="verHechas = !verHechas"
                >
                    <span class="font-semibold text-agua-950">
                        Ya pasados ({{ numero(hechas.length) }})
                    </span>
                    <span class="text-marca-600" aria-hidden="true">{{ verHechas ? '▴' : '▾' }}</span>
                </button>

                <ul v-if="verHechas" class="mt-2 divide-y divide-slate-100">
                    <li
                        v-for="cliente in hechas"
                        :key="cliente.id"
                        class="flex items-center justify-between gap-3 py-3"
                    >
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-agua-950">{{ cliente.nombre }}</p>
                            <p class="truncate text-sm" :class="comoQuedo(cliente).clase">
                                {{ comoQuedo(cliente).texto }}
                                <template v-if="ruta.visitas[cliente.id]?.nota">
                                    · {{ ruta.visitas[cliente.id].nota }}
                                </template>
                            </p>
                        </div>

                        <RouterLink
                            v-if="vinoDeUnaVenta(cliente)"
                            :to="`/ruta/entrega/${cliente.id}`"
                            class="shrink-0 text-sm font-semibold text-marca-600"
                        >
                            Abrir
                        </RouterLink>
                        <button
                            v-else
                            type="button"
                            class="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600"
                            @click="deshacer(cliente)"
                        >
                            Deshacer
                        </button>
                    </li>
                </ul>
            </section>

            <p class="pb-2 text-center text-xs text-slate-400">
                {{ plural(ruta.clientes.length, 'cliente') }} en la ruta ·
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

        <!-- Qué pasó en esa casa -->
        <div
            v-if="marcando"
            class="fixed inset-0 z-50 flex items-end bg-black/40"
            @click.self="cerrarMotivos"
        >
            <div class="w-full rounded-t-3xl bg-white p-5 pb-8">
                <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                    Qué pasó
                </p>
                <h2 class="mt-1 mb-4 text-lg font-bold text-agua-950">{{ marcando.nombre }}</h2>

                <label class="mb-4 block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">
                        Nota (obligatoria si escoge «Otra cosa»)
                    </span>
                    <input
                        v-model="nota"
                        type="text"
                        maxlength="255"
                        placeholder="Se cambió de casa, estaba de viaje…"
                        class="w-full rounded-xl border border-slate-300 px-4 py-3 text-base focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </label>

                <div class="flex flex-col gap-2">
                    <button
                        v-for="motivo in MOTIVOS"
                        :key="motivo.resultado"
                        type="button"
                        :disabled="guardando || (motivo.resultado === RESULTADOS.OTRO && !nota.trim())"
                        class="rounded-xl border border-slate-200 py-3.5 text-base font-semibold text-agua-900 disabled:opacity-40"
                        @click="marcar(motivo.resultado)"
                    >
                        {{ motivo.texto }}
                    </button>
                </div>

                <button
                    type="button"
                    class="mt-3 w-full py-3 font-semibold text-slate-500"
                    @click="cerrarMotivos"
                >
                    Cancelar
                </button>
            </div>
        </div>
    </div>
</template>
