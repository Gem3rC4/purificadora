<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rutas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('nombre');                 // "Ruta 2 · Barberena"
            $table->string('descripcion')->nullable();
            $table->foreignId('repartidor_id')->nullable(); // empleado habitual; FK se agrega en la migración de empleados
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['empresa_id', 'activo']);
        });

        Schema::create('vehiculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('nombre');                 // "Camión azul"
            $table->string('placa', 20)->nullable();
            $table->unsignedInteger('capacidad_garrafones')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['empresa_id', 'activo']);
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('codigo', 40)->nullable();
            $table->string('nombre');                 // "Garrafón 5 galones"
            // garrafon | botella | bolsa | insumo | otro
            $table->string('tipo', 20)->default('garrafon');
            $table->string('unidad', 20)->default('unidad');
            $table->decimal('precio_base', 12, 2)->default(0);
            $table->decimal('costo', 12, 2)->default(0);
            // El garrafón viaja en envase retornable: al venderlo se presta el
            // envase si el cliente no entrega uno vacío a cambio.
            $table->boolean('retornable')->default(false);
            $table->boolean('vendible')->default(true);   // false para insumos
            $table->boolean('controla_existencia')->default(true);
            $table->decimal('existencia', 12, 2)->default(0);
            $table->decimal('existencia_minima', 12, 2)->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'codigo']);
            $table->index(['empresa_id', 'tipo', 'activo']);
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('codigo', 40)->nullable();
            $table->string('nombre');
            // casa | tienda | empresa | institucion
            $table->string('tipo', 20)->default('casa');
            $table->string('nit', 20)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('telefono_alterno', 30)->nullable();
            $table->string('direccion')->nullable();
            $table->string('referencia')->nullable();     // "frente a la iglesia"
            $table->string('municipio')->nullable();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->foreignId('ruta_id')->nullable()->constrained('rutas')->nullOnDelete();
            $table->unsignedSmallInteger('orden_en_ruta')->nullable();

            // Crédito: límite pactado y saldo vivo (lo mantienen los
            // movimientos_credito dentro de la misma transacción).
            $table->boolean('permite_credito')->default(false);
            $table->decimal('limite_credito', 12, 2)->default(0);
            $table->decimal('saldo_credito', 12, 2)->default(0);
            $table->unsignedSmallInteger('dias_credito')->default(0);

            // Garrafones que el cliente tiene en su poder y no ha devuelto.
            $table->integer('garrafones_prestados')->default(0);
            $table->integer('limite_garrafones_prestados')->nullable();

            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'codigo']);
            $table->index(['empresa_id', 'activo']);
            $table->index(['empresa_id', 'ruta_id']);
            $table->index(['empresa_id', 'nombre']);
        });

        // Precio pactado con un cliente concreto para un producto concreto.
        // Si no hay fila, se usa productos.precio_base.
        Schema::create('precios_cliente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->decimal('precio', 12, 2);
            $table->timestamps();

            $table->unique(['cliente_id', 'producto_id']);
        });

        Schema::create('categorias_gasto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('nombre');                 // combustible, sellos, luz...
            $table->boolean('es_de_ruta')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categorias_gasto');
        Schema::dropIfExists('precios_cliente');
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('vehiculos');
        Schema::dropIfExists('rutas');
    }
};
