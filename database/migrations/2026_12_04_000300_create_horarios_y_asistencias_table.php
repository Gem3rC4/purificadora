<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El horario de cada quien y si vino a trabajar.
 *
 * La planilla sumaba el sueldo completo aunque el empleado hubiera
 * faltado cuatro días o hubiera entrado a mitad de mes. No es que
 * faltara la función: el número que salía podía estar mal y nada lo
 * advertía.
 *
 * El horario va día por día de la semana y no en una sola casilla
 * porque en una purificadora el sábado es medio día y el que descansa
 * entre semana trabaja el domingo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('horarios_empleado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->cascadeOnDelete();
            // 1 es lunes y 7 domingo, igual que en el resto del sistema.
            $table->unsignedTinyInteger('dia');
            $table->boolean('trabaja')->default(true);
            $table->time('hora_entrada')->nullable();
            $table->time('hora_salida')->nullable();
            $table->timestamps();

            $table->unique(['empleado_id', 'dia']);
        });

        Schema::create('asistencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->cascadeOnDelete();
            $table->date('fecha');
            // presente | falta | permiso | vacaciones | suspension | descanso
            $table->string('estado', 20);
            /*
             * Si ese día se le paga o no. Va aparte del estado porque un
             * permiso puede ser con goce o sin goce, y una falta puede
             * justificarse y aun así descontarse: eso lo decide el
             * dueño, no una tabla fija.
             */
            $table->boolean('se_paga')->default(true);
            $table->boolean('justificada')->default(false);
            $table->string('motivo')->nullable();
            // A qué hora llegó de verdad. Todavía no cambia el pago;
            // sirve para ver quién llega tarde todos los días.
            $table->time('hora_entrada')->nullable();
            $table->time('hora_salida')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Un empleado tiene un solo estado por día.
            $table->unique(['empleado_id', 'fecha']);
            $table->index(['empresa_id', 'fecha']);
        });

        /*
         * A los que ya están se les pone el horario corriente de una
         * purificadora: de lunes a sábado, de siete a cinco. Queda a la
         * vista y se cambia desde la ficha, pero nadie arranca con la
         * pantalla en blanco.
         */
        $empleados = DB::table('empleados')->whereNull('deleted_at')->get(['id', 'empresa_id']);
        $ahora = now();

        foreach ($empleados as $empleado) {
            $filas = [];

            foreach (range(1, 7) as $dia) {
                $filas[] = [
                    'empresa_id' => $empleado->empresa_id,
                    'empleado_id' => $empleado->id,
                    'dia' => $dia,
                    'trabaja' => $dia !== 7,
                    'hora_entrada' => $dia === 7 ? null : '07:00:00',
                    'hora_salida' => $dia === 7 ? null : ($dia === 6 ? '13:00:00' : '17:00:00'),
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }

            DB::table('horarios_empleado')->insert($filas);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asistencias');
        Schema::dropIfExists('horarios_empleado');
    }
};
