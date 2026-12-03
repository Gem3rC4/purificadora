import { defineStore } from 'pinia'
import { api, mensajeDeError } from '../lib/api'
import { baseLocal, ESTADOS, rutaDe } from '../lib/baseLocal'

/**
 * La cola de lo que el repartidor registró en la calle.
 *
 * Todo lo que él hace se guarda primero en el celular y después se
 * intenta mandar. Si hay señal, el viaje dura un instante y ni se nota;
 * si no la hay, queda esperando y se manda solo al volver la cobertura.
 *
 * El servidor es idempotente por uuid, así que reintentar nunca duplica.
 * Lo que sí hay que distinguir es un fallo de red —se reintenta— de un
 * rechazo del negocio —no se reintenta y hay que avisarle a alguien—.
 */
export const usarSincronizacion = defineStore('sincronizacion', {
    state: () => ({
        enLinea: navigator.onLine,
        sincronizando: false,
        pendientes: 0,
        rechazados: 0,
        ultimoEnvio: null,
    }),

    getters: {
        /** Lo que se enseña arriba: «Sin señal · 3 por enviar». */
        leyenda: (state) => {
            if (!state.enLinea) {
                return state.pendientes
                    ? `Sin señal · ${state.pendientes} por enviar`
                    : 'Sin señal'
            }

            if (state.sincronizando) {
                return 'Enviando…'
            }

            if (state.rechazados) {
                return `${state.rechazados} con problema`
            }

            return state.pendientes ? `${state.pendientes} por enviar` : 'Todo enviado'
        },

        hayProblemas: (state) => state.rechazados > 0,
        todoAlDia: (state) => state.enLinea && !state.pendientes && !state.rechazados,
    },

    actions: {
        escuchar() {
            window.addEventListener('online', () => {
                this.enLinea = true
                this.enviar()
            })

            window.addEventListener('offline', () => {
                this.enLinea = false
            })

            // Red intermitente: la señal "online" del navegador miente a
            // menudo en el campo, así que igual se reintenta cada rato.
            setInterval(() => this.enviar(), 30000)

            return this.contar()
        },

        async contar() {
            this.pendientes = await baseLocal.pendientes
                .where('estado')
                .anyOf(ESTADOS.PENDIENTE, ESTADOS.ENVIANDO)
                .count()

            this.rechazados = await baseLocal.pendientes
                .where('estado')
                .equals(ESTADOS.RECHAZADO)
                .count()

            // La pantalla de ruta recuenta lo suyo al oír esto. Se avisa
            // por el navegador para que ningún almacén dependa del otro.
            window.dispatchEvent(new CustomEvent('cola-cambio'))
        },

        /**
         * Mete algo en la cola y trata de mandarlo de una vez. Devuelve
         * el uuid, que es con lo que la pantalla sigue su rastro.
         */
        async encolar(tipo, cuerpo, resumen) {
            const uuid = crypto.randomUUID()

            await baseLocal.pendientes.add({
                uuid,
                tipo,
                cuerpo: { ...cuerpo, uuid },
                resumen,
                estado: ESTADOS.PENDIENTE,
                creadoEn: new Date().toISOString(),
                intentos: 0,
                error: null,
            })

            await this.contar()
            this.enviar()

            return uuid
        },

        async enviar() {
            if (this.sincronizando || !navigator.onLine) {
                return
            }

            this.sincronizando = true

            try {
                const porMandar = await baseLocal.pendientes
                    .where('estado')
                    .anyOf(ESTADOS.PENDIENTE, ESTADOS.ENVIANDO)
                    .sortBy('orden')

                for (const fila of porMandar) {
                    const sigue = await this.mandarUno(fila)

                    // Si se cayó la red, no tiene sentido seguir con el resto.
                    if (!sigue) {
                        break
                    }
                }

                this.ultimoEnvio = new Date().toISOString()
            } finally {
                this.sincronizando = false
                await this.contar()
            }
        },

        /** @returns {boolean} si tiene sentido seguir con los demás. */
        async mandarUno(fila) {
            await baseLocal.pendientes.update(fila.orden, {
                estado: ESTADOS.ENVIANDO,
                intentos: fila.intentos + 1,
            })

            try {
                await api.post(rutaDe(fila.tipo), fila.cuerpo)

                // Llegó: ya no hace falta guardarlo en el celular.
                await baseLocal.pendientes.delete(fila.orden)

                return true
            } catch (error) {
                const estado = error.response?.status

                // Sin respuesta es falta de señal: se vuelve a intentar.
                if (!estado) {
                    await baseLocal.pendientes.update(fila.orden, { estado: ESTADOS.PENDIENTE })
                    this.enLinea = false

                    return false
                }

                // El servidor contestó que no. Reintentar no va a cambiar
                // nada: la ruta se cerró, el cliente ya no existe, lo que
                // sea. Se aparta para que alguien lo mire.
                if (estado >= 400 && estado < 500 && estado !== 429) {
                    await baseLocal.pendientes.update(fila.orden, {
                        estado: ESTADOS.RECHAZADO,
                        error: mensajeDeError(error, 'El servidor no aceptó este registro.'),
                    })

                    return true
                }

                // 429 o error del servidor: se espera y se reintenta.
                await baseLocal.pendientes.update(fila.orden, { estado: ESTADOS.PENDIENTE })

                return false
            }
        },

        async listarRechazados() {
            return baseLocal.pendientes.where('estado').equals(ESTADOS.RECHAZADO).toArray()
        },

        /** Descartar algo que el servidor rechazó, después de verlo. */
        async descartar(orden) {
            await baseLocal.pendientes.delete(orden)
            await this.contar()
        },

        /** Volver a intentarlo, por si lo rechazado ya se corrigió. */
        async reintentar(orden) {
            await baseLocal.pendientes.update(orden, { estado: ESTADOS.PENDIENTE, error: null })
            await this.contar()
            await this.enviar()
        },
    },
})
