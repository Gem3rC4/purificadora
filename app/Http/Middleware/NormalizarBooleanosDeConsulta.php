<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Traduce los «true» y «false» de la barra de direcciones a algo que la
 * regla `boolean` de Laravel acepte.
 *
 * Un filtro como `?con_saldo=true` es lo que manda cualquier cliente HTTP
 * (axios incluido), pero la regla `boolean` solo admite 1 y 0, así que la
 * petición moría con un 422 en vez de filtrar. Se toca únicamente lo que
 * viene en la consulta, nunca el cuerpo: ahí un «true» puede ser el texto
 * que alguien quiso guardar.
 */
class NormalizarBooleanosDeConsulta
{
    private const EQUIVALENCIAS = [
        'true' => '1',
        'false' => '0',
        'on' => '1',
        'off' => '0',
        'yes' => '1',
        'no' => '0',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $consulta = $request->query();
        $cambio = false;

        foreach ($consulta as $clave => $valor) {
            if (! is_string($valor)) {
                continue;
            }

            $equivalente = self::EQUIVALENCIAS[mb_strtolower($valor)] ?? null;

            if ($equivalente !== null) {
                $consulta[$clave] = $equivalente;
                $cambio = true;
            }
        }

        if ($cambio) {
            $request->query->replace($consulta);
        }

        return $next($request);
    }
}
