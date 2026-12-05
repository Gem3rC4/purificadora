<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, erroresDeValidacion, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { numero, plural, quetzales } from '../../lib/formato'
import { enlaceDeMapa, tieneUbicacion } from '../../lib/ubicacion'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const sesion = usarSesion()

const cliente = ref(null)
const cuenta = ref(null)
const garrafones = ref([])
const cargando = ref(true)
const error = ref('')

const TIPOS = {
    casa: 'Casa',
    tienda: 'Tienda',
    empresa: 'Empresa',
    institucion: 'Institución',
}

const TIPOS_DE_GARRAFON = {
    prestamo: { texto: 'Se llevó', clase: 'text-amber-700' },
    devolucion: { texto: 'Devolvió', clase: 'text-emerald-700' },
    perdida: { texto: 'Dados por perdidos', clase: 'text-red-700' },
    cobrado: { texto: 'Cobrados', clase: 'text-slate-600' },
    ajuste: { texto: 'Ajuste', clase: 'text-slate-600' },
}

const TIPOS_DE_MOVIMIENTO = {
    cargo: { texto: 'Fiado', clase: 'text-amber-700' },
    abono: { texto: 'Abono', clase: 'text-emerald-700' },
    ajuste: { texto: 'Ajuste', clase: 'text-slate-600' },
}

/*
 * Los precios pactados: lo que hace que a un mayorista, a una tienda o a
 * una oficina se le cobre distinto del precio de lista. Manda sobre el
 * precio base del producto, y el repartidor lo ve ya resuelto.
 */
/*
 * Cuándo compró por última vez. Un mes sin pedir es la señal de que el
 * cliente se está yendo, así que se pinta distinto a partir de ahí.
 */
const DIAS_SIN_COMPRAR = 30

const ultimaCompra = computed(() => {
    const dias = cliente.value?.dias_sin_comprar

    if (dias === null || dias === undefined) {
        return 'Nunca ha comprado'
    }

    if (dias === 0) {
        return 'Hoy'
    }

    return dias === 1 ? 'Ayer' : `hace ${numero(dias)} días`
})

const seEstaPerdiendo = computed(() => {
    const dias = cliente.value?.dias_sin_comprar

    return dias === null || dias === undefined || dias >= DIAS_SIN_COMPRAR
})

const precios = ref({ abierto: false, lista: [], guardando: false, error: '', guardado: false })
const productos = ref([])

/*
 * El pedido de rutina.
 *
 * `guardada` es lo que hay en el servidor; lo demás es el formulario.
 * Se separan para que cancelar no deje en pantalla algo que nunca se
 * guardó.
 */
const DIAS = [
    { numero: 1, corto: 'Lun', largo: 'lunes' },
    { numero: 2, corto: 'Mar', largo: 'martes' },
    { numero: 3, corto: 'Mié', largo: 'miércoles' },
    { numero: 4, corto: 'Jue', largo: 'jueves' },
    { numero: 5, corto: 'Vie', largo: 'viernes' },
    { numero: 6, corto: 'Sáb', largo: 'sábado' },
    { numero: 7, corto: 'Dom', largo: 'domingo' },
]

const rutina = ref({
    abierto: false,
    guardada: null,
    dias: [],
    cantidades: {},
    activo: true,
    guardando: false,
    error: '',
})

const productosVendibles = computed(() => productos.value)

/** «Los martes y los viernes», no «[2,5]». */
const diasEnPalabras = computed(() => {
    const nombres = (rutina.value.guardada?.dias ?? [])
        .map((numero) => DIAS.find((dia) => dia.numero === numero)?.largo)
        .filter(Boolean)

    if (! nombres.length) {
        return 'Sin días'
    }

    if (nombres.length === 1) {
        return `Los ${nombres[0]}`
    }

    return `Los ${nombres.slice(0, -1).join(', ')} y los ${nombres.at(-1)}`
})

function abrirRutina() {
    const guardada = rutina.value.guardada

    rutina.value = {
        ...rutina.value,
        abierto: true,
        error: '',
        dias: [...(guardada?.dias ?? [])],
        activo: guardada ? guardada.activo : true,
        cantidades: Object.fromEntries(
            productos.value.map((producto) => [
                producto.id,
                guardada?.items.find((item) => item.producto_id === producto.id)?.cantidad ?? '',
            ]),
        ),
    }
}

