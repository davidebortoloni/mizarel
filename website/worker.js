// The site on Cloudflare: static pages from website/dist, plus two redirects.
// - mizarel.it and www.* go to https://mizarel.com (the .it to the Italian page);
// - on the home page, a first visit goes to the language of the browser,
//   then the language picked in the menu (cookie «lang») is remembered.
const LANGS = ['en', 'it', 'de', 'fr', 'es'];

export default {
    async fetch(request, env) {
        const url = new URL(request.url);

        if (url.hostname === 'mizarel.it' || url.hostname === 'www.mizarel.it') {
            const target = url.pathname === '/' ? '/it/' : url.pathname;
            return Response.redirect(`https://mizarel.com${target}${url.search}`, 301);
        }

        if (url.hostname === 'www.mizarel.com') {
            return Response.redirect(`https://mizarel.com${url.pathname}${url.search}`, 301);
        }

        if (url.pathname === '/') {
            const cookie = /(?:^|;\s*)lang=([a-z]{2})/.exec(request.headers.get('Cookie') || '')?.[1];
            const wanted = cookie ?? preferred(request.headers.get('Accept-Language'));

            if (wanted && wanted !== 'en' && LANGS.includes(wanted)) {
                return new Response(null, { status: 302, headers: { Location: `/${wanted}/`, Vary: 'Accept-Language, Cookie' } });
            }
        }

        return env.ASSETS.fetch(request);
    },
};

function preferred(header) {
    for (const part of (header || '').split(',')) {
        const lang = part.trim().slice(0, 2).toLowerCase();
        if (LANGS.includes(lang)) return lang;
    }
    return null;
}
