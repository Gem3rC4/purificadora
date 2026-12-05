<script setup>
import { computed, onMounted, ref } from 'vue'
import { api, mensajeDeError } from '../../lib/api'
import { numero, quetzales } from '../../lib/formato'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Estado from '../../componentes/Estado.vue'

const productos = ref([])
const cargando = ref(true)
const error = ref('')

const ETIQUETAS_TIPO = {
    garrafon: 'Garrafón',
    botella: 'Botella',
    bolsa: 'Bolsa',
    insumo: 'Insumo',
    otro: 'Otro',
}

async function cargar() {
    cargando.value = true
    error.value = ''

    try {
        const { data } = await api.get('/productos', { params: { incluir_inactivos: 1 } })
        productos.value = data.data
    } catch (e) {
        error.value = mensajeDeError(e, 'No se pudieron cargar los productos.')
    } finally {
        cargando.value = false
    }
}

const vendibles = computed(() => productos.value.filter((p) => p.vendible))
const insumos = computed(() => productos.value.filter((p) => !p.vendible))

onMounted(cargar)
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Productos y precios"
            descripcion="El precio base es el que se cobra a quien no tiene precio pactado."
            volver-a="/configuracion"
        >
            <template #acciones>
                <RouterLink
                    to="/configuracion/productos/nuevo"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white transition hover:bg-marca-700"
                >
                    Nuevo producto
                </RouterLink>
            </template>
        </EncabezadoPagina>

        <Estado
            :cargando="cargando"
            :error="error"
            :vacio="!productos.length"
            mensaje-vacio="Todavía no hay productos. Empiece por el garrafón de 5 galones."
            @reintentar="cargar"
        >
            <template #accion-vacio>
                <RouterLink
                    to="/configuracion/productos/nuevo"
                    class="rounded-xl bg-marca-600 px-5 py-2.5 font-semibold text-white"
                >
                    Agregar el primero
                </RouterLink>
            </template>

            <div class="flex flex-col gap-6">
                <section
                    v-for="grupo in [
                        { titulo: 'Lo que se vende', lista: vendibles },
                        { titulo: 'Insumos y material', lista: insumos },
                    ]"
                    :key="grupo.titulo"
                >
                    <template v-if="grupo.lista.length">
                        <h2 class="mb-3 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                            {{ grupo.titulo }}
                        </h2>

                        <!--
                            La tabla no cabe en el celular; se desplaza
                            dentro de su tarjeta. «relative» es necesario:
                            sin él el rótulo oculto de la columna «Editar»
                            se sale del recorte y estira la página entera.
                        -->
                        <div class="relative overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
                            <table class="w-full text-left text-sm md:min-w-[620px]">
                                <thead class="bg-slate-50 text-xs tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th class="px-4 py-3 font-semibold">Producto</th>
                                        <th class="hidden px-4 py-3 font-semibold md:table-cell">Tipo</th>
                                        <th class="px-4 py-3 text-right font-semibold">Precio</th>
                                        <th class="px-4 py-3 text-right font-semibold">En bodega</th>
                                        <th class="px-4 py-3"><span class="sr-only">Editar</span></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="producto in grupo.lista" :key="producto.id" class="hover:bg-slate-50/70">
                                        <td class="px-4 py-3">
                                            <p class="font-medium" :class="producto.activo ? 'text-agua-950' : 'text-slate-400'">
                                                {{ producto.nombre }}
                                                <span v-if="!producto.activo" class="text-xs font-normal">· desactivado</span>
                                            </p>
                                            <p v-if="producto.codigo" class="text-xs text-slate-500">{{ producto.codigo }}</p>
                                            <p class="text-xs text-slate-500 md:hidden">
                                                {{ ETIQUETAS_TIPO[producto.tipo] ?? producto.tipo }}
                                                <span v-if="producto.retornable">· retornable</span>
                                            </p>
                                        </td>
                                        <td class="hidden px-4 py-3 text-slate-600 md:table-cell">
                                            {{ ETIQUETAS_TIPO[producto.tipo] ?? producto.tipo }}
                                            <span v-if="producto.retornable" class="text-xs text-slate-400">· retornable</span>
                                        </td>
                                        <td class="px-4 py-3 text-right font-semibold whitespace-nowrap text-agua-950">
                                            {{ quetzales(producto.precio_base) }}
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <template v-if="producto.controla_existencia">
                                                <span
                                                    class="font-medium"
                                                    :class="Number(producto.existencia) < 0
                                                        ? 'text-red-600'
                                                        : producto.bajo_minimo ? 'text-amber-600' : 'text-agua-950'"
                                                >
                                                    {{ numero(producto.existencia) }}
                                                </span>
                                                <span v-if="producto.bajo_minimo" class="block text-xs text-amber-600">queda poco</span>
                                            </template>
                                            <span v-else class="text-slate-400">—</span>
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <RouterLink
                                                :to="`/configuracion/productos/${producto.id}/editar`"
                                                class="font-medium text-marca-600 hover:text-marca-700"
                                            >
                                                Editar
                                            </RouterLink>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </section>

                <p class="text-sm text-slate-500">
                    Para cobrarle distinto a un cliente en concreto —un mayorista, por ejemplo— se le
                    pone su precio pactado en su ficha, y ese manda sobre el precio base.
                </p>
            </div>
        </Estado>
    </div>
</template>
