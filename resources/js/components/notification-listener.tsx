import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect } from 'react';
import { toast } from 'sonner';
import echo from '@/echo';
import {
    NOTIFICATION_CREATED_EVENT,
    playNotificationSound,
    vibrateForNotification,
    type NotificationFeedbackPayload,
} from '@/lib/notification-feedback';

interface BroadcastNotification {
    id?: string;
    title?: string;
    message?: string;
    data?: Record<string, unknown> | null;
}

function normalizarNotificacion(
    payload: BroadcastNotification,
): NotificationFeedbackPayload {
    const data = payload.data ?? {};
    const link = typeof data.link === 'string' ? data.link : null;
    const esInterno =
        link !== null &&
        (link.startsWith('/') || link.startsWith(window.location.origin));

    const titulo = typeof data.titulo === 'string' ? data.titulo : null;
    const tituloBroadcast =
        typeof data.title === 'string' ? data.title : payload.title;

    return {
        id: payload.id,
        title: titulo ?? tituloBroadcast ?? 'Nueva notificación',
        message:
            payload.message ??
            (typeof data.message === 'string' ? data.message : undefined),
        link: esInterno ? link : null,
    };
}

export default function NotificationListener() {
    const userId = (usePage().props as any).auth?.user?.id as
        number | undefined;

    const mostrar = useCallback((payload: NotificationFeedbackPayload) => {
        playNotificationSound();
        vibrateForNotification();

        const link = payload.link;

        toast(payload.title, {
            description: payload.message || undefined,
            ...(link
                ? {
                      action: {
                          label: 'Ver',
                          onClick: () => router.visit(link),
                      },
                  }
                : {}),
        });

        router.reload({ only: ['auth'] });
    }, []);

    useEffect(() => {
        if (!userId) {
            return;
        }

        const channel = echo.private(`notifications.${userId}`);
        const desdeEcho = (payload: BroadcastNotification) =>
            mostrar(normalizarNotificacion(payload));
        const desdeLocal = (event: Event) =>
            mostrar((event as CustomEvent<NotificationFeedbackPayload>).detail);

        channel.listen('NotificationCreated', desdeEcho);
        window.addEventListener(NOTIFICATION_CREATED_EVENT, desdeLocal);

        return () => {
            channel.stopListening('NotificationCreated', desdeEcho);
            echo.leaveChannel(`private-notifications.${userId}`);
            window.removeEventListener(NOTIFICATION_CREATED_EVENT, desdeLocal);
        };
    }, [userId, mostrar]);

    return null;
}
