import React from 'react';
import { DataToolsDropdown } from '@/components/shared/DataToolsDropdown';

interface BulkActionsProps {
    baseUrl: string;
    filters?: Record<string, any>;
    onImportSuccess?: () => void;
    modelName?: string;
    canImport?: boolean;
    canExport?: boolean;
}

/**
 * Compatibilidad con vistas existentes.
 * Las vistas nuevas deben usar DataToolsDropdown con rutas Wayfinder y permisos explícitos.
 */
export const BulkActions: React.FC<BulkActionsProps> = ({
    baseUrl,
    filters = {},
    onImportSuccess,
    modelName = 'Registros',
    canImport = true,
    canExport = true,
}) => {
    const suffix = (path: string) => `${baseUrl.replace(/\/$/, '')}${path}`;

    return (
        <DataToolsDropdown
            modelName={modelName}
            filters={filters}
            canExport={canExport}
            canImport={canImport}
            exportCsvUrl={suffix('/export')}
            exportExcelUrl={suffix('/export-excel')}
            importCsvUrl={suffix('/import')}
            importExcelUrl={suffix('/import-excel')}
            onImportSuccess={onImportSuccess}
        />
    );
};
