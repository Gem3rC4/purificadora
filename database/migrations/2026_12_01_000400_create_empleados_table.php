<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empleados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            // Un empleado solo necesita usuario si entra al sistema
            // (el repartidor sí, el ayudante normalmente no).
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nombre');
            $table->string('dpi', 20)->nullable();
            // repartidor | ayudante | operador_planta | vendedor | administrador
            $table->string('puesto', 30)->default('repartidor');
            $table->string('telefono', 30)->nullable();
            $table->string('direccion')->nullable();
            $table->date('fecha_ingreso')->nullable();
            $table->date('fecha_baja')->nullable();
            $table->decimal('salario_base', 12, 2)->default(0);
            // Comisión por garrafón vendido en ruta.
            $table->decimal('comision_por_garrafon', 12, 2)->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['empresa_id', 'activo']);
            $table->index(['empresa_id', 'puesto']);
        });

        Schema::table('rutas', function (Blueprint $table) {
            $table->foreign('repartidor_id')->references('id')->on('empleados')->nullOnDelete();
        });

        // Faltantes de cuadre, anticipos y otros descuentos que caen en planilla.
        Schema::create('descuentos_empleado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->cascadeOnDelete();
            $table->date('fecha');
            // faltante_cuadre | anticipo | garrafon_perdido | otro
            $table->string('tipo', 30)->default('faltante_cuadre');
            $table->string('concepto');
            $table->decimal('monto', 12, 2);
            $table->unsignedBigInteger('jornada_ruta_id')->nullable(); // FK en la migración de jornadas
            // pendiente | aplicado | condonado
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('nota')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'empleado_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('descuentos_empleado');

        Schema::table('rutas', function (Blueprint $table) {
            $table->dropForeign(['repartidor_id']);
        });

        Schema::dropIfExists('empleados');
    }
};
