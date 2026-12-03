<script setup>
import { onMounted, ref, watch } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { diaDe, haceDias, hoy, horaCorta, numero } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'
import Paginacion from '../../componentes/Paginacion.vue'

/** De dónde salió y a dónde fue cada unidad. */
const movimientos = ref([])
const productos = ref([])
const paginacion = ref({ pagina: 1, ultimaPagina: 1, total: 0 })
const cargando = ref(true)
const error = ref('')

const filtros = ref({
    producto_id: '',
    tipo: '',
    desde: haceDias(14),
    hasta: hoy(),
})

const CLASE_CONTROL =
    'rounded-lg border border-slate-300 px-3 py-2 text-sm text-agua-950 focus:border-marca-500 focus:ring-2 focus:ring-marca-200 focus:outline-none'

const TIPOS = {
    produccion: { nombre: 'Producción', clase: 'bg-emerald-50 text-emerald-700' },
    compra: { nombre: 'Compra', clase: 'bg-emerald-50 text-emerald-700' },
    retorno_ruta: { nombre: 'Volvió de ruta', clase: 'bg-marca-50 text-marca-700' },
    salida_ruta: { nombre: 'Salió a ruta', clase: 'bg-slate-100 text-slate-600' },
    venta_planta: { nombre: 'Venta en planta', clase: 'bg-slate-100 text-slate-600' },
    merma: { nombre: 'Merma', clase: 'bg-red-50 text-red-700' },
    ajuste: { nombre: 'Ajuste', clase: 'bg-amber-50 text-amber-700' },
}

async function cargar(pagina = 1) {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/inventario/movimientos', {
            params: {
                page: pagina,
                producto_id: filtros.value.producto_id || undefined,
                tipo: filtros.value.tipo || undefined,
                desde: filtros.value.desde || undefined,
                hasta: filtros.value.hasta || undefined,
            },
        })

        movimientos.value = data.data
        paginacion.value = {
            pagina: data.meta.current_page,
            ultimaPagina: data.meta.last_page,
            total: data.meta.total,
        }
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los movimientos.')
    } finally {
        cargando.value = false
    }
}

async function cargarProductos() {
    try {
        const { data } = await api.get('/inventario/existencias')
        productos.value = data.data
    } catch {
        // Sin la lista se pierde el filtro por producto, no la pantalla.
    }
}

watch(filtros, () => cargar(1), { deep: true })

onMounted(() => {
    cargarProductos()
    cargar()
})
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Movimientos de bodega"
            descripcion="Cada entrada y cada salida, con la existencia que dejó."
            volver-a="/bodega"
        />

        <section class="flex flex-wrap items-end gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Producto</span>
                <select v-model="filtros.producto_id" :class="CLASE_CONTROL">
                    <option value="">Todos</option>
                    <option v-for="producto in productos" :key="producto.id" :value="producto.id">
                        {{ producto.nombre }}
                    </option>
                </select>
            </label>

            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Tipo</span>
                <select v-model="filtros.tipo" :class="CLASE_CONTROL">
                    <option value="">Todos</option>
                    <option v-for="(tipo, valor) in TIPOS" :key="valor" :value="valor">
                        {{ tipo.nombre }}
                    </option>
                </select>
            </label>

            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Desde</span>
                <input v-model="filtros.desde" type="date" :class="CLASE_CONTROL">
            </label>

            <label class="flex flex-col gap-1.5">
                <span class="text-sm font-medium text-agua-900">Hasta</span>
                <input v-model="filtros.hasta" type="date" :class="CLASE_CONTROL">
            </label>
        </section>

        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <Estado
                :cargando="cargando"
                :error="error"
                :vacio="!movimientos.length"
                mensaje-vacio="No hubo movimientos en esas fechas."
                @reintentar="cargar(paginacion.pagina)"
            >
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="pb-3 font-semibold">Cuándo</th>
                                <th class="pb-3 font-semibold">Producto</th>
                                <th class="pb-3 font-semibold">Qué pasó</th>
                                <th class="pb-3 text-right font-semibold">Cantidad</th>
                                <th class="pb-3 text-right font-semibold">Quedó en</th>
                                <th class="pb-3 font-semibold">Detalle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="movimiento in movimientos" :key="movimiento.id">
                                <td class="py-3 whitespace-nowrap text-slate-600">
                                    {{ diaDe(movimiento.fecha_hora) }}
                                    <span class="text-slate-400">{{ horaCorta(movimiento.fecha_hora) }}</span>
                                </td>
                                <td class="py-3 font-medium text-agua-950">{{ movimiento.producto?.nombre }}</td>
                                <td class="py-3">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-xs font-medium"
                                        :class="TIPOS[movimiento.tipo]?.clase ?? 'bg-slate-100 text-slate-600'"
                                    >
                                        {{ TIPOS[movimiento.tipo]?.nombre ?? movimiento.tipo }}
                                    </span>
                                </td>
                                <td
                                    class="cifras py-3 text-right font-semibold"
                                    :class="Number(movimiento.cantidad) < 0 ? 'text-red-600' : 'text-emerald-700'"
                                >
                                    {{ Number(movimiento.cantidad) > 0 ? '+' : '' }}{{ numero(movimiento.cantidad) }}
                                </td>
                                <td class="cifras py-3 text-right text-agua-900">
                                    {{ numero(movimiento.existencia_nueva) }}
                                </td>
                                <td class="py-3 text-slate-500">
                                    {{ movimiento.concepto }}
                                    <RouterLink
                                        v-if="movimiento.jornada_ruta_id"
                                        :to="`/rutas/jornada/${movimiento.jornada_ruta_id}`"
                                        class="font-medium text-marca-600 hover:text-marca-700"
                                    >
                                        ver cuadre
                                    </RouterLink>
                                    <RouterLink
                                        v-else-if="movimiento.venta_id"
                                        :to="`/ventas/${movimiento.venta_id}`"
                                        class="font-medium text-marca-600 hover:text-marca-700"
                                    >
                                        ver venta
                                    </RouterLink>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    <Paginacion
                        :pagina="paginacion.pagina"
                        :ultima-pagina="paginacion.ultimaPagina"
                        :total="paginacion.total"
                        nombre="movimientos"
                        @ir="cargar"
                    />
                </div>
            </Estado>
        </section>
    </div>
</template>
