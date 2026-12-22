<?php

namespace App\Services;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\SkuCatalogReference;
use App\Models\SkuVariante;
use App\Models\User;
use App\Scopes\OwnerScope;
use App\Support\SkuNormalizer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SkuCatalogService
{
    public const MIN_EMPRESAS_SUGERENCIA = 5;

    /**
     * Registra o completa la referencia global de un producto del tenant.
     */
    public function registrarDesdeProducto(Producto $producto, ?string $codigoAlternativo = null): ?SkuCatalogReference
    {
        $codigo = $codigoAlternativo ?? $producto->codigo;
        $codigoNormalizado = SkuNormalizer::normalize($codigo);

        if ($codigoNormalizado === '') {
            return null;
        }

        $datos = [
            'codigo' => SkuNormalizer::display($codigo) ?? $codigoNormalizado,
            'nombre' => $this->sanitizarTexto($producto->nombre, 255) ?? $codigoNormalizado,
            'marca' => $this->sanitizarTexto($producto->marca ?? null, 120),
            'presentacion' => $this->sanitizarTexto($producto->presentacion ?? null, 160)
                ?? $this->derivarPresentacion($producto),
            'categoria_sugerida' => $this->sanitizarTexto($this->nombreCategoria($producto), 120),
            'descripcion' => $this->sanitizarDescripcion($producto->descripcion ?? null),
        ];

        return $this->guardarReferencia($codigoNormalizado, $datos);
    }

    /**
     * Busca una referencia en el catálogo compartido. Si aún no existe,
     * la construye a partir de productos/variantes existentes (backfill perezoso).
     */
    public function buscarReferenciaGlobal(string $codigoNormalizado): ?SkuCatalogReference
    {
        if ($codigoNormalizado === '') {
            return null;
        }

        $referencia = SkuCatalogReference::query()
            ->where('codigo_normalizado', $codigoNormalizado)
            ->first();

        if ($referencia !== null) {
            return $referencia;
        }

        $producto = Producto::withoutGlobalScope(OwnerScope::class)
            ->where('codigo_normalizado', $codigoNormalizado)
            ->orderBy('id')
            ->first();

        $codigoOriginal = $producto?->codigo;

        if ($producto === null) {
            $skuVariante = SkuVariante::withoutGlobalScope(OwnerScope::class)
                ->where('sku_normalizado', $codigoNormalizado)
                ->orderBy('id')
                ->first();

            if ($skuVariante === null) {
                return null;
            }

            $producto = Producto::withoutGlobalScope(OwnerScope::class)->find($skuVariante->producto_id);
            $codigoOriginal = $skuVariante->sku;
        }

        if ($producto === null) {
            return null;
        }

        return $this->registrarDesdeProducto($producto, $codigoOriginal);
    }

    /**
     * Sugerencia orientativa de precio de venta anonimizada.
     *
     * Usa la mediana por empresa, exige un mínimo de empresas y descarta
     * outliers mediante IQR. Devuelve null si no hay muestras suficientes.
     *
     * @return array{valor: float, min: float, max: float, muestras: int}|null
     */
    public function precioSugerido(string $codigoNormalizado, ?int $minEmpresas = null): ?array
    {
        if ($codigoNormalizado === '') {
            return null;
        }

        $minEmpresas ??= self::MIN_EMPRESAS_SUGERENCIA;

        $filasProductos = Producto::withoutGlobalScope(OwnerScope::class)
            ->where('codigo_normalizado', $codigoNormalizado)
            ->whereNotNull('owner_id')
            ->whereNotNull('precio_venta')
            ->where('precio_venta', '>', 0)
            ->get(['owner_id', 'precio_venta']);

        $filasVariantes = SkuVariante::withoutGlobalScope(OwnerScope::class)
            ->where('sku_normalizado', $codigoNormalizado)
            ->whereNotNull('owner_id')
            ->whereNotNull('precio_venta')
            ->where('precio_venta', '>', 0)
            ->get(['owner_id', 'precio_venta']);

        $porEmpresa = [];
        foreach ($filasProductos->concat($filasVariantes) as $fila) {
            $ownerId = (int) $fila->owner_id;
            if ($ownerId <= 0) {
                continue;
            }

            $porEmpresa[$ownerId][] = (float) $fila->precio_venta;
        }

        if (count($porEmpresa) < $minEmpresas) {
            return null;
        }

        $preciosPorEmpresa = [];
        foreach ($porEmpresa as $precios) {
            sort($precios);
            $preciosPorEmpresa[] = $this->mediana($precios);
        }

        sort($preciosPorEmpresa);

        $q1 = $this->cuantil($preciosPorEmpresa, 0.25);
        $q3 = $this->cuantil($preciosPorEmpresa, 0.75);
        $iqr = $q3 - $q1;
        $limiteInferior = $q1 - (1.5 * $iqr);
        $limiteSuperior = $q3 + (1.5 * $iqr);

        $filtrados = array_values(array_filter(
            $preciosPorEmpresa,
            fn (float $precio): bool => $precio >= $limiteInferior && $precio <= $limiteSuperior,
        ));

        if (count($filtrados) < $minEmpresas) {
            return null;
        }

        sort($filtrados);

        return [
            'valor' => round($this->mediana($filtrados), 2),
            'min' => round(min($filtrados), 2),
            'max' => round(max($filtrados), 2),
            'muestras' => count($filtrados),
        ];
    }

    /**
     * Devuelve el nombre de la empresa dueña de una referencia, solo para
     * usuarios con privilegios globales (Master / Super Admin).
     */
    public function empresaReferencia(string $codigoNormalizado): ?string
    {
        if ($codigoNormalizado === '') {
            return null;
        }

        $producto = Producto::withoutGlobalScope(OwnerScope::class)
            ->where('codigo_normalizado', $codigoNormalizado)
            ->first(['owner_id']);

        if ($producto === null) {
            $variante = SkuVariante::withoutGlobalScope(OwnerScope::class)
                ->where('sku_normalizado', $codigoNormalizado)
                ->first(['owner_id']);

            if ($variante === null) {
                return null;
            }

            $ownerId = (int) $variante->owner_id;
        } else {
            $ownerId = (int) $producto->owner_id;
        }

        if ($ownerId <= 0) {
            return null;
        }

        $owner = User::query()->find($ownerId, ['id', 'name', 'business_name', 'email']);

        if ($owner === null) {
            return null;
        }

        return $owner->business_name ?: ($owner->name ?: $owner->email);
    }

    public function sanitizarTexto(?string $valor, int $max = 255): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = $this->limpiarBase($valor);

        foreach ($this->patronesTextoComercial() as $patron) {
            $texto = preg_replace($patron, ' ', $texto) ?? $texto;
        }

        $texto = preg_replace('/\s+/u', ' ', $texto) ?? '';
        $texto = trim($texto, " \t\n\r\0\x0B.,;:-");

        if ($texto === '') {
            return null;
        }

        return mb_substr($texto, 0, $max);
    }

    public function sanitizarDescripcion(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = $this->limpiarBase($valor);

        foreach ($this->patronesTextoComercial() as $patron) {
            $texto = preg_replace($patron, ' ', $texto) ?? $texto;
        }

        $lineas = preg_split('/\R/u', $texto) ?: [];

        $limpias = [];
        foreach ($lineas as $linea) {
            $linea = preg_replace('/\s+/u', ' ', $linea) ?? '';
            $linea = trim($linea, " \t\n\r\0\x0B.,;:-");
            if ($linea !== '') {
                $limpias[] = $linea;
            }
        }

        $resultado = trim(implode("\n", $limpias));

        if ($resultado === '') {
            return null;
        }

        return mb_substr($resultado, 0, 1200);
    }

    private function limpiarBase(string $valor): string
    {
        $texto = strip_tags($valor);
        $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = str_replace(["\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D", "\xEF\xBB\xBF"], ' ', $texto);

        return $texto;
    }

    /**
     * @return array<int, string>
     */
    private function patronesTextoComercial(): array
    {
        return [
            '~https?://\S+|www\.\S+~iu',
            '~[\w.+-]+@[\w-]+\.[\w.-]+~u',
            '~(?:^|\s)@[A-Za-z0-9_]{3,}~u',
            '~\b(?:whats\s?app|wsp|tel[eé]fono|celular|pedidos?\s+al?|ll[aá]manos|escr[ií]benos)\s*[:\-]?\s*\+?\d[\d\s().-]{6,}~iu',
            '~\b(?:en|de)\s+(?:farmacia|botica|tienda|minimarket|almac[eé]n|supermercado|mercado|negocio|local)\b[^.\n]*[.:]?~iu',
            '~\b(?:vis[ií]t[a-z]+|s[ií]guenos|compra\s+(?:ahora|ya)|env[ií]o\s+gratis|despacho\s+a\s+domicilio|disponible\s+en|exclusivo\s+de)\b[^.\n]*[.:]?~iu',
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function guardarReferencia(string $codigoNormalizado, array $datos): SkuCatalogReference
    {
        return DB::transaction(function () use ($codigoNormalizado, $datos): SkuCatalogReference {
            $referencia = SkuCatalogReference::query()
                ->where('codigo_normalizado', $codigoNormalizado)
                ->lockForUpdate()
                ->first();

            if ($referencia !== null) {
                $this->completarCamposFaltantes($referencia, $datos);

                return $referencia;
            }

            try {
                return SkuCatalogReference::query()->create(array_merge(
                    ['codigo_normalizado' => $codigoNormalizado],
                    $datos,
                ));
            } catch (QueryException $exception) {
                $referencia = SkuCatalogReference::query()
                    ->where('codigo_normalizado', $codigoNormalizado)
                    ->first();

                if ($referencia === null) {
                    throw $exception;
                }

                $this->completarCamposFaltantes($referencia, $datos);

                return $referencia;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function completarCamposFaltantes(SkuCatalogReference $referencia, array $datos): void
    {
        foreach (['codigo', 'nombre', 'marca', 'presentacion', 'categoria_sugerida', 'descripcion'] as $campo) {
            $actual = $referencia->{$campo};
            $nuevo = $datos[$campo] ?? null;

            if (($actual === null || $actual === '') && $nuevo !== null && $nuevo !== '') {
                $referencia->{$campo} = $nuevo;
            }
        }

        if ($referencia->isDirty()) {
            $referencia->save();
        }
    }

    private function nombreCategoria(Producto $producto): ?string
    {
        if ($producto->categoria_id === null) {
            return null;
        }

        $nombre = Categoria::withoutGlobalScope(OwnerScope::class)
            ->whereKey($producto->categoria_id)
            ->value('nombre');

        return is_string($nombre) ? $nombre : null;
    }

    private function derivarPresentacion(Producto $producto): ?string
    {
        $contenido = (float) ($producto->contenido_por_unidad ?? 0);
        $peso = (float) ($producto->peso_por_unidad ?? 0);
        $cantidad = $contenido > 0 ? $contenido : $peso;

        if ($cantidad <= 0) {
            return null;
        }

        $numero = rtrim(rtrim(number_format($cantidad, 2, '.', ''), '0'), '.');
        $unidad = match ($producto->unidad_medida) {
            'kg' => 'kg',
            'lt' => 'L',
            default => 'unidades',
        };

        return "{$numero} {$unidad}";
    }

    /**
     * @param  array<int, float>  $valoresOrdenados
     */
    private function mediana(array $valoresOrdenados): float
    {
        $total = count($valoresOrdenados);

        if ($total === 0) {
            return 0.0;
        }

        $mitad = intdiv($total, 2);

        return $total % 2 === 1
            ? (float) $valoresOrdenados[$mitad]
            : ((float) $valoresOrdenados[$mitad - 1] + (float) $valoresOrdenados[$mitad]) / 2;
    }

    /**
     * @param  array<int, float>  $valoresOrdenados
     */
    private function cuantil(array $valoresOrdenados, float $cuantil): float
    {
        $total = count($valoresOrdenados);

        if ($total === 1) {
            return (float) $valoresOrdenados[0];
        }

        $posicion = ($total - 1) * $cuantil;
        $inferior = (int) floor($posicion);
        $superior = (int) ceil($posicion);

        return (float) $valoresOrdenados[$inferior]
            + (((float) $valoresOrdenados[$superior] - (float) $valoresOrdenados[$inferior]) * ($posicion - $inferior));
    }
}
