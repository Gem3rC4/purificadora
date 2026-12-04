<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El dinero del envase. Hasta ahora se llevaba la cuenta de
        // cuántos garrafones tenía cada cliente, pero no de cuánto dejó
        // en garantía por ellos, que es plata de él en la caja de uno:
        // un pasivo que no estaba en ningún lado.
        Schema::table('clientes', function (Blueprint $table) {
            $table->decimal('deposito_en_garantia', 12, 2)->default(0)->after('garrafones_prestados');
        });

        Schema::table('movimientos_garrafon', function (Blueprint $table) {
            // Positivo: el cliente dejó depósito. Negativo: se le devolvió.
            $table->decimal('monto_deposito', 12, 2)->default(0)->after('monto_cobrado');
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_garrafon', function (Blueprint $table) {
            $table->dropColumn('monto_deposito');
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn('deposito_en_garantia');
        });
    }
};
