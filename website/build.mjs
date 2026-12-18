// Builds the site in every language into website/dist: / is English, /it/, /de/, /fr/, /es/.
//   node website/build.mjs
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const dist = path.join(here, 'dist');
const LANGS = ['en', 'it', 'de', 'fr', 'es'];
const pathOf = (lang) => (lang === 'en' ? '/' : `/${lang}/`);

const template = fs.readFileSync(path.join(here, 'template.html'), 'utf8');
const texts = Object.fromEntries(LANGS.map((lang) => [lang, JSON.parse(fs.readFileSync(path.join(here, 'i18n', `${lang}.json`), 'utf8'))]));

// Every language must have every text of the English one.
for (const lang of LANGS) {
    const missing = Object.keys(texts.en).filter((key) => !texts[lang][key]);
    if (missing.length) throw new Error(`website/i18n/${lang}.json is missing: ${missing.join(', ')}`);
}

const escapeAttr = (s) => s.replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;');
// Texts may hold a <strong>; attributes (title, description) never do.
const ATTRIBUTES = new Set(['meta_title', 'meta_description', 'shot_alt']);
// Inside a mailto: link.
const IN_URL = new Set(['hosted_subject']);

fs.rmSync(dist, { recursive: true, force: true });
fs.mkdirSync(dist, { recursive: true });

const alternates = [
    ...LANGS.map((lang) => `<link rel="alternate" hreflang="${lang}" href="https://mizarel.com${pathOf(lang)}">`),
    '<link rel="alternate" hreflang="x-default" href="https://mizarel.com/">',
].join('\n');

for (const lang of LANGS) {
    const options = LANGS.map((l) => `<option value="${pathOf(l)}" data-lang="${l}"${l === lang ? ' selected' : ''}>${texts[l].lang_name}</option>`).join('');
    const html = template.replace(/\{\{(\w+)\}\}/g, (match, key) => {
        if (key === 'lang') return lang;
        if (key === 'path') return pathOf(lang);
        if (key === 'alternates') return alternates;
        if (key === 'language_options') return options;
        const value = texts[lang][key];
        if (value === undefined) throw new Error(`no text «${key}» in ${lang}`);
        if (IN_URL.has(key)) return encodeURIComponent(value);
        return ATTRIBUTES.has(key) ? escapeAttr(value) : value;
    });
    const out = path.join(dist, lang === 'en' ? '' : lang, 'index.html');
    fs.mkdirSync(path.dirname(out), { recursive: true });
    fs.writeFileSync(out, html);
}

for (const file of ['site.css', 'logo.svg', 'favicon.svg', 'og.png', 'board.webp', 'robots.txt']) {
    if (fs.existsSync(path.join(here, 'public', file))) fs.copyFileSync(path.join(here, 'public', file), path.join(dist, file));
}
fs.copyFileSync(path.join(here, 'site.css'), path.join(dist, 'site.css'));

const sitemap = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${LANGS.map((lang) => `  <url><loc>https://mizarel.com${pathOf(lang)}</loc></url>`).join('\n')}
</urlset>
`;
fs.writeFileSync(path.join(dist, 'sitemap.xml'), sitemap);

console.log(`built ${LANGS.length} languages into ${path.relative(process.cwd(), dist) || 'dist'}`);
