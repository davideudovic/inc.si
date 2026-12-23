/*
 * Incrementum - public site behaviour. No dependencies; progressive enhancement (pages work without JS).
 * Documented in design/design-system.html. Exposes window.Inc = { format, toast, consent, track }.
 */
(() => {
'use strict';
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

/* ---------- Formatting (Slovenian conventions; mirrors Settings) ---------- */
const lang = document.documentElement.lang || 'sl';
const locale = lang === 'sl' ? 'sl-SI' : lang;
const nf = (o) => new Intl.NumberFormat(locale, o);
const format = {
    number: (n, d = 0) => nf({ minimumFractionDigits: d, maximumFractionDigits: d }).format(n),
    /** 40.9 → "40,9 %"; signed: "+40,9 %" / "−8,3 %" (true minus sign) */
    percent: (n, d = 1, signed = false) => (signed && n > 0 ? '+' : '') + nf({ minimumFractionDigits: d, maximumFractionDigits: d }).format(n).replace('-', '−') + ' %',
    currency: (n, d = 2, cur = 'EUR') => nf({ style: 'currency', currency: cur, minimumFractionDigits: d, maximumFractionDigits: d }).format(n),
    /** "6. 11. 2025" */
    date: (v) => { const d = new Date(v); return `${d.getDate()}. ${d.getMonth() + 1}. ${d.getFullYear()}`; },
    /** "6. novembra 2025" */
    dateLong: (v) => new Date(v).toLocaleDateString(locale, { day: 'numeric', month: 'long', year: 'numeric' }),
    /** "1.234,56" / "12,5 %" / "−8,3" → number */
    parse: (s) => {
        const t = String(s).replace(/\s|%|€|EUR| /g, '').replace(/[−–]/g, '-').replace(/\./g, '').replace(',', '.');
        const n = parseFloat(t); return Number.isFinite(n) ? n : null;
    },
};

/* ---------- Sticky header shrink (hysteresis prevents flicker) ---------- */
const header = $('[data-site-header]');
if (header && header.classList.contains('is-sticky')) {
    let on = false, ticking = false;
    const update = () => {
        const y = scrollY;
        if (!on && y > 80) { on = true; header.classList.add('is-scrolled'); }
        else if (on && y < 20) { on = false; header.classList.remove('is-scrolled'); }
        ticking = false;
    };
    addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(update); } }, { passive: true });
    update();
}

/* ---------- Navigation: mobile panel + dropdowns (keyboard & touch) ---------- */
const navToggle = $('.nav-toggle');
const nav = $('#site-nav');
const mobileNav = matchMedia('(max-width: 960px)');
// The mobile panel starts right under the header, whatever its current height.
if (header) {
    const setHdr = () => document.documentElement.style.setProperty('--hdr-h', `${Math.round(header.getBoundingClientRect().bottom)}px`);
    new ResizeObserver(setHdr).observe(header);
    addEventListener('scroll', setHdr, { passive: true });
    setHdr();
}
const setNav = (open, focusToggle = false) => {
    if (!navToggle || !nav) return;
    navToggle.setAttribute('aria-expanded', String(open));
    nav.classList.toggle('is-open', open);
    document.documentElement.classList.toggle('nav-open', open);
    $('.nav-toggle-label', navToggle).textContent = open ? 'Zapri' : 'Meni';
    if (open) $('.nav-link', nav)?.focus({ preventScroll: true });
    else if (focusToggle) navToggle.focus();
};
if (navToggle && nav) {
    navToggle.addEventListener('click', () => setNav(navToggle.getAttribute('aria-expanded') !== 'true'));
    // Following a link (also /#section on the same page) closes the panel.
    nav.addEventListener('click', (e) => { if (e.target.closest('a')) setNav(false); });
    mobileNav.addEventListener('change', () => setNav(false));
}
const closeDropdowns = (except = null, focus = false) => $$('.nav-item.is-open').forEach((o) => {
    if (o === except) return;
    o.classList.remove('is-open');
    const b = $('.nav-link', o);
    b.setAttribute('aria-expanded', 'false');
    if (focus) b.focus();
});
$$('.nav-item.has-children > .nav-link').forEach((btn) => {
    btn.addEventListener('click', () => {
        const li = btn.parentElement;
        const open = !li.classList.contains('is-open');
        closeDropdowns(li);
        li.classList.toggle('is-open', open);
        btn.setAttribute('aria-expanded', String(open));
    });
});
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    if ($('.nav-item.is-open')) closeDropdowns(null, true);
    else if (nav?.classList.contains('is-open')) setNav(false, true);
});
document.addEventListener('click', (e) => { if (!e.target.closest('.nav-item')) closeDropdowns(); });

