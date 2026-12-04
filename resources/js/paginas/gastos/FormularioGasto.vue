<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { hoy, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const router = useRouter()

const gastoId = computed(() => route.params.id ?? null)
const editando = computed(() => Boolean(gastoId.value))

const categorias = ref([])
const jornadas = ref([])
const empleados = ref([])
const vehiculos = ref([])
const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const formulario = reactive({
    categoria_gasto_id: '',
    descripcion: '',
    monto: '',
    fecha: hoy(),
    jornada_ruta_id: '',
    empleado_id: '',
    vehiculo_id: '',
    con_comprobante: false,
    numero_comprobante: '',
    proveedor_id: '',
    fecha_vencimiento: '',
    forma_pago: 'efectivo',
    pagado_de_caja: false,
    nota: '',
})

const esDeRuta = computed(() => Boolean(formulario.jornada_ruta_id))

/*
 * «Al crédito» es una forma de pago, no otra casilla: así el gasto no
 * puede quedar diciendo dos cosas distintas a la vez. Mientras no se
 * pague, aparece en cuentas por pagar.
 */
const proveedores = ref([])
const alCredito = computed(() => formulario.forma_pago === 'credito')

const proveedorEscogido = computed(() =>
    proveedores.value.find((p) => p.id === Number(formulario.proveedor_id)),
)

// El plazo que da ese proveedor, para no tener que contar los días.
watch([() => formulario.proveedor_id, () => formulario.forma_pago], () => {
    const dias = proveedorEscogido.value?.dias_credito

    if (alCredito.value && dias > 0 && !formulario.fecha_vencimiento) {
        const vence = new Date(`${formulario.fecha}T12:00`)

        vence.setDate(vence.getDate() + dias)
        formulario.fecha_vencimiento = vence.toISOString().slice(0, 10)
    }

    if (!alCredito.value) {
        formulario.fecha_vencimiento = ''
    }
})

// Una transferencia no saca dinero de la gaveta, y lo de la ruta lo
// cuadra el repartidor: en ninguno de los dos casos toca la caja.
watch([() => formulario.forma_pago, () => formulario.jornada_ruta_id], () => {
    if (formulario.forma_pago !== 'efectivo' || formulario.jornada_ruta_id) {
        formulario.pagado_de_caja = false
    }
})

// Sin comprobante no se le descuenta al repartidor: conviene decirlo al
// momento de marcar la casilla, no al cuadrar.
watch(() => formulario.con_comprobante, (tiene) => {
    if (!tiene) {
        formulario.numero_comprobante = ''
    }
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [c, j, e, v, p, g] = await Promise.all([
            api.get('/categorias-gasto'),
            api.get('/jornadas'),
            api.get('/empleados'),
            api.get('/vehiculos'),
            api.get('/proveedores'),
            editando.value ? api.get(`/gastos/${gastoId.value}`) : Promise.resolve(null),
        ])

        proveedores.value = p.data.data
        categorias.value = c.data.data
        jornadas.value = j.data.data.filter((x) => !['cerrada', 'anulada'].includes(x.estado))
        empleados.value = e.data.data
        vehiculos.value = v.data.data

        if (g) {
            const gasto = g.data.data

            Object.assign(formulario, {
                categoria_gasto_id: gasto.categoria?.id ?? '',
                descripcion: gasto.descripcion,
                monto: gasto.monto,
                fecha: gasto.fecha.slice(0, 10),
                jornada_ruta_id: gasto.jornada_ruta_id ?? '',
                empleado_id: gasto.empleado?.id ?? '',
                vehiculo_id: gasto.vehiculo?.id ?? '',
                con_comprobante: gasto.con_comprobante,
                numero_comprobante: gasto.numero_comprobante ?? '',
                proveedor_id: gasto.proveedor_id ?? '',
                fecha_vencimiento: gasto.fecha_vencimiento?.slice(0, 10) ?? '',
                forma_pago: gasto.forma_pago,
                pagado_de_caja: gasto.pagado_de_caja ?? false,
                nota: gasto.nota ?? '',
            })
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo preparar el gasto.')
    } finally {
        cargando.value = false
    }
}

function cuerpo() {
    const datos = {}

    for (const [campo, valor] of Object.entries(formulario)) {
        datos[campo] = valor === '' ? null : valor
    }

    return datos
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        if (editando.value) {
            await api.put(`/gastos/${gastoId.value}`, cuerpo())
        } else {
            await api.post('/gastos', cuerpo())
        }

        await router.push('/gastos')
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo guardar el gasto.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            :titulo="editando ? 'Editar gasto' : 'Registrar gasto'"
            volver-a="/gastos"
        />

        <Estado :cargando="cargando" :error="cargando ? error : ''" @reintentar="cargar">
            <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="guardar">
                <div class="flex flex-col gap-6 lg:col-span-2">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">¿De qué es el gasto?</h2>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <Campo etiqueta="Categoría" requerido :error="errores.categoria_gasto_id">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.categoria_gasto_id" required :class="CLASE_CONTROL">
                                        <option value="">Elija la categoría</option>
                                        <option v-for="categoria in categorias" :key="categoria.id" :value="categoria.id">
                                            {{ categoria.nombre }}
                                        </option>
                                    </select>
                                </template>
                            </Campo>

                            <Campo etiqueta="Fecha" :error="errores.fecha">
                                <template #default="{ id }">
                                    <input :id="id" v-model="formulario.fecha" type="date" :class="CLASE_CONTROL">
                                </template>
                            </Campo>

                            <Campo etiqueta="Descripción" requerido :error="errores.descripcion" class="sm:col-span-2">
                                <template #default="{ id }">
                                    <input
                                        :id="id"
                                        v-model="formulario.descripcion"
                                        type="text"
                                        required
                                        placeholder="Diésel del camión"
                                        :class="CLASE_CONTROL"
                                    >
                                </template>
                            </Campo>

                            <Campo
                                etiqueta="Proveedor"
                                :requerido="alCredito"
                                :error="errores.proveedor_id"
                                :ayuda="alCredito
                                    ? 'Al crédito hay que decir a quién se le debe.'
                                    : 'Opcional. Se administran en Cuentas por pagar.'"
                            >
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.proveedor_id" :class="CLASE_CONTROL">
                                        <option value="">Sin proveedor</option>
                                        <option v-for="p in proveedores" :key="p.id" :value="p.id">
                                            {{ p.nombre }}
                                        </option>
                                    </select>
                                </template>
                            </Campo>

                            <Campo etiqueta="Forma de pago" :error="errores.forma_pago">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.forma_pago" :class="CLASE_CONTROL">
                                        <option value="efectivo">Efectivo</option>
                                        <option value="transferencia">Transferencia</option>
                                        <option value="credito">Al crédito (queda debiendo)</option>
                                    </select>
                                </template>
                            </Campo>

                            <Campo
                                v-if="alCredito"
                                etiqueta="Vence el"
                                :error="errores.fecha_vencimiento"
                                ayuda="Hasta cuándo dan para pagarlo."
                            >
                                <template #default="{ id }">
                                    <input
                                        :id="id"
                                        v-model="formulario.fecha_vencimiento"
                                        type="date"
                                        :min="formulario.fecha"
                                        :class="CLASE_CONTROL"
                                    >
                                </template>
                            </Campo>

                            <label
                                v-if="formulario.forma_pago === 'efectivo' && !esDeRuta"
                                class="flex items-start gap-3 sm:col-span-2"
                            >
                                <input
                                    v-model="formulario.pagado_de_caja"
                                    type="checkbox"
                                    class="mt-0.5 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                                >
                                <span>
                                    <span class="font-medium text-agua-900">Se pagó de la caja del mostrador</span>
                                    <span class="block text-sm text-slate-500">
                                        Márquelo solo si el dinero salió de la gaveta. El recibo de la luz
                                        que se paga en el banco no va aquí: aparecería como faltante.
                                    </span>
                                </span>
                            </label>
                        </div>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-1 text-lg font-semibold text-agua-950">¿Fue en una ruta?</h2>
                        <p class="mb-4 text-sm text-slate-500">
                            Si el repartidor lo pagó de su bolsa y trae comprobante, se le descuenta de lo
                            que debe entregar.
                        </p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <Campo etiqueta="Ruta" :error="errores.jornada_ruta_id">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.jornada_ruta_id" :class="CLASE_CONTROL">
                                        <option value="">No, es un gasto de planta</option>
                                        <option v-for="jornada in jornadas" :key="jornada.id" :value="jornada.id">
                                            {{ jornada.ruta.nombre }} · {{ jornada.repartidor.nombre }}
                                        </option>
                                    </select>
                                </template>
                            </Campo>

                            <Campo etiqueta="Vehículo" :error="errores.vehiculo_id">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.vehiculo_id" :class="CLASE_CONTROL">
                                        <option value="">Sin especificar</option>
                                        <option v-for="vehiculo in vehiculos" :key="vehiculo.id" :value="vehiculo.id">
                                            {{ vehiculo.nombre }}
                                        </option>
                                    </select>
                                </template>
                            </Campo>

                            <Campo etiqueta="Empleado" :error="errores.empleado_id" class="sm:col-span-2">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.empleado_id" :class="CLASE_CONTROL">
                                        <option value="">Sin especificar</option>
                                        <option v-for="empleado in empleados" :key="empleado.id" :value="empleado.id">
                                            {{ empleado.nombre }}
                                        </option>
                                    </select>
                                </template>
                            </Campo>
                        </div>
                    </section>
                </div>

                <aside class="lg:sticky lg:top-6 lg:self-start">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <Campo etiqueta="Monto (Q)" requerido :error="errores.monto">
                            <template #default="{ id }">
                                <input
                                    :id="id"
                                    v-model="formulario.monto"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    required
                                    placeholder="0.00"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-right text-lg font-semibold focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                >
                            </template>
                        </Campo>

                        <label class="mt-4 flex items-start gap-3">
                            <input
                                v-model="formulario.con_comprobante"
                                type="checkbox"
                                class="mt-0.5 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                            >
                            <span>
                                <span class="font-medium text-agua-900">Trae factura o recibo</span>
                                <span v-if="esDeRuta" class="block text-sm text-slate-500">
                                    Solo con comprobante se le descuenta al repartidor.
                                </span>
                            </span>
                        </label>

                        <div v-if="formulario.con_comprobante" class="mt-4">
                            <Campo etiqueta="Número de comprobante" requerido :error="errores.numero_comprobante">
                                <template #default="{ id }">
                                    <input :id="id" v-model="formulario.numero_comprobante" type="text" required :class="CLASE_CONTROL">
                                </template>
                            </Campo>
                        </div>

                        <p
                            v-if="esDeRuta && !formulario.con_comprobante && Number(formulario.monto) > 0"
                            class="mt-4 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-800"
                        >
                            Sin comprobante, el repartidor sigue debiendo
                            {{ quetzales(formulario.monto) }} en el cuadre.
                        </p>

                        <div class="mt-4">
                            <Campo etiqueta="Nota" :error="errores.nota">
                                <template #default="{ id }">
                                    <textarea :id="id" v-model="formulario.nota" rows="2" :class="CLASE_CONTROL" />
                                </template>
                            </Campo>
                        </div>

                        <p v-if="error && !cargando" role="alert" class="mt-4 rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700">
                            {{ error }}
                        </p>

                        <button
                            type="submit"
                            :disabled="guardando"
                            class="mt-5 w-full rounded-xl bg-marca-600 px-4 py-3.5 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-50"
                        >
                            {{ guardando ? 'Guardando…' : 'Guardar gasto' }}
                        </button>
                    </section>
                </aside>
            </form>
        </Estado>
    </div>
</template>
