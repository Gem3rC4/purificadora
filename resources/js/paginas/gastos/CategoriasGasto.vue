<script setup>
import { onMounted, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const categorias = ref([])
const cargando = ref(true)
const error = ref('')

const nombre = ref('')
const esDeRuta = ref(false)
const guardando = ref(false)
const errores = ref({})

const borrandoId = ref(null)
const errorAlBorrar = ref('')

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/categorias-gasto', { params: { incluir_inactivas: 1 } })
        categorias.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar las categorías.')
    } finally {
        cargando.value = false
    }
}

async function agregar() {
    guardando.value = true
    errores.value = {}

    try {
        await api.post('/categorias-gasto', { nombre: nombre.value, es_de_ruta: esDeRuta.value })
        nombre.value = ''
        esDeRuta.value = false
        await cargar()
    } catch (e) {
        errores.value = erroresDeValidacion(e)
    } finally {
        guardando.value = false
    }
}

async function alternarActiva(categoria) {
    try {
        await api.put(`/categorias-gasto/${categoria.id}`, {
            nombre: categoria.nombre,
            es_de_ruta: categoria.es_de_ruta,
            activo: !categoria.activo,
        })
        await cargar()
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cambiar la categoría.')
    }
}

async function borrar(categoria) {
    errorAlBorrar.value = ''

    try {
        await api.delete(`/categorias-gasto/${categoria.id}`)
        borrandoId.value = null
        await cargar()
    } catch (e) {
        errorAlBorrar.value = mensajeDeError(e, 'No se pudo borrar la categoría.')
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Categorías de gasto"
            descripcion="En qué se agrupan los gastos del estado de resultados."
            volver-a="/gastos"
        />

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="agregar">
                <div class="flex min-w-60 flex-1 flex-col gap-1.5">
                    <label for="nombre" class="text-sm font-medium text-agua-900">Nueva categoría</label>
                    <input
                        id="nombre"
                        v-model="nombre"
                        type="text"
                        required
                        placeholder="Mantenimiento de vehículo"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </div>
                <label class="flex items-center gap-2 py-3 text-sm">
                    <input v-model="esDeRuta" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="text-slate-700">Suele gastarse en la ruta</span>
                </label>
                <button
                    type="submit"
                    :disabled="guardando"
                    class="rounded-lg bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                >
                    Agregar
                </button>
                <p v-if="errores.nombre" class="w-full text-sm text-red-600">{{ errores.nombre }}</p>
            </form>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!categorias.length"
                mensaje-vacio="Todavía no hay categorías."
                @reintentar="cargar"
            >
                <ul class="divide-y divide-slate-100">
                    <li v-for="categoria in categorias" :key="categoria.id" class="py-3">
                        <div class="flex items-center justify-between gap-4">
                            <div class="min-w-0">
                                <p class="truncate font-medium" :class="categoria.activo ? 'text-agua-950' : 'text-slate-400'">
                                    {{ categoria.nombre }}
                                    <span v-if="!categoria.activo" class="text-xs font-normal">· desactivada</span>
                                </p>
                                <p v-if="categoria.es_de_ruta" class="text-xs text-slate-500">Gasto de ruta</p>
                            </div>
                            <div class="flex shrink-0 gap-3">
                                <button
                                    type="button"
                                    class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                    @click="alternarActiva(categoria)"
                                >
                                    {{ categoria.activo ? 'Desactivar' : 'Activar' }}
                                </button>
                                <button
                                    type="button"
                                    class="text-sm font-medium text-slate-400 hover:text-red-600"
                                    @click="borrandoId = borrandoId === categoria.id ? null : categoria.id; errorAlBorrar = ''"
                                >
                                    Borrar
                                </button>
                            </div>
                        </div>

                        <div v-if="borrandoId === categoria.id" class="mt-3 flex flex-wrap items-center gap-3 rounded-lg bg-slate-50 p-3">
                            <p class="flex-1 text-sm text-agua-900">¿Borrar «{{ categoria.nombre }}»?</p>
                            <button
                                type="button"
                                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"
                                @click="borrar(categoria)"
                            >
                                Sí, borrar
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900"
                                @click="borrandoId = null"
                            >
                                No
                            </button>
                            <p v-if="errorAlBorrar" role="alert" class="w-full text-sm text-red-600">{{ errorAlBorrar }}</p>
                        </div>
                    </li>
                </ul>
            </Estado>
        </section>
    </div>
</template>
