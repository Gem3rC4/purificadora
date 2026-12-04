<?php

namespace App\Services\Reportes;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Una hoja de cálculo que el contador pueda abrir.
 *
 * Se entrega CSV y no un .xlsx de verdad: Excel lo abre igual, no hace
 * falta meterle otra dependencia al proyecto, y el archivo se puede leer
 * aunque algún día nadie tenga Excel.
 */
class ArchivoCsv
{
    /**
     * Excel de Windows solo respeta los acentos si el archivo empieza con
     * esta marca; sin ella «Garrafón» llega como «GarrafÃ³n».
     */
    private const MARCA_UTF8 = "\xEF\xBB\xBF";

    /**
     * @param  list<string>  $encabezados
     * @param  iterable<int, list<string|int|float|null>>  $filas
     */
    public function __invoke(string $nombre, array $encabezados, iterable $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($encabezados, $filas) {
            $salida = fopen('php://output', 'w');

            fwrite($salida, self::MARCA_UTF8);
            fputcsv($salida, $encabezados, escape: '');

            foreach ($filas as $fila) {
                fputcsv($salida, $fila, escape: '');
            }

            fclose($salida);
        }, $this->nombreDeArchivo($nombre), [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** Los montos van sin separador de miles: así Excel los suma. */
    public static function monto(float|string|null $monto): string
    {
        return number_format((float) $monto, 2, '.', '');
    }

    private function nombreDeArchivo(string $nombre): string
    {
        $limpio = preg_replace('/[^A-Za-z0-9_-]+/', '-', $nombre) ?? 'reporte';

        return trim($limpio, '-').'.csv';
    }
}
