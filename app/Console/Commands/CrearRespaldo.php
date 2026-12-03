<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * Una copia de la base de datos.
 *
 * Lo que se perdería sin esto no es la aplicación —esa se reinstala— sino
 * la cartera: quién le debe cuánto a la purificadora, cuántos garrafones
 * tiene prestados cada cliente y el historial de ventas del año.
 */
class CrearRespaldo extends Command
{
    protected $signature = 'respaldo:crear
        {--conservar=14 : Cuántos respaldos guardar antes de borrar los más viejos}';

    protected $description = 'Guarda una copia comprimida de la base de datos';

    private const CARPETA = 'respaldos';

    public function handle(): int
    {
        $conexion = config('database.default');
        $db = config("database.connections.{$conexion}");

        if (($db['driver'] ?? null) !== 'pgsql') {
            $this->components->error("El respaldo está hecho para PostgreSQL, y la conexión «{$conexion}» es {$db['driver']}.");

            return self::FAILURE;
        }

        $disco = Storage::disk('local');
        $disco->makeDirectory(self::CARPETA);

        $nombre = sprintf('%s/aguagestion-%s.sql.gz', self::CARPETA, now()->format('Y-m-d-Hi'));
        $destino = $disco->path($nombre);

        $this->components->task("Respaldando «{$db['database']}»", function () use ($db, $destino) {
            /*
             * La contraseña va por el entorno y no en la línea de
             * comandos: ahí la vería cualquiera con un «ps».
             */
            $resultado = Process::timeout(600)
                ->env(['PGPASSWORD' => (string) ($db['password'] ?? '')])
                ->run(sprintf(
                    'pg_dump --host=%s --port=%s --username=%s --dbname=%s --no-owner --no-privileges | gzip -9 > %s',
                    escapeshellarg((string) $db['host']),
                    escapeshellarg((string) $db['port']),
                    escapeshellarg((string) $db['username']),
                    escapeshellarg((string) $db['database']),
                    escapeshellarg($destino),
                ));

            if ($resultado->failed()) {
                // El error de pg_dump, sin arrastrar el comando entero.
                $this->error(trim($resultado->errorOutput()) ?: 'pg_dump falló.');

                return false;
            }

            return true;
        });

        // Un archivo vacío o diminuto quiere decir que el volcado se cortó;
        // dejarlo pasar sería peor que no tener respaldo, porque engaña.
        $tamano = is_file($destino) ? (int) filesize($destino) : 0;

        if ($tamano < 1024) {
            @unlink($destino);
            $this->components->error('El respaldo salió vacío. No se guardó nada.');

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Archivo', $disco->path($nombre));
        $this->components->twoColumnDetail('Tamaño', $this->enMegas($tamano));

        $this->borrarLosViejos($disco, (int) $this->option('conservar'));

        return self::SUCCESS;
    }

    /**
     * Los respaldos no se acumulan para siempre: en un disco lleno dejan
     * de escribirse justo cuando más harían falta.
     */
    private function borrarLosViejos(Filesystem $disco, int $conservar): void
    {
        if ($conservar < 1) {
            return;
        }

        $archivos = collect($disco->files(self::CARPETA))
            ->filter(fn (string $ruta) => str_ends_with($ruta, '.sql.gz'))
            ->sortDesc()   // El nombre lleva la fecha, así que ordena por antigüedad.
            ->values();

        $sobran = $archivos->slice($conservar);

        foreach ($sobran as $archivo) {
            $disco->delete($archivo);
        }

        if ($sobran->isNotEmpty()) {
            $this->components->twoColumnDetail('Respaldos viejos borrados', (string) $sobran->count());
        }

        $this->components->twoColumnDetail('Respaldos guardados', (string) min($archivos->count(), $conservar));
    }

    private function enMegas(int $bytes): string
    {
        return number_format($bytes / 1048576, 2).' MB';
    }
}
