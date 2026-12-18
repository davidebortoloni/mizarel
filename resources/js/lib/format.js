// Words, dates and numbers in the person's language.
import { locale, t } from './i18n.js';

/** The types of entries. Getters, so the label follows the language of the moment. */
export const TYPES = {
    rule: { get label() { return t('rule'); }, get hint() { return t('how we work, and why'); } },
    project: { get label() { return t('project'); }, get hint() { return t('decisions and state of the work'); } },
    reference: { get label() { return t('reference'); }, get hint() { return t('where to find things'); } },
    technical: { get label() { return t('technical'); }, get hint() { return t('technical instructions for the code'); } },
    user: { get label() { return t('people'); }, get hint() { return t('who the people are'); } },
};

export const ROLES = {
    get admin() { return t('admin'); },
    get writer() { return t('writer'); },
    get reader() { return t('reader'); },
};

/** The columns of the board. */
export const STATUSES = {
    get backlog() { return t('Backlog'); },
    get todo() { return t('To do'); },
    get doing() { return t('In progress'); },
    get review() { return t('In review'); },
    get done() { return t('Done'); },
};

const TASK_ICONS = { create: 'plus', note: 'note', take: 'user', move: 'arrow', assign: 'user', update: 'edit', archive: 'archive', restore: 'restore' };

/** The icon and the words of a line of the story of a task: «took the task, moved it from To do to In progress». */
export function taskEvent(event) {
    const words = { create: t('created the task'), note: t('left a note'), take: t('took the task'), archive: t('archived the task'), restore: t('restored the task') };
    const parts = words[event.event] ? [words[event.event]] : [];
    if (event.title) parts.push(t('changed the title, which was “:title”', { title: event.title[0] }));
    if (event.description) parts.push(t('changed the description'));
    if (event.status) parts.push(t('moved it from “:from” to “:to”', { from: STATUSES[event.status[0]], to: STATUSES[event.status[1]] }));
    if (event.assignee && event.event !== 'take') parts.push(event.assignee[1] ? t('assigned it to :name', { name: event.assignee[1] }) : t('left it assigned to nobody'));
    return { icon: TASK_ICONS[event.event] ?? 'edit', text: parts.join(', ') };
}

/** The icon of each kind of change; the words are in eventPhrase(). */
export const EVENTS = {
    create: { icon: 'plus' },
    update: { icon: 'edit' },
    append: { icon: 'plus' },
    archive: { icon: 'archive' },
    restore: { icon: 'restore' },
};

/** «changed the entry», «added a paragraph to the document», «archived the document». */
export function eventPhrase(event, kind) {
    const phrases = {
        entry: {
            create: t('created the entry'),
            update: t('changed the entry'),
            append: t('added a paragraph to the entry'),
            archive: t('archived the entry'),
            restore: t('restored the entry'),
        },
        document: {
            create: t('created the document'),
            update: t('changed the document'),
            append: t('added a paragraph to the document'),
            archive: t('archived the document'),
            restore: t('restored the document'),
        },
    };

    return phrases[kind === 'entry' ? 'entry' : 'document'][event] ?? event;
}

/** The icon and the words of a line of the activity, whatever it is about. */
export function describe(event) {
    return event.kind === 'task' ? taskEvent(event.change) : { icon: EVENTS[event.event]?.icon ?? 'edit', text: eventPhrase(event.event, event.kind) };
}

export const VERSION_EVENTS = {
    update: { get label() { return t('changed'); }, icon: 'edit' },
    append: { get label() { return t('paragraph added'); }, icon: 'plus' },
    archive: { get label() { return t('archived'); }, icon: 'archive' },
    restore: { get label() { return t('restored'); }, icon: 'restore' },
};

// Dates are shown in the time zone of the browser.
const dayKey = (date) => date.toLocaleDateString('sv-SE');

/** «just now», «12 min ago», «3 hours ago», «yesterday, 14:20», «3 Dec», «12/03/2025». */
export function ago(iso) {
    if (!iso) return '';
    const date = new Date(iso);
    const now = new Date();
    const minutes = Math.round((now - date) / 60000);
    const at = time(iso);

    if (minutes < 1) return t('just now');
    if (minutes < 60) return t(':n min ago', { n: minutes });
    if (dayKey(date) === dayKey(now)) {
        if (minutes < 120) return t('1 hour ago');
        if (minutes < 720) return t(':n hours ago', { n: Math.floor(minutes / 60) });
        return t('today, :time', { time: at });
    }

    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);
    if (dayKey(date) === dayKey(yesterday)) return t('yesterday, :time', { time: at });

    if (date.getFullYear() === now.getFullYear()) return date.toLocaleDateString(locale(), { day: 'numeric', month: 'short' });
    return date.toLocaleDateString(locale());
}

export function fullDate(iso) {
    if (!iso) return '';
    return new Date(iso).toLocaleString(locale(), { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function shortDate(iso) {
    return iso ? new Date(iso).toLocaleDateString(locale()) : '';
}

export function time(iso) {
    return iso ? new Date(iso).toLocaleTimeString(locale(), { hour: '2-digit', minute: '2-digit' }) : '';
}

/** «Today», «Yesterday», «Tuesday 15 December 2026». */
export function dayLabel(iso) {
    const date = new Date(iso);
    const now = new Date();
    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);
    if (dayKey(date) === dayKey(now)) return t('Today');
    if (dayKey(date) === dayKey(yesterday)) return t('Yesterday');
    const label = date.toLocaleDateString(locale(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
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
    return `${size.toLocaleString(locale(), { maximumFractionDigits: unit ? 1 : 0 })} ${units[unit]}`;
}

export function number(value) {
    return Number(value || 0).toLocaleString(locale());
}

/** «1 entry», «3 entries»: one and many are already translated by the caller with t(). */
export function plural(count, one, many) {
    return `${number(count)} ${count === 1 ? one : many}`;
}

export function copy(text) {
    return navigator.clipboard.writeText(String(text).trim());
}
