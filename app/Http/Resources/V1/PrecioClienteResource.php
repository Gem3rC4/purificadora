<?php

namespace App\Http\Resources\V1;

use App\Models\PrecioCliente;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PrecioCliente */
class PrecioClienteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'producto_id' => $this->producto_id,
            'producto' => $this->whenLoaded('producto', fn () => $this->producto->nombre),
            'precio' => $this->precio,
        ];
    }
}
