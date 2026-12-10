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
let pendingSound: (() => void) | undefined;

function getAudioContext(): AudioContext | null {
    if (!audioContext && window.AudioContext) {
        audioContext = new AudioContext();
    }

    return audioContext;
}

export function enableNotificationAudio(): () => void {
    const unlock = () => {
        const context = getAudioContext();
        if (!context) return;

        const ready =
            context.state === 'running' ? Promise.resolve() : context.resume();
        void ready
            .then(() => {
                const play = pendingSound;
                pendingSound = undefined;
                play?.();
            })
            .catch(() => {});
    };
    window.addEventListener('click', unlock, true);
    window.addEventListener('keydown', unlock, true);

    return () => {
        window.removeEventListener('click', unlock, true);
        window.removeEventListener('keydown', unlock, true);
        pendingSound = undefined;
    };
}

export function playNotificationSound(
    soundUrl?: string | null,
    category?: string | null,
): void {
    const context = getAudioContext();
    if (!context) {
        if (soundUrl) void new Audio(soundUrl).play().catch(() => {});
        return;
    }

    if (context.state !== 'running') {
        pendingSound = () => playNotificationSound(soundUrl, category);
        return;
    }

    if (soundUrl) {
        void playConfiguredSound(context, soundUrl).catch(async () => {
            try {
                await new Audio(soundUrl).play();
            } catch {
                playDefaultSound(context, category);
            }
        });
        return;
    }

    playDefaultSound(context, category);
}

async function playConfiguredSound(context: AudioContext, url: string) {
    const response = await fetch(url);
    if (!response.ok) throw new Error('Notification sound unavailable');
    const source = context.createBufferSource();
    source.buffer = await context.decodeAudioData(await response.arrayBuffer());
    source.connect(context.destination);
    source.start();
}

function playDefaultSound(context: AudioContext, category?: string | null) {
    const tones: Record<string, number[]> = {
        message: [880, 1174.66],
        purchase: [523.25, 659.25, 783.99],
        assigned: [659.25, 987.77],
        pool: [440, 587.33, 440],
    };
    try {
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
