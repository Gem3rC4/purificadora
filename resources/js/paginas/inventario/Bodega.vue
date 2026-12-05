<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { haceDias, hoy, numero } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'
import TarjetaIndicador from '../../componentes/TarjetaIndicador.vue'

/**
 * Lo que hay en bodega y lo que entra por fuera de las ventas.
 *
 * Sin esta pantalla la existencia solo bajaba —con cada venta y cada
 * camión cargado— y en una semana el inventario quedaba en negativo.
 */
const productos = ref([])
const resumen = ref(null)
const cargando = ref(true)
const error = ref('')

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const abierto = ref(false)
const guardando = ref(false)
const errores = ref({})
const registrado = ref('')

const movimiento = reactive({
    producto_id: '',
    tipo: 'produccion',
    cantidad: '',
    concepto: '',
})

const TIPOS = [
    {
        valor: 'produccion',
        nombre: 'Producción',
        detalle: 'Se llenaron garrafones en la planta.',
    },
    {
        valor: 'compra',
        nombre: 'Compra',
        detalle: 'Llegó producto o envase de un proveedor.',
    },
    {
        valor: 'merma',
        nombre: 'Merma',
        detalle: 'Se quebró, se derramó o quedó inservible.',
    },
    {
        valor: 'ajuste',
        nombre: 'Ajuste por conteo',
        detalle: 'El conteo físico no cuadra con el sistema.',
    },
]

const tipoElegido = computed(() => TIPOS.find((t) => t.valor === movimiento.tipo))
const esAjuste = computed(() => movimiento.tipo === 'ajuste')
const baja = computed(() => movimiento.tipo === 'merma')

const productoElegido = computed(() =>
    productos.value.find((p) => p.id === Number(movimiento.producto_id)) ?? null,
)

/** A cuánto queda la existencia si se registra lo que está escrito. */
const comoQueda = computed(() => {
    const cantidad = Number(movimiento.cantidad)

    if (!productoElegido.value || movimiento.cantidad === '' || Number.isNaN(cantidad)) {
        return null
    }

    // El ajuste lleva el signo que le pongan; los demás tienen el suyo.
    const diferencia = esAjuste.value
        ? cantidad
        : baja.value ? -Math.abs(cantidad) : Math.abs(cantidad)

    return Number(productoElegido.value.existencia) + diferencia
})

const enNegativo = computed(() => productos.value.filter((p) => Number(p.existencia) < 0))
const bajoMinimo = computed(() => productos.value.filter((p) => p.bajo_minimo && Number(p.existencia) >= 0))

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [existencias, totales] = await Promise.all([
            api.get('/inventario/existencias'),
            api.get('/inventario/resumen', { params: { desde: haceDias(29), hasta: hoy() } }),
        ])

        productos.value = existencias.data.data
        resumen.value = totales.data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la bodega.')
    } finally {
        cargando.value = false
    }
}

function abrir(productoId = '') {
    errores.value = {}
    registrado.value = ''
    abierto.value = true

    Object.assign(movimiento, {
        producto_id: productoId || productos.value[0]?.id || '',
        tipo: 'produccion',
        cantidad: '',
        concepto: '',
    })
}

