<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El cliente pide por WhatsApp o llamada y la planta lo registra aquí.
        // El pedido se asigna a una ruta y al entregarse genera una venta.
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('numero', 30)->nullable();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->timestamp('fecha_pedido');
            $table->date('fecha_entrega')->nullable();
            // whatsapp | llamada | mostrador | ruta | portal
            $table->string('origen', 20)->default('whatsapp');
            // pendiente | asignado | entregado | cancelado
            $table->string('estado', 20)->default('pendiente');
            // contado | credito
            $table->string('forma_pago_prevista', 20)->default('contado');
            $table->foreignId('ruta_id')->nullable()->constrained('rutas')->nullOnDelete();
            $table->foreignId('jornada_ruta_id')->nullable()->constrained('jornadas_ruta')->nullOnDelete();
            $table->decimal('total_estimado', 12, 2)->default(0);
            $table->string('direccion_entrega')->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'numero']);
            $table->index(['empresa_id', 'estado']);
            $table->index(['empresa_id', 'fecha_entrega']);
        });

        Schema::create('pedido_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->integer('cantidad');
            $table->decimal('precio_unitario', 12, 2)->default(0);
            $table->decimal('importe', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_items');
        Schema::dropIfExists('pedidos');
    }
};
