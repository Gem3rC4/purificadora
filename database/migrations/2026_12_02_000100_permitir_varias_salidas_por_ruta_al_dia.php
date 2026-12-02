<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El índice único por (ruta, fecha) impedía dos cosas legítimas: que un
     * camión hiciera un segundo viaje por la tarde, y que una ruta anulada
     * volviera a salir el mismo día (eso último reventaba con un error de
     * base de datos en vez de un mensaje).
     *
     * Se cambia por un índice parcial: lo que no puede haber es más de una
     * salida ABIERTA de la misma ruta el mismo día.
     */
    public function up(): void
    {
        Schema::table('jornadas_ruta', function (Blueprint $table) {
            $table->dropUnique(['ruta_id', 'fecha']);
        });

        DB::statement("
            CREATE UNIQUE INDEX jornadas_ruta_salida_abierta_unica
            ON jornadas_ruta (ruta_id, fecha)
            WHERE estado NOT IN ('cerrada', 'anulada')
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS jornadas_ruta_salida_abierta_unica');

        Schema::table('jornadas_ruta', function (Blueprint $table) {
            $table->unique(['ruta_id', 'fecha']);
        });
    }
};