async function guardarRutina() {
    const items = Object.entries(rutina.value.cantidades)
        .filter(([, cantidad]) => Number(cantidad) > 0)
        .map(([productoId, cantidad]) => ({
            producto_id: Number(productoId),
            cantidad: Number(cantidad),
        }))

    if (! rutina.value.dias.length) {
        rutina.value.error = 'Escoja al menos un día de la semana.'

        return
    }

    if (! items.length) {
        rutina.value.error = 'Diga qué se le deja y cuánto.'

        return
    }

    rutina.value.guardando = true
    rutina.value.error = ''

    try {
        const { data } = await api.put(`/clientes/${route.params.id}/rutina`, {
            dias: rutina.value.dias,
            forma_pago_prevista: cliente.value.credito.permite ? 'credito' : 'contado',
            activo: rutina.value.activo,
            items,
        })

        rutina.value.guardada = data.data
        rutina.value.abierto = false
    } catch (e) {
        const errores = erroresDeValidacion(e)
        rutina.value.error = Object.values(errores)[0]
            ?? mensajeDeError(e, 'No se pudo guardar la rutina.')
    } finally {
        rutina.value.guardando = false
    }
}

async function quitarRutina() {
    rutina.value.guardando = true
    rutina.value.error = ''

    try {
        await api.delete(`/clientes/${route.params.id}/rutina`)

        rutina.value.guardada = null
        rutina.value.abierto = false
    } catch (e) {
        rutina.value.error = mensajeDeError(e, 'No se pudo quitar la rutina.')
    } finally {
        rutina.value.guardando = false
    }
}

function abrirPrecios() {
    precios.value = {
        abierto: true,
        guardando: false,
        error: '',
        guardado: false,
        lista: productos.value.map((producto) => ({
            producto_id: producto.id,
            nombre: producto.nombre,
            precio_base: producto.precio_base,
            // Vacío significa «cóbrele el precio de lista».
            precio: cliente.value.precios_especiales
                ?.find((pactado) => pactado.producto_id === producto.id)?.precio ?? '',
        })),
    }
}

async function guardarPrecios() {
    precios.value.guardando = true
    precios.value.error = ''
    precios.value.guardado = false

    try {
        const { data } = await api.put(`/clientes/${route.params.id}/precios`, {
            precios: precios.value.lista
                .filter((fila) => fila.precio !== '' && fila.precio !== null)
                .map((fila) => ({ producto_id: fila.producto_id, precio: Number(fila.precio) })),
        })

        cliente.value.precios_especiales = data.data.precios_especiales
        precios.value.abierto = false
        precios.value.guardado = true
    } catch (e) {
        const errores = erroresDeValidacion(e)
        precios.value.error = Object.values(errores)[0]
            ?? mensajeDeError(e, 'No se pudieron guardar los precios.')
    } finally {
        precios.value.guardando = false
    }
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [ficha, estadoCuenta, envases, catalogo] = await Promise.all([
            api.get(`/clientes/${route.params.id}`),
            api.get(`/clientes/${route.params.id}/estado-cuenta`),
            api.get(`/clientes/${route.params.id}/garrafones`, { params: { por_pagina: 15 } }),
            api.get('/productos', { params: { solo_vendibles: 1 } }),
        ])

        cliente.value = ficha.data.data
        cuenta.value = estadoCuenta.data
        garrafones.value = envases.data.data
        productos.value = catalogo.data.data

        // La rutina es de oficina: al repartidor no se le pide.
        if (! sesion.esRepartidor) {
            const { data } = await api.get(`/clientes/${route.params.id}/rutina`)

            rutina.value.guardada = data.data
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar el cliente.')
    } finally {
        cargando.value = false
    }
}

const resumen = computed(() => cuenta.value?.resumen)

/** Lo que de verdad importa de un cliente, en tres cifras. */
const cifras = computed(() => {
    if (!resumen.value) {
        return []
    }

    return [
        {
            titulo: 'Debe',
            valor: quetzales(resumen.value.saldo),
            nota: resumen.value.vencido > 0
                ? `${quetzales(resumen.value.vencido)} vencido`
                : 'Nada vencido',
            tono: resumen.value.vencido > 0 ? 'atencion' : 'bien',
        },
        {
            titulo: 'Puede fiársele',
            valor: quetzales(resumen.value.disponible),
            nota: cliente.value?.credito.permite
                ? `Límite ${quetzales(resumen.value.limite_credito)}`
                : 'No tiene crédito autorizado',
            tono: 'normal',
        },
        {
            titulo: 'Garrafones prestados',
            valor: numero(resumen.value.garrafones_prestados),
            nota: resumen.value.garrafones_prestados > 0 ? 'Sin devolver' : 'Nada pendiente',
            tono: resumen.value.garrafones_prestados > 0 ? 'atencion' : 'bien',
        },
    ]
})

