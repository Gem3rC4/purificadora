<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cobro de un abono a la cuenta de un cliente. Puede hacerse en planta
        // o en ruta (entonces el dinero entra al cuadre de esa jornada).
        Schema::create('cobros', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('numero', 30)->nullable();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('jornada_ruta_id')->nullable()->constrained('jornadas_ruta')->nullOnDelete();
            $table->timestamp('fecha_hora');
            $table->decimal('monto', 12, 2);
            // efectivo | transferencia | deposito | cheque
            $table->string('forma_pago', 20)->default('efectivo');
            $table->string('referencia', 60)->nullable();
            // activo | anulado
            $table->string('estado', 10)->default('activo');
            $table->text('nota')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sincronizado_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'numero']);
            $table->index(['empresa_id', 'cliente_id']);
            $table->index(['empresa_id', 'fecha_hora']);
        });

        // Cuenta corriente del cliente. Cada fila mueve el saldo; es la
        // fuente de verdad frente a clientes.saldo_credito (que es el caché).
        Schema::create('movimientos_credito', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->timestamp('fecha_hora');
            // cargo | abono | ajuste
            $table->string('tipo', 10);
            $table->decimal('monto', 12, 2);          // siempre positivo
            $table->decimal('saldo_anterior', 12, 2)->default(0);
            $table->decimal('saldo_nuevo', 12, 2)->default(0);
            $table->date('fecha_vencimiento')->nullable();
            $table->decimal('saldo_pendiente', 12, 2)->default(0); // solo para cargos
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->foreignId('cobro_id')->nullable()->constrained('cobros')->nullOnDelete();
            $table->string('concepto')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empresa_id', 'cliente_id', 'fecha_hora']);
            $table->index(['empresa_id', 'fecha_vencimiento']);
        });

        // Aplicación de un abono contra cargos concretos (para saber qué
        // factura quedó saldada y cuál sigue vencida).
        Schema::create('aplicaciones_cobro', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cobro_id')->constrained('cobros')->cascadeOnDelete();
            $table->foreignId('movimiento_cargo_id')->constrained('movimientos_credito')->cascadeOnDelete();
            $table->decimal('monto_aplicado', 12, 2);
            $table->timestamps();

            $table->index(['cobro_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aplicaciones_cobro');
        Schema::dropIfExists('movimientos_credito');
        Schema::dropIfExists('cobros');
    }
};