/* ---------- Search: the header icon opens a search bar under the header row ---------- */
const searchToggle = $('[data-search-toggle]');
const searchBar = $('#site-search');
if (searchToggle && searchBar) {
    const input = $('input[type=search]', searchBar);
    searchToggle.setAttribute('role', 'button');
    searchToggle.setAttribute('aria-controls', 'site-search');
    searchToggle.setAttribute('aria-expanded', 'false');
    const setSearch = (open, focusToggle = false) => {
        searchBar.hidden = !open;
        searchToggle.setAttribute('aria-expanded', String(open));
        if (open) { setNav(false); input.focus(); } else if (focusToggle) searchToggle.focus();
    };
    searchToggle.addEventListener('click', (e) => {
        e.preventDefault();
        const page = $('#search-page-q'); // on /iskanje the page's own field is right there
        if (page) { page.focus(); page.select(); return; }
        setSearch(searchBar.hidden);
    });
    $('[data-search-close]', searchBar).addEventListener('click', () => setSearch(false, true));
    searchBar.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); setSearch(false, true); } });
    $('form', searchBar).addEventListener('submit', (e) => { if (!input.value.trim()) { e.preventDefault(); input.focus(); } });
    navToggle?.addEventListener('click', () => { if (!searchBar.hidden) setSearch(false); });
}

/* ---------- Menu: items that don't fit in the desktop row move into "Več" (priority+ pattern) ---------- */
const navList = nav && $('.nav-list', nav);
const navMore = navList && $('.nav-more', navList);
if (navMore) {
    const moreSub = $('#nav-more');
    const moreBtn = $('.nav-link', navMore);
    const items = $$(':scope > .nav-item:not(.nav-more)', navList);
    // Which items give way first: links to homepage sections (/#…) from the end, then the rest from the end.
    const isSection = (li) => /#./.test($(':scope > .nav-link', li)?.getAttribute('href') || '');
    const order = [...items.filter(isSection).reverse(), ...items.filter((li) => !isSection(li)).reverse()];
    const linkItem = (a, sub = false) => {
        const li = document.createElement('li');
        const c = document.createElement('a');
        c.href = a.getAttribute('href');
        c.textContent = a.textContent.trim();
        if (a.getAttribute('aria-current')) c.setAttribute('aria-current', a.getAttribute('aria-current'));
        if (sub) c.className = 'nav-more-sub';
        li.append(c);
        return li;
    };
    const fit = () => {
        items.forEach((li) => { li.hidden = false; });
        navMore.hidden = true;
        moreSub.replaceChildren();
        moreBtn.removeAttribute('aria-current');
        header.classList.remove('is-compact');
        if (mobileNav.matches) return; // the mobile panel lists everything
        const tooWide = () => navList.scrollWidth > nav.clientWidth + 1;
        if (tooWide()) header.classList.add('is-compact'); // 1st: phone number → icon
        const moved = [];
        while (tooWide() && moved.length < order.length) { // 2nd: items move into "Več"
            const li = order[moved.length];
            li.hidden = true;
            moved.push(li);
            navMore.hidden = false;
        }
        moved.sort((x, y) => items.indexOf(x) - items.indexOf(y)); // keep the menu order inside "Več"
        moved.forEach((li) => {
            const top = $(':scope > a.nav-link', li);
            if (top) moreSub.append(linkItem(top));
            $$('.nav-sub a', li).forEach((a) => moreSub.append(linkItem(a, !top ? false : true)));
        });
        if ($('[aria-current="page"]', moreSub)) moreBtn.setAttribute('aria-current', 'true');
    };
    new ResizeObserver(() => requestAnimationFrame(fit)).observe(nav);
    fit();
    // The menu is hidden (CSS, html.js:not(.nav-ready)) until it has been fitted with the real fonts, so the
    // visitor never sees the overflowing first layout or the switch to the compact one. Max wait 800 ms.
    const ready = () => { fit(); document.documentElement.classList.add('nav-ready'); };
    Promise.race([document.fonts?.ready || Promise.resolve(), new Promise((r) => setTimeout(r, 800))]).then(ready);
    document.fonts?.ready.then(fit);
} else {
    document.documentElement.classList.add('nav-ready');
}

