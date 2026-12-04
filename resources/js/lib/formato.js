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

/**
 * La fecha de un día en «AAAA-MM-DD», leyendo el reloj local.
 *
 * No se usa toISOString() porque convierte a UTC antes de recortar: en
 * Guatemala, a partir de las seis de la tarde devolvía el día siguiente
 * y los listados se filtraban por mañana.
 */
export function comoFecha(fecha = new Date()) {
    const mes = String(fecha.getMonth() + 1).padStart(2, '0')
    const dia = String(fecha.getDate()).padStart(2, '0')

    return `${fecha.getFullYear()}-${mes}-${dia}`
}

/** Hoy, en «AAAA-MM-DD». */
export function hoy() {
    return comoFecha()
}

/** Hace N días, en «AAAA-MM-DD». */
export function haceDias(dias) {
    const fecha = new Date()
    fecha.setDate(fecha.getDate() - dias)

    return comoFecha(fecha)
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

/**
 * El día en que pasó algo, leído en la hora de aquí.
 *
 * El servidor manda el instante en UTC: cortarle los diez primeros
 * caracteres daría el día siguiente para todo lo que pase después de las
 * seis de la tarde.
 */
export function diaDe(fechaHora) {
    if (!fechaHora) {
        return null
    }

    return comoFecha(new Date(fechaHora))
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

/**
 * «1 cliente» o «3 clientes», nunca «1 cliente(s)».
 *
 * Los paréntesis son de formulario, no de alguien hablando, y en una
 * pantalla que se lee de reojo estorban más de lo que ahorran.
 */
export function plural(cantidad, singular, muchos) {
    const n = Number(cantidad) || 0

    return `${numero(n)} ${n === 1 ? singular : muchos ?? `${singular}s`}`
}
