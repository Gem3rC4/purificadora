<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { numero } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const router = useRouter()

const rutas = ref([])
const repartidores = ref([])
const vehiculos = ref([])
const productos = ref([])
/** Las rutas que ya andan afuera hoy, para no volver a ofrecerlas. */
const jornadasDeHoy = ref([])
const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})

const formulario = reactive({
    ruta_id: '',
    repartidor_id: '',
    ayudante_id: '',
    vehiculo_id: '',
})

/** Cuánto se sube al camión de cada producto. */
const carga = reactive({})

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [r, e, v, p, j] = await Promise.all([
            api.get('/rutas'),
            api.get('/empleados', { params: { puesto: 'repartidor' } }),
            api.get('/vehiculos'),
            api.get('/productos', { params: { solo_vendibles: 1 } }),
            api.get('/jornadas'),
        ])

        rutas.value = r.data.data
        repartidores.value = e.data.data
        vehiculos.value = v.data.data
        productos.value = p.data.data
        jornadasDeHoy.value = j.data.data

        // El garrafón va primero y ya en foco: es lo que siempre se carga.
        for (const producto of productos.value) {
            carga[producto.id] = ''
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo preparar la carga.')
    } finally {
        cargando.value = false
    }
}

/*
 * Lo que ya salió hoy y todavía no vuelve.
 *
 * Una ruta cerrada no cuenta: el segundo viaje de la tarde es normal y
 * entonces el camión y la gente quedan libres otra vez.
 */
const afueraAhora = computed(() =>
    jornadasDeHoy.value.filter((j) => j.estado !== 'cerrada' && j.estado !== 'anulada'),
)

const rutasAfuera = computed(() => new Set(afueraAhora.value.map((j) => j.ruta?.id)))

const genteAfuera = computed(
    () =>
        new Set(
            afueraAhora.value.flatMap((j) => [j.repartidor?.id, j.ayudante?.id]).filter(Boolean),
        ),
)

const vehiculosAfuera = computed(() => new Set(afueraAhora.value.map((j) => j.vehiculo?.id)))

const rutasLibres = computed(() => rutas.value.filter((r) => !rutasAfuera.value.has(r.id)))

const repartidoresLibres = computed(() =>
    repartidores.value.filter((e) => !genteAfuera.value.has(e.id)),
)

/** El ayudante, además, no puede ser el mismo que va manejando. */
const ayudantesPosibles = computed(() =>
    repartidoresLibres.value.filter((e) => e.id !== formulario.repartidor_id),
)

const vehiculosLibres = computed(() =>
    vehiculos.value.filter((v) => !vehiculosAfuera.value.has(v.id)),
)

/*
 * Cuando ya no queda ruta o repartidor libre, la lista se queda vacía y
 * sola no explica nada. Más vale decirlo.
 */
const todasLasRutasAfuera = computed(
    () => rutas.value.length > 0 && rutasLibres.value.length === 0,
)

const todosLosRepartidoresAfuera = computed(
    () => repartidores.value.length > 0 && repartidoresLibres.value.length === 0,
)

const productosOrdenados = computed(() =>
    [...productos.value].sort((a, b) => (a.tipo === 'garrafon' ? -1 : b.tipo === 'garrafon' ? 1 : 0)),
)

const lineasConCantidad = computed(() =>
    Object.entries(carga)
        .filter(([, cantidad]) => Number(cantidad) > 0)
        .map(([productoId, cantidad]) => ({
            producto_id: Number(productoId),
            cantidad: Number(cantidad),
        })),
)

const totalDeGarrafones = computed(() => {
    const idsGarrafon = productos.value.filter((p) => p.tipo === 'garrafon').map((p) => p.id)

    return lineasConCantidad.value
        .filter((linea) => idsGarrafon.includes(linea.producto_id))
        .reduce((suma, linea) => suma + linea.cantidad, 0)
})

/** Lo que queda en bodega después de cargar, para no dejarla en negativo. */
function quedanEnBodega(producto) {
    return Number(producto.existencia) - Number(carga[producto.id] || 0)
}

