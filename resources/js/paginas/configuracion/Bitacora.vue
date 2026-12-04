<script setup>
import { onMounted, ref } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { haceDias, horaCorta, hoy } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'

/**
 * Quién cambió qué.
 *
 * Con una sola persona de confianza no hace falta; con tres empleados,
 * es la única forma de saber quién le puso a un cliente un precio que no
 * era.
 */
const lineas = ref([])
const meta = ref({ current_page: 1, last_page: 1, total: 0 })
const cargando = ref(true)
const error = ref('')

const filtros = ref({ usuarios: [], sobre: [] })
const desde = ref(haceDias(30))
const hasta = ref(hoy())
const usuarioId = ref('')
const sobre = ref('')

const ACCIONES = {
    creo: 'creó',
    cambio: 'cambió',
    elimino: 'quitó',
}

/** Los nombres de campo como los llamaría una persona. */
const CAMPOS = {
    precio_base: 'precio',
    precio: 'precio',
    costo: 'costo',
    nombre: 'nombre',
    name: 'nombre',
    email: 'correo',
    rol: 'puesto',
    activo: 'activo',
    telefono: 'teléfono',
    limite_credito: 'límite de crédito',
    dias_credito: 'días de crédito',
    permite_credito: 'crédito autorizado',
    salario_base: 'sueldo',
    comision_por_garrafon: 'comisión por garrafón',
    existencia_minima: 'mínimo en bodega',
    contraseña: 'contraseña',
}

function comoTexto(valor) {
    if (valor === null || valor === '') {
        return '—'
    }

    if (valor === true) {
        return 'sí'
    }

    if (valor === false) {
        return 'no'
    }

    return String(valor)
}

async function cargar(pagina = 1) {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/bitacora', {
            params: {
                desde: desde.value || null,
                hasta: hasta.value || null,
                user_id: usuarioId.value || null,
                sobre: sobre.value || null,
                page: pagina,
            },
        })

        lineas.value = data.data
        meta.value = data.meta
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la bitácora.')
    } finally {
        cargando.value = false
    }
}

async function cargarFiltros() {
    try {
        const { data } = await api.get('/bitacora/filtros')
        filtros.value = data.data
    } catch {
        // Sin filtros se sigue pudiendo leer la bitácora entera.
    }
}

onMounted(() => {
    cargar()
    cargarFiltros()
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Bitácora"
            descripcion="Quién cambió qué y cuándo."
            volver-a="/configuracion"
        />

        <section class="flex flex-wrap items-end gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Desde</span>
                <input v-model="desde" type="date" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Hasta</span>
                <input v-model="hasta" type="date" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Quién</span>
                <select v-model="usuarioId" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Cualquiera</option>
                    <option v-for="u in filtros.usuarios" :key="u.id" :value="u.id">{{ u.nombre }}</option>
                </select>
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Qué</span>
                <select v-model="sobre" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Todo</option>
                    <option v-for="cosa in filtros.sobre" :key="cosa" :value="cosa">{{ cosa }}</option>
                </select>
            </label>
            <button
                type="button"
                class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900 transition hover:border-marca-300"
                @click="cargar(1)"
            >
                Buscar
            </button>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!lineas.length"
                mensaje-vacio="No hay nada anotado en estas fechas."
                @reintentar="cargar(1)"
            >
                <ul class="flex flex-col divide-y divide-slate-100">
                    <li v-for="linea in lineas" :key="linea.id" class="py-3">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <p class="font-medium text-agua-950">
                                {{ linea.usuario?.nombre ?? 'Alguien' }}
                                {{ ACCIONES[linea.accion] ?? linea.accion }}
                                {{ linea.sobre }}
                                <span v-if="linea.titulo" class="text-slate-600">«{{ linea.titulo }}»</span>
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ new Date(linea.fecha_hora).toLocaleDateString('es-GT') }}
                                · {{ horaCorta(linea.fecha_hora) }}
                            </p>
                        </div>

                        <ul v-if="linea.cambios" class="mt-1 flex flex-col gap-0.5 text-sm text-slate-600">
                            <li v-for="(valores, campo) in linea.cambios" :key="campo">
                                {{ CAMPOS[campo] ?? campo }}:
                                <span class="text-slate-500">{{ comoTexto(valores.antes) }}</span>
                                →
                                <span class="font-medium text-agua-900">{{ comoTexto(valores.despues) }}</span>
                            </li>
                        </ul>
                    </li>
                </ul>

                <Paginacion
                    :pagina="meta.current_page"
                    :ultima-pagina="meta.last_page"
                    :total="meta.total"
                    nombre="cambios"
                    @ir="cargar"
                />
            </Estado>
        </section>
    </div>
</template>
