<?php

namespace App\Services\Creditos;

use App\Exceptions\ReglaDeNegocio;
use App\Models\AplicacionCobro;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Correlativo;
use App\Models\JornadaRuta;
use App\Models\MovimientoCredito;
use App\Models\User;
use App\Services\Rutas\RecalcularJornada;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Registra el abono de un cliente a su cuenta.
 *
 * El abono se aplica a las facturas más viejas primero, que es como se
 * cobra en la práctica y lo que hace que la lista de vencidos sirva de
 * algo. Si el cobro se hizo en la ruta, el dinero entra al cuadre de esa
 * jornada.
 */
class RegistrarCobro
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function __invoke(array $datos, User $usuario): Cobro
    {
        // El celular del repartidor puede reintentar al recuperar señal.
        if (! empty($datos['uuid']) && $existente = Cobro::where('uuid', $datos['uuid'])->first()) {
            return $existente->load('cliente', 'aplicaciones.cargo');
        }

        try {
            return $this->registrar($datos, $usuario);
        } catch (UniqueConstraintViolationException $e) {
            $yaGuardado = ! empty($datos['uuid'])
                ? Cobro::where('uuid', $datos['uuid'])->first()
                : null;

            if (! $yaGuardado) {
                throw $e;
            }

            return $yaGuardado->load('cliente', 'aplicaciones.cargo');
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function registrar(array $datos, User $usuario): Cobro
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $cliente = Cliente::lockForUpdate()->find($datos['cliente_id']);

            if (! $cliente) {
                throw new ReglaDeNegocio('El cliente no existe en esta purificadora.', 'cliente_id');
            }

            $monto = round((float) $datos['monto'], 2);

            if ($monto <= 0) {
                throw new ReglaDeNegocio('El abono tiene que ser mayor que cero.', 'monto');
            }

            // Un dedazo (Q10,000 en vez de Q100) dejaría al cliente con un
            // saldo a favor que nunca entró a la caja, y con el que después
            // podría llevarse producto. Cobrar de más tiene que ser una
            // decisión, no un descuido: los anticipos se marcan.
            $deuda = $cliente->deuda();

            if ($monto > $deuda && ! ($datos['es_anticipo'] ?? false)) {
                throw new ReglaDeNegocio(
                    $deuda > 0
                        ? sprintf(
                            '«%s» debe Q %s y el abono es de Q %s. Corrija el monto o márquelo como anticipo.',
                            $cliente->nombre,
                            number_format($deuda, 2),
                            number_format($monto, 2),
                        )
                        : sprintf(
                            '«%s» no debe nada. Si está recibiendo un adelanto, márquelo como anticipo.',
                            $cliente->nombre,
                        ),
                    'monto',
                );
            }

            $jornada = $this->resolverJornada($datos, $usuario);
            $fechaHora = isset($datos['fecha_hora'])
                ? Carbon::parse($datos['fecha_hora'])
                : now();

            $cobro = Cobro::create([
                'uuid' => $datos['uuid'] ?? null,
                'empresa_id' => $usuario->empresa_id,
                'numero' => Correlativo::siguiente($usuario->empresa_id, Correlativo::COBRO),
                'cliente_id' => $cliente->id,
                'jornada_ruta_id' => $jornada?->id,
                'fecha_hora' => $fechaHora,
                'monto' => $monto,
                'forma_pago' => $datos['forma_pago'] ?? 'efectivo',
                'referencia' => $datos['referencia'] ?? null,
                'estado' => 'activo',
                'nota' => $datos['nota'] ?? null,
                'registrado_por' => $usuario->id,
                'sincronizado_at' => isset($datos['uuid']) ? now() : null,
            ]);

            $this->aplicarALosCargosMasViejos($cobro, $cliente, $monto);
            $this->bajarElSaldo($cobro, $cliente, $monto, $usuario);

            if ($jornada) {
                ($this->recalcularJornada)($jornada);
            }

            return $cobro->load('cliente', 'aplicaciones.cargo');
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function resolverJornada(array $datos, User $usuario): ?JornadaRuta
    {
        if (empty($datos['jornada_ruta_id'])) {
            return null;
        }

        $jornada = JornadaRuta::find($datos['jornada_ruta_id']);

        if (! $jornada) {
            throw new ReglaDeNegocio('La ruta no existe en esta purificadora.', 'jornada_ruta_id');
        }

        $jornada->exigirQuePuedaOperarla($usuario);

        if (in_array($jornada->estado, [JornadaRuta::ESTADO_CERRADA, JornadaRuta::ESTADO_ANULADA], true)) {
            throw new ReglaDeNegocio(
                'Esa ruta ya está cerrada. Pida al administrador que la reabra para registrar el cobro.',
                'jornada_ruta_id',
            );
        }

        return $jornada;
    }

    /**
     * Lo viejo se salda primero. Lo que sobre queda como saldo a favor del
     * cliente, sin inventar facturas que no existen.
     */
    private function aplicarALosCargosMasViejos(Cobro $cobro, Cliente $cliente, float $monto): void
    {
        $porAplicar = $monto;

        $cargos = MovimientoCredito::where('cliente_id', $cliente->id)
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->where('saldo_pendiente', '>', 0)
            ->orderBy('fecha_hora')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($cargos as $cargo) {
            if ($porAplicar <= 0.001) {
                break;
            }

            $aplicado = min($porAplicar, (float) $cargo->saldo_pendiente);

            AplicacionCobro::create([
                'cobro_id' => $cobro->id,
                'movimiento_cargo_id' => $cargo->id,
                'monto_aplicado' => round($aplicado, 2),
            ]);

            $cargo->update([
                'saldo_pendiente' => round((float) $cargo->saldo_pendiente - $aplicado, 2),
            ]);

            $porAplicar = round($porAplicar - $aplicado, 2);
        }
    }

    private function bajarElSaldo(Cobro $cobro, Cliente $cliente, float $monto, User $usuario): void
    {
        $anterior = (float) $cliente->saldo_credito;
        $nuevo = round($anterior - $monto, 2);

        $cliente->update(['saldo_credito' => $nuevo]);

        MovimientoCredito::create([
            'empresa_id' => $cobro->empresa_id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => $cobro->fecha_hora,
            'tipo' => MovimientoCredito::TIPO_ABONO,
            'monto' => $monto,
            'saldo_anterior' => $anterior,
            'saldo_nuevo' => $nuevo,
            'cobro_id' => $cobro->id,
            'concepto' => "Abono {$cobro->numero}",
            'registrado_por' => $usuario->id,
        ]);
    }
}
