<?php

namespace App\Services\Rutas;

use App\Exceptions\ReglaDeNegocio;
use App\Models\CargaJornada;
use App\Models\Empleado;
use App\Models\JornadaRuta;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Abre la jornada de una ruta y carga el camión.
 *
 * Lo que sube al camión sale del inventario de planta en ese momento: a
 * partir de aquí, cada garrafón está vendido, de vuelta en la bodega o
 * perdido, y eso es lo que el cuadre tiene que poder demostrar.
 */
class CargarCamion
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function __invoke(array $datos, User $usuario): JornadaRuta
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $empresaId = $usuario->empresa_id;
            $fecha = isset($datos['fecha']) ? Carbon::parse($datos['fecha']) : today();

            $this->exigirRutaLibre($datos['ruta_id'], $fecha);
            $this->exigirPersonaLibre($datos['repartidor_id'], $fecha, 'repartidor_id');

            if (! empty($datos['ayudante_id'])) {
                $this->exigirPersonaLibre($datos['ayudante_id'], $fecha, 'ayudante_id');
            }

            if (! empty($datos['vehiculo_id'])) {
                $this->exigirVehiculoLibre($datos['vehiculo_id'], $fecha);
            }

            $jornada = JornadaRuta::create([
                'empresa_id' => $empresaId,
                'ruta_id' => $datos['ruta_id'],
                'repartidor_id' => $datos['repartidor_id'],
                'ayudante_id' => $datos['ayudante_id'] ?? null,
                'vehiculo_id' => $datos['vehiculo_id'] ?? null,
                'fecha' => $fecha,
                'hora_salida' => $datos['hora_salida'] ?? now(),
                'estado' => JornadaRuta::ESTADO_EN_RUTA,
                'abierta_por' => $usuario->id,
            ]);

            $this->moverCarga($jornada, $datos['carga'], $usuario, esRecarga: false);

            return ($this->recalcularJornada)($jornada)
                ->load('ruta', 'repartidor', 'vehiculo', 'carga.producto');
        });
    }

    /**
     * Recarga a media ruta: el camión vuelve por más producto sin cerrar la
     * jornada.
     *
     * @param  list<array{producto_id: int, cantidad: int}>  $carga
     */
    public function recargar(JornadaRuta $jornada, array $carga, User $usuario): JornadaRuta
    {
        return DB::transaction(function () use ($jornada, $carga, $usuario) {
            if ($jornada->estado !== JornadaRuta::ESTADO_EN_RUTA) {
                throw new ReglaDeNegocio(
                    'Solo se puede recargar un camión que anda en ruta.',
                );
            }

            $this->moverCarga($jornada, $carga, $usuario, esRecarga: true);

            return ($this->recalcularJornada)($jornada)->load('carga.producto');
        });
    }

    /**
     * Una ruta no puede andar en dos camiones a la vez, pero sí puede salir
     * otra vez el mismo día una vez cerrada la salida anterior: el segundo
     * viaje de la tarde es normal.
     */
    private function exigirRutaLibre(int $rutaId, Carbon $fecha): void
    {
        $abierta = JornadaRuta::where('ruta_id', $rutaId)
            ->whereDate('fecha', $fecha)
            ->whereNotIn('estado', [JornadaRuta::ESTADO_CERRADA, JornadaRuta::ESTADO_ANULADA])
            ->exists();

        if ($abierta) {
            $ruta = Ruta::find($rutaId);

            throw new ReglaDeNegocio(
                "«{$ruta?->nombre}» todavía anda en ruta. Ciérrela antes de volver a cargarla.",
                'ruta_id',
            );
        }
    }

    /**
     * Y una persona no puede ir en dos camiones a la vez.
     *
     * Da igual en cuál de los dos asientos vaya: el que hoy es ayudante
     * de una ruta no puede estar manejando otra, y al revés. Si la
     * pantalla lo dejara pasar, los garrafones y el efectivo de dos
     * rutas se le cargarían a la misma persona.
     */
    private function exigirPersonaLibre(int $empleadoId, Carbon $fecha, string $campo): void
    {
        $ocupado = JornadaRuta::query()
            ->whereDate('fecha', $fecha)
            ->whereNotIn('estado', [JornadaRuta::ESTADO_CERRADA, JornadaRuta::ESTADO_ANULADA])
            ->where(fn ($q) => $q
                ->where('repartidor_id', $empleadoId)
                ->orWhere('ayudante_id', $empleadoId))
            ->exists();

        if ($ocupado) {
            $empleado = Empleado::find($empleadoId);

            throw new ReglaDeNegocio(
                "{$empleado?->nombre} ya anda en otra ruta ese día.",
                $campo,
            );
        }
    }

    /**
     * Un camión tampoco se parte en dos.
     *
     * Sin esto se podía mandar el mismo camión en las tres rutas del
     * día, y la pantalla lo daba por bueno.
     */
    private function exigirVehiculoLibre(int $vehiculoId, Carbon $fecha): void
    {
        $ocupado = JornadaRuta::where('vehiculo_id', $vehiculoId)
            ->whereDate('fecha', $fecha)
            ->whereNotIn('estado', [JornadaRuta::ESTADO_CERRADA, JornadaRuta::ESTADO_ANULADA])
            ->exists();

        if ($ocupado) {
            $vehiculo = Vehiculo::find($vehiculoId);

            throw new ReglaDeNegocio(
                "El «{$vehiculo?->nombre}» ya salió en otra ruta ese día.",
                'vehiculo_id',
            );
        }
    }

    /**
     * @param  list<array{producto_id: int, cantidad: int}>  $carga
     */
    private function moverCarga(JornadaRuta $jornada, array $carga, User $usuario, bool $esRecarga): void
    {
        if ($carga === []) {
            throw new ReglaDeNegocio('Indique qué producto lleva el camión.', 'carga');
        }

        $productos = Producto::lockForUpdate()
            ->whereIn('id', array_column($carga, 'producto_id'))
            ->get()
            ->keyBy('id');

        foreach ($carga as $fila) {
            $producto = $productos->get($fila['producto_id']);

            if (! $producto) {
                throw new ReglaDeNegocio('Uno de los productos no existe en esta purificadora.', 'carga');
            }

            $cantidad = (int) $fila['cantidad'];

            if ($cantidad <= 0) {
                continue;
            }

            $linea = CargaJornada::firstOrCreate([
                'jornada_ruta_id' => $jornada->id,
                'producto_id' => $producto->id,
            ]);

            $linea->increment($esRecarga ? 'cantidad_recargada' : 'cantidad_cargada', $cantidad);

            if (! $producto->controla_existencia) {
                continue;
            }

            $anterior = (float) $producto->existencia;
            $nueva = $anterior - $cantidad;

            $producto->update(['existencia' => $nueva]);

            MovimientoInventario::create([
                'empresa_id' => $jornada->empresa_id,
                'producto_id' => $producto->id,
                'fecha_hora' => now(),
                'tipo' => MovimientoInventario::TIPO_SALIDA_RUTA,
                'cantidad' => -$cantidad,
                'existencia_anterior' => $anterior,
                'existencia_nueva' => $nueva,
                'jornada_ruta_id' => $jornada->id,
                'concepto' => $esRecarga ? 'Recarga en ruta' : 'Carga del camión',
                'registrado_por' => $usuario->id,
            ]);
        }
    }
}
