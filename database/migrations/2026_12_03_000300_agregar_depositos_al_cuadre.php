<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El depósito que el repartidor cobra en la ruta es efectivo que
        // trae en la bolsa: si no entra al cuadre, le aparece como
        // sobrante y el dinero del envase queda sin dueño.
        Schema::table('jornadas_ruta', function (Blueprint $table) {
            $table->decimal('monto_depositos', 12, 2)->default(0)->after('monto_gastos');
        });
    }

    public function down(): void
    {
        Schema::table('jornadas_ruta', function (Blueprint $table) {
            $table->dropColumn('monto_depositos');
        });
    }
};
