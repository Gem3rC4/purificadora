<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { numero, plural, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'

const sesion = usarSesion()

const pedidos = ref([])
const rutas = ref([])
const jornadasDeHoy = ref([])
const pagina = ref(1)
const ultimaPagina = ref(1)
const total = ref(0)
const cargando = ref(true)
const error = ref('')

const estado = ref('')
const soloPendientes = ref(true)

const abierto = ref(null)
const accion = ref(null)
const destino = ref('')
const motivo = ref('')
const guardando = ref(false)
const errorDeAccion = ref('')

const ESTADOS = {
    pendiente: { texto: 'Pendiente', clase: 'bg-amber-100 text-amber-800' },
    asignado: { texto: 'Asignado', clase: 'bg-blue-100 text-blue-700' },
    entregado: { texto: 'Entregado', clase: 'bg-emerald-100 text-emerald-700' },
    cancelado: { texto: 'Cancelado', clase: 'bg-slate-100 text-slate-500' },
}

const ORIGENES = {
    whatsapp: 'WhatsApp',
    llamada: 'Llamada',
    mostrador: 'Mostrador',
    ruta: 'En ruta',
    portal: 'Portal',
    rutina: 'De rutina',
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/pedidos', {
            params: {
                estado: estado.value || undefined,
                pendientes: !estado.value && soloPendientes.value ? 1 : undefined,
                page: pagina.value,
            },
        })

        pedidos.value = data.data
        ultimaPagina.value = data.meta.last_page
        total.value = data.meta.total
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los pedidos.')
    } finally {
        cargando.value = false
    }
}

async function cargarDestinos() {
    try {
        const [r, j] = await Promise.all([api.get('/rutas'), api.get('/jornadas')])
        rutas.value = r.data.data
        // Solo sirve mandar el pedido a un camión que todavía anda afuera.
        jornadasDeHoy.value = j.data.data.filter((x) => ['cargada', 'en_ruta'].includes(x.estado))
    } catch {
        // Sin esto solo se pierde el desplegable de asignación.
    }
}

watch([estado, soloPendientes], () => {
    pagina.value = 1
    cargar()
})

function abrir(pedido, cual) {
    abierto.value = abierto.value === pedido.id && accion.value === cual ? null : pedido.id
    accion.value = cual
    destino.value = ''
    motivo.value = ''
    errorDeAccion.value = ''
}

async function asignar(pedido) {
    guardando.value = true
    errorDeAccion.value = ''

    try {
        const [tipo, id] = destino.value.split(':')

        await api.put(`/pedidos/${pedido.id}/asignar`, {
            ruta_id: tipo === 'ruta' ? Number(id) : undefined,
            jornada_ruta_id: tipo === 'jornada' ? Number(id) : undefined,
        })

        abierto.value = null
        await cargar()
    } catch (e) {
        errorDeAccion.value = mensajeDeError(e, 'No se pudo asignar el pedido.')
    } finally {
        guardando.value = false
    }
}

async function cancelar(pedido) {
    guardando.value = true
    errorDeAccion.value = ''

    try {
        await api.put(`/pedidos/${pedido.id}/cancelar`, { motivo: motivo.value || null })
        abierto.value = null
        await cargar()
    } catch (e) {
        errorDeAccion.value = mensajeDeError(e, 'No se pudo cancelar el pedido.')
    } finally {
        guardando.value = false
    }
}

const garrafonesPedidos = computed(() =>
    pedidos.value
        .filter((p) => ['pendiente', 'asignado'].includes(p.estado))
        .reduce((suma, p) => suma + p.items.reduce((s, i) => s + i.cantidad, 0), 0),
)

function irA(nueva) {
    pagina.value = nueva
    cargar()
}

