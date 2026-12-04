/**
 * La ubicación del cliente.
 *
 * Las coordenadas se guardaban desde el primer día y no se usaban en
 * ninguna pantalla. Aquí es donde sirven: en una aldea sin nombres de
 * calle, «frente a la iglesia» no lleva a nadie, y un punto en el mapa
 * sí. Si el cliente no tiene punto, se cae a la dirección escrita.
 */

export function tieneUbicacion(cliente) {
    return cliente?.latitud !== null
        && cliente?.latitud !== undefined
        && cliente?.longitud !== null
        && cliente?.longitud !== undefined
}

/** El enlace que abre el mapa del teléfono o del navegador. */
export function enlaceDeMapa(cliente) {
    if (tieneUbicacion(cliente)) {
        return `https://www.google.com/maps/search/?api=1&query=${cliente.latitud},${cliente.longitud}`
    }

    const texto = [cliente?.direccion, cliente?.municipio].filter(Boolean).join(', ')

    return texto
        ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(texto)}`
        : null
}

/**
 * Pide al aparato dónde está. Solo tiene sentido con el celular en la
 * mano, parado frente a la casa del cliente.
 */
export function ubicacionDeAhora() {
    return new Promise((resolver, rechazar) => {
        if (! navigator.geolocation) {
            rechazar(new Error('Este aparato no sabe dar su ubicación.'))

            return
        }

        navigator.geolocation.getCurrentPosition(
            (posicion) => resolver({
                latitud: Number(posicion.coords.latitude.toFixed(7)),
                longitud: Number(posicion.coords.longitude.toFixed(7)),
            }),
            (fallo) => rechazar(new Error(
                fallo.code === fallo.PERMISSION_DENIED
                    ? 'No dio permiso para usar la ubicación.'
                    : 'No se pudo tomar la ubicación. Pruebe al aire libre.',
            )),
            { enableHighAccuracy: true, timeout: 15000 },
        )
    })
}
