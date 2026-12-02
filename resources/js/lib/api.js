import axios from 'axios'

/**
 * Cliente de la API. El token de Sanctum viaja en la cabecera, así que no
 * hacen falta cookies ni CSRF: la misma configuración sirve para el panel
 * del dueño y para la app del repartidor.
 */
export const api = axios.create({
    baseURL: '/api/v1',
    headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    },
})

let alPerderLaSesion = null

/** El router registra aquí qué hacer cuando el servidor rechaza el token. */
export function cuandoCaduqueLaSesion(callback) {
    alPerderLaSesion = callback
}

export function ponerToken(token) {
    if (token) {
        api.defaults.headers.common.Authorization = `Bearer ${token}`
    } else {
        delete api.defaults.headers.common.Authorization
    }
}

api.interceptors.response.use(
    (respuesta) => respuesta,
    (error) => {
        const estado = error.response?.status

        if (estado === 401 && alPerderLaSesion) {
            alPerderLaSesion()
        }

        return Promise.reject(error)
    },
)

/**
 * Los errores de validación campo por campo, para pintarlos junto a su
 * casilla en vez de todos juntos arriba.
 *
 * @returns {Record<string, string>}
 */
export function erroresDeValidacion(error) {
    const errores = error?.response?.data?.errors ?? {}

    return Object.fromEntries(
        Object.entries(errores).map(([campo, mensajes]) => [campo, mensajes[0]]),
    )
}

/**
 * Convierte la respuesta de error en algo que se le pueda enseñar a una
 * persona. El backend ya manda los mensajes en español.
 */
export function mensajeDeError(error, porDefecto = 'No se pudo completar la operación.') {
    const datos = error?.response?.data

    if (datos?.errors) {
        const primero = Object.values(datos.errors)[0]

        if (Array.isArray(primero) && primero.length) {
            return primero[0]
        }
    }

    if (datos?.message) {
        return datos.message
    }

    if (error?.response?.status === 429) {
        return 'Demasiadas peticiones seguidas. Espere un momento.'
    }

    if (!error?.response) {
        return 'No hay conexión con el servidor.'
    }

    return porDefecto
}
