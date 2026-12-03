<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usarSesion } from '../../almacenes/sesion'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const router = useRouter()
const sesion = usarSesion()

const productoId = computed(() => route.params.id ?? null)
const editando = computed(() => Boolean(productoId.value))

const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const formulario = reactive({
    nombre: '',
    codigo: '',
    tipo: 'garrafon',
    unidad: 'unidad',
    precio_base: '',
    costo: '',
    retornable: true,
    vendible: true,
    controla_existencia: true,
    existencia_minima: '',
    activo: true,
})

/** Lo que se gana por cada uno, para que el precio no se ponga a ciegas. */
const margen = computed(() => {
    const precio = Number(formulario.precio_base || 0)
    const costo = Number(formulario.costo || 0)

    if (!precio || !costo) {
        return null
    }

    return {
        ganancia: precio - costo,
        porcentaje: Math.round(((precio - costo) / precio) * 100),
    }
})

async function cargar() {
    cargando.value = true
    error.value = ''

    if (!editando.value) {
        cargando.value = false

        return
    }

    try {
        const { data } = await api.get(`/productos/${productoId.value}`)
        const producto = data.data

        Object.assign(formulario, {
            nombre: producto.nombre,
            codigo: producto.codigo ?? '',
            tipo: producto.tipo,
            unidad: producto.unidad ?? 'unidad',
            precio_base: producto.precio_base ?? '',
            costo: producto.costo ?? '',
            retornable: producto.retornable,
            vendible: producto.vendible,
            controla_existencia: producto.controla_existencia,
            existencia_minima: producto.existencia_minima ?? '',
            activo: producto.activo,
        })
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar el producto.')
    } finally {
        cargando.value = false
    }
}

function cuerpo() {
    return {
        nombre: formulario.nombre,
        codigo: formulario.codigo || null,
        tipo: formulario.tipo,
        unidad: formulario.unidad || null,
        precio_base: Number(formulario.precio_base || 0),
        costo: Number(formulario.costo || 0),
        retornable: formulario.retornable,
        vendible: formulario.vendible,
        controla_existencia: formulario.controla_existencia,
        existencia_minima: Number(formulario.existencia_minima || 0),
        activo: formulario.activo,
    }
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        editando.value
            ? await api.put(`/productos/${productoId.value}`, cuerpo())
            : await api.post('/productos', cuerpo())

        await router.push('/configuracion/productos')
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo guardar el producto.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            :titulo="editando ? 'Editar producto' : 'Nuevo producto'"
            volver-a="/configuracion/productos"
        />

        <Estado :cargando="cargando" :error="cargando ? error : ''" @reintentar="cargar">
            <form class="flex flex-col gap-6 lg:w-2/3" @submit.prevent="guardar">
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Qué es</h2>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Campo etiqueta="Nombre" requerido :error="errores.nombre" class="sm:col-span-2">
                            <template #default="{ id }">
                                <input
                                    :id="id"
                                    v-model="formulario.nombre"
                                    type="text"
                                    required
                                    autofocus
                                    placeholder="Garrafón de 5 galones"
                                    :class="CLASE_CONTROL"
                                >
                            </template>
                        </Campo>

                        <Campo etiqueta="Tipo" requerido :error="errores.tipo">
                            <template #default="{ id }">
                                <select :id="id" v-model="formulario.tipo" :class="CLASE_CONTROL">
                                    <option value="garrafon">Garrafón</option>
                                    <option value="botella">Botella</option>
                                    <option value="bolsa">Bolsa</option>
                                    <option value="insumo">Insumo</option>
                                    <option value="otro">Otro</option>
                                </select>
                            </template>
                        </Campo>

                        <Campo etiqueta="Código" :error="errores.codigo" ayuda="Opcional, para buscarlo rápido.">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.codigo" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="Unidad" :error="errores.unidad">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.unidad" type="text" placeholder="unidad, fardo, caja" :class="CLASE_CONTROL">
                            </template>
                        </Campo>
                    </div>
                </section>

                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Precio</h2>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Campo
                            etiqueta="Precio de venta (Q)"
                            requerido
                            :error="errores.precio_base"
                            ayuda="El que se cobra si el cliente no tiene precio pactado."
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.precio_base" type="number" min="0" step="0.01" required :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo
                            v-if="sesion.esAdmin"
                            etiqueta="Costo (Q)"
                            :error="errores.costo"
                            ayuda="Lo que cuesta producirlo. Es lo que da la ganancia en los reportes."
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.costo" type="number" min="0" step="0.01" :class="CLASE_CONTROL">
                            </template>
                        </Campo>
                    </div>

                    <p v-if="margen" class="mt-4 rounded-xl bg-marca-50 px-4 py-3 text-sm text-agua-900">
                        Deja <strong>Q{{ margen.ganancia.toFixed(2) }}</strong> por unidad
                        ({{ margen.porcentaje }} % del precio).
                    </p>
                </section>

                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Cómo se maneja</h2>

                    <div class="flex flex-col gap-3">
                        <label class="flex items-start gap-3">
                            <input v-model="formulario.vendible" type="checkbox" class="mt-1 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                            <span>
                                <span class="block font-medium text-agua-900">Se vende</span>
                                <span class="block text-sm text-slate-500">Aparece en las ventas y en los pedidos.</span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3">
                            <input v-model="formulario.retornable" type="checkbox" class="mt-1 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                            <span>
                                <span class="block font-medium text-agua-900">El envase regresa</span>
                                <span class="block text-sm text-slate-500">
                                    Lleva control de garrafones prestados al cliente.
                                </span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3">
                            <input v-model="formulario.controla_existencia" type="checkbox" class="mt-1 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                            <span>
                                <span class="block font-medium text-agua-900">Lleva existencia en bodega</span>
                                <span class="block text-sm text-slate-500">
                                    Se descuenta al venderlo y al cargar el camión; se sube al registrar producción.
                                </span>
                            </span>
                        </label>

                        <Campo
                            v-if="formulario.controla_existencia"
                            etiqueta="Avisar cuando queden menos de"
                            :error="errores.existencia_minima"
                            ayuda="Deje 0 si no quiere el aviso."
                            class="sm:w-60"
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.existencia_minima" type="number" min="0" step="1" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <label v-if="editando" class="mt-1 flex items-start gap-3 border-t border-slate-100 pt-3">
                            <input v-model="formulario.activo" type="checkbox" class="mt-1 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                            <span>
                                <span class="block font-medium text-agua-900">Sigue en uso</span>
                                <span class="block text-sm text-slate-500">
                                    Al desactivarlo deja de ofrecerse, pero el historial de ventas se conserva.
                                </span>
                            </span>
                        </label>
                    </div>
                </section>

                <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">{{ error }}</p>

                <div class="flex flex-wrap gap-3">
                    <button
                        type="submit"
                        :disabled="guardando"
                        class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                    >
                        {{ guardando ? 'Guardando…' : 'Guardar producto' }}
                    </button>
                    <RouterLink
                        to="/configuracion/productos"
                        class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                    >
                        Cancelar
                    </RouterLink>
                </div>
            </form>
        </Estado>
    </div>
</template>
