<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nulo solo para el superadministrador del sistema (el que da de
            // alta purificadoras). Todo usuario normal pertenece a una empresa.
            $table->foreignId('empresa_id')->nullable()->after('id')
                ->constrained('empresas')->nullOnDelete();

            // V1 con un rol simple por usuario. Si más adelante hace falta
            // permisos finos, se cambia por spatie/laravel-permission.
            $table->string('rol', 30)->default('operador')->after('email');
            $table->string('telefono', 30)->nullable()->after('rol');
            $table->boolean('activo')->default(true)->after('telefono');
            $table->timestamp('ultimo_acceso_at')->nullable()->after('activo');
            $table->softDeletes();

            $table->index(['empresa_id', 'rol']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['empresa_id', 'rol']);
            $table->dropConstrainedForeignId('empresa_id');
            $table->dropColumn(['rol', 'telefono', 'activo', 'ultimo_acceso_at', 'deleted_at']);
        });
    }
};
