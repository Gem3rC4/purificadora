/*
 * El service worker de AquaGestión, escrito a mano.
 *
 * Va en la raíz a propósito: un service worker solo controla las
 * páginas que cuelgan de su propia carpeta, y desde /build/ nunca
 * habría visto /ruta, que es donde trabaja el repartidor.
 *
 * Tampoco se precachea una lista de archivos, porque el documento lo
 * rinde Laravel y no es un archivo estático: se guarda lo que se va
 * usando, que para esta app es lo mismo. El repartidor abre la app con
 * señal al cargar el camión; de ahí en adelante ya está todo guardado.
 */

const CACHE = 'aguagestion-v1'

/** La copia del documento que se sirve cuando no hay red. */
const CLAVE_DOCUMENTO = '/__documento__'

self.addEventListener('install', () => {
    self.skipWaiting()
})

self.addEventListener('activate', (evento) => {
    evento.waitUntil(
        (async () => {
            // Se tiran los cachés de versiones anteriores.
            const nombres = await caches.keys()

            await Promise.all(
                nombres.filter((nombre) => nombre !== CACHE).map((nombre) => caches.delete(nombre)),
            )

            await self.clients.claim()
        })(),
    )
})

self.addEventListener('message', (evento) => {
    if (evento.data?.type === 'SKIP_WAITING') {
        self.skipWaiting()
    }
})

self.addEventListener('fetch', (evento) => {
    const peticion = evento.request

    if (peticion.method !== 'GET') {
        return
    }

    const url = new URL(peticion.url)

    // Lo de otro dominio y lo de la API no se toca: la API tiene que
    // fallar de verdad para que la cola sepa que no hay señal.
    if (url.origin !== self.location.origin || url.pathname.startsWith('/api/')) {
        return
    }

    if (peticion.mode === 'navigate') {
        evento.respondWith(servirElDocumento(peticion))

        return
    }

    if (url.pathname.startsWith('/build/') || url.pathname.endsWith('.png')) {
        evento.respondWith(servirUnArchivo(peticion))
    }
})

/**
 * El documento: primero la red, para que una versión nueva entre sola,
 * y si no hay señal, la última copia guardada.
 */
async function servirElDocumento(peticion) {
    const cache = await caches.open(CACHE)

    try {
        const respuesta = await fetch(peticion)

        if (respuesta.ok) {
            await cache.put(CLAVE_DOCUMENTO, respuesta.clone())
        }

        return respuesta
    } catch {
        const guardado = await cache.match(CLAVE_DOCUMENTO)

        if (guardado) {
            return guardado
        }

        return new Response(
            '<!doctype html><meta charset="utf-8"><title>Sin conexión</title>'
            + '<body style="font-family:system-ui;padding:2rem;text-align:center">'
            + '<h1>Sin conexión</h1><p>Abra la aplicación una vez con señal para poder '
            + 'usarla después sin ella.</p>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } },
        )
    }
}

/**
 * Los archivos compilados llevan su hash en el nombre, así que el que
 * está guardado nunca está viejo: se sirve del caché y se repone en
 * segundo plano.
 */
async function servirUnArchivo(peticion) {
    const cache = await caches.open(CACHE)
    const guardado = await cache.match(peticion)

    const traerlo = fetch(peticion)
        .then((respuesta) => {
            if (respuesta.ok) {
                cache.put(peticion, respuesta.clone())
            }

            return respuesta
        })
        .catch(() => guardado)

    return guardado ?? traerlo
}
