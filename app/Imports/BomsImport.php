<?php

namespace App\Imports;

use App\Models\Bom;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class BomsImport implements ToModel, WithHeadingRow
{
    private const TIPOS = ['bom', 'recipe', 'kit', 'formula', 'custom'];

    /**
     * @return Model|null
     */
    public function model(array $row)
    {
        $nombre = trim((string) ($row['nombre'] ?? ''));
        if ($nombre === '') {
            return null;
        }

        $tipo = (string) ($row['tipo'] ?? 'bom');
        $tipo = in_array($tipo, self::TIPOS, true) ? $tipo : 'bom';

        $activo = array_key_exists('activo', $row)
            ? filter_var($row['activo'], FILTER_VALIDATE_BOOLEAN)
            : true;

        return new Bom([
            'owner_id' => Auth::user()->getOwnerId(),
            'nombre' => $nombre,
            'tipo' => $tipo,
            'producto_final' => ($row['producto_final'] ?? null) ?: null,
            'cantidad' => max(1, (int) ($row['cantidad'] ?? 1)),
            'activo' => $activo,
            'notas' => ($row['notas'] ?? null) ?: null,
            'materiales' => $this->parseMateriales($row['materiales'] ?? null),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseMateriales(mixed $value): array
    {
        if (is_array($value)) {
            $materiales = $value;
        } elseif (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            $materiales = is_array($decoded) ? $decoded : [];
        } else {
            $materiales = [];
        }

        return collect($materiales)
            ->filter(fn ($material): bool => is_array($material) && trim((string) ($material['nombre'] ?? '')) !== '')
            ->map(function (array $material): array {
                $cantidad = (float) ($material['cantidad'] ?? 0);
                $costoUnitario = (float) ($material['costo_unitario'] ?? 0);

                return [
                    'producto_id' => ($material['producto_id'] ?? null) ?: null,
                    'nombre' => trim((string) $material['nombre']),
                    'base_cantidad' => (float) ($material['base_cantidad'] ?? 1),
                    'base_unidad' => (string) (($material['base_unidad'] ?? '') ?: 'unid'),
                    'base_costo' => (float) ($material['base_costo'] ?? 0),
                    'cantidad' => $cantidad,
                    'unidad' => (string) (($material['unidad'] ?? '') ?: 'unid'),
                    'costo_unitario' => $costoUnitario,
                    'costo_total' => (float) ($material['costo_total'] ?? round($cantidad * $costoUnitario, 2)),
                    'x' => (int) ($material['x'] ?? 40),
                    'y' => (int) ($material['y'] ?? 40),
                ];
            })
            ->values()
            ->all();
    }
}
