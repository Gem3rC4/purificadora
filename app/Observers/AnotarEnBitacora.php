<?php

namespace App\Observers;

use App\Models\Bitacora;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\PrecioCliente;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Database\Eloquent\Model;

/**
 * Anota en la bitácora los cambios de los catálogos.
 *
 * Solo se anota lo que hace una persona con su sesión abierta: la
 * bitácora existe para responder «¿quién le puso ese precio?», y una
 * fila sin nombre no responde nada. Lo que se hace desde la terminal lo
 * hace quien tiene la llave del servidor, y queda en el historial de la
 * terminal, no aquí.
 *
 * Tampoco se anotan las ventas ni los cobros: esos ya llevan su propio
 * rastro, se cuentan por miles al mes y ahogarían lo que sí importa.
 */
class AnotarEnBitacora
{
    /** Cómo se llama en español cada cosa que se vigila. */
    public const VIGILADOS = [
        Producto::class => 'producto',
        PrecioCliente::class => 'precio pactado',
        Cliente::class => 'cliente',
        User::class => 'cuenta',
        Empleado::class => 'empleado',
        Ruta::class => 'ruta',
        Vehiculo::class => 'vehículo',
        Empresa::class => 'purificadora',
    ];

    /**
     * Campos que cambian solos con cada venta: anotarlos llenaría la
     * bitácora de ruido y escondería el cambio que sí hizo alguien.
     */
    private const SIN_ANOTAR = [
        'existencia', 'saldo_credito', 'garrafones_prestados', 'deposito_en_garantia',
        'ultimo_acceso_at', 'password', 'remember_token', 'updated_at', 'created_at',
        'uuid', 'deleted_at',
    ];

    public function created(Model $modelo): void
    {
        $this->anotar($modelo, Bitacora::ACCION_CREO, []);
    }

    public function updated(Model $modelo): void
    {
        $cambios = $this->cambios($modelo);

        // Si solo cambió un campo de los que se mueven solos, no hay nada
        // que contarle a nadie.
        if ($cambios === []) {
            return;
        }

        $this->anotar($modelo, Bitacora::ACCION_CAMBIO, $cambios);
    }

    public function deleted(Model $modelo): void
    {
        $this->anotar($modelo, Bitacora::ACCION_ELIMINO, []);
    }

    /**
     * @return array<string, array{antes: mixed, despues: mixed}>
     */
    private function cambios(Model $modelo): array
    {
        $cambios = [];

        foreach ($modelo->getChanges() as $campo => $despues) {
            if (in_array($campo, self::SIN_ANOTAR, true)) {
                continue;
            }

            $cambios[$campo] = [
                'antes' => $this->legible($modelo->getOriginal($campo)),
                'despues' => $this->legible($despues),
            ];
        }

        // La contraseña no se guarda nunca, pero que se cambió sí se anota.
        if (array_key_exists('password', $modelo->getChanges())) {
            $cambios['contraseña'] = ['antes' => null, 'despues' => 'cambiada'];
        }

        return $cambios;
    }

    /**
     * @param  array<string, array{antes: mixed, despues: mixed}>  $cambios
     */
    private function anotar(Model $modelo, string $accion, array $cambios): void
    {
        $usuario = auth()->user();

        if (! $usuario) {
            return;
        }

        $empresaId = $modelo->getAttribute('empresa_id')
            ?? ($modelo instanceof Empresa ? $modelo->getKey() : null)
            ?? $usuario->empresa_id;

        if (! $empresaId) {
            return;
        }

        Bitacora::create([
            'empresa_id' => $empresaId,
            'user_id' => $usuario->id,
            'fecha_hora' => now(),
            'accion' => $accion,
            'sobre' => self::VIGILADOS[$modelo::class] ?? class_basename($modelo),
            'registro_id' => $modelo->getKey(),
            'titulo' => $this->titulo($modelo),
            'cambios' => $cambios ?: null,
            'ip' => request()->ip(),
        ]);
    }

    /** Cómo nombrar el registro en la lista. */
    private function titulo(Model $modelo): ?string
    {
        if ($modelo instanceof PrecioCliente) {
            return trim(sprintf(
                '%s · %s',
                $modelo->cliente?->nombre ?? 'Cliente',
                $modelo->producto?->nombre ?? 'Producto',
            ));
        }

        foreach (['nombre', 'name', 'descripcion', 'codigo'] as $campo) {
            if (filled($modelo->getAttribute($campo))) {
                return (string) $modelo->getAttribute($campo);
            }
        }

        return null;
    }

    private function legible(mixed $valor): mixed
    {
        if ($valor instanceof \DateTimeInterface) {
            return $valor->format('Y-m-d H:i');
        }

        return is_scalar($valor) || $valor === null ? $valor : (string) json_encode($valor);
    }
}
