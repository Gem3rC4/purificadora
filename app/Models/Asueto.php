<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Un día de asueto del calendario de la purificadora.
 *
 * Quien descansa el asueto se le paga igual, que es lo que ya pasa
 * solo: un día sin nada anotado es un día pagado. Lo que este
 * calendario sirve es para saber quién vino a trabajarlo, porque ese
 * día se le paga distinto.
 */
class Asueto extends Model
{
    use HasFactory, PerteneceAEmpresa;

    protected $table = 'asuetos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'recargo' => 'decimal:2',
            'activo' => 'boolean',
        ];
    }

    /**
     * Los asuetos de ley en Guatemala para un año.
     *
     * Los tres de Semana Santa se mueven con la Pascua, así que se
     * calculan. El 24 y el 31 son medio día en la ley; aquí van
     * completos porque en la purificadora se cierra, y quien los
     * trabaje se le arregla con el recargo del día.
     *
     * No entra la fiesta del pueblo: esa la agrega cada quien, porque
     * en Santa Rosa no cae el mismo día que en otro departamento.
     *
     * @return list<array{fecha: string, nombre: string}>
     */
    public static function deGuatemala(int $anio): array
    {
        $pascua = static::domingoDePascua($anio);

        $dias = [
            [$anio.'-01-01', 'Año Nuevo'],
            [$pascua->copy()->subDays(3)->toDateString(), 'Jueves Santo'],
            [$pascua->copy()->subDays(2)->toDateString(), 'Viernes Santo'],
            [$pascua->copy()->subDay()->toDateString(), 'Sábado de Gloria'],
            [$anio.'-05-01', 'Día del Trabajo'],
            [$anio.'-06-30', 'Día del Ejército'],
            [$anio.'-09-15', 'Día de la Independencia'],
            [$anio.'-10-20', 'Día de la Revolución'],
            [$anio.'-11-01', 'Día de Todos los Santos'],
            [$anio.'-12-24', 'Nochebuena'],
            [$anio.'-12-25', 'Navidad'],
            [$anio.'-12-31', 'Fin de Año'],
        ];

        return array_map(
            fn (array $dia) => ['fecha' => $dia[0], 'nombre' => $dia[1]],
            $dias,
        );
    }

    /** El domingo de Pascua de un año, por la cuenta de Gauss. */
    private static function domingoDePascua(int $anio): Carbon
    {
        $a = $anio % 19;
        $b = intdiv($anio, 100);
        $c = $anio % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($anio, $mes, $dia)->startOfDay();
    }
}