async function registrar() {
    guardando.value = true
    errores.value = {}
    error.value = ''
    registrado.value = ''

    try {
        const { data } = await api.post('/inventario/movimientos', {
            producto_id: Number(movimiento.producto_id),
            tipo: movimiento.tipo,
            cantidad: Number(movimiento.cantidad),
            concepto: movimiento.concepto || null,
        })

        registrado.value = `${data.data.producto.nombre}: queda en ${numero(data.data.existencia_nueva)}.`
        movimiento.cantidad = ''
        movimiento.concepto = ''
        await cargar()
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo registrar el movimiento.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Bodega"
            descripcion="Lo que hay en planta, y lo que entra y sale por fuera de las ventas."
        >
            <template #acciones>
                <RouterLink
                    to="/bodega/movimientos"
                    class="rounded-xl border border-slate-200 px-5 py-2.5 font-semibold text-agua-900 transition hover:border-marca-300"
                >
                    Ver movimientos
                </RouterLink>
                <button
                    v-if="!abierto"
                    type="button"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700"
                    @click="abrir()"
                >
                    Registrar producción
                </button>
            </template>
        </EncabezadoPagina>

        <Estado
            :cargando="cargando"
            :error="abierto ? '' : error"
            :vacio="!cargando && !productos.length"
            mensaje-vacio="Ningún producto lleva control de existencia todavía."
            @reintentar="cargar"
        >
            <template #accion-vacio>
                <RouterLink
                    to="/configuracion/productos"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white"
                >
                    Configurar productos
                </RouterLink>
            </template>

            <div class="flex flex-col gap-6">
                <section v-if="enNegativo.length || bajoMinimo.length" class="flex flex-col gap-3">
                    <p
                        v-if="enNegativo.length"
                        role="alert"
                        class="rounded-xl bg-red-50 px-4 py-3 text-red-700"
                    >
                        <strong>El sistema tiene existencia negativa</strong> en
                        {{ enNegativo.map((p) => p.nombre).join(', ') }}.
                        Salió más producto del que se registró que entró: registre la producción o haga
                        un ajuste por conteo.
                    </p>
                    <p
                        v-if="bajoMinimo.length"
                        class="rounded-xl bg-amber-50 px-4 py-3 text-amber-800"
                    >
                        Queda poco de {{ bajoMinimo.map((p) => p.nombre).join(', ') }}.
                    </p>
                </section>

                <section v-if="resumen" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <TarjetaIndicador
                        titulo="Producido"
                        :valor="numero(resumen.producido)"
                        nota="Últimos 30 días"
                    />
                    <TarjetaIndicador
                        titulo="Salió a ruta"
                        :valor="numero(resumen.salio_a_ruta)"
                        :nota="`Volvieron ${numero(resumen.volvio_de_ruta)} sin vender`"
                    />
                    <TarjetaIndicador
                        titulo="Vendido en planta"
                        :valor="numero(resumen.vendido_en_planta)"
                        nota="Mostrador"
                    />
                    <TarjetaIndicador
                        titulo="Merma"
                        :valor="numero(resumen.merma)"
                        :nota="Number(resumen.merma) > 0 ? 'Producto perdido' : 'Sin pérdidas'"
                        :tono="Number(resumen.merma) > 0 ? 'atencion' : 'bien'"
                    />
                </section>

                <section v-if="abierto" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-marca-200">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Registrar movimiento</h2>

                    <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="registrar">
                        <Campo etiqueta="Qué pasó" requerido :error="errores.tipo">
                            <template #default="{ id }">
                                <select :id="id" v-model="movimiento.tipo" :class="CLASE_CONTROL">
                                    <option v-for="tipo in TIPOS" :key="tipo.valor" :value="tipo.valor">
                                        {{ tipo.nombre }}
                                    </option>
                                </select>
                            </template>
                        </Campo>

                        <Campo etiqueta="Producto" requerido :error="errores.producto_id">
                            <template #default="{ id }">
                                <select :id="id" v-model="movimiento.producto_id" :class="CLASE_CONTROL">
                                    <option v-for="producto in productos" :key="producto.id" :value="producto.id">
                                        {{ producto.nombre }} — hay {{ numero(producto.existencia) }}
                                    </option>
                                </select>
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Cuántos"
                            requerido
                            :error="errores.cantidad"
                            :ayuda="esAjuste
                                ? 'Ponga la diferencia: 12 si sobran, −12 si faltan.'
                                : tipoElegido?.detalle"
                        >
                            <template #default="{ id }">
                                <input
                                    :id="id"
                                    v-model="movimiento.cantidad"
                                    type="number"
                                    :min="esAjuste ? undefined : 1"
                                    step="1"
                                    required
                                    autofocus
                                    :class="CLASE_CONTROL"
                                >
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Explicación"
                            :requerido="esAjuste"
                            :error="errores.concepto"
                            :ayuda="esAjuste ? 'Obligatoria: un ajuste sin motivo no se puede revisar después.' : 'Opcional.'"
                        >
                            <template #default="{ id }">
                                <input
                                    :id="id"
                                    v-model="movimiento.concepto"
                                    type="text"
                                    :required="esAjuste"
                                    placeholder="Conteo del lunes, se quebraron al cargar…"
                                    :class="CLASE_CONTROL"
                                >
                            </template>
                        </Campo>

                        <p
                            v-if="comoQueda !== null"
                            class="rounded-xl px-4 py-3 text-sm sm:col-span-2"
                            :class="comoQueda < 0 ? 'bg-red-50 text-red-700' : 'bg-marca-50 text-agua-900'"
                        >
                            <template v-if="comoQueda < 0">
                                No se puede: en bodega hay {{ numero(productoElegido.existencia) }} y quedaría
                                en {{ numero(comoQueda) }}.
                            </template>
                            <template v-else>
                                {{ productoElegido.nombre }} pasaría de
                                {{ numero(productoElegido.existencia) }} a <strong>{{ numero(comoQueda) }}</strong>.
                            </template>
                        </p>

                        <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700 sm:col-span-2">{{ error }}</p>
                        <p v-else-if="registrado" role="status" class="rounded-xl bg-emerald-50 px-4 py-3 text-emerald-700 sm:col-span-2">
                            Registrado. {{ registrado }}
                        </p>

                        <div class="flex flex-wrap gap-3 sm:col-span-2">
                            <button
                                type="submit"
                                :disabled="guardando"
                                class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                            >
                                {{ guardando ? 'Registrando…' : 'Registrar' }}
                            </button>
                            <button
                                type="button"
                                class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                                @click="abierto = false"
                            >
                                Cerrar
                            </button>
                        </div>
                    </form>
                </section>

                <section class="relative overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
                    <!-- En el celular las cuatro columnas no caben de otro modo. -->
                    <table class="w-full text-left text-sm md:min-w-[480px]">
                        <thead class="bg-slate-50 text-xs tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3 font-semibold">Producto</th>
                                <th class="px-4 py-3 text-right font-semibold">En bodega</th>
                                <th class="hidden px-4 py-3 text-right font-semibold md:table-cell">Avisar bajo</th>
                                <th class="px-4 py-3"><span class="sr-only">Registrar</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="producto in productos" :key="producto.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-medium text-agua-950">
                                    {{ producto.nombre }}
                                    <span
                                        v-if="Number(producto.existencia_minima) > 0"
                                        class="block text-xs font-normal text-slate-500 md:hidden"
                                    >avisar bajo {{ numero(producto.existencia_minima) }}</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <span
                                        class="cifras text-lg font-bold"
                                        :class="Number(producto.existencia) < 0
                                            ? 'text-red-600'
                                            : producto.bajo_minimo ? 'text-amber-600' : 'text-agua-950'"
                                    >
                                        {{ numero(producto.existencia) }}
                                    </span>
                                </td>
                                <td class="hidden px-4 py-3 text-right text-slate-500 md:table-cell">
                                    {{ Number(producto.existencia_minima) > 0 ? numero(producto.existencia_minima) : '—' }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <button
                                        type="button"
                                        class="font-medium text-marca-600 hover:text-marca-700"
                                        @click="abrir(producto.id)"
                                    >
                                        Registrar
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <p class="text-sm text-slate-500">
                    Las ventas y las cargas de camión mueven la existencia por su cuenta. Lo que el
                    repartidor no vendió vuelve a bodega al cerrar su cuadre del día.
                </p>
            </div>
        </Estado>
    </div>
</template>
