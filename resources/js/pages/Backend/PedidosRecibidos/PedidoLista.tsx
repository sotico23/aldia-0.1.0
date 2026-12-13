import { Link } from '@inertiajs/react';
import {
    Calendar,
    DollarSign,
    Eye,
    LayoutGrid,
    List,
    MessageCircle,
    ShoppingBag,
    User,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCountry } from '@/hooks/use-country';
import { formatCurrency } from '@/lib/utils';

export type ViewMode = 'table' | 'cards';

export interface PedidoListaItem {
    id: number;
    numero_pedido: string;
    cliente: { name: string } | null;
    nombre_cliente: string;
    estado: string;
    total: number;
    created_at: string;
    items: Array<{
        id: number;
        nombre_producto: string;
        cantidad: number;
        subtotal: number;
    }>;
    conversacion?: { id: number };
}

export interface PedidosPaginator {
    data: PedidoListaItem[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

export function getEstadoColor(estado: string): string {
    switch (estado) {
        case 'pendiente':
            return 'bg-yellow-100 text-yellow-800';
        case 'confirmado':
            return 'bg-emerald-100 text-emerald-800';
        case 'preparando':
            return 'bg-orange-100 text-orange-800';
        case 'enviado':
            return 'bg-purple-100 text-purple-800';
        case 'entregado':
            return 'bg-green-100 text-green-800';
        case 'cancelado':
            return 'bg-red-100 text-red-800';
        default:
            return 'bg-gray-100 text-gray-800';
    }
}

export function formatFechaPedido(dateString: string, locale: string): string {
    return new Date(dateString).toLocaleDateString(locale, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function VistaToggle({
    viewMode,
    onChange,
}: {
    viewMode: ViewMode;
    onChange: (mode: ViewMode) => void;
}) {
    return (
        <div className="hidden items-center gap-1 rounded-lg bg-gray-100 p-1 @min-[49rem]:flex">
            <Button
                variant={viewMode === 'table' ? 'default' : 'ghost'}
                size="sm"
                onClick={() => onChange('table')}
                className="h-8 w-8 p-0"
            >
                <List className="h-4 w-4" />
            </Button>
            <Button
                variant={viewMode === 'cards' ? 'default' : 'ghost'}
                size="sm"
                onClick={() => onChange('cards')}
                className="h-8 w-8 p-0"
            >
                <LayoutGrid className="h-4 w-4" />
            </Button>
        </div>
    );
}
export function PedidosLista({
    pedidos,
    viewMode,
}: {
    pedidos: PedidoListaItem[];
    viewMode: ViewMode;
}) {
    const { currency } = useCountry();

    return (
        <>
            <div
                className={
                    viewMode === 'table'
                        ? 'hidden @min-[49rem]:block'
                        : 'hidden'
                }
            >
                <Table>
                    <TableHeader className="bg-gray-50/50">
                        <TableRow>
                            <TableHead className="font-semibold text-gray-700">
                                Pedido
                            </TableHead>
                            <TableHead className="font-semibold text-gray-700">
                                Fecha
                            </TableHead>
                            <TableHead className="font-semibold text-gray-700">
                                Cliente
                            </TableHead>
                            <TableHead className="text-right font-semibold text-gray-700">
                                Total
                            </TableHead>
                            <TableHead className="font-semibold text-gray-700">
                                Estado
                            </TableHead>
                            <TableHead className="text-right font-medium font-semibold text-gray-700">
                                Acciones
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {pedidos.map((pedido) => (
                            <TableRow
                                key={pedido.id}
                                className="transition-colors hover:bg-gray-50"
                            >
                                <TableCell className="font-medium">
                                    <div className="flex items-center space-x-2">
                                        <ShoppingBag className="h-4 w-4 text-emerald-500" />
                                        <span className="max-w-[120px] truncate font-semibold text-emerald-700">
                                            #{pedido.numero_pedido}
                                        </span>
                                    </div>
                                    <div className="mt-1 ml-6 text-xs text-gray-500">
                                        {pedido.items.length} producto(s)
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <div className="flex items-center space-x-2 text-sm text-gray-600">
                                        <Calendar className="h-4 w-4" />
                                        <span>
                                            {formatFechaPedido(
                                                pedido.created_at,
                                                currency.locale,
                                            )}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <div className="flex items-center space-x-2 text-sm text-gray-700">
                                        <User className="h-4 w-4" />
                                        <span>
                                            {pedido.cliente?.name ||
                                                pedido.nombre_cliente}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell className="text-right font-medium text-gray-900">
                                    <div className="flex items-center justify-end space-x-1">
                                        <DollarSign className="h-4 w-4 text-green-600" />
                                        <span>
                                            {formatCurrency(pedido.total)}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        variant="outline"
                                        className={`shrink-0 border-0 capitalize ${getEstadoColor(pedido.estado)}`}
                                    >
                                        {pedido.estado}
                                    </Badge>
                                </TableCell>
                                <TableCell className="text-right">
                                    <div className="flex items-center justify-end gap-2">
                                        {pedido.conversacion && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                asChild
                                                className="hover:bg-green-50 hover:text-green-600"
                                            >
                                                <Link
                                                    href={`/conversaciones-pedidos/${pedido.conversacion.id}/chat`}
                                                >
                                                    <MessageCircle className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                        )}
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            asChild
                                            className="hover:bg-emerald-50 hover:text-emerald-600"
                                        >
                                            <Link
                                                href={`/pedidos-recibidos/${pedido.id}`}
                                            >
                                                <Eye className="h-4 w-4" />
                                            </Link>
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <div
                className={
                    viewMode === 'table'
                        ? '@min-[49rem]:hidden'
                        : undefined
                }
            >
                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,17rem),1fr))] gap-3 p-3 sm:p-4">
                    {pedidos.map((pedido) => (
                        <div
                            key={pedido.id}
                            className="rounded-lg border bg-white p-4 shadow-sm transition-shadow hover:shadow-md"
                        >
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2 [overflow-wrap:anywhere]">
                                <div className="flex items-center space-x-2">
                                    <ShoppingBag className="h-5 w-5 text-emerald-500" />
                                    <span className="font-semibold text-emerald-700">
                                        #{pedido.numero_pedido}
                                    </span>
                                </div>
                                <Badge
                                    variant="outline"
                                    className={`shrink-0 border-0 capitalize ${getEstadoColor(pedido.estado)}`}
                                >
                                    {pedido.estado}
                                </Badge>
                            </div>
                            <div className="mt-2 space-y-1.5 text-sm text-gray-600">
                                <div className="flex items-center space-x-2">
                                    <User className="h-3.5 w-3.5" />
                                    <span>
                                        {pedido.cliente?.name ||
                                            pedido.nombre_cliente}
                                    </span>
                                </div>
                                <div className="flex items-center space-x-2">
                                    <Calendar className="h-3.5 w-3.5" />
                                    <span>
                                        {formatFechaPedido(
                                            pedido.created_at,
                                            currency.locale,
                                        )}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between pt-1">
                                    <span className="text-xs text-gray-500">
                                        {pedido.items.length} producto(s)
                                    </span>
                                    <span className="font-semibold text-green-600">
                                        {formatCurrency(pedido.total)}
                                    </span>
                                </div>
                            </div>
                            <div className="mt-3 flex justify-end gap-2 border-t pt-2">
                                {pedido.conversacion && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        asChild
                                        className="h-8 w-8 p-0 hover:bg-green-50 hover:text-green-600"
                                    >
                                        <Link
                                            href={`/conversaciones-pedidos/${pedido.conversacion.id}/chat`}
                                        >
                                            <MessageCircle className="h-4 w-4" />
                                        </Link>
                                    </Button>
                                )}
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    asChild
                                    className="h-8 w-8 p-0 hover:bg-emerald-50 hover:text-emerald-600"
                                >
                                    <Link
                                        href={`/pedidos-recibidos/${pedido.id}`}
                                    >
                                        <Eye className="h-4 w-4" />
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        </>
    );
}

export function PedidosPagination({ pedidos }: { pedidos: PedidosPaginator }) {
    if (pedidos.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3 border-t px-3 py-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="text-sm text-gray-500">
                Mostrando {pedidos.from} a {pedidos.to} de {pedidos.total}{' '}
                pedidos
            </div>
            <div className="flex gap-1">
                {pedidos.links.map((link, index) => {
                    if (link.label === '...') {
                        return null;
                    }

                    if (!link.url) {
                        return (
                            <span
                                key={index}
                                className="px-3 py-1 text-gray-400"
                            >
                                ...
                            </span>
                        );
                    }

                    return (
                        <Button
                            key={index}
                            variant={link.active ? 'default' : 'ghost'}
                            size="sm"
                            className={link.active ? 'bg-emerald-600' : ''}
                            asChild
                        >
                            <Link href={link.url}>{link.label}</Link>
                        </Button>
                    );
                })}
            </div>
        </div>
    );
}


