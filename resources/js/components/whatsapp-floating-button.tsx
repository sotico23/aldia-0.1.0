import { usePage } from '@inertiajs/react';
import { MessageCircle, X } from 'lucide-react';
import { useState } from 'react';

type WhatsAppContactProps = {
    whatsapp_contact_url?: string | null;
};

/**
 * Botón flotante de contacto configurable desde Configuración Web.
 * Se oculta cuando el administrador no ha definido un enlace de WhatsApp.
 */
export function WhatsAppFloatingButton() {
    const { whatsapp_contact_url } = usePage<WhatsAppContactProps>().props;
    const [collapsed, setCollapsed] = useState(
        () =>
            typeof window !== 'undefined' &&
            window.sessionStorage.getItem('whatsapp-contact-collapsed') === '1',
    );

    function toggleContact(hide: boolean) {
        setCollapsed(hide);
        window.sessionStorage.setItem(
            'whatsapp-contact-collapsed',
            hide ? '1' : '0',
        );
    }

    if (!whatsapp_contact_url) {
        return null;
    }

    if (collapsed) {
        return (
            <button
                type="button"
                onClick={() => toggleContact(false)}
                aria-label="Mostrar contacto de WhatsApp"
                className="fixed right-0 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-30 grid size-9 place-items-center rounded-l-full border bg-background text-foreground shadow-sm focus-visible:ring-2 focus-visible:ring-ring"
            >
                <MessageCircle aria-hidden="true" className="size-4" />
            </button>
        );
    }

    return (
        <div className="fixed right-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-30 flex items-center gap-1 sm:right-6 sm:bottom-6">
            <a
                href={whatsapp_contact_url}
                target="_blank"
                rel="noopener noreferrer"
                aria-label="Abrir chat de WhatsApp con nosotros"
                title="Chatear por WhatsApp"
                className="inline-flex size-11 items-center justify-center gap-2 rounded-full bg-[#25D366] text-sm font-semibold text-white shadow-lg transition-colors hover:bg-[#1EBE57] focus-visible:ring-2 focus-visible:ring-[#25D366] focus-visible:ring-offset-2 focus-visible:outline-none sm:h-auto sm:w-auto sm:px-5 sm:py-3"
            >
                <svg
                    aria-hidden="true"
                    viewBox="0 0 24 24"
                    className="size-5 fill-current"
                >
                    <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2 22l5.25-1.38a9.94 9.94 0 0 0 4.79 1.22h.01c5.46 0 9.91-4.45 9.91-9.91C21.96 6.45 17.5 2 12.04 2Zm0 18.16a8.2 8.2 0 0 1-4.18-1.15l-.3-.18-3.12.82.83-3.04-.2-.31a8.2 8.2 0 0 1-1.26-4.38c0-4.54 3.7-8.23 8.24-8.23 2.2 0 4.27.86 5.83 2.42a8.18 8.18 0 0 1 2.41 5.82c0 4.54-3.7 8.23-8.25 8.23Zm4.52-6.16c-.25-.12-1.47-.72-1.69-.8-.23-.09-.39-.12-.56.12-.16.25-.64.8-.78.97-.14.16-.29.18-.53.06-.25-.12-1.05-.39-2-1.23-.74-.61-1.23-1.37-1.37-1.6-.14-.25-.01-.38.11-.5.11-.11.25-.29.37-.43.13-.14.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.12-.56-1.35-.76-1.85-.2-.48-.4-.42-.56-.43h-.48c-.17 0-.43.06-.66.31-.23.25-.87.85-.87 2.07s.89 2.4 1.01 2.56c.12.17 1.75 2.67 4.23 3.75.59.26 1.05.41 1.41.52.59.19 1.13.16 1.55.1.47-.07 1.47-.6 1.68-1.18.21-.58.21-1.08.15-1.18-.06-.1-.23-.16-.48-.28Z" />
                </svg>
                <span className="hidden sm:inline">Chatear con nosotros</span>
            </a>
            <button
                type="button"
                onClick={() => toggleContact(true)}
                aria-label="Ocultar contacto de WhatsApp"
                className="grid size-9 place-items-center rounded-full border bg-background text-foreground shadow-sm focus-visible:ring-2 focus-visible:ring-ring"
            >
                <X aria-hidden="true" className="size-4" />
            </button>
        </div>
    );
}
