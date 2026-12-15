<?php

namespace App\Services;

use App\Models\User;
use App\Models\Venta;
use Illuminate\Support\Str;

class TicketEscPosFormatter
{
    public const COLUMNS = 32;

    public const PAPER_WIDTH_MM = 58;

    public const PRINTER_NAME = 'CY-BX58D-9B09';

    public const ENCODING_CP850 = 'cp850';

    public const ENCODING_CP1252 = 'cp1252';

    public const ENCODING_ASCII = 'ascii';

    public const DEFAULT_ENCODING = self::ENCODING_CP850;

    /** @var array<int, string> */
    public const SUPPORTED_ENCODINGS = [
        self::ENCODING_CP850,
        self::ENCODING_CP1252,
        self::ENCODING_ASCII,
    ];

    private const ESC = "\x1B";

    private const FS = "\x1C";

    private const GS = "\x1D";

    /**
     * Construye las operaciones tipográficas del ticket para 58 mm (32 columnas).
     *
     * @return array<int, array<string, mixed>>
     */
    private function operations(Venta $venta, ?User $emisor = null): array
    {
        $venta->loadMissing(['cliente', 'detalleVentas.producto']);

        $businessName = trim((string) ($emisor?->business_name ?: $emisor?->name ?: 'Al Día'));
        $operations = [
            ['type' => 'center', 'text' => mb_strtoupper($businessName), 'bold' => true],
        ];

        if (filled($emisor?->rut)) {
            $operations[] = ['type' => 'center', 'text' => 'RUT: '.$emisor->rut];
        }

        if (filled($emisor?->direccion)) {
            $operations[] = ['type' => 'center', 'text' => (string) $emisor->direccion];
        }

        if (filled($emisor?->telefono)) {
            $operations[] = ['type' => 'center', 'text' => 'Tel: '.$emisor->telefono];
        }

        $operations[] = ['type' => 'divider'];

        $fecha = $venta->fecha?->format('d-m-Y') ?? $venta->created_at?->format('d-m-Y');
        $hora = $venta->created_at?->format('H:i');
        $fechaHora = trim(implode(' ', array_filter([$fecha, $hora])));
        $documento = $venta->folio ?: $venta->numero;

        $operations[] = ['type' => 'text', 'text' => 'N° '.$documento, 'bold' => true];

        if ($fechaHora !== '') {
            $operations[] = ['type' => 'text', 'text' => $fechaHora];
        }

        $operations[] = ['type' => 'text', 'text' => 'Cliente: '.($venta->cliente?->nombre ?: 'Cliente general')];

        if (filled($venta->cliente?->direccion)) {
            $operations[] = ['type' => 'text', 'text' => 'Dirección: '.$venta->cliente->direccion];
        }

        if (filled($venta->cliente?->telefono)) {
            $operations[] = ['type' => 'text', 'text' => 'Teléfono: '.$venta->cliente->telefono];
        }

        $operations[] = ['type' => 'divider'];
        $operations[] = ['type' => 'row', 'left' => 'Cant Producto', 'right' => 'Total', 'bold' => true];

        foreach ($venta->getItemsForTicket() as $group) {
            $cantidad = $this->formatCantidad($group['item']->cantidad);
            $descripcion = $cantidad.' '.$group['producto']->nombre;

            if ($group['tipo'] === 'envase_solo') {
                $descripcion .= ' (envase)';
            }

            $operations[] = [
                'type' => 'row',
                'left' => $descripcion,
                'right' => $this->formatMonto($group['item']->subtotal),
            ];

            if ($group['tipo'] === 'recarga' && $group['envase_item']) {
                $operations[] = [
                    'type' => 'row',
                    'left' => $this->formatCantidad($group['envase_item']->cantidad).' Envase: '.($group['envase_item']->producto?->nombre ?: '—'),
                    'right' => $this->formatMonto($group['envase_item']->subtotal),
                ];
            }
        }

        $operations[] = ['type' => 'divider'];
        $operations[] = ['type' => 'row', 'left' => 'Subtotal', 'right' => $this->formatMonto($venta->subtotal)];

        $operations[] = ['type' => 'row', 'left' => 'IVA', 'right' => $this->formatMonto($venta->iva)];

        if ((float) $venta->monto_descuento > 0) {
            $operations[] = ['type' => 'row', 'left' => 'Descuento', 'right' => '-'.$this->formatMonto($venta->monto_descuento)];
        }

        $operations[] = ['type' => 'row', 'left' => 'TOTAL', 'right' => $this->formatMonto($venta->total), 'bold' => true];
        $operations[] = ['type' => 'text', 'text' => 'Pago: '.($venta->metodo_pago ?: '—')];
        $operations[] = ['type' => 'divider'];
        $operations[] = ['type' => 'center', 'text' => 'Gracias por su compra'];

        return $operations;
    }

