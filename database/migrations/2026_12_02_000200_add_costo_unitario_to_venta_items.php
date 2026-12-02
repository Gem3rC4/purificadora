<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Congela el costo del producto en el momento de la venta.
     *
     * Antes, el estado de resultados lo tomaba de `productos.costo`, así que
     * subir el precio del plástico en marzo cambiaba la ganancia de enero.
     * Un reporte de un mes cerrado no puede moverse.
     */
    public function up(): void
    {
        Schema::table('venta_items', function (Blueprint $table) {
            $table->decimal('costo_unitario', 12, 2)->default(0)->after('precio_unitario');
        });

        // Lo ya vendido se queda con el costo que el producto tiene hoy: es
        // lo único que se sabe de esas ventas.
        DB::statement('
            UPDATE venta_items
            SET costo_unitario = productos.costo
            FROM productos
            WHERE productos.id = venta_items.producto_id
        ');
    }

    public function down(): void
    {
        Schema::table('venta_items', function (Blueprint $table) {
            $table->dropColumn('costo_unitario');
        });
    }
};
