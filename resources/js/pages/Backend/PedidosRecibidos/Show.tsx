import { Head, Link, useForm, router } from '@inertiajs/react';
import {
    actualizarEstado,
    generarVenta,
} from '@/actions/App/Http/Controllers/Backend/PedidoRecibidoController';
import {
    ArrowLeft,
    Clock,
    MapPin,
    Phone,
    User,
    Package,
    MessageSquare,
    Send,
    CheckCircle,
    Paperclip,
    FileIcon,
    X,
    Download,
    CheckCheck,
    AlertCircle,
    RefreshCw,
} from 'lucide-react';
import { MessageCircle } from 'lucide-react';
import { useState, useRef, useEffect, useCallback } from 'react';
import {
    editarMensaje,
    eliminarMensaje,
} from '@/actions/App/Http/Controllers/Backend/ConversacionPedidoController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
    CardDescription,
    CardFooter,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import OrderItems from '@/components/marketplace/order-items';
import echo from '@/echo';
import { useCountry } from '@/hooks/use-country';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import { RepartoDialog, type RepartoConfig } from '@/components/pedido-reparto-dialog';

interface PedidoItem {
    id: number;
    nombre_producto: string;
    cantidad: number;
    subtotal: number;
    precio_unitario: number;
}

interface Mensaje {
    id: number;
    sender_id: number;
    contenido: string;
    created_at: string;
    sender: { id: number; name: string; profile_photo_path?: string };
    file_url?: string;
    file_name?: string;
    is_image?: boolean;
    leido?: boolean;
    _temp?: boolean;
    _sending?: boolean;
    _error?: boolean;
    _tempId?: string;
}

interface Pedido {
    id: number;
    numero_pedido: string;
    estado: string;
    nombre_cliente: string;
    telefono_cliente?: string;
    direccion_cliente?: string;
    metodo_pago?: string;
    notas?: string;
    subtotal: number;
    impuesto: number;
    total: number;
    created_at: string;
    items: PedidoItem[];
    cliente: { id: number; name: string } | null;
    user_id: number; // Vendedor
    repartidor_id?: number | null;
    hora_aceptado?: string | null;
    ganancia_repartidor?: string | null;
    conversacion?: { id: number; mensajes: Mensaje[] };
}

