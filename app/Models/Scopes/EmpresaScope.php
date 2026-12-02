<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Filtro global multiempresa.
 *
 * La empresa activa sale del usuario autenticado. Se puede forzar otra (o
 * ninguna) con EmpresaScope::paraEmpresa() y EmpresaScope::sinFiltro(), que
 * es lo que usan los seeders, los comandos de consola y el superadmin.
 */
class EmpresaScope implements Scope
{
    protected static ?int $empresaForzada = null;

    protected static bool $desactivado = false;

    public function apply(Builder $builder, Model $model): void
    {
        if (static::$desactivado) {
            return;
        }

        $empresaId = static::empresaId();

        if ($empresaId !== null) {
            $builder->where($model->qualifyColumn('empresa_id'), $empresaId);

            return;
        }

        // Sin empresa resoluble no se devuelve nada. Antes la consola se
        // dejaba pasar, pero `queue:work` también corre en consola: un
        // trabajo en cola habría recorrido los datos de todas las
        // purificadoras sin que nada lo advirtiera.
        //
        // Quien necesite trabajar fuera de una petición declara el contexto
        // con paraEmpresa() o, para ver todo a propósito, con sinFiltro().
        $builder->whereRaw('1 = 0');
    }

    public static function empresaId(): ?int
    {
        if (static::$empresaForzada !== null) {
            return static::$empresaForzada;
        }

        return Auth::user()?->empresa_id;
    }

    /** Ejecuta un bloque como si el usuario perteneciera a esa empresa. */
    public static function paraEmpresa(int $empresaId, callable $callback): mixed
    {
        $anterior = static::$empresaForzada;
        static::$empresaForzada = $empresaId;

        try {
            return $callback();
        } finally {
            static::$empresaForzada = $anterior;
        }
    }

    /**
     * Fija la empresa activa para el resto de la petición. La usa el
     * superadministrador, que no pertenece a ninguna purificadora y tiene
     * que decir en cuál está trabajando.
     */
    public static function usarEmpresa(?int $empresaId): void
    {
        static::$empresaForzada = $empresaId;
    }

    /** Ejecuta un bloque viendo los datos de todas las empresas. */
    public static function sinFiltro(callable $callback): mixed
    {
        $anterior = static::$desactivado;
        static::$desactivado = true;

        try {
            return $callback();
        } finally {
            static::$desactivado = $anterior;
        }
    }
}
