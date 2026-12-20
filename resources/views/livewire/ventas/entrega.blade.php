<div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 p-3 sm:items-center" wire:keydown.escape.window="cerrarEntrega">
    <section class="flex max-h-[calc(100dvh-1.5rem)] w-full min-w-0 [overflow-wrap:anywhere] [@media(max-height:500px)]:block [@media(max-height:500px)]:overflow-y-auto max-w-xl flex-col overflow-hidden rounded-xl border border-border bg-card p-4 shadow-xl sm:p-6" role="dialog" aria-modal="true" aria-labelledby="titulo-envio-venta" x-trap.noscroll="true">
        <div class="mb-4 flex shrink-0 items-center justify-between gap-3">
            <h2 id="titulo-envio-venta" class="text-xl font-bold">Enviar a reparto</h2>
            <button type="button" class="{{ $button }}" wire:click="cerrarEntrega">Cerrar</button>
        </div>
        <form wire:submit="enviarEntrega" class="min-h-0 flex-1 space-y-3 overflow-y-auto pr-1">
            <label class="grid min-w-0 grid-cols-1 gap-1 text-sm">Destinatario
                <input class="{{ $control }}" wire:model="envio.cliente" maxlength="255">
            </label>
            <label class="grid min-w-0 grid-cols-1 gap-1 text-sm">Dirección de entrega
                <input class="{{ $control }}" wire:model="envio.direccion" maxlength="1000" required>
            </label>
            <label class="grid min-w-0 grid-cols-1 gap-1 text-sm">Fecha de entrega
                <input class="{{ $control }}" type="date" wire:model="envio.fecha_entrega" required>
            </label>
            <label class="grid min-w-0 grid-cols-1 gap-1 text-sm">Asignación
                <select class="{{ $control }}" wire:model.live="envio.estado_asignacion">
                    <option value="asignado">Asignar un repartidor</option>
                    <option value="libre">Publicar en la bolsa de entregas</option>
                </select>
            </label>
            @if($envio['estado_asignacion'] === 'asignado')
                <label class="grid min-w-0 grid-cols-1 gap-1 text-sm">Repartidor
                    <select class="{{ $control }}" wire:model="envio.repartidor_id" required>
                        <option value="">{{ count($repartidores) ? 'Selecciona un repartidor' : 'Sin repartidores disponibles' }}</option>
                        @foreach($repartidores as $repartidor)
                            <option value="{{ $repartidor['id'] }}">{{ $repartidor['nombre'] }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                <div class="space-y-1 rounded-lg border border-border p-3">
                    <label for="pago-repartidor-venta" class="block text-sm font-medium">Pago al repartidor</label>
                    <input id="pago-repartidor-venta" class="{{ $control }}" type="number" inputmode="numeric"
                        min="1" max="99999999" step="1" wire:model="envio.ganancia_repartidor" required>
                    <p class="text-xs text-muted-foreground">Importe que recibirá quien acepte la oferta.</p>
                </div>
            @endif
            <label class="grid min-w-0 grid-cols-1 gap-1 text-sm">Instrucciones de entrega
                <textarea class="{{ $control }}" wire:model="envio.notas" rows="2" maxlength="1000"></textarea>
            </label>
            @if($errors->any())
                <ul class="list-inside list-disc text-sm text-destructive" role="alert">
                    @foreach(array_unique($errors->all()) as $mensajeError)
                        <li>{{ $mensajeError }}</li>
                    @endforeach
                </ul>
            @endif
            <div class="flex shrink-0 flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:justify-end border-t border-border pt-3">
                <a class="{{ $button }} w-full justify-center sm:w-auto" href="{{ route('entregas.index', ['venta_id' => $ventaEntrega]) }}">Más opciones en Entregas</a>
                <button type="submit" class="{{ $primary }} w-full justify-center sm:w-auto" wire:loading.attr="disabled" wire:target="enviarEntrega">Enviar</button>
            </div>
        </form>
    </section>
</div>
