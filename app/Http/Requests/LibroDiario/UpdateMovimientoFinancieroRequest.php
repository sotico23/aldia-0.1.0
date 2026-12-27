<?php

namespace App\Http\Requests\LibroDiario;

use App\Support\LibroDiario\ReglasLibroDiario;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMovimientoFinancieroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ReglasLibroDiario::movimiento(parcial: true);
    }
}
