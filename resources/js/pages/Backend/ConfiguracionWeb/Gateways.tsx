import { useForm } from '@inertiajs/react';
import { updateWhatsAppContact } from '@/actions/App/Http/Controllers/Backend/WebSettingController';
import axios from 'axios';
import {
    Loader2,
    Save,
    ChevronDown,
    ChevronRight,
    CreditCard,
    KeyRound,
    Settings2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    show as showGatewaySettings,
    updateServiceSettings,
} from '@/actions/App/Http/Controllers/Backend/GatewaySettingsController';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import OfficialChannels, {
    type TelegramConfig,
    type WhatsAppConfig,
} from './OfficialChannels';

type ServiceSettingField = {
    key: string;
    label: string;
    type: string;
    options: Record<string, string>;
    help?: string | null;
    secret: boolean;
    configured?: boolean | null;
    value?: string | null;
};

type ServiceSettingGroup = {
    label: string;
    description: string;
    fields: Record<string, ServiceSettingField>;
};

type AccordionProps = {
    id: string;
    title: string;
    icon: React.ReactNode;
    children: React.ReactNode;
    expanded: string | null;
    onToggle: (id: string | null) => void;
};

function Accordion({
    id,
    title,
    icon,
    children,
    expanded,
    onToggle,
}: AccordionProps) {
    return (
        <Card className="overflow-hidden">
            <button
                type="button"
                onClick={() => onToggle(expanded === id ? null : id)}
                className="flex w-full items-center justify-between p-6 transition-colors hover:bg-muted/30"
            >
                <div className="flex items-center gap-3">
                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        {icon}
                    </div>
                    <div className="text-left">
                        <CardTitle className="text-lg">{title}</CardTitle>
                    </div>
                </div>
                {expanded === id ? (
                    <ChevronDown className="h-5 w-5 text-muted-foreground" />
                ) : (
                    <ChevronRight className="h-5 w-5 text-muted-foreground" />
                )}
            </button>
            {expanded === id && (
                <div className="border-t px-6 pb-6">{children}</div>
            )}
        </Card>
    );
}

function WhatsAppContact({ url }: { url: string }) {
    const form = useForm({ whatsapp_contact_url: url });
    const contact = form.data.whatsapp_contact_url.trim();
    const valid = /^https:\/\/wa\.me\/[1-9][0-9]{7,14}\/?$/.test(contact);

    return (
        <Card className="min-w-0">
            <CardHeader>
                <CardTitle>WhatsApp de contacto</CardTitle>
                <CardDescription>Se usa en el contacto de la página de inicio y para compartir el resumen de ventas del POS.</CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                <label className="block space-y-1 text-sm">
                    <span>Enlace de WhatsApp</span>
                    <Input type="url" placeholder="https://wa.me/56912345678"
                        aria-invalid={!!form.errors.whatsapp_contact_url} value={form.data.whatsapp_contact_url}
                        onChange={(event) => form.setData('whatsapp_contact_url', event.target.value)} />
                </label>
                {form.errors.whatsapp_contact_url && <p role="alert" className="text-sm text-destructive">{form.errors.whatsapp_contact_url}</p>}
                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    {valid ? (
                        <Button asChild variant="outline">
                            <a href={`${contact}?text=${encodeURIComponent('Mensaje de prueba de RedCliente.')}`} target="_blank" rel="noopener noreferrer">Probar WhatsApp</a>
                        </Button>
                    ) : <Button type="button" variant="outline" disabled>Probar WhatsApp</Button>}
                    <Button type="button" disabled={form.processing} onClick={() => form.patch(updateWhatsAppContact.url(), {
                        preserveScroll: true,
                        onSuccess: () => toast.success('WhatsApp de contacto guardado.'),
                    })}>Guardar WhatsApp</Button>
                </div>
            </CardContent>
        </Card>
    );
}

