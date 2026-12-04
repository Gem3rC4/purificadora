<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { usarRuta } from '../../almacenes/ruta'
import { usarSincronizacion } from '../../almacenes/sincronizacion'
import { plural, quetzales } from '../../lib/formato'

/**
 * El regreso al final del día. A diferencia de las entregas, esto sí
 * necesita señal: el cuadre se arma con todo lo que el servidor ya
 * recibió, así que primero tiene que estar todo mandado.
 */
const ruta = usarRuta()
const sincronizacion = usarSincronizacion()

const DENOMINACIONES = [200, 100, 50, 20, 10, 5, 1]

const regreso = reactive({})
const conteo = reactive({})
const guardando = ref(false)
const error = ref('')
const listo = ref(false)

onMounted(async () => {
    if (!ruta.jornada) {
        await ruta.cargarDeLocal()
    }

    // Lo que se descargó en la mañana decía «debe entregar Q0»: hay que
    // pedir la jornada de ahora o el faltante saldría disparatado.
    await ruta.refrescarLaJornada()

    for (const linea of ruta.jornada?.carga ?? []) {
        regreso[linea.producto_id] = ''
    }
})

const totalContado = computed(() =>
    DENOMINACIONES.reduce((suma, valor) => suma + valor * Number(conteo[valor] || 0), 0),
)

const debeEntregar = computed(() => Number(ruta.jornada?.dinero.debe_entregar ?? 0))

const diferencia = computed(() => debeEntregar.value - totalContado.value)

const puedeCerrar = computed(() => sincronizacion.enLinea && !sincronizacion.pendientes)

/*
 * Las casas que quedaron sin pasar.
 *
 * Es el último momento en que todavía puede devolverse: una vez que
 * entrega el efectivo, el día se cerró y lo que no se visitó ya no se
 * visita. No se le impide cerrar —a veces de verdad no se puede—, pero
 * tiene que verlo antes de contar el dinero.
 */
const sinPasar = computed(() => ruta.avance.total - ruta.avance.hechas)

