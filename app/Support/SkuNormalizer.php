<?php

namespace App\Support;

final class SkuNormalizer
{
    private const MAX_LENGTH = 50;

    /**
     * Normaliza un SKU/EAN para búsquedas y unicidad:
     * mayúsculas, sin espacios ni caracteres invisibles.
     */
    public static function normalize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $clean = preg_replace('/[\x{00A0}\x{1680}\x{2000}-\x{200D}\x{202F}\x{205F}\x{2060}\x{3000}\x{FEFF}]+/u', '', $value) ?? '';
        $clean = preg_replace('/\s+/u', '', $clean) ?? '';

        return mb_strtoupper(mb_substr($clean, 0, self::MAX_LENGTH));
    }

    /**
     * Limpia el valor visible de un SKU: sin caracteres invisibles ni
     * espacios repetidos, preservando mayúsculas/minúsculas originales.
     */
    public static function display(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = preg_replace('/[\x{00A0}\x{1680}\x{2000}-\x{200D}\x{202F}\x{205F}\x{2060}\x{3000}\x{FEFF}]+/u', '', $value) ?? '';
        $clean = preg_replace('/\s+/u', '', $clean) ?? '';
        $clean = trim($clean);

        if ($clean === '') {
            return null;
        }

        return mb_substr($clean, 0, self::MAX_LENGTH);
    }

    /**
     * Indica si el valor contiene espacios o caracteres invisibles que
     * requieren limpieza antes de guardarse.
     */
    public static function requiresCleanup(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        return self::display($value) !== $value;
    }
}
