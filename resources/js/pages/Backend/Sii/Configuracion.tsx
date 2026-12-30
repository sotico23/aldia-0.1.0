import { Head, useForm } from '@inertiajs/react';
import { Save, AlertCircle, Building2, MapPin, FileText, Search } from 'lucide-react';
import { useState } from 'react';
import StoreLocationMap from '@/components/store-location-map';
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
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Facturación', href: '/facturacion' },
    { title: 'SII – DTE', href: '/sii' },
    { title: 'Configuración Emisor', href: '/sii/configuracion' },
];

interface ConfigSii {
    rut: string;
    razon_social: string;
    giro: string;
    acteco: number;
    direccion: string;
    comuna: string;
    ciudad: string;
    resolucion_numero: number | null;
    resolucion_fecha: string | null;
    ambiente: string;
    email_dte: string | null;
    telefono: string | null;
}

export default function ConfiguracionEmisor({
    config,
}: {
    config: ConfigSii | null;
}) {
    const { hasPermission } = usePermissions();
    const canAccess = hasPermission('finanzas.sii.viewAny');
    const { data, setData, post, processing, errors } = useForm({
        rut: config?.rut || '',
        razon_social: config?.razon_social || '',
        giro: config?.giro || '',
        acteco: config?.acteco || 0,
        direccion: config?.direccion || '',
        comuna: config?.comuna || '',
        ciudad: config?.ciudad || '',
        resolucion_numero: config?.resolucion_numero || null,
        resolucion_fecha: config?.resolucion_fecha || '',
        ambiente: config?.ambiente || 'certificacion',
        email_dte: config?.email_dte || '',
        telefono: config?.telefono || '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/sii/configuracion');
    };

    if (!canAccess) {
        const [mapCoords, setMapCoords] = useState({
        lat: '-33.4489',
        lng: '-70.6693',
        reverseLookup: null as number | null,
    });
    const [addressSuggestions, setAddressSuggestions] = useState<
        Array<{
            place_id: string;
            main_text: string;
            secondary_text: string;
            description: string;
        }>
    >([]);
    const [showSuggestions, setShowSuggestions] = useState(false);

    const handleAddressInput = (value: string) => {
        setData('direccion', value);
        if (value.trim().length < 3) {
            setAddressSuggestions([]);
            setShowSuggestions(false);
            return;
        }
        const places = (
            window as unknown as {
                google?: {
                    maps?: {
                        places?: {
                            AutocompleteService?: new () => {
                                getPlacePredictions: (
                                    req: {
                                        input: string;
                                        componentRestrictions?: { country: string };
                                    },
                                    cb: (
                                        predictions: Array<{
                                            place_id: string;
                                            description: string;
                                            structured_formatting?: {
                                                main_text?: string;
                                                secondary_text?: string;
                                            };
                                        }> | null,
                                    ) => void,
                                ) => void;
                            };
                        };
                    };
                };
            }
        ).google?.maps?.places;

        if (!places?.AutocompleteService) {
            return;
        }

        const service = new places.AutocompleteService();
        service.getPlacePredictions(
            { input: value, componentRestrictions: { country: 'cl' } },
            (predictions) => {
                if (!predictions?.length) {
                    setAddressSuggestions([]);
                    setShowSuggestions(false);
                    return;
                }
                setAddressSuggestions(
                    predictions.map((p) => ({
                        place_id: p.place_id,
                        main_text: p.structured_formatting?.main_text ?? p.description,
                        secondary_text: p.structured_formatting?.secondary_text ?? '',
                        description: p.description,
                    })),
                );
                setShowSuggestions(true);
            },
        );
    };

    const handleSelectSuggestion = (suggestion: {
        place_id: string;
        description: string;
    }) => {
        setData('direccion', suggestion.description);
        setShowSuggestions(false);

        const geocoderCtor = (
            window as unknown as {
                google?: {
                    maps?: {
                        Geocoder?: new () => {
                            geocode: (
                                req: { placeId: string },
                                cb: (
                                    results: Array<{
                                        formatted_address?: string;
                                        geometry?: {
                                            location?: {
                                                lat: () => number;
                                                lng: () => number;
                                            };
                                        };
                                        address_components?: Array<{
                                            long_name: string;
                                            types: string[];
                                        }>;
                                    }> | null,
                                ) => void,
                            ) => void;
                        };
                    };
                };
            }
        ).google?.maps?.Geocoder;

        if (!geocoderCtor) {
            return;
        }

        new geocoderCtor().geocode({ placeId: suggestion.place_id }, (results) => {
            const first = results?.[0];
            if (!first) {
                return;
            }
            const lat = first.geometry?.location?.lat();
            const lng = first.geometry?.location?.lng();
            if (typeof lat === 'number' && typeof lng === 'number') {
                setMapCoords({
                    lat: String(lat),
                    lng: String(lng),
                    reverseLookup: null,
                });
            }
            const components = first.address_components ?? [];
            const comuna =
                components.find((c) => c.types.includes('locality'))?.long_name ??
                components.find((c) => c.types.includes('administrative_area_level_3'))?.long_name;
            const ciudad =
                components.find((c) => c.types.includes('administrative_area_level_2'))?.long_name ??
                components.find((c) => c.types.includes('administrative_area_level_1'))?.long_name;

            if (comuna) {
                setData('comuna', comuna);
            }
            if (ciudad) {
                setData('ciudad', ciudad);
            }
        });
    };

    return (
            <AppLayout breadcrumbs={breadcrumbs}>
                <div className="flex items-center justify-center py-12">
                    <p className="text-muted-foreground">
                        No tienes permiso para acceder a esta página.
                    </p>
                </div>
            </AppLayout>
        );
    }

    const [mapCoords, setMapCoords] = useState({
        lat: '-33.4489',
        lng: '-70.6693',
        reverseLookup: null as number | null,
    });
    const [addressSuggestions, setAddressSuggestions] = useState<
        Array<{
            place_id: string;
            main_text: string;
            secondary_text: string;
            description: string;
        }>
    >([]);
    const [showSuggestions, setShowSuggestions] = useState(false);

    const handleAddressInput = (value: string) => {
        setData('direccion', value);
        if (value.trim().length < 3) {
            setAddressSuggestions([]);
            setShowSuggestions(false);
            return;
        }
        const places = (
            window as unknown as {
                google?: {
                    maps?: {
                        places?: {
                            AutocompleteService?: new () => {
                                getPlacePredictions: (
                                    req: {
                                        input: string;
                                        componentRestrictions?: { country: string };
                                    },
                                    cb: (
                                        predictions: Array<{
                                            place_id: string;
                                            description: string;
                                            structured_formatting?: {
                                                main_text?: string;
                                                secondary_text?: string;
                                            };
                                        }> | null,
                                    ) => void,
                                ) => void;
                            };
                        };
                    };
                };
            }
        ).google?.maps?.places;

        if (!places?.AutocompleteService) {
            return;
        }

        const service = new places.AutocompleteService();
        service.getPlacePredictions(
            { input: value, componentRestrictions: { country: 'cl' } },
            (predictions) => {
                if (!predictions?.length) {
                    setAddressSuggestions([]);
                    setShowSuggestions(false);
                    return;
                }
                setAddressSuggestions(
                    predictions.map((p) => ({
                        place_id: p.place_id,
                        main_text: p.structured_formatting?.main_text ?? p.description,
                        secondary_text: p.structured_formatting?.secondary_text ?? '',
                        description: p.description,
                    })),
                );
                setShowSuggestions(true);
            },
        );
    };

    const handleSelectSuggestion = (suggestion: {
        place_id: string;
        description: string;
    }) => {
        setData('direccion', suggestion.description);
        setShowSuggestions(false);

        const geocoderCtor = (
            window as unknown as {
                google?: {
                    maps?: {
                        Geocoder?: new () => {
                            geocode: (
                                req: { placeId: string },
                                cb: (
                                    results: Array<{
                                        formatted_address?: string;
                                        geometry?: {
                                            location?: {
                                                lat: () => number;
                                                lng: () => number;
                                            };
                                        };
                                        address_components?: Array<{
                                            long_name: string;
                                            types: string[];
                                        }>;
                                    }> | null,
                                ) => void,
                            ) => void;
                        };
                    };
                };
            }
        ).google?.maps?.Geocoder;

        if (!geocoderCtor) {
            return;
        }

        new geocoderCtor().geocode({ placeId: suggestion.place_id }, (results) => {
            const first = results?.[0];
            if (!first) {
                return;
            }
            const lat = first.geometry?.location?.lat();
            const lng = first.geometry?.location?.lng();
            if (typeof lat === 'number' && typeof lng === 'number') {
                setMapCoords({
                    lat: String(lat),
                    lng: String(lng),
                    reverseLookup: null,
                });
            }
            const components = first.address_components ?? [];
            const comuna =
                components.find((c) => c.types.includes('locality'))?.long_name ??
                components.find((c) => c.types.includes('administrative_area_level_3'))?.long_name;
            const ciudad =
                components.find((c) => c.types.includes('administrative_area_level_2'))?.long_name ??
                components.find((c) => c.types.includes('administrative_area_level_1'))?.long_name;

            if (comuna) {
                setData('comuna', comuna);
            }
            if (ciudad) {
                setData('ciudad', ciudad);
            }
        });
    };

    return (
        <>
            <Head title="Configuración Emisor – SII" />
            <AppLayout breadcrumbs={breadcrumbs}>
                <div className="mx-auto max-w-4xl p-4 md:p-6 w-full min-w-0">
                    <form onSubmit={handleSubmit} className="space-y-6">
                        {/* Datos de Empresa */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Building2 className="h-5 w-5" />
                                    Datos Legales del Emisor
                                </CardTitle>
                                <CardDescription>
                                    Información que aparecerá en el encabezado
                                    de cada DTE emitido.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="rut">RUT Empresa</Label>
                                    <Input
                                        id="rut"
                                        placeholder="Ej: 76.123.456-7"
                                        value={data.rut}
                                        onChange={(e) =>
                                            setData('rut', e.target.value)
                                        }
                                    />
                                    {errors.rut && (
                                        <p className="text-xs text-red-500">
                                            {errors.rut}
                                        </p>
                                    )}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="razon_social">
                                        Razón Social
                                    </Label>
                                    <Input
                                        id="razon_social"
                                        value={data.razon_social}
                                        onChange={(e) =>
                                            setData(
                                                'razon_social',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    {errors.razon_social && (
                                        <p className="text-xs text-red-500">
                                            {errors.razon_social}
                                        </p>
                                    )}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="giro">Giro</Label>
                                    <Input
                                        id="giro"
                                        value={data.giro}
                                        onChange={(e) =>
                                            setData('giro', e.target.value)
                                        }
                                    />
                                    {errors.giro && (
                                        <p className="text-xs text-red-500">
                                            {errors.giro}
                                        </p>
                                    )}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="acteco">
                                        Código Actividad (ACTECO)
                                    </Label>
                                    <Input
                                        id="acteco"
                                        type="number"
                                        value={data.acteco}
                                        onChange={(e) =>
                                            setData(
                                                'acteco',
                                                parseInt(e.target.value),
                                            )
                                        }
                                    />
                                    {errors.acteco && (
                                        <p className="text-xs text-red-500">
                                            {errors.acteco}
                                        </p>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        {/* Ubicación */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <MapPin className="h-5 w-5" />
                                    Dirección Casa Matriz
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div className="relative space-y-2 sm:col-span-1">
                                        <Label htmlFor="direccion">Dirección</Label>
                                        <div className="relative">
                                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                                            <Input
                                                id="direccion"
                                                className="pl-9"
                                                placeholder="Buscar dirección..."
                                                autoComplete="off"
                                                value={data.direccion}
                                                onChange={(e) => handleAddressInput(e.target.value)}
                                                onFocus={() => {
                                                    if (addressSuggestions.length > 0) {
                                                        setShowSuggestions(true);
                                                    }
                                                }}
                                            />
                                        </div>
                                        {showSuggestions && addressSuggestions.length > 0 && (
                                            <div className="absolute z-50 mt-1 w-full rounded-lg border bg-popover shadow-lg">
                                                <ul className="max-h-60 overflow-y-auto py-1">
                                                    {addressSuggestions.map((s) => (
                                                        <li key={s.place_id}>
                                                            <button
                                                                type="button"
                                                                className="flex w-full items-start gap-2.5 px-3 py-2 text-left text-sm hover:bg-accent"
                                                                onClick={() => handleSelectSuggestion(s)}
                                                            >
                                                                <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" />
                                                                <span className="truncate">
                                                                    <span className="font-medium text-foreground">
                                                                        {s.main_text}
                                                                    </span>{' '}
                                                                    {s.secondary_text && (
                                                                        <span className="text-muted-foreground">
                                                                            {s.secondary_text}
                                                                        </span>
                                                                    )}
                                                                </span>
                                                            </button>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        )}
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="comuna">Comuna</Label>
                                        <Input
                                            id="comuna"
                                            value={data.comuna}
                                            onChange={(e) =>
                                                setData('comuna', e.target.value)
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="ciudad">Ciudad</Label>
                                        <Input
                                            id="ciudad"
                                            value={data.ciudad}
                                            onChange={(e) =>
                                                setData('ciudad', e.target.value)
                                            }
                                        />
                                    </div>
                                </div>
                                <StoreLocationMap
                                    latitude={mapCoords.lat}
                                    longitude={mapCoords.lng}
                                    address={data.direccion}
                                    reverseLookup={mapCoords.reverseLookup}
                                    onChange={(lat, lng, addr) => {
                                        setMapCoords((prev) => ({
                                            ...prev,
                                            lat,
                                            lng,
                                        }));
                                        if (addr) {
                                            setData('direccion', addr);
                                        }
                                    }}
                                />
                            </CardContent>
                        </Card>

                        {/* Resolución */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <FileText className="h-5 w-5" />
                                    Resolución SII
                                </CardTitle>
                                <CardDescription>
                                    Datos de la resolución que autoriza el
                                    software.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <div className="space-y-2">
                                    <Label htmlFor="res_num">
                                        N° Resolución
                                    </Label>
                                    <Input
                                        id="res_num"
                                        type="number"
                                        value={data.resolucion_numero || ''}
                                        onChange={(e) =>
                                            setData(
                                                'resolucion_numero',
                                                e.target.value
                                                    ? parseInt(e.target.value)
                                                    : null,
                                            )
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="res_fch">
                                        Fecha Resolución
                                    </Label>
                                    <Input
                                        id="res_fch"
                                        type="date"
                                        value={data.resolucion_fecha || ''}
                                        onChange={(e) =>
                                            setData(
                                                'resolucion_fecha',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="ambiente">
                                        Ambiente DTE
                                    </Label>
                                    <Select
                                        value={data.ambiente}
                                        onValueChange={(v) =>
                                            setData('ambiente', v)
                                        }
                                    >
                                        <SelectTrigger id="ambiente">
                                            <SelectValue placeholder="Selecciona ambiente" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="certificacion">
                                                Certificación (Pruebas)
                                            </SelectItem>
                                            <SelectItem value="produccion" disabled>
                                                Producción (pendiente de habilitación)
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50 p-4">
                            <div className="flex gap-3">
                                <AlertCircle className="h-5 w-5 text-amber-500" />
                                <p className="text-sm text-amber-800">
                                    Asegúrate de que el RUT y ACTECO coincidan
                                    exactamente con lo registrado en el portal
                                    del SII.
                                </p>
                            </div>
                            <Button
                                type="submit"
                                disabled={processing}
                                className="min-w-[150px]"
                            >
                                <Save className="mr-2 h-4 w-4" />
                                {processing
                                    ? 'Guardando...'
                                    : 'Guardar Cambios'}
                            </Button>
                        </div>
                    </form>
                </div>
            </AppLayout>
        </>
    );
}
