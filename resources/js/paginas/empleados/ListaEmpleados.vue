<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { usarSesion } from '../../almacenes/sesion'
import { quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const sesion = usarSesion()

const empleados = ref([])
const cargando = ref(true)
const error = ref('')
const puesto = ref('')
const incluirInactivos = ref(false)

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
        const { data } = await api.get('/empleados', {
            params: {
                puesto: puesto.value || undefined,
                incluir_inactivos: incluirInactivos.value || undefined,
            },
        })

        empleados.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudo cargar el personal.')
    } finally {
        cargando.value = false
    }
}

watch([puesto, incluirInactivos], cargar)

const descuentosPendientes = computed(() =>
    empleados.value.reduce((suma, empleado) => suma + Number(empleado.descuentos_pendientes ?? 0), 0),
)

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina titulo="Empleados" descripcion="Quiénes trabajan y qué se les descuenta.">
            <template #acciones>
                <RouterLink
                    v-if="sesion.esAdmin"
                    to="/empleados/asistencia"
                    class="rounded-xl border border-slate-200 px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300"
                >
                    Asistencia
                </RouterLink>
                <RouterLink
                    v-if="sesion.esAdmin"
                    to="/empleados/planilla"
                    class="rounded-xl border border-slate-200 px-5 py-3 text-sm font-semibold text-agua-900 transition hover:border-marca-300"
                >
                    Planilla
                </RouterLink>
                <RouterLink
                    to="/empleados/nuevo"
                    class="rounded-xl bg-marca-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-marca-700"
                >
                    + Nuevo empleado
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-center gap-4">
                <select
                    v-model="puesto"
                    aria-label="Filtrar por puesto"
                    class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none"
                >
                    <option value="">Todos los puestos</option>
                    <option v-for="(texto, clave) in PUESTOS" :key="clave" :value="clave">{{ texto }}</option>
                </select>

                <label class="flex items-center gap-2 text-sm">
                    <input v-model="incluirInactivos" type="checkbox" class="size-4 rounded border-slate-300 text-marca-600 focus:ring-marca-300">
                    <span class="text-slate-700">Incluir dados de baja</span>
                </label>

                <p v-if="descuentosPendientes > 0" class="text-sm text-slate-500">
                    Descuentos por aplicar:
                    <span class="cifras font-semibold text-amber-700">{{ quetzales(descuentosPendientes) }}</span>
                </p>
            </div>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!empleados.length"
                mensaje-vacio="Todavía no hay empleados registrados."
                texto-cargando="Cargando personal…"
                @reintentar="cargar"
            >
                <div class="relative -mx-5 overflow-x-auto px-5">
                    <table class="w-full text-sm md:min-w-[680px]">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-slate-500">
                                <th class="pb-3 pr-3 font-medium">Nombre</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Puesto</th>
                                <th class="hidden pb-3 pr-3 font-medium md:table-cell">Teléfono</th>
                                <th v-if="sesion.esAdmin" class="hidden pb-3 pr-3 text-right font-medium md:table-cell">Sueldo</th>
                                <th v-if="sesion.esAdmin" class="hidden pb-3 pr-3 text-right font-medium md:table-cell">Comisión</th>
                                <th class="pb-3 pr-3 text-right font-medium">Debe</th>
                                <th class="pb-3 font-medium"><span class="sr-only">Ver</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="empleado in empleados" :key="empleado.id">
                                <td class="py-3 pr-3">
                                    <RouterLink
                                        :to="`/empleados/${empleado.id}`"
                                        class="font-semibold text-agua-950 hover:text-marca-700"
                                    >
                                        {{ empleado.nombre }}
                                    </RouterLink>
                                    <span v-if="!empleado.activo" class="block text-xs font-medium text-amber-700">
                                        Dado de baja
                                    </span>
                                    <span class="block text-xs text-slate-500 md:hidden">
                                        {{ PUESTOS[empleado.puesto] ?? empleado.puesto }}
                                        <template v-if="empleado.telefono">
                                            ·
                                            <a :href="`tel:${empleado.telefono}`" class="text-marca-600">
                                                {{ empleado.telefono }}
                                            </a>
                                        </template>
                                    </span>
                                </td>
                                <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">{{ PUESTOS[empleado.puesto] ?? empleado.puesto }}</td>
                                <td class="hidden py-3 pr-3 text-slate-700 md:table-cell">
                                    <a v-if="empleado.telefono" :href="`tel:${empleado.telefono}`" class="hover:text-marca-700">
                                        {{ empleado.telefono }}
                                    </a>
                                    <span v-else>—</span>
                                </td>
                                <td v-if="sesion.esAdmin" class="cifras hidden py-3 pr-3 text-right whitespace-nowrap text-slate-700 md:table-cell">
                                    {{ quetzales(empleado.salario_base) }}
                                </td>
                                <td v-if="sesion.esAdmin" class="cifras hidden py-3 pr-3 text-right whitespace-nowrap text-slate-700 md:table-cell">
                                    {{ quetzales(empleado.comision_por_garrafon) }}
                                </td>
                                <td class="cifras py-3 pr-3 text-right whitespace-nowrap">
                                    <span :class="Number(empleado.descuentos_pendientes) > 0 ? 'font-semibold text-amber-700' : 'text-slate-400'">
                                        {{ Number(empleado.descuentos_pendientes) > 0
                                            ? quetzales(empleado.descuentos_pendientes)
                                            : '—' }}
                                    </span>
                                </td>
                                <td class="py-3 text-right">
                                    <RouterLink
                                        :to="`/empleados/${empleado.id}`"
                                        class="text-sm font-medium text-marca-600 hover:text-marca-700"
                                    >
                                        Ver
                                    </RouterLink>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Estado>
        </section>
    </div>
</template>
