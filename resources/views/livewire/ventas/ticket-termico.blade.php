<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ticket {{ $documento }}</title>
    <style nonce="{{ $cspNonce ?? '' }}">
        @page {
            size: auto;
            margin: 0;
        }

        * { box-sizing: border-box; }

        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 11px;
            line-height: 1.3;
            color: #000;
            margin: 0;
            padding: 4mm;
        }

        .center { text-align: center; }
        .right { text-align: right; }
        .strong { font-weight: bold; }
        .upper { text-transform: uppercase; }
        .small { font-size: 10px; }
        .muted { color: #444; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }

        .ticket { overflow-wrap: anywhere; }
        .ticket p { margin: 0 0 3px; }
        .summary,
        .items {
            width: 100%;
            border-collapse: collapse;
        }

        .items th {
            border-bottom: 1px solid #000;
            text-align: left;
            font-size: 10px;
        }

        .summary td { padding: 1px 0; }
        .items th,
        .items td {
            padding: 3px 0 3px 5px;
            vertical-align: top;
        }

        .items .qty { padding-left: 0; width: 28px; }
        .items .right,
        .summary .right { text-align: right; white-space: nowrap; }
        .items tr { break-inside: avoid; }

        .total { font-size: 13px; }

        @media screen {
            body {
                background: #f1f5f9;
                padding: 16px;
                width: auto;
            }

            .ticket {
                background: #fff;
                max-width: 80mm;
                margin: 0 auto;
                padding: 4mm;
                box-shadow: 0 4px 16px rgba(0, 0, 0, .18);
            }

            .controls {
                max-width: 80mm;
                margin: 0 auto 12px;
                font-family: Arial, sans-serif;
                font-size: 12px;
            }

            .controls button {
                font: inherit;
                padding: 8px 12px;
                margin-right: 6px;
                cursor: pointer;
            }
        }

        @media print {
            body { padding: 2mm; }
            .ticket { max-width: 76mm; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="controls no-print">
        <button type="button" id="btn-imprimir">Imprimir ticket</button>
        <button type="button" id="btn-cerrar">Cerrar</button>
        <p class="small muted">En el diálogo de impresión, selecciona la impresora térmica y el ancho de papel de tu rollo.</p>
    </div>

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
                @if($venta->iva > 0)
                    <tr><td>IVA</td><td class="right">${{ number_format($venta->iva, 0, ',', '.') }}</td></tr>
                @endif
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

    <script nonce="{{ $cspNonce ?? '' }}">
        document.getElementById('btn-imprimir').addEventListener('click', function () {
            window.print();
        });
        document.getElementById('btn-cerrar').addEventListener('click', function () {
            window.close();
        });
        if (new URLSearchParams(window.location.search).has('autoprint')) {
            window.addEventListener('load', function () { window.print(); });
        }
    </script>
</body>
</html>
