<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, mensajeDeError } from '../lib/api'
import { usarSesion } from '../almacenes/sesion'
import { fechaLarga, numero, plural, primerNombre, quetzales, quetzalesCorto, saludo } from '../lib/formato'
import TarjetaIndicador from '../componentes/TarjetaIndicador.vue'
import GraficaVentas from '../componentes/GraficaVentas.vue'
import Icono from '../componentes/Icono.vue'

const sesion = usarSesion()
const router = useRouter()

const datos = ref(null)
const cargando = ref(true)
const error = ref('')

/*
 * El buscador de arriba: lo que de verdad se busca desde el inicio es un
 * cliente —«¿cuánto debe Doña Rosa?»—, así que busca clientes y nada
 * más, y el texto del campo lo dice.
 */
const termino = ref('')
const encontrados = ref([])
const buscando = ref(false)
const listaAbierta = ref(false)
let temporizador = null

function alEscribir() {
    clearTimeout(temporizador)
    const texto = termino.value.trim()

    if (texto.length < 2) {
        encontrados.value = []
        listaAbierta.value = false

        return
    }

    // Se espera a que deje de escribir: una consulta por letra sobraría.
    temporizador = setTimeout(() => buscarClientes(texto), 300)
}

async function buscarClientes(texto) {
    buscando.value = true

    try {
        const { data } = await api.get('/clientes', {
            params: { buscar: texto, por_pagina: 6 },
        })

        // Mientras venía la respuesta pudo seguir escribiendo.
        if (termino.value.trim() === texto) {
            encontrados.value = data.data
            listaAbierta.value = true
        }
    } catch {
        // Un buscador que falla se queda callado; el resto de la pantalla sirve.
        encontrados.value = []
    } finally {
        buscando.value = false
    }
}

function abrirCliente(cliente) {
    cerrarBusqueda()
    router.push(`/clientes/${cliente.id}`)
}

/** Enter lleva al listado completo, con el filtro ya puesto. */
function verTodos() {
    const texto = termino.value.trim()

    if (!texto) {
        return
    }

    cerrarBusqueda()
    router.push({ path: '/clientes', query: { buscar: texto } })
}

/*
 * Al salir del buscador se cierra la lista, pero solo si el foco se fue
 * de verdad: si pasó a un resultado, cerrar aquí se comería el clic.
 */
function alSalirDelBuscador(evento) {
    if (!evento.currentTarget.contains(evento.relatedTarget)) {
        listaAbierta.value = false
    }
}

function cerrarBusqueda() {
    clearTimeout(temporizador)
    termino.value = ''
    encontrados.value = []
    listaAbierta.value = false
}

/*
 * La campana lleva a las alertas, que ya están en esta misma pantalla más
 * abajo. En el celular quedan fuera de vista y nadie las encuentra.
 */
const panelDeAlertas = ref(null)

function irALasAlertas() {
    panelDeAlertas.value?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

const ACCIONES = [
    { texto: 'Nueva venta', ruta: '/ventas', principal: true },
    { texto: 'Nuevo pedido', ruta: '/pedidos' },
    { texto: 'Cargar camión / ruta', ruta: '/rutas' },
    { texto: 'Registrar cobro', ruta: '/creditos' },
    { texto: 'Registrar gasto', ruta: '/gastos' },
]

const ESTADOS_DE_RUTA = {
    cargada: { texto: 'Cargada', clase: 'bg-slate-100 text-slate-700' },
    en_ruta: { texto: 'En ruta', clase: 'bg-blue-100 text-blue-700' },
    en_cuadre: { texto: 'En cuadre', clase: 'bg-amber-100 text-amber-800' },
    cerrada: { texto: 'Cerrada', clase: 'bg-slate-100 text-slate-600' },
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/inicio')
        datos.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar la pantalla de inicio.')
    } finally {
        cargando.value = false
    }
}

onMounted(cargar)

const indicadores = computed(() => datos.value?.indicadores)

const variacion = computed(() => {
    const valor = indicadores.value?.ventas_de_hoy?.variacion_vs_semana_pasada

    if (valor === null || valor === undefined) {
        return { nota: 'Sin ventas el mismo día la semana pasada', tono: 'normal' }
    }

    const signo = valor >= 0 ? '↑' : '↓'

    return {
        nota: `${signo} ${Math.abs(valor)}% vs. ${diaDeLaSemanaPasada()}`,
        tono: valor >= 0 ? 'bien' : 'atencion',
    }
})

