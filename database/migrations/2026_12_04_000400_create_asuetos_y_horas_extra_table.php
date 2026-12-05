<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los días que valen distinto y las horas de más.
 *
 * El domingo no entra aquí: en una purificadora se descansa entre
 * semana y se reparte el domingo, así que el domingo es un día
 * corriente y se paga como tal. Lo que sí vale distinto es el asueto
 * que alguien viene a trabajar, y las horas que se quedó de más.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asuetos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->date('fecha');
            $table->string('nombre');
            /*
             * Cuánto vale el día para quien viene a trabajarlo. Dos es
             * lo que manda la ley; se deja a mano porque cada
             * purificadora lo arregla a su manera y el día que cambie
             * no hay que tocar el sistema.
             */
            $table->decimal('recargo', 4, 2)->default(2.00);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'fecha']);
        });

        Schema::create('horas_extra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->cascadeOnDelete();
            $table->date('fecha');
            $table->decimal('horas', 5, 2);
            // Uno y medio es lo de ley; se deja a mano por lo mismo.
            $table->decimal('recargo', 4, 2)->default(1.50);
            $table->string('motivo')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empresa_id', 'fecha']);
            $table->index(['empleado_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('horas_extra');
        Schema::dropIfExists('asuetos');
    }
};