/* ---------- Menu: highlight the homepage section on screen (links like /#potek) ---------- */
const spyLinks = $$('.nav-link[href*="#"]').filter((a) => {
    const u = new URL(a.href, location.href);
    return u.pathname === location.pathname && u.hash.length > 1 && document.getElementById(decodeURIComponent(u.hash.slice(1)));
});
if (spyLinks.length && 'IntersectionObserver' in window) {
    const byId = new Map(spyLinks.map((a) => [decodeURIComponent(new URL(a.href).hash.slice(1)), a]));
    const visible = new Set();
    const mark = () => {
        // The topmost visible section wins; none visible (e.g. hero) = nothing highlighted.
        const id = [...byId.keys()].find((k) => visible.has(k));
        spyLinks.forEach((a) => { a.classList.remove('is-active'); a.removeAttribute('aria-current'); });
        const a = id && byId.get(id);
        if (a) { a.classList.add('is-active'); a.setAttribute('aria-current', 'location'); }
    };
    const io = new IntersectionObserver((entries) => {
        entries.forEach((en) => (en.isIntersecting ? visible.add(en.target.id) : visible.delete(en.target.id)));
        mark();
    }, { rootMargin: '-40% 0px -55% 0px' });
    byId.forEach((_, id) => io.observe(document.getElementById(id)));
}

/* ---------- Cookie consent + tracking ----------
 * Cookie inc_consent = necessary | analytics | marketing | all (180 days). Nothing loads before consent
 * (Consent Mode v2 "basic"): Google gets consent defaults "denied" and an update with the visitor's choice.
 * analytics: GA4 (+ GTM). marketing: Google Ads, Meta Pixel, LinkedIn Insight, Microsoft UET.
 * Placeholder IDs (cfg.trackers.x.dry) never load; with cfg.debug every event is logged to the console. */