function diaDeLaSemanaPasada() {
    const hace7 = new Date()
    hace7.setDate(hace7.getDate() - 7)

    return `${hace7.toLocaleDateString('es-GT', { weekday: 'long' })} pasado`
}

/** Lo que el repartidor trae pendiente de entregar, o el faltante. */
function resumenDeCaja(ruta) {
    if (ruta.estado === 'en_ruta' || ruta.estado === 'cargada') {
        return null
    }

    const faltante = Number(ruta.dinero.faltante)

    if (Math.abs(faltante) < 0.01) {
        return { texto: 'Cuadrado', clase: 'bg-emerald-100 text-emerald-700' }
    }

    return faltante > 0
        ? { texto: `Faltan ${quetzales(faltante)}`, clase: 'bg-amber-100 text-amber-800' }
        : { texto: `Sobran ${quetzales(-faltante)}`, clase: 'bg-blue-100 text-blue-700' }
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <!-- Encabezado -->
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm text-slate-500">
                    {{ datos ? fechaLarga(datos.fecha) : '' }}
                </p>
                <h1 class="mt-1 text-3xl font-bold text-agua-950">
                    {{ saludo() }}, {{ primerNombre(sesion.usuario?.nombre) }}
                </h1>
            </div>

            <div class="flex items-center gap-3">
                <div class="relative hidden sm:block" @focusout="alSalirDelBuscador">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                        <Icono nombre="lupa" />
                    </span>
                    <input
                        v-model="termino"
                        type="search"
                        placeholder="Buscar cliente…"
                        aria-label="Buscar cliente"
                        class="w-72 rounded-xl border border-slate-200 bg-white py-2.5 pr-3 pl-10 text-sm placeholder:text-slate-400 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                        @input="alEscribir"
                        @keydown.enter.prevent="verTodos"
                        @keydown.esc="cerrarBusqueda"
                    >

                    <div
                        v-if="listaAbierta"
                        class="absolute top-full right-0 left-0 z-20 mt-2 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg"
                    >
                        <p v-if="!encontrados.length" class="px-4 py-3 text-sm text-slate-500">
                            Ningún cliente con ese nombre.
                        </p>

                        <ul v-else class="divide-y divide-slate-100">
                            <li v-for="cliente in encontrados" :key="cliente.id">
                                <button
                                    type="button"
                                    class="flex w-full items-baseline justify-between gap-3 px-4 py-2.5 text-left transition hover:bg-marca-50"
                                    @click="abrirCliente(cliente)"
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-medium text-agua-950">
                                            {{ cliente.nombre }}
                                        </span>
                                        <span class="block truncate text-xs text-slate-500">
                                            {{ cliente.ruta?.nombre ?? 'Sin ruta' }}
                                        </span>
                                    </span>
                                    <span
                                        v-if="Number(cliente.credito?.saldo) > 0"
                                        class="cifras shrink-0 text-xs font-semibold text-amber-700"
                                    >
                                        debe {{ quetzales(cliente.credito.saldo) }}
                                    </span>
                                </button>
                            </li>
                        </ul>

                        <button
                            type="button"
                            class="block w-full border-t border-slate-100 bg-slate-50 px-4 py-2 text-left text-xs font-semibold text-marca-700 hover:bg-slate-100"
                            @click="verTodos"
                        >
                            Ver todos los que coincidan
                        </button>
                    </div>
                </div>
                <button
                    type="button"
                    aria-label="Ir a las alertas"
                    class="relative rounded-xl border border-slate-200 bg-white p-2.5 text-slate-500 transition hover:text-agua-900"
                    @click="irALasAlertas"
                >
                    <Icono nombre="campana" />
                    <span
                        v-if="datos?.alertas?.length"
                        class="absolute -top-1 -right-1 flex size-4 items-center justify-center rounded-full bg-amber-500 text-[10px] font-bold text-white"
                    >
                        {{ datos.alertas.length }}
                    </span>
                </button>
            </div>
        </header>

        <!-- Acciones rápidas -->
        <nav class="flex flex-wrap gap-3">
            <RouterLink
                v-for="accion in ACCIONES"
                :key="accion.ruta"
                :to="accion.ruta"
                class="rounded-xl px-5 py-3 text-sm font-semibold transition"
                :class="accion.principal
                    ? 'bg-marca-600 text-white hover:bg-marca-700'
                    : 'border border-slate-200 bg-white text-agua-900 hover:border-marca-300 hover:text-marca-700'"
            >
                <span v-if="accion.principal" class="mr-1.5">+</span>{{ accion.texto }}
            </RouterLink>
        </nav>

        <p v-if="error" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">
            {{ error }}
            <button type="button" class="ml-2 font-semibold underline" @click="cargar">Reintentar</button>
        </p>

        <p v-else-if="cargando" class="rounded-2xl bg-white px-4 py-10 text-center text-slate-500 shadow-sm ring-1 ring-slate-200/70">
            Cargando el día…
        </p>

        <template v-else-if="datos">
            <!-- Indicadores -->
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <TarjetaIndicador
                    titulo="Ventas de hoy"
                    :valor="quetzalesCorto(indicadores.ventas_de_hoy.total)"
                    :nota="variacion.nota"
                    :tono="variacion.tono"
                />
                <TarjetaIndicador
                    titulo="Garrafones vendidos"
                    :valor="numero(indicadores.garrafones_vendidos.total)"
                    :nota="`${indicadores.garrafones_vendidos.en_ruta} en ruta · ${indicadores.garrafones_vendidos.en_planta} en planta`"
                />
                <TarjetaIndicador
                    titulo="Créditos por cobrar"
                    :valor="quetzalesCorto(indicadores.creditos_por_cobrar.total)"
                    :nota="indicadores.creditos_por_cobrar.clientes_vencidos
                        ? `${plural(indicadores.creditos_por_cobrar.clientes_vencidos, 'cliente')} con pago vencido`
                        : 'Nadie con pago vencido'"
                    :tono="indicadores.creditos_por_cobrar.clientes_vencidos ? 'atencion' : 'bien'"
                />
                <TarjetaIndicador
                    titulo="Garrafones prestados"
                    :valor="numero(indicadores.garrafones_prestados.total)"
                    :nota="indicadores.garrafones_prestados.sin_devolver_hace_mucho
                        ? `${indicadores.garrafones_prestados.sin_devolver_hace_mucho} sin devolver hace +30 días`
                        : 'Todos con movimiento reciente'"
                    :tono="indicadores.garrafones_prestados.sin_devolver_hace_mucho ? 'atencion' : 'bien'"
                />
            </section>

            <div class="grid gap-6 xl:grid-cols-3">
                <!--
                    Rutas de hoy. «min-w-0» hace falta: sin él la tabla ancha
                    de adentro estira la columna de la rejilla y en el celular
                    se sale la pantalla entera en vez de desplazarse sola.
                -->
                <section class="min-w-0 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 xl:col-span-2">
                    <header class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-lg font-semibold text-agua-950">Rutas de hoy y cuadre de caja</h2>
                        <RouterLink to="/rutas" class="text-sm font-medium text-marca-600 hover:text-marca-700">
                            Ver todas las rutas
                        </RouterLink>
                    </header>

                    <p v-if="!datos.rutas_de_hoy.length" class="py-8 text-center text-slate-500">
                        Todavía no ha salido ninguna ruta hoy.
                    </p>

                    <div v-else class="relative -mx-5 overflow-x-auto px-5">
                        <table class="w-full text-sm md:min-w-[640px]">
                            <thead>
                                <tr class="border-b border-slate-200 text-left text-slate-500">
                                    <th class="pb-3 pr-3 font-medium">Ruta</th>
                                    <th class="hidden pb-3 pr-3 font-medium md:table-cell">Repartidor</th>
                                    <th class="hidden pb-3 pr-3 text-right font-medium md:table-cell">Cargados</th>
                                    <th class="hidden pb-3 pr-3 text-right font-medium md:table-cell">Vendidos</th>
                                    <th class="pb-3 pr-3 text-right font-medium">Debe entregar</th>
                                    <th class="hidden pb-3 pr-3 text-right font-medium md:table-cell">Entregó</th>
                                    <th class="pb-3 font-medium">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="ruta in datos.rutas_de_hoy" :key="ruta.id" class="align-middle">
                                    <td class="py-3 pr-3 font-semibold text-agua-950">
                                        {{ ruta.ruta.nombre }}
                                        <span class="block text-xs font-normal text-slate-500 md:hidden">
                                            {{ ruta.repartidor.nombre }} ·
                                            {{ ruta.garrafones.vendidos_contado + ruta.garrafones.vendidos_credito }}
                                            de {{ ruta.garrafones.cargados }} garrafones
                                        </span>
                                    </td>
                                    <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">{{ ruta.repartidor.nombre }}</td>
                                    <td class="cifras hidden py-3 pr-3 text-right text-slate-700 md:table-cell">
                                        {{ ruta.garrafones.cargados }}
                                    </td>
                                    <td class="cifras hidden py-3 pr-3 text-right text-slate-700 md:table-cell">
                                        {{ ruta.garrafones.vendidos_contado + ruta.garrafones.vendidos_credito }}
                                    </td>
                                    <td class="cifras py-3 pr-3 text-right whitespace-nowrap text-slate-700">
                                        {{ quetzales(ruta.dinero.debe_entregar) }}
                                        <span class="block text-xs text-slate-500 md:hidden">
                                            entregó {{ Number(ruta.dinero.entregado) > 0
                                                ? quetzales(ruta.dinero.entregado)
                                                : '—' }}
                                        </span>
                                    </td>
                                    <td class="cifras hidden py-3 pr-3 text-right whitespace-nowrap text-slate-700 md:table-cell">
                                        {{ Number(ruta.dinero.entregado) > 0 ? quetzales(ruta.dinero.entregado) : '—' }}
                                    </td>
                                    <td class="py-3">
                                        <span
                                            class="inline-block rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap"
                                            :class="(resumenDeCaja(ruta) ?? ESTADOS_DE_RUTA[ruta.estado]).clase"
                                        >
                                            {{ (resumenDeCaja(ruta) ?? ESTADOS_DE_RUTA[ruta.estado]).texto }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Alertas -->
                <section ref="panelDeAlertas" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <h2 class="mb-4 text-lg font-semibold text-agua-950">Alertas</h2>

                    <p v-if="!datos.alertas.length" class="py-8 text-center text-slate-500">
                        Nada que revisar por ahora.
                    </p>

                    <ul v-else class="flex flex-col gap-3">
                        <li v-for="(alerta, indice) in datos.alertas" :key="indice">
                            <!-- Una alerta sin a dónde ir obliga a buscar a mano lo que avisa. -->
                            <component
                                :is="alerta.ir_a ? 'RouterLink' : 'div'"
                                :to="alerta.ir_a"
                                class="flex gap-3 rounded-xl p-3"
                                :class="[
                                    alerta.nivel === 'urgente' ? 'bg-amber-50' : 'bg-slate-50',
                                    alerta.ir_a ? 'transition hover:ring-1 hover:ring-marca-300' : '',
                                ]"
                            >
                                <span
                                    class="mt-1.5 size-2 shrink-0 rounded-full"
                                    :class="alerta.nivel === 'urgente' ? 'bg-amber-500' : 'bg-marca-500'"
                                />
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-agua-950">{{ alerta.titulo }}</p>
                                    <p class="text-sm text-slate-600">{{ alerta.detalle }}</p>
                                </div>
                                <span v-if="alerta.ir_a" class="shrink-0 text-marca-600" aria-hidden="true">›</span>
                            </component>
                        </li>
                    </ul>
                </section>
            </div>

            <div class="grid gap-6 xl:grid-cols-2">
                <GraficaVentas :dias="datos.ventas_ultimos_7_dias" />

                <!-- Pedidos pendientes -->
                <section class="min-w-0 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                    <header class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-lg font-semibold text-agua-950">
                            Pedidos pendientes
                            <span class="font-normal text-slate-500">({{ datos.pedidos_pendientes.length }})</span>
                        </h2>
                        <RouterLink to="/pedidos" class="text-sm font-medium text-marca-600 hover:text-marca-700">
                            Ver todos
                        </RouterLink>
                    </header>

                    <p v-if="!datos.pedidos_pendientes.length" class="py-8 text-center text-slate-500">
                        No hay pedidos esperando.
                    </p>

                    <ul v-else class="divide-y divide-slate-100">
                        <li
                            v-for="pedido in datos.pedidos_pendientes"
                            :key="pedido.id"
                            class="flex items-center justify-between gap-4 py-3"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-agua-950">{{ pedido.cliente.nombre }}</p>
                                <p class="truncate text-sm text-slate-500">
                                    {{ plural(pedido.items.reduce((suma, item) => suma + item.cantidad, 0), 'garrafón', 'garrafones') }}
                                    <template v-if="pedido.cliente.direccion"> · {{ pedido.cliente.direccion }}</template>
                                    · {{ pedido.forma_pago_prevista === 'credito' ? 'Crédito' : 'Contado' }}
                                </p>
                            </div>
                            <RouterLink
                                to="/pedidos"
                                class="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-agua-900 transition hover:border-marca-300 hover:text-marca-700"
                            >
                                Asignar a ruta
                            </RouterLink>
                        </li>
                    </ul>
                </section>
            </div>
        </template>
    </div>
</template>
