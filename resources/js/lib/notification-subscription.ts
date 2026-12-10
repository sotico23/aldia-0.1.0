import echo from '@/echo';
import {
    enableNotificationAudio,
    playNotificationSound,
} from './notification-feedback';

export interface BroadcastNotification {
    id?: string;
    title?: string;
    message?: string;
    data?: Record<string, unknown> | null;
    sound_category?: string | null;
    sound_urls?: { web?: string | null };
}

export function subscribeToNotifications(
    userId: number,
    poolOwnerId?: number | null,
    onNotification?: (payload: BroadcastNotification) => void,
): () => void {
    const releaseAudio = enableNotificationAudio();
    const channel = echo.private(`notifications.${userId}`);
    const notification = (payload: BroadcastNotification) => {
        if (payload.data?.web_sound_via_message_event !== true) {
            playNotificationSound(
                payload.sound_urls?.web,
                payload.sound_category,
            );
        }
        onNotification?.(payload);
    };
    const message = (payload: BroadcastNotification) =>
        playNotificationSound(payload.sound_urls?.web, 'message');
    const pool = (payload: BroadcastNotification) =>
        playNotificationSound(payload.sound_urls?.web, 'pool');
    const poolChannel = poolOwnerId
        ? echo.private(`delivery.pool.${poolOwnerId}`)
        : null;

    channel.listen('NotificationCreated', notification);
    channel.listen('MensajeInternoEnviado', message);
    poolChannel?.listen('.delivery.pool.available', pool);

    return () => {
        channel.stopListening('NotificationCreated', notification);
        channel.stopListening('MensajeInternoEnviado', message);
        echo.leaveChannel(`private-notifications.${userId}`);
        poolChannel?.stopListening('.delivery.pool.available', pool);
        releaseAudio();
    };
}
