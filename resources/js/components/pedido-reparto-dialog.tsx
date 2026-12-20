import { useForm } from '@inertiajs/react';
import { Truck } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { enviarReparto } from '@/actions/App/Http/Controllers/Backend/PedidoRecibidoController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type RepartoConfig = {
    permitido: boolean;
    registrado: boolean;
    fecha: string;
    despacho: { monto: number; origen: string } | null;
    repartidores: { id: number; nombre: string; tipo: string }[];
};

export function RepartoDialog({
    pedido,
    config,
}: {
    pedido: {
        id: number;
        nombre_cliente: string;
        direccion_cliente?: string;
        notas?: string;
        ganancia_repartidor?: string | null;
    };
    config: RepartoConfig;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        cliente: pedido.nombre_cliente,
        direccion: pedido.direccion_cliente ?? '',
        fecha_entrega: config.fecha,
        estado_asignacion: config.repartidores.length ? 'asignado' : 'libre',
        repartidor_id: '',
        ganancia_repartidor: config.despacho?.monto
            ? String(config.despacho.monto)
            : '',
        notas: pedido.notas ?? '',
        estado: 'pendiente',
    });
    const esPool = form.data.estado_asignacion === 'libre';

    function enviar(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(enviarReparto.url(pedido.id), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    className="h-auto min-h-9 w-full whitespace-normal @min-[40rem]:w-auto"
                >
                    <Truck aria-hidden="true" /> Enviar a reparto
                </Button>
            </DialogTrigger>
            <DialogContent className="grid-cols-1 overscroll-contain p-4 sm:p-6">
                <DialogHeader>
                    <DialogTitle>Enviar a reparto</DialogTitle>
                    <DialogDescription>
                        Asigna un repartidor o publica el pedido en la bolsa de
                        ofertas.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={enviar}
                    className="grid min-w-0 grid-cols-1 gap-3"
                >
                    <label className="grid min-w-0 grid-cols-1 gap-1 text-sm">
                        Destinatario
                        <Input
                            value={form.data.cliente}
                            onChange={(event) =>
                                form.setData('cliente', event.target.value)
                            }
                            maxLength={255}
                        />
                    </label>
                    <label className="grid min-w-0 grid-cols-1 gap-1 text-sm">
                        Dirección de entrega
                        <Input
                            value={form.data.direccion}
                            onChange={(event) =>
                                form.setData('direccion', event.target.value)
                            }
                            maxLength={1000}
                            required
                        />
                    </label>
                    <label className="grid min-w-0 grid-cols-1 gap-1 text-sm">
                        Fecha de entrega
                        <Input
                            type="date"
                            value={form.data.fecha_entrega}
                            onChange={(event) =>
                                form.setData(
                                    'fecha_entrega',
                                    event.target.value,
                                )
                            }
                            required
                        />
                    </label>
                    <label className="grid min-w-0 grid-cols-1 gap-1 text-sm">
                        Asignación
                        <select
                            className="h-11 w-full max-w-full min-w-0 truncate rounded-md border bg-background px-3"
                            value={form.data.estado_asignacion}
                            onChange={(event) =>
                                form.setData(
                                    'estado_asignacion',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="asignado">
                                Repartidor de la empresa
                            </option>
                            <option value="libre">
                                Publicar en la bolsa de ofertas
                            </option>
                        </select>
                    </label>
                    {config.despacho && (
                        <p className="rounded-lg bg-muted p-3 text-sm">
                            {config.despacho.origen} ·{' '}
                            {config.despacho.monto.toLocaleString('es-CL', {
                                style: 'currency',
                                currency: 'CLP',
                            })}
                            {esPool
                                ? ' · Puedes modificar la oferta sin cambiar el total del cliente.'
                                : config.despacho.monto > 0
                                  ? ' · Se aplicará al reparto privado.'
                                  : ' · Se aplicará la comisión configurada.'}
                        </p>
                    )}
                    {esPool ? (
                        <div className="grid min-w-0 grid-cols-1 gap-1 rounded-md border p-3">
                            <Label htmlFor="reparto-pago">
                                Pago al repartidor
                            </Label>
                            <Input
                                id="reparto-pago"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={99999999}
                                step={1}
                                value={form.data.ganancia_repartidor}
                                onChange={(event) =>
                                    form.setData(
                                        'ganancia_repartidor',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </div>
                    ) : (
                        <label className="grid min-w-0 grid-cols-1 gap-1 text-sm">
                            Repartidor
                            <select
                                className="h-11 w-full max-w-full min-w-0 truncate rounded-md border bg-background px-3"
                                value={form.data.repartidor_id}
                                onChange={(event) =>
                                    form.setData(
                                        'repartidor_id',
                                        event.target.value,
                                    )
                                }
                                required
                            >
                                <option value="">
                                    {config.repartidores.length
                                        ? 'Selecciona un repartidor'
                                        : 'Sin repartidores disponibles'}
                                </option>
                                {config.repartidores.map((repartidor) => (
                                    <option
                                        key={repartidor.id}
                                        value={repartidor.id}
                                    >
                                        {repartidor.nombre} ·{' '}
                                        {repartidor.tipo === 'interno'
                                            ? 'Privado'
                                            : 'Independiente'}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    <label className="grid min-w-0 grid-cols-1 gap-1 text-sm">
                        Instrucciones de entrega
                        <Textarea
                            value={form.data.notas}
                            onChange={(event) =>
                                form.setData('notas', event.target.value)
                            }
                            rows={2}
                            maxLength={1000}
                        />
                    </label>
                    {Object.keys(form.errors).length > 0 && (
                        <ul
                            role="alert"
                            className="list-inside list-disc text-sm text-destructive"
                        >
                            {Object.entries(form.errors).map(
                                ([field, message]) => (
                                    <li key={field}>{message}</li>
                                ),
                            )}
                        </ul>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                form.processing ||
                                (!esPool && !config.repartidores.length)
                            }
                        >
                            Enviar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
