<?php

namespace App\Console\Commands;

use App\Models\CategoriaGasto;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Scopes\EmpresaScope;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Dar de alta una purificadora con su primer administrador.
 *
 * Es el primer paso al llegar a un cliente nuevo: sin esto había que
 * meter la empresa a mano en la base de datos, y sin un administrador
 * nadie podía entrar a configurar lo suyo.
 */
class InstalarPurificadora extends Command
{
    protected $signature = 'purificadora:instalar
        {--nombre= : Razón social de la purificadora}
        {--comercial= : Nombre con el que la conoce la gente}
        {--nit= : NIT}
        {--telefono= : Teléfono}
        {--municipio= : Municipio}
        {--departamento= : Departamento}
        {--admin= : Nombre del administrador}
        {--email= : Correo con el que entrará}
        {--sin-catalogo : No crear los productos y categorías de arranque}';

    protected $description = 'Da de alta una purificadora nueva con su primer administrador';

    /** Con qué arranca una purificadora el primer día. */
    private const PRODUCTOS = [
        ['Garrafón 5 galones', 'GAR-5G', Producto::TIPO_GARRAFON, 15.00, 4.50, true],
        ['Botella 600 ml (paquete 24)', 'BOT-600', Producto::TIPO_BOTELLA, 35.00, 22.00, false],
        ['Fardo de bolsas de agua', 'BOL-FARDO', Producto::TIPO_BOLSA, 12.00, 7.00, false],
    ];

    private const CATEGORIAS_DE_GASTO = [
        ['Combustible', true],
        ['Mantenimiento de vehículo', true],
        ['Peajes y viáticos', true],
        ['Tapones, sellos y etiquetas', false],
        ['Energía eléctrica', false],
        ['Mantenimiento de planta', false],
        ['Otros', false],
    ];

    public function handle(): int
    {
        $this->components->info('Alta de una purificadora nueva');

        $empresa = [
            'nombre' => $this->pedir('nombre', 'Razón social de la purificadora', 'Purificadora Agua Viva'),
            'nombre_comercial' => $this->pedir('comercial', 'Nombre comercial (opcional)', '', false),
            'nit' => $this->pedir('nit', 'NIT (opcional)', '', false),
            'telefono' => $this->pedir('telefono', 'Teléfono (opcional)', '', false),
            'municipio' => $this->pedir('municipio', 'Municipio', 'Cuilapa'),
            'departamento' => $this->pedir('departamento', 'Departamento', 'Santa Rosa'),
        ];

        if (Empresa::withoutGlobalScopes()->where('nombre', $empresa['nombre'])->exists()) {
            $this->components->error("Ya hay una purificadora llamada «{$empresa['nombre']}».");

            return self::FAILURE;
        }

        $admin = [
            'name' => $this->pedir('admin', 'Nombre del administrador', 'Dueño'),
            'email' => $this->pedir('email', 'Correo con el que va a entrar', ''),
        ];

        if (User::withoutGlobalScopes()->where('email', $admin['email'])->exists()) {
            $this->components->error("Ya hay una cuenta con el correo {$admin['email']}.");

            return self::FAILURE;
        }

        $clave = $this->contrasena();

        if ($clave === null) {
            return self::FAILURE;
        }

        try {
            validator(['password' => $clave], ['password' => [Password::min(8)]])->validate();
        } catch (ValidationException $e) {
            $this->components->error($e->validator->errors()->first('password'));

            return self::FAILURE;
        }

        $conCatalogo = ! $this->option('sin-catalogo') && (
            ! $this->input->isInteractive() || confirm('¿Creo los productos y categorías de arranque?', default: true)
        );

        $creada = DB::transaction(function () use ($empresa, $admin, $clave, $conCatalogo) {
            $nueva = Empresa::create(array_map(
                fn ($valor) => $valor === '' ? null : $valor,
                $empresa,
            ));

            /*
             * Todo lo que se cree a continuación lleva empresa_id, y el
             * filtro por empresa se resuelve con la sesión, que aquí no
             * existe: hay que decirle de qué purificadora se trata.
             */
            EmpresaScope::paraEmpresa($nueva->id, function () use ($nueva, $admin, $clave, $conCatalogo) {
                User::create([
                    'empresa_id' => $nueva->id,
                    'name' => $admin['name'],
                    'email' => $admin['email'],
                    'password' => Hash::make($clave),
                    'rol' => User::ROL_ADMIN,
                    'email_verified_at' => now(),
                ]);

                if (! $conCatalogo) {
                    return;
                }

                foreach (self::PRODUCTOS as [$nombre, $codigo, $tipo, $precio, $costo, $retornable]) {
                    Producto::create([
                        'empresa_id' => $nueva->id,
                        'nombre' => $nombre,
                        'codigo' => $codigo,
                        'tipo' => $tipo,
                        'precio_base' => $precio,
                        'costo' => $costo,
                        'retornable' => $retornable,
                        'existencia' => 0,
                        'existencia_minima' => 0,
                    ]);
                }

                foreach (self::CATEGORIAS_DE_GASTO as [$nombre, $esDeRuta]) {
                    CategoriaGasto::create([
                        'empresa_id' => $nueva->id,
                        'nombre' => $nombre,
                        'es_de_ruta' => $esDeRuta,
                    ]);
                }
            });

            return $nueva;
        });

        $this->newLine();
        $this->components->info("«{$creada->nombre}» quedó dada de alta.");
        $this->components->twoColumnDetail('Administrador', $admin['email']);

        if ($conCatalogo) {
            $this->components->twoColumnDetail('Productos de arranque', (string) count(self::PRODUCTOS));
            $this->components->twoColumnDetail('Categorías de gasto', (string) count(self::CATEGORIAS_DE_GASTO));
        }

        $this->newLine();
        $this->line('  Lo que sigue, entrando con esa cuenta:');
        $this->line('  1. Configuración → Productos: revisar los precios.');
        $this->line('  2. Configuración → Rutas y Vehículos: dar de alta los recorridos.');
        $this->line('  3. Empleados, y luego Configuración → Cuentas para darles acceso.');
        $this->line('  4. Bodega: registrar la producción que ya tengan.');
        $this->newLine();

        return self::SUCCESS;
    }

    /**
     * La contraseña del administrador.
     *
     * No se acepta como opción de la línea de comandos: quedaría escrita
     * en el historial de la terminal. En una instalación por script se
     * pasa en la variable de entorno PURIFICADORA_CLAVE.
     */
    private function contrasena(): ?string
    {
        if (! $this->input->isInteractive()) {
            $delEntorno = env('PURIFICADORA_CLAVE');

            if (blank($delEntorno)) {
                $this->components->error(
                    'Sin terminal no se puede preguntar la contraseña. '
                    .'Ponga PURIFICADORA_CLAVE en el entorno, o ejecute el comando a mano.',
                );

                return null;
            }

            return $delEntorno;
        }

        $clave = password('Contraseña del administrador', required: true);

        if ($clave !== password('Repítala', required: true)) {
            $this->components->error('Las dos contraseñas no coinciden.');

            return null;
        }

        return $clave;
    }

    /** Toma el dato de la opción si vino, y si no lo pregunta. */
    private function pedir(string $opcion, string $etiqueta, string $porDefecto, bool $requerido = true): string
    {
        $valor = $this->option($opcion);

        if ($valor !== null) {
            return trim($valor);
        }

        if (! $this->input->isInteractive()) {
            return $porDefecto;
        }

        return trim(text(
            label: $etiqueta,
            placeholder: $porDefecto,
            default: $requerido ? $porDefecto : '',
            required: $requerido,
        ));
    }
}
