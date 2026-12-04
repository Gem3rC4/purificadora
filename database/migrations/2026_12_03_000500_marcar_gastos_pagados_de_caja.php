<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No todo gasto en efectivo sale de la gaveta del mostrador: el
        // recibo de la luz se paga en el banco y la bomba nueva la paga
        // el dueño de su bolsa. Si se descontaran todos de la caja,
        // aparecería un faltante que no existe y el cuadre dejaría de
        // creerse, que es peor que no tenerlo.
        Schema::table('gastos', function (Blueprint $table) {
            $table->boolean('pagado_de_caja')->default(false)->after('forma_pago');
        });
    }

    public function down(): void
    {
        Schema::table('gastos', function (Blueprint $table) {
            $table->dropColumn('pagado_de_caja');
        });
    }
};
