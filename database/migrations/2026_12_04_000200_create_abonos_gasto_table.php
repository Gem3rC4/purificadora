<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los abonos a lo que se le debe a un proveedor.
 *
 * Una cuenta de Q1,450 casi nunca se paga de un solo: se le abonan Q500
 * el lunes y el resto cuando entra la venta del fin de semana. Antes el
 * sistema solo sabía «pagada» o «sin pagar», así que ese abono no tenía
 * dónde anotarse y el saldo del proveedor quedaba inflado.
 *
 * El gasto sigue guardando «fecha_pago»: es el día en que terminó de
 * pagarse, y por eso se llena hasta que el saldo llega a cero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abonos_gasto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('gasto_id')->constrained('gastos')->cascadeOnDelete();
            $table->date('fecha');
            $table->decimal('monto', 12, 2);
            $table->string('forma_pago', 20)->default('efectivo');
            // Si el dinero salió de la gaveta del mostrador, el corte de
            // ese día tiene que descontarlo.
            $table->boolean('pagado_de_caja')->default(false);
            $table->string('nota')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['empresa_id', 'fecha']);
            $table->index('gasto_id');
        });

        /*
         * Lo que ya estaba pagado se vuelve un abono por el total: así
         * hay una sola manera de contar el dinero que salió, y el corte
         * de aquel día sigue dando lo mismo que daba.
         */
        DB::statement(<<<'SQL'
            insert into abonos_gasto
                (empresa_id, gasto_id, fecha, monto, forma_pago, pagado_de_caja, nota, registrado_por, created_at, updated_at)
            select
                empresa_id, id, fecha_pago, monto,
                coalesce(forma_pago, 'efectivo'), pagado_de_caja,
                'Pago registrado antes de llevar abonos', registrado_por, now(), now()
            from gastos
            where al_credito = true and fecha_pago is not null and deleted_at is null
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('abonos_gasto');
    }
};
