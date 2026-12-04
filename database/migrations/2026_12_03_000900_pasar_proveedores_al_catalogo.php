<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un solo proveedor, no dos.
 *
 * El gasto traía el nombre del proveedor escrito a mano y además, desde
 * ahora, el del catálogo. Dos maneras de decir lo mismo solo sirven
 * para que «Distribuidora El Sol» y «distribuidora el sol» sean dos
 * deudas distintas. Lo escrito a mano se pasa al catálogo y la columna
 * suelta se va.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('gastos', 'proveedor')) {
            return;
        }

        $sueltos = DB::table('gastos')
            ->whereNotNull('proveedor')
            ->where('proveedor', '!=', '')
            ->selectRaw('empresa_id, min(proveedor) as nombre, lower(trim(proveedor)) as clave')
            ->groupBy('empresa_id', 'clave')
            ->get();

        foreach ($sueltos as $suelto) {
            $id = DB::table('proveedores')
                ->where('empresa_id', $suelto->empresa_id)
                ->whereRaw('lower(trim(nombre)) = ?', [$suelto->clave])
                ->whereNull('deleted_at')
                ->value('id');

            $id ??= DB::table('proveedores')->insertGetId([
                'empresa_id' => $suelto->empresa_id,
                'nombre' => trim($suelto->nombre),
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('gastos')
                ->where('empresa_id', $suelto->empresa_id)
                ->whereRaw('lower(trim(proveedor)) = ?', [$suelto->clave])
                ->update(['proveedor_id' => $id]);
        }

        Schema::table('gastos', function (Blueprint $table) {
            $table->dropColumn('proveedor');
        });
    }

    public function down(): void
    {
        Schema::table('gastos', function (Blueprint $table) {
            $table->string('proveedor')->nullable()->after('categoria_gasto_id');
        });

        DB::statement('
            update gastos
            set proveedor = proveedores.nombre
            from proveedores
            where proveedores.id = gastos.proveedor_id
        ');
    }
};
