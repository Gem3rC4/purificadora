const LOCALE = 'es-GT'

/** Q 1,234.50 */
export function quetzales(monto) {
    return `Q ${Number(monto ?? 0).toLocaleString(LOCALE, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`
}

/** Q 1,235 — para los indicadores grandes, donde los centavos estorban. */
export function quetzalesCorto(monto) {
    return `Q ${Number(monto ?? 0).toLocaleString(LOCALE, {
        maximumFractionDigits: 0,
    })}`
}

export function numero(valor) {
    return Number(valor ?? 0).toLocaleString(LOCALE)
}

/** Lunes, 23 de noviembre de 2026 */
export function fechaLarga(fecha) {
    const texto = new Date(`${fecha}T12:00:00`).toLocaleDateString(LOCALE, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    })

    return texto.charAt(0).toUpperCase() + texto.slice(1)
}

export function horaCorta(fechaHora) {
    if (!fechaHora) {
        return null
    }

    return new Date(fechaHora).toLocaleTimeString(LOCALE, {
        hour: 'numeric',
        minute: '2-digit',
    })
}

/** Buen día / Buenas tardes / Buenas noches, según la hora. */
export function saludo(ahora = new Date()) {
    const hora = ahora.getHours()

    if (hora < 12) {
        return 'Buen día'
    }

    return hora < 19 ? 'Buenas tardes' : 'Buenas noches'
}

export function primerNombre(nombreCompleto) {
    return (nombreCompleto ?? '').trim().split(' ')[0] ?? ''
}

export function iniciales(nombreCompleto) {
    return (nombreCompleto ?? '')
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((parte) => parte.charAt(0).toUpperCase())
        .join('')
}
