<div class="flex flex-wrap items-center gap-1.5">
    <button type="button" class="inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-2 text-xs hover:bg-muted disabled:opacity-50 sm:px-3 sm:text-sm" wire:click="ver({{ $bom->id }})">Ver</button>
    @can('mrp.boms.edit')
        <button type="button" class="inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-2 text-xs hover:bg-muted disabled:opacity-50 sm:px-3 sm:text-sm" wire:click="editar({{ $bom->id }})">Editar</button>
    @endcan
    @can('mrp.boms.delete')
        <button type="button" class="inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-2 text-xs text-destructive hover:bg-muted disabled:opacity-50 sm:px-3 sm:text-sm" wire:click="eliminar({{ $bom->id }})" wire:confirm="¿Eliminar esta composición?" wire:loading.attr="disabled">Eliminar</button>
    @endcan
</div>
