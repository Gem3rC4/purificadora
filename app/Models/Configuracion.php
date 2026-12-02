<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

class Configuracion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'configuraciones';

    protected $guarded = ['id'];
}
