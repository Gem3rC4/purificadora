<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Gasto;
use App\Models\Venta;
use App\Services\Reportes\ArchivoCsv;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sacar los datos a una hoja de cálculo.
 *
 * El corte se imprime y se firma, pero el contador pide los números en
 * archivo para su propia contabilidad. Son las tres cosas que pide: las
 * ventas, los gastos y los cobros del periodo, una fila por documento.
 */
class ExportacionController extends Controller
{
    public function __construct(private readonly ArchivoCsv $csv) {}

    public function ventas(Request $request): StreamedResponse
    {
        [$desde, $hasta] = $this->periodo($request);

        $ventas = Venta::activas()
            ->with(['cliente', 'jornada.ruta'])
            ->whereDate('fecha_hora', '>=', $desde)
            ->whereDate('fecha_hora', '<=', $hasta)
            ->orderBy('fecha_hora')
            ->orderBy('id')
            ->lazy();

        return ($this->csv)(
            "ventas-{$desde->toDateString()}-a-{$hasta->toDateString()}",
            ['Fecha', 'Hora', 'Número', 'Cliente', 'Dónde', 'Ruta', 'Forma de pago',
                'Subtotal', 'Descuento', 'Total', 'Al contado', 'Al crédito'],
            $this->filasDeVentas($ventas),
        );
    }

    public function gastos(Request $request): StreamedResponse
    {
        [$desde, $hasta] = $this->periodo($request);

        $gastos = Gasto::query()
            ->with(['categoria', 'proveedor', 'empleado', 'vehiculo', 'jornada.ruta'])
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->orderBy('fecha')
            ->orderBy('id')
            ->lazy();

        return ($this->csv)(
            "gastos-{$desde->toDateString()}-a-{$hasta->toDateString()}",
            ['Fecha', 'Descripción', 'Categoría', 'Proveedor', 'Comprobante', 'Forma de pago',
                'Ruta', 'Empleado', 'Vehículo', 'Monto'],
            $this->filasDeGastos($gastos),
        );
    }

    public function cobros(Request $request): StreamedResponse
    {
        [$desde, $hasta] = $this->periodo($request);

        $cobros = Cobro::query()
            ->with(['cliente', 'jornada.ruta'])
            ->where('estado', 'activo')
            ->whereDate('fecha_hora', '>=', $desde)
            ->whereDate('fecha_hora', '<=', $hasta)
            ->orderBy('fecha_hora')
            ->orderBy('id')
            ->lazy();

        return ($this->csv)(
            "cobros-{$desde->toDateString()}-a-{$hasta->toDateString()}",
            ['Fecha', 'Hora', 'Número', 'Cliente', 'Forma', 'Referencia', 'Ruta', 'Monto'],
            $this->filasDeCobros($cobros),
        );
    }

    /**
     * La lista de quién debe y cuánto.
     *
     * Es la hoja que se imprime para salir a cobrar, así que no lleva
     * periodo: lo que importa es el saldo de hoy, no lo que se vendió
     * entre dos fechas.
     */
    public function cartera(Request $request): StreamedResponse
    {
        $validado = $request->validate([
            'solo_vencidos' => ['nullable', 'boolean'],
            'ruta_id' => ['nullable', 'integer'],
        ]);

        $clientes = Cliente::query()
            ->with(['ruta', 'cargosVencidos'])
            ->where('saldo_credito', '>', 0)
            ->when($validado['ruta_id'] ?? null, fn ($q, $id) => $q->where('ruta_id', $id))
            ->when(
                $validado['solo_vencidos'] ?? false,
                fn ($q) => $q->whereHas('cargosVencidos'),
            )
            // Por ruta, que es como se sale a cobrar, y dentro de cada
            // una el que más debe primero.
            ->orderBy('ruta_id')
            ->orderByDesc('saldo_credito')
            ->lazy();

        return ($this->csv)(
            'cartera-al-'.today()->toDateString(),
            ['Código', 'Cliente', 'Teléfono', 'Dirección', 'Ruta', 'Debe',
                'Vencido', 'Días de atraso', 'Garrafones prestados'],
            $this->filasDeCartera($clientes),
        );
    }

    /**
     * @param  iterable<int, Cliente>  $clientes
     * @return iterable<int, list<string|null>>
     */
    private function filasDeCartera(iterable $clientes): iterable
    {
        foreach ($clientes as $cliente) {
            $vencido = (float) $cliente->cargosVencidos->sum('saldo_pendiente');

            // El atraso del cargo más viejo: es el que se reclama.
            $masViejo = $cliente->cargosVencidos
                ->sortBy('fecha_vencimiento')
                ->first();

            yield [
                $cliente->codigo,
                $cliente->nombre,
                $cliente->telefono,
                $cliente->direccion,
                $cliente->ruta?->nombre,
                ArchivoCsv::monto($cliente->saldo_credito),
                ArchivoCsv::monto($vencido),
                $masViejo ? (string) $masViejo->fecha_vencimiento->diffInDays(today()) : '',
                (string) $cliente->garrafones_prestados,
            ];
        }
    }

    /**
     * @param  iterable<int, Venta>  $ventas
     * @return iterable<int, list<string|null>>
     */
    private function filasDeVentas(iterable $ventas): iterable
    {
        foreach ($ventas as $venta) {
            yield [
                $venta->fecha_hora->format('d/m/Y'),
                $venta->fecha_hora->format('H:i'),
                $venta->numero,
                $venta->cliente?->nombre ?? 'Público general',
                $venta->canal === Venta::CANAL_RUTA ? 'Ruta' : 'Planta',
                $venta->jornada?->ruta?->nombre,
                $venta->forma_pago,
                ArchivoCsv::monto($venta->subtotal),
                ArchivoCsv::monto($venta->descuento),
                ArchivoCsv::monto($venta->total),
                ArchivoCsv::monto($venta->monto_contado),
                ArchivoCsv::monto($venta->monto_credito),
            ];
        }
    }

    /**
     * @param  iterable<int, Gasto>  $gastos
     * @return iterable<int, list<string|null>>
     */
    private function filasDeGastos(iterable $gastos): iterable
    {
        foreach ($gastos as $gasto) {
            yield [
                $gasto->fecha->format('d/m/Y'),
                $gasto->descripcion,
                $gasto->categoria?->nombre ?? 'Sin categoría',
                $gasto->proveedor?->nombre,
                $gasto->con_comprobante ? ($gasto->numero_comprobante ?: 'Sí') : 'Sin comprobante',
                $gasto->forma_pago,
                $gasto->jornada?->ruta?->nombre,
                $gasto->empleado?->nombre,
                $gasto->vehiculo?->nombre,
                ArchivoCsv::monto($gasto->monto),
            ];
        }
    }

    /**
     * @param  iterable<int, Cobro>  $cobros
     * @return iterable<int, list<string|null>>
     */
    private function filasDeCobros(iterable $cobros): iterable
    {
        foreach ($cobros as $cobro) {
            yield [
                $cobro->fecha_hora->format('d/m/Y'),
                $cobro->fecha_hora->format('H:i'),
                $cobro->numero,
                $cobro->cliente?->nombre,
                $cobro->forma_pago,
                $cobro->referencia,
                $cobro->jornada?->ruta?->nombre,
                ArchivoCsv::monto($cobro->monto),
            ];
        }
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodo(Request $request): array
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        $desde = Carbon::parse($validado['desde'] ?? today()->startOfMonth()->toDateString())->startOfDay();
        $hasta = Carbon::parse($validado['hasta'] ?? today()->toDateString())->startOfDay();

        return [$desde, $hasta];
    }
}
