<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Campo from '../../componentes/Campo.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const router = useRouter()

const usuarioId = computed(() => route.params.id ?? null)
const editando = computed(() => Boolean(usuarioId.value))

const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const errores = ref({})
const empleados = ref([])

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const formulario = reactive({
    name: '',
    email: '',
    rol: 'operador',
    telefono: '',
    empleado_id: '',
    password: '',
    password_confirmation: '',
    activo: true,
})

/** Cambiar la contraseña de alguien más es su propio trámite. */
const cambio = reactive({ abierto: false, password: '', password_confirmation: '' })
const cambiando = ref(false)
const erroresCambio = ref({})
const contrasenaCambiada = ref(false)

const esRepartidor = computed(() => formulario.rol === 'repartidor')

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [personal, usuario] = await Promise.all([
            api.get('/empleados'),
            editando.value ? api.get(`/usuarios/${usuarioId.value}`) : null,
        ])

        empleados.value = personal.data.data

        if (usuario) {
            const datos = usuario.data.data

            Object.assign(formulario, {
                name: datos.nombre,
                email: datos.email,
                rol: datos.rol,
                telefono: datos.telefono ?? '',
                empleado_id: datos.empleado_id ?? '',
                password: '',
                password_confirmation: '',
                activo: datos.activo,
            })
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la cuenta.')
    } finally {
        cargando.value = false
    }
}

function cuerpo() {
    const datos = {
        name: formulario.name,
        email: formulario.email,
        rol: formulario.rol,
        telefono: formulario.telefono || null,
        empleado_id: formulario.empleado_id || null,
        activo: formulario.activo,
    }

    // Al editar, la contraseña solo va si escribieron una nueva.
    if (!editando.value || formulario.password) {
        datos.password = formulario.password
        datos.password_confirmation = formulario.password_confirmation
    }

    return datos
}

async function guardar() {
    guardando.value = true
    error.value = ''
    errores.value = {}

    try {
        editando.value
            ? await api.put(`/usuarios/${usuarioId.value}`, cuerpo())
            : await api.post('/usuarios', cuerpo())

        await router.push('/configuracion/usuarios')
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo guardar la cuenta.')
    } finally {
        guardando.value = false
    }
}