export default function Show({ pedido, auth, ventaRegistrada, puedeGenerarVenta, reparto }: { pedido: Pedido; auth: any; ventaRegistrada?: boolean; puedeGenerarVenta: boolean; reparto: RepartoConfig }) {
    const { currency } = useCountry();

    const [mensajes, setMensajes] = useState<Mensaje[]>(
        pedido.conversacion?.mensajes || [],
    );
    const [nuevoMensaje, setNuevoMensaje] = useState('');
    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [isTyping, setIsTyping] = useState(false);
    const [typingUser, setTypingUser] = useState<string | null>(null);
    const [connected, setConnected] = useState(false);
    const [isSending, setIsSending] = useState(false);
    const [convirtiendo, setConvirtiendo] = useState(false);
    const [errorVenta, setErrorVenta] = useState('');
    const [messageAction, setMessageAction] = useState<{
        id: number;
        content: string;
        remove: boolean;
    } | null>(null);
    const [messageActionError, setMessageActionError] = useState('');
    const [isSavingMessage, setIsSavingMessage] = useState(false);
    const typingTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const mEndRef = useRef<HTMLDivElement>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const tempMessageIdRef = useRef(-1);

    const estadoForm = useForm({
        estado: pedido.estado,
        ganancia_repartidor: '',
    });
    const mostrarPagoRepartidor =
        estadoForm.data.estado === 'preparando' &&
        pedido.estado !== 'preparando' &&
        pedido.repartidor_id == null &&
        pedido.hora_aceptado == null;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pedidos Recibidos', href: '/pedidos-recibidos' },
        {
            title: `Pedido #${pedido.numero_pedido}`,
            href: `/pedidos-recibidos/${pedido.id}`,
        },
    ];

    const { hasPermission, user } = usePermissions();
    const canUpdateEstado =
        hasPermission('comercial.oportunidades.edit') ||
        pedido.user_id === user?.id;

    const getEstadoColor = (estado: string) => {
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
    };

    const handleActualizarEstado = (e: React.FormEvent) => {
        e.preventDefault();
        estadoForm.transform((data) => ({
            ...data,
            ganancia_repartidor: mostrarPagoRepartidor
                ? data.ganancia_repartidor
                : null,
        }));
        estadoForm.put(actualizarEstado.url(pedido.id));
    };

    const handleGenerarVenta = () => {
        if (convirtiendo || ventaRegistrada) return;
        if (
            confirm(
                '¿Estás seguro de que quieres convertir este pedido en una Venta Oficial?',
            )
        ) {
            setConvirtiendo(true);
            setErrorVenta('');
            router.post(generarVenta.url(pedido.id), {}, {
                onError: (errors) => setErrorVenta(errors.venta ?? 'No se pudo registrar la venta.'),
                onFinish: () => setConvirtiendo(false),
            });
        }
    };

    const submitMessage = async (
        content: string,
        file: File | null,
        tempId: string,
    ) => {
        const formData = new FormData();
        formData.append('contenido', content);
        if (file) {
            formData.append('archivo', file);
        }

        try {
            const resp = await fetch(
                `/conversaciones-pedidos/${pedido.conversacion!.id}/mensajes`,
                {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN':
                            document.head
                                .querySelector('meta[name="csrf-token"]')
                                ?.getAttribute('content') || '',
                    },
                    body: formData,
                },
            );

            if (resp.ok) {
                const data = await resp.json();
                setMensajes((prev) => {
                    if (prev.some((m) => m.id === data.mensaje.id)) return prev;
                    const withoutTemp = prev.filter(
                        (m) => !(m as Mensaje)._temp,
                    );
                    return [...withoutTemp, data.mensaje];
                });
                setTimeout(() => scrollToBottom(), 100);
            } else {
                setMensajes((prev) =>
                    prev.map((m) =>
                        (m as Mensaje)._tempId === tempId
                            ? { ...m, _sending: false, _error: true }
                            : m,
                    ),
                );
            }
        } catch {
            setMensajes((prev) =>
                prev.map((m) =>
                    (m as Mensaje)._tempId === tempId
                        ? { ...m, _sending: false, _error: true }
                        : m,
                ),
            );
        }
    };

    const handleEnviarMensaje = (e: React.FormEvent) => {
        e.preventDefault();
        if ((!nuevoMensaje.trim() && !selectedFile) || !pedido.conversacion?.id)
            return;

        setIsSending(true);

        const tempIdNumber = tempMessageIdRef.current--;
        const tempId = `temp-${tempIdNumber}`;
        const tempMsg: Mensaje = {
            id: tempIdNumber,
            sender_id: auth.user.id,
            contenido: nuevoMensaje.trim() || '',
            created_at: new Date().toISOString(),
            sender: {
                id: auth.user.id,
                name: auth.user.name,
                profile_photo_path: auth.user.profile_photo_path,
            },
            _temp: true,
            _sending: true,
            _tempId: tempId,
            leido: false,
        };

        if (selectedFile) {
            tempMsg.file_url = URL.createObjectURL(selectedFile);
            tempMsg.file_name = selectedFile.name;
            tempMsg.is_image = selectedFile.type.startsWith('image/');
        }

        setMensajes((prev) => [...prev, tempMsg]);
        setNuevoMensaje('');

        const fileToSend = selectedFile;
        setSelectedFile(null);
        if (fileInputRef.current) fileInputRef.current.value = '';
        setTimeout(() => scrollToBottom(), 100);

        const contentToSend = nuevoMensaje;
        submitMessage(contentToSend, fileToSend, tempId).finally(() => {
            setIsSending(false);
        });
    };

    const emitTyping = () => {
        if (!connected || !pedido.conversacion?.id) return;
        const channel = echo.private('conversacion.' + pedido.conversacion.id);
        channel.whisper('typing', {
            user_id: auth.user.id,
            name: auth.user.name,
        });
    };

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (e.target.files && e.target.files[0]) {
            setSelectedFile(e.target.files[0]);
        }
    };

    const fetchMensajes = useCallback(async () => {
        if (!pedido.conversacion?.id) return;
        try {
            const resp = await fetch(
                `/conversaciones-pedidos/${pedido.conversacion.id}/mensajes`,
            );
            if (resp.ok) {
                const data = await resp.json();
                setMensajes((prev) => {
                    const temps = prev.filter((m) => (m as Mensaje)._temp);
                    if (temps.length === 0) return data.mensajes;
                    const merged = data.mensajes.filter(
                        (m: Mensaje) =>
                            !temps.some(
                                (t) =>
                                    t.contenido === m.contenido &&
                                    t.sender_id === m.sender_id,
                            ),
                    );
                    return [...merged, ...temps];
                });
            }
        } catch (error) {
            console.error(error);
        }
    }, [pedido.conversacion]);

    useEffect(() => {
        if (!pedido.conversacion?.id) return;
        const interval = window.setInterval(() => {
            if (document.visibilityState === 'visible') void fetchMensajes();
        }, 5000);

        return () => window.clearInterval(interval);
    }, [fetchMensajes, pedido.conversacion?.id]);

    const saveMessageAction = async () => {
        if (!messageAction || !pedido.conversacion || isSavingMessage) return;
        const { id, content, remove } = messageAction;
        const action = remove
            ? eliminarMensaje([pedido.conversacion.id, id])
            : editarMensaje([pedido.conversacion.id, id]);
        setIsSavingMessage(true);
        setMessageActionError('');
        try {
            const response = await fetch(action.url, {
                method: action.method.toUpperCase(),
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        document.head
                            .querySelector('meta[name="csrf-token"]')
                            ?.getAttribute('content') ?? '',
                },
                body: remove
                    ? undefined
                    : JSON.stringify({ contenido: content.trim() }),
            });
            if (!response.ok) throw new Error();
            setMessageAction(null);
            await fetchMensajes();
        } catch {
            setMessageActionError(
                'No se pudo guardar el cambio. Inténtalo nuevamente.',
            );
        } finally {
            setIsSavingMessage(false);
        }
    };

    const scrollToBottom = useCallback(() => {
        mEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, []);

    useEffect(() => {
        scrollToBottom();

        if (!pedido.conversacion?.id) return;

        const channel = echo.private('conversacion.' + pedido.conversacion.id);

        const addMensaje = (e: any) => {
            setMensajes((prev) => {
                if (prev.some((m) => m.id === e.id)) return prev;
                const withoutTemp = prev.filter((m) => !(m as Mensaje)._temp);
                return [...withoutTemp, e];
            });
            setTimeout(scrollToBottom, 100);
        };

        channel.listen('.MensajeEnviado', addMensaje);

        channel.listen('.CommunicationMessageSent', (e: any) => {
            if (e.senderId === auth.user.id) return;
            addMensaje({
                id: e.message.id,
                sender_id: e.message.sender_id,
                contenido: e.message.content,
                created_at: e.message.created_at,
                sender: e.message.sender,
                file_url:
                    e.message.file_url ??
                    (e.message.file_path
                        ? `/storage/${e.message.file_path}`
                        : undefined),
                file_name: e.message.file_name,
                is_image:
                    e.message.is_image ??
                    (e.message.file_type?.startsWith?.('image/') || false),
                leido: false,
            });
        });

        channel.listen('.MensajesLeidos', (e: any) => {
            if (e.leido_por === auth.user.id) return;
            setMensajes((prev) =>
                prev.map((m) =>
                    m.sender_id === auth.user.id ? { ...m, leido: true } : m,
                ),
            );
        });

        channel.listenForWhisper('typing', (e: any) => {
            if (e.user_id === auth.user.id) return;
            setTypingUser(e.name);
            setIsTyping(true);
            if (typingTimeoutRef.current)
                clearTimeout(typingTimeoutRef.current);
            typingTimeoutRef.current = setTimeout(() => {
                setIsTyping(false);
                setTypingUser(null);
            }, 3000);
        });

        const connectTimer = setTimeout(() => setConnected(true), 0);

        // Polling fallback para asegurar sincronización
        const interval = setInterval(fetchMensajes, 30000);
        return () => {
            clearInterval(interval);
            clearTimeout(connectTimer);
            echo.leave('conversacion.' + pedido.conversacion!.id);
            if (typingTimeoutRef.current)
                clearTimeout(typingTimeoutRef.current);
        };
    }, [fetchMensajes, scrollToBottom, pedido.conversacion, auth.user.id]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Pedido #${pedido.numero_pedido}`} />
            <Dialog
                open={messageAction !== null}
                onOpenChange={(open) => {
                    if (!open && !isSavingMessage) setMessageAction(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {messageAction?.remove
                                ? 'Eliminar mensaje'
                                : 'Editar mensaje'}
                        </DialogTitle>
                        <DialogDescription>
                            {messageAction?.remove
                                ? 'El mensaje se quitará de la conversación.'
                                : 'El comprador verá el texto actualizado.'}
                        </DialogDescription>
                    </DialogHeader>
                    {messageAction && !messageAction.remove && (
                        <Textarea
                            aria-label="Mensaje"
                            value={messageAction.content}
                            maxLength={5000}
                            disabled={isSavingMessage}
                            onChange={(event) =>
                                setMessageAction({
                                    ...messageAction,
                                    content: event.target.value,
                                })
                            }
                        />
                    )}
                    {messageActionError && (
                        <p role="alert" className="text-sm text-destructive">
                            {messageActionError}
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            variant="outline"
                            disabled={isSavingMessage}
                            onClick={() => setMessageAction(null)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            variant={
                                messageAction?.remove
                                    ? 'destructive'
                                    : 'default'
                            }
                            disabled={
                                isSavingMessage ||
                                (!messageAction?.remove &&
                                    !messageAction?.content.trim())
                            }
                            onClick={() => void saveMessageAction()}
                        >
                            {messageAction?.remove ? 'Eliminar' : 'Guardar'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div className="@container flex min-w-0 flex-col gap-5 bg-slate-50 px-3 py-4 sm:p-6">
                <div className="flex flex-col gap-4 @min-[58rem]:flex-row @min-[58rem]:items-start @min-[58rem]:justify-between">
                    <div className="flex min-w-0 items-center gap-3">
                        <Button
                            variant="outline"
                            size="icon"
                            asChild
                            className="shrink-0"
                        >
                            <Link href="/pedidos-recibidos">
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </Button>
                        <div className="min-w-0 flex-1">
                            <h1 className="flex flex-wrap items-center gap-2 text-xl font-bold text-gray-900 sm:text-2xl">
                                <span
                                    className="min-w-0 [overflow-wrap:anywhere]"
                                    title={`Pedido #${pedido.numero_pedido}`}
                                >
                                    Pedido #{pedido.numero_pedido}
                                </span>
                                <Badge
                                    className={getEstadoColor(pedido.estado)}
                                >
                                    {pedido.estado.toUpperCase()}
                                </Badge>
                            </h1>
                            <p className="mt-1 flex flex-wrap items-center text-sm text-gray-500">
                                <Clock className="mr-1 h-3 w-3" />{' '}
                                {new Date(pedido.created_at).toLocaleString(
                                    currency.locale,
                                )}
                            </p>
                        </div>
                    </div>

                    <div className="grid min-w-0 grid-cols-1 items-center gap-2 @min-[40rem]:flex @min-[40rem]:flex-wrap">
                        {canUpdateEstado && (
                            <form
                                onSubmit={handleActualizarEstado}
                                className="flex w-full min-w-0 flex-wrap items-center gap-2 rounded-md border bg-white p-1 shadow-sm @min-[40rem]:w-auto"
                            >
                                <Select
                                    value={estadoForm.data.estado}
                                    onValueChange={(val) =>
                                        estadoForm.setData('estado', val)
                                    }
                                    disabled={estadoForm.processing}
                                >
                                    <SelectTrigger className="min-w-0 flex-1 border-none shadow-none focus:ring-0 @min-[40rem]:min-w-40">
                                        <SelectValue placeholder="Estado..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="pendiente">
                                            Pendiente
                                        </SelectItem>
                                        <SelectItem value="confirmado">
                                            Confirmado
                                        </SelectItem>
                                        <SelectItem value="preparando">
                                            En Preparación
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
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={
                                        estadoForm.processing ||
                                        estadoForm.data.estado === pedido.estado
                                    }
                                >
                                    Actualizar
                                </Button>
                                {mostrarPagoRepartidor && (
                                    <div className="w-full space-y-1 rounded-md border p-3">
                                        <label
                                            htmlFor="pago-repartidor-pedido"
                                            className="block text-sm font-medium"
                                        >
                                            Pago al repartidor
                                        </label>
                                        <Input
                                            id="pago-repartidor-pedido"
                                            type="number"
                                            inputMode="numeric"
                                            min={1}
                                            max={99999999}
                                            step={1}
                                            value={
                                                estadoForm.data
                                                    .ganancia_repartidor
                                            }
                                            onChange={(event) =>
                                                estadoForm.setData(
                                                    'ganancia_repartidor',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Importe que recibirá quien acepte el
                                            pedido en el pool.
                                        </p>
                                    </div>
                                )}
                                {estadoForm.errors.ganancia_repartidor && (
                                    <p
                                        role="alert"
                                        className="w-full text-sm text-destructive"
                                    >
                                        {estadoForm.errors.ganancia_repartidor}
                                    </p>
                                )}
                            </form>
                        )}

                        {ventaRegistrada ? (
                            <Badge variant="secondary">Venta registrada</Badge>
                        ) : puedeGenerarVenta && (
                            <Button
                                onClick={handleGenerarVenta}
                                disabled={pedido.estado === 'cancelado' || convirtiendo}
                                className="h-auto min-h-9 w-full whitespace-normal bg-green-600 text-white hover:bg-green-700 @min-[40rem]:w-auto"
                            >
                                <CheckCircle className="mr-2 h-4 w-4" />{' '}
                                Convertir a Venta
                            </Button>
                        )}
                        {reparto?.registrado ? (
                            <Badge variant="secondary">Enviado a reparto</Badge>
                        ) : reparto?.permitido && ['pendiente', 'confirmado', 'preparando'].includes(pedido.estado) && (
                            <RepartoDialog pedido={pedido} config={reparto} />
                        )}
                        {errorVenta && <p role="alert" className="w-full text-sm text-destructive">{errorVenta}</p>}
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 @min-[64rem]:grid-cols-3">
                    {/* Información y Productos */}
                    <div className="min-w-0 space-y-6 @min-[64rem]:col-span-2">
                        <Card className="overflow-hidden">
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base sm:text-lg">
                                    <Package className="h-5 w-5 shrink-0 text-emerald-500" />
                                    Productos Solicitados
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="px-2 sm:px-6">
                                <OrderItems items={pedido.items} />

                                <div className="mt-6 flex w-full flex-col items-end space-y-2 border-t pt-4">
                                    <div className="flex w-full max-w-xs justify-between text-sm text-gray-600 sm:w-48">
                                        <span>Subtotal:</span>
                                        <span>
                                            {formatCurrency(pedido.subtotal)}
                                        </span>
                                    </div>
                                    <div className="flex w-full max-w-xs justify-between text-sm text-gray-600 sm:w-48">
                                        <span>IVA:</span>
                                        <span>
                                            {formatCurrency(pedido.impuesto)}
                                        </span>
                                    </div>
                                    <div className="flex w-full max-w-xs justify-between border-t pt-2 text-lg font-bold text-gray-900 sm:w-48">
                                        <span>Total:</span>
                                        <span>
                                            {formatCurrency(pedido.total)}
                                        </span>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {pedido.notas && (
                            <Card className="border-amber-200 bg-amber-50">
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-sm tracking-wide text-amber-800 uppercase">
                                        Notas del Cliente
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-amber-900 italic">
                                        {pedido.notas}
                                    </p>
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    {/* Cliente y Chat */}
                    <div className="flex h-full flex-col space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center text-lg">
                                    <User className="mr-2 h-5 w-5 text-emerald-500" />{' '}
                                    Datos del Cliente
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div>
                                    <span className="text-xs font-semibold tracking-wider text-gray-500 uppercase">
                                        Nombre
                                    </span>
                                    <div className="mt-1 font-medium text-gray-900">
                                        {pedido.nombre_cliente}{' '}
                                        {pedido.cliente
                                            ? `(@${pedido.cliente.name})`
                                            : ''}
                                    </div>
                                </div>
                                {pedido.telefono_cliente && (
                                    <div>
                                        <span className="text-xs font-semibold tracking-wider text-gray-500 uppercase">
                                            Teléfono
                                        </span>
                                        <div className="mt-1 flex items-center gap-2">
                                            <Phone className="h-4 w-4 text-gray-400" />
                                            <span className="text-gray-900">
                                                {pedido.telefono_cliente}
                                            </span>
                                            {pedido.telefono_cliente && (
                                                <a
                                                    href={`https://wa.me/${pedido.telefono_cliente.replace(/[^0-9]/g, '')}?text=Hola%20${encodeURIComponent(pedido.nombre_cliente)},%20te%20contacto%20desde%20tu%20pedido%20%23${pedido.numero_pedido}%20-%20Estado:%20${pedido.estado}`}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="flex items-center gap-1 rounded-md bg-green-500 px-2 py-1 text-xs font-medium text-white transition-colors hover:bg-green-600"
                                                >
                                                    <MessageCircle className="h-3 w-3" />
                                                </a>
                                            )}
                                        </div>
                                    </div>
                                )}
                                {pedido.direccion_cliente && (
                                    <div>
                                        <span className="text-xs font-semibold tracking-wider text-gray-500 uppercase">
                                            Dirección de Entrega
                                        </span>
                                        <div className="mt-1 flex items-start text-gray-900">
                                            <MapPin className="mt-0.5 mr-2 h-4 w-4 shrink-0 text-gray-400" />
                                            <span className="leading-tight">
                                                {pedido.direccion_cliente}
                                            </span>
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Chat Module */}
                        <Card className="flex min-h-[400px] flex-1 flex-col">
                            <CardHeader className="rounded-t-xl border-b bg-emerald-50 pb-4">
                                <CardTitle className="flex items-center text-lg text-emerald-900">
                                    <MessageSquare className="mr-2 h-5 w-5 text-emerald-600" />{' '}
                                    Comunicación
                                </CardTitle>
                                <CardDescription className="text-emerald-700">
                                    Chatea directamente con el comprador
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex max-h-[400px] flex-1 flex-col overflow-hidden bg-slate-50 p-0">
                                <div className="flex-1 space-y-4 overflow-y-auto p-4">
                                    {mensajes.length === 0 ? (
                                        <div className="flex h-full items-center justify-center text-sm text-gray-400">
                                            No hay mensajes en esta
                                            conversación.
                                        </div>
                                    ) : (
                                        mensajes.map((msg) => {
                                            const isMe =
                                                msg.sender_id === auth.user.id;
                                            const m = msg as Mensaje;
                                            return (
                                                <div
                                                    key={m.id || m._tempId}
                                                    className={`flex flex-col ${isMe ? 'items-end' : 'items-start'}`}
                                                >
                                                    <span className="mb-1 px-1 text-xs text-gray-400">
                                                        {m.sender.name}
                                                    </span>
                                                    <div
                                                        className={`max-w-[85%] rounded-2xl px-4 py-2 text-sm shadow-sm ${
                                                            isMe
                                                                ? 'rounded-br-none bg-emerald-600 text-white'
                                                                : 'rounded-bl-none border border-gray-100 bg-white text-gray-800'
                                                        } ${m._sending ? 'animate-pulse opacity-70' : ''} ${m._error ? 'ring-2 ring-red-400' : ''}`}
                                                    >
                                                        {m.contenido && (
                                                            <p className="whitespace-pre-wrap">
                                                                {m.contenido}
                                                            </p>
                                                        )}

                                                        {isMe && !m._temp && (
                                                            <div className="flex gap-3 pt-1 text-xs">
                                                                <button
                                                                    type="button"
                                                                    className="underline"
                                                                    onClick={() => {
                                                                        setMessageActionError(
                                                                            '',
                                                                        );
                                                                        setMessageAction(
                                                                            {
                                                                                id: m.id,
                                                                                content:
                                                                                    m.contenido,
                                                                                remove: false,
                                                                            },
                                                                        );
                                                                    }}
                                                                >
                                                                    Editar
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    className="underline"
                                                                    onClick={() => {
                                                                        setMessageActionError(
                                                                            '',
                                                                        );
                                                                        setMessageAction(
                                                                            {
                                                                                id: m.id,
                                                                                content:
                                                                                    m.contenido,
                                                                                remove: true,
                                                                            },
                                                                        );
                                                                    }}
                                                                >
                                                                    Eliminar
                                                                </button>
                                                            </div>
                                                        )}

                                                        {m.file_url && (
                                                            <div
                                                                className={`mt-2 ${m.contenido ? 'border-t border-white/20 pt-2' : ''}`}
                                                            >
                                                                {m.is_image ? (
                                                                    <a
                                                                        href={
                                                                            m.file_url
                                                                        }
                                                                        target="_blank"
                                                                        rel="noreferrer"
                                                                        className="block overflow-hidden rounded-lg"
                                                                    >
                                                                        <img
                                                                            src={
                                                                                m.file_url
                                                                            }
                                                                            alt="Adjunto"
                                                                            className="h-auto max-w-full object-cover transition-opacity hover:opacity-90"
                                                                        />
                                                                    </a>
                                                                ) : (
                                                                    <a
                                                                        href={
                                                                            m.file_url
                                                                        }
                                                                        target="_blank"
                                                                        rel="noreferrer"
                                                                        className={`flex items-center gap-2 rounded bg-black/5 p-2 transition-colors hover:bg-black/10 ${isMe ? 'text-white' : 'text-emerald-600'}`}
                                                                    >
                                                                        <FileIcon className="h-4 w-4 shrink-0" />
                                                                        <span className="truncate text-[10px] underline">
                                                                            {
                                                                                m.file_name
                                                                            }
                                                                        </span>
                                                                        <Download className="ml-auto h-3 w-3 shrink-0" />
                                                                    </a>
                                                                )}
                                                            </div>
                                                        )}
                                                        {isMe &&
                                                            !m._temp &&
                                                            !m._error && (
                                                                <div className="mt-1 flex justify-end">
                                                                    <CheckCheck
                                                                        className={`h-3 w-3 ${m.leido ? 'text-emerald-200' : 'opacity-50'}`}
                                                                    />
                                                                </div>
                                                            )}
                                                        {isMe && m._sending && (
                                                            <div className="mt-1 flex justify-end">
                                                                <Clock className="h-3 w-3 animate-spin text-yellow-300" />
                                                            </div>
                                                        )}
                                                        {isMe && m._error && (
                                                            <div className="mt-1 flex justify-end">
                                                                <AlertCircle className="h-3 w-3 text-red-300" />
                                                            </div>
                                                        )}
                                                        {isMe && m._error && (
                                                            <div className="mt-1 flex gap-2">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => {
                                                                        const tempId =
                                                                            m._tempId;
                                                                        if (
                                                                            !tempId
                                                                        )
                                                                            return;
                                                                        setMensajes(
                                                                            (
                                                                                prev,
                                                                            ) =>
                                                                                prev.map(
                                                                                    (
                                                                                        x,
                                                                                    ) =>
                                                                                        (
                                                                                            x as Mensaje
                                                                                        )
                                                                                            ._tempId ===
                                                                                        tempId
                                                                                            ? {
                                                                                                  ...x,
                                                                                                  _sending: true,
                                                                                                  _error: false,
                                                                                              }
                                                                                            : x,
                                                                                ),
                                                                        );
                                                                        submitMessage(
                                                                            m.contenido,
                                                                            null,
                                                                            tempId,
                                                                        );
                                                                    }}
                                                                    className="flex items-center gap-1 text-[10px] text-red-400 hover:text-red-300"
                                                                >
                                                                    <RefreshCw className="h-3 w-3" />
                                                                    Reintentar
                                                                </button>
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })
                                    )}
                                    {isTyping && typingUser && (
                                        <div className="flex w-full justify-start">
                                            <div className="flex items-center gap-2 rounded-2xl rounded-bl-none border border-gray-100 bg-white px-4 py-2 text-xs text-gray-500 shadow-sm">
                                                <span className="flex gap-0.5">
                                                    <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:0ms]" />
                                                    <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:150ms]" />
                                                    <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:300ms]" />
                                                </span>
                                                <span>
                                                    {typingUser} está
                                                    escribiendo...
                                                </span>
                                            </div>
                                        </div>
                                    )}
                                    <div ref={mEndRef} />
                                </div>
                            </CardContent>
                            <CardFooter className="rounded-b-xl border-t bg-white p-3">
                                <form
                                    onSubmit={handleEnviarMensaje}
                                    className="flex w-full flex-col space-y-2"
                                >
                                    {selectedFile && (
                                        <div className="flex items-center justify-between rounded-lg border border-emerald-100 bg-emerald-50 px-3 py-1 text-[10px] text-emerald-700">
                                            <div className="flex items-center gap-2 truncate">
                                                <Paperclip className="h-3 w-3" />
                                                <span className="truncate">
                                                    {selectedFile.name}
                                                </span>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setSelectedFile(null)
                                                }
                                                className="ml-2 text-emerald-400 hover:text-emerald-600"
                                            >
                                                <X className="h-3 w-3" />
                                            </button>
                                        </div>
                                    )}
                                    <div className="flex w-full items-center space-x-2">
                                        <input
                                            type="file"
                                            className="hidden"
                                            ref={fileInputRef}
                                            onChange={handleFileChange}
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="h-8 w-8 shrink-0 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600"
                                            onClick={() =>
                                                fileInputRef.current?.click()
                                            }
                                            disabled={isSending}
                                        >
                                            <Paperclip className="h-4 w-4" />
                                        </Button>
                                        <Input
                                            placeholder="Escribe un mensaje..."
                                            className="h-9 flex-1 text-sm focus-visible:ring-emerald-500"
                                            value={nuevoMensaje}
                                            onChange={(e) => {
                                                setNuevoMensaje(e.target.value);
                                                emitTyping();
                                            }}
                                            disabled={isSending}
                                        />
                                        <Button
                                            type="submit"
                                            size="icon"
                                            className="h-9 w-9 shrink-0 bg-emerald-600 hover:bg-emerald-700"
                                            disabled={
                                                (!nuevoMensaje.trim() &&
                                                    !selectedFile) ||
                                                isSending
                                            }
                                        >
                                            <Send className="h-4 w-4" />
                                        </Button>
                                    </div>
                                </form>
                            </CardFooter>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
