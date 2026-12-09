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
    sound_category?: string | null;
    sound_urls?: { web?: string | null };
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
        soundUrl: payload.sound_urls?.web,
        soundCategory: payload.sound_category,
    };
}

export default function NotificationListener() {
    const { auth } = usePage<{
        auth?: {
            user?: {
                id: number;
                notification_pool_owner_id?: number | null;
            } | null;
        };
    }>().props;
    const userId = auth?.user?.id;
    const poolOwnerId = auth?.user?.notification_pool_owner_id;

    const mostrar = useCallback((payload: NotificationFeedbackPayload) => {
        playNotificationSound(payload.soundUrl, payload.soundCategory);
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

    useEffect(() => {
        if (!poolOwnerId) {
            return;
        }

        const name = `delivery.pool.${poolOwnerId}`;
        const channel = echo.private(name);
        const onPool = (payload: BroadcastNotification) => {
            if (payload.sound_urls?.web) {
                playNotificationSound(payload.sound_urls.web, 'pool');
            }
        };

        channel.listen('.delivery.pool.available', onPool);

        return () => {
            channel.stopListening('.delivery.pool.available', onPool);
            echo.leaveChannel(`private-${name}`);
        };
    }, [poolOwnerId]);

    return null;
}
