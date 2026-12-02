<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const route = useRoute()
const sesion = usarSesion()

const empleado = ref(null)
const jornadas = ref([])
const cargando = ref(true)
const error = ref('')

const PUESTOS = {
    repartidor: 'Repartidor',
    ayudante: 'Ayudante',
    operador_planta: 'Operador de planta',
    vendedor: 'Vendedor',
    administrador: 'Administrador',
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get(`/empleados/${route.params.id}`)
        empleado.value = data.data

        if (['repartidor', 'ayudante'].includes(empleado.value.puesto)) {
            await cargarJornadas()
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar el empleado.')
    } finally {
        cargando.value = false
    }
}

async function cargarJornadas() {
    const hace30 = new Date()
    hace30.setDate(hace30.getDate() - 30)

    try {
        const { data } = await api.get('/jornadas', {
            params: {
                repartidor_id: route.params.id,
                desde: hace30.toISOString().slice(0, 10),
                hasta: new Date().toISOString().slice(0, 10),
            },
        })

        jornadas.value = data.data
    } catch {
        // El historial es un extra: la ficha sirve igual sin él.
    }
}

/** Cómo le ha ido cuadrando en el último mes. */
const resumenDeRutas = computed(() => {
    const cerradas = jornadas.value.filter((j) => j.estado === 'cerrada')
    const conFaltante = cerradas.filter((j) => Number(j.dinero.faltante) > 0)

    return {
        salidas: jornadas.value.length,
        cerradas: cerradas.length,
        conFaltante: conFaltante.length,
        totalFaltante: conFaltante.reduce((suma, j) => suma + Number(j.dinero.faltante), 0),
    }
})

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <Estado :cargando="cargando" :error="error" texto-cargando="Cargando el empleado…" @reintentar="cargar">
            <template v-if="empleado">
                <EncabezadoPagina :titulo="empleado.nombre" volver-a="/empleados">
                    <template #acciones>
                        <RouterLink
                            v-if="sesion.esAdmin"
                            :to="`/empleados/${empleado.id}/editar`"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300 hover:text-marca-700"
                        >
                            Editar
                        </RouterLink>
                    </template>
                </EncabezadoPagina>

                <p v-if="!empleado.activo" class="rounded-xl bg-amber-50 px-4 py-3 text-amber-800">
                    Este empleado está dado de baja.
                </p>

                <div class="grid gap-6 lg:grid-cols-3">
                    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                        <h2 class="mb-4 text-lg font-semibold text-agua-950">Datos</h2>

                        <dl class="flex flex-col gap-3 text-sm">
                            <div>
                                <dt class="text-slate-500">Puesto</dt>
                                <dd class="font-medium text-agua-950">{{ PUESTOS[empleado.puesto] ?? empleado.puesto }}</dd>
                            </div>
                            <div v-if="empleado.telefono">
                                <dt class="text-slate-500">Teléfono</dt>
                                <dd class="font-medium text-agua-950">
                                    <a :href="`tel:${empleado.telefono}`" class="hover:text-marca-700">
                                        {{ empleado.telefono }}
                                    </a>
                                </dd>
                            </div>
                            <div v-if="empleado.dpi">
                                <dt class="text-slate-500">DPI</dt>
                                <dd class="font-medium text-agua-950">{{ empleado.dpi }}</dd>
                            </div>
                            <div v-if="empleado.direccion">
                                <dt class="text-slate-500">Dirección</dt>
                                <dd class="font-medium text-agua-950">{{ empleado.direccion }}</dd>
                            </div>
                            <div v-if="empleado.fecha_ingreso">
                                <dt class="text-slate-500">Entró</dt>
                                <dd class="font-medium text-agua-950">
                                    {{ new Date(`${empleado.fecha_ingreso.slice(0, 10)}T12:00`).toLocaleDateString('es-GT') }}
                                </dd>
                            </div>
                            <template v-if="sesion.esAdmin">
                                <div>
                                    <dt class="text-slate-500">Sueldo base</dt>
                                    <dd class="cifras font-medium text-agua-950">{{ quetzales(empleado.salario_base) }}</dd>
                                </div>
                                <div v-if="Number(empleado.comision_por_garrafon) > 0">
                                    <dt class="text-slate-500">Comisión por garrafón</dt>
                                    <dd class="cifras font-medium text-agua-950">
                                        {{ quetzales(empleado.comision_por_garrafon) }}
                                    </dd>
                                </div>
                            </template>
                            <div v-if="empleado.usuario_id">
                                <dt class="text-slate-500">Entra al sistema</dt>
                                <dd class="font-medium text-emerald-700">Sí, tiene usuario</dd>
                            </div>
                        </dl>
                    </section>

                    <div class="flex flex-col gap-6 lg:col-span-2">
                        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                            <h2 class="mb-4 text-lg font-semibold text-agua-950">Por descontar</h2>

                            <p
                                v-if="!Number(empleado.descuentos_pendientes)"
                                class="text-slate-500"
                            >
                                No tiene nada pendiente de descontar.
                            </p>

                            <template v-else>
                                <p class="cifras text-3xl font-bold text-amber-700">
                                    {{ quetzales(empleado.descuentos_pendientes) }}
                                </p>
                                <p class="mt-2 text-sm text-slate-500">
                                    Faltantes de cuadre que todavía no se le han descontado en planilla.
                                </p>
                            </template>
                        </section>

                        <section
                            v-if="['repartidor', 'ayudante'].includes(empleado.puesto)"
                            class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70"
                        >
                            <h2 class="mb-1 text-lg font-semibold text-agua-950">Cómo le ha ido cuadrando</h2>
                            <p class="mb-4 text-sm text-slate-500">Sus rutas de los últimos 30 días.</p>

                            <p v-if="!jornadas.length" class="py-6 text-center text-slate-500">
                                No ha salido a ruta en el último mes.
                            </p>

                            <template v-else>
                                <dl class="mb-4 grid grid-cols-3 gap-4 text-sm">
                                    <div>
                                        <dt class="text-slate-500">Salidas</dt>
                                        <dd class="cifras text-2xl font-bold text-agua-950">{{ resumenDeRutas.salidas }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-500">Con faltante</dt>
                                        <dd class="cifras text-2xl font-bold" :class="resumenDeRutas.conFaltante ? 'text-amber-700' : 'text-emerald-600'">
                                            {{ resumenDeRutas.conFaltante }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-500">Total faltante</dt>
                                        <dd class="cifras text-2xl font-bold" :class="resumenDeRutas.totalFaltante ? 'text-amber-700' : 'text-emerald-600'">
                                            {{ quetzales(resumenDeRutas.totalFaltante) }}
                                        </dd>
                                    </div>
                                </dl>

                                <div class="-mx-5 overflow-x-auto px-5">
                                    <table class="w-full min-w-[480px] text-sm">
                                        <thead>
                                            <tr class="border-b border-slate-200 text-left text-slate-500">
                                                <th class="pb-2 pr-3 font-medium">Fecha</th>
                                                <th class="pb-2 pr-3 font-medium">Ruta</th>
                                                <th class="pb-2 pr-3 text-right font-medium">Entregó</th>
                                                <th class="pb-2 text-right font-medium">Faltó</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <tr v-for="jornada in jornadas" :key="jornada.id">
                                                <td class="py-2.5 pr-3 whitespace-nowrap text-slate-600">
                                                    {{ new Date(`${jornada.fecha.slice(0, 10)}T12:00`).toLocaleDateString('es-GT') }}
                                                </td>
                                                <td class="py-2.5 pr-3">
                                                    <RouterLink
                                                        :to="`/rutas/jornada/${jornada.id}`"
                                                        class="font-medium text-agua-950 hover:text-marca-700"
                                                    >
                                                        {{ jornada.ruta.nombre }}
                                                    </RouterLink>
                                                </td>
                                                <td class="cifras py-2.5 pr-3 text-right text-slate-700">
                                                    {{ quetzales(jornada.dinero.entregado) }}
                                                </td>
                                                <td class="cifras py-2.5 text-right">
                                                    <span :class="Number(jornada.dinero.faltante) > 0 ? 'font-semibold text-amber-700' : 'text-slate-400'">
                                                        {{ Number(jornada.dinero.faltante) > 0
                                                            ? quetzales(jornada.dinero.faltante)
                                                            : '—' }}
                                                    </span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </template>
                        </section>
                    </div>
                </div>
            </template>
        </Estado>
    </div>
</template>
