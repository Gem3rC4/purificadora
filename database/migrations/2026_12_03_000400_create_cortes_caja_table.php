<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El cuadre de la caja del mostrador, un corte por día.
        //
        // Cada ruta ya cuadraba al volver el camión; lo que se vendía en
        // planta no lo contaba nadie contra el sistema. En una
        // purificadora, esa caja es por donde se va el dinero.
        Schema::create('cortes_caja', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->date('fecha');

            // abierta | cerrada
            $table->string('estado', 10)->default('abierta');

            // El vuelto con el que amanece la caja.
            $table->decimal('fondo_inicial', 12, 2)->default(0);

            $table->decimal('monto_ventas_contado', 12, 2)->default(0);
            $table->decimal('monto_cobros', 12, 2)->default(0);
            $table->decimal('monto_depositos', 12, 2)->default(0);
            $table->decimal('monto_gastos', 12, 2)->default(0);
            // Lo que debería haber en la gaveta.
            $table->decimal('monto_debe_haber', 12, 2)->default(0);
            // Lo que se contó de verdad.
            $table->decimal('monto_contado', 12, 2)->default(0);
            $table->decimal('faltante', 12, 2)->default(0);

            // descontado_empleado | perdida_justificada
            $table->string('resolucion_faltante', 30)->nullable();
            $table->foreignId('responsable_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->text('nota_cierre')->nullable();

            $table->foreignId('cerrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cerrada_at')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'fecha']);
            $table->index(['empresa_id', 'estado']);
        });

        // El conteo billete por billete, igual que en el cuadre de ruta:
        // contar «de memoria» es como se tapan los faltantes.
        Schema::create('conteos_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corte_caja_id')->constrained('cortes_caja')->cascadeOnDelete();
            $table->decimal('denominacion', 10, 2);
            $table->unsignedInteger('cantidad')->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['corte_caja_id', 'denominacion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conteos_caja');
        Schema::dropIfExists('cortes_caja');
    }
};
