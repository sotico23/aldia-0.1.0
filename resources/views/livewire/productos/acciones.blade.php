<div class="flex flex-wrap items-center gap-1.5">
    <button type="button" class="inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-2 text-xs hover:bg-muted disabled:opacity-50 sm:px-3 sm:text-sm" wire:click="ver({{ $producto->id }})">Ver</button>
    @can('comercial.productos.edit')
        <button type="button" class="inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-2 text-xs hover:bg-muted disabled:opacity-50 sm:px-3 sm:text-sm" wire:click="editar({{ $producto->id }})">Editar</button>
    @endcan
    @can('comercial.productos.delete')
        <button type="button" class="inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-2 text-xs text-destructive hover:bg-muted disabled:opacity-50 sm:px-3 sm:text-sm" wire:click="eliminar({{ $producto->id }})" wire:confirm="¿Eliminar este producto?" wire:loading.attr="disabled">Eliminar</button>
    @endcan
</div>
