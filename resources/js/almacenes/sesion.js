import { defineStore } from 'pinia'
import { api, ponerToken } from '../lib/api'
import { cuantoFaltaPorEnviar, olvidarTodo } from '../lib/baseLocal'

const CLAVE_TOKEN = 'aguagestion.token'

/**
 * Quién está usando el sistema. El token se guarda en el navegador para
 * que el repartidor no tenga que volver a entrar cada vez que abre la app.
 */
export const usarSesion = defineStore('sesion', {
    state: () => ({
        token: localStorage.getItem(CLAVE_TOKEN),
        usuario: null,
        cargando: false,
    }),

    getters: {
        autenticado: (state) => Boolean(state.token),
        empresa: (state) => state.usuario?.empresa ?? null,
        esRepartidor: (state) => state.usuario?.rol === 'repartidor',
        esAdmin: (state) => ['admin', 'superadmin'].includes(state.usuario?.rol),
        puedeVerElInicio: (state) => ['admin', 'superadmin', 'operador'].includes(state.usuario?.rol),
    },

    actions: {
        /** Reaplica el token guardado al recargar la página. */
        iniciar() {
            ponerToken(this.token)
        },

        async entrar(email, password) {
            const { data } = await api.post('/login', {
                email,
                password,
                dispositivo: navigator.userAgent.slice(0, 100),
            })

            this.token = data.token
            this.usuario = data.usuario
            localStorage.setItem(CLAVE_TOKEN, data.token)
            ponerToken(data.token)

            return this.usuario
        },

        /** Recupera al usuario cuando solo se tiene el token guardado. */
        async cargarPerfil() {
            if (!this.token || this.usuario) {
                return this.usuario
            }

            this.cargando = true

            try {
                const { data } = await api.get('/perfil')
                this.usuario = data.data

                return this.usuario
            } finally {
                this.cargando = false
            }
        },

        /**
         * Cerrar sesión borra el día guardado en el celular, así que
         * primero se avisa si quedó algo sin mandar: serían entregas
         * perdidas.
         */
        async faltaPorEnviar() {
            return cuantoFaltaPorEnviar()
        },

        async salir() {
            try {
                await api.post('/logout')
            } catch {
                // Si el token ya no sirve, igual se cierra del lado del navegador.
            }

            await olvidarTodo()
            this.olvidar()
        },

        olvidar() {
            this.token = null
            this.usuario = null
            localStorage.removeItem(CLAVE_TOKEN)
            ponerToken(null)
        },
    },
})