export default function Gateways({ whatsappContactUrl }: { whatsappContactUrl?: string }) {
    const [loading, setLoading] = useState(true);
    const [autofilling, setAutofilling] = useState(false);
    const [expanded, setExpanded] = useState<string | null>('webpay');

    const [webpay, setWebpay] = useState({
        commerce_code: '',
        api_key: '',
        environment: 'integration',
        is_active: false,
    });
    const [webpaySaving, setWebpaySaving] = useState(false);

    const [paypal, setPaypal] = useState({
        paypal_client_id: '',
        paypal_client_secret: '',
        paypal_mode: 'sandbox',
        paypal_active: false,
        paypal_webhook_id: '',
    });
    const [paypalSaving, setPaypalSaving] = useState(false);

    const [mercadopago, setMercadopago] = useState({
        mercadopago_public_key: '',
        mercadopago_access_token: '',
        mercadopago_mode: 'sandbox',
        mercadopago_active: false,
        mercadopago_webhook_secret: '',
    });
    const [mercadopagoSaving, setMercadopagoSaving] = useState(false);

    const [telegram, setTelegram] = useState<TelegramConfig>({});
    const [whatsapp, setWhatsapp] = useState<WhatsAppConfig>({});
    const [serviceGroups, setServiceGroups] = useState<
        Record<string, ServiceSettingGroup>
    >({});
    const [serviceValues, setServiceValues] = useState<Record<string, string>>(
        {},
    );
    const [serviceSecrets, setServiceSecrets] = useState<
        Record<string, string>
    >({});
    const [serviceSaving, setServiceSaving] = useState(false);

    useEffect(() => {
        axios
            .get(showGatewaySettings.url())
            .then((res) => {
                const d = res.data.data;
                setWebpay((prev) => ({ ...prev, ...d.webpay }));
                setPaypal((prev) => ({ ...prev, ...d.paypal }));
                setMercadopago((prev) => ({ ...prev, ...d.mercadopago }));
                setTelegram(d.telegram ?? {});
                setWhatsapp(d.whatsapp ?? {});
                const groups = (d.system_settings?.groups ?? {}) as Record<
                    string,
                    ServiceSettingGroup
                >;
                const values: Record<string, string> = {};
                const secrets: Record<string, string> = {};

                Object.values(groups).forEach((group) => {
                    Object.entries(group.fields).forEach(([key, field]) => {
                        if (field.secret) {
                            secrets[key] = '';
                        } else {
                            values[key] = field.value ?? '';
                        }
                    });
                });

                setServiceGroups(groups);
                setServiceValues(values);
                setServiceSecrets(secrets);
            })
            .catch(() => {
                toast.error('Error al cargar configuración de gateways');
            })
            .finally(() => setLoading(false));
    }, []);

    const saveWebpay = async () => {
        setWebpaySaving(true);
        try {
            const res = await axios.put(
                '/configuracion-web/gateway-settings/webpay',
                webpay,
            );
            toast.success(res.data.message || 'Configuración guardada');
        } catch (error: any) {
            toast.error(error.response?.data?.message || 'Error al guardar');
        } finally {
            setWebpaySaving(false);
        }
    };

    const savePaypal = async () => {
        setPaypalSaving(true);
        try {
            const res = await axios.put(
                '/configuracion-web/gateway-settings/paypal',
                paypal,
            );
            toast.success(res.data.message || 'Configuración guardada');
        } catch (error: any) {
            toast.error(error.response?.data?.message || 'Error al guardar');
        } finally {
            setPaypalSaving(false);
        }
    };

    const saveMercadopago = async () => {
        setMercadopagoSaving(true);
        try {
            const res = await axios.put(
                '/configuracion-web/gateway-settings/mercadopago',
                mercadopago,
            );
            toast.success(res.data.message || 'Configuración guardada');
        } catch (error: any) {
            toast.error(error.response?.data?.message || 'Error al guardar');
        } finally {
            setMercadopagoSaving(false);
        }
    };

    const saveServiceSettings = async () => {
        setServiceSaving(true);
        try {
            const res = await axios.put(updateServiceSettings.url(), {
                values: serviceValues,
                secrets: serviceSecrets,
            });
            toast.success(res.data.message || 'Configuración guardada');
            setServiceSecrets(
                Object.fromEntries(
                    Object.keys(serviceSecrets).map((key) => [key, '']),
                ),
            );
            setServiceGroups((previous) =>
                Object.fromEntries(
                    Object.entries(previous).map(([groupId, group]) => [
                        groupId,
                        {
                            ...group,
                            fields: Object.fromEntries(
                                Object.entries(group.fields).map(
                                    ([key, field]) => [
                                        key,
                                        field.secret &&
                                        serviceSecrets[key]?.trim()
                                            ? { ...field, configured: true }
                                            : field,
                                    ],
                                ),
                            ),
                        },
                    ]),
                ),
            );
        } catch (error: any) {
            toast.error(error.response?.data?.message || 'Error al guardar');
        } finally {
            setServiceSaving(false);
        }
    };

    const autofillFromIntegrations = async () => {
        setAutofilling(true);
        try {
            const res = await axios.get(
                '/api/v1/tenant-credentials/autocomplete',
            );
            const data = res.data?.data ?? {};

            if (data.webpay) {
                setWebpay((prev) => ({
                    ...prev,
                    commerce_code:
                        data.webpay.commerce_code || prev.commerce_code,
                    api_key: data.webpay.api_key || prev.api_key,
                    environment: data.webpay.environment || prev.environment,
                }));
            }
            if (data.paypal) {
                setPaypal((prev) => ({
                    ...prev,
                    paypal_client_id:
                        data.paypal.paypal_client_id || prev.paypal_client_id,
                    paypal_client_secret:
                        data.paypal.paypal_client_secret ||
                        prev.paypal_client_secret,
                    paypal_mode: data.paypal.paypal_mode || prev.paypal_mode,
                }));
            }
            if (data.mercadopago) {
                setMercadopago((prev) => ({
                    ...prev,
                    mercadopago_public_key:
                        data.mercadopago.mercadopago_public_key ||
                        prev.mercadopago_public_key,
                    mercadopago_access_token:
                        data.mercadopago.mercadopago_access_token ||
                        prev.mercadopago_access_token,
                    mercadopago_mode:
                        data.mercadopago.mercadopago_mode ||
                        prev.mercadopago_mode,
                }));
            }

            toast.success('Credenciales cargadas desde Conexiones API.');
        } catch (error: any) {
            if (error.response?.status === 403) {
                toast.error(
                    'No tienes permiso para acceder a las integraciones API.',
                );
            } else {
                toast.error(
                    'No se pudieron cargar las credenciales desde Conexiones API.',
                );
            }
        } finally {
            setAutofilling(false);
        }
    };

    if (loading) {
        return (
            <div className="flex items-center justify-center py-12">
                <Loader2 className="h-8 w-8 animate-spin text-muted-foreground" />
            </div>
        );
    }

    return (
        <div className="min-w-0 space-y-5">
            {whatsappContactUrl !== undefined && <WhatsAppContact url={whatsappContactUrl} />}
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground">
                    Configuración global de pasarelas de pago de la plataforma.
                </p>
                <Button
                    variant="outline"
                    onClick={autofillFromIntegrations}
                    disabled={autofilling}
                    className="gap-2"
                >
                    {autofilling ? (
                        <Loader2 className="h-4 w-4 animate-spin" />
                    ) : (
                        <KeyRound className="h-4 w-4" />
                    )}
                    Usar mis Conexiones API
                </Button>
            </div>
            {/* Webpay */}
            <Accordion
                id="webpay"
                title="Webpay Plus (Transbank)"
                icon={<CreditCard className="h-5 w-5" />}
                expanded={expanded}
                onToggle={setExpanded}
            >
                <div className="space-y-4 pt-4">
                    <div className="flex items-center gap-2">
                        <Switch
                            checked={webpay.is_active}
                            onCheckedChange={(v) =>
                                setWebpay((prev) => ({ ...prev, is_active: v }))
                            }
                            id="webpay_active"
                        />
                        <Label htmlFor="webpay_active">Activado</Label>
                    </div>
                    <div className="flex items-center gap-4">
                        <Label>Ambiente</Label>
                        <Select
                            value={webpay.environment}
                            onValueChange={(v) =>
                                setWebpay((prev) => ({
                                    ...prev,
                                    environment: v,
                                }))
                            }
                        >
                            <SelectTrigger className="w-[180px]">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="integration">
                                    Sandbox / Integración
                                </SelectItem>
                                <SelectItem value="production">
                                    Producción
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <span
                            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ${webpay.environment === 'production' ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400'}`}
                        >
                            {webpay.environment === 'production'
                                ? 'Producción'
                                : 'Sandbox'}
                        </span>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-2">
                            <Label>Commerce Code</Label>
                            <Input
                                value={webpay.commerce_code}
                                onChange={(e) =>
                                    setWebpay((prev) => ({
                                        ...prev,
                                        commerce_code: e.target.value,
                                    }))
                                }
                                placeholder="597055555532"
                            />
                        </div>
                        <div className="space-y-2">
                            <Label>API Key</Label>
                            <Input
                                type="password"
                                value={webpay.api_key}
                                onChange={(e) =>
                                    setWebpay((prev) => ({
                                        ...prev,
                                        api_key: e.target.value,
                                    }))
                                }
                                placeholder={
                                    webpay.api_key
                                        ? '••••••••••••••••'
                                        : 'Ingresa API Key'
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Se almacena cifrada. Dejar vacío para mantener
                                la existente.
                            </p>
                        </div>
                    </div>
                    <Button
                        onClick={saveWebpay}
                        disabled={webpaySaving}
                        className="gap-2"
                    >
                        {webpaySaving ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                            <Save className="h-4 w-4" />
                        )}
                        Guardar Configuración Webpay
                    </Button>
                </div>
            </Accordion>

            {/* PayPal */}
            <Accordion
                id="paypal"
                title="PayPal"
                icon={<span className="text-lg">💳</span>}
                expanded={expanded}
                onToggle={setExpanded}
            >
                <div className="space-y-4 pt-4">
                    <div className="flex items-center gap-2">
                        <Switch
                            checked={paypal.paypal_active}
                            onCheckedChange={(v) =>
                                setPaypal((prev) => ({
                                    ...prev,
                                    paypal_active: v,
                                }))
                            }
                            id="paypal_active"
                        />
                        <Label htmlFor="paypal_active">Activado</Label>
                    </div>
                    <div className="flex items-center gap-4">
                        <Label>Ambiente</Label>
                        <Select
                            value={paypal.paypal_mode}
                            onValueChange={(v) =>
                                setPaypal((prev) => ({
                                    ...prev,
                                    paypal_mode: v,
                                }))
                            }
                        >
                            <SelectTrigger className="w-[180px]">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="sandbox">Sandbox</SelectItem>
                                <SelectItem value="live">
                                    Producción (Live)
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <span
                            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ${paypal.paypal_mode === 'live' ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400'}`}
                        >
                            {paypal.paypal_mode === 'live'
                                ? 'Producción'
                                : 'Sandbox'}
                        </span>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-2">
                            <Label>Client ID</Label>
                            <Input
                                value={paypal.paypal_client_id}
                                onChange={(e) =>
                                    setPaypal((prev) => ({
                                        ...prev,
                                        paypal_client_id: e.target.value,
                                    }))
                                }
                                placeholder="AeBxP8Dq..."
                            />
                        </div>
                        <div className="space-y-2">
                            <Label>Client Secret</Label>
                            <Input
                                type="password"
                                value={paypal.paypal_client_secret}
                                onChange={(e) =>
                                    setPaypal((prev) => ({
                                        ...prev,
                                        paypal_client_secret: e.target.value,
                                    }))
                                }
                                placeholder={
                                    paypal.paypal_client_secret
                                        ? '••••••••••••••••'
                                        : 'Ingresa Client Secret'
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Se almacena cifrado. Dejar vacío para mantener
                                el existente.
                            </p>
                        </div>
                    </div>
                    <div className="space-y-2">
                        <Label>Webhook ID</Label>
                        <Input
                            type="password"
                            value={paypal.paypal_webhook_id}
                            onChange={(e) =>
                                setPaypal((prev) => ({
                                    ...prev,
                                    paypal_webhook_id: e.target.value,
                                }))
                            }
                            placeholder={
                                paypal.paypal_webhook_id
                                    ? '••••••••••••••••'
                                    : 'Webhook ID'
                            }
                        />
                    </div>
                    <Button
                        onClick={savePaypal}
                        disabled={paypalSaving}
                        className="gap-2"
                    >
                        {paypalSaving ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                            <Save className="h-4 w-4" />
                        )}
                        Guardar Configuración PayPal
                    </Button>
                </div>
            </Accordion>

            {/* MercadoPago */}
            <Accordion
                id="mercadopago"
                title="MercadoPago"
                icon={<span className="text-lg">🟡</span>}
                expanded={expanded}
                onToggle={setExpanded}
            >
                <div className="space-y-4 pt-4">
                    <div className="flex items-center gap-2">
                        <Switch
                            checked={mercadopago.mercadopago_active}
                            onCheckedChange={(v) =>
                                setMercadopago((prev) => ({
                                    ...prev,
                                    mercadopago_active: v,
                                }))
                            }
                            id="mp_active"
                        />
                        <Label htmlFor="mp_active">Activado</Label>
                    </div>
                    <div className="flex items-center gap-4">
                        <Label>Ambiente</Label>
                        <Select
                            value={mercadopago.mercadopago_mode}
                            onValueChange={(v) =>
                                setMercadopago((prev) => ({
                                    ...prev,
                                    mercadopago_mode: v,
                                }))
                            }
                        >
                            <SelectTrigger className="w-[180px]">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="sandbox">Sandbox</SelectItem>
                                <SelectItem value="production">
                                    Producción
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <span
                            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ${mercadopago.mercadopago_mode === 'production' ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400'}`}
                        >
                            {mercadopago.mercadopago_mode === 'production'
                                ? 'Producción'
                                : 'Sandbox'}
                        </span>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-2">
                            <Label>Public Key</Label>
                            <Input
                                value={mercadopago.mercadopago_public_key}
                                onChange={(e) =>
                                    setMercadopago((prev) => ({
                                        ...prev,
                                        mercadopago_public_key: e.target.value,
                                    }))
                                }
                                placeholder="APP_USU-xxxx"
                            />
                        </div>
                        <div className="space-y-2">
                            <Label>Access Token</Label>
                            <Input
                                type="password"
                                value={mercadopago.mercadopago_access_token}
                                onChange={(e) =>
                                    setMercadopago((prev) => ({
                                        ...prev,
                                        mercadopago_access_token:
                                            e.target.value,
                                    }))
                                }
                                placeholder={
                                    mercadopago.mercadopago_access_token
                                        ? '••••••••••••••••'
                                        : 'Ingresa Access Token'
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Se almacena cifrado. Dejar vacío para mantener
                                el existente.
                            </p>
                        </div>
                    </div>
                    <div className="space-y-2">
                        <Label>Webhook Secret</Label>
                        <Input
                            type="password"
                            value={mercadopago.mercadopago_webhook_secret}
                            onChange={(e) =>
                                setMercadopago((prev) => ({
                                    ...prev,
                                    mercadopago_webhook_secret: e.target.value,
                                }))
                            }
                            placeholder={
                                mercadopago.mercadopago_webhook_secret
                                    ? '••••••••••••••••'
                                    : 'Webhook Secret'
                            }
                        />
                    </div>
                    <Button
                        onClick={saveMercadopago}
                        disabled={mercadopagoSaving}
                        className="gap-2"
                    >
                        {mercadopagoSaving ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                            <Save className="h-4 w-4" />
                        )}
                        Guardar Configuración MercadoPago
                    </Button>
                </div>
            </Accordion>

            <Accordion
                id="service-settings"
                title="Servicios y credenciales"
                icon={<Settings2 className="h-5 w-5" />}
                expanded={expanded}
                onToggle={setExpanded}
            >
                <div className="space-y-6 pt-4">
                    <p className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-300">
                        Los secretos se guardan cifrados. Recarga la página
                        después de cambiar valores que usa el navegador. Los
                        cambios del servidor Reverb requieren reiniciar su
                        proceso.
                    </p>

                    {Object.entries(serviceGroups).map(([groupId, group]) => (
                        <section
                            key={groupId}
                            className="space-y-4 rounded-xl border p-4"
                        >
                            <div>
                                <h3 className="font-semibold">{group.label}</h3>
                                {group.description && (
                                    <p className="text-sm text-muted-foreground">
                                        {group.description}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-4 md:grid-cols-2">
                                {Object.entries(group.fields).map(
                                    ([key, field]) => (
                                        <div key={key} className="space-y-2">
                                            <div className="flex items-center gap-2">
                                                <Label
                                                    htmlFor={`setting-${key}`}
                                                >
                                                    {field.label}
                                                </Label>
                                                {field.secret &&
                                                    field.configured && (
                                                        <span className="text-xs text-emerald-600 dark:text-emerald-400">
                                                            Configurado
                                                        </span>
                                                    )}
                                            </div>
                                            {field.type === 'select' ? (
                                                <Select
                                                    value={
                                                        serviceValues[key] ?? ''
                                                    }
                                                    onValueChange={(value) =>
                                                        setServiceValues(
                                                            (previous) => ({
                                                                ...previous,
                                                                [key]: value,
                                                            }),
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id={`setting-${key}`}
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {Object.entries(
                                                            field.options,
                                                        ).map(
                                                            ([
                                                                value,
                                                                label,
                                                            ]) => (
                                                                <SelectItem
                                                                    key={value}
                                                                    value={
                                                                        value
                                                                    }
                                                                >
                                                                    {label}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            ) : (
                                                <Input
                                                    id={`setting-${key}`}
                                                    type={
                                                        field.secret
                                                            ? 'password'
                                                            : field.type ===
                                                                'number'
                                                              ? 'number'
                                                              : field.type ===
                                                                  'url'
                                                                ? 'url'
                                                                : 'text'
                                                    }
                                                    value={
                                                        field.secret
                                                            ? (serviceSecrets[
                                                                  key
                                                              ] ?? '')
                                                            : (serviceValues[
                                                                  key
                                                              ] ?? '')
                                                    }
                                                    autoComplete={
                                                        field.secret
                                                            ? 'new-password'
                                                            : undefined
                                                    }
                                                    placeholder={
                                                        field.secret
                                                            ? field.configured
                                                                ? '•••••••• (guardado)'
                                                                : 'Sin configurar'
                                                            : undefined
                                                    }
                                                    onChange={(event) => {
                                                        const setter =
                                                            field.secret
                                                                ? setServiceSecrets
                                                                : setServiceValues;
                                                        setter((previous) => ({
                                                            ...previous,
                                                            [key]: event.target
                                                                .value,
                                                        }));
                                                    }}
                                                />
                                            )}
                                            {field.help && (
                                                <p className="text-xs text-muted-foreground">
                                                    {field.help}
                                                </p>
                                            )}
                                            {field.secret && (
                                                <p className="text-xs text-muted-foreground">
                                                    Deja el campo vacío para
                                                    conservar el valor actual.
                                                </p>
                                            )}
                                        </div>
                                    ),
                                )}
                            </div>
                        </section>
                    ))}

                    <Button
                        onClick={saveServiceSettings}
                        disabled={serviceSaving}
                        className="gap-2"
                    >
                        {serviceSaving ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                            <Save className="h-4 w-4" />
                        )}
                        Guardar servicios y credenciales
                    </Button>
                </div>
            </Accordion>

            {whatsappContactUrl !== undefined && <OfficialChannels
                telegram={telegram}
                whatsapp={whatsapp}
                onUpdated={(channel, data) => {
                    if (channel === 'telegram') {
                        setTelegram((previous) => ({
                            ...previous,
                            ...data,
                        }));
                    } else {
                        setWhatsapp((previous) => ({
                            ...previous,
                            ...data,
                        }));
                    }
                }}
            />}
        </div>
    );
}
