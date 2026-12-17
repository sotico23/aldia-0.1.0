@props([
    'modelName' => 'Registros',
    'exportCsvUrl' => null,
    'exportExcelUrl' => null,
    'canExport' => true,
    'canImport' => true,
    'importMethod' => 'importar',
    'importProperty' => 'archivo',
    'maxSizeMb' => 20,
    'label' => 'Herramientas',
])

@php
    $showExportCsv = $canExport && filled($exportCsvUrl);
    $showExportExcel = $canExport && filled($exportExcelUrl);
    $showImport = $canImport;
    $hasExport = $showExportCsv || $showExportExcel;
    $iconClass = 'h-4 w-4 shrink-0';
@endphp

@if($hasExport || $showImport)
    <div
        class="relative"
        x-data="{
            open: false,
            importing: false,
            error: '',
            handleFile(event) {
                const file = event.target.files?.[0];
                event.target.value = '';
                if (!file) return;

                const name = file.name.toLowerCase();
                const valid = name.endsWith('.csv') || name.endsWith('.txt') || name.endsWith('.xlsx') || name.endsWith('.xls');
                if (!valid) {
                    this.error = 'Selecciona un archivo CSV o Excel válido.';
                    return;
                }
                if (file.size > {{ (int) $maxSizeMb }} * 1024 * 1024) {
                    this.error = 'El archivo supera el tamaño máximo de {{ (int) $maxSizeMb }} MB.';
                    return;
                }

                this.error = '';
                this.importing = true;
                $wire.upload(
                    @js($importProperty),
                    file,
                    async () => {
                        try {
                            await $wire.call(@js($importMethod));
                        } finally {
                            this.importing = false;
                        }
                    },
                    () => {
                        this.importing = false;
                        this.error = 'No se pudo subir el archivo. Inténtalo nuevamente.';
                    },
                );
            },
        }"
        @click.outside="open = false"
        @keydown.escape.window="open = false"
    >
        <input
            type="file"
            class="hidden"
            accept=".csv,.txt,.xlsx,.xls"
            x-ref="fileInput"
            x-on:change="handleFile($event)"
        />

        <button
            type="button"
            x-on:click="open = !open"
            x-bind:aria-expanded="open"
            aria-haspopup="menu"
            x-bind:disabled="importing"
            class="group inline-flex h-9 items-center gap-2 rounded-full border border-border/60 bg-background px-4 text-sm font-bold shadow-sm transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60"
        >
            <template x-if="importing">
                <svg class="h-4 w-4 animate-spin text-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25"></circle>
                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                </svg>
            </template>
            <template x-if="!importing">
                <svg class="{{ $iconClass }} text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" x2="12" y1="15" y2="3"></line>
                </svg>
            </template>
            <span x-text="importing ? 'Importando...' : @js($label)">{{ $label }}</span>
            <svg class="h-3.5 w-3.5 text-muted-foreground transition-transform duration-200" x-bind:class="open && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m6 9 6 6 6-6"></path>
            </svg>
        </button>

        <div
            x-show="open"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            role="menu"
            class="absolute right-0 z-50 mt-2 w-[min(16.5rem,calc(100vw-1.5rem))] origin-top-right rounded-2xl border border-border/60 bg-popover p-1.5 text-popover-foreground shadow-xl shadow-black/10"
        >
            @if($hasExport)
                <p class="px-2.5 pt-1.5 pb-1 text-[10px] font-black tracking-widest text-muted-foreground uppercase">
                    Descargar reportes
                </p>

                @if($showExportCsv)
                    <a
                        href="{{ $exportCsvUrl }}"
                        role="menuitem"
                        x-on:click="open = false"
                        class="flex min-h-10 cursor-pointer items-center gap-2.5 rounded-xl px-2.5 py-2 hover:bg-primary/8 focus:bg-primary/8 focus:text-primary focus:outline-none"
                    >
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path>
                                <path d="M14 2v4a2 2 0 0 0 2 2h4"></path>
                                <path d="M10 9H8"></path>
                                <path d="M16 13H8"></path>
                                <path d="M16 17H8"></path>
                            </svg>
                        </span>
                        <span class="flex flex-col">
                            <span class="text-sm font-semibold">Exportar CSV</span>
                            <span class="text-[11px] font-normal text-muted-foreground">Descargar archivo .csv</span>
                        </span>
                    </a>
                @endif

                @if($showExportExcel)
                    <a
                        href="{{ $exportExcelUrl }}"
                        role="menuitem"
                        x-on:click="open = false"
                        class="flex min-h-10 cursor-pointer items-center gap-2.5 rounded-xl px-2.5 py-2 hover:bg-primary/8 focus:bg-primary/8 focus:text-primary focus:outline-none"
                    >
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-green-500/10 text-green-600 dark:text-green-400">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path>
                                <path d="M14 2v4a2 2 0 0 0 2 2h4"></path>
                                <path d="M8 13h2"></path>
                                <path d="M14 13h2"></path>
                                <path d="M8 17h2"></path>
                                <path d="M14 17h2"></path>
                            </svg>
                        </span>
                        <span class="flex flex-col">
                            <span class="text-sm font-semibold">Exportar Excel</span>
                            <span class="text-[11px] font-normal text-muted-foreground">Descargar archivo .xlsx</span>
                        </span>
                    </a>
                @endif
            @endif

            @if($hasExport && $showImport)
                <div class="-mx-1.5 my-1.5 h-px bg-border/60"></div>
            @endif

            @if($showImport)
                <p class="px-2.5 pt-1.5 pb-1 text-[10px] font-black tracking-widest text-muted-foreground uppercase">
                    Carga masiva
                </p>

                <button
                    type="button"
                    role="menuitem"
                    x-bind:disabled="importing"
                    x-on:click="open = false; $refs.fileInput.click()"
                    class="flex min-h-10 w-full cursor-pointer items-center gap-2.5 rounded-xl px-2.5 py-2 text-left hover:bg-primary/8 focus:bg-primary/8 focus:text-primary focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path>
                            <path d="M14 2v4a2 2 0 0 0 2 2h4"></path>
                            <path d="M10 9H8"></path>
                            <path d="M16 13H8"></path>
                            <path d="M16 17H8"></path>
                        </svg>
                    </span>
                    <span class="flex flex-col">
                        <span class="text-sm font-semibold">Importar CSV o Excel</span>
                        <span class="text-[11px] font-normal text-muted-foreground">Subir archivo .csv, .txt, .xls o .xlsx</span>
                    </span>
                </button>
            @endif
        </div>

        <p
            x-show="error"
            x-text="error"
            x-cloak
            role="alert"
            class="absolute top-full right-0 z-50 mt-2 w-64 rounded-md border border-destructive/30 bg-destructive/10 p-2 text-xs text-destructive shadow-sm"
        ></p>
    </div>
@endif
