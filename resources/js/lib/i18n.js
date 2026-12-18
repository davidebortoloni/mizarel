// The words of the interface in the person's language.
// The code is written in English: t('Save') looks the English text up in the
// translations the server shares with every page (lang/<locale>.json) and falls
// back to the English. «:name» placeholders are replaced like in Laravel:
// t('Updated: :name.', { name }).
import { usePage } from '@inertiajs/vue3';

export function t(text, replace = {}) {
    const translations = usePage().props.translations ?? {};
    // Own keys only: an empty list from the server is an array, and [].entries is a function.
    let out = (Object.hasOwn(translations, text) && translations[text]) || text;

    for (const [key, value] of Object.entries(replace)) {
        out = out.replaceAll(`:${key}`, String(value));
    }

    return out;
}

/** The interface language («en», «it»...), for dates and numbers. */
export function locale() {
    return usePage().props.locale ?? 'en';
}

/** Lets every template call t() without importing it. */
export const i18n = {
    install(app) {
        app.config.globalProperties.t = t;
    },
};
