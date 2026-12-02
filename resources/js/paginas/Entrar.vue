<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usarSesion } from '../almacenes/sesion'
import { mensajeDeError } from '../lib/api'
import Gota from '../componentes/Gota.vue'

const sesion = usarSesion()
const router = useRouter()
const route = useRoute()

const email = ref('')
const password = ref('')
const verContrasena = ref(false)
const enviando = ref(false)
const error = ref('')

async function entrar() {
    error.value = ''
    enviando.value = true

    try {
        const usuario = await sesion.entrar(email.value, password.value)

        // El repartidor no tiene nada que hacer en la pantalla de inicio.
        const destino = usuario.rol === 'repartidor' ? '/rutas' : (route.query.volver ?? '/')

        await router.push(destino)
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo iniciar sesión.')
        password.value = ''
    } finally {
        enviando.value = false
    }
}
</script>

<template>
    <div class="flex min-h-full items-center justify-center bg-agua-950 px-4 py-12">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex flex-col items-center gap-3 text-center">
                <span class="flex size-14 items-center justify-center rounded-2xl bg-marca-500 text-white">
                    <Gota clase="size-8" />
                </span>
                <div>
                    <h1 class="text-2xl font-bold text-white">AquaGestión</h1>
                    <p class="text-sm text-marca-200">Sistema para purificadoras de agua</p>
                </div>
            </div>

            <form class="flex flex-col gap-5 rounded-2xl bg-white p-6 shadow-xl" @submit.prevent="entrar">
                <div class="flex flex-col gap-1.5">
                    <label for="email" class="text-sm font-medium text-agua-900">Correo</label>
                    <input
                        id="email"
                        v-model="email"
                        type="email"
                        autocomplete="username"
                        required
                        autofocus
                        placeholder="usted@supurificadora.com"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-agua-950 placeholder:text-slate-400 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                    >
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="password" class="text-sm font-medium text-agua-900">Contraseña</label>
                    <div class="relative">
                        <input
                            id="password"
                            v-model="password"
                            :type="verContrasena ? 'text' : 'password'"
                            autocomplete="current-password"
                            required
                            class="w-full rounded-lg border border-slate-300 py-2.5 pr-20 pl-3 text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        >
                        <button
                            type="button"
                            class="absolute inset-y-0 right-0 px-3 text-sm font-medium text-marca-600 hover:text-marca-700"
                            @click="verContrasena = !verContrasena"
                        >
                            {{ verContrasena ? 'Ocultar' : 'Ver' }}
                        </button>
                    </div>
                </div>

                <p
                    v-if="error"
                    role="alert"
                    class="rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700"
                >
                    {{ error }}
                </p>

                <button
                    type="submit"
                    :disabled="enviando"
                    class="w-full rounded-lg bg-marca-600 px-4 py-2.5 font-semibold text-white transition hover:bg-marca-700 focus:ring-2 focus:ring-marca-300 focus:outline-none disabled:opacity-60"
                >
                    {{ enviando ? 'Entrando…' : 'Entrar' }}
                </button>
            </form>

            <p class="mt-6 text-center text-xs text-marca-200/70">
                ¿Olvidó su contraseña? Pídale al administrador que se la cambie.
            </p>
        </div>
    </div>
</template>
