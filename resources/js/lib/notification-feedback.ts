export const NOTIFICATION_CREATED_EVENT = 'app:notification-created';

export interface NotificationFeedbackPayload {
    id?: string;
    title: string;
    message?: string;
    link?: string | null;
    soundUrl?: string | null;
    soundCategory?: string | null;
}

let audioContext: AudioContext | null = null;

/** Reproduce un chime breve sin depender de archivos de audio ni librerías. */
export function playNotificationSound(
    soundUrl?: string | null,
    category?: string | null,
): void {
    if (soundUrl) {
        const audio = new Audio(soundUrl);
        void audio
            .play()
            .catch(() => playNotificationSound(undefined, category));
        return;
    }

    const tones: Record<string, number[]> = {
        message: [880, 1174.66],
        purchase: [523.25, 659.25, 783.99],
        assigned: [659.25, 987.77],
        pool: [440, 587.33, 440],
    };
    try {
        const AudioContextConstructor =
            window.AudioContext ??
            (
                window as unknown as {
                    webkitAudioContext?: typeof AudioContext;
                }
            ).webkitAudioContext;

        if (!AudioContextConstructor) {
            return;
        }

        audioContext ??= new AudioContextConstructor();
        const context = audioContext;
        void context.resume();

        const inicio = context.currentTime;

        (tones[category ?? 'message'] ?? tones.message).forEach(
            (frecuencia, indice) => {
                const oscilador = context.createOscillator();
                const ganancia = context.createGain();
                const comienzo = inicio + indice * 0.14;

                oscilador.type = 'sine';
                oscilador.frequency.setValueAtTime(frecuencia, comienzo);
                ganancia.gain.setValueAtTime(0.0001, comienzo);
                ganancia.gain.exponentialRampToValueAtTime(
                    0.18,
                    comienzo + 0.02,
                );
                ganancia.gain.exponentialRampToValueAtTime(
                    0.0001,
                    comienzo + 0.12,
                );

                oscilador.connect(ganancia);
                ganancia.connect(context.destination);
                oscilador.start(comienzo);
                oscilador.stop(comienzo + 0.14);
            },
        );
    } catch {
        // Autoplay bloqueado o sin soporte de audio: el aviso igual se muestra.
    }
}

export function vibrateForNotification(): void {
    try {
        navigator.vibrate?.([120, 60, 120]);
    } catch {
        // Vibración no disponible en el dispositivo.
    }
}

/** Permite reutilizar el mismo pipeline desde futuros canales (p. ej. Web Push). */
export function emitLocalNotification(
    payload: NotificationFeedbackPayload,
): void {
    window.dispatchEvent(
        new CustomEvent(NOTIFICATION_CREATED_EVENT, { detail: payload }),
    );
}
