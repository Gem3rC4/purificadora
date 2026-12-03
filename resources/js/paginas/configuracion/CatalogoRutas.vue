<script setup>
import { onMounted, ref } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const rutas = ref([])
const cargando = ref(true)
const error = ref('')

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/rutas', { params: { incluir_inactivas: 1 } })
        rutas.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar las rutas.')
    } finally {
        cargando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Rutas"
            descripcion="Los recorridos de reparto. Cada cliente pertenece a una."
            volver-a="/configuracion"
        >
            <template #acciones>
                <RouterLink
                    to="/configuracion/rutas/nueva"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700"
                >
                    Nueva ruta
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <Estado
            :cargando="cargando"
            :error="error"
            :vacio="!rutas.length"
            mensaje-vacio="Todavía no hay rutas. Sin ellas no se puede cargar un camión."
            @reintentar="cargar"
        >
            <template #accion-vacio>
                <RouterLink
                    to="/configuracion/rutas/nueva"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white"
                >
                    Crear la primera
                </RouterLink>
            </template>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="ruta in rutas"
                    :key="ruta.id"
                    class="flex flex-col gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate font-semibold" :class="ruta.activo ? 'text-agua-950' : 'text-slate-400'">
                                {{ ruta.nombre }}
                            </h2>
                            <p v-if="ruta.descripcion" class="mt-0.5 text-sm text-slate-500">{{ ruta.descripcion }}</p>
                        </div>
                        <span
                            v-if="!ruta.activo"
                            class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-500"
                        >
                            Inactiva
                        </span>
                    </div>

                    <dl class="flex gap-6 text-sm">
                        <div>
                            <dt class="text-slate-500">Repartidor</dt>
                            <dd class="font-medium text-agua-900">{{ ruta.repartidor?.nombre ?? 'Sin asignar' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Clientes</dt>
                            <dd class="font-medium text-agua-900">{{ ruta.clientes ?? 0 }}</dd>
                        </div>
                    </dl>

                    <RouterLink
                        :to="`/configuracion/rutas/${ruta.id}/editar`"
                        class="mt-auto text-sm font-medium text-marca-600 hover:text-marca-700"
                    >
                        Editar ruta
                    </RouterLink>
                </article>
            </div>
        </Estado>
    </div>
</template>