const TONOS = {
    normal: 'text-slate-500',
    bien: 'text-emerald-600',
    atencion: 'text-amber-700',
}

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <Estado :cargando="cargando" :error="error" texto-cargando="Cargando el cliente…" @reintentar="cargar">
            <template v-if="cliente">
                <EncabezadoPagina :titulo="cliente.nombre" volver-a="/clientes">
                    <template #acciones>
                        <RouterLink
                            v-if="!sesion.esRepartidor"
                            :to="`/clientes/${cliente.id}/editar`"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300 hover:text-marca-700"
                        >
                            Editar
                        </RouterLink>
                        <RouterLink
                            :to="`/creditos/cobrar?cliente=${cliente.id}`"
                            class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                        >
                            Registrar cobro
                        </RouterLink>
                    </template>
                </EncabezadoPagina>

                <p v-if="!cliente.activo" class="rounded-xl bg-amber-50 px-4 py-3 text-amber-800">
                    Este cliente está dado de baja.
                </p>

                <!-- Cifras -->
                <section class="grid gap-4 sm:grid-cols-3">
                    <div
                        v-for="cifra in cifras"
                        :key="cifra.titulo"
                        class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70"
                    >
                        <p class="text-sm font-medium text-slate-500">{{ cifra.titulo }}</p>
                        <p class="cifras mt-2 text-3xl font-bold text-agua-950">{{ cifra.valor }}</p>
                        <p class="mt-2 text-sm" :class="TONOS[cifra.tono]">{{ cifra.nota }}</p>
                    </div>
                </section>

                <p
                    v-if="resumen.a_favor > 0"
                    class="rounded-xl bg-blue-50 px-4 py-3 text-blue-800"
                >
                    Tiene {{ quetzales(resumen.a_favor) }} a favor: pagó por adelantado.
                </p>

                <div class="grid gap-6 lg:grid-cols-3">
                    <!-- Datos -->
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Datos</h2>

                        <dl class="flex flex-col gap-3 text-sm">
                            <div>
                                <dt class="text-slate-500">Tipo</dt>
                                <dd class="font-medium text-agua-950">{{ TIPOS[cliente.tipo] }}</dd>
                            </div>
                            <div v-if="cliente.telefono">
                                <dt class="text-slate-500">Teléfono</dt>
                                <dd class="font-medium text-agua-950">
                                    <a :href="`tel:${cliente.telefono}`" class="hover:text-marca-700">
                                        {{ cliente.telefono }}
                                    </a>
                                    <span v-if="cliente.telefono_alterno" class="text-slate-500">
                                        · {{ cliente.telefono_alterno }}
                                    </span>
                                </dd>
                            </div>
                            <div v-if="cliente.direccion">
                                <dt class="text-slate-500">Dirección</dt>
                                <dd class="font-medium text-agua-950">
                                    {{ cliente.direccion }}
                                    <a
                                        v-if="enlaceDeMapa(cliente)"
                                        :href="enlaceDeMapa(cliente)"
                                        target="_blank"
                                        rel="noopener"
                                        class="ml-2 font-semibold text-marca-600 hover:text-marca-700"
                                    >
                                        Cómo llegar
                                    </a>
                                </dd>
                            </div>
                            <div v-else-if="tieneUbicacion(cliente)">
                                <dt class="text-slate-500">Ubicación</dt>
                                <dd class="font-medium">
                                    <a
                                        :href="enlaceDeMapa(cliente)"
                                        target="_blank"
                                        rel="noopener"
                                        class="text-marca-600 hover:text-marca-700"
                                    >
                                        Cómo llegar
                                    </a>
                                </dd>
                            </div>
                            <div v-if="cliente.referencia">
                                <dt class="text-slate-500">Referencia</dt>
                                <dd class="font-medium text-agua-950">{{ cliente.referencia }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Ruta</dt>
                                <dd class="font-medium text-agua-950">{{ cliente.ruta?.nombre ?? 'Sin asignar' }}</dd>
                            </div>
                            <div v-if="cliente.credito.permite">
                                <dt class="text-slate-500">Plazo</dt>
                                <dd class="font-medium text-agua-950">{{ plural(cliente.credito.dias, 'día') }}</dd>
                            </div>
                            <!-- Lo primero que uno quiere saber antes de llamarlo. -->
                            <div>
                                <dt class="text-slate-500">Última compra</dt>
                                <dd
                                    class="font-medium"
                                    :class="seEstaPerdiendo ? 'text-amber-700' : 'text-agua-950'"
                                >
                                    {{ ultimaCompra }}
                                </dd>
                            </div>
                            <div v-if="cliente.notas">
                                <dt class="text-slate-500">Notas</dt>
                                <dd class="whitespace-pre-line text-agua-950">{{ cliente.notas }}</dd>
                            </div>
                        </dl>

                        <div class="mt-5 border-t border-slate-100 pt-4">
                            <header class="mb-2 flex items-baseline justify-between gap-3">
                                <h3 class="text-sm font-semibold text-agua-950">Precios pactados</h3>
                                <button
                                    v-if="!sesion.esRepartidor && !precios.abierto"
                                    type="button"
                                    class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                    @click="abrirPrecios"
                                >
                                    {{ cliente.precios_especiales?.length ? 'Cambiar' : 'Poner precios' }}
                                </button>
                            </header>

                            <template v-if="!precios.abierto">
                                <ul v-if="cliente.precios_especiales?.length" class="flex flex-col gap-1 text-sm">
                                    <li
                                        v-for="precio in cliente.precios_especiales"
                                        :key="precio.producto_id"
                                        class="flex justify-between gap-3"
                                    >
                                        <span class="text-slate-600">{{ precio.producto }}</span>
                                        <span class="cifras font-semibold text-agua-950">{{ quetzales(precio.precio) }}</span>
                                    </li>
                                </ul>
                                <p v-else class="text-sm text-slate-500">
                                    Se le cobra el precio de lista.
                                </p>
                                <p v-if="precios.guardado" role="status" class="mt-2 text-sm text-emerald-700">
                                    Precios guardados.
                                </p>
                            </template>

                            <form v-else class="flex flex-col gap-3" @submit.prevent="guardarPrecios">
                                <p class="text-sm text-slate-500">
                                    Deje en blanco lo que se cobre al precio de lista.
                                </p>

                                <label
                                    v-for="fila in precios.lista"
                                    :key="fila.producto_id"
                                    class="flex items-center justify-between gap-3 text-sm"
                                >
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-agua-900">{{ fila.nombre }}</span>
                                        <span class="block text-xs text-slate-500">
                                            Lista: {{ quetzales(fila.precio_base) }}
                                        </span>
                                    </span>
                                    <input
                                        v-model="fila.precio"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        :placeholder="fila.precio_base"
                                        class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-right focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                    >
                                </label>

                                <p v-if="precios.error" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
                                    {{ precios.error }}
                                </p>

                                <div class="flex gap-2">
                                    <button
                                        type="submit"
                                        :disabled="precios.guardando"
                                        class="rounded-lg bg-marca-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-marca-700 disabled:opacity-60"
                                    >
                                        {{ precios.guardando ? 'Guardando…' : 'Guardar precios' }}
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-agua-900"
                                        @click="precios.abierto = false"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                            </form>
                        </div>
                        <!--
                            El pedido de rutina. Va en la ficha porque es
                            donde uno sabe que «a esta casa dos los
                            martes»: en una pantalla aparte se olvida.
                        -->
                        <div class="mt-5 border-t border-slate-100 pt-4">
                            <header class="mb-2 flex items-baseline justify-between gap-3">
                                <h3 class="text-sm font-semibold text-agua-950">Pedido de rutina</h3>
                                <button
                                    v-if="!sesion.esRepartidor && !rutina.abierto"
                                    type="button"
                                    class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                    @click="abrirRutina"
                                >
                                    {{ rutina.guardada ? 'Cambiar' : 'Poner rutina' }}
                                </button>
                            </header>

                            <template v-if="!rutina.abierto">
                                <template v-if="rutina.guardada">
                                    <p class="text-sm text-agua-950">
                                        {{ diasEnPalabras }}
                                    </p>
                                    <ul class="mt-1 flex flex-col gap-0.5 text-sm text-slate-600">
                                        <li v-for="item in rutina.guardada.items" :key="item.producto_id">
                                            {{ numero(item.cantidad) }} × {{ item.producto }}
                                        </li>
                                    </ul>
                                    <p v-if="!rutina.guardada.activo" class="mt-1 text-sm text-amber-700">
                                        Está apagada: no se arman pedidos.
                                    </p>
                                </template>
                                <p v-else class="text-sm text-slate-500">
                                    Sin rutina. Si a esta casa se le deja agua los mismos días cada
                                    semana, anótelo aquí y el pedido aparece solo.
                                </p>
                            </template>

                            <form v-else class="flex flex-col gap-4" @submit.prevent="guardarRutina">
                                <div>
                                    <p class="mb-1 text-sm font-medium text-agua-950">Qué días</p>
                                    <div class="flex flex-wrap gap-2">
                                        <label
                                            v-for="dia in DIAS"
                                            :key="dia.numero"
                                            class="cursor-pointer rounded-lg border px-3 py-2 text-sm font-medium transition"
                                            :class="rutina.dias.includes(dia.numero)
                                                ? 'border-marca-500 bg-marca-50 text-marca-700'
                                                : 'border-slate-200 text-slate-600'"
                                        >
                                            <input
                                                v-model="rutina.dias"
                                                type="checkbox"
                                                :value="dia.numero"
                                                class="sr-only"
                                            >
                                            {{ dia.corto }}
                                        </label>
                                    </div>
                                </div>

                                <div>
                                    <p class="mb-1 text-sm font-medium text-agua-950">Qué se le deja</p>
                                    <ul class="flex flex-col gap-2">
                                        <li
                                            v-for="producto in productosVendibles"
                                            :key="producto.id"
                                            class="flex items-center justify-between gap-3"
                                        >
                                            <span class="min-w-0 truncate text-sm text-slate-700">
                                                {{ producto.nombre }}
                                            </span>
                                            <input
                                                v-model="rutina.cantidades[producto.id]"
                                                type="number"
                                                min="0"
                                                max="9999"
                                                placeholder="0"
                                                :aria-label="`Cuántos ${producto.nombre}`"
                                                class="w-20 shrink-0 rounded-lg border border-slate-300 px-2 py-1.5 text-center text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                                            >
                                        </li>
                                    </ul>
                                </div>

                                <label class="flex items-center gap-2 text-sm">
                                    <input
                                        v-model="rutina.activo"
                                        type="checkbox"
                                        class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300"
                                    >
                                    <span class="text-slate-700">La rutina está andando</span>
                                </label>

                                <p v-if="rutina.error" role="alert" class="text-sm text-red-700">
                                    {{ rutina.error }}
                                </p>

                                <div class="flex flex-wrap gap-3">
                                    <button
                                        type="submit"
                                        :disabled="rutina.guardando"
                                        class="rounded-lg bg-marca-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                                    >
                                        {{ rutina.guardando ? 'Guardando…' : 'Guardar la rutina' }}
                                    </button>
                                    <button
                                        type="button"
                                        class="text-sm font-medium text-slate-500"
                                        @click="rutina.abierto = false"
                                    >
                                        Cancelar
                                    </button>
                                    <button
                                        v-if="rutina.guardada"
                                        type="button"
                                        class="text-sm font-medium text-red-600 hover:text-red-700"
                                        @click="quitarRutina"
                                    >
                                        Quitar la rutina
                                    </button>
                                </div>
                            </form>
                        </div>
                    </section>

                    <!-- Estado de cuenta -->
                    <section class="min-w-0 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 lg:col-span-2">
                        <header class="mb-4 flex items-baseline justify-between gap-3">
                            <h2 class="text-lg font-semibold text-agua-950">Estado de cuenta</h2>
                            <p class="text-sm text-slate-500">{{ cuenta.meta.total }} movimientos</p>
                        </header>

                        <p v-if="!cuenta.movimientos.length" class="py-10 text-center text-slate-500">
                            Este cliente nunca ha comprado al crédito.
                        </p>

                        <div v-else class="relative -mx-5 overflow-x-auto px-5">
                            <table class="w-full text-sm md:min-w-[560px]">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-slate-500">
                                        <th class="hidden pb-3 pr-3 font-medium md:table-cell">Fecha</th>
                                        <th class="pb-3 pr-3 font-medium">Concepto</th>
                                        <th class="pb-3 pr-3 text-right font-medium">Monto</th>
                                        <th class="pb-3 text-right font-medium">Saldo</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="movimiento in cuenta.movimientos" :key="movimiento.id">
                                        <td class="hidden py-3 pr-3 whitespace-nowrap text-slate-600 md:table-cell">
                                            {{ new Date(movimiento.fecha_hora).toLocaleDateString('es-GT') }}
                                        </td>
                                        <td class="py-3 pr-3">
                                            <p class="font-medium" :class="TIPOS_DE_MOVIMIENTO[movimiento.tipo].clase">
                                                {{ TIPOS_DE_MOVIMIENTO[movimiento.tipo].texto }}
                                            </p>
                                            <p class="text-xs text-slate-500">
                                                <span class="md:hidden">
                                                    {{ new Date(movimiento.fecha_hora).toLocaleDateString('es-GT') }} ·
                                                </span>
                                                {{ movimiento.concepto }}
                                            </p>
                                            <p v-if="movimiento.vencido" class="text-xs font-medium text-red-600">
                                                Vencido hace {{ plural(movimiento.dias_de_atraso, 'día') }}
                                            </p>
                                        </td>
                                        <td class="cifras py-3 pr-3 text-right font-medium whitespace-nowrap text-agua-950">
                                            {{ movimiento.tipo === 'cargo' ? '+' : '−' }}{{ quetzales(movimiento.monto) }}
                                        </td>
                                        <td class="cifras py-3 text-right whitespace-nowrap text-slate-600">
                                            {{ quetzales(movimiento.saldo_nuevo) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <!-- Historial de envases -->
                    <section class="min-w-0 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 lg:col-span-3">
                        <header class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
                            <h2 class="text-lg font-semibold text-agua-950">Garrafones</h2>
                            <p class="text-sm text-slate-500">
                                Tiene {{ numero(cliente.garrafones_prestados) }} sin devolver
                                <span v-if="Number(cliente.deposito_en_garantia) > 0">
                                    · dejó {{ quetzales(cliente.deposito_en_garantia) }} en garantía
                                </span>
                            </p>
                        </header>

                        <p v-if="!garrafones.length" class="py-8 text-center text-slate-500">
                            Nunca se le ha prestado un garrafón.
                        </p>

                        <div v-else class="relative -mx-5 overflow-x-auto px-5">
                            <table class="w-full text-sm md:min-w-[520px]">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-slate-500">
                                        <th class="hidden pb-3 pr-3 font-medium md:table-cell">Fecha</th>
                                        <th class="pb-3 pr-3 font-medium">Qué pasó</th>
                                        <th class="pb-3 pr-3 text-right font-medium">Cantidad</th>
                                        <th class="pb-3 text-right font-medium">Le quedaron</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="envase in garrafones" :key="envase.id">
                                        <td class="hidden py-3 pr-3 whitespace-nowrap text-slate-600 md:table-cell">
                                            {{ new Date(envase.fecha_hora).toLocaleDateString('es-GT') }}
                                        </td>
                                        <td class="py-3 pr-3">
                                            <p class="font-medium" :class="TIPOS_DE_GARRAFON[envase.tipo]?.clase">
                                                {{ TIPOS_DE_GARRAFON[envase.tipo]?.texto ?? envase.tipo }}
                                            </p>
                                            <p class="text-xs text-slate-500">
                                                <span class="md:hidden">
                                                    {{ new Date(envase.fecha_hora).toLocaleDateString('es-GT') }} ·
                                                </span>
                                                {{ envase.concepto }}
                                                <span v-if="Number(envase.monto_cobrado) > 0" class="text-amber-700">
                                                    · se le cobraron {{ quetzales(envase.monto_cobrado) }}
                                                </span>
                                            </p>
                                        </td>
                                        <td class="cifras py-3 pr-3 text-right font-medium text-agua-950">
                                            {{ envase.cantidad > 0 ? '+' : '' }}{{ envase.cantidad }}
                                        </td>
                                        <td class="cifras py-3 text-right text-slate-600">{{ envase.saldo_nuevo }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </template>
        </Estado>
    </div>
</template>
