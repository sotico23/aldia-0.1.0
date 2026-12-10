import { subscribeToNotifications } from '@/lib/notification-subscription';

const settings = document.querySelector<HTMLElement>(
    '[data-notification-user]',
)?.dataset;
const userId = Number(settings?.notificationUser);

if (userId) {
    subscribeToNotifications(
        userId,
        Number(settings?.notificationPoolOwner) || null,
    );
}
