<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { enlaceDeMapa, ubicacionDeAhora } from '../../lib/ubicacion'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const router = useRouter()

const clienteId = computed(() => route.params.id ?? null)
const editando = computed(() => Boolean(clienteId.value))

const rutas = ref([])
const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})

const CLASE_CONTROL =
    'w-full rounded-lg border px-3 py-2.5 text-agua-950 placeholder:text-slate-400 focus:ring-2 focus:ring-marca-200 focus:outline-none'

function claseDe(invalido) {
    return [CLASE_CONTROL, invalido ? 'border-red-400' : 'border-slate-300 focus:border-marca-500']
}

const formulario = reactive({
    nombre: '',
    tipo: 'casa',
    codigo: '',
    nit: '',
    telefono: '',
    telefono_alterno: '',
    direccion: '',
    referencia: '',
    municipio: '',
    latitud: '',
    longitud: '',
    ruta_id: '',
    orden_en_ruta: '',
    permite_credito: false,
    limite_credito: '',
    dias_credito: 15,
    limite_garrafones_prestados: '',
    notas: '',
    activo: true,
})

/*
 * Tomar la ubicación con el aparato. Solo sirve estando ahí: si alguien
 * lo toca desde la oficina guardaría el punto de la planta, así que se
 * dice en la ayuda del campo para qué es.
 */
const tomandoUbicacion = ref(false)
const errorDeUbicacion = ref('')

async function tomarUbicacion() {
    tomandoUbicacion.value = true
    errorDeUbicacion.value = ''

    try {
        const { latitud, longitud } = await ubicacionDeAhora()

        formulario.latitud = latitud
        formulario.longitud = longitud
    } catch (e) {
        errorDeUbicacion.value = e.message
    } finally {
        tomandoUbicacion.value = false
    }
}

function quitarUbicacion() {
    formulario.latitud = ''
    formulario.longitud = ''
    errorDeUbicacion.value = ''
}

// Al apagar el crédito se limpia el límite: dejarlo puesto haría creer
// que sigue autorizado.
watch(() => formulario.permite_credito, (permite) => {
    if (!permite) {
        formulario.limite_credito = ''
        formulario.dias_credito = 0
        delete errores.value.limite_credito
    } else if (!formulario.dias_credito) {
        formulario.dias_credito = 15
    }
})

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [respuestaRutas, respuestaCliente] = await Promise.all([
            api.get('/rutas'),
            editando.value ? api.get(`/clientes/${clienteId.value}`) : Promise.resolve(null),
        ])

        rutas.value = respuestaRutas.data.data

        if (respuestaCliente) {
            const cliente = respuestaCliente.data.data

            Object.assign(formulario, {
                nombre: cliente.nombre,
                tipo: cliente.tipo,
                codigo: cliente.codigo ?? '',
                nit: cliente.nit ?? '',
                telefono: cliente.telefono ?? '',
                telefono_alterno: cliente.telefono_alterno ?? '',
                direccion: cliente.direccion ?? '',
                referencia: cliente.referencia ?? '',
                municipio: cliente.municipio ?? '',
                latitud: cliente.latitud ?? '',
                longitud: cliente.longitud ?? '',
                ruta_id: cliente.ruta_id ?? '',
                orden_en_ruta: cliente.orden_en_ruta ?? '',
                permite_credito: cliente.credito.permite,
                limite_credito: cliente.credito.permite ? cliente.credito.limite : '',
                dias_credito: cliente.credito.dias,
                limite_garrafones_prestados: cliente.limite_garrafones_prestados ?? '',
                notas: cliente.notas ?? '',
                activo: cliente.activo,
            })
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar el cliente.')
    } finally {
        cargando.value = false
    }
}

