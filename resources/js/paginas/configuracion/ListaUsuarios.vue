<script setup>
import { onMounted, ref } from 'vue'
import { usarSesion } from '../../almacenes/sesion'
import { api, mensajeDeError } from '../../lib/api'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const sesion = usarSesion()

const usuarios = ref([])
const cargando = ref(true)
const error = ref('')
const desactivando = ref(null)
const errorAlDesactivar = ref('')

const ETIQUETAS_ROL = {
    superadmin: 'Administrador del sistema',
    admin: 'Administrador',
    operador: 'Mostrador',
    repartidor: 'Repartidor',
}

const LO_QUE_PUEDE = {
    admin: 'Todo: precios, reportes, cuentas y configuración.',
    operador: 'Vende, toma pedidos, cobra y registra gastos.',
    repartidor: 'Solo su ruta del día, desde el celular.',
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/usuarios', { params: { incluir_inactivos: 1 } })
        usuarios.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar las cuentas.')
    } finally {
        cargando.value = false
    }
}

async function desactivar(usuario) {
    errorAlDesactivar.value = ''

    try {
        await api.delete(`/usuarios/${usuario.id}`)
        desactivando.value = null
        await cargar()
    } catch (e) {
        errorAlDesactivar.value = mensajeDeError(e, 'No se pudo desactivar la cuenta.')
    }
}

async function reactivar(usuario) {
    errorAlDesactivar.value = ''

    try {
        await api.put(`/usuarios/${usuario.id}`, {
            name: usuario.nombre,
            email: usuario.email,
            rol: usuario.rol,
            telefono: usuario.telefono,
            activo: true,
        })
        await cargar()
    } catch (e) {
        errorAlDesactivar.value = mensajeDeError(e, 'No se pudo reactivar la cuenta.')
    }
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Cuentas de usuario"
            descripcion="Quién entra al sistema y qué puede hacer dentro."
            volver-a="/configuracion"
        >
            <template #acciones>
                <RouterLink
                    to="/configuracion/usuarios/nuevo"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700"
                >
                    Nueva cuenta
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <Estado
            :cargando="cargando"
            :error="error"
            :vacio="!usuarios.length"
            mensaje-vacio="No hay cuentas."
            @reintentar="cargar"
        >
            <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                <p v-if="errorAlDesactivar" role="alert" class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-red-700">
                    {{ errorAlDesactivar }}
                </p>

                <ul class="divide-y divide-slate-100">
                    <li v-for="usuario in usuarios" :key="usuario.id" class="py-4">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="min-w-0">
                                <p class="font-medium" :class="usuario.activo ? 'text-agua-950' : 'text-slate-400'">
                                    {{ usuario.nombre }}
                                    <span v-if="usuario.id === sesion.usuario?.id" class="text-xs font-normal text-marca-600">
                                        · usted
                                    </span>
                                    <span v-if="!usuario.activo" class="text-xs font-normal">· desactivada</span>
                                </p>
                                <p class="text-sm text-slate-500">{{ usuario.email }}</p>
                                <p class="mt-1 text-sm">
                                    <span class="font-medium text-agua-900">{{ ETIQUETAS_ROL[usuario.rol] ?? usuario.rol }}</span>
                                    <span v-if="LO_QUE_PUEDE[usuario.rol]" class="text-slate-500">
                                        — {{ LO_QUE_PUEDE[usuario.rol] }}
                                    </span>
                                </p>
                            </div>

                            <div class="flex shrink-0 flex-wrap gap-3">
                                <RouterLink
                                    :to="`/configuracion/usuarios/${usuario.id}/editar`"
                                    class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                >
                                    Editar
                                </RouterLink>
                                <button
                                    v-if="usuario.activo && usuario.id !== sesion.usuario?.id"
                                    type="button"
                                    class="text-sm font-medium text-slate-400 hover:text-red-600"
                                    @click="desactivando = desactivando === usuario.id ? null : usuario.id; errorAlDesactivar = ''"
                                >
                                    Desactivar
                                </button>
                                <button
                                    v-else-if="!usuario.activo"
                                    type="button"
                                    class="text-sm font-medium text-emerald-600 hover:text-emerald-700"
                                    @click="reactivar(usuario)"
                                >
                                    Reactivar
                                </button>
                            </div>
                        </div>

                        <div v-if="desactivando === usuario.id" class="mt-3 flex flex-wrap items-center gap-3 rounded-lg bg-slate-50 p-3">
                            <p class="flex-1 text-sm text-agua-900">
                                {{ usuario.nombre }} ya no podrá entrar y se le cierran las sesiones abiertas.
                                Su historial de ventas se conserva.
                            </p>
                            <button
                                type="button"
                                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"
                                @click="desactivar(usuario)"
                            >
                                Sí, desactivar
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900"
                                @click="desactivando = null"
                            >
                                No
                            </button>
                        </div>
                    </li>
                </ul>
            </section>
        </Estado>
    </div>
</template>
