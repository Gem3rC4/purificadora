<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Ponerle una contraseña nueva a una cuenta desde la terminal.
 *
 * Es la única salida cuando al dueño se le olvida la suya: no hay correo
 * de recuperación, y quien podría cambiársela desde el sistema es él
 * mismo. Quien tenga la llave del servidor puede devolverle la entrada.
 */
class CambiarContrasena extends Command
{
    protected $signature = 'usuario:clave
        {email? : Correo de la cuenta}
        {--cerrar-sesiones : Cerrar también las sesiones abiertas en otros aparatos}';

    protected $description = 'Le pone una contraseña nueva a una cuenta';

    public function handle(): int
    {
        $correo = $this->correo();

        if ($correo === null) {
            return self::FAILURE;
        }

        // Sin el filtro por empresa: aquí no hay sesión que diga de cuál
        // purificadora es la cuenta, y el caso de uso es justamente que
        // nadie puede entrar.
        $usuario = User::withoutGlobalScopes()
            ->with('empresa')
            ->where('email', $correo)
            ->first();

        if (! $usuario) {
            $this->components->error("No hay ninguna cuenta con el correo {$correo}.");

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

        $usuario->forceFill(['password' => Hash::make($clave), 'activo' => true])->save();

        if ($this->option('cerrar-sesiones')) {
            $usuario->tokens()->delete();
        }

        $this->newLine();
        $this->components->info('Contraseña cambiada.');
        $this->components->twoColumnDetail('Cuenta', $usuario->name);
        $this->components->twoColumnDetail('Correo', $usuario->email);
        $this->components->twoColumnDetail('Purificadora', $usuario->empresa?->nombre ?? 'Ninguna');
        $this->components->twoColumnDetail(
            'Sesiones abiertas',
            $this->option('cerrar-sesiones') ? 'Cerradas' : 'Se dejaron como estaban',
        );
        $this->newLine();

        return self::SUCCESS;
    }

    private function correo(): ?string
    {
        $correo = $this->argument('email');

        if (filled($correo)) {
            return trim($correo);
        }

        if (! $this->input->isInteractive()) {
            $this->components->error('Dígame de qué cuenta: php artisan usuario:clave correo@ejemplo.com');

            return null;
        }

        return trim(text(label: 'Correo de la cuenta', required: true));
    }

    /**
     * La contraseña no se acepta como opción: quedaría escrita en el
     * historial de la terminal. Sin terminal se pasa en el entorno.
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

        $clave = password('Contraseña nueva', required: true);

        if ($clave !== password('Repítala', required: true)) {
            $this->components->error('Las dos contraseñas no coinciden.');

            return null;
        }

        return $clave;
    }
}
