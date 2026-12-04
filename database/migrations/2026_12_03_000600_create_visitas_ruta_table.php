<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Las paradas de la ruta.
 *
 * Hasta ahora el repartidor veía la lista completa de clientes de su
 * ruta y nada más: no tenía dónde decir «a este ya le pasé» ni «este no
 * estaba», así que a media mañana ya no sabía por dónde iba. Y en la
 * planta nadie se enteraba de cuántas casas se quedaron sin visitar ni
 * por qué, que es justo lo que explica un día flojo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitas_ruta', function (Blueprint $table) {
            $table->id();
            // Lo genera el celular: un reintento no duplica la parada.
            $table->uuid('uuid')->unique();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('jornada_ruta_id')->constrained('jornadas_ruta')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();

            // visitado | no_estaba | no_quiso | otro
            $table->string('resultado', 20);
            $table->text('nota')->nullable();

            // Cuando la parada la cerró una venta, queda cuál fue.
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();

            $table->timestamp('hora');
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Una parada por cliente y por salida: si pasa dos veces, lo
            // que vale es lo último que se anotó.
            $table->unique(['jornada_ruta_id', 'cliente_id']);
            $table->index(['empresa_id', 'cliente_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitas_ruta');
    }
};
