<script setup>
import { reactive, ref } from 'vue'
import { api, erroresDeValidacion, mensajeDeError } from '../lib/api'
import { usarSesion } from '../almacenes/sesion'
import EncabezadoPagina from '../componentes/EncabezadoPagina.vue'
import Campo from '../componentes/Campo.vue'

/**
 * Mi cuenta: cambiar la propia contraseña.
 *
 * Antes solo el dueño podía cambiar contraseñas, y de las de otros. Un
 * repartidor que sospechara que alguien le vio la suya tenía que ir a
 * pedírselo.
 */
const sesion = usarSesion()

const PUESTOS = {
    superadmin: 'Administrador del sistema',
    admin: 'Administrador',
    operador: 'Mostrador',
    repartidor: 'Repartidor',
}

const CLASE_CONTROL =
    'w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const formulario = reactive({
    actual: '',
    password: '',
    password_confirmation: '',
})

const guardando = ref(false)
const errores = ref({})
const error = ref('')
const listo = ref('')

async function guardar() {
    guardando.value = true
    errores.value = {}
    error.value = ''
    listo.value = ''

    try {
        const { data } = await api.put('/perfil/contrasena', { ...formulario })

        listo.value = data.mensaje
        Object.assign(formulario, { actual: '', password: '', password_confirmation: '' })
    } catch (e) {
        errores.value = erroresDeValidacion(e)
        error.value = mensajeDeError(e, 'No se pudo cambiar la contraseña.')
    } finally {
        guardando.value = false
    }
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Mi cuenta" descripcion="Sus datos y su contraseña." />

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <h2 class="mb-4 text-lg font-semibold text-agua-950">Quién es usted aquí</h2>

            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-slate-500">Nombre</dt>
                    <dd class="font-medium text-agua-950">{{ sesion.usuario?.nombre }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Correo con el que entra</dt>
                    <dd class="font-medium text-agua-950">{{ sesion.usuario?.email }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Purificadora</dt>
                    <dd class="font-medium text-agua-950">{{ sesion.usuario?.empresa?.nombre ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Puesto</dt>
                    <dd class="font-medium text-agua-950">
                        {{ PUESTOS[sesion.usuario?.rol] ?? sesion.usuario?.rol }}
                    </dd>
                </div>
            </dl>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <h2 class="mb-1 text-lg font-semibold text-agua-950">Cambiar mi contraseña</h2>
            <p class="mb-4 text-sm text-slate-500">
                Al cambiarla se cierran las sesiones abiertas en otros aparatos. La de aquí sigue abierta.
            </p>

            <form class="grid max-w-xl gap-4" @submit.prevent="guardar">
                <Campo etiqueta="Su contraseña de ahora" requerido :error="errores.actual">
                    <template #default="{ id }">
                        <input
                            :id="id"
                            v-model="formulario.actual"
                            type="password"
                            autocomplete="current-password"
                            required
                            :class="CLASE_CONTROL"
                        >
                    </template>
                </Campo>

                <Campo
                    etiqueta="Contraseña nueva"
                    requerido
                    ayuda="De ocho letras o números para arriba."
                    :error="errores.password"
                >
                    <template #default="{ id }">
                        <input
                            :id="id"
                            v-model="formulario.password"
                            type="password"
                            autocomplete="new-password"
                            required
                            minlength="8"
                            :class="CLASE_CONTROL"
                        >
                    </template>
                </Campo>

                <Campo etiqueta="Repítala" requerido :error="errores.password_confirmation">
                    <template #default="{ id }">
                        <input
                            :id="id"
                            v-model="formulario.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            required
                            :class="CLASE_CONTROL"
                        >
                    </template>
                </Campo>

                <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">{{ error }}</p>
                <p v-if="listo" class="rounded-xl bg-emerald-50 px-4 py-3 text-emerald-800">{{ listo }}</p>

                <div>
                    <button
                        type="submit"
                        :disabled="guardando"
                        class="rounded-xl bg-marca-600 px-6 py-3 font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                    >
                        {{ guardando ? 'Cambiando…' : 'Cambiar la contraseña' }}
                    </button>
                </div>
            </form>
        </section>
    </div>
</template>
