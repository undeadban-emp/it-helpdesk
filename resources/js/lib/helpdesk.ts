/** Shared helpers for the helpdesk pages. */

export interface Option {
    value: string;
    label: string;
    hint?: string;
}

export interface Office {
    code: string;
    name: string;
    short: string | null;
}

export interface LabelValue {
    value: string;
    label: string;
}

export interface TicketListItem {
    id: number;
    ticket_no: string;
    subject: string;
    office: string;
    category: string | null;
    priority: LabelValue;
    status: LabelValue;
    requester: string | null;
    technician: string | null;
    is_overdue: boolean;
    is_backjob?: boolean;
    due_at: string | null;
    created_at: string | null;
}

export interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

/** Same look as the shadcn Input, for native <select> and <textarea>. */
export const fieldClass =
    'flex w-full rounded-lg py-2 border border-border bg-muted px-3 text-[13px] text-foreground transition-[background-color,border-color,box-shadow] placeholder:text-muted-foreground/80 hover:border-input focus-visible:border-primary focus-visible:bg-card focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-primary/15 disabled:cursor-not-allowed disabled:opacity-60';

const dateFmt = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' });

export function formatDate(iso: string | null | undefined): string {
    return iso ? dateFmt.format(new Date(iso)) : '—';
}

/** 45 → "45 min", 135 → "2 h 15 min", 3000 → "2.1 days". */
export function formatMinutes(minutes: number | null | undefined): string {
    if (minutes == null) return '—';
    if (minutes < 60) return `${minutes} min`;
    if (minutes < 1440) {
        const h = Math.floor(minutes / 60);
        const m = minutes % 60;
        return m ? `${h} h ${m} min` : `${h} h`;
    }
    return `${(minutes / 1440).toFixed(1)} days`;
}

export function timeAgo(iso: string | null | undefined): string {
    if (!iso) return '—';
    const seconds = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
    const abs = Math.abs(seconds);
    const units: [number, string][] = [
        [86400, 'day'],
        [3600, 'hr'],
        [60, 'min'],
    ];
    for (const [size, name] of units) {
        if (abs >= size) {
            const n = Math.floor(abs / size);
            const label = `${n} ${name}${n > 1 ? 's' : ''}`;
            return seconds >= 0 ? `${label} ago` : `in ${label}`;
        }
    }
    return 'just now';
}

// ---- Personnel requests ---------------------------------------------------------

export interface PersonnelRequestListItem {
    id: number;
    request_no: string;
    title: string;
    event_type: Option;
    office: string;
    venue: string;
    starts_at: string;
    ends_at: string;
    personnel_count: number;
    assigned_count: number | null;
    status: Option;
    requester: string | null;
    created_at: string;
}

const dayFmt = new Intl.DateTimeFormat('en-PH', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
const timeFmt = new Intl.DateTimeFormat('en-PH', { hour: 'numeric', minute: '2-digit' });

/** "Mon, Nov 24, 2026 · 8:00 AM – 12:00 PM" (or across days). */
export function formatRange(startIso: string | null | undefined, endIso: string | null | undefined): string {
    if (!startIso || !endIso) return '—';
    const s = new Date(startIso);
    const e = new Date(endIso);
    return s.toDateString() === e.toDateString()
        ? `${dayFmt.format(s)} · ${timeFmt.format(s)} – ${timeFmt.format(e)}`
        : `${dayFmt.format(s)} ${timeFmt.format(s)} – ${dayFmt.format(e)} ${timeFmt.format(e)}`;
}
