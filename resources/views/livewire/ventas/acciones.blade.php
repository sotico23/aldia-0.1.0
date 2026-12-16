<div class="flex flex-wrap items-center gap-1.5">
    <button type="button" class="{{ $button }}" wire:click="ver({{ $venta->id }})">Ver</button>
    @if($venta->tipo_documento === 'factura' && ! in_array($venta->estado, ['anulada', 'cancelada'], true))
        @if(auth()->user()->can('finanzas.sii.viewAny') && auth()->user()->can('finanzas.sii.create'))
            <form method="POST" action="{{ route('sii.ventas.emitir', $venta) }}">
                @csrf
                <button type="submit" class="{{ $button }}">Emitir DTE en certificación</button>
            </form>
        @endif
    @endif
    <a class="{{ $button }}" href="{{ route('ventas.download', $venta) }}">PDF formal SII</a>
    <a class="{{ $button }}" href="{{ route('ventas.download-informal', $venta) }}">PDF informal</a>
    @if(\Illuminate\Support\Facades\Route::has('ventas.ticket-escpos'))
        <button
            type="button"
            class="{{ $button }}"
            data-ticket-termico
            data-ticket-escpos-url="{{ route('ventas.ticket-escpos', $venta) }}"
            data-ticket-fallback-url="{{ route('ventas.ticket', $venta) }}"
            data-ticket-printer="CY-BX58D-9B09"
        >Ticket térmico</button>
    @elseif(\Illuminate\Support\Facades\Route::has('ventas.ticket'))
        <a class="{{ $button }}" href="{{ route('ventas.ticket', $venta) }}" target="_blank" rel="noopener">Ticket térmico</a>
    @endif
    @can('flota.entregas.viewAny')
        @if($venta->repartoRegistrado())
            <button type="button" class="{{ $button }}" wire:click="ver({{ $venta->id }})">Ver estado del reparto</button>
        @elseif(in_array($venta->estado, \App\Models\Venta::ESTADOS_PARA_ENTREGA, true) && auth()->user()->can('flota.entregas.create'))
            <button type="button" class="{{ $button }}" wire:click="prepararEntrega({{ $venta->id }})">Enviar a reparto</button>
        @endif
    @endcan
    @can('update', $venta)
        <button type="button" class="{{ $button }}" wire:click="editar({{ $venta->id }})">Editar</button>
    @endcan
    @can('delete', $venta)
        <button type="button" class="{{ $button }} text-destructive" wire:click="eliminar({{ $venta->id }})" wire:confirm="¿Eliminar esta venta?" wire:loading.attr="disabled">Eliminar</button>
    @endcan
</div>
