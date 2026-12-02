<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Correlativo extends Model
{
    use PerteneceAEmpresa;

    public const VENTA = 'venta';

    public const PEDIDO = 'pedido';

    public const COBRO = 'cobro';

    /**
     * @var array<string, array{prefijo: string}>
     */
    protected const PREFIJOS = [
        self::VENTA => ['prefijo' => 'VTA-'],
        self::PEDIDO => ['prefijo' => 'PED-'],
        self::COBRO => ['prefijo' => 'COB-'],
    ];

    protected $table = 'correlativos';

    protected $guarded = ['id'];

    /**
     * Entrega el siguiente número y lo reserva. Debe llamarse dentro de una
     * transacción: el bloqueo de fila es lo que impide que dos cajas
     * simultáneas emitan el mismo número.
     */
    public static function siguiente(int $empresaId, string $documento): string
    {
        $fila = static::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('documento', $documento)
            ->lockForUpdate()
            ->first();

        if (! $fila) {
            static::withoutGlobalScopes()->insertOrIgnore([
                'empresa_id' => $empresaId,
                'documento' => $documento,
                'prefijo' => static::PREFIJOS[$documento]['prefijo'] ?? '',
                'ultimo' => 0,
                'relleno' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $fila = static::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('documento', $documento)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $siguiente = $fila->ultimo + 1;

        DB::table('correlativos')
            ->where('id', $fila->id)
            ->update(['ultimo' => $siguiente, 'updated_at' => now()]);

        return $fila->prefijo.str_pad((string) $siguiente, $fila->relleno, '0', STR_PAD_LEFT);
    }
}
