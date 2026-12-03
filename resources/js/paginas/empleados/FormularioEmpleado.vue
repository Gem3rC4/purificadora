<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { hoy } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const router = useRouter()

const empleadoId = computed(() => route.params.id ?? null)
const editando = computed(() => Boolean(empleadoId.value))

const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const formulario = reactive({
    nombre: '',
    puesto: 'repartidor',
    dpi: '',
    telefono: '',
    direccion: '',
    fecha_ingreso: hoy(),
    fecha_baja: '',
    salario_base: '',
    comision_por_garrafon: '',
    activo: true,
})

const esRepartidor = computed(() => ['repartidor', 'ayudante'].includes(formulario.puesto))

async function cargar() {
    cargando.value = true
    error.value = ''

    if (!editando.value) {
        cargando.value = false

        return
    }

    try {
        const { data } = await api.get(`/empleados/${empleadoId.value}`)
        const empleado = data.data

        Object.assign(formulario, {
            nombre: empleado.nombre,
            puesto: empleado.puesto,
            dpi: empleado.dpi ?? '',
            telefono: empleado.telefono ?? '',
            direccion: empleado.direccion ?? '',
            fecha_ingreso: empleado.fecha_ingreso?.slice(0, 10) ?? '',
            fecha_baja: empleado.fecha_baja?.slice(0, 10) ?? '',
            salario_base: empleado.salario_base ?? '',
            comision_por_garrafon: empleado.comision_por_garrafon ?? '',
            activo: empleado.activo,
        })
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar el empleado.')
    } finally {
        cargando.value = false
    }
}

function cuerpo() {
    const datos = {}

    for (const [campo, valor] of Object.entries(formulario)) {
        datos[campo] = valor === '' ? null : valor
    }

    datos.salario_base = Number(formulario.salario_base || 0)
    datos.comision_por_garrafon = Number(formulario.comision_por_garrafon || 0)

    return datos
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        const { data } = editando.value
            ? await api.put(`/empleados/${empleadoId.value}`, cuerpo())
            : await api.post('/empleados', cuerpo())

        await router.push(`/empleados/${data.data.id}`)
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo guardar el empleado.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            :titulo="editando ? 'Editar empleado' : 'Nuevo empleado'"
            :volver-a="editando ? `/empleados/${empleadoId}` : '/empleados'"
        />

        <Estado :cargando="cargando" :error="cargando ? error : ''" @reintentar="cargar">
            <form class="flex flex-col gap-6 lg:w-2/3" @submit.prevent="guardar">
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Datos</h2>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Campo etiqueta="Nombre" requerido :error="errores.nombre" class="sm:col-span-2">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.nombre" type="text" required autofocus :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="Puesto" requerido :error="errores.puesto">
                            <template #default="{ id }">
                                <select :id="id" v-model="formulario.puesto" :class="CLASE_CONTROL">
                                    <option value="repartidor">Repartidor</option>
                                    <option value="ayudante">Ayudante</option>
                                    <option value="operador_planta">Operador de planta</option>
                                    <option value="vendedor">Vendedor</option>
                                    <option value="administrador">Administrador</option>
                                </select>
                            </template>
                        </Campo>

                        <Campo etiqueta="Teléfono" :error="errores.telefono">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.telefono" type="tel" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="DPI" :error="errores.dpi">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.dpi" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="Dirección" :error="errores.direccion">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.direccion" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="Fecha de ingreso" :error="errores.fecha_ingreso">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.fecha_ingreso" type="date" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo
                            v-if="editando"
                            etiqueta="Fecha de baja"
                            :error="errores.fecha_baja"
                            ayuda="Solo si ya no trabaja aquí."
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.fecha_baja" type="date" :class="CLASE_CONTROL">
                            </template>
                        </Campo>
                    </div>
                </section>

                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Pago</h2>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Campo etiqueta="Sueldo base (Q)" :error="errores.salario_base">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.salario_base" type="number" min="0" step="0.01" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo
                            v-if="esRepartidor"
                            etiqueta="Comisión por garrafón (Q)"
                            :error="errores.comision_por_garrafon"
                            ayuda="Lo que gana por cada garrafón vendido en ruta."
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.comision_por_garrafon" type="number" min="0" step="0.01" :class="CLASE_CONTROL">
                            </template>
                        </Campo>
                    </div>

                    <label v-if="editando" class="mt-4 flex items-center gap-3">
                        <input v-model="formulario.activo" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                        <span class="font-medium text-agua-900">Sigue trabajando aquí</span>
                    </label>
                </section>

                <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">{{ error }}</p>

                <div class="flex flex-wrap gap-3">
                    <button
                        type="submit"
                        :disabled="guardando"
                        class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                    >
                        {{ guardando ? 'Guardando…' : 'Guardar empleado' }}
                    </button>
                    <RouterLink
                        :to="editando ? `/empleados/${empleadoId}` : '/empleados'"
                        class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                    >
                        Cancelar
                    </RouterLink>
                </div>
            </form>
        </Estado>
    </div>
</template>
