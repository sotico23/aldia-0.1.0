import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect } from 'react';
import { toast } from 'sonner';

import {
    NOTIFICATION_CREATED_EVENT,
    playNotificationSound,
    vibrateForNotification,
    type NotificationFeedbackPayload,
} from '@/lib/notification-feedback';

import {
    subscribeToNotifications,
    type BroadcastNotification,
} from '@/lib/notification-subscription';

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

        const desdeEcho = (payload: BroadcastNotification) =>
            mostrar(normalizarNotificacion(payload));
        const desdeLocal = (event: Event) => {
            const { detail } =
                event as CustomEvent<NotificationFeedbackPayload>;
            playNotificationSound(detail.soundUrl, detail.soundCategory);
            mostrar(detail);
        };

        const unsubscribe = subscribeToNotifications(
            userId,
            poolOwnerId,
            desdeEcho,
        );
        window.addEventListener(NOTIFICATION_CREATED_EVENT, desdeLocal);

        return () => {
            unsubscribe();
            window.removeEventListener(NOTIFICATION_CREATED_EVENT, desdeLocal);
        };
    }, [userId, poolOwnerId, mostrar]);

    return null;
}
