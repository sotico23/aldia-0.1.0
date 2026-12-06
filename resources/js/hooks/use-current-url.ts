import type { InertiaLinkProps } from '@inertiajs/react';
import { usePage } from '@inertiajs/react';
import { toUrl } from '@/lib/utils';

export type IsCurrentUrlFn = (
    urlToCheck: NonNullable<InertiaLinkProps['href']>,
    currentUrl?: string,
) => boolean;

export type WhenCurrentUrlFn = <TIfTrue, TIfFalse = null>(
    urlToCheck: NonNullable<InertiaLinkProps['href']>,
    ifTrue: TIfTrue,
    ifFalse?: TIfFalse,
) => TIfTrue | TIfFalse;

export type UseCurrentUrlReturn = {
    currentUrl: string;
    isCurrentUrl: IsCurrentUrlFn;
    whenCurrentUrl: WhenCurrentUrlFn;
};

function normalizePath(path: string): string {
    const pathname = path.split('?')[0].split('#')[0];
    const normalized = pathname.replace(/\/+$/, '');

    return normalized === '' ? '/' : normalized;
}

export function useCurrentUrl(): UseCurrentUrlReturn {
    const page = usePage();
    const currentUrlPath = new URL(page.url, window?.location.origin).pathname;

    const isCurrentUrl: IsCurrentUrlFn = (
        urlToCheck: NonNullable<InertiaLinkProps['href']>,
        currentUrl?: string,
    ) => {
        const urlToCompare = normalizePath(currentUrl ?? currentUrlPath);
        const urlString = toUrl(urlToCheck);

        let path = urlString;
        if (urlString.startsWith('http')) {
            try {
                path = new URL(urlString).pathname;
            } catch {
                return false;
            }
        }

        path = normalizePath(path);

        // Anclas como '#comercial' no son rutas: nunca deben marcar un item activo.
        if (!path.startsWith('/')) {
            return false;
        }

        // La raíz solo coincide con la raíz; el resto también con sus subrutas
        // (/categorias/5, /categorias/exportar, etc.).
        if (path === '/') {
            return urlToCompare === '/';
        }

        return (
            urlToCompare === path || urlToCompare.startsWith(`${path}/`)
        );
    };

    const whenCurrentUrl: WhenCurrentUrlFn = <TIfTrue, TIfFalse = null>(
        urlToCheck: NonNullable<InertiaLinkProps['href']>,
        ifTrue: TIfTrue,
        ifFalse: TIfFalse = null as TIfFalse,
    ): TIfTrue | TIfFalse => {
        return isCurrentUrl(urlToCheck) ? ifTrue : ifFalse;
    };

    return {
        currentUrl: currentUrlPath,
        isCurrentUrl,
        whenCurrentUrl,
    };
}
