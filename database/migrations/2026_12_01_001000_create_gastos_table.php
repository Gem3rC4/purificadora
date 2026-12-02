<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gastos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('categoria_gasto_id')->nullable()->constrained('categorias_gasto')->nullOnDelete();
            $table->date('fecha');
            $table->string('descripcion');
            $table->decimal('monto', 12, 2);
            // Si viene de una ruta, se descuenta del dinero que el repartidor
            // debe entregar (solo cuando trae comprobante).
            $table->foreignId('jornada_ruta_id')->nullable()->constrained('jornadas_ruta')->nullOnDelete();
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->foreignId('vehiculo_id')->nullable()->constrained('vehiculos')->nullOnDelete();
            $table->boolean('con_comprobante')->default(false);
            $table->string('numero_comprobante', 60)->nullable();
            $table->string('proveedor')->nullable();
            // efectivo | transferencia | credito
            $table->string('forma_pago', 20)->default('efectivo');
            $table->text('nota')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['empresa_id', 'fecha']);
            $table->index(['empresa_id', 'categoria_gasto_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gastos');
    }
};
