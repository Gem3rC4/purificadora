<script setup>
import { onMounted, reactive, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { numero, plural } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const vehiculos = ref([])
const cargando = ref(true)
const error = ref('')

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

/** null = nada abierto; 'nuevo' = alta; un id = editando ese vehículo. */
const abierto = ref(null)
const guardando = ref(false)
const errores = ref({})

const formulario = reactive({
    nombre: '',
    placa: '',
    capacidad_garrafones: '',
    activo: true,
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/vehiculos', { params: { incluir_inactivos: 1 } })
        vehiculos.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los vehículos.')
    } finally {
        cargando.value = false
    }
}

function abrir(vehiculo = null) {
    errores.value = {}
    abierto.value = vehiculo?.id ?? 'nuevo'

    Object.assign(formulario, {
        nombre: vehiculo?.nombre ?? '',
        placa: vehiculo?.placa ?? '',
        capacidad_garrafones: vehiculo?.capacidad_garrafones ?? '',
        activo: vehiculo?.activo ?? true,
    })
}

function cerrar() {
    abierto.value = null
    errores.value = {}
}

async function guardar() {
    guardando.value = true
    errores.value = {}
    error.value = ''

    const cuerpo = {
        nombre: formulario.nombre,
        placa: formulario.placa || null,
        capacidad_garrafones: formulario.capacidad_garrafones
            ? Number(formulario.capacidad_garrafones)
            : null,
        activo: formulario.activo,
    }

    try {
        abierto.value === 'nuevo'
            ? await api.post('/vehiculos', cuerpo)
            : await api.put(`/vehiculos/${abierto.value}`, cuerpo)

        cerrar()
        await cargar()
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo guardar el vehículo.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Vehículos"
            descripcion="Los camiones y motos con los que sale el producto."
            volver-a="/configuracion"
        >
            <template #acciones>
                <button
                    v-if="abierto !== 'nuevo'"
                    type="button"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700"
                    @click="abrir()"
                >
                    Nuevo vehículo
                </button>
            </template>
        </EncabezadoPagina>

        <section
            v-if="abierto !== null"
            class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-marca-200"
        >
            <h2 class="mb-4 text-lg font-semibold text-agua-950">
                {{ abierto === 'nuevo' ? 'Nuevo vehículo' : 'Editar vehículo' }}
            </h2>

            <form class="grid gap-4 sm:grid-cols-3" @submit.prevent="guardar">
                <Campo etiqueta="Nombre" requerido :error="errores.nombre">
                    <template #default="{ id }">
                        <input
                            :id="id"
                            v-model="formulario.nombre"
                            type="text"
                            required
                            autofocus
                            placeholder="Camión azul"
                            :class="CLASE_CONTROL"
                        >
                    </template>
                </Campo>

                <Campo etiqueta="Placa" :error="errores.placa">
                    <template #default="{ id }">
                        <input :id="id" v-model="formulario.placa" type="text" placeholder="P 123ABC" :class="CLASE_CONTROL">
                    </template>
                </Campo>

                <Campo
                    etiqueta="Cuántos garrafones caben"
                    :error="errores.capacidad_garrafones"
                    ayuda="Para avisar si se carga de más."
                >
                    <template #default="{ id }">
                        <input :id="id" v-model="formulario.capacidad_garrafones" type="number" min="1" step="1" :class="CLASE_CONTROL">
                    </template>
                </Campo>

                <label v-if="abierto !== 'nuevo'" class="flex items-center gap-3 sm:col-span-3">
                    <input v-model="formulario.activo" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="font-medium text-agua-900">Sigue en uso</span>
                </label>

                <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700 sm:col-span-3">{{ error }}</p>

                <div class="flex flex-wrap gap-3 sm:col-span-3">
                    <button
                        type="submit"
                        :disabled="guardando"
                        class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                    >
                        {{ guardando ? 'Guardando…' : 'Guardar' }}
                    </button>
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                        @click="cerrar"
                    >
                        Cancelar
                    </button>
                </div>
            </form>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="abierto === null ? error : ''"
                :vacio="!vehiculos.length"
                mensaje-vacio="Todavía no hay vehículos."
                @reintentar="cargar"
            >
                <ul class="divide-y divide-slate-100">
                    <li
                        v-for="vehiculo in vehiculos"
                        :key="vehiculo.id"
                        class="flex items-center justify-between gap-4 py-3"
                    >
                        <div class="min-w-0">
                            <p class="truncate font-medium" :class="vehiculo.activo ? 'text-agua-950' : 'text-slate-400'">
                                {{ vehiculo.nombre }}
                                <span v-if="!vehiculo.activo" class="text-xs font-normal">· fuera de uso</span>
                            </p>
                            <p class="text-sm text-slate-500">
                                <span v-if="vehiculo.placa">Placa {{ vehiculo.placa }}</span>
                                <span v-if="vehiculo.placa && vehiculo.capacidad_garrafones"> · </span>
                                <span v-if="vehiculo.capacidad_garrafones">
                                    {{ plural(vehiculo.capacidad_garrafones, 'garrafón', 'garrafones') }}
                                </span>
                            </p>
                        </div>
                        <button
                            type="button"
                            class="shrink-0 text-sm font-medium text-marca-600 hover:text-marca-700"
                            @click="abrir(vehiculo)"
                        >
                            Editar
                        </button>
                    </li>
                </ul>
            </Estado>
        </section>
    </div>
</template>
