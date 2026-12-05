import { Head } from '@inertiajs/react';
import {
    CheckCircle2,
    CreditCard,
    Loader2,
    Plug,
    Save,
    ShoppingCart,
    Trash2,
    XCircle,
    Zap,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { index, save, test } from '@/routes/integraciones-api';
import type { BreadcrumbItem } from '@/types';
import {
    PROVIDERS,
    type ProviderCategory,
    type ProviderDefinition,
} from './providers';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Conexiones API', href: index.url() },
];

interface IntegrationData {
    id?: number;
    provider: string;
    display_name: string | null;
    category: string;
    environment: string | null;
    is_active: boolean;
    credentials: Record<string, string | null>;
    last_tested_at: string | null;
    last_tested_status: 'ok' | 'error' | null;
    last_tested_message: string | null;
}

interface PageProps {
    integraciones: IntegrationData[];
}

interface ProviderForm {
    displayName: string;
    fields: Record<string, string | null>;
    environment: string;
    is_active: boolean;
}

interface TestResult {
    status: 'ok' | 'error';
    message: string;
    at: string;
}

const CATEGORY_TABS: { value: ProviderCategory; label: string }[] = [
    { value: 'payment', label: 'Pasarelas de pago' },
    { value: 'bots', label: 'Automatización y bots' },
    { value: 'ecommerce', label: 'E-commerce' },
];

const CATEGORY_ICONS: Record<
    ProviderCategory,
    React.ComponentType<{ className?: string }>
> = {
    payment: CreditCard,
    bots: Zap,
    ecommerce: ShoppingCart,
};

