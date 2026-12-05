<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El número que el celular le pone a cada cosa antes de mandarla.
 *
 * El repartidor trabaja sin señal: lo que registra se guarda en el
 * teléfono y se manda después, a veces dos veces si la primera se cortó
 * a medio camino. Con este número el servidor reconoce lo que ya
 * recibió y no lo vuelve a anotar.
 *
 * Las ventas, los cobros y los gastos ya lo tenían. Faltaban los
 * envases devueltos y las casas nuevas que se encuentran en la calle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_garrafon', function (Blueprint $table) {
            $table->uuid()->nullable()->unique()->after('id');
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->uuid()->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_garrafon', function (Blueprint $table) {
            $table->dropColumn('uuid');
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn('uuid');
        });
    }
};