onMounted(() => {
    cargar()
    cargarDestinos()
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Pedidos"
            descripcion="Lo que los clientes pidieron por WhatsApp o por teléfono."
        >
            <template #acciones>
                <RouterLink
                    v-if="!sesion.esRepartidor"
                    to="/pedidos/rutinas"
                    class="rounded-xl border border-slate-200 px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300"
                >
                    Pedidos de rutina
                </RouterLink>
                <RouterLink
                    to="/pedidos/nuevo"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                >
                    + Anotar pedido
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-center gap-4">
                <select
                    v-model="estado"
                    aria-label="Filtrar por estado"
                    class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                >
                    <option value="">Pendientes y asignados</option>
                    <option v-for="(valor, clave) in ESTADOS" :key="clave" :value="clave">{{ valor.texto }}</option>
                </select>

                <p v-if="garrafonesPedidos > 0" class="text-sm text-slate-500">
                    Por entregar:
                    <span class="cifras font-semibold text-agua-950">{{ plural(garrafonesPedidos, 'garrafón', 'garrafones') }}</span>
                </p>
            </div>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!pedidos.length"
                mensaje-vacio="No hay pedidos esperando."
                texto-cargando="Cargando pedidos…"
                @reintentar="cargar"
            >
                <div class="relative -mx-5 overflow-x-auto px-5">
                    <table class="w-full text-sm md:min-w-[780px]">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-slate-500">
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Número</th>
                                <th class="pb-3 pr-3 font-medium">Cliente</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Pedido</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Entrega</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Ruta</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Estado</th>
                                <th class="pb-3 font-medium"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template v-for="pedido in pedidos" :key="pedido.id">
                                <tr>
                                    <td class="hidden py-3 pr-3 md:table-cell">
                                        <span class="font-semibold text-agua-950">{{ pedido.numero }}</span>
                                        <span class="block text-xs text-slate-500">{{ ORIGENES[pedido.origen] }}</span>
                                    </td>
                                    <td class="py-3 pr-3">
                                        <RouterLink
                                            :to="`/clientes/${pedido.cliente.id}`"
                                            class="font-medium text-agua-950 hover:text-marca-700"
                                        >
                                            {{ pedido.cliente.nombre }}
                                        </RouterLink>
                                        <span class="block text-xs text-slate-500">
                                            {{ pedido.direccion_entrega ?? pedido.cliente.direccion ?? 'Sin dirección' }}
                                        </span>
                                        <span class="block text-xs text-slate-500 md:hidden">
                                            {{ pedido.items.reduce((s, i) => s + i.cantidad, 0) }} garrafones ·
                                            {{ quetzales(pedido.total_estimado) }} ·
                                            {{ pedido.forma_pago_prevista === 'credito' ? 'crédito' : 'contado' }}
                                        </span>
                                        <span class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-slate-500 md:hidden">
                                            <span class="rounded-full px-2 py-0.5 font-semibold" :class="ESTADOS[pedido.estado].clase">
                                                {{ ESTADOS[pedido.estado].texto }}
                                            </span>
                                            <span>{{ pedido.numero }}</span>
                                            <span v-if="pedido.ruta?.nombre">{{ pedido.ruta.nombre }}</span>
                                        </span>
                                    </td>
                                    <td class="hidden py-3 pr-3 md:table-cell">
                                        <span class="cifras font-medium text-agua-950">
                                            {{ pedido.items.reduce((s, i) => s + i.cantidad, 0) }}
                                        </span>
                                        <span class="text-slate-600"> garrafones</span>
                                        <span class="block text-xs text-slate-500">
                                            {{ quetzales(pedido.total_estimado) }} ·
                                            {{ pedido.forma_pago_prevista === 'credito' ? 'crédito' : 'contado' }}
                                        </span>
                                    </td>
                                    <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">
                                        {{ pedido.fecha_entrega
                                            ? new Date(`${pedido.fecha_entrega.slice(0, 10)}T12:00`).toLocaleDateString('es-GT')
                                            : '—' }}
                                    </td>
                                    <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">{{ pedido.ruta?.nombre ?? '—' }}</td>
                                    <td class="hidden py-3 pr-3 md:table-cell">
                                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="ESTADOS[pedido.estado].clase">
                                            {{ ESTADOS[pedido.estado].texto }}
                                        </span>
                                    </td>
                                    <td class="py-3 text-right align-top md:whitespace-nowrap">
                                        <template v-if="['pendiente', 'asignado'].includes(pedido.estado) && !sesion.esRepartidor">
                                            <button
                                                type="button"
                                                class="block w-full text-right text-sm font-medium whitespace-nowrap text-marca-600 hover:text-marca-700 md:inline md:w-auto"
                                                @click="abrir(pedido, 'asignar')"
                                            >
                                                Asignar a ruta
                                            </button>
                                            <button
                                                type="button"
                                                class="mt-1 block w-full text-right text-sm font-medium whitespace-nowrap text-slate-400 hover:text-red-600 md:mt-0 md:ml-3 md:inline md:w-auto"
                                                @click="abrir(pedido, 'cancelar')"
                                            >
                                                Cancelar
                                            </button>
                                        </template>
                                    </td>
                                </tr>

                                <tr v-if="abierto === pedido.id">
                                    <td colspan="7" class="bg-slate-50 px-3 py-4">
                                        <form
                                            v-if="accion === 'asignar'"
                                            class="flex flex-wrap items-end gap-3"
                                            @submit.prevent="asignar(pedido)"
                                        >
                                            <div class="flex min-w-60 flex-1 flex-col gap-1.5">
                                                <label :for="`destino-${pedido.id}`" class="text-sm font-medium text-agua-900">
                                                    ¿A qué ruta va?
                                                </label>
                                                <select
                                                    :id="`destino-${pedido.id}`"
                                                    v-model="destino"
                                                    required
                                                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                                >
                                                    <option value="">Elija destino</option>
                                                    <optgroup v-if="jornadasDeHoy.length" label="Camiones que andan afuera hoy">
                                                        <option v-for="j in jornadasDeHoy" :key="`j${j.id}`" :value="`jornada:${j.id}`">
                                                            {{ j.ruta.nombre }} · {{ j.repartidor.nombre }}
                                                        </option>
                                                    </optgroup>
                                                    <optgroup label="Para otro día">
                                                        <option v-for="r in rutas" :key="`r${r.id}`" :value="`ruta:${r.id}`">
                                                            {{ r.nombre }}
                                                        </option>
                                                    </optgroup>
                                                </select>
                                            </div>
                                            <button
                                                type="submit"
                                                :disabled="guardando"
                                                class="rounded-lg bg-marca-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                                            >
                                                {{ guardando ? 'Asignando…' : 'Asignar' }}
                                            </button>
                                            <button type="button" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900" @click="abierto = null">
                                                Cerrar
                                            </button>
                                            <p v-if="errorDeAccion" role="alert" class="w-full text-sm text-red-600">{{ errorDeAccion }}</p>
                                        </form>

                                        <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="cancelar(pedido)">
                                            <div class="flex min-w-60 flex-1 flex-col gap-1.5">
                                                <label :for="`motivo-${pedido.id}`" class="text-sm font-medium text-agua-900">
                                                    ¿Por qué se cancela?
                                                </label>
                                                <input
                                                    :id="`motivo-${pedido.id}`"
                                                    v-model="motivo"
                                                    type="text"
                                                    placeholder="Ya no lo quiso"
                                                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                                >
                                            </div>
                                            <button
                                                type="submit"
                                                :disabled="guardando"
                                                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700 disabled:opacity-60"
                                            >
                                                {{ guardando ? 'Cancelando…' : 'Sí, cancelar' }}
                                            </button>
                                            <button type="button" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900" @click="abierto = null">
                                                No
                                            </button>
                                            <p v-if="errorDeAccion" role="alert" class="w-full text-sm text-red-600">{{ errorDeAccion }}</p>
                                        </form>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    <Paginacion :pagina="pagina" :ultima-pagina="ultimaPagina" :total="total" nombre="pedidos" @ir="irA" />
                </div>
            </Estado>
        </section>
    </div>
</template>
