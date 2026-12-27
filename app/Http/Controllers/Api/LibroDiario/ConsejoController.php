<?php

namespace App\Http\Controllers\Api\LibroDiario;

use App\Http\Controllers\Controller;
use App\Http\Resources\LibroDiario\ConsejosAdministracionResource;
use App\Services\LibroDiario\GenerarConsejosAdministracion;
use Illuminate\Http\Request;

class ConsejoController extends Controller
{
    public function __invoke(Request $request, GenerarConsejosAdministracion $generador): ConsejosAdministracionResource
    {
        $resultado = $generador->generar((int) $request->user()->getOwnerId());

        return (new ConsejosAdministracionResource($resultado))->additional(['status' => 'ok']);
    }
}
