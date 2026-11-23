/**
 * Real-time alerts on the website:
 *  - listens on the user's private WebSocket channel (Laravel Reverb via Echo) for helpdesk notifications
 *  - plays a short chime (generated with Web Audio, no sound file needed)
 *  - shows a desktop pop-up when the helpdesk tab is in the background (after the user allows it)
 * Components react to `window` event "helpdesk:notification" (detail = the notification data).
 */
import { echo, echoIsConfigured } from '@laravel/echo-vue';

export interface RealtimeNotification {
    id: string;
    kind?: string;
    title: string;
    body: string;
    ticket_no?: string | null;
    request_no?: string | null;
    url?: string;
}

export const REALTIME_EVENT = 'helpdesk:notification';

let subscribedFor: number | null = null;
const chimed = new Set<string>();

/** Subscribe once per signed-in user (the header re-mounts on every Inertia visit). */
export function subscribeToAlerts(userId: number | undefined): void {
    if (!userId || subscribedFor === userId || !echoIsConfigured()) return;
    try {
        echo()
            .private(`App.Models.User.${userId}`)
            .notification((n: RealtimeNotification) => {
                alertUser(n);
                window.dispatchEvent(new CustomEvent(REALTIME_EVENT, { detail: n }));
            });
        subscribedFor = userId;
    } catch {
        /* WebSocket server not reachable: the bell keeps polling every few seconds */
    }
}

/** Chime + desktop pop-up, once per notification id. */
export function alertUser(n: RealtimeNotification): void {
    if (n.id && chimed.has(n.id)) return;
    if (n.id) chimed.add(n.id);
    playChime();
    showDesktopNotification(n);
}

let audio: AudioContext | null = null;

/** Two-note chime. Browsers only allow sound after the user has interacted with the page once. */
export function playChime(): void {
    try {
        const Ctx = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
        if (!Ctx) return;
        audio ??= new Ctx();
        if (audio.state === 'suspended') void audio.resume();
        const start = audio.currentTime;
        [880, 1318.5].forEach((freq, i) => {
            const osc = audio!.createOscillator();
            const gain = audio!.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            const t = start + i * 0.16;
            gain.gain.setValueAtTime(0.0001, t);
            gain.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.35);
            osc.connect(gain).connect(audio!.destination);
            osc.start(t);
            osc.stop(t + 0.4);
        });
    } catch {
        /* sound not available */
    }
}

export function desktopAlertsSupported(): boolean {
    return typeof window !== 'undefined' && 'Notification' in window;
}

export function desktopAlertsPermission(): NotificationPermission | 'unsupported' {
    return desktopAlertsSupported() ? Notification.permission : 'unsupported';
}

/** Ask once, from a click (browsers require a user gesture). */
export async function enableDesktopAlerts(): Promise<NotificationPermission | 'unsupported'> {
    if (!desktopAlertsSupported()) return 'unsupported';
    if (Notification.permission === 'default') await Notification.requestPermission();
    return Notification.permission;
}

function showDesktopNotification(n: RealtimeNotification): void {
    if (!desktopAlertsSupported() || Notification.permission !== 'granted' || document.visibilityState === 'visible') return;
    try {
        const popup = new Notification(n.title, { body: n.body, tag: n.id, icon: '/favicon.ico' });
        popup.onclick = () => {
            window.focus();
            if (n.id) window.location.href = route('notifications.open', { id: n.id });
            popup.close();
        };
    } catch {
        /* some browsers only allow notifications from a service worker */
    }
}
