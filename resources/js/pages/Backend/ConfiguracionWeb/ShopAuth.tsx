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

export default function ShopAuth({ settings, providers, bootstrap }: {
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
            </main>
        </AppLayout>
    );
}