/** Los campos vacíos se mandan como nulos, no como cadenas vacías. */
function cuerpo() {
    const datos = {}

    for (const [campo, valor] of Object.entries(formulario)) {
        datos[campo] = valor === '' ? null : valor
    }

    if (!formulario.permite_credito) {
        datos.limite_credito = 0
        datos.dias_credito = 0
    }

    return datos
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        const { data } = editando.value
            ? await api.put(`/clientes/${clienteId.value}`, cuerpo())
            : await api.post('/clientes', cuerpo())

        await router.push(`/clientes/${data.data.id}`)
    } catch (e) {
        errores.value = erroresDeValidacion(e)

        if (!Object.keys(errores.value).length) {
            error.value = mensajeDeError(e, 'No se pudo guardar el cliente.')
        }

        // Hay que esperar a que Vue pinte los errores: sin esto se busca
        // en el DOM anterior, no se encuentra nada y la página no se mueve.
        await nextTick()

        const primerCampoConError = document.querySelector('[aria-invalid="true"], .border-red-400')

        primerCampoConError?.scrollIntoView({ behavior: 'smooth', block: 'center' })
        primerCampoConError?.focus?.({ preventScroll: true })
    } finally {
        guardando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            :titulo="editando ? 'Editar cliente' : 'Nuevo cliente'"
            :volver-a="editando ? `/clientes/${clienteId}` : '/clientes'"
        />

        <Estado :cargando="cargando" :error="error && cargando ? error : ''" @reintentar="cargar">
            <form class="flex flex-col gap-6" @submit.prevent="guardar">
                <!-- Datos del cliente -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Datos del cliente</h2>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Campo etiqueta="Nombre" requerido :error="errores.nombre" class="sm:col-span-2">
                            <template #default="{ id, invalido }">
                                <input
                                    :id="id"
                                    v-model="formulario.nombre"
                                    type="text"
                                    required
                                    autofocus
                                    placeholder="Tienda Doña Rosa"
                                    :aria-invalid="invalido"
                                    :class="claseDe(invalido)"
                                >
                            </template>
                        </Campo>

                        <Campo etiqueta="Tipo" requerido :error="errores.tipo">
                            <template #default="{ id, invalido }">
                                <select :id="id" v-model="formulario.tipo" :class="claseDe(invalido)">
                                    <option value="casa">Casa</option>
                                    <option value="tienda">Tienda</option>
                                    <option value="empresa">Empresa</option>
                                    <option value="institucion">Institución</option>
                                </select>
                            </template>
                        </Campo>

                        <Campo etiqueta="Código" :error="errores.codigo" ayuda="Opcional, si lleva un correlativo propio.">
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.codigo" type="text" :class="claseDe(invalido)">
                            </template>
                        </Campo>

                        <Campo etiqueta="Teléfono" :error="errores.telefono">
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.telefono" type="tel" placeholder="5555-1234" :class="claseDe(invalido)">
                            </template>
                        </Campo>

                        <Campo etiqueta="Otro teléfono" :error="errores.telefono_alterno">
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.telefono_alterno" type="tel" :class="claseDe(invalido)">
                            </template>
                        </Campo>

                        <Campo etiqueta="NIT" :error="errores.nit">
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.nit" type="text" placeholder="CF" :class="claseDe(invalido)">
                            </template>
                        </Campo>

                        <Campo etiqueta="Municipio" :error="errores.municipio">
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.municipio" type="text" placeholder="Cuilapa" :class="claseDe(invalido)">
                            </template>
                        </Campo>
                    </div>
                </section>

                <!-- Dónde entregar -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Dónde entregar</h2>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Campo etiqueta="Dirección" :error="errores.direccion" class="sm:col-span-2">
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.direccion" type="text" placeholder="Aldea El Molino" :class="claseDe(invalido)">
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Referencia"
                            :error="errores.referencia"
                            ayuda="Lo que le diría al repartidor para encontrarlo."
                            class="sm:col-span-2"
                        >
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.referencia" type="text" placeholder="Frente a la iglesia" :class="claseDe(invalido)">
                            </template>
                        </Campo>

                        <!--
                            El punto en el mapa. En aldea no hay nombres
                            de calle: el repartidor nuevo que no conoce
                            la ruta llega por aquí o no llega.
                        -->
                        <div class="sm:col-span-2">
                            <p class="mb-1 text-sm font-medium text-agua-950">Ubicación en el mapa</p>
                            <div class="flex flex-wrap items-center gap-3">
                                <button
                                    type="button"
                                    :disabled="tomandoUbicacion"
                                    class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-agua-900 transition hover:border-marca-300 disabled:opacity-60"
                                    @click="tomarUbicacion"
                                >
                                    {{ tomandoUbicacion ? 'Tomando…' : 'Usar donde estoy ahora' }}
                                </button>

                                <template v-if="formulario.latitud && formulario.longitud">
                                    <a
                                        :href="enlaceDeMapa(formulario)"
                                        target="_blank"
                                        rel="noopener"
                                        class="text-sm font-semibold text-marca-600 hover:text-marca-700"
                                    >
                                        Ver el punto
                                    </a>
                                    <button
                                        type="button"
                                        class="text-sm font-medium text-slate-500 hover:text-red-700"
                                        @click="quitarUbicacion"
                                    >
                                        Quitar
                                    </button>
                                </template>
                                <span v-else class="text-sm text-slate-500">Sin punto guardado</span>
                            </div>
                            <p v-if="errorDeUbicacion" class="mt-1 text-sm text-red-700">{{ errorDeUbicacion }}</p>
                            <p v-else class="mt-1 text-sm text-slate-500">
                                Tómela con el celular, parado frente a la casa del cliente.
                            </p>
                        </div>

                        <Campo etiqueta="Ruta" :error="errores.ruta_id">
                            <template #default="{ id, invalido }">
                                <select :id="id" v-model="formulario.ruta_id" :class="claseDe(invalido)">
                                    <option value="">Sin ruta asignada</option>
                                    <option v-for="ruta in rutas" :key="ruta.id" :value="ruta.id">{{ ruta.nombre }}</option>
                                </select>
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Orden en la ruta"
                            :error="errores.orden_en_ruta"
                            ayuda="En qué lugar lo visita el repartidor."
                        >
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.orden_en_ruta" type="number" min="1" :class="claseDe(invalido)">
                            </template>
                        </Campo>
                    </div>
                </section>

                <!-- Crédito y garrafones -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Crédito y garrafones</h2>

                    <label class="flex items-start gap-3">
                        <input
                            v-model="formulario.permite_credito"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                        >
                        <span>
                            <span class="font-medium text-agua-900">Se le puede fiar</span>
                            <span class="block text-sm text-slate-500">
                                Si lo activa, hay que indicar hasta cuánto puede deberle.
                            </span>
                        </span>
                    </label>

                    <div v-if="formulario.permite_credito" class="mt-4 grid gap-4 sm:grid-cols-2">
                        <Campo etiqueta="Límite de crédito (Q)" requerido :error="errores.limite_credito">
                            <template #default="{ id, invalido }">
                                <input
                                    :id="id"
                                    v-model="formulario.limite_credito"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    placeholder="1500.00"
                                    :aria-invalid="invalido"
                                    :class="claseDe(invalido)"
                                >
                            </template>
                        </Campo>

                        <Campo
                            etiqueta="Días de crédito"
                            :error="errores.dias_credito"
                            ayuda="A los cuántos días se considera vencido."
                        >
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.dias_credito" type="number" min="0" max="365" :class="claseDe(invalido)">
                            </template>
                        </Campo>
                    </div>

                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <Campo
                            etiqueta="Máximo de garrafones prestados"
                            :error="errores.limite_garrafones_prestados"
                            ayuda="Opcional, para saber cuándo ya lleva demasiados."
                        >
                            <template #default="{ id, invalido }">
                                <input :id="id" v-model="formulario.limite_garrafones_prestados" type="number" min="0" :class="claseDe(invalido)">
                            </template>
                        </Campo>
                    </div>
                </section>

                <!-- Notas y estado -->
                <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <Campo etiqueta="Notas" :error="errores.notas">
                        <template #default="{ id, invalido }">
                            <textarea
                                :id="id"
                                v-model="formulario.notas"
                                rows="3"
                                placeholder="Lo que convenga recordar de este cliente."
                                :class="claseDe(invalido)"
                            />
                        </template>
                    </Campo>

                    <label v-if="editando" class="mt-4 flex items-center gap-3">
                        <input
                            v-model="formulario.activo"
                            type="checkbox"
                            class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                        >
                        <span class="font-medium text-agua-900">Cliente activo</span>
                    </label>
                </section>

                <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">{{ error }}</p>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        :disabled="guardando"
                        class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                    >
                        {{ guardando ? 'Guardando…' : 'Guardar cliente' }}
                    </button>
                    <RouterLink
                        :to="editando ? `/clientes/${clienteId}` : '/clientes'"
                        class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                    >
                        Cancelar
                    </RouterLink>
                </div>
            </form>
        </Estado>
    </div>
</template>