async function enviar() {
    guardando.value = true
    error.value = ''

    try {
        const { data } = await api.put(`/jornadas/${ruta.jornada.id}/regreso`, {
            regreso: Object.entries(regreso).map(([productoId, cantidad]) => ({
                producto_id: Number(productoId),
                cantidad: Number(cantidad || 0),
            })),
            conteo: DENOMINACIONES.filter((valor) => Number(conteo[valor]) > 0).map((valor) => ({
                denominacion: valor,
                cantidad: Number(conteo[valor]),
            })),
        })

        ruta.jornada = data.data
        listo.value = true
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo registrar el regreso.')
    } finally {
        guardando.value = false
    }
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <section v-if="listo" class="rounded-2xl bg-emerald-50 p-6 text-center ring-1 ring-emerald-200">
            <p class="text-2xl font-bold text-emerald-900">Regreso registrado</p>
            <p class="mt-2 text-emerald-800">
                Entregó {{ quetzales(totalContado) }}.
                <template v-if="Math.abs(diferencia) >= 0.01">
                    {{ diferencia > 0 ? `Faltan ${quetzales(diferencia)}.` : `Sobran ${quetzales(-diferencia)}.` }}
                </template>
            </p>
            <p class="mt-2 text-sm text-emerald-700">
                En la planta terminan de cerrar la ruta.
            </p>
        </section>

        <template v-else-if="!ruta.jornada">
            <p class="py-10 text-center text-slate-500">No hay ruta abierta.</p>
        </template>

        <template v-else>
            <h2 class="text-xl font-bold text-agua-950">Cierre del día</h2>

            <!-- Primero hay que haber mandado todo lo de la calle -->
            <section
                v-if="!puedeCerrar"
                class="rounded-2xl p-5 shadow-sm"
                :class="sincronizacion.enLinea ? 'bg-amber-50 ring-1 ring-amber-200' : 'bg-white'"
            >
                <p class="font-semibold text-agua-950">
                    {{ sincronizacion.enLinea
                        ? `${plural(sincronizacion.pendientes, 'registro')} por mandar`
                        : 'Sin señal' }}
                </p>
                <p class="mt-1 text-sm text-slate-600">
                    El cuadre se arma con lo que ya recibió la planta. Busque señal y espere a que
                    diga «Todo enviado» antes de contar el efectivo.
                </p>
                <button
                    v-if="sincronizacion.enLinea"
                    type="button"
                    class="mt-3 rounded-xl bg-marca-600 px-5 py-3 font-semibold text-white"
                    @click="sincronizacion.enviar()"
                >
                    Mandar ahora
                </button>
            </section>

            <template v-else>
                <!-- Las casas que faltan, mientras todavía se puede volver -->
                <RouterLink
                    v-if="sinPasar > 0"
                    to="/ruta"
                    class="block rounded-2xl bg-amber-50 p-5 ring-1 ring-amber-200"
                >
                    <p class="font-semibold text-amber-900">
                        Le {{ sinPasar === 1 ? 'falta' : 'faltan' }}
                        {{ plural(sinPasar, 'casa') }} por pasar
                    </p>
                    <p class="mt-1 text-sm text-amber-800">
                        Si ya no va a volver, márquelas antes de cerrar para que en la planta sepan
                        qué pasó. Toque aquí para verlas.
                    </p>
                </RouterLink>

                <!-- Lo que trae de vuelta -->
                <section class="rounded-2xl bg-white p-5 shadow-sm">
                    <h3 class="mb-3 font-semibold text-agua-950">¿Qué trae de vuelta?</h3>

                    <ul class="flex flex-col gap-3">
                        <li
                            v-for="linea in ruta.jornada.carga"
                            :key="linea.producto_id"
                            class="flex items-center justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium text-agua-950">{{ linea.producto }}</p>
                                <p class="text-sm text-slate-500">A lo sumo {{ linea.esperada }}</p>
                            </div>
                            <input
                                v-model="regreso[linea.producto_id]"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                :max="linea.esperada"
                                placeholder="0"
                                :aria-label="`${linea.producto} de vuelta`"
                                class="w-20 shrink-0 rounded-xl border border-slate-300 py-2.5 text-center text-xl font-bold focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                        </li>
                    </ul>
                </section>

                <!-- El efectivo -->
                <section class="rounded-2xl bg-white p-5 shadow-sm">
                    <h3 class="mb-1 font-semibold text-agua-950">Cuente el efectivo</h3>
                    <p class="mb-3 text-sm text-slate-500">
                        Debe entregar {{ quetzales(debeEntregar) }}
                    </p>

                    <ul class="flex flex-col gap-2">
                        <li v-for="valor in DENOMINACIONES" :key="valor" class="flex items-center gap-3">
                            <span class="cifras w-16 font-medium text-slate-700">{{ quetzales(valor) }}</span>
                            <input
                                v-model="conteo[valor]"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                placeholder="0"
                                :aria-label="`Billetes de ${valor}`"
                                class="w-20 rounded-xl border border-slate-300 py-2 text-center text-lg font-bold focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                            >
                            <span class="cifras flex-1 text-right text-slate-600">
                                {{ Number(conteo[valor]) > 0 ? quetzales(valor * Number(conteo[valor])) : '—' }}
                            </span>
                        </li>
                    </ul>

                    <div class="mt-4 flex items-baseline justify-between gap-3 border-t border-slate-100 pt-4">
                        <span class="font-semibold text-agua-950">Lleva contado</span>
                        <span class="cifras text-2xl font-bold text-agua-950">{{ quetzales(totalContado) }}</span>
                    </div>

                    <p
                        v-if="totalContado > 0"
                        class="mt-3 rounded-xl px-3 py-3 text-center font-semibold"
                        :class="Math.abs(diferencia) < 0.01
                            ? 'bg-emerald-50 text-emerald-800'
                            : 'bg-amber-50 text-amber-900'"
                    >
                        <template v-if="Math.abs(diferencia) < 0.01">Cuadra</template>
                        <template v-else-if="diferencia > 0">Faltan {{ quetzales(diferencia) }}</template>
                        <template v-else>Sobran {{ quetzales(-diferencia) }}</template>
                    </p>
                </section>

                <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">{{ error }}</p>

                <button
                    type="button"
                    :disabled="guardando"
                    class="w-full rounded-xl bg-marca-600 py-5 text-xl font-bold text-white transition active:bg-marca-700 disabled:opacity-50"
                    @click="enviar"
                >
                    {{ guardando ? 'Enviando…' : 'Entregar y cerrar el día' }}
                </button>
            </template>
        </template>
    </div>
</template>