const CONSENT_COOKIE = 'inc_consent';
const banner = $('#cookie-banner');
const prefs = $('#cookie-prefs');
const cfg = banner ? JSON.parse(banner.dataset.config || '{}') : {};
const T = cfg.trackers || {};
const log = (...a) => { if (cfg.debug) console.info('[Inc.track]', ...a); };
// Cookies are unavailable in the CMS preview (sandboxed iframe): treat as "no choice yet".
const getConsent = () => { try { return (document.cookie.match(/(?:^|; )inc_consent=([^;]+)/) || [])[1] || null; } catch (e) { return null; } };
const setConsent = (v) => { try { document.cookie = `${CONSENT_COOKIE}=${v}; Max-Age=${180 * 86400}; Path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`; } catch (e) { /* preview */ } };
const granted = (cat) => {
    if (cfg.preview) return false;
    if (cfg.disabled || (cat === 'analytics' && cfg.blocksAnalytics === false)) return true; // admin's responsibility (Templates)
    const c = getConsent();
    return c === 'all' || c === cat;
};
const live = (k) => !!T[k] && !T[k].dry;
const loadScript = (src) => { const s = document.createElement('script'); s.async = true; s.src = src; document.head.appendChild(s); };
const loaded = {};
let gtagLib = false;
function googleTag(id) { // one gtag.js serves GA4 and Google Ads
    if (!gtagLib) { gtagLib = true; loadScript(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(id)}`); }
    window.gtag('config', id);
}
function applyConsent() {
    const a = granted('analytics'), m = granted('marketing');
    if (!a && !m) return;
    window.dataLayer = window.dataLayer || [];
    if (!window.gtag) {
        window.gtag = function () { window.dataLayer.push(arguments); };
        window.gtag('consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' });
        window.gtag('js', new Date());
    }
    const ads = m ? 'granted' : 'denied';
    window.gtag('consent', 'update', { analytics_storage: a ? 'granted' : 'denied', ad_storage: ads, ad_user_data: ads, ad_personalization: ads });
    const start = (k, cat, fn) => {
        if (!T[k] || loaded[k] || !(cat === 'any' ? a || m : granted(cat))) return;
        loaded[k] = true;
        if (T[k].dry) { log(`${k}: placeholder ID ${T[k].id}, script not loaded`); return; }
        fn(T[k].id);
    };
    start('ga4', 'analytics', googleTag);
    start('ads', 'marketing', googleTag);
    start('gtm', 'any', (id) => {
        window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
        loadScript(`https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(id)}`);
    });
    start('meta', 'marketing', (id) => {
        if (!window.fbq) {
            const n = window.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
            window._fbq = window._fbq || n; n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
            loadScript('https://connect.facebook.net/en_US/fbevents.js');
        }
        window.fbq('init', id); window.fbq('track', 'PageView');
    });
    start('linkedin', 'marketing', (id) => {
        window._linkedin_partner_id = id;
        window._linkedin_data_partner_ids = [...(window._linkedin_data_partner_ids || []), id];
        if (!window.lintrk) { window.lintrk = function (a, b) { window.lintrk.q.push([a, b]); }; window.lintrk.q = []; }
        loadScript('https://snap.licdn.com/li.lms-analytics/insight.min.js');
    });
    start('uet', 'marketing', (id) => {
        window.uetq = window.uetq || [];
        window.uetq.push('consent', 'default', { ad_storage: 'granted' }); // loaded only after marketing consent
        const s = document.createElement('script'); s.async = true; s.src = 'https://bat.bing.com/bat.js';
        s.onload = () => { if (typeof window.UET === 'function') { window.uetq = new window.UET({ ti: id, enableAutoSpaTracking: false, q: window.uetq }); window.uetq.push('pageLoad'); } };
        document.head.appendChild(s);
    });
}

/** Inc.track(name, params): lead | contact | calculator | cta | any custom GA4 event. Sent only to trackers the visitor allowed. */
function track(name, p = {}) {
    window.dataLayer = window.dataLayer || [];
    if (!cfg.preview && !cfg.noTrack) window.dataLayer.push({ event: `inc_${name}`, ...p });
    const a = granted('analytics'), m = granted('marketing');
    const sent = [];
    const send = (k, fn) => { if (!T[k]) return; sent.push(T[k].dry ? `${k} (placeholder)` : k); if (!T[k].dry) fn(); };
    const ga = { lead: ['generate_lead', { form_name: p.form }], contact: ['contact_click', { method: p.method }],
                 calculator: ['calculator_use', { calculator: p.calculator }], cta: ['cta_click', { label: p.label }] }[name] || [name, p];
    if (a) send('ga4', () => window.gtag('event', ga[0], { ...ga[1], send_to: T.ga4.id }));
    if (m && name === 'lead') {
        if (cfg.leadLabel) send('ads', () => window.gtag('event', 'conversion', { send_to: `${T.ads.id}/${cfg.leadLabel}` }));
        send('meta', () => window.fbq('track', 'Lead', { content_name: p.form }));
        if (cfg.liLead) send('linkedin', () => window.lintrk('track', { conversion_id: Number(cfg.liLead) }));
        send('uet', () => window.uetq.push('event', 'submit_lead_form', { event_label: p.form }));
    }
    if (m && name === 'sign_up') {
        send('meta', () => window.fbq('track', 'CompleteRegistration', { content_name: p.method }));
        send('uet', () => window.uetq.push('event', 'sign_up', { event_label: p.method }));
    }
    if (m && name === 'contact') {
        send('meta', () => window.fbq('track', 'Contact'));
        send('uet', () => window.uetq.push('event', 'contact', { event_label: p.method }));
    }
    log(name, p, sent.length ? `→ ${sent.join(', ')}` : '→ no tracker allowed (consent)');
}

/** Withdrawn consent: tracker cookies are removed and the page reloads (loaded scripts can't be unloaded). */
function clearTrackingCookies() {
    const host = location.hostname, bare = host.replace(/^www\./, '');
    document.cookie.split('; ').map((c) => c.split('=')[0])
        .filter((n) => /^(_ga|_gid|_gat|_gcl|_fbp|_fbc|_uet|_li|li_|lms_|AnalyticsSyncHistory|MUID)/.test(n))
        .forEach((n) => ['', `; domain=${host}`, `; domain=.${bare}`].forEach((d) => { document.cookie = `${n}=; Max-Age=0; Path=/${d}`; }));
}
function saveConsent(v) {
    const before = { a: granted('analytics'), m: granted('marketing') };
    setConsent(v);
    if (banner) banner.hidden = true;
    if ((before.a && !granted('analytics')) || (before.m && !granted('marketing'))) { clearTrackingCookies(); location.reload(); return; }
    applyConsent();
    document.dispatchEvent(new CustomEvent('inc:consent', { detail: v }));
}
function showPrefs(open) {
    if (!prefs) return;
    prefs.hidden = !open;
    $('[data-cookie-prefs]', banner)?.setAttribute('aria-expanded', String(open));
    if (open) {
        $$('input[name]', prefs).forEach((i) => { if (!i.disabled) i.checked = granted(i.name); });
        $('input[name]:not(:disabled)', prefs)?.focus();
    }
}
const consent = {
    get: getConsent,
    allows: (what) => what === 'necessary' || (what === 'all' ? granted('analytics') && granted('marketing') : granted(what)),
    open(withPrefs = true) {
        if (!banner || cfg.disabled) return;
        banner.hidden = false; showPrefs(withPrefs);
        if (!withPrefs) $('[data-consent="all"]', banner)?.focus();
    },
};
if (banner && !cfg.disabled && !getConsent()) consent.open(false);
applyConsent();
if (banner) {
    $$('[data-consent]', banner).forEach((b) => b.addEventListener('click', () => saveConsent(b.dataset.consent)));
    $('[data-cookie-prefs]', banner)?.addEventListener('click', () => showPrefs(prefs.hidden));
    prefs?.addEventListener('submit', (e) => {
        e.preventDefault();
        const on = (n) => { const i = $(`input[name="${n}"]`, prefs); return !!i && i.checked && !i.disabled; };
        const a = on('analytics'), m = on('marketing');
        saveConsent(a && m ? 'all' : a ? 'analytics' : m ? 'marketing' : 'necessary');
    });
}
$$('[data-cookie-settings]').forEach((el) => {
    el.setAttribute('role', 'button'); el.setAttribute('tabindex', '0');
    el.addEventListener('click', () => consent.open());
    el.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); consent.open(); } });
});

/* Automatic events: phone / e-mail / author contact clicks (data-contact = method), [data-track] elements, first use of each calculator. */
document.addEventListener('click', (e) => {
    const a = e.target.closest?.('a[data-contact], a[href^="tel:"], a[href^="mailto:"]');
    if (a) track('contact', { method: a.dataset.contact || (a.protocol === 'tel:' ? 'phone' : 'email') });
    const t = e.target.closest?.('[data-track]');
    if (t) track('cta', { label: t.dataset.track || t.textContent.trim().slice(0, 60) });
});
const calcUsed = new WeakSet();
['input', 'change'].forEach((type) => document.addEventListener(type, (e) => {
    const c = e.target.closest?.('.calc[data-calc]');
    if (c && !calcUsed.has(c)) { calcUsed.add(c); track('calculator', { calculator: c.dataset.calc }); }
}));

/* ---------- Video: click-to-load YouTube (privacy-enhanced domain) ---------- */
$$('.video-embed[data-youtube]').forEach((box) => {
    const id = box.dataset.youtube.replace(/[^\w-]/g, '');
    const title = box.dataset.title || 'Video';
    const btn = $('.video-play', box);
    const load = () => {
        box.innerHTML = `<iframe src="https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0" title="${title.replace(/"/g, '&quot;')}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" loading="lazy"></iframe>`;
    };
    btn?.addEventListener('click', load);
});

