import { router } from '@inertiajs/react';
import {
    ChevronDown,
    Download,
    FileSpreadsheet,
    FileText,
    Loader2,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

type FilterValue = string | number | boolean | null | undefined;

type ImportFormat = 'csv' | 'excel';

export interface DataToolsDropdownProps {
    modelName?: string;
    exportCsvUrl?: string;
    exportExcelUrl?: string;
    importCsvUrl?: string;
    importExcelUrl?: string;
    canExport?: boolean;
    canImport?: boolean;
    filters?: Record<string, FilterValue>;
    label?: string;
    align?: 'start' | 'center' | 'end';
    side?: 'top' | 'right' | 'bottom' | 'left';
    className?: string;
    triggerClassName?: string;
    disabled?: boolean;
    onImportSuccess?: () => void;
}

const MAX_IMPORT_BYTES = 20 * 1024 * 1024;

function cleanFilters(
    filters: Record<string, FilterValue> = {},
): Record<string, string> {
    return Object.entries(filters).reduce<Record<string, string>>(
        (acc, [key, value]) => {
            if (
                value !== undefined &&
                value !== null &&
                value !== '' &&
                value !== 'all'
            ) {
                acc[key] = String(value);
            }
            return acc;
        },
        {},
    );
}

export function DataToolsDropdown({
    modelName = 'Registros',
    exportCsvUrl,
    exportExcelUrl,
    importCsvUrl,
    importExcelUrl,
    canExport = true,
    canImport = true,
    filters = {},
    label = 'Herramientas',
    align = 'end',
    side = 'bottom',
    className,
    triggerClassName,
    disabled = false,
    onImportSuccess,
}: DataToolsDropdownProps) {
    const csvInputRef = useRef<HTMLInputElement>(null);
    const excelInputRef = useRef<HTMLInputElement>(null);
    const [importing, setImporting] = useState<ImportFormat | null>(null);

    const showExportCsv = canExport && Boolean(exportCsvUrl);
    const showExportExcel = canExport && Boolean(exportExcelUrl);
    const showImportCsv = canImport && Boolean(importCsvUrl);
    const showImportExcel = canImport && Boolean(importExcelUrl);

    const hasExport = showExportCsv || showExportExcel;
    const hasImport = showImportCsv || showImportExcel;

    if (!hasExport && !hasImport) {
        return null;
    }

    const handleExport = (baseUrl: string) => {
        const params = new URLSearchParams(cleanFilters(filters)).toString();
        const separator = baseUrl.includes('?') ? '&' : '?';
        window.location.href = params
            ? `${baseUrl}${separator}${params}`
            : baseUrl;
        toast.success(`Iniciando exportación de ${modelName}...`);
    };

    const handleImport = (
        event: React.ChangeEvent<HTMLInputElement>,
        type: ImportFormat,
    ) => {
        const file = event.currentTarget.files?.[0];
        event.currentTarget.value = '';

        if (!file) {
            return;
        }

        const url = type === 'csv' ? importCsvUrl : importExcelUrl;
        if (!url) {
            return;
        }

        const filename = file.name.toLowerCase();
        const validExtension =
            type === 'csv'
                ? filename.endsWith('.csv') || filename.endsWith('.txt')
                : filename.endsWith('.xlsx') || filename.endsWith('.xls');

        if (!validExtension) {
            toast.error(
                type === 'csv'
                    ? 'Selecciona un archivo CSV válido (.csv).'
                    : 'Selecciona un archivo Excel válido (.xlsx o .xls).',
            );
            return;
        }

        if (file.size > MAX_IMPORT_BYTES) {
            toast.error('El archivo supera el tamaño máximo de 20 MB.');
            return;
        }

        const formData = new FormData();
        formData.append('archivo', file);

        setImporting(type);
        toast.info('Procesando archivo...');

        router.post(url, formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = (
                    page.props as {
                        flash?: {
                            success?: string | null;
                            error?: string | null;
                        };
                    }
                ).flash;

                if (!flash?.success && !flash?.error) {
                    toast.success(`${modelName} importados correctamente`);
                }

                onImportSuccess?.();
            },
            onError: (errors) => {
                const firstError = Object.values(errors)[0];
                toast.error(
                    firstError
                        ? `Error al importar: ${firstError}`
                        : 'No se pudo importar el archivo.',
                );
            },
            onFinish: () => setImporting(null),
        });
    };

    const menuItemClass =
        'flex min-h-10 cursor-pointer items-center gap-2.5 rounded-xl px-2.5 py-2 focus:bg-primary/8 focus:text-primary';

    return (
        <div className={cn('flex w-full items-center sm:w-auto', className)}>
            {showImportCsv && (
                <input
                    ref={csvInputRef}
                    type="file"
                    accept=".csv,.txt,text/csv"
                    className="hidden"
                    onChange={(event) => handleImport(event, 'csv')}
                />
            )}
            {showImportExcel && (
                <input
                    ref={excelInputRef}
                    type="file"
                    accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                    className="hidden"
                    onChange={(event) => handleImport(event, 'excel')}
                />
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={disabled || importing !== null}
                        className={cn(
                            'group h-9 w-full justify-center gap-2 rounded-full border-border/60 bg-background px-4 text-sm font-bold shadow-sm transition-colors hover:bg-muted sm:w-auto',
                            triggerClassName,
                        )}
                    >
                        {importing ? (
                            <Loader2 className="h-4 w-4 animate-spin text-primary" />
                        ) : (
                            <Download className="h-4 w-4 text-primary" />
                        )}
                        <span>{importing ? 'Importando...' : label}</span>
                        <ChevronDown className="h-3.5 w-3.5 text-muted-foreground transition-transform duration-200 group-data-[state=open]:rotate-180" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align={align}
                    side={side}
                    sideOffset={8}
                    collisionPadding={12}
                    className="w-[min(16.5rem,calc(100vw-1.5rem))] rounded-2xl border border-border/60 bg-popover p-1.5 shadow-xl shadow-black/10"
                >
                    {hasExport && (
                        <>
                            <DropdownMenuLabel className="px-2.5 pt-1.5 pb-1 text-[10px] font-black tracking-widest text-muted-foreground uppercase">
                                Descargar reportes
                            </DropdownMenuLabel>
                            {showExportCsv && (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        handleExport(exportCsvUrl as string)
                                    }
                                    className={menuItemClass}
                                >
                                    <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                        <FileText className="h-3.5 w-3.5" />
                                    </span>
                                    <span className="flex flex-col">
                                        <span className="text-sm font-semibold">
                                            Exportar CSV
                                        </span>
                                        <span className="text-[11px] font-normal text-muted-foreground">
                                            Descargar archivo .csv
                                        </span>
                                    </span>
                                </DropdownMenuItem>
                            )}
                            {showExportExcel && (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        handleExport(exportExcelUrl as string)
                                    }
                                    className={menuItemClass}
                                >
                                    <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-green-500/10 text-green-600 dark:text-green-400">
                                        <FileSpreadsheet className="h-3.5 w-3.5" />
                                    </span>
                                    <span className="flex flex-col">
                                        <span className="text-sm font-semibold">
                                            Exportar Excel
                                        </span>
                                        <span className="text-[11px] font-normal text-muted-foreground">
                                            Descargar archivo .xlsx
                                        </span>
                                    </span>
                                </DropdownMenuItem>
                            )}
                        </>
                    )}

                    {hasExport && hasImport && (
                        <DropdownMenuSeparator className="my-1.5 bg-border/60" />
                    )}

                    {hasImport && (
                        <>
                            <DropdownMenuLabel className="px-2.5 pt-1.5 pb-1 text-[10px] font-black tracking-widest text-muted-foreground uppercase">
                                Carga masiva
                            </DropdownMenuLabel>
                            {showImportCsv && (
                                <DropdownMenuItem
                                    disabled={importing !== null}
                                    onSelect={(event) => {
                                        event.preventDefault();
                                        csvInputRef.current?.click();
                                    }}
                                    className={menuItemClass}
                                >
                                    <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400">
                                        <FileText className="h-3.5 w-3.5" />
                                    </span>
                                    <span className="flex flex-col">
                                        <span className="text-sm font-semibold">
                                            Importar CSV
                                        </span>
                                        <span className="text-[11px] font-normal text-muted-foreground">
                                            Subir archivo .csv
                                        </span>
                                    </span>
                                </DropdownMenuItem>
                            )}
                            {showImportExcel && (
                                <DropdownMenuItem
                                    disabled={importing !== null}
                                    onSelect={(event) => {
                                        event.preventDefault();
                                        excelInputRef.current?.click();
                                    }}
                                    className={menuItemClass}
                                >
                                    <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-sky-500/10 text-sky-600 dark:text-sky-400">
                                        <FileSpreadsheet className="h-3.5 w-3.5" />
                                    </span>
                                    <span className="flex flex-col">
                                        <span className="text-sm font-semibold">
                                            Importar Excel
                                        </span>
                                        <span className="text-[11px] font-normal text-muted-foreground">
                                            Subir archivo .xlsx o .xls
                                        </span>
                                    </span>
                                </DropdownMenuItem>
                            )}
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}