function getCsrfToken(): string {
    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

function buildForms(
    integraciones: IntegrationData[],
): Record<string, ProviderForm> {
    const next: Record<string, ProviderForm> = {};

    for (const definition of PROVIDERS) {
        const saved = integraciones.find(
            (integration) => integration.provider === definition.id,
        );

        next[definition.id] = {
            displayName: saved?.display_name ?? '',
            fields: saved?.credentials ?? {},
            environment:
                saved?.environment ?? definition.environments?.[0]?.value ?? '',
            is_active: saved?.is_active ?? false,
        };
    }

    return next;
}

export default function Index({ integraciones }: PageProps) {
    const [forms, setForms] = useState<Record<string, ProviderForm>>(() =>
        buildForms(integraciones),
    );
    const [prevIntegraciones, setPrevIntegraciones] = useState(integraciones);
    const [savedIntegrations, setSavedIntegrations] = useState(integraciones);
    const [category, setCategory] = useState<ProviderCategory>('payment');
    const [selectedProviders, setSelectedProviders] = useState<
        Partial<Record<ProviderCategory, string>>
    >({});
    const [saving, setSaving] = useState<Record<string, boolean>>({});
    const [testing, setTesting] = useState<Record<string, boolean>>({});
    const [testResults, setTestResults] = useState<Record<string, TestResult>>(
        {},
    );

    if (integraciones !== prevIntegraciones) {
        setPrevIntegraciones(integraciones);
        setSavedIntegrations(integraciones);
        setForms(buildForms(integraciones));
    }

    const savedByProvider = new Map(
        savedIntegrations.map((integration) => [
            integration.provider,
            integration,
        ]),
    );
    const savedProviders = PROVIDERS.filter(({ id }) =>
        savedByProvider.has(id),
    );

    const selectProvider = (provider: string) => {
        const definition = PROVIDERS.find(({ id }) => id === provider);

        if (definition) {
            setCategory(definition.category);
            setSelectedProviders((previous) => ({
                ...previous,
                [definition.category]: provider,
            }));
        }
    };

    const updateField = (
        provider: string,
        key: string,
        value: string,
    ): void => {
        setForms((prev) => ({
            ...prev,
            [provider]: {
                ...prev[provider],
                fields: { ...prev[provider].fields, [key]: value },
            },
        }));
    };

    const updateEnvironment = (provider: string, value: string): void => {
        setForms((prev) => ({
            ...prev,
            [provider]: { ...prev[provider], environment: value },
        }));
    };

    const toggleActive = (provider: string, checked: boolean): void => {
        setForms((prev) => ({
            ...prev,
            [provider]: { ...prev[provider], is_active: checked },
        }));
    };

    const saveIntegration = async (
        definition: ProviderDefinition,
    ): Promise<void> => {
        const form = forms[definition.id];

        if (!form) return;

        setSaving((prev) => ({ ...prev, [definition.id]: true }));

        try {
            const response = await fetch(save.url(), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': getCsrfToken(),
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    provider: definition.id,
                    display_name: form.displayName,
                    environment: form.environment,
                    is_active: form.is_active,
                    credentials: form.fields,
                }),
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                const message =
                    result.message ?? 'Error al guardar la integración.';
                throw new Error(message);
            }

            const saved: IntegrationData = result.data;

            setSavedIntegrations((previous) => [
                ...previous.filter(
                    ({ provider }) => provider !== saved.provider,
                ),
                saved,
            ]);
            setForms((prev) => ({
                ...prev,
                [definition.id]: {
                    ...prev[definition.id],
                    displayName: saved.display_name ?? '',
                    fields: saved.credentials,
                },
            }));

            toast.success(
                result.message ?? 'Integración guardada correctamente.',
            );
        } catch (error) {
            toast.error(
                error instanceof Error
                    ? error.message
                    : 'Error al guardar la integración.',
            );
        } finally {
            setSaving((prev) => ({ ...prev, [definition.id]: false }));
        }
    };

    const testIntegration = async (provider: string): Promise<void> => {
        setTesting((prev) => ({ ...prev, [provider]: true }));

        try {
            const response = await fetch(test.url({ provider }), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': getCsrfToken(),
                    Accept: 'application/json',
                },
            });

            const result = await response.json();
            const ok = response.ok && result.success;

            setTestResults((prev) => ({
                ...prev,
                [provider]: {
                    status: ok ? 'ok' : 'error',
                    message: result.message ?? '',
                    at: new Date().toISOString(),
                },
            }));

            if (ok) {
                toast.success(result.message ?? 'Conexión exitosa.');
            } else {
                toast.error(result.message ?? 'Error al probar la conexión.');
            }
        } catch {
            setTestResults((prev) => ({
                ...prev,
                [provider]: {
                    status: 'error',
                    message: 'Error de conexión con el servidor.',
                    at: new Date().toISOString(),
                },
            }));
            toast.error('Error de conexión con el servidor.');
        } finally {
            setTesting((prev) => ({ ...prev, [provider]: false }));
        }
    };

    const renderProviderCard = (definition: ProviderDefinition) => {
        const form = forms[definition.id];

        if (!form) return null;

        const saved = savedByProvider.get(definition.id);
        const lastTest = testResults[definition.id];
        const testStatus = lastTest?.status ?? saved?.last_tested_status;
        const testStatusLabel = lastTest ? null : saved?.last_tested_at;
        const Icon = definition.icon;

        return (
            <Card key={definition.id} className="flex flex-col">
                <CardHeader>
                    <div className="flex items-start justify-between gap-4">
                        <div className="flex items-start gap-3">
                            <div className="rounded-lg border bg-muted p-2">
                                <Icon className="h-5 w-5" />
                            </div>
                            <div>
                                <CardTitle className="text-base">
                                    {definition.name}
                                </CardTitle>
                                <CardDescription>
                                    {definition.description}
                                </CardDescription>
                            </div>
                        </div>
                        {testStatus && (
                            <Badge
                                variant={
                                    testStatus === 'ok'
                                        ? 'default'
                                        : 'destructive'
                                }
                            >
                                {testStatus === 'ok' ? 'Conectado' : 'Error'}
                            </Badge>
                        )}
                    </div>
                </CardHeader>

                <CardContent className="flex flex-1 flex-col gap-4">
                    {lastTest?.message && (
                        <p className="text-xs text-muted-foreground">
                            {lastTest.message}
                        </p>
                    )}

                    {testStatusLabel && (
                        <p className="text-xs text-muted-foreground">
                            Última prueba:{' '}
                            {new Date(testStatusLabel).toLocaleString()}
                        </p>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor={`${definition.id}-display-name`}>
                            Nombre de la integración
                        </Label>
                        <Input
                            id={`${definition.id}-display-name`}
                            value={form.displayName}
                            placeholder={definition.name}
                            maxLength={100}
                            disabled={saving[definition.id]}
                            onChange={(event) => {
                                const displayName = event.target.value;
                                setForms((previous) => ({
                                    ...previous,
                                    [definition.id]: {
                                        ...previous[definition.id],
                                        displayName,
                                    },
                                }));
                            }}
                        />
                    </div>

                    {definition.environments && (
                        <div className="grid gap-2">
                            <Label>Entorno</Label>
                            <Select
                                value={form.environment}
                                onValueChange={(value) =>
                                    updateEnvironment(definition.id, value)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Selecciona un entorno" />
                                </SelectTrigger>
                                <SelectContent>
                                    {definition.environments.map(
                                        (environment) => (
                                            <SelectItem
                                                key={environment.value}
                                                value={environment.value}
                                            >
                                                {environment.label}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    {definition.fields.map((field) => (
                        <div key={field.key} className="grid gap-2">
                            <Label htmlFor={`${definition.id}-${field.key}`}>
                                {field.label}
                            </Label>
                            <Input
                                id={`${definition.id}-${field.key}`}
                                type={field.type ?? 'text'}
                                placeholder={field.placeholder}
                                value={form.fields[field.key] ?? ''}
                                onChange={(event) =>
                                    updateField(
                                        definition.id,
                                        field.key,
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                    ))}

                    <div className="mt-auto flex flex-col gap-3 pt-2">
                        <div className="flex items-center justify-between">
                            <Label htmlFor={`${definition.id}-active`}>
                                Activa
                            </Label>
                            <Switch
                                id={`${definition.id}-active`}
                                checked={form.is_active}
                                onCheckedChange={(checked) =>
                                    toggleActive(definition.id, checked)
                                }
                            />
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <Button
                                onClick={() => saveIntegration(definition)}
                                disabled={saving[definition.id]}
                                className="flex-1"
                            >
                                {saving[definition.id] ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <Save className="h-4 w-4" />
                                )}
                                Guardar
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => testIntegration(definition.id)}
                                disabled={testing[definition.id]}
                                className="flex-1"
                            >
                                {testing[definition.id] ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <Plug className="h-4 w-4" />
                                )}
                                Probar conexión
                            </Button>
                        </div>

                        {saved && (
                            <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                {saved.is_active ? (
                                    <CheckCircle2 className="h-3.5 w-3.5 text-emerald-500" />
                                ) : (
                                    <XCircle className="h-3.5 w-3.5 text-muted-foreground" />
                                )}
                                {saved.is_active
                                    ? 'Guardada · Activa'
                                    : 'Guardada · Inactiva'}
                            </div>
                        )}
                    </div>
                </CardContent>
            </Card>
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Conexiones e Integraciones API" />

            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            Conexiones e Integraciones API
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Conecta tus pasarelas de pago, bots y tiendas online
                            en un solo lugar
                        </p>
                    </div>
                    <div className="flex items-center gap-2 rounded-lg border bg-muted/50 px-3 py-2 text-sm text-muted-foreground">
                        <Trash2 className="h-4 w-4" />
                        Las credenciales se guardan encriptadas
                    </div>
                </div>

                <div className="grid max-w-md gap-2">
                    <Label htmlFor="saved-integration">
                        Integraciones guardadas
                    </Label>
                    <Select
                        value={
                            savedByProvider.has(
                                selectedProviders[category] ?? '',
                            )
                                ? selectedProviders[category]
                                : ''
                        }
                        onValueChange={selectProvider}
                        disabled={savedProviders.length === 0}
                    >
                        <SelectTrigger
                            id="saved-integration"
                            className="w-full"
                        >
                            <SelectValue
                                placeholder={
                                    savedProviders.length
                                        ? 'Selecciona una integración guardada'
                                        : 'Aún no hay integraciones guardadas'
                                }
                            />
                        </SelectTrigger>
                        <SelectContent>
                            {savedProviders.map(({ id, name }) => (
                                <SelectItem key={id} value={id}>
                                    {savedByProvider.get(id)?.display_name ??
                                        name}{' '}
                                    ·{' '}
                                    {savedByProvider.get(id)?.is_active
                                        ? 'Activa'
                                        : 'Inactiva'}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <Tabs
                    value={category}
                    onValueChange={(value) =>
                        setCategory(value as ProviderCategory)
                    }
                >
                    <TabsList className="h-auto w-full flex-wrap justify-start sm:w-fit">
                        {CATEGORY_TABS.map((tab) => {
                            const Icon = CATEGORY_ICONS[tab.value];

                            return (
                                <TabsTrigger
                                    key={tab.value}
                                    value={tab.value}
                                    className="gap-2 rounded-lg data-[state=active]:shadow-sm"
                                >
                                    <Icon className="h-4 w-4" />
                                    {tab.label}
                                </TabsTrigger>
                            );
                        })}
                    </TabsList>

                    {CATEGORY_TABS.map((tab) => {
                        const providers = PROVIDERS.filter(
                            ({ category }) => category === tab.value,
                        );
                        const selected = selectedProviders[tab.value];
                        const visibleProviders = selected
                            ? providers.filter(({ id }) => id === selected)
                            : providers;

                        return (
                            <TabsContent
                                key={tab.value}
                                value={tab.value}
                                className="mt-4 space-y-4"
                            >
                                <div className="grid max-w-md gap-2">
                                    <Label htmlFor={`provider-${tab.value}`}>
                                        Proveedor
                                    </Label>
                                    <Select
                                        value={selected ?? 'all'}
                                        onValueChange={(value) => {
                                            if (value === 'all') {
                                                setSelectedProviders(
                                                    (previous) => ({
                                                        ...previous,
                                                        [tab.value]: undefined,
                                                    }),
                                                );
                                            } else {
                                                selectProvider(value);
                                            }
                                        }}
                                    >
                                        <SelectTrigger
                                            id={`provider-${tab.value}`}
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">
                                                Todos los proveedores
                                            </SelectItem>
                                            {providers.map(({ id, name }) => (
                                                <SelectItem key={id} value={id}>
                                                    {name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div
                                    className={
                                        selected
                                            ? 'max-w-xl'
                                            : 'grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3'
                                    }
                                >
                                    {visibleProviders.map(renderProviderCard)}
                                </div>
                            </TabsContent>
                        );
                    })}
                </Tabs>
            </div>
        </AppLayout>
    );
}
