<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Ticket {{ $documento }}</title>
    <style nonce="{{ $cspNonce ?? '' }}">
        @page {
            size: 58mm auto;
            margin: 0;
        }

        * { box-sizing: border-box; }

        html,
        body {
            margin: 0;
            padding: 0;
            background: #f1f5f9;
        }

        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 10px;
            line-height: 1.25;
            color: #000;
            width: 100%;
            min-height: 100dvh;
            padding: 12px 12px calc(124px + env(safe-area-inset-bottom));
        }

        .center { text-align: center; }
        .right { text-align: right; }
        .strong { font-weight: bold; }
        .upper { text-transform: uppercase; }
        .small { font-size: 9px; }
        .muted { color: #444; }
        hr { border: 0; border-top: 1px dashed #000; margin: 4px 0; }

        .ticket {
            overflow-wrap: anywhere;
            width: 58mm;
            max-width: 100%;
            margin: 0 auto;
            padding: 2mm;
            background: #fff;
            box-shadow: 0 4px 16px rgba(0, 0, 0, .18);
        }
        .ticket p { margin: 0 0 2px; }
        .summary,
        .items {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .items th {
            border-bottom: 1px solid #000;
            text-align: left;
            font-size: 9px;
        }

        .summary td { padding: 1px 0; }
        .items th,
        .items td {
            padding: 2px 0 2px 3px;
            vertical-align: top;
        }

        .items .qty { padding-left: 0; width: 26px; }
        .items .desc { word-break: break-word; }
        .items .right,
        .summary .right { text-align: right; white-space: nowrap; }
        .items tr { break-inside: avoid; }

        .total { font-size: 12px; }

        .controls {
            position: fixed;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 10;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 12px calc(10px + env(safe-area-inset-bottom));
            border-top: 1px solid #cbd5e1;
            background: #fff;
            font-family: Arial, sans-serif;
            font-size: 12px;
        }

        .controls button {
            font: inherit;
            padding: 9px 14px;
            border: 1px solid #94a3b8;
            border-radius: 6px;
            background: #fff;
            cursor: pointer;
        }

        .controls button#btn-imprimir {
            border-color: #059669;
            background: #059669;
            color: #fff;
            font-weight: 600;
        }

        .controls p {
            flex-basis: 100%;
            margin: 0;
            text-align: center;
        }

        @media print {
            html,
            body {
                width: 58mm;
                background: #fff;
                padding: 0 1mm calc(2mm + env(safe-area-inset-bottom));
            }

            .ticket {
                width: 58mm;
                max-width: 58mm;
                padding: 0;
                box-shadow: none;
            }

            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="ticket">
        <p class="center strong upper">{{ $emisor?->business_name ?: $emisor?->name ?: 'Al Día' }}</p>
        @if($emisor?->rut)
            <p class="center small">RUT: {{ $emisor->rut }}</p>
        @endif
        @if($emisor?->direccion)
            <p class="center small">{{ $emisor->direccion }}</p>
        @endif
        @if($emisor?->telefono)
            <p class="center small">Tel: {{ $emisor->telefono }}</p>
        @endif

        <hr>

        @php
            $fechaTicket = $venta->fecha?->format('d-m-Y') ?? $venta->created_at?->format('d-m-Y');
            $horaTicket = $venta->created_at?->format('H:i');
            $fechaHoraTicket = trim(implode(' ', array_filter([$fechaTicket, $horaTicket])));
        @endphp
        <div class="strong">N° {{ $documento }}</div>
        @if($fechaHoraTicket !== '')
            <div>{{ $fechaHoraTicket }}</div>
        @endif
        <div>Cliente: {{ $venta->cliente?->nombre ?: 'Cliente general' }}</div>
        @if(filled($venta->cliente?->direccion))
            <div>Dirección: {{ $venta->cliente->direccion }}</div>
        @endif
        @if(filled($venta->cliente?->telefono))
            <div>Teléfono: {{ $venta->cliente->telefono }}</div>
        @endif

        <hr>

        <table class="items">
            <thead>
                <tr>
                    <th class="qty">Cant</th>
                    <th>Producto</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($venta->getItemsForTicket() as $group)
                    <tr>
                        <td class="qty">{{ rtrim(rtrim(number_format($group['item']->cantidad, 3, ',', '.'), '0'), ',') }}</td>
                        <td class="desc">
                            {{ $group['producto']->nombre }}
                            @if($group['tipo'] === 'envase_solo')
                                <span class="small">(envase)</span>
                            @endif
                        </td>
                        <td class="right">${{ number_format($group['item']->subtotal, 0, ',', '.') }}</td>
                    </tr>
                    @if($group['tipo'] === 'recarga' && $group['envase_item'])
                        <tr class="small">
                            <td class="qty">{{ rtrim(rtrim(number_format($group['envase_item']->cantidad, 3, ',', '.'), '0'), ',') }}</td>
                            <td class="desc">Envase: {{ $group['envase_item']->producto?->nombre ?: '—' }}</td>
                            <td class="right">${{ number_format($group['envase_item']->subtotal, 0, ',', '.') }}</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>

        <hr>

        <table class="summary">
            <tbody>
                <tr><td>Subtotal</td><td class="right">${{ number_format($venta->subtotal, 0, ',', '.') }}</td></tr>
                <tr><td>IVA</td><td class="right">${{ number_format($venta->iva, 0, ',', '.') }}</td></tr>
                @if($venta->monto_descuento > 0)
                    <tr><td>Descuento</td><td class="right">-${{ number_format($venta->monto_descuento, 0, ',', '.') }}</td></tr>
                @endif
                <tr class="strong total"><td>TOTAL</td><td class="right">${{ number_format($venta->total, 0, ',', '.') }}</td></tr>
            </tbody>
        </table>
        <div class="small">Pago: {{ $venta->metodo_pago ?: '—' }}</div>

        <hr>

        <p class="center small">Gracias por su compra</p>
    </div>

    <div class="controls no-print">
        <button type="button" id="btn-imprimir">Imprimir ticket</button>
        <button type="button" id="btn-cerrar">Cerrar</button>
        <p class="small muted">Vista compacta de 58 mm. Usa el diálogo del sistema solo si no hay impresora Bluetooth directa.</p>
    </div>

    <script nonce="{{ $cspNonce ?? '' }}">
        document.getElementById('btn-imprimir').addEventListener('click', function () {
            window.print();
        });
        document.getElementById('btn-cerrar').addEventListener('click', function () {
            if (window.history.length > 1) {
                window.history.back();
            } else {
                window.close();
            }
        });
        if (new URLSearchParams(window.location.search).has('autoprint')) {
            window.addEventListener('load', function () {
                window.setTimeout(function () { window.print(); }, 150);
            });
        }
    </script>
</body>
</html>