/* ---------- Sortable tables: <table data-sortable> ---------- */
$$('table[data-sortable]').forEach((table) => {
    const ths = $$('thead th', table);
    ths.forEach((th, col) => {
        if (th.hasAttribute('data-nosort') || !th.textContent.trim()) return;
        const b = document.createElement('button'); b.type = 'button'; b.innerHTML = th.innerHTML; th.innerHTML = ''; th.appendChild(b);
        th.setAttribute('aria-sort', 'none');
        b.addEventListener('click', () => {
            const dir = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
            ths.forEach((t) => t.hasAttribute('aria-sort') && t.setAttribute('aria-sort', 'none'));
            th.setAttribute('aria-sort', dir);
            const rows = $$('tbody tr', table);
            const val = (r) => {
                const t = r.children[col]?.textContent.trim() ?? '';
                let m = t.match(/^(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4})$/);           // 6. 11. 2025
                if (m) return +m[3] * 10000 + +m[2] * 100 + +m[1];
                m = t.match(/^(\d{4})-(\d{2})(?:-(\d{2}))?$/);                     // 2025-11-06 / 2025-11
                if (m) return +m[1] * 10000 + +m[2] * 100 + +(m[3] || 0);
                if (!/\d/.test(t)) return t.toLowerCase();                         // text column
                const n = format.parse(t); return n === null ? t.toLowerCase() : n;
            };
            rows.sort((a, b2) => { const x = val(a), y = val(b2); const r = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), locale); return dir === 'ascending' ? r : -r; });
            rows.forEach((r) => r.parentElement.appendChild(r));
        });
    });
});

