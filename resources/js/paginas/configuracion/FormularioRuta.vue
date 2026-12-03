<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const router = useRouter()

const rutaId = computed(() => route.params.id ?? null)
const editando = computed(() => Boolean(rutaId.value))

const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})
const repartidores = ref([])

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const formulario = reactive({
    nombre: '',
    descripcion: '',
    repartidor_id: '',
    activo: true,
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [personal, ruta] = await Promise.all([
            api.get('/empleados'),
            editando.value ? api.get(`/rutas/${rutaId.value}`) : null,
        ])

        repartidores.value = personal.data.data.filter(
            (empleado) => ['repartidor', 'ayudante'].includes(empleado.puesto),
        )

        if (ruta) {
            const datos = ruta.data.data

            Object.assign(formulario, {
                nombre: datos.nombre,
                descripcion: datos.descripcion ?? '',
                repartidor_id: datos.repartidor?.id ?? '',
                activo: datos.activo,
            })

            /*
             * Solo vienen los empleados activos. Si la ruta la llevaba
             * alguien que ya no trabaja aquí, hay que agregarlo a la lista
             * o el select lo pondría en «Sin asignar» y al guardar se
             * perdería sin que nadie lo pidiera.
             */
            const asignado = datos.repartidor

            if (asignado && !repartidores.value.some((persona) => persona.id === asignado.id)) {
                repartidores.value.unshift({ ...asignado, nombre: `${asignado.nombre} (ya no trabaja aquí)` })
            }
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la ruta.')
    } finally {
        cargando.value = false
    }
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    const cuerpo = {
        nombre: formulario.nombre,
        descripcion: formulario.descripcion || null,
        repartidor_id: formulario.repartidor_id || null,
        activo: formulario.activo,
    }

    try {
        editando.value
            ? await api.put(`/rutas/${rutaId.value}`, cuerpo)
            : await api.post('/rutas', cuerpo)

        await router.push('/configuracion/rutas')
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo guardar la ruta.')
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            :titulo="editando ? 'Editar ruta' : 'Nueva ruta'"
            volver-a="/configuracion/rutas"
        />

        <Estado :cargando="cargando" :error="cargando ? error : ''" @reintentar="cargar">
            <form class="flex flex-col gap-6 lg:w-2/3" @submit.prevent="guardar">
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <div class="grid gap-4">
                        <Campo etiqueta="Nombre" requerido :error="errores.nombre">
                            <template #default="{ id }">
                                <input
                                    :id="id"
                                    v-model="formulario.nombre"
                                    type="text"
                                    required
                                    autofocus
                                    placeholder="Ruta 1 · Cuilapa centro"
                                    :class="CLASE_CONTROL"
                                >
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Descripción"
                            :error="errores.descripcion"
                            ayuda="Qué zonas cubre, o qué días se recorre."
                        >
                            <template #default="{ id }">
                                <input :id="id" v-model="formulario.descripcion" type="text" :class="CLASE_CONTROL">
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Repartidor de siempre"
                            :error="errores.repartidor_id"
                            ayuda="Sale puesto al cargar el camión, pero se puede cambiar ese día."
                        >
                            <template #default="{ id }">
                                <select :id="id" v-model="formulario.repartidor_id" :class="CLASE_CONTROL">
                                    <option value="">Sin asignar</option>
                                    <option v-for="persona in repartidores" :key="persona.id" :value="persona.id">
                                        {{ persona.nombre }}
                                    </option>
                                </select>
                            </template>
                        </Campo>

                        <p v-if="!repartidores.length" class="text-sm text-slate-500">
                            Todavía no hay repartidores dados de alta.
                            <RouterLink to="/empleados/nuevo" class="font-medium text-marca-600">
                                Agregar uno
                            </RouterLink>
                        </p>

                        <label v-if="editando" class="flex items-start gap-3 border-t border-slate-100 pt-4">
                            <input v-model="formulario.activo" type="checkbox" class="mt-1 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                            <span>
                                <span class="block font-medium text-agua-900">Sigue en uso</span>
                                <span class="block text-sm text-slate-500">
                                    Al desactivarla deja de poder cargarse, pero el historial se conserva.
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
                        {{ guardando ? 'Guardando…' : 'Guardar ruta' }}
                    </button>
                    <RouterLink
                        to="/configuracion/rutas"
                        class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                    >
                        Cancelar
                    </RouterLink>
                </div>
            </form>
        </Estado>
    </div>
</template>
