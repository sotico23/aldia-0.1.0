import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { StrictMode, type ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { toast } from 'sonner';
import '../css/app.css';
import { WhatsAppFloatingButton } from './components/whatsapp-floating-button';
import { clientConfig } from './lib/client-config';
import { applyWebThemeFromPageProps } from './lib/web-theme';
import './ticket-termico';

// El botón de WhatsApp se monta una sola vez por página resuelta, dentro del
// contexto de Inertia, para que permanezca visible en todas las vistas.
const wrappedPages = new WeakMap<ComponentType<any>, ComponentType<any>>();

function withFloatingButton(Page: ComponentType<any>): ComponentType<any> {
    let Wrapped = wrappedPages.get(Page);

    if (!Wrapped) {
        Wrapped = (props: any) => (
            <>
                <Page {...props} />
                <WhatsAppFloatingButton />
            </>
        );
        Wrapped.displayName = `ConBotonWhatsApp(${Page.displayName ?? Page.name ?? 'Pagina'})`;
        wrappedPages.set(Page, Wrapped);
    }

    return Wrapped;
}

createInertiaApp({
    title: (title) => {
        const dynamicAppName =
            (window as any).appName ||
            clientConfig.app_name ||
            import.meta.env.VITE_APP_NAME ||
            'Laravel';
        return title ? `${title} - ${dynamicAppName}` : dynamicAppName;
    },
    resolve: async (name) => {
        const page = (await resolvePageComponent(
            `./pages/${name}.tsx`,
            import.meta.glob('./pages/**/*.tsx'),
        )) as { default: ComponentType<any> };

        return { ...page, default: withFloatingButton(page.default) };
    },
    setup({ el, App, props }) {
        applyWebThemeFromPageProps(props.initialPage?.props);

        const root = createRoot(el);

        root.render(
            <StrictMode>
                <App {...props} />
            </StrictMode>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// Keep the institutional palette in sync after every Inertia navigation.
router.on('success', (event) => {
    applyWebThemeFromPageProps(event.detail.page.props);
});

// Manejo Global de Errores
router.on('invalid', (event) => {
    event.preventDefault();
    console.error('Inertia Invalid Response:', event.detail.response);
    toast.error('Error de servidor: Intente más tarde');
});

router.on('exception', (event) => {
    console.error('Inertia Exception:', event.detail.exception);
    toast.error('Error de conexión o excepcion interna: Intente más tarde');
});
