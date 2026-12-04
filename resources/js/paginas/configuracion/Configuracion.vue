<script setup>
import { usarSesion } from '../../almacenes/sesion'
import EncabezadoPagina from '../../componentes/EncabezadoPagina.vue'
import Icono from '../../componentes/Icono.vue'

/**
 * El punto de partida al instalar el sistema en una purificadora: aquí se
 * pone lo suyo —sus datos, sus productos, sus rutas, su gente— antes de
 * empezar a vender.
 */
const sesion = usarSesion()

const APARTADOS = [
    {
        ruta: '/configuracion/empresa',
        icono: 'casa',
        nombre: 'Datos de la purificadora',
        detalle: 'Nombre, NIT, dirección y teléfono. Es lo que sale en los comprobantes.',
    },
    {
        ruta: '/configuracion/productos',
        icono: 'gota',
        nombre: 'Productos y precios',
        detalle: 'Garrafones, botellas y bolsas, con su precio de venta y su costo.',
    },
    {
        ruta: '/configuracion/rutas',
        icono: 'camion',
        nombre: 'Rutas',
        detalle: 'Los recorridos de reparto y el repartidor que lleva cada uno.',
    },
    {
        ruta: '/configuracion/vehiculos',
        icono: 'camion',
        nombre: 'Vehículos',
        detalle: 'Los camiones y motos, con su placa y cuántos garrafones caben.',
    },
    {
        ruta: '/configuracion/usuarios',
        icono: 'llave',
        nombre: 'Cuentas de usuario',
        detalle: 'Quién entra al sistema y qué puede hacer. Aquí se dan de alta.',
    },
    {
        ruta: '/configuracion/bitacora',
        icono: 'lista',
        nombre: 'Bitácora',
        detalle: 'Quién cambió qué y cuándo: precios, cuentas, clientes.',
    },
    {
        ruta: '/mi-cuenta',
        icono: 'credencial',
        nombre: 'Mi cuenta',
        detalle: 'Cambiar su propia contraseña.',
    },
    {
        ruta: '/gastos/categorias',
        icono: 'dinero',
        nombre: 'Categorías de gasto',
        detalle: 'En qué se agrupan los gastos del estado de resultados.',
    },
]
</script>

<template>
    <div class="flex flex-col gap-6">
        <EncabezadoPagina
            titulo="Configuración"
            :descripcion="`Lo que hace que el sistema sea de ${sesion.empresa?.nombre_comercial ?? sesion.empresa?.nombre ?? 'su purificadora'} y no de otra.`"
        />

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <RouterLink
                v-for="apartado in APARTADOS"
                :key="apartado.ruta"
                :to="apartado.ruta"
                class="group flex gap-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 transition hover:ring-marca-300"
            >
                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-marca-50 text-marca-600 transition group-hover:bg-marca-100">
                    <Icono :nombre="apartado.icono" />
                </span>
                <span class="min-w-0">
                    <span class="block font-semibold text-agua-950">{{ apartado.nombre }}</span>
                    <span class="mt-0.5 block text-sm text-slate-500">{{ apartado.detalle }}</span>
                </span>
            </RouterLink>
        </div>
    </div>
</template>
