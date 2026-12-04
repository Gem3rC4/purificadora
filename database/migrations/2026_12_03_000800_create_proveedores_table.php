<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Proveedores y cuentas por pagar.
 *
 * El sistema anotaba lo que se gastó, pero no a quién se le debe. La
 * purificadora que compra tapones, etiquetas o garrafones al crédito no
 * tenía dónde verlo, y lo que no se ve no se paga a tiempo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('nombre');
            $table->string('nit', 20)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('contacto')->nullable();
            $table->string('direccion')->nullable();
            // Cuántos días da de plazo: se usa para proponer el vencimiento.
            $table->unsignedSmallInteger('dias_credito')->default(0);
            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['empresa_id', 'activo']);
        });

        Schema::table('gastos', function (Blueprint $table) {
            $table->foreignId('proveedor_id')
                ->nullable()
                ->after('categoria_gasto_id')
                ->constrained('proveedores')
                ->nullOnDelete();

            // Quedó debiendo: es una cuenta por pagar hasta que se salde.
            $table->boolean('al_credito')->default(false)->after('proveedor_id');
            $table->date('fecha_vencimiento')->nullable()->after('al_credito');

            /*
             * El día en que de verdad se pagó.
             *
             * Importa para la caja: un gasto al crédito del día 1 que se
             * paga el 15 sale de la gaveta el 15, no el 1. Sin esta
             * fecha, el corte del día 1 mostraría un faltante que nadie
             * se llevó.
             */
            $table->date('fecha_pago')->nullable()->after('fecha_vencimiento');

            $table->index(['empresa_id', 'al_credito', 'fecha_pago']);
        });

        // Lo que ya estaba anotado se pagó de una vez: antes de esto no
        // existía la idea de deberle a nadie.
        DB::statement('update gastos set fecha_pago = fecha where fecha_pago is null');
    }

    public function down(): void
    {
        Schema::table('gastos', function (Blueprint $table) {
            $table->dropIndex(['empresa_id', 'al_credito', 'fecha_pago']);
            $table->dropConstrainedForeignId('proveedor_id');
            $table->dropColumn(['al_credito', 'fecha_vencimiento', 'fecha_pago']);
        });

        Schema::dropIfExists('proveedores');
    }
};
