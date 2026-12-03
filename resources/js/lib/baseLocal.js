import Dexie from 'dexie'

/**
 * La base que vive en el celular del repartidor.
 *
 * Guarda dos cosas distintas: el paquete del día, que se descarga al
 * salir y solo se lee, y la cola de lo que él registró y todavía no ha
 * llegado al servidor. La cola es la que no se puede perder.
 */
export const baseLocal = new Dexie('aguagestion')

baseLocal.version(1).stores({
    // Catálogos del día. La clave es el id del servidor.
    clientes: 'id, nombre, ruta_id',
    productos: 'id',
    jornada: 'id',

    // Lo que falta mandar. `uuid` lo genera el celular y es lo que hace
    // que un reintento no duplique nada del otro lado.
    pendientes: '++orden, uuid, estado, tipo',

    // Un solo registro con la fecha de la última descarga.
    estado: 'clave',
})

export const ESTADOS = {
    PENDIENTE: 'pendiente',
    ENVIANDO: 'enviando',
    RECHAZADO: 'rechazado',
}

/** Los tipos de cosa que el repartidor puede registrar en la calle. */
export const TIPOS = {
    VENTA: 'venta',
    COBRO: 'cobro',
    PEDIDO: 'pedido',
    GASTO: 'gasto',
}

const RUTAS = {
    [TIPOS.VENTA]: '/ventas',
    [TIPOS.COBRO]: '/cobros',
    [TIPOS.PEDIDO]: '/pedidos',
    [TIPOS.GASTO]: '/gastos',
}

export function rutaDe(tipo) {
    return RUTAS[tipo]
}

/** Vacía todo: al cerrar sesión no se deja el día de otro en el celular. */
export async function olvidarTodo() {
    await baseLocal.transaction(
        'rw',
        [baseLocal.clientes, baseLocal.productos, baseLocal.jornada, baseLocal.pendientes, baseLocal.estado],
        async () => {
            await Promise.all([
                baseLocal.clientes.clear(),
                baseLocal.productos.clear(),
                baseLocal.jornada.clear(),
                baseLocal.pendientes.clear(),
                baseLocal.estado.clear(),
            ])
        },
    )
}

/**
 * Lo que queda sin mandar. Se consulta antes de cerrar sesión: perder
 * entregas registradas sería perder dinero.
 */
export async function cuantoFaltaPorEnviar() {
    return baseLocal.pendientes.where('estado').notEqual(ESTADOS.RECHAZADO).count()
}
