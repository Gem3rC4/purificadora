import { defineStore } from 'pinia'
import { api, mensajeDeError } from '../lib/api'
import { baseLocal, ESTADOS, TIPOS } from '../lib/baseLocal'
import { usarSincronizacion } from './sincronizacion'

/**
 * El día del repartidor, guardado en el celular.
 *
 * Antes de salir se descarga todo lo que va a necesitar —su jornada, los
 * clientes de su ruta y los precios de cada uno— porque en las aldeas no
 * se puede contar con la señal. A partir de ahí la app trabaja contra el
 * celular y la señal solo sirve para mandar lo registrado.
 */
export const usarRuta = defineStore('ruta', {
    state: () => ({
        jornada: null,
        clientes: [],
        productos: [],
        descargadoEn: null,
        cargando: true,
        error: '',
        /*
         * Lo que este celular vendió y la planta todavía no sabe. Se
         * recalcula leyendo la cola, que vive en IndexedDB: si se
         * guardara aparte, al cerrar y reabrir la app los contadores
         * volverían a los del servidor y dirían que el camión va lleno.
         */
        vendidoEnCola: { garrafones: 0, entregas: 0 },
        escuchandoLaCola: false,
    }),

    getters: {
        hayJornada: (state) => Boolean(state.jornada),

        /** Lo que queda en el camión, contando lo de hoy sin sincronizar. */
        garrafonesQuedan: (state) => {
            if (!state.jornada) {
                return 0
            }

            const cargados = state.jornada.garrafones.cargados
            const vendidosServidor =
                state.jornada.garrafones.vendidos_contado + state.jornada.garrafones.vendidos_credito

            return cargados - vendidosServidor - state.vendidoEnCola.garrafones
        },

        garrafonesVendidos: (state) => {
            if (!state.jornada) {
                return 0
            }

            return (
                state.jornada.garrafones.vendidos_contado +
                state.jornada.garrafones.vendidos_credito +
                state.vendidoEnCola.garrafones
            )
        },

        garrafon: (state) => state.productos.find((p) => p.tipo === 'garrafon') ?? null,
    },

    actions: {
        /** Lee lo que ya está en el celular: funciona sin señal. */
        async cargarDeLocal() {
            const [jornada, clientes, productos, marca] = await Promise.all([
                baseLocal.jornada.toCollection().first(),
                baseLocal.clientes.toArray(),
                baseLocal.productos.toArray(),
                baseLocal.estado.get('descargadoEn'),
            ])

            this.jornada = jornada ?? null
            this.clientes = clientes
            this.productos = productos
            this.descargadoEn = marca?.valor ?? null

            await this.contarLoQueFaltaMandar()

            this.cargando = false

            return this.jornada
        },

        /**
         * Baja el día del servidor. Es lo que hay que hacer antes de
         * salir, con señal todavía.
         */
        async descargarElDia() {
            this.error = ''

            try {
                const { data: jornadas } = await api.get('/jornadas')
                const jornada = jornadas.data[0] ?? null

                if (!jornada) {
                    this.jornada = null
                    await baseLocal.jornada.clear()
                    this.cargando = false

                    return null
                }

                const [clientes, productos] = await Promise.all([
                    api.get('/clientes', {
                        params: {
                            ruta_id: jornada.ruta.id,
                            // Los precios pactados viajan con el cliente:
                            // sin señal no se pueden ir a buscar.
                            con_precios: 1,
                            por_pagina: 200,
                        },
                    }),
                    api.get('/productos', { params: { solo_vendibles: 1 } }),
                ])

                await baseLocal.transaction(
                    'rw',
                    [baseLocal.jornada, baseLocal.clientes, baseLocal.productos, baseLocal.estado],
                    async () => {
                        await baseLocal.jornada.clear()
                        await baseLocal.jornada.put(jornada)

                        await baseLocal.clientes.clear()
                        await baseLocal.clientes.bulkPut(clientes.data.data)

                        await baseLocal.productos.clear()
                        await baseLocal.productos.bulkPut(productos.data.data)

                        await baseLocal.estado.put({
                            clave: 'descargadoEn',
                            valor: new Date().toISOString(),
                        })
                    },
                )

                return this.cargarDeLocal()
            } catch (e) {
                this.error = mensajeDeError(e, 'No se pudo descargar el día.')
                this.cargando = false

                return this.jornada
            }
        },

        /** Al abrir: primero lo del celular, y si hay señal se refresca. */
        async iniciar() {
            if (! this.escuchandoLaCola) {
                window.addEventListener('cola-cambio', () => this.contarLoQueFaltaMandar())
                this.escuchandoLaCola = true
            }

            await this.cargarDeLocal()

            if (navigator.onLine) {
                await this.descargarElDia()
            }
        },

        /**
         * Vuelve a pedir la jornada al servidor. La usa el cierre: su
         * «debe entregar» tiene que ser el de ahora, no el de la mañana.
         */
        async refrescarLaJornada() {
            if (! navigator.onLine || ! this.jornada) {
                return this.jornada
            }

            try {
                const { data } = await api.get(`/jornadas/${this.jornada.id}`)

                this.jornada = data.data
                await baseLocal.jornada.put(data.data)
            } catch {
                // Se sigue con lo que hay guardado.
            }

            return this.jornada
        },

        /**
         * Suma lo que la cola todavía no ha mandado. Es la única fuente
         * de lo vendido sin señal: sobrevive a que se cierre la app y no
         * se pierde si el día se refresca con la cola llena.
         */
        async contarLoQueFaltaMandar() {
            const enCola = await baseLocal.pendientes
                .where('estado')
                .anyOf(ESTADOS.PENDIENTE, ESTADOS.ENVIANDO)
                .toArray()

            const idsGarrafon = this.productos
                .filter((producto) => producto.tipo === 'garrafon')
                .map((producto) => producto.id)

            const ventas = enCola.filter((fila) => fila.tipo === TIPOS.VENTA)

            this.vendidoEnCola = {
                entregas: ventas.length,
                garrafones: ventas.reduce(
                    (suma, fila) =>
                        suma +
                        (fila.cuerpo.items ?? [])
                            .filter((item) => idsGarrafon.includes(item.producto_id))
                            .reduce((parcial, item) => parcial + Number(item.cantidad), 0),
                    0,
                ),
            }
        },

        /**
         * El precio que le toca a este cliente, resuelto en el celular
         * con lo que se descargó.
         */
        precioPara(producto, cliente) {
            const pactado = cliente?.precios_especiales?.find((p) => p.producto_id === producto.id)

            return Number(pactado?.precio ?? producto.precio_base)
        },

        /**
         * Registra una entrega: queda guardada en el celular y sale
         * cuando haya señal. Lo que el repartidor ve se actualiza de
         * una vez, porque para él la entrega ya ocurrió.
         */
        async registrarEntrega({ cliente, lineas, formaPago, envasesEntregados, envasesRecibidos, notas }) {
            const sincronizacion = usarSincronizacion()

            const cuerpo = {
                canal: 'ruta',
                jornada_ruta_id: this.jornada.id,
                forma_pago: formaPago,
                cliente_id: cliente?.id ?? null,
                envases_entregados: envasesEntregados,
                envases_recibidos: envasesRecibidos,
                notas: notas || null,
                creada_en_dispositivo_at: new Date().toISOString(),
                items: lineas.map((linea) => ({
                    producto_id: linea.producto_id,
                    cantidad: linea.cantidad,
                    precio_cobrado: linea.precioTocado ? linea.precio : undefined,
                })),
            }

            const uuid = await sincronizacion.encolar('venta', cuerpo, {
                cliente: cliente?.nombre ?? 'Venta suelta',
                total: lineas.reduce((suma, l) => suma + l.precio * l.cantidad, 0),
            })

            await this.anotarEnElCelular(cliente, envasesEntregados - envasesRecibidos)

            return uuid
        },

        async registrarCobro({ cliente, monto, formaPago, referencia, esAnticipo }) {
            const sincronizacion = usarSincronizacion()

            return sincronizacion.encolar(
                'cobro',
                {
                    cliente_id: cliente.id,
                    jornada_ruta_id: this.jornada.id,
                    monto,
                    forma_pago: formaPago,
                    referencia: referencia || null,
                    es_anticipo: Boolean(esAnticipo),
                },
                { cliente: cliente.nombre, total: monto },
            )
        },

        /**
         * Deja constancia en el celular de lo que acaba de pasar, para
         * que el repartidor lo vea reflejado sin esperar al servidor.
         */
        async anotarEnElCelular(cliente, prestados) {
            await this.contarLoQueFaltaMandar()

            if (cliente && prestados !== 0) {
                await this.guardarCliente(cliente.id, (guardado) => {
                    guardado.garrafones_prestados += prestados
                })
            }
        },

        /**
         * Cambia un cliente en memoria y en IndexedDB a la vez. Si solo
         * se cambiara en memoria, al reabrir la app volvería a decir lo
         * de antes y se le podría cobrar dos veces.
         */
        async guardarCliente(clienteId, cambiar) {
            const enMemoria = this.clientes.find((c) => c.id === clienteId)

            if (! enMemoria) {
                return
            }

            cambiar(enMemoria)

            await baseLocal.clientes.put(JSON.parse(JSON.stringify(enMemoria)))
        },
    },
})