    /**
     * Devuelve los bytes ESC/POS listos para enviar por Bluetooth o RawBT.
     *
     * La cabecera inicializa la impresora, desactiva el modo kanji/doble byte
     * (FS .) y selecciona la codepage: CP850 (ESC t 2) por defecto, CP1252
     * (ESC t 16) como alternativa o ASCII transliterado si la impresora ignora
     * ESC t.
     */
    public function bytes(
        Venta $venta,
        ?User $emisor = null,
        string $encoding = self::DEFAULT_ENCODING,
    ): string {
        $encoding = $this->normalizeEncoding($encoding);
        $output = $this->initializationBytes($encoding);

        foreach ($this->operations($venta, $emisor) as $operation) {
            $bold = (bool) ($operation['bold'] ?? false);
            $styleStart = $bold ? self::ESC.'E'.chr(1) : '';
            $styleEnd = $bold ? self::ESC.'E'.chr(0) : '';

            if ($operation['type'] === 'divider') {
                $output .= $this->encode(str_repeat('-', self::COLUMNS), $encoding)."\n";

                continue;
            }

            if ($operation['type'] === 'center') {
                $output .= self::ESC.'a'.chr(1).$styleStart;

                foreach ($this->wrapText((string) $operation['text'], self::COLUMNS) as $line) {
                    $output .= $this->encode($line, $encoding)."\n";
                }

                $output .= $styleEnd.self::ESC.'a'.chr(0);

                continue;
            }

            if ($operation['type'] === 'row') {
                $output .= $styleStart;

                foreach ($this->rowLines((string) $operation['left'], (string) $operation['right']) as $line) {
                    $output .= $this->encode($line, $encoding)."\n";
                }

                $output .= $styleEnd;

                continue;
            }

            $output .= $styleStart;

            foreach ($this->wrapText((string) $operation['text'], self::COLUMNS) as $line) {
                $output .= $this->encode($line, $encoding)."\n";
            }

            $output .= $styleEnd;
        }

        return $output."\n\n\n".self::GS.'V'.chr(0);
    }

    public function normalizeEncoding(string $encoding): string
    {
        $normalized = strtolower(trim($encoding));

        return in_array($normalized, self::SUPPORTED_ENCODINGS, true)
            ? $normalized
            : self::DEFAULT_ENCODING;
    }

    public function codepage(string $encoding): int
    {
        return $this->normalizeEncoding($encoding) === self::ENCODING_CP1252
            ? 16
            : 2;
    }

    public function initializationBytes(string $encoding = self::DEFAULT_ENCODING): string
    {
        $encoding = $this->normalizeEncoding($encoding);

        return self::ESC.'@'
            .self::FS.'.'
            .self::ESC.'t'.chr($this->codepage($encoding));
    }

    /**
     * Representación en texto plano de 32 columnas para depuración o vista previa.
     */
    public function plainText(Venta $venta, ?User $emisor = null): string
    {
        $lines = [];

        foreach ($this->operations($venta, $emisor) as $operation) {
            if ($operation['type'] === 'divider') {
                $lines[] = str_repeat('-', self::COLUMNS);

                continue;
            }

            if ($operation['type'] === 'center') {
                foreach ($this->wrapText((string) $operation['text'], self::COLUMNS) as $line) {
                    $lines[] = $this->centerLine($line);
                }

                continue;
            }

            if ($operation['type'] === 'row') {
                foreach ($this->rowLines((string) $operation['left'], (string) $operation['right']) as $line) {
                    $lines[] = $line;
                }

                continue;
            }

            foreach ($this->wrapText((string) $operation['text'], self::COLUMNS) as $line) {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function encode(string $text, string $encoding): string
    {
        if ($encoding === self::ENCODING_ASCII) {
            $transliterated = Str::ascii(str_replace(['°', 'º'], 'o', $text));

            return preg_replace('/[^\x20-\x7E\n\r\t]/', '?', $transliterated) ?? '';
        }

        $target = $encoding === self::ENCODING_CP1252 ? 'Windows-1252' : 'CP850';

        return (string) mb_convert_encoding($text, $target, 'UTF-8');
    }

    private function formatMonto(mixed $monto): string
    {
        return '$'.number_format((float) $monto, 0, ',', '.');
    }

    private function formatCantidad(mixed $cantidad): string
    {
        return rtrim(rtrim(number_format((float) $cantidad, 3, ',', '.'), '0'), ',');
    }

    /**
     * @return array<int, string>
     */
    private function rowLines(string $left, string $right): array
    {
        $left = trim(preg_replace('/\s+/u', ' ', $left) ?? '');
        $right = trim($right);
        $rightWidth = mb_strwidth($right);
        $available = max(1, self::COLUMNS - $rightWidth - 1);
        $leftLines = $this->wrapText($left, $available);
        $result = [];
        $lastIndex = count($leftLines) - 1;

        foreach ($leftLines as $index => $line) {
            if ($index === $lastIndex) {
                $spaces = max(1, self::COLUMNS - mb_strwidth($line) - $rightWidth);
                $result[] = $line.str_repeat(' ', $spaces).$right;
            } else {
                $result[] = $line;
            }
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    private function wrapText(string $text, int $width): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        if ($text === '') {
            return [''];
        }

        $width = max(1, $width);
        $words = preg_split('/\s+/u', $text) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            while (mb_strwidth($word) > $width) {
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }

                $chunk = mb_strimwidth($word, 0, $width, '');
                $lines[] = $chunk;
                $word = mb_substr($word, mb_strlen($chunk));
            }

            if ($word === '') {
                continue;
            }

            $candidate = $current === '' ? $word : $current.' '.$word;

            if (mb_strwidth($candidate) <= $width) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }

                $current = $word;
            }
        }

        if ($current !== '' || $lines === []) {
            $lines[] = $current;
        }

        return $lines;
    }

    private function centerLine(string $line): string
    {
        $padding = max(0, intdiv(self::COLUMNS - mb_strwidth($line), 2));

        return str_repeat(' ', $padding).$line;
    }
}