const alguienQuedaEnNegativo = computed(() =>
    productosOrdenados.value.some((p) => p.controla_existencia && quedanEnBodega(p) < 0),
)

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        const { data } = await api.post('/jornadas', {
            ruta_id: formulario.ruta_id,
            repartidor_id: formulario.repartidor_id,
            ayudante_id: formulario.ayudante_id || null,
            vehiculo_id: formulario.vehiculo_id || null,
            carga: lineasConCantidad.value,
        })

        await router.push(`/rutas/jornada/${data.data.id}`)
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo cargar el camión.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Cargar camión"
            descripcion="Lo que suba al camión sale de la bodega en este momento."
            volver-a="/rutas"
        />

        <Estado :cargando="cargando" :error="cargando ? error : ''" @reintentar="cargar">
            <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="guardar">
                <div class="flex flex-col gap-6 lg:col-span-2">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Quién sale</h2>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <Campo etiqueta="Ruta" requerido :error="errores.ruta_id">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.ruta_id" required :class="CLASE_CONTROL">
                                        <option value="">Elija la ruta</option>
                                        <option v-for="ruta in rutasLibres" :key="ruta.id" :value="ruta.id">
                                            {{ ruta.nombre }}
                                        </option>
                                    </select>
                                    <p v-if="todasLasRutasAfuera" class="mt-1.5 text-sm text-slate-500">
                                        Todas las rutas andan afuera. Cierre una para volver a cargarla.
                                    </p>
                                </template>
                            </Campo>

                            <Campo etiqueta="Repartidor" requerido :error="errores.repartidor_id">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.repartidor_id" required :class="CLASE_CONTROL">
                                        <option value="">Elija el repartidor</option>
                                        <option
                                            v-for="empleado in repartidoresLibres"
                                            :key="empleado.id"
                                            :value="empleado.id"
                                        >
                                            {{ empleado.nombre }}
                                        </option>
                                    </select>
                                    <p v-if="todosLosRepartidoresAfuera" class="mt-1.5 text-sm text-slate-500">
                                        Todos los repartidores andan afuera.
                                    </p>
                                </template>
                            </Campo>

                            <Campo etiqueta="Ayudante" :error="errores.ayudante_id">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.ayudante_id" :class="CLASE_CONTROL">
                                        <option value="">Va solo</option>
                                        <option
                                            v-for="empleado in ayudantesPosibles"
                                            :key="empleado.id"
                                            :value="empleado.id"
                                        >
                                            {{ empleado.nombre }}
                                        </option>
                                    </select>
                                </template>
                            </Campo>

                            <Campo etiqueta="Vehículo" :error="errores.vehiculo_id">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.vehiculo_id" :class="CLASE_CONTROL">
                                        <option value="">Sin especificar</option>
                                        <option v-for="vehiculo in vehiculosLibres" :key="vehiculo.id" :value="vehiculo.id">
                                            {{ vehiculo.nombre }}
                                        </option>
                                    </select>
                                </template>
                            </Campo>
                        </div>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-1 text-lg font-semibold text-agua-950">Qué lleva</h2>
                        <p class="mb-4 text-sm text-slate-500">
                            Deje en blanco lo que no suba al camión.
                        </p>

                        <ul class="divide-y divide-slate-100">
                            <li
                                v-for="producto in productosOrdenados"
                                :key="producto.id"
                                class="flex items-center justify-between gap-4 py-3"
                            >
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-agua-950">{{ producto.nombre }}</p>
                                    <p class="text-sm" :class="quedanEnBodega(producto) < 0 ? 'text-amber-700' : 'text-slate-500'">
                                        En bodega: {{ numero(producto.existencia) }}
                                        <template v-if="Number(carga[producto.id]) > 0">
                                            → quedan {{ numero(quedanEnBodega(producto)) }}
                                        </template>
                                    </p>
                                </div>
                                <input
                                    v-model="carga[producto.id]"
                                    type="number"
                                    min="0"
                                    placeholder="0"
                                    :aria-label="`Cantidad de ${producto.nombre}`"
                                    class="w-24 shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-right focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                >
                            </li>
                        </ul>

                        <p v-if="errores.carga" class="mt-3 text-sm text-red-600">{{ errores.carga }}</p>
                    </section>
                </div>

                <aside class="lg:sticky lg:top-6 lg:self-start">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Resumen</h2>

                        <p class="text-sm text-slate-500">Garrafones que salen</p>
                        <p class="cifras text-4xl font-bold text-agua-950">{{ numero(totalDeGarrafones) }}</p>

                        <p
                            v-if="alguienQuedaEnNegativo"
                            class="mt-4 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-800"
                        >
                            Está cargando más de lo que hay en bodega. Se puede hacer, pero la existencia
                            queda en negativo hasta que se registre la producción.
                        </p>

                        <p v-if="error && !cargando" role="alert" class="mt-4 rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                            {{ error }}
                        </p>

                        <button
                            type="submit"
                            :disabled="guardando || !lineasConCantidad.length"
                            class="mt-5 w-full rounded-xl bg-marca-600 px-4 py-3.5 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-50"
                        >
                            {{ guardando ? 'Cargando…' : 'Cargar y salir a ruta' }}
                        </button>
                    </section>
                </aside>
            </form>
        </Estado>
    </div>
</template>
