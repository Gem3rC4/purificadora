<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una operación válida en lo técnico que el negocio no permite: vender al
 * crédito a quien no lo tiene, tocar una ruta ya cerrada, prestar envases
 * sin cliente a quien cobrárselos.
 *
 * Se devuelve como 422 con el mensaje en español, para que el frontend solo
 * tenga que mostrarlo.
 */
class ReglaDeNegocio extends Exception
{
    public function __construct(string $mensaje, protected ?string $campo = null)
    {
        parent::__construct($mensaje);
    }

    public function render(Request $request): JsonResponse
    {
        $cuerpo = ['message' => $this->getMessage()];

        if ($this->campo) {
            $cuerpo['errors'] = [$this->campo => [$this->getMessage()]];
        }

        return response()->json($cuerpo, Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
