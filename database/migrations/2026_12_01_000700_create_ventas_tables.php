<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una venta cubre los dos casos: mostrador en planta y entrega en ruta.
        // En ruta, cada parada del repartidor es una venta con jornada_ruta_id.
        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();   // lo genera el celular; evita duplicados al sincronizar
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('numero', 30)->nullable();
            // Nulo en venta de mostrador a público general.
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('jornada_ruta_id')->nullable()->constrained('jornadas_ruta')->nullOnDelete();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->timestamp('fecha_hora');
            // planta | ruta
            $table->string('canal', 10)->default('planta');
            // contado | credito | mixto
            $table->string('forma_pago', 10)->default('contado');

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('descuento', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('monto_contado', 12, 2)->default(0);
            $table->decimal('monto_credito', 12, 2)->default(0);

            // Envases retornables: lo que se dejó y lo que el cliente devolvió.
            // La diferencia se suma o resta a clientes.garrafones_prestados.
            $table->integer('envases_entregados')->default(0);
            $table->integer('envases_recibidos')->default(0);

            // activa | anulada
            $table->string('estado', 10)->default('activa');
            $table->text('motivo_anulacion')->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();

            // Rastro de la sincronización offline.
            $table->timestamp('creada_en_dispositivo_at')->nullable();
            $table->timestamp('sincronizada_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'numero']);
            $table->index(['empresa_id', 'fecha_hora']);
            $table->index(['empresa_id', 'cliente_id']);
            $table->index(['jornada_ruta_id']);
        });

        Schema::create('venta_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->integer('cantidad');
            $table->decimal('precio_unitario', 12, 2)->default(0);
            $table->decimal('descuento', 12, 2)->default(0);
            $table->decimal('importe', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['venta_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venta_items');
        Schema::dropIfExists('ventas');
    }
};
