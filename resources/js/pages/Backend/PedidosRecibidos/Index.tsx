import { useViewMode } from '@/hooks/use-view-mode';
import { Head, Link, router } from '@inertiajs/react';
import {
    ShoppingBag,
    Download,
    FileSpreadsheet,
    FileText,
    ChevronDown,
    Filter,
    X,
} from 'lucide-react';
import { useState, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import {
    PedidosLista,
    PedidosPagination,
    VistaToggle,
    type PedidosPaginator,
} from './PedidoLista';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Pedidos Recibidos',
        href: '/pedidos-recibidos',
    },
];

interface PedidoItem {
    id: number;
    nombre_producto: string;
    cantidad: number;
    subtotal: number;
}

interface Pedido {
    id: number;
    numero_pedido: string;
    cliente: { name: string } | null;
    nombre_cliente: string;
    estado: string;
    total: number;
    created_at: string;
    items: PedidoItem[];
    conversacion?: { id: number };
}

interface Filtros {
    search?: string;
    estado?: string;
    fechaDesde?: string;
    fechaHasta?: string;
}

interface Props {
    pedidosEnProceso: PedidosPaginator;
    pedidosFinalizados: PedidosPaginator;
    filtros: Filtros;
}

export default function Index({
    pedidosEnProceso,
    pedidosFinalizados,
    filtros,
}: Props) {
    const [search, setSearch] = useState(filtros.search || '');
    const [estado, setEstado] = useState(filtros.estado || 'all');
    const [fechaDesde, setFechaDesde] = useState(filtros.fechaDesde || '');
    const [fechaHasta, setFechaHasta] = useState(filtros.fechaHasta || '');
    const [viewMode, setViewMode] = useViewMode();

    // Filtros instantáneos con debounce de 500ms
    useEffect(() => {
        const timer = setTimeout(() => {
            const params: Record<string, string> = {};
            if (search) params.search = search;
            if (estado !== 'all') params.estado = estado;
            if (fechaDesde) params.fechaDesde = fechaDesde;
            if (fechaHasta) params.fechaHasta = fechaHasta;

            router.get('/pedidos-recibidos', params, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 500);

        return () => clearTimeout(timer);
    }, [search, estado, fechaDesde, fechaHasta]);

    const clearFilters = () => {
        setSearch('');
        setEstado('all');
        setFechaDesde('');
        setFechaHasta('');
        router.get(
            '/pedidos-recibidos',
            {},
            { preserveState: true, replace: true },
        );
    };

    const hasActiveFilters =
        search || estado !== 'all' || fechaDesde || fechaHasta;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pedidos Recibidos" />
            <div className="@container flex min-w-0 flex-col p-3 sm:p-6">
                <div className="mb-6 flex flex-col gap-4 @min-[36rem]:flex-row @min-[36rem]:items-center @min-[36rem]:justify-between">
                    <div>
                        <h1 className="inline-block border-b-2 border-emerald-500 pb-2 text-2xl font-bold tracking-tight text-gray-900">
                            Pedidos Recibidos
                        </h1>
                        <p className="mt-2 text-sm text-gray-500">
                            Administra las compras realizadas por clientes desde
                            tu tienda pública.
                        </p>
                    </div>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="outline" className="gap-2">
                                <Download className="h-4 w-4" />
                                Exportar
                                <ChevronDown className="h-4 w-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem asChild>
                                <Link
                                    href={`/pedidos-recibidos/export?format=csv&${new URLSearchParams(filtros as any).toString()}`}
                                    className="cursor-pointer"
                                >
                                    <FileText className="mr-2 h-4 w-4" />
                                    Exportar CSV
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <Link
                                    href={`/pedidos-recibidos/export?format=excel&${new URLSearchParams(filtros as any).toString()}`}
                                    className="cursor-pointer"
                                >
                                    <FileSpreadsheet className="mr-2 h-4 w-4" />
                                    Exportar Excel
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                {/* Filtros */}
                <div className="mb-4 rounded-lg border bg-white p-4">
                    <div className="mb-4 flex items-center gap-2">
                        <Filter className="h-4 w-4 text-gray-500" />
                        <span className="text-sm font-medium text-gray-700">
                            Filtros
                        </span>
                        {hasActiveFilters && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={clearFilters}
                                className="ml-auto h-auto p-1 text-xs text-red-500"
                            >
                                Limpiar
                            </Button>
                        )}
                    </div>

                    <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,14rem),1fr))] gap-4">
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-gray-600">
                                Buscar
                            </label>
                            <div className="flex gap-2">
                                <Input
                                    placeholder="N° pedido o cliente..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="h-9"
                                />
                            </div>
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-gray-600">
                                Estado
                            </label>
                            <Select value={estado} onValueChange={setEstado}>
                                <SelectTrigger className="h-9">
                                    <SelectValue placeholder="Todos" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos</SelectItem>
                                    <SelectItem value="pendiente">
                                        Pendiente
                                    </SelectItem>
                                    <SelectItem value="confirmado">
                                        Confirmado
                                    </SelectItem>
                                    <SelectItem value="preparando">
                                        Preparando
                                    </SelectItem>
                                    <SelectItem value="enviado">
                                        Enviado
                                    </SelectItem>
                                    <SelectItem value="entregado">
                                        Entregado
                                    </SelectItem>
                                    <SelectItem value="cancelado">
                                        Cancelado
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-gray-600">
                                Desde
                            </label>
                            <Input
                                type="date"
                                value={fechaDesde}
                                onChange={(e) => setFechaDesde(e.target.value)}
                                className="h-9"
                            />
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-gray-600">
                                Hasta
                            </label>
                            <div className="flex gap-2">
                                <Input
                                    type="date"
                                    value={fechaHasta}
                                    onChange={(e) =>
                                        setFechaHasta(e.target.value)
                                    }
                                    className="h-9"
                                />
                                {hasActiveFilters && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={clearFilters}
                                        className="h-9 text-red-500"
                                    >
                                        <X className="h-4 w-4" />
                                    </Button>
                                )}
                                {hasActiveFilters && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={clearFilters}
                                        className="h-9 text-red-500"
                                    >
                                        <X className="h-4 w-4" />
                                    </Button>
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                <div className="mb-4 space-y-4">
                    {/* Pedidos en proceso: pendiente, confirmado y preparando */}
                    <div className="overflow-hidden rounded-xl border bg-white shadow-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-3 sm:px-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <h3 className="text-lg font-semibold text-gray-900">
                                    Pedidos en proceso
                                </h3>
                                <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">
                                    {pedidosEnProceso.total}
                                </span>
                            </div>
                            <VistaToggle
                                viewMode={viewMode}
                                onChange={setViewMode}
                            />
                        </div>
                        {pedidosEnProceso.data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center p-4 text-center sm:p-8">
                                <div className="mb-3 rounded-full bg-amber-50 p-3">
                                    <ShoppingBag className="h-6 w-6 text-amber-500" />
                                </div>
                                <p className="text-sm text-gray-500">
                                    No hay pedidos pendientes, confirmados ni
                                    en preparación.
                                </p>
                            </div>
                        ) : (
                            <PedidosLista
                                pedidos={pedidosEnProceso.data}
                                viewMode={viewMode}
                            />
                        )}
                        <PedidosPagination pedidos={pedidosEnProceso} />
                    </div>

                    {/* Pedidos entregados y en ruta */}
                    <div className="overflow-hidden rounded-xl border bg-white shadow-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-3 sm:px-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <h3 className="text-lg font-semibold text-gray-900">
                                    Entregados y en ruta
                                </h3>
                                <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
                                    {pedidosFinalizados.total}
                                </span>
                            </div>
                            <VistaToggle
                                viewMode={viewMode}
                                onChange={setViewMode}
                            />
                        </div>
                        {pedidosFinalizados.data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center p-4 text-center sm:p-8">
                                <div className="mb-3 rounded-full bg-emerald-50 p-3">
                                    <ShoppingBag className="h-6 w-6 text-emerald-500" />
                                </div>
                                <p className="text-sm text-gray-500">
                                    Aún no hay pedidos entregados ni en ruta.
                                </p>
                            </div>
                        ) : (
                            <PedidosLista
                                pedidos={pedidosFinalizados.data}
                                viewMode={viewMode}
                            />
                        )}
                        <PedidosPagination pedidos={pedidosFinalizados} />
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