/* ---------- Dialogs: <button data-dialog-open="id"> + <dialog class="dialog" id> ---------- */
$$('[data-dialog-open]').forEach((b) => b.addEventListener('click', () => document.getElementById(b.dataset.dialogOpen)?.showModal()));
$$('dialog.dialog [data-dialog-close]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));

/* ---------- Toasts: Inc.toast('Sporočilo poslano') ---------- */
function toast(msg, ms = 4000) {
    let region = $('.toast-region');
    if (!region) { region = document.createElement('div'); region.className = 'toast-region'; region.setAttribute('role', 'status'); region.setAttribute('aria-live', 'polite'); document.body.appendChild(region); }
    const t = document.createElement('div'); t.className = 'toast'; t.textContent = msg; region.appendChild(t);
    setTimeout(() => t.remove(), ms);
}

/* ---------- Article sidebar: sticks just under the header, never behind it ----------
   --aside-top follows the bottom of the (shrinking) header; site.css caps the sidebar's height at the room below it,
   so on a short window the sidebar scrolls inside itself instead of sliding under the header. */
const asideInner = $('.article-aside-inner');
if (asideInner) {
    const desk = matchMedia('(min-width: 1100px)');
    let queued = false;
    const fit = () => {
        queued = false;
        if (!desk.matches) return;
        const hdr = $('.site-header.is-sticky');
        const top = (hdr ? Math.max(0, hdr.getBoundingClientRect().bottom) : 0) + 24;
        asideInner.style.setProperty('--aside-top', Math.round(top) + 'px');
    };
    const queue = () => { if (!queued) { queued = true; requestAnimationFrame(fit); } };
    fit();
    addEventListener('scroll', queue, { passive: true });
    addEventListener('resize', queue);
    if (header && 'ResizeObserver' in window) new ResizeObserver(queue).observe(header);
}

/* ---------- Share: copy link ---------- */
$$('[data-copy-link]').forEach((b) => b.addEventListener('click', () => {
    navigator.clipboard.writeText(location.href).then(() => toast('Povezava je kopirana.'));
}));

/* ---------- Article feedback: like / dislike (counts only in the admin) ----------
 * No cookie: the browser keeps its own votes in localStorage (inc_votes, needed to show the chosen button);
 * the server allows one vote per article and visitor per day. Clicking the chosen button again takes the vote back.
 */
$$('[data-vote]').forEach((box) => {
    if (!window.fetch || cfg.preview) return;
    const id = box.dataset.vote;
    const read = () => { try { return JSON.parse(localStorage.getItem('inc_votes') || '{}') || {}; } catch (e) { return {}; } };
    const write = (all) => { try { localStorage.setItem('inc_votes', JSON.stringify(all)); } catch (e) { /* private mode */ } };
    const buttons = $$('[data-vote-value]', box);
    const thanks = $('.feedback-thanks', box);
    const show = (v) => buttons.forEach((b) => b.setAttribute('aria-pressed', String(+b.dataset.voteValue === v)));
    show(+read()[id] || 0);
    box.hidden = false;
    buttons.forEach((b) => b.addEventListener('click', () => {
        const all = read();
        const v = +all[id] === +b.dataset.voteValue ? 0 : +b.dataset.voteValue;
        if (v) all[id] = v; else delete all[id];
        write(all);
        show(v);
        thanks.textContent = v ? 'Hvala za vaš odziv.' : 'Odziv je preklican.';
        fetch('/stats/vote', { method: 'POST', headers: { 'Content-Type': 'application/json' }, keepalive: true, credentials: 'same-origin',
            body: JSON.stringify({ c: +id, v, wd: navigator.webdriver ? 1 : 0 }) }).catch(() => {});
        track('article_feedback', { value: v === 1 ? 'like' : v === -1 ? 'dislike' : 'removed' });
    }));
});

/* ---------- Charts: load ApexCharts + brand theme only when a chart exists ---------- */
/* Calculators (.calc) draw charts too, so calc.js loads after charts.js. */
if ($('.chart, .calc')) {
    const v = $('script[data-charts]')?.dataset || {}; // versioned URLs from templates/site/layout.php
    const s = document.createElement('script'); s.src = v.charts || '/assets/js/charts.js'; s.defer = true;
    if ($('.calc')) s.onload = () => { const c = document.createElement('script'); c.src = v.calc || '/assets/js/calc.js'; document.head.appendChild(c); };
    document.head.appendChild(s);
}

/* ---------- Phases: div.phases[data-phases] > ol > li[data-label] become tabs (ARIA tabs, arrow keys) ---------- */
$$('[data-phases]').forEach((box, n) => {
    const panels = $$(':scope > ol > li', box);
    if (panels.length < 2) return;
    const list = document.createElement('div');
    list.className = 'phase-tabs';
    list.setAttribute('role', 'tablist');
    list.setAttribute('aria-label', box.dataset.label || 'Faze');
    const tabs = panels.map((li, i) => {
        li.id ||= `faza-${n + 1}-${i + 1}`;
        li.setAttribute('role', 'tabpanel');
        const b = document.createElement('button');
        b.type = 'button';
        b.id = `${li.id}-tab`;
        b.setAttribute('role', 'tab');
        b.setAttribute('aria-controls', li.id);
        li.setAttribute('aria-labelledby', b.id);
        b.innerHTML = `<span>${i + 1}</span>`;
        b.append(li.dataset.label || $('h3', li)?.textContent || `Faza ${i + 1}`);
        list.append(b);
        return b;
    });
    const select = (i, focus = false) => {
        tabs.forEach((b, j) => { b.setAttribute('aria-selected', String(i === j)); b.tabIndex = i === j ? 0 : -1; panels[j].hidden = i !== j; });
        if (focus) tabs[i].focus();
    };
    tabs.forEach((b, i) => {
        b.addEventListener('click', () => select(i));
        b.addEventListener('keydown', (e) => {
            const k = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
            if (k) { e.preventDefault(); select((i + k + tabs.length) % tabs.length, true); }
            if (e.key === 'Home') { e.preventDefault(); select(0, true); }
            if (e.key === 'End') { e.preventDefault(); select(tabs.length - 1, true); }
        });
    });
    $(':scope > ol', box).before(list);
    box.classList.add('is-tabs');
    select(0);
});

/* ---------- [data-print]: print the page (one-pager summaries: "Natisni / shrani kot PDF") ---------- */
$$('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));

/* ---------- Form result (after POST /obrazec redirect) ---------- */
(() => {
    const q = new URLSearchParams(location.search);
    const res = q.get('obrazec');
    const sentTo = q.get('oddano'); // redirected to the thank-you page (Forms > Settings)
    if (sentTo !== null) {
        track('lead', { form: sentTo || 'kontakt' });
        q.delete('oddano');
        history.replaceState(null, '', location.pathname + (q.toString() ? `?${q}` : '') + location.hash);
    }
    if (!res) return;
    const form = (location.hash && document.querySelector(location.hash)) || $('form[action="/obrazec"]');
    const reasons = {
        soglasje: 'Za pošiljanje potrdite soglasje z obdelavo osebnih podatkov.',
        email: 'Vpišite veljaven e-poštni naslov.',
        kontakt: 'Vpišite e-poštni naslov ali telefonsko številko, da vas lahko kontaktiramo.',
        potekel: 'Obrazec je potekel. Osvežite stran in ga pošljite znova.',
        omejitev: 'Prejeli smo več sporočil v kratkem času. Poskusite znova čez nekaj minut ali nas pokličite.',
    };
    const box = document.createElement('div');
    box.setAttribute('role', res === 'ok' ? 'status' : 'alert');
    box.tabIndex = -1;
    const formName = form?.dataset.form || 'kontakt';
    if (res === 'ok') {
        formName === 'newsletter' ? track('sign_up', { method: 'newsletter' }) : track('lead', { form: formName });
        box.className = 'notice notice--success';
        box.innerHTML = `<p><strong>Hvala!</strong> ${form?.dataset.success || 'Vaše sporočilo smo prejeli. Odgovorili vam bomo v enem delovnem dnevu.'}</p>`;
        form ? form.replaceWith(box) : document.querySelector('#vsebina')?.prepend(box);
    } else {
        box.className = 'notice notice--error';
        box.innerHTML = `<p><strong>${formName === 'newsletter' ? 'Prijava ni uspela.' : 'Sporočilo ni bilo poslano.'}</strong> ${reasons[q.get('razlog')] || 'Prišlo je do napake. Poskusite znova ali nas pokličite.'}</p>`;
        form ? form.before(box) : document.querySelector('#vsebina')?.prepend(box);
    }
    box.focus({ preventScroll: false });
    q.delete('obrazec'); q.delete('razlog');
    history.replaceState(null, '', location.pathname + (q.toString() ? `?${q}` : '') + location.hash);
})();

/* ---------- Own statistics (Admin → Statistics) ----------
 * No cookies: the server counts the view and recognises the visitor by a daily-changing hash. Only with analytics
 * consent a random id is kept in localStorage (inc_vid) to tell new from returning visitors.
 * Time on page = time the tab is visible and the reader was active (scroll, mouse, keys, touch) in the last 30 s.
 */
(() => {
    if (cfg.preview || cfg.noTrack || window.top !== window.self || !window.fetch || /^\/(humanadminportal|oauth)\b/.test(location.pathname)) return;
    let view = null, active = 0, lastTick = 0, lastInput = Date.now();
    const vid = () => {
        if (!granted('analytics')) { try { localStorage.removeItem('inc_vid'); } catch (e) { /* private mode */ } return undefined; }
        try {
            let v = localStorage.getItem('inc_vid');
            if (!/^[a-f0-9]{16}$/.test(v || '')) { v = [...crypto.getRandomValues(new Uint8Array(8))].map((b) => b.toString(16).padStart(2, '0')).join(''); localStorage.setItem('inc_vid', v); }
            return v;
        } catch (e) { return undefined; }
    };
    const hit = () => fetch('/stats/hit', {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, keepalive: true, credentials: 'same-origin',
        body: JSON.stringify({ p: location.pathname, u: location.href, r: document.referrer, w: screen.width, wd: navigator.webdriver ? 1 : 0, vid: vid() }),
    }).then((r) => (r.status === 200 ? r.json() : null)).then((d) => { view = d; }).catch(() => {});
    const tick = () => {
        const now = Date.now();
        if (document.visibilityState === 'visible' && now - lastInput < 30000 && lastTick) active += Math.min(now - lastTick, 5000);
        lastTick = now;
    };
    const send = () => {
        tick();
        if (!view || active < 1000) return;
        navigator.sendBeacon?.('/stats/time', new Blob([JSON.stringify({ v: view.v, t: view.t, ms: active })], { type: 'application/json' }));
    };
    ['scroll', 'pointermove', 'pointerdown', 'keydown', 'touchstart'].forEach((e) => addEventListener(e, () => { lastInput = Date.now(); }, { passive: true }));
    setInterval(tick, 5000);
    addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') send(); else lastTick = Date.now(); });
    addEventListener('pagehide', send);
    const start = () => { lastTick = Date.now(); hit(); };
    if (document.visibilityState === 'visible') start();
    else addEventListener('visibilitychange', function once() { if (document.visibilityState === 'visible') { removeEventListener('visibilitychange', once); start(); } });
})();

window.Inc = { format, toast, consent, track, reduceMotion };
})();
