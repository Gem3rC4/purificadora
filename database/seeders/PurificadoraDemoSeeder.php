<?php

namespace Database\Seeders;

use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\MovimientoInventario;
use App\Models\PrecioCliente;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\Scopes\EmpresaScope;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Datos de arranque de una purificadora de ejemplo, con los nombres y
 * precios de los bocetos (Agua Viva, Cuilapa, Q15 el garrafón).
 */
class PurificadoraDemoSeeder extends Seeder
{
    public function run(): void
    {
        $empresa = Empresa::firstOrCreate(
            ['nombre' => 'Purificadora Agua Viva'],
            [
                'nombre_comercial' => 'Agua Viva',
                'telefono' => '0000-0000',
                'municipio' => 'Cuilapa',
                'departamento' => 'Santa Rosa',
            ],
        );

        EmpresaScope::paraEmpresa($empresa->id, function () use ($empresa) {
            $admin = User::firstOrCreate(
                ['email' => 'admin@aguaviva.test'],
                [
                    'empresa_id' => $empresa->id,
                    'name' => 'Carlos Ramírez',
                    'password' => Hash::make('password'),
                    'rol' => User::ROL_ADMIN,
                ],
            );

            /*
             * Quien atiende el mostrador. Lleva su propio rol porque no
             * es el dueño: cobra, vende y cuadra la gaveta, pero no entra
             * a la planilla ni a la bitácora. Va ligada a un empleado
             * para que el faltante de caja tenga a quién anotársele.
             */
            $mostrador = User::firstOrCreate(
                ['email' => 'mostrador@aguaviva.test'],
                [
                    'empresa_id' => $empresa->id,
                    'name' => 'María Pérez',
                    'password' => Hash::make('password'),
                    'rol' => User::ROL_OPERADOR,
                ],
            );

            $empleadaDeMostrador = Empleado::firstOrCreate(
                ['empresa_id' => $empresa->id, 'nombre' => 'María Pérez'],
                [
                    'puesto' => 'mostrador',
                    'salario_base' => 3200.00,
                    'fecha_ingreso' => now()->subYear(),
                ],
            );

            $empleadaDeMostrador->update(['user_id' => $mostrador->id]);

            // --- Productos ---
            $garrafon = Producto::firstOrCreate(
                ['empresa_id' => $empresa->id, 'codigo' => 'GAR-5G'],
                [
                    'nombre' => 'Garrafón 5 galones',
                    'tipo' => Producto::TIPO_GARRAFON,
                    'precio_base' => 15.00,
                    'costo' => 4.50,
                    'retornable' => true,
                ],
            );

            Producto::firstOrCreate(
                ['empresa_id' => $empresa->id, 'codigo' => 'BOT-600'],
                [
                    'nombre' => 'Botella 600 ml (paquete 24)',
                    'tipo' => Producto::TIPO_BOTELLA,
                    'precio_base' => 35.00,
                    'costo' => 22.00,
                ],
            );

            Producto::firstOrCreate(
                ['empresa_id' => $empresa->id, 'codigo' => 'BOL-FARDO'],
                [
                    'nombre' => 'Fardo de bolsas de agua',
                    'tipo' => Producto::TIPO_BOLSA,
                    'precio_base' => 12.00,
                    'costo' => 7.00,
                ],
            );

            foreach (['Tapones', 'Sellos de seguridad', 'Etiquetas'] as $insumo) {
                Producto::firstOrCreate(
                    ['empresa_id' => $empresa->id, 'nombre' => $insumo],
                    ['tipo' => Producto::TIPO_INSUMO, 'vendible' => false],
                );
            }

            // Existencia inicial en planta, para que la primera carga de
            // camión no deje la bodega en negativo.
            foreach (Producto::where('controla_existencia', true)->get() as $producto) {
                if ((float) $producto->existencia > 0) {
                    continue;
                }

                $cantidad = $producto->tipo === Producto::TIPO_GARRAFON ? 500 : 100;

                $producto->update([
                    'existencia' => $cantidad,
                    'existencia_minima' => $producto->tipo === Producto::TIPO_GARRAFON ? 80 : 20,
                ]);

                MovimientoInventario::create([
                    'empresa_id' => $empresa->id,
                    'producto_id' => $producto->id,
                    'fecha_hora' => now(),
                    'tipo' => MovimientoInventario::TIPO_AJUSTE,
                    'cantidad' => $cantidad,
                    'existencia_anterior' => 0,
                    'existencia_nueva' => $cantidad,
                    'concepto' => 'Existencia inicial',
                    'registrado_por' => $admin->id,
                ]);
            }

            // --- Empleados ---
            $repartidores = [];

            foreach (['Juan López', 'Pedro Hernández', 'Mario García'] as $nombre) {
                $empleado = Empleado::firstOrCreate(
                    ['empresa_id' => $empresa->id, 'nombre' => $nombre],
                    [
                        'puesto' => Empleado::PUESTO_REPARTIDOR,
                        'salario_base' => 3000.00,
                        'comision_por_garrafon' => 0.50,
                        'fecha_ingreso' => now()->subYear(),
                    ],
                );

                // Cada repartidor entra al sistema desde su celular, y el
                // usuario tiene que estar ligado a su empleado para que el
                // sistema sepa cuál es su ruta.
                $correo = Str::of($nombre)->ascii()->lower()->replace(' ', '.')->append('@aguaviva.test');

                $usuario = User::firstOrCreate(
                    ['email' => (string) $correo],
                    [
                        'empresa_id' => $empresa->id,
                        'name' => $nombre,
                        'password' => Hash::make('password'),
                        'rol' => User::ROL_REPARTIDOR,
                    ],
                );

                $empleado->update(['user_id' => $usuario->id]);

                $repartidores[$nombre] = $empleado;
            }

            // --- Vehículos y rutas ---
            $rutas = [
                'Ruta 1 · Cuilapa centro' => 'Juan López',
                'Ruta 2 · Barberena' => 'Pedro Hernández',
                'Ruta 3 · Aldeas' => 'Mario García',
            ];

            $i = 1;

            foreach ($rutas as $nombreRuta => $nombreRepartidor) {
                $vehiculo = Vehiculo::firstOrCreate(
                    ['empresa_id' => $empresa->id, 'nombre' => "Camión {$i}"],
                    ['capacidad_garrafones' => 120],
                );

                Ruta::firstOrCreate(
                    ['empresa_id' => $empresa->id, 'nombre' => $nombreRuta],
                    ['repartidor_id' => $repartidores[$nombreRepartidor]->id],
                );

                unset($vehiculo);
                $i++;
            }

            $rutaCentro = Ruta::where('nombre', 'Ruta 1 · Cuilapa centro')->first();
            $rutaBarberena = Ruta::where('nombre', 'Ruta 2 · Barberena')->first();
            $rutaAldeas = Ruta::where('nombre', 'Ruta 3 · Aldeas')->first();

            // --- Clientes ---
            $clientes = [
                ['nombre' => 'Tienda Doña Rosa', 'tipo' => 'tienda', 'direccion' => 'Barrio El Centro', 'credito' => true, 'ruta' => $rutaCentro],
                ['nombre' => 'Colegio San José', 'tipo' => 'institucion', 'direccion' => 'Cuilapa', 'credito' => false, 'ruta' => $rutaCentro],
                ['nombre' => 'Familia Morales', 'tipo' => 'casa', 'direccion' => 'Col. Los Pinos', 'credito' => false, 'ruta' => $rutaCentro],
                ['nombre' => 'Taller El Amigo', 'tipo' => 'empresa', 'direccion' => 'Salida a Barberena', 'credito' => true, 'ruta' => $rutaCentro],
                ['nombre' => 'Tienda La Esperanza', 'tipo' => 'tienda', 'direccion' => 'Aldea El Molino', 'credito' => true, 'ruta' => $rutaAldeas],
                ['nombre' => 'Tienda El Progreso', 'tipo' => 'tienda', 'direccion' => 'Aldea Los Cerritos', 'credito' => true, 'ruta' => $rutaAldeas],
                ['nombre' => 'Familia Pérez', 'tipo' => 'casa', 'direccion' => 'Aldea El Molino, entrada', 'credito' => false, 'ruta' => $rutaAldeas],
                ['nombre' => 'Escuela de La Peña', 'tipo' => 'institucion', 'direccion' => 'Aldea La Peña', 'credito' => true, 'ruta' => $rutaAldeas],
                ['nombre' => 'Don Chepe', 'tipo' => 'casa', 'direccion' => 'Aldea Los Cerritos, la tienda azul', 'credito' => false, 'ruta' => $rutaAldeas],

                // Los de la Ruta 2, que son los del boceto del cuadre.
                ['nombre' => 'Abarrotería El Sol', 'tipo' => 'tienda', 'direccion' => 'Barberena centro', 'credito' => true, 'ruta' => $rutaBarberena],
                ['nombre' => 'Restaurante La Cabaña', 'tipo' => 'empresa', 'direccion' => 'Carretera a Cuilapa', 'credito' => true, 'ruta' => $rutaBarberena],
                ['nombre' => 'Familia Castillo', 'tipo' => 'casa', 'direccion' => 'Col. El Rosario', 'credito' => false, 'ruta' => $rutaBarberena],
                ['nombre' => 'Farmacia Santa Rosa', 'tipo' => 'empresa', 'direccion' => 'Frente al parque', 'credito' => true, 'ruta' => $rutaBarberena],
                ['nombre' => 'Comedor Doña Mari', 'tipo' => 'tienda', 'direccion' => 'Mercado municipal', 'credito' => false, 'ruta' => $rutaBarberena],
            ];

            $ordenPorRuta = [];

            foreach ($clientes as $datos) {
                $rutaId = $datos['ruta']?->id;
                $ordenPorRuta[$rutaId] = ($ordenPorRuta[$rutaId] ?? 0) + 1;

                $cliente = Cliente::firstOrCreate(
                    ['empresa_id' => $empresa->id, 'nombre' => $datos['nombre']],
                    [
                        'tipo' => $datos['tipo'],
                        'direccion' => $datos['direccion'],
                        'municipio' => $datos['ruta']?->id === ($rutaBarberena?->id) ? 'Barberena' : 'Cuilapa',
                        'ruta_id' => $rutaId,
                        'orden_en_ruta' => $ordenPorRuta[$rutaId],
                        'permite_credito' => $datos['credito'],
                        'limite_credito' => $datos['credito'] ? 1500.00 : 0,
                        'dias_credito' => $datos['credito'] ? 15 : 0,
                    ],
                );

                // Las tiendas compran por volumen y pagan menos por garrafón.
                if (in_array($datos['tipo'], ['tienda', 'empresa'], true)) {
                    PrecioCliente::firstOrCreate(
                        ['cliente_id' => $cliente->id, 'producto_id' => $garrafon->id],
                        ['empresa_id' => $empresa->id, 'precio' => 13.00],
                    );
                }
            }

            // --- Categorías de gasto ---
            $categorias = [
                ['Combustible', true],
                ['Mantenimiento de vehículo', true],
                ['Peajes y viáticos', true],
                ['Tapones, sellos y etiquetas', false],
                ['Energía eléctrica', false],
                ['Mantenimiento de planta', false],
                ['Otros', false],
            ];

            foreach ($categorias as [$nombre, $esDeRuta]) {
                CategoriaGasto::firstOrCreate(
                    ['empresa_id' => $empresa->id, 'nombre' => $nombre],
                    ['es_de_ruta' => $esDeRuta],
                );
            }

        });
    }
}
