import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCurrency, formatQuantity } from '@/lib/utils';

interface OrderItem {
    id: number;
    nombre_producto: string;
    precio_unitario: number;
    cantidad: number | string;
    subtotal: number;
}

export default function OrderItems({ items }: { items: OrderItem[] }) {
    return (
        <div className="@container min-w-0">
            <ul className="divide-y px-4 @min-[34rem]:hidden">
                {items.map((item) => (
                    <li key={item.id} className="space-y-2 py-3">
                        <p className="font-medium [overflow-wrap:anywhere]">
                            {item.nombre_producto}
                        </p>
                        <dl className="grid grid-cols-3 gap-2 text-sm [overflow-wrap:anywhere]">
                            <div>
                                <dt className="text-muted-foreground">
                                    Precio
                                </dt>
                                <dd>{formatCurrency(item.precio_unitario)}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Cantidad
                                </dt>
                                <dd>{formatQuantity(item.cantidad)}</dd>
                            </div>
                            <div className="text-right">
                                <dt className="text-muted-foreground">
                                    Subtotal
                                </dt>
                                <dd className="font-semibold">
                                    {formatCurrency(item.subtotal)}
                                </dd>
                            </div>
                        </dl>
                    </li>
                ))}
            </ul>
            <div className="hidden @min-[34rem]:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Producto</TableHead>
                            <TableHead className="text-right">Precio</TableHead>
                            <TableHead className="text-center">Cant.</TableHead>
                            <TableHead className="text-right">
                                Subtotal
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {items.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="w-full font-medium [overflow-wrap:anywhere] whitespace-normal">
                                    {item.nombre_producto}
                                </TableCell>
                                <TableCell className="text-right">
                                    {formatCurrency(item.precio_unitario)}
                                </TableCell>
                                <TableCell className="text-center">
                                    {formatQuantity(item.cantidad)}
                                </TableCell>
                                <TableCell className="text-right font-medium">
                                    {formatCurrency(item.subtotal)}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}
