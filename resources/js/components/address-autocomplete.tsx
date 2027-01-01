import { MapPin, Search } from 'lucide-react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';

type Suggestion = {
    place_id: string;
    main_text: string;
    secondary_text: string;
    description: string;
};

type AddressDetails = {
    address: string;
    comuna?: string;
    ciudad?: string;
    lat?: number;
    lng?: number;
};

type Props = {
    id?: string;
    value: string;
    placeholder?: string;
    country?: string;
    onChange: (value: string) => void;
    onSelectAddress?: (details: AddressDetails) => void;
};

export function AddressAutocomplete({
    id = 'direccion',
    value,
    placeholder = 'Buscar dirección...',
    country = 'cl',
    onChange,
    onSelectAddress,
}: Props) {
    const [suggestions, setSuggestions] = useState<Suggestion[]>([]);
    const [open, setOpen] = useState(false);

    const handleInput = (nextValue: string) => {
        onChange(nextValue);
        if (nextValue.trim().length < 3) {
            setSuggestions([]);
            setOpen(false);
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

        new places.AutocompleteService().getPlacePredictions(
            { input: nextValue, componentRestrictions: { country } },
            (predictions) => {
                if (!predictions?.length) {
                    setSuggestions([]);
                    setOpen(false);
                    return;
                }
                setSuggestions(
                    predictions.map((p) => ({
                        place_id: p.place_id,
                        main_text: p.structured_formatting?.main_text ?? p.description,
                        secondary_text: p.structured_formatting?.secondary_text ?? '',
                        description: p.description,
                    })),
                );
                setOpen(true);
            },
        );
    };

    const handleSelect = (suggestion: Suggestion) => {
        onChange(suggestion.description);
        setOpen(false);

        const geocoderCtor = (
            window as unknown as {
                google?: {
                    maps?: {
                        Geocoder?: new () => {
                            geocode: (
                                req: { placeId: string },
                                cb: (
                                    results: Array<{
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
            onSelectAddress?.({ address: suggestion.description });
            return;
        }

        new geocoderCtor().geocode({ placeId: suggestion.place_id }, (results) => {
            const first = results?.[0];
            if (!first) {
                onSelectAddress?.({ address: suggestion.description });
                return;
            }
            const components = first.address_components ?? [];
            const comuna =
                components.find((c) => c.types.includes('locality'))?.long_name ??
                components.find((c) => c.types.includes('administrative_area_level_3'))?.long_name;
            const ciudad =
                components.find((c) => c.types.includes('administrative_area_level_2'))?.long_name ??
                components.find((c) => c.types.includes('administrative_area_level_1'))?.long_name;

            onSelectAddress?.({
                address: suggestion.description,
                comuna,
                ciudad,
                lat: first.geometry?.location?.lat(),
                lng: first.geometry?.location?.lng(),
            });
        });
    };

    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
            <Input
                id={id}
                className="pl-9"
                placeholder={placeholder}
                autoComplete="off"
                aria-autocomplete="list"
                aria-expanded={open && suggestions.length > 0}
                value={value}
                onChange={(e) => handleInput(e.target.value)}
                onFocus={() => {
                    if (suggestions.length > 0) {
                        setOpen(true);
                    }
                }}
            />
            {open && suggestions.length > 0 && (
                <div
                    role="listbox"
                    className="absolute z-50 mt-1 w-full rounded-lg border bg-popover shadow-lg"
                >
                    <ul className="max-h-60 overflow-y-auto py-1">
                        {suggestions.map((s) => (
                            <li key={s.place_id} role="option" aria-selected={false}>
                                <button
                                    type="button"
                                    className="flex w-full items-start gap-2.5 px-3 py-2 text-left text-sm hover:bg-accent focus:bg-accent focus:outline-none"
                                    onClick={() => handleSelect(s)}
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
    );
}
