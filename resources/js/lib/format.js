// Words and dates the way the team says them.

export const TYPES = {
    rule: { label: 'regola', hint: 'come si lavora, con il perché' },
    project: { label: 'progetto', hint: 'decisioni e stato dei lavori' },
    reference: { label: 'riferimento', hint: 'dove trovare le cose' },
    technical: { label: 'tecnica', hint: 'istruzioni tecniche del codice' },
    user: { label: 'persone', hint: 'chi sono le persone' },
};

export const ROLES = { admin: 'admin', writer: 'scrittura', reader: 'lettura' };

export const EVENTS = {
    create: { verb: 'ha creato', icon: 'plus' },
    update: { verb: 'ha modificato', icon: 'edit' },
    append: { verb: 'ha aggiunto un paragrafo a', icon: 'plus' },
    archive: { verb: 'ha archiviato', icon: 'archive' },
    restore: { verb: 'ha ripristinato', icon: 'restore' },
};

/** «ha modificato la voce», «ha aggiunto un paragrafo alla voce», «ha archiviato il documento». */
export function eventPhrase(event, kind) {
    const object = kind === 'entry' ? 'la voce' : 'il documento';
    if (event === 'append') return kind === 'entry' ? 'ha aggiunto un paragrafo alla voce' : 'ha aggiunto un paragrafo al documento';
    return `${EVENTS[event]?.verb ?? event} ${object}`;
}

export const VERSION_EVENTS = {
    update: { label: 'modificata', icon: 'edit' },
    append: { label: 'paragrafo aggiunto', icon: 'plus' },
    archive: { label: 'archiviata', icon: 'archive' },
    restore: { label: 'ripristinata', icon: 'restore' },
};

const tz = 'Europe/Rome';
const dayKey = (date) => date.toLocaleDateString('sv-SE', { timeZone: tz });

/** «adesso», «12 min fa», «3 ore fa», «ieri, 14:20», «3 dic», «12/03/2025». */
export function ago(iso) {
    if (!iso) return '';
    const date = new Date(iso);
    const now = new Date();
    const minutes = Math.round((now - date) / 60000);
    const time = date.toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit', timeZone: tz });

    if (minutes < 1) return 'adesso';
    if (minutes < 60) return `${minutes} min fa`;
    if (dayKey(date) === dayKey(now)) return minutes < 120 ? '1 ora fa' : minutes < 720 ? `${Math.floor(minutes / 60)} ore fa` : `oggi, ${time}`;

    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);
    if (dayKey(date) === dayKey(yesterday)) return `ieri, ${time}`;

    if (date.getFullYear() === now.getFullYear()) return date.toLocaleDateString('it-IT', { day: 'numeric', month: 'short', timeZone: tz });
    return date.toLocaleDateString('it-IT', { timeZone: tz });
}

export function fullDate(iso) {
    if (!iso) return '';
    return new Date(iso).toLocaleString('it-IT', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: tz });
}

export function shortDate(iso) {
    return iso ? new Date(iso).toLocaleDateString('it-IT', { timeZone: tz }) : '';
}

export function time(iso) {
    return iso ? new Date(iso).toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit', timeZone: tz }) : '';
}

/** «Oggi», «Ieri», «martedì 15 dicembre 2026». */
export function dayLabel(iso) {
    const date = new Date(iso);
    const now = new Date();
    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);
    if (dayKey(date) === dayKey(now)) return 'Oggi';
    if (dayKey(date) === dayKey(yesterday)) return 'Ieri';
    const label = date.toLocaleDateString('it-IT', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: tz });
    return label.charAt(0).toUpperCase() + label.slice(1);
}

export { dayKey };

export function initials(name) {
    return (name || '').split(/\s+/).filter(Boolean).map((part) => part[0]).slice(0, 2).join('').toUpperCase();
}

export function fileSize(bytes) {
    if (!bytes) return '';
    const units = ['B', 'KB', 'MB', 'GB'];
    let size = bytes;
    let unit = 0;
    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit++;
    }
    return `${size.toLocaleString('it-IT', { maximumFractionDigits: unit ? 1 : 0 })} ${units[unit]}`;
}

export function number(value) {
    return Number(value || 0).toLocaleString('it-IT');
}

export function plural(count, one, many) {
    return `${number(count)} ${count === 1 ? one : many}`;
}

export function copy(text) {
    return navigator.clipboard.writeText(String(text).trim());
}
