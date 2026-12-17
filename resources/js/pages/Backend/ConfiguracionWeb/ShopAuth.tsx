import { Head, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

const path = '/configuracion-web/login-y-apk';
const endpoint = '/api/app/config';
const providerNames = ['google', 'facebook'] as const;
type Provider = typeof providerNames[number];
type Value = string | number | boolean | string[] | null;
type Check = Record<Provider, { enabled: boolean; complete: boolean; callback_matches: boolean }>;

type ApkBranding = Record<'drivers' | 'eats' | 'erp', {
    name: string;
    icon_url: string | null;
    footer: string | null;
}>;

function ApkIdentity({ app, value }: { app: keyof ApkBranding; value: ApkBranding[keyof ApkBranding] }) {
    const form = useForm({ app, name: value.name, footer: value.footer ?? '', icon: null as File | null });
    const title = { drivers: 'Repartidores', eats: 'Tienda / Eats', erp: 'ERP' }[app];

    return (
        <form className="space-y-3 rounded-xl border bg-card p-4" onSubmit={(event) => {
            event.preventDefault();
            form.post(path + '/identidad', { preserveScroll: true });
        }}>
            <h3 className="font-semibold">{title}</h3>
            <label className="block space-y-1 text-sm">
                <span>Nombre visible en Android</span>
                <Input maxLength={32} required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                {form.errors.name && <span className="text-destructive">{form.errors.name}</span>}
            </label>
            {value.icon_url && <img src={value.icon_url} width={64} height={64} alt={'Icono de ' + title} />}
            <label className="block space-y-1 text-sm">
                <span>Icono cuadrado PNG o JPG, desde 192 × 192 px</span>
                <Input type="file" accept="image/png,image/jpeg" onChange={(event) => form.setData('icon', event.target.files?.[0] ?? null)} />
                {form.errors.icon && <span className="text-destructive">{form.errors.icon}</span>}
            </label>
            {app === 'drivers' && <label className="block space-y-1 text-sm">
                <span>Texto debajo de Cerrar sesión</span>
                <Input maxLength={160} value={form.data.footer} onChange={(event) => form.setData('footer', event.target.value)} />
                {form.errors.footer && <span className="text-destructive">{form.errors.footer}</span>}
            </label>}
            <Button disabled={form.processing}>Guardar identidad</Button>
            {form.recentlySuccessful && <p role="status" className="text-sm">Identidad guardada.</p>}
        </form>
    );
}

type TelegramLogin = { bot_name: string; has_token: boolean; redirect_uri: string };

function TelegramLoginCard({ value }: { value: TelegramLogin }) {
    const form = useForm({ bot_name: value.bot_name, bot_token: '', redirect_uri: value.redirect_uri });
    const [status, setStatus] = useState('');
    const [busy, setBusy] = useState(false);
    const [hasToken, setHasToken] = useState(value.has_token);
    const url = path + '/telegram';

    async function telegramAction(action: 'probar' | 'desvincular') {
        if (action === 'desvincular' && !window.confirm('¿Desvincular el bot y desactivar el inicio de sesión con Telegram?')) return;
        setBusy(true);
        setStatus('');
        try {
            const { data } = await axios.post(url + '/' + action, action === 'probar' ? {
                bot_token: form.data.bot_token || null,
                bot_username: form.data.bot_name,
            } : {});
            if (data.success && action === 'desvincular') {
                form.setData({ bot_name: '', bot_token: '', redirect_uri: '' });
                form.clearErrors();
                setHasToken(false);
            }
            const webhook = data.webhook_status === 'different' ? ' El bot tiene un webhook configurado.'
                : data.webhook_status === 'missing' ? ' El bot no tiene webhook registrado.'
                : data.webhook_status === 'unknown' ? ' No se pudo consultar el webhook.' : '';
            setStatus(data.message + webhook);
        } catch (error) {
            setStatus(axios.isAxiosError(error) ? error.response?.data?.message || 'No se pudo completar la acción.' : 'No se pudo completar la acción.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <form className="min-w-0 space-y-4 rounded-xl border bg-card p-4" onSubmit={(event) => {
            event.preventDefault();
            setStatus('');
            form.put(url, {
                preserveScroll: true,
                onSuccess: () => {
                    form.setData('bot_token', '');
                    setHasToken(true);
                    setStatus('Telegram Login guardado.');
                },
            });
        }}>
            <div>
                <h2 className="text-lg font-semibold">✈️ Telegram Login</h2>
                <p className="text-sm text-muted-foreground">Credenciales del bot para el inicio de sesión con Telegram. Crea el bot en @BotFather y ejecuta <code>/setdomain</code> con el dominio de la app (requiere HTTPS).</p>
            </div>
            <div className="grid min-w-0 gap-3 sm:grid-cols-2">
                <label className="min-w-0 space-y-1 text-sm">
                    <span>Bot Username</span>
                    <Input required value={form.data.bot_name} onChange={(event) => form.setData('bot_name', event.target.value)} />
                    {form.errors.bot_name && <span role="alert" className="text-destructive">{form.errors.bot_name}</span>}
                </label>
                <label className="min-w-0 space-y-1 text-sm">
                    <span>Bot Token</span>
                    <Input type="password" autoComplete="new-password" required={!hasToken}
                        placeholder={hasToken ? 'Deja vacío para conservar el token' : 'Token de BotFather'}
                        value={form.data.bot_token} onChange={(event) => form.setData('bot_token', event.target.value)} />
                    {form.errors.bot_token && <span role="alert" className="text-destructive">{form.errors.bot_token}</span>}
                </label>
                <label className="min-w-0 space-y-1 text-sm sm:col-span-2">
                    <span>Redirect URI</span>
                    <Input type="url" required value={form.data.redirect_uri} placeholder="https://tu-dominio.cl/auth/telegram/callback"
                        onChange={(event) => form.setData('redirect_uri', event.target.value)} />
                    {form.errors.redirect_uri && <span role="alert" className="text-destructive">{form.errors.redirect_uri}</span>}
                </label>
            </div>
            <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                <Button type="button" variant="outline" disabled={busy || form.processing || (!hasToken && !form.data.bot_token)}
                    onClick={() => telegramAction('probar')}>Probar Conexión</Button>
                <Button type="submit" disabled={busy || form.processing}>Guardar Cambios</Button>
                <Button type="button" variant="destructive" disabled={busy || form.processing || !hasToken}
                    onClick={() => telegramAction('desvincular')}>Desvincular Bot</Button>
            </div>
            {status && <p role="status" className="break-words text-sm">{status}</p>}
        </form>
    );
}

export default function ShopAuth({ settings, providers, bootstrap, branding, telegramLogin }: {
    telegramLogin: TelegramLogin;
    branding: ApkBranding;
    settings: Record<string, Value>;
    providers: Record<Provider, { hasSecret: boolean; callback: string }>;
    bootstrap: Record<string, unknown>;
}) {
    const form = useForm<Record<string, Value>>({
        ...settings,
        google_client_secret: '',
        facebook_client_secret: '',
    });
    const [tab, setTab] = useState<'web' | 'mobile' | 'bootstrap'>('web');
    const [revealed, setRevealed] = useState<Partial<Record<Provider, boolean>>>({});
    const [status, setStatus] = useState('');
    const [checking, setChecking] = useState(false);

    function save(event: FormEvent) {
        event.preventDefault();
        setStatus('');
        form.put(path, {
            preserveScroll: true,
            onSuccess: () => {
                form.setData((current) => ({ ...current, google_client_secret: '', facebook_client_secret: '' }));
                form.setDefaults('google_client_secret', '');
                form.setDefaults('facebook_client_secret', '');
                setRevealed({});
                setStatus('Configuración guardada.');
            },
            onError: (errors) => setStatus(Object.values(errors).join(' ')),
        });
    }

    function field(key: string, label: string, type = 'text', placeholder?: string) {
        const value = form.data[key];
        return (
            <label className="block space-y-1 text-sm">
                <span>{label}</span>
                <Input type={type} autoComplete={type === 'password' || key.endsWith('_secret') ? 'new-password' : undefined}
                    value={value == null ? '' : String(value)} placeholder={placeholder}
                    onChange={(event) => form.setData(key, type === 'number' ? Number(event.target.value) : event.target.value)}
                />
                {form.errors[key] && <span className="text-destructive">{form.errors[key]}</span>}
            </label>
        );
    }

    function flag(key: string, label: string) {
        return (
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={form.data[key] === true}
                    onChange={(event) => form.setData(key, event.target.checked)} />
                {label}
            </label>
        );
    }

    async function copy(url: string) {
        try {
            await navigator.clipboard.writeText(url);
            setStatus('URL copiada.');
        } catch {
            setStatus('Selecciona y copia la URL.');
        }
    }

    async function check() {
        setChecking(true);
        try {
            const { data } = await axios.get<Check>(path + '/validar');
            setStatus(providerNames.map((provider) => {
                const result = data[provider];
                return provider + ' · ' + (result.complete && result.callback_matches
                    ? 'configuración guardada completa'
                    : 'revisa las credenciales o el callback')
                    + (result.enabled ? '' : ' (desactivado)');
            }).join(' / '));
        } catch {
            setStatus('No se pudo validar la configuración guardada.');
        } finally {
            setChecking(false);
        }
    }

    return (
        <AppLayout breadcrumbs={[{ title: 'Login y APK', href: path }]}>
            <Head title="Login y APK" />
            <main className="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-6">
                <h1 className="text-2xl font-bold">Login y APK</h1>
                <div className="flex flex-wrap gap-2" aria-label="Secciones">
                    {([['web', 'Login web y social'], ['mobile', 'Configuración móvil'], ['bootstrap', 'Bootstrap del APK']] as const).map(([key, label]) => (
                        <Button key={key} type="button" aria-pressed={tab === key}
                            variant={tab === key ? 'default' : 'outline'} onClick={() => setTab(key)}>
                            {label}
                        </Button>
                    ))}
                </div>
                {tab === 'mobile' && <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Identidad de las APK</h2>
                    <p className="text-sm">El nombre y el icono del iniciador se aplican al compilar y distribuir una actualización de la APK.</p>
                    <div className="grid gap-4 md:grid-cols-3">
                        {(['drivers', 'eats', 'erp'] as const).map((app) => (
                            <ApkIdentity key={app} app={app} value={branding[app]} />
                        ))}
                    </div>
                </section>}
                <form onSubmit={save} className="space-y-4">
                    {tab === 'web' && <>
                        <div className="grid gap-4 md:grid-cols-2">
                            {providerNames.map((provider) => (
                                <section key={provider} className="space-y-3 rounded-xl border bg-card p-4">
                                    <h2 className="text-lg font-semibold">{provider === 'google' ? 'Google' : 'Facebook'}</h2>
                                    {flag(provider + '_enabled', 'Habilitar proveedor')}
                                    {field(provider + '_client_id', provider === 'google' ? 'Client ID' : 'App ID')}
                                    {field(provider + '_client_secret', 'Secreto', revealed[provider] ? 'text' : 'password',
                                        providers[provider].hasSecret ? '•••••••• · deja vacío para conservarlo' : 'Ingresa un secreto')}
                                    <Button type="button" variant="outline" size="sm"
                                        onClick={() => setRevealed({ ...revealed, [provider]: !revealed[provider] })}>
                                        {revealed[provider] ? 'Ocultar secreto nuevo' : 'Ver secreto nuevo'}
                                    </Button>
                                    {field(provider + '_redirect_uri', 'URI de retorno web')}
                                    <div className="flex flex-wrap items-center gap-2">
                                        <code className="break-all text-xs">{providers[provider].callback}</code>
                                        <Button type="button" variant="outline" size="sm" onClick={() => copy(providers[provider].callback)}>
                                            Copiar callback
                                        </Button>
                                    </div>
                                </section>
                            ))}
                        </div>
                        {flag('registration_open', 'Permitir registro de nuevas cuentas')}
                        <Button type="button" variant="outline" onClick={check} disabled={checking}>
                            Validar configuración guardada
                        </Button>
                    </>}
                    {tab === 'mobile' && <>
                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:grid-cols-2">
                            <h2 className="text-lg font-semibold md:col-span-2">Autenticación y retorno</h2>
                            <label className="block space-y-1 text-sm">
                                <span>Modo de autenticación</span>
                                <Input value="OAuth web con retorno a la app" readOnly />
                            </label>
                            {field('mobile_callback_uri', 'URI de retorno admitida por el APK')}
                            <label className="flex items-center gap-2 text-sm md:col-span-2">
                                <input type="checkbox" checked={(form.data.mobile_redirect_allowlist as string[]).includes('cl.redcliente.shop://auth')}
                                    onChange={(event) => form.setData('mobile_redirect_allowlist', event.target.checked ? ['cl.redcliente.shop://auth'] : [])} />
                                Autorizar cl.redcliente.shop://auth
                            </label>
                            {flag('mobile_social_enabled', 'Habilitar login social móvil')}
                            {field('mobile_token_minutes', 'Vigencia del token (minutos)', 'number')}
                            {field('google_sha1_debug', 'SHA-1 de Google (debug)')}
                            {field('google_sha1_release', 'SHA-1 de Google (release)')}
                            {field('facebook_key_hash_debug', 'Key Hash de Facebook (debug)')}
                            {field('facebook_key_hash_release', 'Key Hash de Facebook (release)')}
                        </section>
                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:grid-cols-2">
                            <h2 className="text-lg font-semibold md:col-span-2">Operación del APK</h2>
                            {field('min_app_version', 'Versión mínima')}
                            {field('latest_app_version', 'Versión recomendada')}
                            {field('apk_update_url', 'URL de actualización', 'url')}
                            {field('maintenance_message', 'Mensaje de mantenimiento')}
                            {field('request_timeout_seconds', 'Tiempo límite (segundos)', 'number')}
                            {field('request_retries', 'Reintentos de lectura', 'number')}
                            {flag('maintenance_enabled', 'Modo mantenimiento')}
                            {flag('scanner_enabled', 'Flag de escáner')}
                            {flag('push_enabled', 'Flag de notificaciones push')}
                        </section>
                    </>}
                    {tab === 'bootstrap' && (
                        <section className="space-y-3 rounded-xl border bg-card p-4">
                            <Button type="button" variant="outline" onClick={() => copy(new URL(endpoint, window.location.origin).toString())}>
                                Copiar GET /api/app/config
                            </Button>
                            <pre className="overflow-auto rounded-lg bg-muted p-4 text-xs">{JSON.stringify(bootstrap, null, 2)}</pre>
                        </section>
                    )}
                    {tab !== 'bootstrap' && <Button type="submit" disabled={form.processing}>Guardar cambios</Button>}
                    {status && <p role="status" className="text-sm">{status}</p>}
                </form>
                {tab === 'web' && <TelegramLoginCard value={telegramLogin} />}
            </main>
        </AppLayout>
    );
}
