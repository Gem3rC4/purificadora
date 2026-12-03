<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { numero, quetzales } from '../../lib/formato'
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

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const [ficha, estadoCuenta, envases] = await Promise.all([
            api.get(`/clientes/${route.params.id}`),
            api.get(`/clientes/${route.params.id}/estado-cuenta`),
            api.get(`/clientes/${route.params.id}/garrafones`, { params: { por_pagina: 15 } }),
        ])

        cliente.value = ficha.data.data
        cuenta.value = estadoCuenta.data
        garrafones.value = envases.data.data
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
                                <dd class="font-medium text-agua-950">{{ cliente.direccion }}</dd>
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
                                <dd class="font-medium text-agua-950">{{ cliente.credito.dias }} días</dd>
                            </div>
                            <div v-if="cliente.notas">
                                <dt class="text-slate-500">Notas</dt>
                                <dd class="whitespace-pre-line text-agua-950">{{ cliente.notas }}</dd>
                            </div>
                        </dl>

                        <div v-if="cliente.precios_especiales?.length" class="mt-5 border-t border-slate-100 pt-4">
                            <h3 class="mb-2 text-sm font-semibold text-agua-950">Precios pactados</h3>
                            <ul class="flex flex-col gap-1 text-sm">
                                <li
                                    v-for="precio in cliente.precios_especiales"
                                    :key="precio.producto_id"
                                    class="flex justify-between gap-3"
                                >
                                    <span class="text-slate-600">{{ precio.producto }}</span>
                                    <span class="cifras font-semibold text-agua-950">{{ quetzales(precio.precio) }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <!-- Estado de cuenta -->
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 lg:col-span-2">
                        <header class="mb-4 flex items-baseline justify-between gap-3">
                            <h2 class="text-lg font-semibold text-agua-950">Estado de cuenta</h2>
                            <p class="text-sm text-slate-500">{{ cuenta.meta.total }} movimientos</p>
                        </header>

                        <p v-if="!cuenta.movimientos.length" class="py-10 text-center text-slate-500">
                            Este cliente nunca ha comprado al crédito.
                        </p>

                        <div v-else class="-mx-5 overflow-x-auto px-5">
                            <table class="w-full min-w-[560px] text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-slate-500">
                                        <th class="pb-3 pr-3 font-medium">Fecha</th>
                                        <th class="pb-3 pr-3 font-medium">Concepto</th>
                                        <th class="pb-3 pr-3 text-right font-medium">Monto</th>
                                        <th class="pb-3 text-right font-medium">Saldo</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="movimiento in cuenta.movimientos" :key="movimiento.id">
                                        <td class="py-3 pr-3 whitespace-nowrap text-slate-600">
                                            {{ new Date(movimiento.fecha_hora).toLocaleDateString('es-GT') }}
                                        </td>
                                        <td class="py-3 pr-3">
                                            <p class="font-medium" :class="TIPOS_DE_MOVIMIENTO[movimiento.tipo].clase">
                                                {{ TIPOS_DE_MOVIMIENTO[movimiento.tipo].texto }}
                                            </p>
                                            <p class="text-xs text-slate-500">{{ movimiento.concepto }}</p>
                                            <p v-if="movimiento.vencido" class="text-xs font-medium text-red-600">
                                                Vencido hace {{ movimiento.dias_de_atraso }} días
                                            </p>
                                        </td>
                                        <td class="cifras py-3 pr-3 text-right font-medium text-agua-950">
                                            {{ movimiento.tipo === 'cargo' ? '+' : '−' }}{{ quetzales(movimiento.monto) }}
                                        </td>
                                        <td class="cifras py-3 text-right text-slate-600">
                                            {{ quetzales(movimiento.saldo_nuevo) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <!-- Historial de envases -->
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 lg:col-span-3">
                        <header class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
                            <h2 class="text-lg font-semibold text-agua-950">Garrafones</h2>
                            <p class="text-sm text-slate-500">
                                Tiene {{ numero(cliente.garrafones_prestados) }} sin devolver
                            </p>
                        </header>

                        <p v-if="!garrafones.length" class="py-8 text-center text-slate-500">
                            Nunca se le ha prestado un garrafón.
                        </p>

                        <div v-else class="-mx-5 overflow-x-auto px-5">
                            <table class="w-full min-w-[520px] text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-slate-500">
                                        <th class="pb-3 pr-3 font-medium">Fecha</th>
                                        <th class="pb-3 pr-3 font-medium">Qué pasó</th>
                                        <th class="pb-3 pr-3 text-right font-medium">Cantidad</th>
                                        <th class="pb-3 text-right font-medium">Le quedaron</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="envase in garrafones" :key="envase.id">
                                        <td class="py-3 pr-3 whitespace-nowrap text-slate-600">
                                            {{ new Date(envase.fecha_hora).toLocaleDateString('es-GT') }}
                                        </td>
                                        <td class="py-3 pr-3">
                                            <p class="font-medium" :class="TIPOS_DE_GARRAFON[envase.tipo]?.clase">
                                                {{ TIPOS_DE_GARRAFON[envase.tipo]?.texto ?? envase.tipo }}
                                            </p>
                                            <p class="text-xs text-slate-500">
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
