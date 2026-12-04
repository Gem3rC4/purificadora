<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los pedidos de rutina.
 *
 * «A doña María dos garrafones todos los martes» es el pan de cada día
 * de una purificadora, y hasta ahora había que anotarlo a mano cada
 * semana: el que se olvidaba, perdía la entrega. Esto deja la rutina
 * escrita una vez y el sistema arma el pedido solo cada mañana.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rutinas_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();

            // Los días de la semana, 1 lunes a 7 domingo.
            $table->jsonb('dias');

            $table->string('forma_pago_prevista', 20)->default('contado');
            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true);

            // El último día para el que ya se armó el pedido. Es lo que
            // evita que dos corridas del mismo día lo dupliquen.
            $table->date('generado_hasta')->nullable();

            $table->timestamps();

            // Una sola rutina por cliente: dos listas distintas para la
            // misma casa solo sirven para contradecirse.
            $table->unique(['cliente_id']);
            $table->index(['empresa_id', 'activo']);
        });

        Schema::create('rutinas_pedido_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rutina_pedido_id')->constrained('rutinas_pedido')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->integer('cantidad');
            $table->timestamps();

            $table->unique(['rutina_pedido_id', 'producto_id']);
        });

        // De dónde salió el pedido: para distinguir en la lista los que
        // armó el sistema de los que anotó una persona.
        Schema::table('pedidos', function (Blueprint $table) {
            $table->foreignId('rutina_pedido_id')
                ->nullable()
                ->after('cliente_id')
                ->constrained('rutinas_pedido')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rutina_pedido_id');
        });

        Schema::dropIfExists('rutinas_pedido_items');
        Schema::dropIfExists('rutinas_pedido');
    }
};
