<script setup>
import { onMounted, reactive, ref } from 'vue'
import { usarSesion } from '../../almacenes/sesion'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const sesion = usarSesion()

const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})
const guardado = ref(false)

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const formulario = reactive({
    nombre: '',
    nombre_comercial: '',
    nit: '',
    telefono: '',
    email: '',
    direccion: '',
    municipio: '',
    departamento: '',
    simbolo_moneda: 'Q',
    deposito_por_garrafon: '',
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/mi-empresa')

        for (const campo of Object.keys(formulario)) {
            formulario[campo] = data.data[campo] ?? ''
        }

        // Sin garantía la casilla se deja en blanco, no en cero: así se
        // lee «aquí no se cobra depósito».
        if (!Number(formulario.deposito_por_garrafon)) {
            formulario.deposito_por_garrafon = ''
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los datos de la purificadora.')
    } finally {
        cargando.value = false
    }
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}
    guardado.value = false

    try {
        const { data } = await api.put('/mi-empresa', formulario)

        // El nombre se enseña en el menú y en el encabezado: hay que
        // refrescar lo que la sesión tiene guardado o seguiría el viejo.
        if (sesion.usuario?.empresa) {
            sesion.usuario.empresa.nombre = data.data.nombre
            sesion.usuario.empresa.nombre_comercial = data.data.nombre_comercial
            sesion.usuario.empresa.simbolo_moneda = data.data.simbolo_moneda
        }

        guardado.value = true
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudieron guardar los datos.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Datos de la purificadora"
            descripcion="Es lo que aparece en los comprobantes y en los reportes."
            volver-a="/configuracion"
        />

        <Estado :cargando="cargando" :error="cargando ? error : ''" @reintentar="cargar">
            <form class="flex flex-col gap-6 lg:w-2/3" @submit.prevent="guardar">
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Identificación</h2>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Campo
                            etiqueta="Nombre o razón social"
                            requerido
                            :error="errores.nombre"
                            class="sm:col-span-2"
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.nombre" type="text" required :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Nombre comercial"
                            :error="errores.nombre_comercial"
                            ayuda="Con el que la conoce la gente, si es distinto."
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.nombre_comercial" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="NIT" :error="errores.nit">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.nit" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>
                    </div>
                </section>

                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Dónde y cómo encontrarla</h2>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Campo etiqueta="Teléfono" :error="errores.telefono">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.telefono" type="tel" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="Correo" :error="errores.email">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.email" type="email" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="Dirección" :error="errores.direccion" class="sm:col-span-2">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.direccion" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="Municipio" :error="errores.municipio">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.municipio" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo etiqueta="Departamento" :error="errores.departamento">
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.departamento" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Depósito por garrafón"
                            :error="errores.deposito_por_garrafon"
                            ayuda="Lo que el cliente deja en garantía por cada envase. Déjelo en blanco si no cobra garantía."
                        >
                            <template #default="{ id }">
                                <input
                                    :id="id"
                                    v-model="formulario.deposito_por_garrafon"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    placeholder="0.00"
                                    :class="CLASE_CONTROL"
                                >
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Símbolo de la moneda"
                            :error="errores.simbolo_moneda"
                            ayuda="El que se pone antes de cada monto."
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.simbolo_moneda" type="text" maxlength="5" :class="CLASE_CONTROL">
                            </template>
                        </Campo>
                    </div>
                </section>

                <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">{{ error }}</p>
                <p v-else-if="guardado" role="status" class="rounded-xl bg-emerald-50 px-4 py-3 text-emerald-700">
                    Datos guardados.
                </p>

                <div class="flex flex-wrap gap-3">
                    <button
                        type="submit"
                        :disabled="guardando"
                        class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                    >
                        {{ guardando ? 'Guardando…' : 'Guardar datos' }}
                    </button>
                    <RouterLink
                        to="/configuracion"
                        class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                    >
                        Volver
                    </RouterLink>
                </div>
            </form>
        </Estado>
    </div>
</template>