async function cambiarContrasena() {
    cambiando.value = true
    erroresCambio.value = {}
    contrasenaCambiada.value = false

    try {
        await api.put(`/usuarios/${usuarioId.value}/contrasena`, {
            password: cambio.password,
            password_confirmation: cambio.password_confirmation,
        })

        cambio.abierto = false
        cambio.password = ''
        cambio.password_confirmation = ''
        contrasenaCambiada.value = true
    } catch (e) {
        erroresCambio.value = erroresDeValidacion(e)
    } finally {
        cambiando.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            :titulo="editando ? 'Editar cuenta' : 'Nueva cuenta'"
            volver-a="/configuracion/usuarios"
        />

        <Estado :cargando="cargando" :error="cargando ? error : ''" @reintentar="cargar">
            <div class="flex flex-col gap-6 lg:w-2/3">
                <form class="flex flex-col gap-6" @submit.prevent="guardar">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Quién es</h2>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <Campo etiqueta="Nombre" requerido :error="errores.name" class="sm:col-span-2">
                                <template #default="{ id }">
                                    <input :id="id" v-model="formulario.name" type="text" required autofocus :class="CLASE_CONTROL">
                                </template>
                            </Campo>

                            <Campo
                                etiqueta="Correo"
                                requerido
                                :error="errores.email"
                                ayuda="Con este entra al sistema."
                            >
                                <template #default="{ id }">
                                    <input :id="id" v-model="formulario.email" type="email" required autocomplete="off" :class="CLASE_CONTROL">
                                </template>
                            </Campo>

                            <Campo etiqueta="Teléfono" :error="errores.telefono">
                                <template #default="{ id }">
                                    <input :id="id" v-model="formulario.telefono" type="tel" :class="CLASE_CONTROL">
                                </template>
                            </Campo>
                        </div>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Qué puede hacer</h2>

                        <div class="grid gap-4">
                            <Campo etiqueta="Rol" requerido :error="errores.rol">
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.rol" :class="CLASE_CONTROL">
                                        <option value="admin">Administrador — todo</option>
                                        <option value="operador">Mostrador — vende, cobra y toma pedidos</option>
                                        <option value="repartidor">Repartidor — solo su ruta, desde el celular</option>
                                    </select>
                                </template>
                            </Campo>

                            <Campo
                                etiqueta="A qué empleado corresponde"
                                :error="errores.empleado_id"
                                :ayuda="esRepartidor
                                    ? 'Obligatorio para un repartidor: así sabe el sistema cuál es su ruta.'
                                    : 'Opcional, para ligarlo con la planilla.'"
                            >
                                <template #default="{ id }">
                                    <select :id="id" v-model="formulario.empleado_id" :class="CLASE_CONTROL">
                                        <option value="">Sin ligar</option>
                                        <option v-for="persona in empleados" :key="persona.id" :value="persona.id">
                                            {{ persona.nombre }} — {{ persona.puesto }}
                                        </option>
                                    </select>
                                </template>
                            </Campo>

                            <p
                                v-if="esRepartidor && !formulario.empleado_id"
                                class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800"
                            >
                                Sin empleado ligado, el repartidor entrará pero no verá ninguna ruta.
                            </p>

                            <label v-if="editando" class="flex items-center gap-3 border-t border-slate-100 pt-4">
                                <input v-model="formulario.activo" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                                <span class="font-medium text-agua-900">Puede entrar al sistema</span>
                            </label>
                        </div>
                    </section>

                    <section v-if="!editando" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-1 text-lg font-semibold text-agua-950">Contraseña</h2>
                        <p class="mb-4 text-sm text-slate-500">
                            Póngale una y dígasela. Después podrá cambiársela desde esta misma pantalla.
                        </p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <Campo etiqueta="Contraseña" requerido :error="errores.password">
                                <template #default="{ id }">
                                    <input
                                        :id="id"
                                        v-model="formulario.password"
                                        type="password"
                                        required
                                        autocomplete="new-password"
                                        minlength="8"
                                        :class="CLASE_CONTROL"
                                    >
                                </template>
                            </Campo>

                            <Campo etiqueta="Repítala" requerido>
                                <template #default="{ id }">
                                    <input
                                        :id="id"
                                        v-model="formulario.password_confirmation"
                                        type="password"
                                        required
                                        autocomplete="new-password"
                                        minlength="8"
                                        :class="CLASE_CONTROL"
                                    >
                                </template>
                            </Campo>
                        </div>
                    </section>

                    <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">{{ error }}</p>

                    <div class="flex flex-wrap gap-3">
                        <button
                            type="submit"
                            :disabled="guardando"
                            class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                        >
                            {{ guardando ? 'Guardando…' : editando ? 'Guardar cambios' : 'Crear la cuenta' }}
                        </button>
                        <RouterLink
                            to="/configuracion/usuarios"
                            class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900 transition hover:border-slate-300"
                        >
                            Cancelar
                        </RouterLink>
                    </div>
                </form>

                <section v-if="editando" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="text-lg font-semibold text-agua-950">Contraseña</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Si la olvidó, aquí se le pone otra. Se cierran sus sesiones abiertas y tendrá
                        que volver a entrar.
                    </p>

                    <p v-if="contrasenaCambiada" role="status" class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-emerald-700">
                        Contraseña cambiada. Dígasela y que vuelva a entrar.
                    </p>

                    <button
                        v-if="!cambio.abierto"
                        type="button"
                        class="mt-4 rounded-xl border border-slate-200 px-5 py-2.5 font-semibold text-agua-900 transition hover:border-marca-300"
                        @click="cambio.abierto = true; contrasenaCambiada = false"
                    >
                        Cambiar la contraseña
                    </button>

                    <form v-else class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="cambiarContrasena">
                        <Campo etiqueta="Contraseña nueva" requerido :error="erroresCambio.password">
                            <template #default="{ id }">
                                <input
                                    :id="id"
                                    v-model="cambio.password"
                                    type="password"
                                    required
                                    autocomplete="new-password"
                                    minlength="8"
                                    :class="CLASE_CONTROL"
                                >
                            </template>
                        </Campo>

                        <Campo etiqueta="Repítala" requerido>
                            <template #default="{ id }">
                                <input
                                    :id="id"
                                    v-model="cambio.password_confirmation"
                                    type="password"
                                    required
                                    autocomplete="new-password"
                                    minlength="8"
                                    :class="CLASE_CONTROL"
                                >
                            </template>
                        </Campo>

                        <div class="flex flex-wrap gap-3 sm:col-span-2">
                            <button
                                type="submit"
                                :disabled="cambiando"
                                class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                            >
                                {{ cambiando ? 'Cambiando…' : 'Cambiar contraseña' }}
                            </button>
                            <button
                                type="button"
                                class="rounded-xl border border-slate-200 px-6 py-3 font-semibold text-agua-900"
                                @click="cambio.abierto = false"
                            >
                                Cancelar
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </Estado>
    </div>
</template>
